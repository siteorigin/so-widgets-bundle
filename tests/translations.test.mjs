import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { configuration, translated } from '../tools/wpml.mjs';

const source = readFileSync(new URL('../wpml-config.xml', import.meta.url), 'utf8');
const trees = [
	...source.matchAll(
		/<gutenberg-block type="([^"]+)" translate="1">([\s\S]*?)<\/gutenberg-block>/g,
	),
];

test('translation map matches the widget registry and generated artifact', () => {
	assert.equal(Object.keys(translated).length, 28);
	assert.equal(configuration(), source);
	assert.equal(new Set(trees.map(([, name]) => name)).size, 28);
	assert.equal((source.match(/<widget name="/g) || []).length, 27);
	assert.deepEqual(translated['author-box'], []);
	for (const [, name, tree] of trees) {
		assert.match(tree, /<key name="widgetData">/, name);
		assert.doesNotMatch(tree, /&gt;|xpath|widgetMarkup|fallback/, name);
	}
});

test('only visitor text and links enter a translation job', () => {
	assert.doesNotMatch(
		source,
		/secret_key|site_key|on_click|name="(?:from|to|design|spam|styles|attributes\.id|recaptcha)"/,
	);
	const get = (name) => trees.find(([, type]) => type === name)?.[2];
	const button = get('sowb/siteorigin-widget-button-widget');
	assert.match(button, /<key name="url" type="link"/);
	assert.match(button, /<key name="attributes">\s*<key name="title"/);
	const masonry = get('sowb/siteorigin-widget-simple-masonry-widget');
	assert.match(masonry, /<key name="widget_title"/);
	assert.equal((masonry.match(/<key name="title"/g) || []).length, 1);
	const hero = get('sowb/siteorigin-widget-hero-widget');
	assert.match(hero, /<key name="frames">\s*<key name="\*">/);
	assert.match(hero, /<key name="buttons">\s*<key name="\*">\s*<key name="button">/);
	assert.equal((hero.match(/type="link"/g) || []).length, 2);
	assert.match(
		get('sowb/siteorigin-widget-video-widget'),
		/<key name="external_video" type="link"/,
	);
	assert.match(source, /<field type="[^"]+" editor_type="VISUAL">settings&gt;success_message/);
	assert.match(source, /<fields-in-item items_of="buttons">[\s\S]*?>widget&gt;url<\/field>/);
});

test('the shared block keeps the historical mixed-widget text contract', () => {
	const common = trees.find(([, type]) => type === 'sowb/widget-block')[2];
	assert.doesNotMatch(common, /type="link"/);
	assert.match(common, /<key name="caption"/);
	assert.match(common, /<key name="button_text"/);
	assert.match(common, /<key name="content_layout"/);
	assert.match(source, /<key name="map_consent_notice"/);
	assert.match(source, /<key name="map_consent_btn_text"/);
});
