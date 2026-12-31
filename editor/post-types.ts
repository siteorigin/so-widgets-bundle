import type { Definition } from './model.ts';
import { changeQuery, queryItems, queryValues } from './model.ts';

/** Resolve the choices and the lookup scope from a single source. Opening
 * a field must not replace a saved type that may be temporarily missing. */
export function queryTypes(value: unknown, field: Definition, available: Record<string, string>) {
	const control = field.query_fields?.post_type;
	const declared = control?.options ?? available;
	const allowed = field.post_types;
	const restricted = !control?.remove && Array.isArray(allowed);
	const options = restricted
		? Object.fromEntries(
				Object.entries(declared).filter(
					([key]) => allowed.includes(key) && Object.hasOwn(available, key),
				),
			)
		: declared;
	const saved = queryValues(value).post_type;
	const current = queryItems(saved);
	const configured = queryItems(control?.default);
	const fallback = Object.hasOwn(options, 'post')
		? 'post'
		: Object.keys(options)[0] || (restricted ? '' : 'post');
	const legal = (key: string) => Object.hasOwn(options, key);
	let selected = current.length ? current : configured;
	if (restricted) selected = selected.filter(legal);
	if (!current.length && !selected.length && fallback) selected = [fallback];
	const missing = restricted ? current.filter((key) => !legal(key)) : [];
	const types = selected.join(',');
	// An implicit Page-only choice must be reflected by the preview count and
	// edits to other query controls, including the first change to a date.
	const initial =
		restricted && !current.length && selected.length
			? changeQuery(value, 'post_type', Array.isArray(saved) ? selected : types)
			: value;
	return {
		options,
		selected,
		fallback,
		types,
		missing,
		initial,
		multiple: Array.isArray(saved ?? control?.default),
	};
}
