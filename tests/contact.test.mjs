import assert from 'node:assert/strict';
import test from 'node:test';
import { setImmediate as nextTask } from 'node:timers/promises';

async function sandbox(t) {
	const scripts = [];
	const previous = { window: globalThis.window, document: globalThis.document };
	globalThis.window = {};
	globalThis.document = {
		head: { append: (node) => scripts.push(node) },
		createElement: (tag) => ({ localName: tag }),
	};
	t.after(() => {
		for (const [name, value] of Object.entries(previous)) {
			if (value === undefined) delete globalThis[name];
			else globalThis[name] = value;
		}
	});
	const { contact } = await import('../editor/contact.ts?case=' + encodeURIComponent(t.name));
	function mount(version, validate) {
		const input = { value: '0' };
		const control = {
			dataset: {
				version,
				sitekey: 'public-value',
				theme: 'dark',
				size: 'compact',
				type: 'image',
				error: 'Please retry',
			},
			replaceChildren(node) {
				this.response = node;
				this.textContent = '';
			},
			removeAttribute(name) {
				delete this[name];
			},
			setAttribute(name, value) {
				this[name] = value;
			},
		};
		const controller = new AbortController();
		const received = [];
		const form = Object.assign(new EventTarget(), {
			localName: 'form',
			querySelector(selector) {
				if (selector === '.sow-recaptcha') return control;
				if (selector.includes('sowb_browser')) return input;
				return null;
			},
			valid: true,
			requestSubmit(button) {
				if (!this.valid) return;
				if (
					this.dispatchEvent(
						Object.assign(new Event('submit', { cancelable: true }), {
							submitter: button,
						}),
					)
				) {
					received.push({ button, response: control.response?.value });
				}
			},
		});
		if (validate) form.addEventListener('submit', validate);
		contact(form, controller.signal);
		assert.equal(input.value, '1');
		const button = { form };
		return {
			received,
			form,
			button,
			send: () => form.requestSubmit(button),
			control,
			controller,
		};
	}
	return { mount, scripts };
}

test('an existing provider can queue two explicit challenges before its API loads', async (t) => {
	const { mount, scripts } = await sandbox(t);
	const pending = [];
	const rendered = [];
	window.grecaptcha = { ready: (callback) => pending.push(callback) };
	const first = mount('v2');
	const second = mount('v2');
	const stale = mount('v2');
	stale.controller.abort();
	assert.equal(pending.length, 3);
	assert.equal(scripts.length, 0);
	window.grecaptcha = { render: (node, settings) => rendered.push({ node, settings }) };
	for (const callback of pending) callback();
	await nextTask();
	assert.deepEqual(
		rendered.map((entry) => entry.node),
		[first.control, second.control],
	);
	assert.deepEqual(rendered[0].settings, {
		sitekey: 'public-value',
		theme: 'dark',
		size: 'compact',
		type: 'image',
	});
	assert.equal(stale.control.role, undefined);
});

test('v3 waits for the submit, shares one script, and honors the original send button', async (t) => {
	const { mount, scripts } = await sandbox(t);
	const first = mount('v3');
	const second = mount('v3');
	assert.equal(scripts.length, 0);
	first.send();
	first.send();
	second.send();
	assert.equal(scripts.length, 1);
	assert.equal(scripts[0].src, 'https://www.google.com/recaptcha/api.js?render=public-value');
	const attempts = [];
	window.grecaptcha = {
		ready: (run) => run(),
		execute: async (key, data) => 'response-' + attempts.push([key, data.action]),
	};
	scripts[0].onload();
	await nextTask();
	assert.deepEqual(attempts, [
		['public-value', 'sowb_contact'],
		['public-value', 'sowb_contact'],
	]);
	assert.deepEqual(first.received, [{ button: first.button, response: 'response-1' }]);
	assert.deepEqual(second.received, [{ button: second.button, response: 'response-2' }]);
	assert.equal(first.control.response.name, 'g-recaptcha-response');
	assert.equal(first.control.response.type, 'hidden');
});

test('a field changed during verification can fail native validation and require a new token', async (t) => {
	const { mount } = await sandbox(t);
	let token;
	let attempts = 0;
	window.grecaptcha = {
		ready: (run) => run(),
		execute: () =>
			new Promise((resolve) => {
				token = resolve;
				attempts++;
			}),
	};
	const item = mount('v3');
	item.send();
	await nextTask();
	item.form.valid = false;
	token('first');
	await nextTask();
	assert.deepEqual(item.received, []);
	item.form.valid = true;
	item.send();
	await nextTask();
	assert.equal(attempts, 2);
	assert.deepEqual(item.received, []);
	token('second');
	await nextTask();
	assert.equal(item.received[0].response, 'second');
});

test('an unavailable provider can recover and an abandoned or vetoed form stays idle', async (t) => {
	const { mount, scripts } = await sandbox(t);
	const vetoed = mount('v3', (event) => event.preventDefault());
	vetoed.send();
	assert.equal(scripts.length, 0);
	const item = mount('v3');
	item.send();
	scripts[0].onerror();
	await nextTask();
	assert.equal(item.control.role, 'alert');
	assert.equal(item.control.textContent, 'Please retry');
	item.send();
	assert.equal(scripts.length, 2);
	const stale = mount('v3');
	stale.send();
	stale.controller.abort();
	let attempts = 0;
	window.grecaptcha = { ready: (run) => run(), execute: async () => 'token-' + ++attempts };
	scripts[1].onload();
	await nextTask();
	assert.equal(attempts, 1);
	assert.equal(item.control.role, undefined);
	assert.equal(item.received[0].response, 'token-1');
	assert.deepEqual(stale.received, []);
	assert.deepEqual(vetoed.received, []);
});
