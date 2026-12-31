import test from 'node:test';
import assert from 'node:assert/strict';
import { canvasControls, isolateControl } from '../editor/clipboard.ts';

class Target {
	listeners = new Map();
	addEventListener(type, callback) {
		this.listeners.set(type, callback);
	}
	removeEventListener(type, callback) {
		if (this.listeners.get(type) === callback) this.listeners.delete(type);
	}
}
function context(tagName = 'BUTTON') {
	const body = new Target();
	const icon = {};
	const button = Object.assign(new Target(), {
		tagName,
		isConnected: true,
		contains: (target) => target === button || target === icon,
	});
	const ownerDocument = { body, activeElement: button };
	button.ownerDocument = ownerDocument;
	const send = (type, target) => {
		let stopped = false;
		body.listeners.get(type)?.({
			target,
			stopPropagation() {
				stopped = true;
			},
		});
		return stopped;
	};
	return { body, button, icon, send, ownerDocument };
}

test('clipboard isolation is specific to the focused control and its frame', () => {
	const a = context(),
		b = context();
	const release = isolateControl(a.button);
	for (const type of ['copy', 'cut', 'paste']) {
		for (const target of [a.button, a.icon, a.body]) assert.equal(a.send(type, target), true);
		for (const target of [b.button, b.body, {}]) assert.equal(a.send(type, target), false);
		assert.equal(b.send(type, b.body), false);
	}
	release();
	assert.equal(a.button.listeners.size, 0);
	assert.equal(a.body.listeners.size, 0);
});

test('blur, removal or changed focus releases the body listener', () => {
	for (const change of ['blur', 'removed', 'moved']) {
		const { button, body, send, ownerDocument } = context();
		isolateControl(button);
		if (change === 'blur') button.listeners.get('blur')();
		else if (change === 'removed') button.isConnected = false;
		else ownerDocument.activeElement = {};
		assert.equal(send('cut', body), false);
		assert.equal(button.listeners.size, 0);
		assert.equal(body.listeners.size, 0);
	}
});

test('native form fields, editable controls and the block wrapper keep their own clipboard behavior', () => {
	for (const tag of ['INPUT', 'TEXTAREA', 'DIV', 'BUTTON']) {
		const { button, body, send } = context(tag);
		button.isContentEditable = tag === 'BUTTON';
		isolateControl(button);
		assert.equal(send('paste', body), false);
		assert.equal(body.listeners.size, 0);
	}
});
test('canvas controls isolate text keys while keeping Enter, Space and normal browser activation', () => {
	const { button, ownerDocument } = context();
	const root = Object.assign(new Target(), { ownerDocument });
	const release = canvasControls(root);
	button.matches = () => true;
	root.listeners.get('focusin')({ target: button });
	const dispatch = (key, target = button, options = {}) => {
		const result = [];
		root.listeners.get('keydown')({
			key,
			target,
			preventDefault: () => result.push('prevent'),
			stopPropagation: () => result.push('stop'),
			...options,
		});
		return result;
	};
	for (const key of ['a', ' ', 'Enter', 'Delete']) {
		assert.deepEqual(dispatch(key), ['stop']);
	}
	assert.deepEqual(dispatch('Backspace'), ['prevent', 'stop']);
	assert.deepEqual(dispatch('Backspace', button, { shiftKey: true }), ['stop']);
	for (const key of ['Escape', 'Tab', 'ArrowLeft', 'Home', 'End'])
		assert.deepEqual(dispatch(key), []);
	for (const state of [{ isComposing: true }, { keyCode: 229 }, { metaKey: true }])
		assert.deepEqual(dispatch('x', button, state), []);
	assert.deepEqual(dispatch('Delete', root), []);
	assert.deepEqual(dispatch('Delete', ownerDocument.body), []);
	button.isContentEditable = true;
	assert.deepEqual(dispatch('Delete'), []);
	button.isContentEditable = false;
	button.matches = () => false;
	assert.deepEqual(dispatch('Delete'), []);
	button.matches = () => true;
	ownerDocument.activeElement = root;
	assert.deepEqual(dispatch('Delete'), []);
	release();
	for (const target of [root, button, ownerDocument.body]) assert.equal(target.listeners.size, 0);
});

test('a button uses the current block editing shortcuts, including customized secondary bindings', () => {
	const previous = globalThis.wp;
	const { button, ownerDocument } = context();
	button.matches = () => true;
	const root = Object.assign(new Target(), { ownerDocument });
	const release = canvasControls(root);
	const bindings = new Map();
	globalThis.wp = {
		data: { select: () => ({ getAllShortcutKeyCombinations: (name) => bindings.get(name) }) },
		keycodes: {
			isKeyboardEvent: { secondary: (event, key) => event.altKey && event.key === key },
		},
	};
	const dispatch = (key) => {
		const result = [];
		root.listeners.get('keydown')({
			key,
			target: button,
			altKey: true,
			preventDefault: () => result.push('prevent'),
			stopPropagation: () => result.push('stop'),
		});
		return result;
	};
	try {
		for (const command of [
			'duplicate',
			'remove',
			'insert-before',
			'insert-after',
			'group',
			'move-up',
			'move-down',
			'paste-styles',
		]) {
			bindings.clear();
			bindings.set('core/block-editor/' + command, [
				{ modifier: 'secondary', character: 'w' },
			]);
			assert.deepEqual(dispatch('w'), ['prevent', 'stop']);
			bindings.clear();
			assert.deepEqual(dispatch('w'), []);
		}
		for (const command of [
			'core/editor/save',
			'core/commands',
			'core/block-editor/select-all',
		]) {
			bindings.set(command, [{ modifier: 'secondary', character: 'w' }]);
			assert.deepEqual(dispatch('w'), []);
		}
	} finally {
		release();
		if (previous === undefined) delete globalThis.wp;
		else globalThis.wp = previous;
	}
});
test('a narrow unselected canvas holds focus until the same enabled button is clicked', () => {
	const { button, ownerDocument } = context();
	const root = Object.assign(new Target(), { ownerDocument });
	const icon = { closest: () => button };
	const other = { closest: () => null };
	let delayed = true;
	let count = 0;
	button.focus = (options) => {
		assert.deepEqual(options, { preventScroll: true });
		count++;
	};
	const release = canvasControls(root, () => delayed);
	const press = (options = {}) => {
		let prevented = false;
		root.listeners.get('mousedown')({
			target: icon,
			button: 0,
			preventDefault: () => {
				prevented = true;
			},
			...options,
		});
		return prevented;
	};
	const activate = (target = icon) => root.listeners.get('click')({ target });
	for (const options of [
		{ button: 1 },
		{ button: 2 },
		{ shiftKey: true },
		{ altKey: true },
		{ metaKey: true },
		{ ctrlKey: true },
		{ defaultPrevented: true },
		{ target: other },
	]) {
		assert.equal(press(options), false);
		activate();
	}
	delayed = false;
	assert.equal(press(), false);
	delayed = true;
	for (const property of ['disabled', 'isContentEditable']) {
		button[property] = true;
		assert.equal(press(), false);
		button[property] = false;
	}
	assert.equal(press(), true);
	activate(other);
	activate();
	assert.equal(press(), true);
	button.isConnected = false;
	activate();
	assert.equal(count, 0);
	button.isConnected = true;
	assert.equal(press(), true);
	assert.equal(count, 0);
	activate();
	activate();
	assert.equal(count, 1);
	release();
	assert.equal(root.listeners.size, 0);
});
