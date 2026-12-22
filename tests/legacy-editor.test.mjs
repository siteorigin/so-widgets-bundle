import assert from 'node:assert/strict';
import test from 'node:test';
import {
	builderSource,
	dateChoice,
	measurementUnit,
	measurementParts,
	selectChoice,
	slideFields,
} from '../editor/legacy.ts';

test('Only display a mapped selection when a key is absent and its replacement is offered', () => {
	const options = [
		['1', 'Forwards'],
		['-1', 'Backwards'],
	];
	const aliases = Object.freeze({ forward: '1', backward: '-1', other: '2' });
	assert.equal(selectChoice('backward', options, aliases), '-1');
	assert.equal(selectChoice('forward', options, aliases), '1');
	assert.equal(selectChoice('other', options, aliases), 'other');
	assert.equal(selectChoice('backward', options), 'backward');
	assert.equal(
		selectChoice('backward', [...options, ['backward', 'Custom']], aliases),
		'backward',
	);
	assert.equal(selectChoice('backward', options, {}), 'backward');
});

test('The site date sentinel is a display alias only when its exact choice is missing', () => {
	const choices = Object.freeze([
		['', 'Use the site date'],
		['Y-m-d', 'Year first'],
	]);
	assert.equal(dateChoice('default', choices), '');
	assert.equal(
		dateChoice('default', [...choices, ['default', 'Keep custom default']]),
		'default',
	);
	assert.equal(dateChoice('default', [['Y', 'Year']]), 'default');
	assert.equal(dateChoice('', choices), '');
	assert.equal(dateChoice('Y-m-d', choices), 'Y-m-d');
	assert.equal(dateChoice('d/m/Y', choices), 'd/m/Y');
});

test('Button selectors reflect historical em values while respecting separate units and explicit lengths', () => {
	assert.equal(measurementUnit('button', 'padding', '0.75', undefined), 'em');
	assert.equal(measurementUnit('button', 'font_size', '16', 'px'), 'px');
	assert.equal(measurementUnit('button', 'font_size', '1', 'rem'), 'rem');
	assert.equal(measurementUnit('button', 'font_size', '1em', 'px'), '');
	assert.equal(measurementUnit('button', 'font_size', '', 'rem'), '');
	assert.equal(measurementUnit('button', 'padding', '2', 'unknown'), 'em');
	assert.equal(measurementUnit('hero', 'padding', '0.75', undefined), '');
});

test('An extension can supply numeric measurements and stored unit selectors without a widget slug', () => {
	assert.equal(measurementUnit('', 'width', '44', '%'), '%');
	assert.equal(measurementUnit('', 'blur', '0.75', 'rem'), 'rem');
	assert.equal(measurementUnit('custom', 'blur', '14', 'em'), 'em');
	assert.equal(measurementUnit('', 'blur', '4em', 'px'), '');
	assert.equal(measurementUnit('', 'padding', '1', undefined), '');
	assert.equal(measurementUnit('', 'blur', '14', 'unknown'), '');
});

