/**
 * Public editor contracts. All changes produce fresh objects so undo stacks,
 * repeated items and nested Page Builder values retain their own snapshots.
 */
import type { ComponentType } from 'react';

export type Instance = Record<string, unknown>;
export type Row = (string | number)[];
export type Definition = {
	draft?: boolean;
	type: string;
	label?: string;
	description?: string;
	markup?: string;
	state?: unknown;
	placeholder?: string;
	default?: unknown;
	value_aliases?: Record<string, string>;
	options?: Record<string, string | Record<string, string> | { label: string; values: Instance }>;
	fields?: Schema;
	multiple?: boolean;
	select2?: boolean;
	input_css_classes?: string | string[];
	show_count?: boolean;
	readonly?: boolean;
	single?: boolean;
	published_only?: boolean;
	post_types?: string[];
	source?: string;
	date_type?: 'relative' | 'specific';
	ajax_data?: Record<string, string | number | boolean>;
	posts_limit?: boolean;
	query_fields?: Record<
		string,
		{
			label?: string;
			default?: unknown;
			remove?: boolean;
			options?: Record<string, string>;
			description?: string;
			placeholder?: string;
		}
	>;
	custom_size?: boolean;
	custom_size_enforce?: boolean;
	hidden?: boolean;
	min?: number;
	max?: number;
	step?: number;
	unit?: string;
	default_unit?: string;
	units?: string[] | Record<string, string>;
	rows?: number;
	visual?: Instance;
	media_buttons?: boolean;
	media_tools?: { target: string; html: string };
	quicktags_buttons?: string[];
	palettes?: string[] | false;
	alpha?: boolean;
	library?: string | string[];
	choose?: string;
	update?: string;
	title?: boolean;
	thumbnail_dimensions?: [number, number];
	image_search?: string | false;
	class?: string;
	builder_type?: string;
	required?: boolean | string;
	item_name?: string;
	presets?: Record<string, Instance>;
	values?: Record<string, Instance>;
	default_preset?: string;
	preset_scope?: 'widget' | 'siblings';
	preserve_custom?: boolean;
	repeater?: { field: string; setting: string };
	state_emitter?: unknown;
	state_handler?: unknown;
};
export type Schema = Record<string, Definition>;
export interface Widget {
	description: string;
	name: string;
	slug: string;
	id: string;
	blockName: string;
	icon: string;
	iconImage?: string;
	fields: Schema;
	active: boolean;
	defaults: Instance;
}
export type Props = {
	schema?: Schema;
	widgetClass?: string;
	value: Instance;
	onChange: (value: Instance) => void;
};
export interface Settings {
	classicDrafts?: string;
	ajax?: string;
	nonces?: { widgets?: string; images?: string };
	widgets: Record<string, Widget>;
	postId?: number;
	fonts: string[];
	palettes?: string[] | false;
	icons: string;
	families: Record<string, string>;
	iconStyles?: Record<string, Record<string, string>>;
	iconLibraries?: Record<string, Record<string, string | [string, string[]]>>;
	images: string[];
	media: boolean;
	editor: boolean;
	widgetArea?: boolean;
	postTypes: Record<string, string>;
}
declare global {
	interface Window {
		sowbConfig: Settings;
		SiteOriginWidgets: {
			Fields: ComponentType<Props>;
			analysis: (content: string) => string;
			hasWidget: (name: string) => boolean;
			widgets: Settings['widgets'];
		};
		SiteOriginPanels?: {
			preservesDetachedLayouts?: boolean;
			LayoutField?: ComponentType<{
				builderType?: string;
				value: unknown;
				onChange: (value: unknown) => void;
			}>;
		};
	}
}

export function scalar(value: unknown): string {
	return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
}
export function checked(value: unknown): boolean {
	return [true, 1, '1', 'yes', 'on', 'true', 'enabled'].includes(value as string);
}
/** Open/closed groups predate the explicit enabled flag. Honor a stored false. */
export function toggleEnabled(value: unknown, fallback?: unknown): boolean {
	const source = record(value);
	const defaults = record(fallback);
	const initial =
		defaults.enabled ?? defaults.state ?? defaults.so_field_container_state ?? fallback;
	const state =
		source.enabled ??
		source.state ??
		source.so_field_container_state ??
		(value != null && value !== '' && typeof value !== 'object' ? value : initial);
	return state === 'open' || checked(state);
}
export function toggleValue(value: unknown, enabled: boolean): Instance {
	return { ...record(value), enabled, so_field_container_state: enabled ? 'open' : 'closed' };
}
/** Only request a REST preview when JavaScript can address that exact attachment. */
export function mediaId(value: unknown): string {
	const text = scalar(value);
	if (!/^\d+$/.test(text)) return '';
	const id = Number(text);
	return Number.isSafeInteger(id) && id > 0 ? String(id) : '';
}

