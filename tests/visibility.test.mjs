import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createVisibility } from '../editor/visibility.ts';

function schema(slug) {
	return JSON.parse(readFileSync(new URL('../schema/' + slug + '.json', import.meta.url), 'utf8'))
		.fields;
}
function check(slug, values, yes, no, fields = schema(slug), basePath = []) {
	const visible = createVisibility(slug, fields, values, basePath);
	for (const [expected, names] of [
		[true, yes],
		[false, no],
	]) {
		for (const key of names) {
			const path = key.split('.').map((part) => (/^\d+$/.test(part) ? Number(part) : part));
			let section = fields;
			for (const name of path) {
				if (typeof name === 'number') continue;
				assert.ok(section?.[name], slug + ' has control ' + key);
				section = section[name].fields;
			}
			assert.equal(visible([...basePath, ...path]), expected, slug + ' ' + key);
		}
	}
}
test('blog templates and excerpt fields combine multiple settings including preset defaults', () => {
	check(
		'blog',
		{},
		['settings.featured_image', 'settings.featured_image_size', 'design.post'],
		[
			'settings.columns',
			'settings.filter_categories',
			'settings.excerpt_length',
			'design.overlay_post_category',
		],
	);
	check(
		'blog',
		{
			settings: { content: 'excerpt', filter_categories: true, featured_image: false },
			template: 'offset',
		},
		['settings.read_more', 'settings.trim_manual_excerpt', 'design.offset_post_meta'],
		['settings.featured_image_size', 'design.filter_categories', 'settings.columns'],
	);
	check(
		'blog',
		{ settings: { content: 'excerpt', filter_categories: true }, template: 'portfolio' },
		[
			'settings.columns',
			'settings.featured_image_empty',
			'design.featured_image',
			'design.filter_categories',
		],
		['design.title', 'settings.content', 'settings.excerpt_length', 'settings.date'],
	);
	check(
		'blog',
		{ template: 'portfolio' },
		['settings.filter_categories'],
		['design.filter_categories'],
	);
	check(
		'blog',
		{ template: 'masonry' },
		['settings.columns', 'design.overlay_post_category'],
		['design.pagination.dots_color', 'design.offset_post_meta'],
	);
});
test('only the selected map, style and video controls appear', () => {
	check(
		'google-map',
		{},
		['settings.mobile_zoom', 'markers.markers_draggable', 'directions'],
		['settings.width', 'styles.styled_map_name', 'styles.custom_map_styles'],
	);
	check(
		'google-map',
		{ settings: { map_type: 'static' }, styles: { style_method: 'raw_json' } },
		[
			'settings.width',
			'settings.new_window',
			'styles.styled_map_name',
			'styles.raw_json_map_styles',
		],
		['settings.disable_default_ui', 'directions', 'styles.custom_map_styles'],
	);
	check(
		'video',
		{},
		['video.self_poster', 'playback.hide_controls'],
		['playback.oembed', 'video.external_video'],
	);
	check(
		'video',
		{ host_type: 'external' },
		['playback.oembed', 'video.external_video'],
		['video.self_sources', 'video.self_poster', 'playback.hide_controls'],
	);
	check(
		'video',
		{
			host_type: 'external',
			video: { external_video: 'https://cdn.example.org/film.webm?v=2' },
		},
		['video.self_poster', 'video.external_video'],
		['video.self_sources', 'playback.hide_controls'],
	);
});
test('nested widgets use their own scope and tolerate selective external field subsets', () => {
	const root = {
		buttons: [{ button: { design: { hover: '0' } } }, { button: {} }],
		design: { hover: true },
	};
	check('button', root, [], ['design.hover_text_color'], schema('button'), [
		'buttons',
		0,
		'button',
	]);
	check('button', root, ['design.hover_text_color'], [], schema('button'), [
		'buttons',
		1,
		'button',
	]);
	check('button', root, ['design.hover_background_color'], [], {
		design: { type: 'section', fields: { hover_background_color: { type: 'color' } } },
	});
	check('author-box', { settings: { avatar: false } }, [], ['design.avatar']);
	check(
		'features',
		{ responsive: false, link_feature: true },
		[],
		['feature_spacing_mobile', 'title_link'],
	);
	check('headline', { fittext: 'yes' }, ['fittext_compressor'], []);
});
test('external URLs, local media and row-specific background assets resolve independently', () => {
	check(
		'image',
		{ image: 27, image_fallback: '/test.png' },
		['size'],
		['size_external', 'image_shape.shape'],
	);
	check(
		'image',
		{ image: '', image_fallback: '/test.png', image_shape: { enable: '1' } },
		['size_external', 'image_shape.shape'],
		[],
	);
	check('image', { image: 'https://example.org/demo.png' }, ['size_external'], []);
	for (const slug of ['hero', 'layout-slider']) {
		check(
			slug,
			{
				frames: [
					{},
					{ background: { image_fallback: '/test.png' } },
					{ background: { image: 41 } },
				],
			},
			[
				'frames.1.background.alt',
				'frames.2.background.image_type',
				'controls.autoplay_hover',
			],
			['frames.0.background.alt', 'controls.unmute_position'],
		);
	}
	check(
		'slider',
		{ controls: { autoplay: false, unmute: true } },
		['controls.unmute_position'],
		['controls.timeout'],
	);
	check('hero', { design: { fittext: false } }, [], ['design.fittext_compressor']);
});
test('carousel arrows and dot controls cascade across orientation settings', () => {
	check(
		'post-carousel',
		{},
		['carousel_settings.arrows', 'responsive.tablet.portrait.navigation'],
		['carousel_settings.timeout'],
	);
	check(
		'post-carousel',
		{ carousel_settings: { autoplay: 'continuous', arrows: false } },
		['carousel_settings.timeout'],
		['carousel_settings.arrows', 'responsive.mobile.navigation'],
	);
	check(
		'anything-carousel',
		{ carousel_settings: { autoplay: true, arrows: true, dots: false } },
		['carousel_settings.autoplay_pause_hover', 'responsive.tablet.landscape.navigation'],
		['responsive.desktop.navigation_dots', 'responsive.mobile.navigation_dots'],
	);
});
test('contact choices stay bound to their own sparse repeater even inside nested options', () => {
	const fields = { 1: { type: 'select' }, 3: { type: 'checkboxes' }, 4: { type: 'name' } };
	const spam = { recaptcha: { use_captcha: 'v3' }, simple: { enabled: 1 } };
	check(
		'contact',
		{ fields, spam },
		[
			'fields.0.multiple_select',
			'fields.0.options',
			'fields.1.options.0.default',
			'spam.recaptcha.site_key_v3',
			'spam.simple.background',
		],
		[
			'fields.0.options.0.default',
			'fields.1.multiple_select',
			'fields.2.options',
			'spam.recaptcha.site_key',
			'settings.required_field_indicator_message',
		],
	);
});
test('recent posts, network and image design options avoid unrelated hidden controls', () => {
	check(
		'recent-posts',
		{
			recent_settings: { post_title: false, date: false, read_more: true },
			recent_design: { list_style: { icon: 'image' } },
		},
		[
			'recent_design.list_style.image',
			'recent_design.list_style.max_size',
			'recent_design.featured_image.max_width',
		],
		[
			'recent_design.title',
			'recent_settings.date_output_format',
			'recent_settings.read_more_text',
			'recent_design.featured_image.border_color',
			'recent_design.list_style.color',
		],
	);
	check(
		'recent-posts',
		{
			recent_settings: { post_content: 'excerpt', read_more: true },
			recent_design: { list_style: { icon: 'square' } },
		},
		[
			'recent_settings.read_more_text',
			'recent_design.read_more',
			'recent_design.list_style.color',
		],
		['recent_design.list_style.image'],
	);
	check('simple-masonry', { title: { display: true } }, ['title.position', 'title.color'], []);
	check(
		'image-grid',
		{ display: { attachment_size: [40, ''] } },
		[],
		['display.max_height', 'display.title_position'],
	);
	check(
		'social-media-buttons',
		{ design: { theme: 'wire', hover: false } },
		['networks.0.border_color'],
		['networks.0.icon_color_hover'],
	);
});
test('extensions can subscribe to built-in state names and use multiple conditions', () => {
	const map = schema('google-map');
	map.styles.fields.vendor = {
		type: 'color',
		state_handler: {
			'style_method[custom,premium]': ['slideDown'],
			'_else[style_method]': ['slideUp'],
			'map_type[static]': ['hide'],
			'_else[map_type]': ['show'],
		},
	};
	check('google-map', { styles: { style_method: 'premium' } }, ['styles.vendor'], [], map);
	check(
		'google-map',
		{ settings: { map_type: 'static' }, styles: { style_method: 'custom' } },
		[],
		['styles.vendor'],
		map,
	);
	const image = schema('image');
	image.image_shape.fields.own = {
		type: 'media',
		state_handler: { 'image_shape[enabled]': ['show'], 'image_shape[disabled]': ['hide'] },
	};
	check('image', { image_shape: { enable: '0' } }, [], ['image_shape.own'], image);
});
test('extension emitters resolve per repeater and unrecognized metadata leaves fields editable', () => {
	const rows = {
		panels: {
			type: 'repeater',
			fields: {
				kind: {
					type: 'select',
					default: 'text',
					state_emitter: { callback: 'select', args: ['type_{$repeater}'] },
				},
				view: {
					type: 'builder',
					state_handler: {
						'type_{$repeater}[layout]': ['show'],
						'_else[type_{$repeater}]': ['hide'],
					},
				},
				note: {
					type: 'text',
					state_emitter: {
						callback: 'conditional',
						args: ['phase[ready]: val === "cat"', 'phase[empty]: !val'],
					},
				},
				code: {
					type: 'text',
					state_handler: { 'phase[ready]': ['show'], '_else[phase]': ['hide'] },
				},
				undefined: {
					type: 'text',
					state_emitter: { callback: 'conditional', args: ['other[none]: unhandled()'] },
				},
				other: {
					type: 'text',
					state_handler: { 'other[none]': ['show'], '_else[other]': ['hide'] },
				},
			},
		},
	};
	check(
		'vendor',
		{ panels: [{ kind: 'layout', note: 'cat' }, {}] },
		['panels.0.view', 'panels.0.code', 'panels.0.other'],
		['panels.1.view', 'panels.1.code'],
		rows,
	);
});
