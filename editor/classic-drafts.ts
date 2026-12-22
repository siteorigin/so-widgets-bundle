import type { Definition, Instance, Schema } from './model.ts';

type Change = Record<string, unknown>;
type Edit = { baseline: string; patch: Change; time: number };
type Tab = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;
const slot = 'siteorigin.widgets.classic-edits.v2';
const lifetime = 5 * 60_000;
const capacity = 131072;
const keys = /^[a-zA-Z0-9_-]+$/;
const excluded =
	/pass(?:word|code|phrase|wd)|secret|token|credential|key$|licen[cs]e|privat|captcha|nonce|auth|user[_ -]?name|cookie|session|(?:^|[\s_-])(?:pass|user|email|headers?)(?:[\s_-]|$)/i;
const textTypes = new Set([
	'text',
	'textarea',
	'textarea_html',
	'tinymce',
	'number',
	'color',
	'checkbox',
	'radio',
	'select',
	'slider',
	'measurement',
	'multi-measurement',
	'multi_measurement',
	'link',
	'image-size',
	'image_size',
	'image_shape',
	'font',
	'icon',
	'media',
	'date',
	'time',
]);
const lists = new Set(['multi-select', 'checkboxes', 'order']);
function plain(value: unknown): value is Instance {
	return (
		value !== null &&
		typeof value === 'object' &&
		!Array.isArray(value) &&
		Object.getPrototypeOf(value) === Object.prototype
	);
}
function scalar(value: unknown): boolean {
	if (typeof value === 'number') return Number.isFinite(value);
	if (typeof value !== 'string') return value === null || typeof value === 'boolean';
	// A visible link or markup may itself contain a credential.
	return (
		value.length <= capacity &&
		!/(?:password|api[_-]?key|token|auth|nonce|secret|license|signature)\s*["']?\s*[:=]|https?:\/\/[^/:\s]+:[^/@\s]+@/i.test(
			value,
		)
	);
}
function schemaField(schema: Schema, key: string): Definition | undefined {
	if (
		!keys.test(key) ||
		['prototype', '__proto__', 'constructor'].includes(key) ||
		excluded.test(key)
	)
		return;
	if (Object.hasOwn(schema, key)) return schema[key].draft ? schema[key] : undefined;
	if (key === 'so_field_container_state') return { type: 'text' };
	const suffix = /^(.*)_(unit|selected_editor|fallback|width|height|enforce)$/.exec(key);
	if (
		suffix &&
		Object.hasOwn(schema, suffix[1]) &&
		schema[suffix[1]].draft &&
		!excluded.test(suffix[1])
	) {
		const type = schema[suffix[1]].type;
		if (suffix[2] === 'selected_editor' && type === 'tinymce') return { type: 'text' };
		if (suffix[2] === 'unit' && type === 'measurement') return { type: 'text' };
		if (suffix[2] === 'fallback' && type === 'media') return { type: 'link' };
		if (['image-size', 'image_size'].includes(type)) return { type: 'text' };
	}
}

/** Only changed, declared controls are eligible. Unknown data stays on the server. */
function acceptable(value: unknown, field: Definition, depth: number): boolean {
	if (depth > 10 || field.hidden || excluded.test(field.label || '')) return false;
	if (field.type === 'repeater' && field.fields && Array.isArray(value))
		return value.length <= 200 && value.every((row) => valid(row, field.fields!, depth + 1));
	if (field.fields && ['section', 'toggle', 'tabs'].includes(field.type))
		return valid(value, field.fields, depth + 1);
	if (
		Array.isArray(value) &&
		(lists.has(field.type) ||
			field.multiple ||
			['image_size', 'image-size'].includes(field.type))
	)
		return value.length <= 200 && value.every(scalar);
	return textTypes.has(field.type) && scalar(value);
}
function valid(patch: unknown, fields: Schema, depth = 0): patch is Change {
	return (
		plain(patch) &&
		Object.entries(patch).every(([key, value]) => {
			const field = schemaField(fields, key);
			return field && acceptable(value, field, depth);
		})
	);
}
function changes(before: Instance, next: Instance, fields: Schema): Change | undefined {
	const patch: Change = Object.create(null);
	for (const name of new Set([...Object.keys(before), ...Object.keys(next)])) {
		if (
			Object.is(before[name], next[name]) ||
			JSON.stringify(before[name]) === JSON.stringify(next[name])
		)
			continue;
		if (!Object.hasOwn(next, name)) return;
		const field = schemaField(fields, name);
		if (!field || !acceptable(next[name], field, 0)) return;
		patch[name] = next[name];
	}
	// Keep text controls independent of extensions that mutate input records.
	if (Object.keys(patch).length) {
		const json = JSON.stringify(patch);
		if (json.length <= capacity) return JSON.parse(json);
	}
}