/** A PHP field submits CSV while widget data holds the same selections as numbers. */
export function mediaList(value: unknown): number[] {
	if (typeof value === 'string') {
		const list = value.trim();
		if (list.startsWith('[')) {
			try {
				value = JSON.parse(list);
			} catch {
				return [];
			}
		} else value = list.split(',');
	}
	const entries = Array.isArray(value) ? value : [value];
	return entries.map((entry) => Number(mediaId(scalar(entry).trim()))).filter(Boolean);
}

export function record(value: unknown): Instance {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
		? (value as Instance)
		: {};
}
/** An unreadable classic form must not be edited as a new empty instance. */
export function readForm(value: string): Instance | undefined {
	if (value === '') return {};
	try {
		const data: unknown = JSON.parse(value);
		if (Array.isArray(data)) return data.length ? undefined : {};
		return data !== null && typeof data === 'object' ? (data as Instance) : undefined;
	} catch {
		return undefined;
	}
}
export function object(value: unknown): Instance {
	if (typeof value === 'string') {
		try {
			return record(JSON.parse(value));
		} catch {
			return {};
		}
	}
	return record(value);
}
export function rows(value: unknown): Instance[] {
	return (Array.isArray(value) ? value : Object.values(record(value))).map(record);
}
/** A copy is a new item, with no claim to any saved settings row. */
export function duplicateRow(value: Instance, fields: Schema, depth = 0): Instance {
	const next = { ...value };
	delete next._sow_password_row;
	for (const [name, field] of Object.entries(fields)) {
		const item = value[name];
		if (field.type === 'password') {
			delete next[name];
		} else if (depth < 24 && field.fields && item && typeof item === 'object') {
			const child = (row: unknown) =>
				row === record(row) ? duplicateRow(row as Instance, field.fields!, depth + 1) : row;
			if (field.type === 'repeater') {
				next[name] = Array.isArray(item)
					? item.map(child)
					: Object.fromEntries(
							Object.entries(item).map(([key, row]) => [key, child(row)]),
						);
			} else if (['section', 'widget', 'toggle', 'tabs'].includes(field.type))
				next[name] = child(item);
		}
	}
	return next;
}
/** Older order fields can contain CSV, a sparse list or serialized JSON.
 * Keep repeated slots, because a stored headline can show one twice. */
