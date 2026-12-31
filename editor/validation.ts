import { isHTML } from './dom.ts';
import type { Instance, Schema, Row } from './model.ts';
import { patchForm, requiredMessages, richSource } from './form-data.ts';

import {
	displayNotice,
	element,
	fetchWidgetVariable,
	getContainerFieldId,
	getWidgetFieldVariable,
} from './form-extensions.ts';
import type { Form } from './form-extensions.ts';
type Snapshot = {
	root: HTMLElement;
	widgetClass: string;
	id: string;
	values: Instance;
	schema: Schema;
	visible: (path: Row) => boolean;
	update: (value: Instance) => void;
};
type Flusher = (field: Form, options: Instance) => unknown;
type EventState = { preventDefault(): void; isDefaultPrevented(): boolean };
type Dialog = { el?: HTMLElement };
type LegacyForms = {
	displayNotice?: typeof displayNotice;
	fetchWidgetVariable?: typeof fetchWidgetVariable;
	getContainerFieldId?: typeof getContainerFieldId;
	getWidgetFieldVariable?: typeof getWidgetFieldVariable;
	getWidgetFormValues?: (form: Form) => Instance | undefined;
	getWidgetFormSnapshot?: (form: Form, options?: Instance) => Promise<Instance | undefined>;
	setWidgetFormValues?: (
		form: Form,
		changes: unknown,
		skipMissing?: boolean,
		triggerChange?: boolean,
	) => void;
	registerFieldFlusher?: (type: string, callback: Flusher) => void;
	flushWidgetForm?: (form: Form, options?: Instance) => Promise<void>;
	sanitizeTinyMCEContent?: (text: string) => string;
	isEnter?: (event: KeyboardEvent, triggerClick?: boolean) => boolean;
	getWidgetIdBase?: (form: Form) => string;
	validateFields?: (form: Form, showPrompt?: boolean) => boolean;
};
type JQuery = {
	(target: HTMLElement | Document): {
		0?: HTMLElement;
		on(
			name: string,
			callback: (
				event: EventState,
				data: unknown,
				widget: unknown,
				id: unknown,
				view?: Dialog,
			) => boolean | void,
		): void;
		triggerHandler(event: EventState, args: unknown[]): unknown;
	};
	Event(name: string): EventState;
};

declare global {
	interface Window {
		sowbForms?: LegacyForms;
		_widgetFieldFlushers?: Record<string, Flusher>;
	}
}

// A live form can move between the parent document and an editor iframe.
// Keep its data on the React root without serializing field values into HTML.
const forms = new WeakMap<HTMLElement, Snapshot>();
const callbacks: Record<string, Flusher> = Object.create(null);

export function rememberForm(root: HTMLElement | null, values: Instance) {
	const entry = root && forms.get(root);
	if (entry) entry.values = values;
}

export function trackForm(
	root: HTMLElement | null,
	widgetClass: string,
	id: string,
	values: Instance,
	schema: Schema,
	visible: (path: Row) => boolean,
	update: (value: Instance) => void,
) {
	if (root && widgetClass && id) {
		forms.set(root, { root, widgetClass, id, values, schema, visible, update });
		connectCanvas(root);
	}
}

function snapshot(form: Form, widgetClass?: string): Snapshot | undefined {
	const parent = element(form);
	if (!parent) return;
	const root = forms.get(parent);
	if (root) return !widgetClass || root.widgetClass === widgetClass ? root : undefined;
	// A non-Widgets plugin may include a nested form of its own. Never
	// validate another widget just because it shares an ancestor modal.
	for (const child of parent.querySelectorAll<HTMLElement>('.sowb-form')) {
		const found = forms.get(child);
		if (found && (!widgetClass || found.widgetClass === widgetClass)) return found;
	}
}

function values(form: Form) {
	const state = snapshot(form);
	return state && (JSON.parse(JSON.stringify(state.values)) as Instance | undefined);
}

function register(type: string, callback: Flusher) {
	if (
		typeof type !== 'string' ||
		!/^[a-zA-Z0-9_-]+$/.test(type) ||
		typeof callback !== 'function'
	)
		return;
	callbacks[type] = callback;
}

function jquery(host: HTMLElement) {
	const local = host.ownerDocument.defaultView as (Window & { jQuery?: JQuery }) | null;
	return local?.jQuery || (window as Window & { jQuery?: JQuery }).jQuery;
}

register('tinymce', (form) => {
	const holder = element(form)?.querySelector<HTMLElement>('.sowb-visual, .sowb-rich textarea');
	const Event = holder?.ownerDocument.defaultView?.Event;
	if (holder && Event) holder.dispatchEvent(new Event('sowb:flush'));
});

