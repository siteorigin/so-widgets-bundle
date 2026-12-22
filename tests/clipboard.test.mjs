import test from 'node:test';
import assert from 'node:assert/strict';
import { isolateControl } from '../editor/clipboard.ts';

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
