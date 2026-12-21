import assert from 'node:assert/strict';
import test from 'node:test';
import { editableColor, withOpacity, swatches } from '../editor/color.ts';

test('Palette origins keep their order, explicit false suppresses all swatches', () => {
	assert.deepEqual(swatches(['#123abc', '#222'], ['#123ABC', '#111']), [
		'#123abc',
		'#222',
		'#111',
	]);
	assert.deepEqual(swatches(['#123abc'], false), []);
	assert.deepEqual(swatches(false, ['#123abc']), []);
});
test('Transparent channels survive hex and RGBA parsing', () => {
	assert.deepEqual(editableColor('#0F00'), { base: '#00FF00', opacity: 0 });
	assert.deepEqual(editableColor('rgba(0, 255, 0, 0)'), { base: '#00ff00', opacity: 0 });
	assert.deepEqual(editableColor('rgba(3, 15, 0, .5)'), { base: '#030f00', opacity: 0.5 });
	assert.deepEqual(editableColor('rgb(3, 15, 0)'), { base: '#030f00', opacity: 1 });
	assert.equal(editableColor('rgba(400, 255, 0, 0.5)'), null);
	assert.equal(editableColor('var(--accent)'), null);
	assert.equal(withOpacity('#123456', 0.5), '#12345680');
	assert.equal(withOpacity('#123456', 0), '#12345600');
	assert.equal(withOpacity('#123456', 1), '#123456');
});
