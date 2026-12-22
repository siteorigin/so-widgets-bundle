import test from 'node:test';
import assert from 'node:assert/strict';

test('older block schemas retain both visibility attributes without changing declared types', async () => {
	let extend;
	globalThis.wp = {
		hooks: {
			addFilter(name, namespace, callback) {
				assert.equal(name, 'blocks.registerBlockType');
				assert.equal(namespace, 'siteorigin-widgets/visibility-schema');
				extend = callback;
			},
		},
	};
	try {
		await import('../editor/visibility-schema.ts');
	} finally {
		delete globalThis.wp;
	}
	const empty = {};
	const both = extend(empty);
	assert.deepEqual(both.attributes, {
		siteoriginPremium: { type: 'object' },
		metadata: { type: 'object' },
	});
	assert.deepEqual(empty, {});
	assert.equal(extend(both), both);
	for (const [known, added] of [
		['metadata', 'siteoriginPremium'],
		['siteoriginPremium', 'metadata'],
	]) {
		const definition = Object.freeze({ type: 'object', role: 'local' });
		const attributes = Object.freeze({ [known]: definition, align: { type: 'string' } });
		const settings = Object.freeze({ title: 'Group', attributes });
		const result = extend(settings);
		assert.equal(result.title, settings.title);
		assert.equal(result.attributes[known], definition);
		assert.equal(result.attributes.align, attributes.align);
		assert.deepEqual(result.attributes[added], { type: 'object' });
		assert.equal(attributes[added], undefined);
	}
});
