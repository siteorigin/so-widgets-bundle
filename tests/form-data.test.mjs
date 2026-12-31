import assert from 'node:assert/strict';
import test from 'node:test';
import { dialogCommand, localHistory } from '../editor/form-extensions.ts';
import { mediaId, mediaList } from '../editor/model.ts';
import {
	conflictingMailbox,
	patchForm,
	requiredMessages,
	richSource,
} from '../editor/form-data.ts';
import { bindValidation, connectCanvas, trackForm } from '../editor/validation.ts';

test('multiple-media controls preserve selection order and repeats without coercing malformed IDs', () => {
	for (const list of ['19, 014, 19', [19, 14, 19], '["19",14,"19"]'])
		assert.deepEqual(mediaList(list), [19, 14, 19]);
	assert.deepEqual(
		mediaList([false, '+12', '9px', '0', '13', Number.MAX_SAFE_INTEGER + 1, { id: 19 }, [7]]),
		[13],
	);
	assert.deepEqual(mediaList('[malformed'), []);
	assert.deepEqual(mediaList(''), []);
});

test('TinyMCE strips transient selections without reformatting authored markup', () => {
	const before = '<p class="intro">  Trail &amp; bay ';
	const after = '[map]</p>\r\n';
	const cursor =
		'<span id="mce_marker" data-mce-type="bookmark" style="display:none">\ufeff</span>';
	assert.equal(richSource(before + cursor + after), before + after);
	for (const body of [
		'<span class="bookmark">Bay</span>',
		'<span data-mce-type="bookmark">Saved text</span>',
		'<span data-mce-type="other"> </span>',
		'<p>“data-mce-type”</p>\r\n[example]',
	])
		assert.equal(richSource(body), body);
});

test('extension changes preserve unavailable controls, repeaters and absent siblings', () => {
	const before = {
		style: { color: 'black', size: 0 },
		addon: { enabled: true },
		items: [{ text: 'A' }],
	};
	const changes = {
		style: { color: 'white' },
		extra: 'ignored',
		items: undefined,
		preset: 'other',
	};
	const result = patchForm(
		before,
		{ style: { type: 'section' }, items: { type: 'repeater' }, preset: { type: 'presets' } },
		changes,
	);
	changes.style.color = 'changed externally';
	assert.deepEqual(result, { ...before, style: { color: 'white', size: 0 } });
	assert.equal(before.style.color, 'black');
});

test('required fields preserve zero and account for hidden, disabled and uncreated controls', () => {
	const text = { type: 'text', required: true };
	const schema = {
		amount: { type: 'number', required: true },
		token: { ...text, hidden: true },
		optional: { type: 'toggle', fields: { nested: text } },
		hidden: text,
		extension: {
			type: 'repeater',
			fields: { link: { ...text, required: 'Set a destination.' } },
		},
	};
	const supplied = { amount: 0, optional: { enabled: false } };
	const visible = (path) => path[0] !== 'hidden';
	assert.deepEqual(requiredMessages(schema, supplied, visible), []);
	assert.deepEqual(requiredMessages(schema, { ...supplied, extension: [{}, {}] }, visible), [
		'Set a destination.',
	]);
	assert.deepEqual(
		requiredMessages(
			schema,
			{ ...supplied, optional: { so_field_container_state: 'open' } },
			visible,
		),
		['nested'],
	);
});

test('a duplicate contact sender is detected across multiple address separators', () => {
	assert.equal(
		conflictingMailbox({
			from: 'A@example.test',
			to: 'b@example.test; a@example.test, c@example.test',
		}),
		true,
	);
	assert.equal(conflictingMailbox({ from: 'a@example.test', to: 'ba@example.test' }), false);
	assert.equal(conflictingMailbox({}), false);
});

