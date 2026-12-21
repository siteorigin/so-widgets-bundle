import assert from 'node:assert/strict';
import test from 'node:test';
import {
	displayNotice,
	fetchWidgetVariable,
	getContainerFieldId,
	getWidgetFieldVariable,
} from '../editor/form-extensions.ts';
import { bindValidation, connectCanvas } from '../editor/validation.ts';

function scope(t) {
	const home = globalThis.window;
	globalThis.window = {
		location: new URL('https://example.test/wp-admin/widgets.php'),
		sowbConfig: { ajax: '/wp-admin/admin-ajax.php', nonces: { widgets: 'form-test' } },
	};
	t.after(() => {
		if (home === undefined) delete globalThis.window;
		else globalThis.window = home;
	});
}

function frame() {
	const view = {
		frameElement: { getAttribute: (key) => (key === 'name' ? 'editor-canvas' : null) },
	};
	const doc = {
		defaultView: view,
		baseURI: 'https://example.test/wp-admin/widgets.php',
		createElement(name) {
			return {
				localName: name,
				nodeType: 1,
				namespaceURI: 'http://www.w3.org/1999/xhtml',
				ownerDocument: doc,
				append(...items) {
					this.children.push(...items);
				},
				prepend(item) {
					this.children.unshift(item);
				},
				contains(item) {
					return this.children.includes(item);
				},
				setAttribute(key, value) {
					this.attributes[key] = value;
				},
				addEventListener(name, callback) {
					this.events[name] = callback;
				},
				children: [],
				dataset: {},
				events: {},
				attributes: {},
			};
		},
	};
	return doc;
}

test('form variables follow widget names, bracketed repeaters and missing extensions', (t) => {
	scope(t);
	window.sow_field_javascript_variables = {
		Test_Widget: {
			weight: { amount: 0 },
			stops: { details: { label: { hint: 'On foot', enabled: false } } },
		},
	};
	bindValidation();
	const field = frame().createElement('input');
	connectCanvas(field);
	const editor = field.ownerDocument.defaultView;
	assert.equal(editor.sow_field_javascript_variables, window.sow_field_javascript_variables);
	assert.equal(
		editor.sowbForms.getWidgetFieldVariable(
			'Test_Widget',
			'widget-sow-route[1][weight]',
			'amount',
		),
		0,
	);
	for (const id of ['#stops#', '0', '17', '_id_']) {
		const name = 'widget-sow-route[__i__][stops][' + id + '][details][label]';
		assert.equal(getWidgetFieldVariable('Test_Widget', name, 'hint'), 'On foot');
		assert.equal(getWidgetFieldVariable('Test_Widget', name, 'enabled'), false);
	}
	assert.equal(getWidgetFieldVariable('Test_Widget', 'stops[details][label]', 'hint'), 'On foot');
	assert.equal(
		getWidgetFieldVariable('Missing', 'widget-sow-route[0][weight]', 'amount'),
		undefined,
	);
	assert.equal(getWidgetFieldVariable('Test_Widget', '[weight]', 'other'), undefined);
});

test('container identities are scoped by type and stable on repeated reads', (t) => {
	scope(t);
	const doc = frame();
	const a = doc.createElement('section');
	const b = doc.createElement('section');
	const nested = doc.createElement('details');
	let row = a;
	const parent = doc.createElement('input');
	parent.closest = (selector) =>
		selector.includes('.sowb-item')
			? row
			: selector.includes('[data-sowb-widget]')
				? nested
				: null;
	const repeated = () =>
		getContainerFieldId({ 0: parent }, 'repeater', '.siteorigin-widget-field-repeater-item');
	const one = repeated();
	assert.equal(one, '1');
	assert.equal(getContainerFieldId(parent, 'widget', '.siteorigin-widget-widget'), '1');
	row = b;
	assert.notEqual(one, repeated());
	row = a;
	assert.equal(one, repeated());
	assert.equal(getContainerFieldId(parent, 'group', '.missing'), false);
});

test('simultaneous widget variable reads share one signed request and cache falsy values', async (t) => {
	scope(t);
	const loads = [];
	t.mock.method(globalThis, 'fetch', async (target, options) => {
		assert.equal(target.origin, window.location.origin);
		assert.equal(options.credentials, 'same-origin');
		assert.equal(options.body.get('action'), 'sow_get_javascript_variables');
		assert.equal(options.body.get('_widgets_nonce'), 'form-test');
		loads.push(options.body.get('widget'));
		return Response.json({ networks: ['Route'], limit: 0, enabled: false });
	});
	const read = (key) =>
		new Promise((resolve) => fetchWidgetVariable(key, 'Test_Widget', resolve));
	assert.deepEqual(await Promise.all([read('networks'), read('limit')]), [['Route'], 0]);
	let result;
	fetchWidgetVariable('enabled', 'Test_Widget', (value) => {
		result = value;
	});
	assert.equal(result, false);
	assert.equal(await read('missing'), undefined);
	assert.deepEqual(loads, ['Test_Widget']);
});

test('failed requests can be retried and a screen without editor permissions makes no request', async (t) => {
	scope(t);
	const task = () =>
		new Promise((resolve) => fetchWidgetVariable('help', 'Test_Widget', resolve));
	const original = window.sowbConfig;
	window.sowbConfig = {};
	let attempts = 0;
	t.mock.method(globalThis, 'fetch', async () => {
		attempts++;
		return attempts === 1 ? Response.error() : Response.json({ help: 'Look here' });
	});
	assert.equal(await task(), undefined);
	assert.equal(attempts, 0);
	window.sowbConfig = original;
	assert.equal(await task(), undefined);
	assert.equal(await task(), 'Look here');
	assert.equal(attempts, 2);
});

test('notice actions use their own document and receive the notice with or without jQuery', (t) => {
	scope(t);
	const doc = frame();
	const root = doc.createElement('form');
	const anchor = doc.createElement('input');
	root.append(anchor);
	anchor.before = (item) => root.children.splice(root.children.indexOf(anchor), 0, item);
	const title = 'Routes & parks';
	let received;
	const buttons = [
		{ label: 'Read guide', url: '/guide/' },
		{
			label: 'Close',
			callback: (notice) => {
				received = notice;
			},
		},
	];
	displayNotice({ 0: root }, title, 'Bring water', buttons, { 0: anchor });
	const notice = root.children[0];
	assert.equal(notice.ownerDocument, doc);
	assert.equal(notice.attributes.role, 'status');
	assert.equal(notice.children[0].textContent, title);
	assert.equal(notice.children[1].attributes.href, '/guide/');
	assert.equal(notice.children[1].attributes.rel, 'noopener noreferrer');
	assert.equal(notice.children[2].attributes.type, 'button');
	assert.equal(notice.children[3].children[0].textContent, 'Bring water');
	notice.children[2].events.click();
	assert.equal(received, notice);
	doc.defaultView.jQuery = (node) => ({ 0: node });
	notice.children[2].events.click();
	assert.equal(received[0], notice);
	displayNotice(root, 'A second notice', '');
	assert.equal(root.children[0].children[0].textContent, 'A second notice');
});
