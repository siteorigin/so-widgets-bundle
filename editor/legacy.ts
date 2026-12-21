import { checked, get, record, scalar, set } from './model.ts';
import type { Instance } from './model.ts';

const sizes = ['height', 'padding', 'extra_top_padding', 'padding_sides', 'width'];
const unit = /^(?:px|em|rem|%|ex|pt|pc|vh|vw|vmin|vmax|cm|mm|in|ch|svh|lvh|dvh|cqw|lh)$/i;

/** Blog and Recent Posts used both a sentinel and an empty key for the site date. */
export function dateChoice(current: string, options: readonly (readonly string[])[]) {
	if (current !== 'default' || options.some(([key]) => key === current)) return current;
	return options.some(([key]) => key === '') ? '' : current;
}

/** Keep the selector in sync with the saved measurement without changing the input during typing. */
export function measurementUnit(slug: string, name: string, number: string, selector: unknown) {
	if (!/^-?(?:\d+|\d*\.\d+)$/.test(number)) return '';
	const saved = scalar(selector);
	if (unit.test(saved)) return saved;
	return slug === 'button' && ['font_size', 'padding', 'rounding'].includes(name) ? 'em' : '';
}

/**
 * Project older slide fields into the current controls only while editing.
 * Opening a widget never mutates its source. Clearing a control remains an
 * explicit choice even if the historical value is still in the document.
 */
export function slideFields(slug: string, source: Instance): Instance {
	if (!['hero', 'layout-slider', 'slider'].includes(slug)) return source;
	let result = source;
	const copy = (path: string, value: unknown) => {
		if (value === undefined || value === null) return;
		const fields = path.split('.');
		if (get(result, fields) === undefined) result = set(result, fields, value);
	};
	for (const key of ['speed', 'timeout', 'nav_color_hex', 'nav_style', 'nav_size'])
		copy('controls.' + key, source[key]);
	if (slug === 'slider') return result;
	const design = record(source.design);
	if (!Object.keys(record(source.layout)).length) {
		for (const key of [...sizes, 'height_responsive']) {
			const section = key === 'height_responsive' ? 'mobile' : 'desktop';
			if (design[key] !== '') copy('layout.' + section + '.' + key, design[key]);
			copy('layout.' + section + '.' + key + '_unit', design[key + '_unit']);
		}
		if (design.vertically_align !== undefined)
			copy('layout.vertically_align', checked(design.vertically_align));
	}
	for (const device of ['desktop', 'mobile']) {
		const path = 'layout.' + device + '.';
		const before = record(get(result, ['layout', device]));
		if (
			before.extra_top_padding !== undefined &&
			before.extra_top_padding !== '' &&
			before.padding_extra_top === undefined
		) {
			copy(path + 'padding_extra_top', before.extra_top_padding);
			copy(
				path + 'padding_extra_top_unit',
				before.extra_top_padding_unit ?? before.padding_unit,
			);
		}
		const values = record(get(result, ['layout', device]));
		for (const key of [
			'height',
			'height_responsive',
			'padding',
			'padding_sides',
			'padding_extra_top',
			'width',
		]) {
			const number = scalar(values[key]);
			const suffix = scalar(values[key + '_unit']);
			if (/^-?(?:\d+|\d*\.\d+)$/.test(number) && unit.test(suffix)) {
				result = set(result, ['layout', device, key], number + suffix);
			}
		}
	}
	return result;
}