export function ordered(value: unknown, options: string[]): string[] {
	let raw = value;
	if (typeof raw === 'string' && /^[\[{]/.test(raw.trim())) {
		try {
			raw = JSON.parse(raw);
		} catch {
			raw = [];
		}
	}
	const items =
		typeof raw === 'string'
			? raw.split(',')
			: Array.isArray(raw)
				? raw
				: Object.entries(record(raw))
						.filter(([key]) => /^(0|[1-9]\d*)$/.test(key))
						.map(([, item]) => item);
	const selected = items
		.map((item) => scalar(item).trim())
		.filter((key) => options.includes(key));
	return selected.length ? selected : options;
}
export function keys(value: unknown): string[] {
	if (Array.isArray(value)) return value.map(scalar);
	if (value && typeof value === 'object')
		return Object.entries(record(value))
			.filter(([, item]) => checked(item))
			.map(([key]) => key);
	return scalar(value) ? [scalar(value)] : [];
}

function valid(key: string | number) {
	return !['constructor', '__proto__', 'prototype'].includes(String(key));
}
export function get(root: Instance, path: Row) {
	return path.reduce<unknown>((parent, key) => {
		if (typeof key === 'number') return rows(parent)[key];
		const container = record(parent);
		return valid(key) && Object.hasOwn(container, key) ? container[key] : undefined;
	}, root);
}
export function set(root: Instance, path: Row, value: unknown): Instance {
	const [key, ...tail] = path;
	if (key === undefined) return record(value);
	if (!valid(key) || typeof key !== 'string') return root;
	if (!tail.length) return { ...root, [key]: value };
	if (typeof tail[0] === 'number') {
		const list = rows(root[key]);
		const index = tail[0];
		if (index < 0 || index >= list.length) return root;
		list[index] = set(list[index], tail.slice(1), value);
		return { ...root, [key]: list };
	}
	return { ...root, [key]: set(record(root[key]), tail, value) };
}
export function merge(source: Instance, changes: Instance): Instance {
	const next = { ...source };
	for (const [key, value] of Object.entries(changes)) {
		if (!valid(key)) continue;
		next[key] =
			value && typeof value === 'object' && !Array.isArray(value)
				? merge(record(source[key]), record(value))
				: value;
	}
	return next;
}
export function move<T>(items: T[], from: number, to: number): T[] {
	if (from < 0 || to < 0 || from >= items.length || to >= items.length || from === to)
		return items;
	const next = items.slice();
	next.splice(to, 0, ...next.splice(from, 1));
	return next;
}
export function mediaItem(setting: string, id: number, url: string) {
	const path = setting.split('.');
	return set(set({}, path, id), [...path.slice(0, -1), path[path.length - 1] + '_fallback'], url);
}
export function choices(field: Definition): [string, string][] {
	const selections: [string, string][] = [];
	const options = field.options || {};
	if (field.type === 'presets' && !Object.keys(options).length) {
		return Object.keys(field.presets || field.values || {}).map((key) => [key, humanize(key)]);
	}
	for (const [key, label] of Object.entries(options)) {
		if (field.type === 'presets' && label && typeof label === 'object' && 'label' in label)
			selections.push([key, scalar(label.label)]);
		else if (label && typeof label === 'object') {
			for (const [sub, desc] of Object.entries(label))
				selections.push([sub, key + ' / ' + desc]);
		} else selections.push([key, scalar(label)]);
	}
	return selections;
}
/** Legacy options contain root-level updates. Inline add-on schemas may target a single repeated item. */
export function applyPreset(root: Instance, path: Row, field: Definition, key: string): Instance {
	const option = record(record(field.options)[key]);
	const changes = record(field.presets?.[key] || field.values?.[key] || option.values);
	const scope = field.preset_scope || (option.values ? 'widget' : 'siblings');
	const parent = scope === 'widget' ? [] : path.slice(0, -1);
	const target = record(get(root, parent));
	// Switching networks should retain a custom link or brand color. Update only
	// untouched defaults and controls omitted from a new row.
	if (field.preserve_custom) {
		const previous = record(field.presets?.[scalar(get(root, path))]);
		const untouched: Instance = {};
		for (const [name, next] of Object.entries(changes)) {
			if (target[name] === undefined || target[name] === previous[name])
				untouched[name] = next;
		}
		return set(set(root, parent, merge(target, untouched)), path, key);
	}
	return set(set(root, parent, merge(target, changes)), path, key);
}

/** Materialize defaults only when creating a widget or a repeated item. Blanks are intentional. */
export function newDefaults(fields: Schema, initial: Instance = {}, path: Row = []): Instance {
	if (path.length > 24) return initial;
	let value = initial;
	for (const [name, field] of Object.entries(fields)) {
		const current = [...path, name];
		if (get(value, current) === undefined) {
			if (field.type === 'presets' && field.default_preset) {
				value = applyPreset(value, current, field, field.default_preset);
			} else if (field.default !== undefined) {
				value = set(value, current, field.default);
			}
		}
		if (field.type === 'toggle' && field.fields) {
			const source = get(value, current);
			value = set(
				value,
				current,
				toggleValue(source, toggleEnabled(source, field.default ?? field.state)),
			);
		}
		if (field.fields && ['section', 'widget', 'tabs', 'toggle'].includes(field.type)) {
			value = newDefaults(field.fields, value, current);
		}
	}
	return value;
}

// Match Queries::decode. Keep the caller's separator when a neighboring
// setting is edited. A delimiter inside a percent-encoded value is data.
function queryParts(text: string) {
	return text.split(
		/(&amp;(?=[A-Za-z0-9_-]+(?:(?:\[|%5[Bb])[A-Za-z0-9_-]*(?:\]|%5[Dd])){0,12}=)|&)/,
	);
}

export function queryText(text: string) {
	return text.includes('&amp;')
		? queryParts(text)
				.filter((_, index) => index % 2 === 0)
				.join('&')
		: text;
}

/**
 * Read the nested PHP bracket notation used by classic query forms.
 * Dense, numeric groups become arrays. Mixed relation/rule groups remain
 * objects. Never assign through inherited keys, including in extension data.
 */
function parameters(source: string): Instance {
	const root: Instance = {};
	const next = new WeakMap<Instance, number>();
	for (const [name, value] of new URLSearchParams(queryText(source.trimStart()))) {
		const match = /^([^[\]]+)((?:\[[^[\]]*\]){0,12})$/.exec(name);
		if (!match) continue;
		const path = [
			match[1],
			...Array.from(match[2].matchAll(/\[([^[\]]*)\]/g), (slot) => slot[1]),
		];
		if (!path.every(valid)) continue;
		let parent = root;
		for (let index = 0; index < path.length; index++) {
			const key = path[index] || String(next.get(parent) || 0);
			if (/^\d{1,9}$/.test(key))
				next.set(parent, Math.max(next.get(parent) || 0, Number(key) + 1));
			if (index === path.length - 1) parent[key] = value;
			else {
				if (!Object.hasOwn(parent, key) || typeof parent[key] !== 'object')
					parent[key] = {};
				parent = parent[key] as Instance;
			}
		}
	}
	const hydrate = (value: unknown): unknown => {
		if (value === null || typeof value !== 'object') return value;
		const entries = Object.entries(value);
		return entries.every(([key], i) => key === String(i))
			? entries.map(([, item]) => hydrate(item))
			: Object.fromEntries(entries.map(([key, item]) => [key, hydrate(item)]));
	};
	return Object.fromEntries(Object.entries(root).map(([key, item]) => [key, hydrate(item)]));
}
export function queryValues(value: unknown): Instance {
	if (typeof value === 'string' && !value.trimStart().startsWith('{')) return parameters(value);
	return object(value);
}

/** Only rewrite the properties the editor touched. Embedded query strings
 * and extension data retain their precise level of percent encoding. */
export function patchQuery(value: unknown, changes: Instance): unknown {
	const keys = Object.keys(changes).filter((key) => valid(key) && /^[a-zA-Z0-9_-]+$/.test(key));
	const text = typeof value === 'string' ? value.trimStart() : '';
	if ((value && typeof value === 'object') || text.startsWith('{')) {
		const updated = { ...queryValues(value) };
		for (const key of keys) {
			if (changes[key] === undefined) delete updated[key];
			else updated[key] = changes[key];
		}
		return text.startsWith('{') ? JSON.stringify(updated) : updated;
	}
	const args = new URLSearchParams();
	const add = (key: string, item: unknown, depth: number) => {
		if (item == null || depth > 12) return;
		if (typeof item === 'object') {
			for (const [name, child] of Object.entries(item)) {
				if (valid(name) && !/[[\]]/.test(name))
					add(key + '[' + name + ']', child, depth + 1);
			}
		} else if (typeof item === 'boolean') args.append(key, item ? '1' : '0');
		else args.append(key, scalar(item));
	};
	for (const key of keys) {
		if (changes[key] !== '' || key === 'meta_value') add(key, changes[key], 0);
	}
	const parts = queryParts(text.replace(/^\?/, ''));
	let preserved = '';
	let separator = '&';
	for (let index = 0; index < parts.length; index += 2) {
		const pair = parts[index];
		if (!pair) continue;
		if (index) separator = parts[index - 1];
		const raw = new URLSearchParams(pair).keys().next().value || '';
		if (!keys.includes(raw.split('[', 1)[0])) preserved += (preserved ? separator : '') + pair;
	}
	const added = args.toString();
	if (added) preserved += (preserved ? separator : '') + added.split('&').join(separator);
	return (text.startsWith('?') ? '?' : '') + preserved;
}
export function changeQuery(value: unknown, key: string, input: unknown): unknown {
	return patchQuery(value, { [key]: input });
}

/** Preserve the compact "category:coast,garden" notation when a selected
 * term is removed. Each returned entry is independent of its predecessor. */
export function queryItems(input: unknown, terms = false): string[] {
	const entries = Array.isArray(input) ? input.map(scalar) : scalar(input).split(',');
	const result: string[] = [];
	let taxonomy = 'category';
	for (const entry of entries) {
		const part = entry.trim();
		if (!part) continue;
		if (terms && part.includes(':')) taxonomy = part.slice(0, part.indexOf(':')).trim();
		const key = terms ? taxonomy + ':' + part.slice(part.indexOf(':') + 1).trim() : part;
		if (!result.includes(key)) result.push(key);
	}
	return result;
}
export function humanize(text: string) {
	return text.replaceAll(/[-_]+/g, ' ').replace(/^\p{L}/u, (c) => c.toUpperCase());
}
export function itemName(item: Instance): string {
	const source = { ...record(item.widget), ...record(item.button), ...item };
	for (const key of [
		'title',
		'label',
		'name',
		'headline',
		'text',
		'content',
		'value',
		'subject',
		'type',
		'image_fallback',
	]) {
		const value = scalar(source[key])
			.trim()
			.replace(/<[^>]*>/g, '')
			.replace(/\s+/g, ' ');
		if (value)
			return key === 'image_fallback' ? value.split('/').pop() || '' : value.slice(0, 72);
	}
	return '';
}
