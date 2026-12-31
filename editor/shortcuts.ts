/**
 * Read active WordPress bindings at the time of the keypress. A host can
 * reassign a shortcut while a widget is mounted or omit its store entirely.
 */
export function matchesShortcut(key: KeyboardEvent, actions: readonly string[]): boolean {
	if (typeof wp === 'undefined' || key.isComposing || key.keyCode === 229) return false;
	const bindings = wp.data?.select?.('core/keyboard-shortcuts');
	const tests = wp.keycodes?.isKeyboardEvent;
	if (!tests || !bindings?.getAllShortcutKeyCombinations) return false;
	return actions.some((name) => {
		const options = bindings.getAllShortcutKeyCombinations(name);
		if (!Array.isArray(options)) return false;
		return options.some((command) => {
			if (!command?.character) return false;
			const modifier = command.modifier ?? 'undefined';
			return Object.hasOwn(tests, modifier) && tests[modifier]?.(key, command.character);
		});
	});
}

const changes = [
	'remove',
	'duplicate',
	'move-up',
	'move-down',
	'insert-before',
	'insert-after',
	'group',
	'paste-styles',
].map((name) => 'core/block-editor/' + name);

/** A key addressed to this button must not edit the selected blocks behind it. */
export function buttonKey(event: KeyboardEvent) {
	if (event.isComposing || event.keyCode === 229) return;
	const plain = !event.ctrlKey && !event.metaKey && !event.altKey;
	if (plain && (event.key.length === 1 || ['Enter', 'Delete', 'Backspace'].includes(event.key))) {
		// Keep browser activation for Enter and Space. On a button,
		// unmodified Backspace can instead navigate away in WebKit.
		if (event.key === 'Backspace' && !event.shiftKey) event.preventDefault();
		event.stopPropagation();
	} else if (matchesShortcut(event, changes)) {
		event.preventDefault();
		event.stopPropagation();
	}
}