async function flush(form: Form, options: Instance = {}) {
	const state = snapshot(form);
	if (!state) return;
	const signal = options?.signal as AbortSignal | undefined;
	const cancelled = () => signal?.reason ?? new DOMException('The editor closed.', 'AbortError');
	if (signal?.aborted) throw cancelled();
	const $ = jquery(state.root);
	const tasks: unknown[] = [];
	for (const field of state.root.querySelectorAll<HTMLElement>('[data-sow-field-type]')) {
		if (field.closest('.sowb-form') !== state.root) continue;
		const notify = callbacks[field.dataset.sowFieldType || ''];
		if (typeof notify === 'function')
			tasks.push(
				Promise.resolve().then(() => {
					if (!signal?.aborted && field.isConnected !== false)
						return notify($ ? $(field) : field, options);
				}),
			);
	}
	const complete = Promise.all(tasks);
	if (!signal?.addEventListener) {
		await complete;
		return;
	}
	let cancel: () => void = () => {};
	const closed = new Promise<never>((resolve, reject) => {
		cancel = () => reject(cancelled());
		signal.addEventListener('abort', cancel, { once: true });
	});
	try {
		await Promise.race([complete, closed]);
	} finally {
		signal.removeEventListener('abort', cancel);
	}
}

function assign(form: Form, patch: unknown) {
	const state = snapshot(form);
	if (!state || state.root.isConnected === false) return;
	const next = patchForm(state.values, state.schema, patch);
	state.values = next;
	state.update(next);
}

function validate(form: Form, showPrompt = true): boolean {
	const root = element(form);
	const state = snapshot(form);
	if (!root || !state) return true;
	const $ = (window as Window & { jQuery?: JQuery }).jQuery;
	if ($) {
		const event = $.Event('sow_validate_widget_data');
		const result = $(document).triggerHandler(event, [true, $(root), state.id]);
		if (result === false || event.isDefaultPrevented()) return false;
	}
	const missing = requiredMessages(state.schema, state.values, state.visible);
	if (!missing.length) return true;
	if (!showPrompt) return false;
	return window.confirm(
		[
			wp.i18n.__('Some required fields are empty.', 'so-widgets-bundle'),
			...missing,
			wp.i18n.__('Save anyway?', 'so-widgets-bundle'),
		].join('\n'),
	);
}

const bridge: LegacyForms = {
	displayNotice,
	fetchWidgetVariable,
	getContainerFieldId,
	getWidgetFieldVariable,
	getWidgetFormValues: values,
	getWidgetFormSnapshot: async (form, options) => {
		const initial = snapshot(form);
		await flush(form, options);
		const latest = snapshot(form);
		if (
			!initial ||
			!latest ||
			initial.root !== latest.root ||
			initial.widgetClass !== latest.widgetClass
		)
			return;
		return values(form);
	},
	getWidgetIdBase: (form) => snapshot(form)?.id || '',
	setWidgetFormValues: assign,
	registerFieldFlusher: register,
	flushWidgetForm: flush,
	sanitizeTinyMCEContent: richSource,
	validateFields: validate,
	isEnter(event, triggerClick = false) {
		if (event.key !== 'Enter' && event.keyCode !== 13) return false;
		if (triggerClick && isHTML(event.currentTarget)) {
			event.preventDefault();
			event.currentTarget.click();
		}
		return true;
	},
};

/** Only the same-origin WordPress editor canvas receives the bridge. */
export function connectCanvas(node: HTMLElement) {
	const view = node.ownerDocument.defaultView;
	if (!view || view === window || view.frameElement?.getAttribute('name') !== 'editor-canvas')
		return;
	if (!view.sowbForms) view.sowbForms = bridge;
	if (!view.sow_field_javascript_variables && window.sow_field_javascript_variables)
		view.sow_field_javascript_variables = window.sow_field_javascript_variables;
	if (!view._widgetFieldFlushers) view._widgetFieldFlushers = callbacks;
}

/** Keep the React editor usable on screens which do not load jQuery. */
export function bindValidation() {
	const $ = (window as Window & { jQuery?: JQuery }).jQuery;
	if (window.sowbForms?.validateFields) return;
	window.sowbForms = { ...bridge, ...window.sowbForms };
	window._widgetFieldFlushers = callbacks;
	if (!$) return;
	$(document).on('close_dialog_validation.sowb', (event, data, widget, id, view) => {
		if (!view?.el || typeof widget !== 'string' || !widget) return;
		const state = snapshot(view.el, widget);
		if (!state || snapshot(view.el) !== state) return;
		if (!validate(view.el)) {
			event.preventDefault();
			return false;
		}
		// Preserve any earlier handler's return value.
	});
	document.addEventListener(
		'click',
		(event) => {
			if (!isHTML(event.target)) return;
			const form = event.target
				.closest('.widget-control-save')
				?.closest('.widget')
				?.querySelector<HTMLElement>('.widget-content');
			if (form && !validate(form)) {
				event.preventDefault();
				event.stopPropagation();
			}
		},
		true,
	);
}
