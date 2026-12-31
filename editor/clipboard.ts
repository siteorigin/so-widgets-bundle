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
export function canvasControls(root: HTMLElement) {
	let release: (() => void) | undefined;
	const focused = (event: Event) => {
		const control = root.ownerDocument.activeElement;
		if (control?.tagName !== 'BUTTON' || event.target !== control) return;
		if (!control.matches('.sowb-block-bar button,.sowb-empty button,.sowb-issue button'))
			return;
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
	root.addEventListener('focusin', focus);
	root.addEventListener('keydown', key);
	return () => {
		release?.();
		root.removeEventListener('focusin', focus);
		root.removeEventListener('keydown', key);
	};
}
