import assert from 'node:assert/strict';
import test from 'node:test';
import { panelIndex } from '../editor/panel-anchor.ts';

test('panel hashes match percent-encoded WordPress slugs and composed Unicode titles', () => {
	const title = 'Кофе 到 飲み物'.toLowerCase().replaceAll(' ', '-');
	const choices = ['café', encodeURIComponent(title).toLowerCase(), 'sow-tabs-2'];
	assert.equal(panelIndex('#cafe%CC%81', choices), 0);
	assert.equal(panelIndex('#' + title, choices), 1);
	assert.equal(panelIndex('#' + encodeURIComponent(title), choices), 1);
	assert.equal(panelIndex('#sow-tabs-2', choices), 2);
	assert.equal(panelIndex('#sow-tabs-3', choices), -1);
	assert.equal(panelIndex('#', choices), -1);
	assert.equal(panelIndex('#%f0%9f', choices), -1);
	assert.equal(panelIndex('#Caf%25C3%25A9', choices), -1);
	assert.equal(panelIndex('#cafe,sow-tabs-2', choices), -1);
});

test('older duplicate accordion links require a matching location and earlier label', () => {
	const choices = ['day-trip', 'day-trip-1', 'day-trip-2'];
	assert.equal(panelIndex('#day-trip', choices, true), 0);
	assert.equal(panelIndex('#day-trip-2', choices, true), 2);
	assert.equal(panelIndex('#day-trip-1-6b29ab9a35176', choices, true), 1);
	assert.equal(panelIndex('#day-trip-2-6b29ab9a35176', choices, true), 2);
	assert.equal(panelIndex('#day-trip-2-6b29ab9a35176', choices), -1);
	assert.equal(panelIndex('#day-trip-3-6b29ab9a35176', choices, true), -1);
	assert.equal(panelIndex('#day-trip-1-6b29ab9a3517', choices, true), -1);
	assert.equal(panelIndex('#day-trip-1-6b29ab9a35176', ['tour', 'day-trip-1'], true), -1);
	assert.equal(panelIndex('#day-trip-1-6b29ab9a35176', ['day-trip', 'tour'], true), -1);
	assert.equal(
		panelIndex('#day-trip-1-6b29ab9a35176', [...choices, 'day-trip-1-6b29ab9a35176'], true),
		3,
	);
});
