import { isHTML } from './dom.ts';
import type { Instance } from './model.ts';

export type Form = HTMLElement | { 0?: HTMLElement };
type Wrapper = { data: (key: string, value?: string) => unknown };
type NoticeAction = {
	label?: string;
	url?: string;
	callback?: (notice: HTMLElement | Wrapper) => void;
};
declare global {
	interface Window {
		sow_field_javascript_variables?: Instance;
		sowVars?: Instance;
	}
}

export function element(form: Form) {
	if (!form || typeof form !== 'object') return;
	const current = isHTML(form as HTMLElement) ? form : (form as { 0?: HTMLElement })[0];
	if (isHTML(current as HTMLElement)) return current as HTMLElement;
}

function wrapped(node: HTMLElement) {
	const local = node.ownerDocument.defaultView as
		(Window & { jQuery?: (node: HTMLElement) => Wrapper }) | null;
	const jq =
		local?.jQuery || (window as Window & { jQuery?: (node: HTMLElement) => Wrapper }).jQuery;
	return jq?.(node);
}

const seen = new WeakMap<HTMLElement, string>();
const counters = new Map<string, number>();

/** A node keeps its identifier even when its repeater order changes. */
export function getContainerFieldId(field: Form, type: string, selector: string): string | false {
	const child = element(field);
	if (!child || !selector) return false;
	const query =
		selector === '.siteorigin-widget-field-repeater-item'
			? selector + ',.sowb-item'
			: selector === '.siteorigin-widget-widget'
				? selector + ',[data-sowb-widget]'
				: selector;
	let parent: HTMLElement | null;
	try {
		parent = child.closest<HTMLElement>(query);
	} catch {
		return false;
	}
	if (!parent) return false;
	const previous = seen.get(parent);
	if (previous) return previous;
	const container = wrapped(parent);
	const declared = container?.data('field-id') ?? parent.dataset.fieldId;
	const count = (counters.get(type) || 0) + 1;
	const id =
		(typeof declared === 'string' && declared) ||
		(typeof declared === 'number' ? String(declared) : String(count));
	counters.set(type, Math.max(count, Number.isSafeInteger(Number(id)) ? Number(id) : 0));
	seen.set(parent, id);
	container?.data('field-id', id);
	return id;
}

function own(record: unknown, key: string) {
	if (!record || typeof record !== 'object' || !Object.prototype.hasOwnProperty.call(record, key))
		return;
	return (record as Instance)[key];
}

