import type { Definition, Instance, Row, Schema } from './model.ts';
import { checked, get, merge, record, rows, scalar, toggleEnabled } from './model.ts';

/** TinyMCE can leave a transient cursor bookmark in editor output. Do not
 * parse, reformat or strip authored HTML when this marker is missing. */
export function richSource(source: string): string {
	if (!source.includes('data-mce-type')) return source;
	return source.replace(
		/<span\b(?=[^>]*?\sdata-mce-type\s*=\s*["']bookmark["'])[^>]*>(?:\s|\u200b|\ufeff|&#(?:65279|8203|xfeff|x200b);)*<\/span\s*>/gi,
		'',
	);
}

function hasValue(value: unknown, field: Definition): boolean {
	if (field.type === 'checkbox') return checked(value);
	if (Array.isArray(value)) return value.length > 0;
	if (value && typeof value === 'object') return Object.keys(value).length > 0;
	return value === true || scalar(value).trim() !== '';
}

/** Check the underlying record. A closed accordion still owns its values,
 * while a disabled group and the template for a new row do not. */
export function requiredMessages(schema: Schema, root: Instance, visible: (path: Row) => boolean) {
	const problems = new Set<string>();
	function visit(fields: Schema, prefix: Row) {
		if (prefix.length > 24) return;
		for (const [name, field] of Object.entries(fields)) {
			if (!field || field.hidden || field.type === 'hidden') continue;
			const path = [...prefix, name];
			if (!visible(path)) continue;
			const value = get(root, path) ?? field.default;
			if (field.required && !hasValue(value, field)) {
				const custom = typeof field.required === 'string' ? field.required.trim() : '';
				problems.add(custom || field.label || name);
			}
			const children = field.fields;
			if (!children || (field.type === 'toggle' && !toggleEnabled(value, field.default)))
				continue;
			if (field.type === 'repeater') {
				rows(value).forEach((_, index) => visit(children, [...path, index]));
			} else visit(children, path);
		}
	}
	visit(schema, []);
	return [...problems];
}

/** An extension can update matching controls and leave unrelated add-on
 * values in place. Clone input records so a caller cannot mutate undo data. */
export function patchForm(root: Instance, schema: Schema, patch: unknown): Instance {
	const data = record(patch);
	const changes: Instance = {};
	for (const key of Object.keys(schema)) {
		if (!Object.hasOwn(data, key) || data[key] === undefined || schema[key]?.type === 'presets')
			continue;
		if (['constructor', 'prototype', '__proto__'].includes(key)) continue;
		changes[key] = data[key];
	}
	return merge(root, JSON.parse(JSON.stringify(changes)) as Instance);
}

export function conflictingMailbox(settings: unknown) {
	const fields = record(settings);
	const sender = scalar(fields.from).toLowerCase().trim();
	return (
		sender.length > 0 &&
		sender.includes('@') &&
		scalar(fields.to)
			.split(/[;,]/)
			.some((entry) => entry.trim().toLowerCase() === sender)
	);
}
