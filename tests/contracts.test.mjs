import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

const schemas = new URL('../schema/', import.meta.url);
const manifest = readFileSync(new URL('../src/Catalog.php', import.meta.url), 'utf8');
const entries = [
	...manifest.matchAll(/'([a-z-]+)'\s+=>\s+array\( '(SiteOrigin_\w+)', '(sow-[a-z-]+)'/g),
];

test('public registry has one identity per shipped widget', () => {
	const names = readdirSync(schemas).filter((n) => n.endsWith('.json'));
	assert.equal(names.length, 28);
	assert.equal(entries.length, 28);
	assert.deepEqual(entries.map((row) => row[1] + '.json').sort(), names.sort());
	for (const index of [1, 2, 3]) assert.equal(new Set(entries.map((row) => row[index])).size, 28);
	const directory = new URL('../src/', import.meta.url);
	const classes = readdirSync(directory)
		.filter((name) => name.endsWith('.php'))
		.map((name) => readFileSync(new URL(name, directory), 'utf8'))
		.join('\n');
	for (const [, slug, widget] of entries) {
		const base = ['hero', 'slider', 'layout-slider'].includes(slug)
			? 'SiteOrigin_Widget_Base_Slider'
			: slug.endsWith('-carousel')
				? 'SiteOrigin_Widget_Base_Carousel'
				: 'SiteOrigin_Bundled_Widget';
		assert.ok(classes.includes('class ' + widget + ' extends ' + base), slug);
	}
});

for (const [, slug] of entries) {
	test(slug + ' form data has coherent nested groups and widget references', () => {
		const data = JSON.parse(readFileSync(new URL(slug + '.json', schemas), 'utf8'));
		function check(group) {
			for (const [key, field] of Object.entries(group)) {
				assert.ok(key.length > 0);
				assert.ok(field.type);
				if (['section', 'repeater'].includes(field.type)) {
					assert.ok(field.fields, key);
					check(field.fields);
				}
				if (field.type === 'widget')
					assert.ok(entries.some((row) => row[2] === field.class));
			}
		}
		assert.ok(Object.keys(data.fields).length > 0);
		check(data.fields);
		check(data.settings);
	});
}