test('an editor snapshot waits for matching extension callbacks and returns independent data', async () => {
	const previous = globalThis.window;
	globalThis.window = {};
	try {
		bindValidation();
		const api = window.sowbForms;
		const dom = {
			nodeType: 1,
			namespaceURI: 'http://www.w3.org/1999/xhtml',
			ownerDocument: { defaultView: window },
		};
		const root = { ...dom, querySelectorAll: () => [field, nested] };
		const field = { ...dom, dataset: { sowFieldType: 'custom' }, closest: () => root };
		const nested = { ...dom, dataset: { sowFieldType: 'custom' }, closest: () => ({}) };
		const changes = [];
		trackForm(
			root,
			'Example_Widget',
			'example-widget',
			{ text: 'first' },
			{ text: { type: 'custom' } },
			() => true,
			(value) => changes.push(value),
		);
		assert.equal(api.getWidgetIdBase({ 0: root }), 'example-widget');
		assert.equal(typeof window._widgetFieldFlushers.tinymce, 'function');
		assert.equal(api.validateFields(root, false), true);
		api.registerFieldFlusher(null, () => {});
		api.registerFieldFlusher('custom', null);
		assert.equal(window._widgetFieldFlushers.custom, undefined);
		api.registerFieldFlusher('custom', async (target, options) => {
			assert.equal(target, field);
			await Promise.resolve();
			api.setWidgetFormValues(root, { text: options.label, extra: 'ignored' });
		});
		const pending = api.getWidgetFormSnapshot({ 0: root }, { label: 'second' });
		assert.equal(typeof pending.then, 'function');
		const result = await pending;
		assert.deepEqual(result, { text: 'second' });
		assert.deepEqual(changes, [{ text: 'second' }]);
		result.text = 'not a save';
		assert.deepEqual(api.getWidgetFormValues(root), { text: 'second' });
		const controller = new AbortController();
		const options = { signal: controller.signal };
		let launched = 0;
		api.registerFieldFlusher('custom', async (node, details) => {
			assert.equal(details.signal, options.signal);
			++launched;
			await new Promise((resolve) =>
				details.signal.addEventListener('abort', resolve, { once: true }),
			);
		});
		const reading = api.getWidgetFormSnapshot(root, options);
		await Promise.resolve();
		controller.abort();
		await assert.rejects(reading, { name: 'AbortError' });
		await assert.rejects(api.flushWidgetForm(root, options), { name: 'AbortError' });
		assert.equal(launched, 1);
		const canvas = { frameElement: { getAttribute: () => 'editor-canvas' } };
		connectCanvas({ ownerDocument: { defaultView: canvas } });
		assert.equal(canvas.sowbForms.getWidgetIdBase(root), 'example-widget');
		const frame = { frameElement: { getAttribute: () => 'media-frame' } };
		connectCanvas({ ownerDocument: { defaultView: frame } });
		assert.equal(frame.sowbForms, undefined);
	} finally {
		if (previous === undefined) delete globalThis.window;
		else globalThis.window = previous;
	}
});
test('Media Library previews request the exact selected record or no record', () => {
	assert.equal(mediaId(42), '42');
	assert.equal(mediaId('000042'), '42');
	assert.equal(mediaId(Number.MAX_SAFE_INTEGER), String(Number.MAX_SAFE_INTEGER));
	for (const item of [
		0,
		'0',
		'-5',
		1.5,
		'5.0',
		'1e5',
		null,
		true,
		'https://example.test/image.jpg',
		'123456789123456789123456',
		String(Number.MAX_SAFE_INTEGER + 1),
	]) {
		assert.equal(mediaId(item), '');
	}
});
test('dialog text editing keeps native Undo and Redo local without preventing Save', () => {
	const target = {
		nodeType: 1,
		namespaceURI: 'http://www.w3.org/1999/xhtml',
		localName: 'input',
		type: 'text',
	};
	let calls = 0;
	const event = {
		target,
		stopPropagation() {
			++calls;
		},
		preventDefault() {
			assert.fail('Native history must remain available.');
		},
	};
	for (const gesture of [
		{ ctrlKey: true, key: 'z' },
		{ metaKey: true, key: 'Z', shiftKey: true },
		{ ctrlKey: true, key: 'y', defaultPrevented: true },
	]) {
		localHistory({ ...event, ...gesture });
	}
	assert.equal(calls, 3);
	for (const gesture of [
		{ key: 'z' },
		{ metaKey: true, key: 's' },
		{ ctrlKey: true, altKey: true, key: 'z' },
		{ ctrlKey: true, key: 'z', target: { ...target, type: 'checkbox' } },
	])
		localHistory({ ...event, ...gesture });
	assert.equal(calls, 3);
	for (const editable of [
		{ localName: 'textarea' },
		{ localName: 'span', isContentEditable: true },
	]) {
		localHistory({ ...event, metaKey: true, key: 'z', target: { ...target, ...editable } });
	}
	assert.equal(calls, 5);
});
test('widget modals contain WordPress command search without capturing Save or text edits', () => {
	const previous = globalThis.wp;
	const keys = [];
	const event = (nativeEvent, defaultPrevented = false) => {
		const seen = [];
		dialogCommand({
			nativeEvent,
			defaultPrevented,
			preventDefault: () => seen.push('prevent'),
			stopPropagation: () => seen.push('stop'),
		});
		return seen;
	};
	let mapping = [{ modifier: 'primary', character: 'k' }];
	globalThis.wp = {
		data: {
			select: (store) => {
				assert.equal(store, 'core/keyboard-shortcuts');
				return {
					getAllShortcutKeyCombinations: (name) => {
						assert.equal(name, 'core/commands');
						return mapping;
					},
				};
			},
		},
		keycodes: {
			isKeyboardEvent: {
				primary: (input, key) => {
					keys.push(key);
					return input.key === key && input.metaKey && !input.shiftKey && !input.altKey;
				},
			},
		},
	};
	try {
		const command = { key: 'k', metaKey: true };
		assert.deepEqual(event(command), ['prevent', 'stop']);
		assert.deepEqual(event(command, true), ['stop']);
		assert.deepEqual(event({ key: 'k', ctrlKey: true }), []);
		assert.deepEqual(event({ ...command, shiftKey: true }), []);
		assert.deepEqual(event({ ...command, altKey: true }), []);
		assert.deepEqual(event({ ...command, key: 's' }), []);
		assert.deepEqual(event({ ...command, key: 'z' }), []);
		assert.deepEqual(event({ ...command, isComposing: true }), []);
		assert.deepEqual(event({ ...command, keyCode: 229 }), []);
		assert.deepEqual(keys, Array(7).fill('k'));
		mapping = [
			undefined,
			{ modifier: 'custom', character: 'k' },
			{ modifier: 'primary', character: 'j' },
		];
		assert.deepEqual(event(command), []);
		assert.deepEqual(event({ ...command, key: 'j' }), ['prevent', 'stop']);
		mapping = [];
		assert.deepEqual(event(command), []);
		globalThis.wp = {};
		assert.deepEqual(event(command), []);
	} finally {
		if (previous === undefined) delete globalThis.wp;
		else globalThis.wp = previous;
	}
});
