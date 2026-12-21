/**
 * Public editor contracts. All changes produce fresh objects so undo stacks,
 * repeated items and nested Page Builder values retain their own snapshots.
 */
import type { ComponentType } from 'react';

export type Instance = Record<string, unknown>;
export type Row = (string | number)[];
export type Definition = {
	type: string;
	label?: string;
	description?: string;
	placeholder?: string;
	default?: unknown;
	options?: Record<string, string | Record<string, string>>;
	fields?: Schema;
	multiple?: boolean;
	hidden?: boolean;
	min?: number;
	max?: number;
	step?: number;
	unit?: string;
	units?: string[];
	rows?: number;
	library?: string | string[];
	class?: string;
	required?: boolean;
	item_name?: string;
	presets?: Record<string, Instance>;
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
	widgets: Record<string, Widget>;
	fonts: string[];
	icons: string;
	families: Record<string, string>;
	images: string[];
	media: boolean;
	editor: boolean;
	postTypes: Record<string, string>;
}
declare global {
	interface Window {
		sowbConfig: Settings;
		SiteOriginWidgets: {
			Fields: ComponentType<Props>;
			hasWidget: (name: string) => boolean;
			widgets: Settings['widgets'];
		};
		SiteOriginPanels?: {
			LayoutField?: ComponentType<{ value: unknown; onChange: (value: unknown) => void }>;
		};
	}
}

export function scalar(value: unknown): string {
	return typeof value === 'string' || typeof value === 'number' ? String(value) : '';
}
export function checked(value: unknown): boolean {
	return [true, 1, '1', 'yes', 'on', 'true', 'enabled'].includes(value as string);
}
export function record(value: unknown): Instance {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
		? (value as Instance)
		: {};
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
	for (const [key, label] of Object.entries(field.options || {})) {
		if (label && typeof label === 'object') {
			for (const [sub, desc] of Object.entries(label))
				selections.push([sub, key + ' / ' + desc]);
		} else selections.push([key, scalar(label)]);
	}
	return selections;
}
export function queryValues(value: unknown): Instance {
	if (typeof value === 'string' && !value.trimStart().startsWith('{'))
		return Object.fromEntries(new URLSearchParams(value));
	return object(value);
}
export function changeQuery(value: unknown, key: string, input: string): unknown {
	if (value && typeof value === 'object') return { ...record(value), [key]: input };
	if (typeof value === 'string' && value.trimStart().startsWith('{'))
		return JSON.stringify({ ...object(value), [key]: input });
	const params = new URLSearchParams(scalar(value));
	if (input === '') params.delete(key);
	else params.set(key, input);
	return params.toString();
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
