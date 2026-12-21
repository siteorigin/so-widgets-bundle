import test from 'node:test';
import assert from 'node:assert/strict';
import { stackCards } from '../editor/blog.ts';

test('Masonry keeps the byline order and advances the shortest column first', () => {
	const result = stackCards(799.891, 254.62, [386.2, 237.4, 386.2, 237.4, 221.5, 238.7]);
	assert.deepEqual(result.positions, [
		{ x: 0, y: 0 },
		{ x: 254, y: 0 },
		{ x: 509, y: 0 },
		{ x: 254, y: 237 },
		{ x: 0, y: 386 },
		{ x: 509, y: 386 },
	]);
	assert.equal(result.height, 624.9);
});

test('Masonry preserves fractional advances on narrow and initially empty lists', () => {
	const mobile = stackCards(350, 350, [154.797, 154.797, 154.797, 154.797]);
	assert.deepEqual(
		mobile.positions.map(({ y }) => y),
		[0, 154, 309, 464],
	);
	assert.equal(mobile.height, 619.188);
	assert.deepEqual(stackCards(770, 250, []), { positions: [], height: 0 });
	const narrow = stackCards(222, 268, [41, 67]);
	assert.deepEqual(narrow.positions, [
		{ x: 0, y: 0 },
		{ x: 0, y: 41 },
	]);
});
