import { isHTML } from './dom.ts';
import type { Instance } from './model.ts';

type Form = HTMLElement | { 0?: HTMLElement };
type Snapshot = { widgetClass: string; id: string; values: Instance };
type EventState = { preventDefault(): void; isDefaultPrevented(): boolean };
type Dialog = { el?: HTMLElement };
type LegacyForms = {
	getWidgetFormValues?: (form: Form) => Instance | undefined;
	getWidgetFormSnapshot?: (form: Form) => Promise<Instance | undefined>;
	getWidgetIdBase?: (form: Form) => string;
	validateFields?: (form: Form) => boolean;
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
	}
}

// A live form can move between the parent document and an editor iframe.
// Keep its data on the React root without serializing field values into HTML.
const forms = new WeakMap<HTMLElement, Snapshot>();

export function trackForm(
	root: HTMLElement | null,
	widgetClass: string,
	id: string,
	values: Instance,
) {
	if (root && widgetClass && id) forms.set(root, { widgetClass, id, values });
}

function element(form: Form) {
	if (!form || typeof form !== 'object') return;
	return isHTML(form as HTMLElement) ? (form as HTMLElement) : (form as { 0?: HTMLElement })[0];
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

/** Keep the React editor usable on screens which do not load jQuery. */
export function bindValidation() {
	const $ = (window as Window & { jQuery?: JQuery }).jQuery;
	if (!$ || window.sowbForms?.validateFields) return;

	const validate = (form: Form): boolean => {
		const root = element(form);
		const state = snapshot(form);
		if (!root || !state) return true;
		const event = $.Event('sow_validate_widget_data');
		const result = $(document).triggerHandler(event, [true, $(root), state.id]);
		return result !== false && !event.isDefaultPrevented();
	};
	window.sowbForms = {
		getWidgetFormValues: values,
		getWidgetFormSnapshot: async (form) => values(form),
		getWidgetIdBase: (form) => snapshot(form)?.id || '',
		validateFields: validate,
		...window.sowbForms,
	};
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
