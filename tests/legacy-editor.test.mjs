import assert from 'node:assert/strict';
import test from 'node:test';
import { slideFields } from '../editor/legacy.ts';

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
