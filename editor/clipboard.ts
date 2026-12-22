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
