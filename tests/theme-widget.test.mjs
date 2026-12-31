import test from 'node:test';
import assert from 'node:assert/strict';
import { themeWidget } from '../editor/theme-widget.ts';

function mount(t) {
	const element = { id: 'customize-control-test' };
	const form = { dataset: { widgetClass: 'Social' }, closest: () => element };
	const host = { dataset: { sowClass: 'Social' }, closest: () => form };
	const value = { networks: [{ name: 'facebook', url: '/coast' }], extra: { 7: true } };
	const input = {
		name: 'siteorigin_settings_widget[1][_sow_data]',
		value: JSON.stringify(value),
	};
	function collect() {
		return {
			siteorigin_settings_widget: {
				1: { _sow_data: input.value, extension: 'preserve' },
				2: { _sow_data: 'unused' },
			},
		};
	}
	const control = {
		container: [element],
		params: { type: 'siteorigin-widget-setting' },
		setting: { get: () => value },
		getFormValues: collect,
	};
	const previous = globalThis.wp;
	t.after(() => {
		if (previous === undefined) delete globalThis.wp;
		else globalThis.wp = previous;
	});
	let ready;
	globalThis.wp = {
		customize: {
			control: (id, callback) => {
				assert.equal(id, 'test');
				ready = callback;
			},
		},
	};
	return { host, input, control, collect, value, ready: () => ready(control) };
}

test('site theme controls recover the live networks once, keeping other settings and extension fields', (t) => {
	const { host, input, control, collect, value, ready } = mount(t);
	const release = themeWidget(host, input);
	ready();
	const read = () => control.getFormValues().siteorigin_settings_widget;
	assert.deepEqual(read(), {
		1: { ...value, extension: 'preserve' },
		2: { _sow_data: 'unused' },
	});
	input.value = JSON.stringify({ networks: [] });
	assert.deepEqual(read()[1], { networks: [], extension: 'preserve' });
	for (const malformed of ['{', 'false', '']) {
		input.value = malformed;
		const result = read()[1];
		assert.deepEqual(result, { ...value, extension: 'preserve' });
		result.panels_info = {};
		assert(!Object.hasOwn(value, 'panels_info'));
	}
	release();
	assert.equal(control.getFormValues, collect);
});

test('regular widget forms, unrelated controls and late Customizer callbacks are untouched', (t) => {
	const { host, input, control, collect, ready } = mount(t);
	assert.equal(
		themeWidget(host, { ...input, name: 'widget-sow-button[1][_sow_data]' }),
		undefined,
	);
	assert.equal(themeWidget({ ...host, dataset: { sowClass: 'Other' } }, input), undefined);
	const unmount = themeWidget(host, input);
	unmount();
	ready();
	assert.equal(control.getFormValues, collect);
	control.params.type = 'widget_form';
	themeWidget(host, input);
	ready();
	assert.equal(control.getFormValues, collect);
	control.params.type = 'siteorigin-widget-setting';
	const release = themeWidget(host, input);
	ready();
	const nested = control.getFormValues;
	const later = function () {
		return nested.call(this);
	};
	control.getFormValues = later;
	release();
	assert.equal(control.getFormValues, later);
	assert.deepEqual(control.getFormValues(), collect());
});
