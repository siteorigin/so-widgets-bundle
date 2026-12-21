import { test } from 'node:test';
import assert from 'node:assert/strict';
import { previewScheduler } from '../editor/preview.ts';

test('first previews run on the next task and synchronous mount replays send one request', (t) => {
	t.mock.timers.enable({ apis: ['setTimeout'] });
	const calls = [];
	const schedule = previewScheduler();
	const stop = schedule('block:Button', 0, () => calls.push('discarded'));
	stop();
	const cancel = schedule('block:Button', 0, () => calls.push('current'));
	assert.deepEqual(calls, []);
	t.mock.timers.tick(0);
	assert.deepEqual(calls, ['current']);
	t.mock.timers.tick(1000);
	assert.deepEqual(calls, ['current']);
	cancel();
});

test('edits abort the previous request and only the accepted value runs after 280 ms', (t) => {
	t.mock.timers.enable({ apis: ['setTimeout'] });
	const schedule = previewScheduler();
	const requests = [];
	const edit = (value) =>
		schedule('block:Editor', 0, (signal) => requests.push({ value, signal }));
	const close = edit('Start');
	t.mock.timers.tick(0);
	close();
	assert.equal(requests[0].signal.aborted, true);
	for (const value of ['A', 'AB', 'ABC']) {
		const cancel = edit(value);
		t.mock.timers.tick(74);
		cancel();
	}
	const final = edit('ABCD');
	t.mock.timers.tick(279);
	assert.deepEqual(
		requests.map((r) => r.value),
		['Start'],
	);
	t.mock.timers.tick(1);
	assert.deepEqual(
		requests.map((r) => r.value),
		['Start', 'ABCD'],
	);
	assert.equal(requests[1].signal.aborted, false);
	final();
	assert.equal(requests[1].signal.aborted, true);
});

test('a retry or replacement widget renders immediately and unmount cancels pending work', (t) => {
	t.mock.timers.enable({ apis: ['setTimeout'] });
	const schedule = previewScheduler();
	const calls = [];
	for (const [name, retry] of [
		['Button', 0],
		['Button', 1],
		['Headline', 1],
	]) {
		const cancel = schedule(name, retry, () => calls.push(name + '-' + retry));
		t.mock.timers.tick(0);
		cancel();
	}
	const stop = schedule('Headline', 1, () => calls.push('late'));
	stop();
	t.mock.timers.tick(1000);
	assert.deepEqual(calls, ['Button-0', 'Button-1', 'Headline-1']);
});

test('twenty mounted blocks retain independent requests and cancellation', (t) => {
	t.mock.timers.enable({ apis: ['setTimeout'] });
	const calls = new Map();
	const cancel = Array.from({ length: 20 }, (_, n) =>
		previewScheduler()('Button', 0, (signal) => calls.set(n, signal)),
	);
	t.mock.timers.tick(0);
	assert.equal(calls.size, 20);
	cancel[1]();
	assert.equal(calls.get(1).aborted, true);
	assert.equal([...calls.values()].filter((signal) => signal.aborted).length, 1);
	for (const stop of cancel) stop();
});
