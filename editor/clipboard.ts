import { buttonKey } from './shortcuts.ts';

/**
 * Gutenberg's document clipboard can treat a focused button as a selection
 * of the entire block. Some engines dispatch to the frame's body instead
 * of the actual focused element. Let native selections and inputs work.
 */
export function isolateControl(control: HTMLElement) {
	const document = control.ownerDocument;
	const body = document.body;
	const actions = ['copy', 'cut', 'paste'] as const;
	const release = () => {
		for (const name of actions) body.removeEventListener(name, guard);
		control.removeEventListener('blur', release);
	};
	const guard = (event: Event) => {
		if (!control.isConnected || document.activeElement !== control) {
			release();
			return;
		}
		if (event.target === body || control.contains(event.target as Node)) {
			event.stopPropagation();
		}
	};
	if (control.tagName === 'BUTTON' && !control.isContentEditable) {
		for (const name of actions) body.addEventListener(name, guard);
		control.addEventListener('blur', release);
	}
	return release;
}
/**
 * Writing flow can receive a native key before React, and a multi-selection
 * can bypass a component's onFocus. Listen on the actual block in its frame.
 */
export function canvasControls(root: HTMLElement, delayFocus = () => false) {
	const buttons = '.sowb-block-bar button,.sowb-empty button,.sowb-issue button';
	let release: (() => void) | undefined;
	const focused = (event: Event) => {
		const control = root.ownerDocument.activeElement;
		if (control?.tagName !== 'BUTTON' || event.target !== control) return;
		if (!control.matches(buttons)) return;
		if ((control as HTMLElement).isContentEditable) return;
		return control as HTMLElement;
	};
	const focus = (event: FocusEvent) => {
		const control = focused(event);
		if (!control) return;
		release?.();
		release = isolateControl(control);
	};
	const key = (event: KeyboardEvent) => {
		if (focused(event)) buttonKey(event);
	};
	// On narrow screens the first selection adds a toolbar above the
	// canvas. Moving the button before mouseup can lose the whole click.
	// Keep the button still until a click confirms the user's intent.
	let pressed: HTMLButtonElement | null = null;
	const target = (event: MouseEvent) =>
		(event.target as Element | null)?.closest<HTMLButtonElement>(buttons);
	const down = (event: MouseEvent) => {
		pressed = null;
		if (
			event.defaultPrevented ||
			event.button !== 0 ||
			event.altKey ||
			event.ctrlKey ||
			event.metaKey ||
			event.shiftKey
		)
			return;
		const control = target(event);
		if (!control || control.disabled || control.isContentEditable || !delayFocus()) return;
		pressed = control;
		event.preventDefault();
	};
	const click = (event: MouseEvent) => {
		const control = pressed;
		pressed = null;
		if (control?.isConnected && control === target(event) && !event.defaultPrevented)
			control.focus({ preventScroll: true });
	};
	root.addEventListener('mousedown', down);
	root.addEventListener('click', click, true);
	root.addEventListener('focusin', focus);
	root.addEventListener('keydown', key);
	return () => {
		release?.();
		root.removeEventListener('mousedown', down);
		root.removeEventListener('click', click, true);
		root.removeEventListener('focusin', focus);
		root.removeEventListener('keydown', key);
	};
}
