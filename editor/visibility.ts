/**
 * Field visibility is derived from the current instance on every render. Hidden
 * fields stay in that instance so changing a choice temporarily is reversible.
 * Each nested widget gets its own scope, including its own names for emitters.
 */
import type { Definition, Instance, Row, Schema } from './model.ts';
import { checked, get, record, scalar } from './model.ts';

type Read = (key: string) => unknown;
type Test = (value: unknown, read: Read) => boolean;
type Rule = [source: string, targets: string[], test: Test];
type Binding = { source: string; test: Test };

function when(source: string, targets: string, test: Test = checked): Rule {
	return [source, targets.split(' '), test];
}
function oneOf(...values: string[]): Test {
	return (value) => values.includes(scalar(value));
}
function except(...values: string[]): Test {
	return (value) => !values.includes(scalar(value));
}
function hasImage(value: unknown, read: Read) {
	return !!(
		Number(value) > 0 ||
		scalar(value).match(/\D/) ||
		read('frames.background.image_fallback')
	);
}

const slides = [
	when('controls.autoplay', 'controls.autoplay_hover controls.timeout'),
	when('controls.unmute', 'controls.unmute_position'),
];
const backgrounds = [
	...slides,
	when(
		'frames.background.image',
		'frames.background.alt frames.background.size frames.background.image_type frames.background.opacity',
		hasImage,
	),
];
const devices = ['desktop', 'tablet.landscape', 'tablet.portrait', 'mobile'];
const carousel = [
	when(
		'carousel_settings.arrows',
		devices.map((key) => 'responsive.' + key + '.navigation').join(' '),
	),
	when(
		'carousel_settings.dots',
		devices.map((key) => 'responsive.' + key + '.navigation_dots').join(' '),
	),
];
const timing = 'carousel_settings.autoplay_pause_hover carousel_settings.timeout';
const excerpts = 'settings.trim_manual_excerpt settings.read_more settings.excerpt_length';

