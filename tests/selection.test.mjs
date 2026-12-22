import assert from 'node:assert/strict';
import test from 'node:test';
import { selectClasses, matchingChoices, changeVisible } from '../editor/selection.ts';

const ports = [
	['0', 'Not selected'],
	['ou', 'Oudtshoorn'],
	['br', 'Brakkloof / South'],
	['ri', 'River / South'],
	['sa', 'São Paulo'],
	['zp', 'الجزيرة'],
];

test('opt-in search keeps legacy classes, with no repeated marker', () => {
	assert.equal(selectClasses({}), undefined);
	assert.equal(selectClasses({ input_css_classes: 'two  columns' }), 'two columns');
	assert.equal(
		selectClasses({
			select2: true,
			input_css_classes: ['tile', 'signal', 'sow-select2', 'tile'],
		}),
		'tile signal sow-select2',
	);
	assert.equal(selectClasses({ select2: true, input_css_classes: [] }), 'sow-select2');
	assert.equal(selectClasses({ input_css_classes: ['tile', '', 'odd/name', 2] }), 'tile');
});

test('search handles translated labels, diacritics, option keys and empty input', () => {
	assert.equal(matchingChoices(ports, '   '), ports);
	assert.deepEqual(matchingChoices(ports, 'Sao'), [ports[4]]);
	assert.deepEqual(matchingChoices(ports, 'south river'), [ports[3]]);
	assert.deepEqual(matchingChoices(ports, 'الجزيرة'), [ports[5]]);
	assert.deepEqual(matchingChoices(ports, '0'), [ports[0]]);
	assert.deepEqual(matchingChoices(ports, 'Cape'), []);
});

test('a filtered multiple choice retains selected rows that are currently hidden', () => {
	const previous = ['ou', 'ri', '0'];
	const visible = matchingChoices(ports, 'south');
	assert.deepEqual(changeVisible(previous, visible, ['br', 'ri']), ['ou', 'ri', '0', 'br']);
	assert.deepEqual(changeVisible(previous, visible, []), ['ou', '0']);
	assert.deepEqual(changeVisible(previous, visible, ['br']), ['ou', '0', 'br']);
	assert.deepEqual(changeVisible(previous, [], []), previous);
	assert.deepEqual(previous, ['ou', 'ri', '0']);
});