function asSource(target: Instance, schema: Schema, patch: Instance) {
	for (const [key, value] of Object.entries(patch)) {
		const field = schema[key];
		if (field?.type === 'tinymce') target[key + '_selected_editor'] = 'html';
		if (!field?.fields) continue;
		if (Array.isArray(value)) {
			for (const row of value) if (plain(row)) asSource(row, field.fields, row);
		} else if (plain(value)) asSource(value, field.fields, value);
	}
}

function submittedForm(fields: Instance): Instance {
	const saved = { ...fields };
	// update() replaces this one marker on success.
	delete saved._sow_form_timestamp;
	return saved;
}
function sameValues(left: unknown, right: unknown): boolean {
	if (Object.is(left, right)) return true;
	if (Array.isArray(left))
		return (
			Array.isArray(right) &&
			left.length === right.length &&
			left.every((item, index) => sameValues(item, right[index]))
		);
	if (!plain(left) || !plain(right)) return false;
	return (
		Object.keys(left).length === Object.keys(right).length &&
		Object.keys(left).every(
			(key) => Object.hasOwn(right, key) && sameValues(left[key], right[key]),
		)
	);
}

/** Per-document working entries. The storage handoff is removed before use. */
export class ClassicDrafts {
	private readonly entries = new Map<string, Edit>();
	private readonly incoming = new Map<string, Edit>();
	private readonly sending = new Map<
		string,
		{ baseline: string; submitted: Instance; patch?: Change }
	>();
	private readonly scope: string;
	constructor(scope: string) {
		this.scope = scope;
	}
	forget(name: string) {
		this.entries.delete(name);
		this.incoming.delete(name);
		this.sending.delete(name);
	}
	// A successful save replaces the entire widget DOM. Input after the click
	// belongs to the next edit, even when it resets the just-submitted value.
	submit(name: string, baseline: string, value: Instance, schema: Schema) {
		this.forget(name);
		const fields = submittedForm(value);
		if (
			!this.scope ||
			!baseline ||
			!valid(fields, schema) ||
			JSON.stringify(fields).length > capacity
		)
			return;
		if (this.sending.size >= 12) this.sending.delete(this.sending.keys().next().value!);
		this.sending.set(name, { baseline, submitted: fields });
	}
	remember(name: string, baseline: string, source: Instance, current: Instance, schema: Schema) {
		this.entries.delete(name);
		this.incoming.delete(name);
		if (!this.scope || !baseline) return;
		const sending = this.sending.get(name);
		if (sending?.baseline === baseline)
			sending.patch = changes(sending.submitted, submittedForm(current), schema);
		const patch = changes(source, current, schema);
		if (!patch) return;
		if (this.entries.size >= 12) this.entries.delete(this.entries.keys().next().value!);
		this.entries.set(name, { baseline, patch, time: Date.now() });
	}
	offer(name: string, baseline: string, source: Instance, schema: Schema): Instance | undefined {
		const draft = this.entries.get(name) ?? this.incoming.get(name);
		const sending = this.sending.get(name);
		this.forget(name);
		if (!this.scope || !baseline) return;
		const patch =
			sending && sameValues(sending.submitted, submittedForm(source))
				? sending.patch
				: draft?.baseline === baseline
					? draft.patch
					: undefined;
		if (!valid(patch, schema) || !changes(source, { ...source, ...patch }, schema)) return;
		const restored = { ...source, ...patch };
		// Restored text is initially editable as source. Never instantiate a
		// rich editor from a tab handoff until the author chooses Visual.
		asSource(restored, schema, patch);
		return restored;
	}
	receive(storage: () => Tab) {
		try {
			const tab = storage();
			const json = tab.getItem(slot);
			if (json === null) return;
			tab.removeItem(slot);
			if (!this.scope || json.length > capacity) return;
			const payload = JSON.parse(json);
			if (!plain(payload) || payload.scope !== this.scope || !Array.isArray(payload.entries))
				return;
			for (const pair of payload.entries.slice(0, 12)) {
				if (!Array.isArray(pair) || pair.length !== 2) continue;
				const [name, draft] = pair;
				if (
					typeof name !== 'string' ||
					!plain(draft) ||
					typeof draft.baseline !== 'string' ||
					typeof draft.time !== 'number' ||
					!plain(draft.patch)
				)
					continue;
				const age = Date.now() - draft.time;
				if (age >= 0 && age <= lifetime)
					this.incoming.set(name, {
						baseline: draft.baseline,
						time: draft.time,
						patch: draft.patch,
					});
			}
		} catch {
			// Disabled storage and malformed input must not block editing.
		}
	}
	handoff(storage: () => Tab, persisted: boolean) {
		// BFCache retains this exact document and its input state.
		if (!this.scope || persisted || !this.entries.size) return;
		try {
			const entries = Array.from(this.entries.entries()).reverse();
			for (const [, entry] of entries) entry.time = Date.now();
			let json = JSON.stringify({ scope: this.scope, entries });
			while (entries.length && json.length > capacity) {
				entries.pop();
				json = JSON.stringify({ scope: this.scope, entries });
			}
			if (entries.length) storage().setItem(slot, json);
		} catch {
			// The current editor remains usable even if this tab is out of space.
		}
	}
}