/** PHP publishes these per definition. Repeater numbers belong to the DOM instance. */
export function getWidgetFieldVariable(widget: string, name: string, key: string) {
	let current = own(window.sow_field_javascript_variables, widget);
	if (!current || !name) return;
	const names = Array.from(name.matchAll(/(?:^|\[)([^\[\]]+)\]?/g), (match) => match[1]);
	if (names[0]?.startsWith('widget-') || (!own(current, names[0]) && names.length > 1))
		names.shift();
	for (const part of names) {
		const step = own(current, part);
		if (step === undefined && /^(?:[0-9]+|#.+#|__i__|_id_)$/.test(part)) continue;
		current = step;
	}
	return own(current, key);
}

const pending = new Map<string, Promise<Instance | undefined>>();

async function request(widget: string, key: string) {
	const nonce = window.sowbConfig?.nonces?.widgets;
	const ajax = window.sowbConfig?.ajax;
	if (!nonce || !ajax) return;
	const target = new URL(ajax, window.location.href);
	if (target.origin !== window.location.origin) return;
	const response = await fetch(target, {
		method: 'POST',
		mode: 'same-origin',
		credentials: 'same-origin',
		redirect: 'error',
		body: new URLSearchParams({
			action: 'sow_get_javascript_variables',
			widget,
			key,
			_widgets_nonce: nonce,
		}),
	});
	if (!response.ok) return;
	const result: unknown = await response.json();
	if (
		!result ||
		typeof result !== 'object' ||
		Array.isArray(result) ||
		own(result, 'success') === false
	)
		return;
	const table = window.sowVars || (window.sowVars = Object.create(null) as Instance);
	Object.defineProperty(table, widget, {
		value: result,
		enumerable: true,
		configurable: true,
		writable: true,
	});
	return result as Instance;
}

/** One request supplies all current variables for this widget class. */
export function fetchWidgetVariable(key: string, widget: string, done: (value: unknown) => void) {
	if (typeof done !== 'function') return;
	const cached = own(window.sowVars, widget);
	if (cached && typeof cached === 'object') {
		done(own(cached, key));
		return;
	}
	const task =
		pending.get(widget) ||
		request(widget, key)
			.catch(() => undefined)
			.finally(() => pending.delete(widget));
	pending.set(widget, task);
	void task.then((data) => done(own(data, key)));
}

function noticeLink(url: string | undefined, base: string) {
	if (!url) return '';
	try {
		if (['http:', 'https:', 'mailto:'].includes(new URL(url, base).protocol)) return url;
	} catch {
		/* An incomplete local URL can still have an action. */
	}
	return '';
}

/** Inserts plain text and native controls into this form's own document. */
export function displayNotice(
	container: Form,
	title: string,
	message: string,
	buttons?: NoticeAction[] | Record<string, NoticeAction>,
	before?: Form,
) {
	const root = element(container);
	if (!root) return;
	const doc = root.ownerDocument;
	const notice = doc.createElement('div');
	notice.className = 'siteorigin-widget-form-notification';
	notice.setAttribute('role', 'status');
	const header = doc.createElement('span');
	header.textContent = title || '';
	notice.append(header);
	for (const action of Object.values(buttons || {})) {
		if (!action?.label) continue;
		const url = noticeLink(action.url, doc.baseURI);
		const control = doc.createElement(url ? 'a' : 'button');
		if (url) {
			control.setAttribute('href', url);
			control.setAttribute('target', '_blank');
			control.setAttribute('rel', 'noopener noreferrer');
		} else control.setAttribute('type', 'button');
		control.className = 'button button-small';
		control.textContent = action.label;
		if (typeof action.callback === 'function') {
			control.addEventListener('click', () => action.callback?.(wrapped(notice) || notice));
		}
		notice.append(control);
	}
	if (message) {
		const body = doc.createElement('div');
		const detail = doc.createElement('small');
		detail.textContent = message;
		body.append(detail);
		notice.append(body);
	}
	const next = before && element(before);
	if (next && next !== root && root.contains(next)) next.before(notice);
	else root.prepend(notice);
}

/**
 * Let any local editor process a link shortcut first. Otherwise the command
 * palette can open behind an existing modal and dismiss a draft or picker.
 * Use WordPress's platform modifier so macOS Control+K still edits a line.
 */
export function dialogCommand(event: {
	nativeEvent: KeyboardEvent;
	defaultPrevented: boolean;
	preventDefault: () => void;
	stopPropagation: () => void;
}) {
	const key = event.nativeEvent;
	if (key.isComposing || key.keyCode === 229) return;
	const shortcuts = wp.data?.select?.('core/keyboard-shortcuts');
	const commands = shortcuts?.getAllShortcutKeyCombinations?.('core/commands');
	if (!Array.isArray(commands)) return;
	const matches = commands.some((command) => {
		if (!command?.character) return false;
		const modifier = command.modifier ?? 'undefined';
		const tests = wp.keycodes?.isKeyboardEvent;
		return tests && Object.hasOwn(tests, modifier) && tests[modifier]?.(key, command.character);
	});
	if (!matches) return;
	if (!event.defaultPrevented) event.preventDefault();
	event.stopPropagation();
}

/**
 * Gutenberg listens on the enclosing editor for document Undo and Redo.
 * Let the focused control handle its native history, including when another
 * editor has already handled the key. The workspace still forwards Save.
 */
export function localHistory(
	event: Pick<
		KeyboardEvent,
		'target' | 'key' | 'altKey' | 'ctrlKey' | 'metaKey' | 'stopPropagation'
	>,
) {
	if (event.altKey || (!event.ctrlKey && !event.metaKey) || !/^[zy]$/i.test(event.key)) return;
	const node = event.target;
	if (!isHTML(node)) return;
	if (
		node.isContentEditable ||
		node.localName === 'textarea' ||
		(node.localName === 'input' &&
			/^(text|search|url|email|number|tel|password)$/.test((node as HTMLInputElement).type))
	)
		event.stopPropagation();
}