for (const slug of ['hero', 'layout-slider']) {
	test(slug + ' reads older design keys before editing without modifying the original', () => {
		const source = {
			design: {
				height: '344px',
				height_responsive: 210,
				height_responsive_unit: 'px',
				padding: '14px',
				extra_top_padding: 2.5,
				extra_top_padding_unit: 'rem',
				padding_sides: '0',
				width: 85,
				width_unit: 'vw',
				vertically_align: '1',
			},
			frames: [{ content: 'Saved content' }],
			nav_size: 38,
		};
		const snapshot = structuredClone(source);
		const form = slideFields(slug, source);
		assert.deepEqual(source, snapshot);
		assert.equal(form.controls.nav_size, 38);
		assert.equal(form.layout.desktop.height, '344px');
		assert.equal(form.layout.desktop.width, '85vw');
		assert.equal(form.layout.desktop.padding, '14px');
		assert.equal(form.layout.desktop.padding_extra_top, '2.5rem');
		assert.equal(form.layout.desktop.padding_sides, '0');
		assert.equal(form.layout.mobile.height_responsive, '210px');
		assert.equal(form.layout.vertically_align, true);
		assert.deepEqual(slideFields(slug, form), form);
		assert.equal(form.frames, source.frames);
	});
	test(slug + ' keeps intentional blanks and only fills an absent top padding', () => {
		const old = {
			design: { height: '344px', height_responsive: '220px', padding: '20px' },
			layout: {
				desktop: { height: '', padding: '' },
				mobile: { height_responsive: '', extra_top_padding: '6px' },
			},
		};
		const form = slideFields(slug, old);
		assert.equal(form.layout.desktop.height, '');
		assert.equal(form.layout.desktop.padding, '');
		assert.equal(form.layout.mobile.height_responsive, '');
		assert.equal(form.layout.mobile.padding_extra_top, '6px');
		form.layout.mobile.padding_extra_top = '';
		assert.equal(slideFields(slug, form).layout.mobile.padding_extra_top, '');
	});
}
test('a regular Slider keeps its design section and current controls', () => {
	const current = { design: { height: 260 }, controls: { nav_size: '' }, nav_size: 42 };
	assert.equal(slideFields('slider', current), current);
	assert.equal(slideFields('button', current), current);
});
test('Page Builder 2 layout fields retain wrapping, encoding and unrelated metadata', () => {
	const child = {
		widgets: [{ text: 'Line 1\nLine 2 \\ coast' }],
		grids: [],
		grid_cells: [],
		extra: { 0: 'First' },
	};
	const updated = { widgets: [{ text: 'Changed' }], grids: [], grid_cells: [] };
	const wrap = (data, depth) => {
		let output = data;
		while (depth-- > 0) output = JSON.stringify(output);
		return output;
	};
	for (const depth of [0, 1, 2]) {
		const direct = builderSource(wrap(child, depth));
		assert.deepEqual(JSON.parse(direct.text), child);
		assert.deepEqual(direct.write(updated), wrap({ ...child, ...updated }, depth));
		for (const nested of [0, 1, 2]) {
			const envelope = {
				panels_data: wrap(child, nested),
				supplementary: {},
				untouched: [1, 2],
			};
			const source = builderSource(wrap(envelope, depth));
			assert.equal(source.text, direct.text);
			assert.deepEqual(
				source.write(updated),
				wrap({ ...envelope, panels_data: wrap({ ...child, ...updated }, nested) }, depth),
			);
		}
	}
	assert.deepEqual(builderSource('').write(updated), updated);
	assert.deepEqual(builderSource([]).write(updated), updated);
	for (const unreadable of ['{broken', 'false', wrap(child, 3), { panels_data: 'not-json' }]) {
		assert.equal(builderSource(unreadable), undefined);
	}
});

test('Measurement controls remember defaults, sparse unit choices and saved suffixes', () => {
	const field = { type: 'measurement', default: '38px' };
	const original = measurementParts(field, '5em', 'px');
	assert.equal(original.selected, 'em');
	assert.equal(original.bare, false);
	assert.equal(original.number, '5');
	assert.equal(measurementParts(field, '12', '', original.selected).selected, 'em');
	assert.equal(measurementParts(field, '-.5', '', original.selected).bare, true);
	assert.equal(measurementParts(field, '', '', original.selected).selected, 'em');
	assert.equal(measurementParts(field, '-', '', 'rem').number, '');
	assert.equal(measurementParts(field, '0', '%').selected, '%');
	assert.equal(measurementParts(field, 'var(--gap)', 'px').number, '');
	assert.deepEqual(
		measurementParts(
			{ type: 'measurement', units: { 0: 'px', 3: 'vmin', 5: 'dvh' } },
			'7',
			'vmin',
		).units,
		['px', 'vmin', 'dvh'],
	);
	assert.equal(
		measurementParts({ type: 'measurement', default_unit: 'rem' }, '2', '').selected,
		'rem',
	);
	assert.equal(
		measurementParts({ type: 'measurement', default: '3em', default_unit: 'rem' }, '2', '')
			.selected,
		'em',
	);
	assert.deepEqual(measurementParts({ type: 'measurement' }, '2', '').units, [
		'px',
		'%',
		'in',
		'cm',
		'mm',
		'em',
		'rem',
		'pt',
		'pc',
		'ex',
		'ch',
		'vw',
		'vh',
		'vmin',
		'vmax',
	]);
});
