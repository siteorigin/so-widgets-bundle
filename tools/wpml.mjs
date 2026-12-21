/**
 * Build the release translation map from the widget registry. Translation is
 * opt-in per field. Text input types also hold CSS, service keys and addresses
 * that must never appear in a translation job.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const file = (name) => new URL('../' + name, import.meta.url);
const catalog = readFileSync(file('src/Catalog.php'), 'utf8');
const definitions = new Map();
for (const [, slug, className, label] of catalog.matchAll(
	/'([a-z-]+)'\s+=>\s+array\( '(SiteOrigin_\w+)', 'sow-[a-z-]+', __\( '([^']+)'/g,
)) {
	definitions.set(slug, {
		className,
		label: label.replace(/^SiteOrigin /, ''),
		...JSON.parse(readFileSync(file('schema/' + slug + '.json'))),
	});
}
const under = (prefix, ...fields) => fields.map((field) => prefix + '.' + field);
const button = ['text', 'url', 'attributes.title'];
const parts = ['title', 'content_text', 'content_layout'];
export const translated = {
	accordion: ['title', ...under('panels.*', ...parts)],
	'anything-carousel': ['title', ...under('items.*', ...parts)],
	'author-box': [],
	blog: ['title', 'settings.read_more_text', 'settings.excerpt_trim'],
	button,
	'button-grid': under('buttons.*.widget', ...button),
	contact: [
		'title',
		...under(
			'settings',
			'default_subject',
			'subject_prefix',
			'success_message',
			'submit_text',
			'required_field_indicator_message',
		),
		...under('fields.*', 'label', 'description', 'required.missing_message'),
	],
	cta: ['title', 'sub_title', ...under('button', ...button)],
	editor: ['title', 'text'],
	features: under('features.*', 'title', 'text', 'icon_title', 'more_text', 'more_url'),
	'google-map': ['settings.destination_url', 'markers.marker_positions.*.info'],
	headline: ['headline', 'sub_headline'].flatMap((field) =>
		under(field, 'text', 'destination_url'),
	),
	hero: [
		...under('frames.*', 'content', 'background.alt', 'background.url'),
		...under('frames.*.buttons.*.button', ...button),
	],
	icon: ['title', 'url'],
	image: ['title', 'alt', 'url'],
	'image-grid': under('images.*', 'title', 'alt', 'url'),
	'layout-slider': under('frames.*', 'content', 'background.alt', 'background.url'),
	'lottie-player': ['url'],
	'post-carousel': ['title'],
	'price-table': [
		'title',
		...under(
			'columns.*',
			'title',
			'subtitle',
			'image_title',
			'image_alt',
			'price',
			'sale_price',
			'per',
			'button',
			'url',
		),
		...under('columns.*.features.*', 'text', 'hover'),
	],
	'recent-posts': ['title', 'recent_settings.read_more_text', 'recent_settings.excerpt_trim'],
	'simple-masonry': ['widget_title', 'items.*.title', 'items.*.url'],
	slider: ['frames.*.url'],
	'social-media-buttons': ['title', 'networks.*.url', 'networks.*.icon_title'],
	tabs: ['title', ...under('tabs.*', ...parts)],
	taxonomy: ['title', 'label'],
	testimonial: ['title', ...under('testimonials.*', 'name', 'location', 'text', 'url')],
	video: ['title', 'video.external_video'],
};

// Shared v1 blocks have no widget-specific schema. Keep the generic text paths
// in that format, including older names used by third-party widget classes.
const shared = [
	'title',
	'text',
	'alt',
	'url',
	'content',
	'caption',
	'attributes.title',
	...under('settings', 'default_subject', 'subject_prefix', 'success_message', 'submit_text'),
	...under('fields.*', 'label', 'description', 'required.missing_message'),
	...under('panels.*', ...parts),
	...under('items.*', ...parts, 'url'),
	...under('tabs.*', ...parts, 'url'),
	...translated.features,
	'frames.*.content',
	...translated['image-grid'],
	...under(
		'columns.*',
		'title',
		'subtitle',
		'image_title',
		'image_alt',
		'per',
		'button_text',
		'url',
	),
	...under('networks.*', 'url', 'icon_title'),
	...under('testimonials.*', 'text', 'url'),
	...translated.headline,
	'cta.*.title',
	'cta.*.sub_title',
	'taxonomy.*.label',
];
const additional = {
	'blog.settings.read_more_text': { type: 'text', label: 'Read more text' },
	'blog.settings.excerpt_trim': { type: 'text', label: 'Excerpt suffix' },
	'accordion.panels.*.content_layout': { type: 'builder' },
	'anything-carousel.items.*.content_layout': { type: 'builder' },
	'tabs.tabs.*.content_layout': { type: 'builder' },
};
function resolve(slug, path) {
	let current = definitions.get(slug);
	for (const name of path.split('.')) {
		if (name === '*') {
			if (current?.type !== 'repeater') throw new Error('Unexpected list in ' + path);
			continue;
		}
		if (current?.type === 'widget') {
			const key = current.class;
			current = [...definitions.values()].find((definition) => definition.className === key);
		}
		current = current?.fields?.[name];
	}
	const field = current || additional[slug + '.' + path];
	if (!field) throw new Error('Unknown translation path ' + slug + '.' + path);
	if (
		['link', 'url'].includes(field.type) ||
		path.endsWith('.url') ||
		path === 'video.external_video'
	)
		return 'link';
	if (field.type === 'builder') return 'layout';
	return field.type === 'tinymce' ? 'visual' : 'text';
}

const attribute = (text) =>
	String(text)
		.replaceAll('&', '&amp;')
		.replaceAll('"', '&quot;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;');
const indent = (depth) => '  '.repeat(depth);
function tree(out, node, level) {
	for (const [name, child] of node) {
		const tag = indent(level) + '<key name="' + attribute(name) + '"';
		if (child instanceof Map) {
			out.push(tag + '>');
			tree(out, child, level + 1);
			out.push(indent(level) + '</key>');
		} else out.push(tag + (child === 'link' ? ' type="link"' : '') + ' />');
	}
}
function block(out, name, entries) {
	const root = new Map();
	for (const [path, mode] of entries) {
		const names = path.split('.');
		const leaf = names.pop();
		let node = root;
		for (const key of names) {
			if (!node.has(key)) node.set(key, new Map());
			node = node.get(key);
		}
		if (node.has(leaf)) throw new Error('Duplicate ' + name + ' ' + path);
		node.set(leaf, mode);
	}
	out.push('    <gutenberg-block type="' + name + '" translate="1">');
	tree(out, new Map([['widgetData', root]]), 3);
	out.push('    </gutenberg-block>');
}
function classic(out, definition, entries) {
	const groups = new Map();
	for (const [path, mode] of entries) {
		// Page Builder walks embedded layouts using its own nested content map.
		if (mode === 'layout') continue;
		const names = path.split('.');
		const item = names.lastIndexOf('*');
		const group = names
			.slice(0, item + 1)
			.filter((part) => part !== '*')
			.join('>');
		const key = names.slice(item + 1).join('>');
		if (!groups.has(group)) groups.set(group, []);
		const label = key.replaceAll('_', ' ').replaceAll('>', ' ');
		const editor =
			mode === 'visual'
				? ' editor_type="VISUAL"'
				: mode === 'link'
					? ' editor_type="LINK"'
					: '';
		groups
			.get(group)
			.push(
				'        <field type="' +
					attribute(definition.label + ' ' + label) +
					'"' +
					editor +
					'>' +
					attribute(key) +
					'</field>',
			);
	}
	if (!groups.size) return;
	out.push('    <widget name="' + definition.className + '">');
	for (const [group, fields] of groups) {
		const tag = group ? 'fields-in-item' : 'fields';
		out.push('      <' + tag + (group ? ' items_of="' + attribute(group) + '"' : '') + '>');
		out.push(...fields);
		out.push('      </' + tag + '>');
	}
	out.push('    </widget>');
}
export function configuration() {
	const out = [
		'<?xml version="1.0" encoding="UTF-8"?>',
		'<!-- Generated by npm run translations. Edit tools/wpml.mjs and regenerate. -->',
		'<wpml-config>',
		'  <admin-texts>',
		'    <key name="so_widget_settings[' + definitions.get('google-map').className + ']">',
		'      <key name="map_consent_notice" />',
		'      <key name="map_consent_btn_text" />',
		'    </key>',
		'  </admin-texts>',
		'  <gutenberg-blocks>',
	];
	const widgets = [];
	if (Object.keys(translated).length !== definitions.size)
		throw new Error('Check the registered widget list.');
	for (const [slug, definition] of definitions) {
		const entries = translated[slug].map((path) => [path, resolve(slug, path)]);
		if (!entries.length) continue;
		block(out, 'sowb/' + definition.className.toLowerCase().replaceAll('_', '-'), entries);
		classic(widgets, definition, entries);
	}
	block(
		out,
		'sowb/widget-block',
		shared.map((key) => [key, 'text']),
	);
	out.push(
		'  </gutenberg-blocks>',
		'  <siteorigin-widgets>',
		...widgets,
		'  </siteorigin-widgets>',
		'</wpml-config>',
	);
	return out.join('\n') + '\n';
}
if (process.argv[1] === fileURLToPath(import.meta.url))
	writeFileSync(file('wpml-config.xml'), configuration());