const rules: Record<string, Rule[]> = {
	button: [when('design.hover', 'design.hover_background_color design.hover_text_color')],
	'google-map': [
		when(
			'settings.map_type',
			'settings.width settings.destination_url settings.new_window',
			oneOf('static'),
		),
		when(
			'settings.map_type',
			'settings.mobile_zoom settings.gesture_handling settings.disable_default_ui markers.markers_draggable directions',
			oneOf('interactive'),
		),
		when('styles.style_method', 'styles.styled_map_name', except('normal')),
		when('styles.style_method', 'styles.raw_json_map_styles', oneOf('raw_json')),
		when('styles.style_method', 'styles.custom_map_styles', oneOf('custom')),
	],
	image: [
		when(
			'image_shape.enable',
			'image_shape.shape image_shape.repeat image_shape.size image_shape.alignment',
		),
		when(
			'image',
			'size_external',
			(value, read) =>
				!(Number(value) > 0) && !!(scalar(value).match(/\D/) || read('image_fallback')),
		),
	],
	slider: slides,
	hero: [...backgrounds, when('design.fittext', 'design.fittext_compressor')],
	'layout-slider': [...backgrounds, when('design', 'design', () => false)],
	headline: [when('fittext', 'fittext_compressor')],
	'post-carousel': [
		...carousel,
		when('carousel_settings.autoplay', 'carousel_settings.arrows', except('continuous')),
		when('carousel_settings.autoplay', timing, except('off', '')),
	],
	'anything-carousel': [...carousel, when('carousel_settings.autoplay', timing)],
	'author-box': [when('settings.avatar', 'design.avatar')],
	blog: [
		when('template', 'settings.columns', oneOf('portfolio', 'masonry', 'grid')),
		when(
			'template',
			'settings.featured_image settings.content settings.date settings.author settings.tags settings.comment_count design.post design.title design.meta design.content ' +
				excerpts,
			except('portfolio'),
		),
		when(
			'template',
			'settings.featured_image_empty settings.filter_categories design.filter_categories design.featured_image',
			oneOf('portfolio'),
		),
		when('template', 'design.offset_post_meta', oneOf('offset')),
		when('template', 'design.overlay_post_category', oneOf('masonry')),
		when('template', 'design.pagination.dots_color', except('masonry')),
		when('settings.featured_image', 'settings.featured_image_size'),
		when('settings.content', excerpts, oneOf('excerpt')),
		when('settings.filter_categories', 'design.filter_categories'),
	],
	contact: [
		when('fields.type', 'fields.multiple_select', oneOf('select')),
		when('fields.type', 'fields.options', oneOf('select', 'checkboxes', 'radio')),
		when('fields.type', 'fields.options.default', oneOf('checkboxes')),
		when('settings.required_field_indicator', 'settings.required_field_indicator_message'),
		when(
			'spam.recaptcha.use_captcha',
			'spam.recaptcha.site_key spam.recaptcha.secret_key spam.recaptcha.theme spam.recaptcha.type spam.recaptcha.size',
			oneOf('v2'),
		),
		when(
			'spam.recaptcha.use_captcha',
			'spam.recaptcha.site_key_v3 spam.recaptcha.secret_key_v3',
			oneOf('v3'),
		),
		when('spam.simple.enabled', 'spam.simple.background spam.simple.color'),
	],
	features: [
		when('responsive', 'feature_spacing_mobile'),
		when('link_feature', 'title_link', (value) => !checked(value)),
	],
	'image-grid': [
		when(
			'display.attachment_size',
			'display.max_height display.max_width',
			(value) => !Array.isArray(value) && value !== 'custom_size',
		),
		when(
			'display.title_display',
			'display.title_position display.title_alignment display.title_font display.title_font_size display.title_color display.title_padding',
		),
	],
	'simple-masonry': [
		when(
			'title.display',
			'title.position title.alignment title.font title.font_size title.color title.padding',
		),
	],
	'recent-posts': [
		when('recent_settings.post_title', 'recent_settings.tag recent_design.title'),
		when('recent_settings.date', 'recent_settings.date_output_format'),
		when(
			'recent_settings.post_content',
			'recent_settings.excerpt_length recent_settings.excerpt_trim recent_settings.read_more recent_settings.read_more_text recent_design.excerpt recent_design.read_more',
			oneOf('excerpt'),
		),
		when('recent_settings.read_more', 'recent_settings.read_more_text recent_design.read_more'),
		when('recent_settings.featured_image', 'recent_design.featured_image'),
		when(
			'recent_design.featured_image.border_style',
			'recent_design.featured_image.border_color recent_design.featured_image.border_thickness',
			except('none'),
		),
		when(
			'recent_design.list_style.icon',
			'recent_design.list_style.image recent_design.list_style.max_size',
			oneOf('image'),
		),
		when('recent_design.list_style.icon', 'recent_design.list_style.indent', except('none')),
		when(
			'recent_design.list_style.icon',
			'recent_design.list_style.color',
			except('none', 'image'),
		),
	],
	'social-media-buttons': [
		when('design.theme', 'networks.border_color networks.border_hover_color', oneOf('wire')),
		when('design.hover', 'networks.icon_color_hover networks.button_color_hover'),
	],
	video: [
		when('host_type', 'video.self_sources playback.hide_controls', oneOf('self')),
		when(
			'host_type',
			'video.self_poster',
			(host, read) =>
				host === 'self' ||
				/\.(mp4|webm|ogg|ogv|m4v|mov)(?:[?#]|$)/i.test(
					scalar(read('video.external_video')),
				),
		),
		when('host_type', 'video.external_video playback.oembed', oneOf('external')),
	],
};
/** Resolve keys inside the same repeated item, including a parent repeater. */
function relative(source: string, target: Row): Row {
	const result: Row = [];
	let shared = true;
	for (const name of source.split('.')) {
		shared = shared && target[result.length] === name;
		result.push(name);
		if (shared && typeof target[result.length] === 'number') result.push(target[result.length]);
	}
	return result;
}

type State = (value: unknown) => string | undefined;
type Emitter = { source: string; state: State };

// Only a short list of legacy, declarative conditions is supported. Never
// evaluate a callback or JavaScript from a widget's form metadata.
function condition(expression: string, value: unknown, field: Definition) {
	const flag = field.type === 'checkbox' || field.type === 'toggle' ? checked(value) : !!value;
	switch (expression.trim().replace(/\s+/g, '')) {
		case 'true':
			return true;
		case 'false':
			return false;
		case 'val':
			return flag;
		case '!val':
			return !flag;
		case 'isNaN(val)':
			return Number.isNaN(Number(scalar(value)));
		case '!isNaN(val)':
			return !Number.isNaN(Number(scalar(value)));
	}
	const compare = /^val\s*([!=]==?)\s*(['"])(.*?)\2$/.exec(expression.trim());
	if (compare) return (scalar(value) === compare[3]) === compare[1].startsWith('=');
	return undefined;
}
function emitters(field: Definition, add: (alias: string, state: State) => void) {
	const settings = record(field.state_emitter);
	const args = Array.isArray(settings.args) ? settings.args.map(scalar) : [];
	if (settings.callback === 'select' && args[0]) {
		add(args[0], (value) => scalar(value));
	}
	if (settings.callback === 'checkbox' && args[0]) {
		add(args[0], (value) => (checked(value) ? 'true' : 'false'));
	}
	if (settings.callback !== 'conditional') return;
	const signals = new Map<string, [string, string][]>();
	for (const arg of args) {
		const match = /^([^\[\]]+)\[([^\]]+)\]\s*:\s*(.+)$/.exec(arg);
		if (!match) continue;
		const [, alias, state, expression] = match;
		signals.set(alias, [...(signals.get(alias) ?? []), [state, expression]]);
	}
	for (const [alias, conditions] of signals) {
		add(alias, (value) => {
			for (const [state, expression] of conditions) {
				const result = condition(expression, value, field);
				if (result === undefined) return undefined;
				if (result) return state;
			}
		});
	}
}

function handlers(field: Definition, signals: Map<string, Emitter>): Binding[] {
	const actions = new Map<string, Map<string, boolean>>();
	const fallback = new Map<string, boolean>();
	for (const [event, changes] of Object.entries(record(field.state_handler))) {
		const match = /^([^\[\]]+)\[([^\]]*)\]$/.exec(event);
		if (!match) continue;
		const action = scalar(Array.isArray(changes) ? changes[0] : changes);
		if (!['show', 'hide', 'slideUp', 'slideDown', 'fadeIn', 'fadeOut'].includes(action))
			continue;
		const visible = ['show', 'slideDown', 'fadeIn'].includes(action);
		const [, name, values] = match;
		if (name === '_else') {
			fallback.set(values, visible);
			continue;
		}
		const group = actions.get(name) ?? new Map<string, boolean>();
		for (const item of values.split(',')) group.set(item.trim(), visible);
		actions.set(name, group);
	}
	const bindings: Binding[] = [];
	for (const [alias, actionsForState] of actions) {
		const emitter = signals.get(alias);
		if (!emitter) continue;
		bindings.push({
			source: emitter.source,
			test: (value) => {
				const state = emitter.state(value);
				if (state === undefined) return true;
				return actionsForState.get(state) ?? fallback.get(alias) ?? true;
			},
		});
	}
	return bindings;
}

export function createVisibility(slug: string, schema: Schema, root: Instance, basePath: Row = []) {
	const definitions = new Map<string, Definition>();
	const signals = new Map<string, Emitter>();
	const targets = new Map<string, Binding[]>();
	const index = (fields: Schema, prefix: string, level: number) => {
		if (level > 24) return;
		for (const [name, field] of Object.entries(fields)) {
			if (!field) continue;
			const source = prefix + name;
			definitions.set(source, field);
			if (field.state_emitter)
				emitters(field, (alias, state) => signals.set(alias, { source, state }));
			if (field.fields && field.type !== 'widget')
				index(field.fields, source + '.', level + 1);
		}
	};
	index(schema, '', 0);
	if (Object.hasOwn(rules, slug)) {
		for (const [source, names, test] of rules[slug]) {
			if (!definitions.has(source)) continue;
			for (const name of names) {
				targets.set(name, [...(targets.get(name) ?? []), { source, test }]);
			}
		}
	}
	for (const [name, field] of definitions) {
		if (!field.state_handler) continue;
		const custom = handlers(field, signals);
		if (custom.length) targets.set(name, custom);
	}
	return (path: Row) => {
		const local = path.slice(basePath.length);
		const key = local.filter((part) => typeof part === 'string').join('.');
		const list = targets.get(key);
		if (!list) return true;
		const read: Read = (name) => {
			const value = get(root, [...basePath, ...relative(name, local)]);
			const field = definitions.get(name);
			if (field?.type === 'media' && !value) {
				const fallback = get(root, [...basePath, ...relative(name + '_fallback', local)]);
				if (fallback) return fallback;
			}
			if (value !== undefined && value !== null) return value;
			if (!field) return undefined;
			return (
				field.default ??
				field.default_preset ??
				(field.type === 'select' ? Object.keys(field.options || {})[0] : undefined)
			);
		};
		return list.every(({ source, test }) => test(read(source), read));
	};
}
