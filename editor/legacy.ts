import { checked, get, record, scalar, set } from './model.ts';
import type { Definition, Instance } from './model.ts';

const sizes = ['height', 'padding', 'extra_top_padding', 'padding_sides', 'width'];
const unit = /^(?:px|em|rem|%|ex|pt|pc|vh|vw|vmin|vmax|cm|mm|in|ch|svh|lvh|dvh|cqw|lh)$/i;

/** A saved label is a choice only when the schema still offers its replacement. */
export function selectChoice(
	current: string,
	options: readonly (readonly string[])[],
	aliases?: Record<string, string>,
) {
	if (!aliases || !Object.hasOwn(aliases, current) || options.some(([key]) => key === current))
		return current;
	const next = aliases[current];
	return options.some(([key]) => key === next) ? next : current;
}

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

const standardUnits = [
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
];
const length = /^(-?(?:\d+|\d*\.\d+))([a-z]+|%)?$/i;

/** Identify the active unit without replacing an authored measurement. */
export function measurementParts(field: Definition, text: string, saved: string, active = '') {
	const items =
		field.units && typeof field.units === 'object'
			? Object.values(field.units).filter(
					(item) => typeof item === 'string' && unit.test(item),
				)
			: [];
	const choices = items.length ? items : standardUnits;
	const match = text.match(length);
	const suffix = match?.[2]?.toLowerCase() || '';
	const standard = scalar(field.default).match(length)?.[2] || '';
	const selected =
		[suffix, active, saved, standard, field.default_unit || '', field.unit || ''].find(
			(item) =>
				unit.test(item) && (item === suffix || !items.length || choices.includes(item)),
		) ||
		choices[0] ||
		'px';
	return {
		selected,
		units: Array.from(new Set([...choices, selected])),
		number: match && (!suffix || unit.test(suffix)) ? match[1] : '',
		bare: !!match && !suffix,
	};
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
/** Decode only the builder envelope. Children may contain their own serialized widgets. */
function builderDocument(value: unknown) {
	let depth = 0;
	while (typeof value === 'string' && depth < 2) {
		if (!value.trim()) {
			value = {};
			break;
		}
		try {
			value = JSON.parse(value);
		} catch {
			return;
		}
		depth++;
	}
	if (Array.isArray(value) && !value.length) value = {};
	if (!value || typeof value !== 'object' || Array.isArray(value)) return;
	const data = record(value);
	return {
		data,
		encode(next: Instance): unknown {
			let result: unknown = next;
			for (let level = 0; level < depth; level++) result = JSON.stringify(result);
			return result;
		},
	};
}

/** Keep unknown outer settings and the original storage format when Page Builder 2 writes. */
export function builderSource(value: unknown) {
	const outer = builderDocument(value ?? {});
	if (!outer) return;
	const wrapped = Object.hasOwn(outer.data, 'panels_data');
	const layout = wrapped ? builderDocument(outer.data.panels_data) : outer;
	if (!layout) return;
	const text = Object.keys(layout.data).length ? JSON.stringify(layout.data) : '';
	return {
		text,
		write(updated: Instance): unknown {
			const encoded = layout.encode({ ...layout.data, ...updated });
			return wrapped ? outer.encode({ ...outer.data, panels_data: encoded }) : encoded;
		},
	};
}
