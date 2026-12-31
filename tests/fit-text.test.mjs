import assert from 'node:assert/strict';
import test from 'node:test';
import { fitText } from '../editor/disclosure.ts';

// A size change inside a ResizeObserver can invalidate its own delivery.
// Hold frame callbacks until the simulated browser finishes that delivery.
function fixture() {
	const pending = new Map();
	let notify;
	let connected = false;
	let next = 0;
	let reads = 0;
	const view = {
		ResizeObserver: class {
			constructor(callback) {
				notify = callback;
			}
			observe() {
				connected = true;
			}
			disconnect() {
				connected = false;
			}
		},
		getComputedStyle: (node) => {
			reads += 1;
			return { fontSize: node.style.fontSize || '76px', width: node.width + 'px' };
		},
		requestAnimationFrame: (callback) => {
			pending.set(next, callback);
			return next++;
		},
		cancelAnimationFrame: (id) => pending.delete(id),
	};
	const heading = {
		dataset: {},
		style: { fontSize: '' },
		width: 390,
		closest: (selector) => selector === '.sow-slider-classic',
	};
	const host = {
		dataset: { fitTextCompressor: '0.75' },
		ownerDocument: { defaultView: view },
		isConnected: true,
		querySelectorAll: () => [heading],
	};
	const controller = new AbortController();
	fitText(host, controller.signal);
	return {
		heading,
		host,
		pending,
		abort: () => controller.abort(),
		connected: () => connected,
		reads: () => reads,
		resize(width) {
			heading.width = width;
			notify([{ target: host }]);
		},
		paint() {
			const callbacks = [...pending.values()];
			pending.clear();
			for (const callback of callbacks) callback();
		},
	};
}

test('FitText measures the final slide width after observer delivery and restores its theme size', () => {
	const page = fixture();
	const start = page.reads();
	assert.equal(page.pending.size, 1, 'Schedule an initial fit when the editor mounts a widget.');
	page.resize(390);
	page.resize(320.25);
	assert.equal(page.reads(), start);
	assert.equal(page.pending.size, 1);
	page.paint();
	assert.equal(page.reads(), start + 1);
	assert.equal(page.heading.style.fontSize, '42.7px');
	page.resize(1200);
	assert.equal(page.heading.style.fontSize, '42.7px');
	page.paint();
	assert.equal(page.heading.style.fontSize, '');
	page.resize(81);
	page.paint();
	assert.equal(page.heading.style.fontSize, '12px');
});

test('Removing a widget cancels queued FitText work, including frame number zero', () => {
	const page = fixture();
	assert.ok(page.connected());
	const start = page.reads();
	page.resize(320);
	page.abort();
	assert.equal(page.pending.size, 0);
	assert.ok(!page.connected());
	page.resize(780);
	assert.equal(page.pending.size, 0);
	page.paint();
	assert.equal(page.reads(), start);
	const other = fixture();
	const previous = other.reads();
	other.resize(510);
	other.host.isConnected = false;
	other.paint();
	assert.equal(other.reads(), previous);
});
