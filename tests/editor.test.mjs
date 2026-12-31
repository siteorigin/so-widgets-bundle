import test from 'node:test';
import assert from 'node:assert/strict';
import {
	applyPreset,
	newDefaults,
	duplicateRow,
	checked,
	toggleEnabled,
	toggleValue,
	choices,
	get,
	itemName,
	keys,
	mediaItem,
	merge,
	move,
	object,
	ordered,
	readForm,
	rows,
	set,
	queryValues,
	queryText,
	patchQuery,
	queryItems,
	changeQuery,
} from '../editor/model.ts';
import {
	carouselSource,
	finalStop,
	geometry,
	pageStart,
	position,
	thumbnailWindow,
} from '../editor/slider.ts';
import { providerCommand } from '../editor/slide-media.ts';
import { queryTypes } from '../editor/post-types.ts';

test('duplicating a grouped settings item never transfers the identity or a typed password', () => {
	const account = { origin: { type: 'password' }, title: { type: 'text' } };
	const fields = {
		...account,
		group: { type: 'section', fields: account },
		sites: { type: 'repeater', fields: account },
	};
	const entry = { title: 'Bay', origin: 'sowb-synthetic', _sow_password_row: 'local-test-row' };
	const data = {
		...entry,
		group: entry,
		sites: { 7: entry },
		extension_data: { source: 'opaque' },
	};
	const after = duplicateRow(data, fields);
	assert.deepEqual(after, {
		title: 'Bay',
		group: { title: 'Bay' },
		sites: { 7: { title: 'Bay' } },
		extension_data: { source: 'opaque' },
	});
	assert.equal(data.group.origin, 'sowb-synthetic');
	assert.equal(data.sites[7]._sow_password_row, 'local-test-row');
});

test('order controls read the active slots without deduplication or adding disabled headings', () => {
	const options = ['headline', 'divider', 'sub_headline'];
	assert.deepEqual(ordered(' sub_headline, headline ', options), ['sub_headline', 'headline']);
	assert.deepEqual(ordered({ 0: 'sub_headline', 2: 'headline', unrelated: 'divider' }, options), [
		'sub_headline',
		'headline',
	]);
	assert.deepEqual(ordered(['headline', 'obsolete', 'headline'], options), [
		'headline',
		'headline',
	]);
	assert.deepEqual(ordered('["divider","headline"]', options), ['divider', 'headline']);
	assert.deepEqual(ordered('', options), options);
	assert.deepEqual(ordered('{bad json}', options), options);
});

test('media commands are provider-specific and scoped to the player origin', () => {
	const yt = 'https://www.youtube-nocookie.com/embed/ACoastalWay?enablejsapi=1';
	assert.deepEqual(providerCommand(yt, 'unmute'), {
		origin: 'https://www.youtube-nocookie.com',
		message: { event: 'command', func: 'unMute', args: [] },
	});
	const vimeo = 'https://player.vimeo.com/video/1234?api=true';
	assert.deepEqual(providerCommand(vimeo, 'mute').message, { method: 'setMuted', value: true });
	assert.deepEqual(providerCommand(vimeo, 'pause').message, { method: 'pause' });
	assert.equal(providerCommand('https://www.youtube.com/watch?v=ACoastalWay', 'play'), null);
	assert.equal(providerCommand('https://example.test/embed/ACoastalWay', 'play'), null);
});

test('editing one nested widget keeps unchanged rows and old snapshots intact', () => {
	const initial = {
		frames: [
			{ buttons: [{ button: { text: 'Book now', url: 'post: 5' } }] },
			{ content: 'Next trip' },
		],
		extension: { enabled: true },
	};
	const path = ['frames', 0, 'buttons', 0, 'button', 'text'];
	const updated = set(initial, path, 'Learn more');
	assert.equal(get(updated, path), 'Learn more');
	assert.equal(initial.frames[0].buttons[0].button.text, 'Book now');
	assert.equal(updated.frames[0].buttons[0].button.url, 'post: 5');
	assert.equal(updated.frames[1], initial.frames[1]);
	assert.equal(updated.extension, initial.extension);
});

test('classic forms preserve HTML entities and distinguish unreadable JSON from an empty form', () => {
	assert.deepEqual(readForm('[]'), {});
	assert.deepEqual(readForm(' {} '), {});
	assert.deepEqual(readForm(''), {});
	assert.equal(readForm('{"text":"before"quote"after"}'), undefined);
	assert.equal(readForm('null'), undefined);
	assert.equal(readForm('[1]'), undefined);
	assert.deepEqual(readForm('{"text":"\\u0026quot;Waves\\u0026quot;"}'), {
		text: '&quot;Waves&quot;',
	});
});

test('classic objects, sparse repeaters and nested insertions retain values', () => {
	assert.deepEqual(object('{"title":"Cape"}'), { title: 'Cape' });
	assert.deepEqual(object('{partial'), {});
	assert.deepEqual(rows({ 0: { title: 'One' }, 4: { title: 'Two' } }), [
		{ title: 'One' },
		{ title: 'Two' },
	]);
	assert.deepEqual(mediaItem('background.image', 19, '/cape.jpg'), {
		background: { image: 19, image_fallback: '/cape.jpg' },
	});
	assert.deepEqual(mediaItem('image', 21, '/two.jpg'), { image: 21, image_fallback: '/two.jpg' });
	assert.equal(itemName({ widget: { text: '<b>Visit</b>' } }), 'Visit');
});

test('presets merge nested values and replace ordered lists', () => {
	const before = { design: { align: 'left', padding: '1em' }, order: ['headline', 'divider'] };
	const after = merge(before, { design: { align: 'center' }, order: ['divider', 'headline'] });
	assert.deepEqual(after, {
		design: { align: 'center', padding: '1em' },
		order: ['divider', 'headline'],
	});
	assert.equal(before.design.align, 'left');
	assert.deepEqual(move([1, 2, 3], 2, 0), [3, 1, 2]);
	assert.deepEqual(move([1, 2, 3], 0, -1), [1, 2, 3]);
});

test('checkbox and selection contracts include legacy booleans and nested groups', () => {
	for (const value of [true, 1, '1', 'yes', 'on', 'true', 'enabled'])
		assert.equal(checked(value), true);
	for (const value of [false, 'false', 0, '0', 'off', '']) assert.equal(checked(value), false);
	assert.deepEqual(keys({ left: 'on', right: 'off' }), ['left']);
	assert.deepEqual(choices({ options: { links: { a: 'A' }, b: 'B' } }), [
		['a', 'links / A'],
		['b', 'B'],
	]);
});

test('post type restrictions control labels, suggestions and the first query edit', () => {
	const publicTypes = { post: 'Posts', page: 'Pages', attachment: 'Files', _all: 'All' };
	const subset = { type: 'posts', post_types: ['page'] };
	const initial = queryTypes('additional=meta_key%3Dtrail%26order%3DASC', subset, publicTypes);
	assert.deepEqual(initial.options, { page: 'Pages' });
	assert.deepEqual(initial.selected, ['page']);
	assert.equal(initial.types, 'page');
	assert.equal(initial.initial, 'additional=meta_key%3Dtrail%26order%3DASC&post_type=page');
	const stale = { post_type: ['season', 'page'], producer: { tint: 'blue' } };
	const reopened = queryTypes(stale, subset, publicTypes);
	assert.equal(reopened.types, 'page');
	assert.deepEqual(reopened.missing, ['season']);
	assert.equal(reopened.initial, stale);
	assert.equal(reopened.multiple, true);
	const unavailable = queryTypes(
		'post_type=season&meta_value=',
		{ type: 'posts', post_types: [] },
		publicTypes,
	);
	assert.deepEqual(unavailable.options, {});
	assert.deepEqual(unavailable.selected, []);
	assert.equal(unavailable.initial, 'post_type=season&meta_value=');
	assert.equal(unavailable.types, '');
	const labels = queryTypes(
		{},
		{
			...subset,
			post_types: ['_all', 'page'],
			query_fields: {
				post_type: { options: { hidden: 'Hidden', page: 'Library', _all: 'Everything' } },
			},
		},
		publicTypes,
	);
	assert.deepEqual(labels.options, { page: 'Library', _all: 'Everything' });
	assert.deepEqual(labels.initial, { post_type: 'page' });
	const unrestricted = queryTypes('orderby=title', { type: 'posts' }, publicTypes);
	assert.equal(unrestricted.initial, 'orderby=title');
	assert.equal(unrestricted.types, 'post');
	assert.deepEqual(unrestricted.options, publicTypes);
});

test('query form edits keep unknown encoded settings intact', () => {
	const value =
		'post_type=post&tax_query=category%3Anews%2Ccity&additional=order%3DASC%26s%3DCape%2BTown';
	const next = changeQuery(value, 'post_type', 'page');
	assert.deepEqual(queryValues(next), {
		post_type: 'page',
		tax_query: 'category:news,city',
		additional: 'order=ASC&s=Cape+Town',
	});
	assert.deepEqual(changeQuery({ post_type: 'page' }, 'orderby', 'title'), {
		post_type: 'page',
		orderby: 'title',
	});
	assert.equal(
		changeQuery('{"post_type":"page"}', 'orderby', 'title'),
		'{"post_type":"page","orderby":"title"}',
	);
});

test('carousel breakpoints select finite, bounded item windows', () => {
	const settings = {
		desktop: { slides_to_show: 4 },
		tablet: {
			landscape: { breakpoint: 1150, slides_to_show: 3 },
			portrait: { breakpoint: 900, slides_to_show: 2 },
		},
		mobile: { breakpoint: 480, slides_to_show: 1, navigation: false },
	};
	const options = { visible: 4, step: 2 };
	assert.equal(geometry(settings, 1500, 8, options).visible, 4);
	assert.equal(geometry(settings, 1120, 8, options).visible, 3);
	assert.equal(geometry(settings, 768, 8, options).visible, 2);
	assert.deepEqual(geometry(settings, 375, 8, options), {
		visible: 1,
		last: 7,
		step: 1,
		arrows: false,
		dots: true,
	});
	assert.equal(geometry(settings, 1440, 2, options).last, 0);
	assert.equal(geometry({}, 1110, 0, options).visible, 1);
});

test('Classic carousel navigation uses inclusive global ranges independently of movement', () => {
	const settings = {
		desktop: { slides_to_scroll: 1 },
		tablet: {
			landscape: { breakpoint: 1080, slides_to_scroll: 2, navigation_dots: false },
			portrait: { breakpoint: 780, slides_to_scroll: 1, navigation: false },
		},
		mobile: { breakpoint: 480, slides_to_scroll: 1, navigation: true },
	};
	const options = { visible: 4, step: 1 };
	const fixed = thumbnailWindow(770, 244.8, 15);
	const at = (width) => geometry(settings, width, 8, options, fixed, [480, 1025, 1366]);
	assert.equal(at(1370).dots, true);
	assert.equal(at(1366).dots, false);
	assert.equal(at(1025).dots, false);
	assert.equal(at(1025).arrows, false);
	assert.equal(at(1024).dots, true);
	assert.equal(at(900).step, 2);
	assert.equal(at(780).step, 2);
	assert.equal(at(779).step, 1);
	assert.equal(at(480).arrows, false);
	assert.equal(at(479).arrows, true);
	assert.equal(geometry(settings, 900, 8, options, fixed).arrows, true);
});

test('Classic tablet landscape counts do not narrow tall canvases', () => {
	const settings = {
		desktop: { slides_to_show: 5, slides_to_scroll: 3 },
		tablet: {
			landscape: { breakpoint: 1140, slides_to_show: 4, slides_to_scroll: 2 },
			portrait: { breakpoint: 790, slides_to_show: 3, slides_to_scroll: 2 },
		},
		mobile: { breakpoint: 452, slides_to_show: 2, slides_to_scroll: 1 },
	};
	const at = (width, landscape) =>
		geometry(
			settings,
			width,
			8,
			{ visible: 5, step: 3 },
			undefined,
			[480, 1025, 1366],
			landscape,
		);
	assert.equal(at(900, false).visible, 5);
	assert.equal(at(900, false).step, 3);
	assert.equal(at(900, true).visible, 4);
	assert.equal(at(900, true).step, 2);
	assert.equal(at(789, false).visible, 3);
	assert.equal(at(451, true).visible, 2);
});

test('Classic looping strips have a last wraparound stop only for overlapping views', () => {
	assert.equal(finalStop(8, 3, 3, true), 5);
	assert.equal(finalStop(8, 5, 3, true), 6);
	assert.equal(finalStop(8, 5, 3, false), 3);
	assert.equal(finalStop(8, 2, 1, true), 7);
	assert.equal(finalStop(8, 2, 1, false), 6);
	assert.equal(finalStop(2, 3, 1, true), 0);
	assert.equal(finalStop(1, 1, 1, true), 0);
});

test('base carousel reserves the crop size and bounds its final scroll step', () => {
	const settings = {
		desktop: { slides_to_show: 3 },
		mobile: { breakpoint: 455, navigation: false, navigation_dots: false, slides_to_show: 1 },
	};
	const options = { step: 1, visible: 4 };
	const fixed = thumbnailWindow(640, 244.8, 15);
	assert.deepEqual(fixed, { stride: 259.8, visible: 2, partial: true });
	assert.deepEqual(thumbnailWindow(180, 244.8, 15), { stride: 195, visible: 1, partial: false });
	assert.equal(thumbnailWindow(0, 244.8, 15), null);
	assert.equal(thumbnailWindow(640, NaN, 15), null);
	assert.equal(thumbnailWindow(504.6, 244.8, 15).partial, false);
	assert.equal(geometry(settings, 940, 8, options, fixed).last, 6);
	assert.equal(geometry(settings, 940, 1, options, fixed).last, 0);
	assert.equal(geometry(settings, 455, 8, options).visible, 3);
	assert.equal(geometry(settings, 455, 8, options).arrows, false);
	assert.equal(geometry(settings, 454, 8, options).visible, 1);
	assert.equal(geometry(settings, 456, 8, options).dots, true);
});

test('carousels wrap only at either endpoint and partial pages stop at the last item', () => {
	assert.equal(position(2, 1, 2, 3, true), 3);
	assert.equal(position(3, -1, 2, 3, true), 2);
	assert.equal(position(1, -1, 2, 3, true), 0);
	assert.equal(position(1, 1, 2, 3, false), 2);
	assert.equal(position(3, 1, 2, 3, true), 0);
	assert.equal(position(3, 1, 2, 3, false), 3);
	assert.equal(position(0, -1, 2, 3, true), 3);
	assert.equal(position(0, -1, 2, 3, false), 0);
});

test('carousel pages follow the step across item loads, swipes and changes of width', () => {
	const stops = (count, visible, step) =>
		Array.from({ length: count }, (_, i) => i).filter(
			(i) => pageStart(i, step, count - visible) === i,
		);
	assert.deepEqual(stops(4, 2, 2), [0, 2]);
	assert.deepEqual(stops(5, 2, 2), [0, 2, 3]);
	assert.deepEqual(stops(6, 2, 2), [0, 2, 4]);
	assert.deepEqual(stops(5, 1, 1), [0, 1, 2, 3, 4]);
	assert.deepEqual(stops(5, 5, 2), [0]);
	assert.equal(pageStart(1, 2, 3), 0);
	assert.equal(pageStart(3, 2, 3), 3);
});
test('post carousel requests stay on the same WordPress installation', () => {
	const home = 'https://site.test/wordpress/page/';
	const action = '/wordpress/wp-admin/admin-ajax.php?action=sow_carousel_load';
	assert.equal(carouselSource(action, home).origin, 'https://site.test');
	assert.equal(carouselSource('https://other.test' + action, home), null);
	assert.equal(carouselSource('/news/', home), null);
	assert.equal(carouselSource(undefined, home), null);
});
test('preset scopes preserve row boundaries, root settings and intentional blanks', () => {
	const root = {
		rows: [
			{ theme: 'cool', color: '#000' },
			{ theme: 'cool', color: '#eee' },
		],
		enabled: true,
	};
	const inline = { type: 'presets', values: { warm: { color: '#f80' } } };
	const choice = applyPreset(root, ['rows', 0, 'theme'], inline, 'warm');
	assert.deepEqual(choice.rows[0], { theme: 'warm', color: '#f80' });
	assert.equal(choice.rows[1], root.rows[1]);
	assert.equal(root.rows[0].color, '#000');
	assert.deepEqual(choices(inline), [['warm', 'Warm']]);
	const legacy = {
		type: 'presets',
		options: { guide: { label: 'Guide', values: { enabled: false } } },
	};
	assert.deepEqual(choices(legacy), [['guide', 'Guide']]);
	assert.equal(applyPreset(choice, ['style', 'key'], legacy, 'guide').enabled, false);
	const carousel = {
		type: 'section',
		fields: {
			autoplay: {
				type: 'presets',
				default_preset: 'off',
				preset_scope: 'widget',
				presets: { off: { controls: { timeout: 0 } } },
			},
		},
	};
	assert.deepEqual(newDefaults({ controls: carousel }), {
		controls: { timeout: 0, autoplay: 'off' },
	});
	assert.deepEqual(newDefaults({ controls: carousel }, { controls: { autoplay: '' } }), {
		controls: { autoplay: '' },
	});
});
test('new frame and layout defaults are stored while explicit blank values stay blank', () => {
	const row = {
		background: { type: 'section', fields: { color: { type: 'color', default: '#333333' } } },
	};
	const field = {
		layout: {
			type: 'section',
			fields: {
				desktop: {
					type: 'section',
					fields: { padding_sides: { type: 'measurement', default: '20px' } },
				},
			},
		},
	};
	const draft = newDefaults(field, { panels_info: { id: 'abc' } });
	assert.deepEqual(draft, {
		panels_info: { id: 'abc' },
		layout: { desktop: { padding_sides: '20px' } },
	});
	assert.deepEqual(newDefaults(row), { background: { color: '#333333' } });
	assert.deepEqual(newDefaults(row, { background: { color: '' } }), {
		background: { color: '' },
	});
});
test('post queries decode bracket groups, JSON subvalues and repeated ID fields', () => {
	const query =
		'?post_type[]=post&post_type[]=page&post__in[0]=49&post__in[1]=3&date_query_relative[from][value]=6&date_query_relative[from][unit]=months&meta_query[relation]=OR&meta_query[0][key]=colour&meta_query[0][value]=';
	assert.deepEqual(queryValues(query), {
		post_type: ['post', 'page'],
		post__in: ['49', '3'],
		date_query_relative: { from: { value: '6', unit: 'months' } },
		meta_query: { relation: 'OR', 0: { key: 'colour', value: '' } },
	});
	const updated = patchQuery(query, {
		post_type: ['page', 'post'],
		post__in: undefined,
		date_type: 'relative',
	});
	assert.match(updated, /^\?date_query_relative\[from\]\[value\]=6/);
	assert.deepEqual(queryValues(updated).post_type, ['page', 'post']);
	assert.equal(queryValues(updated).post__in, undefined);
	assert.equal(queryValues(updated).date_type, 'relative');
	assert.deepEqual(queryValues(updated).meta_query, queryValues(query).meta_query);
});
test('filtered post selectors keep their keys, raw encoding and intentional blanks', () => {
	const raw =
		'?post_type=post&amp;post__in[]=83&amp;post__in%5b%5d=52&amp;order=ASC&amp;posts_per_page=2&amp;meta_query[0][value]=A%26amp%3BB&amp;meta_query%5B0%5D%5Bkey%5D=place&amp;extra=%2f%23';
	const fields = queryValues(raw);
	assert.deepEqual(fields, {
		post_type: 'post',
		post__in: ['83', '52'],
		order: 'ASC',
		posts_per_page: '2',
		meta_query: [{ value: 'A&amp;B', key: 'place' }],
		extra: '/#',
	});
	assert.equal(queryText(raw), raw.replaceAll('&amp;', '&'));
	const patched = patchQuery(raw, {
		post__in: ['52', '83'],
		order: 'DESC',
		offset: 0,
		meta_value: '',
	});
	assert(patched.startsWith(raw.replace(/&amp;post__in.*?&amp;order=ASC/, '')));
	assert.deepEqual(queryValues(patched), {
		...fields,
		post__in: ['52', '83'],
		order: 'DESC',
		offset: '0',
		meta_value: '',
	});
	assert.equal(
		changeQuery('?s=walks&amp;custom=%26amp%3B&author=3', 's', undefined),
		'?custom=%26amp%3B&author=3',
	);
	assert.equal(
		queryText('s=%26amp%3Border%3DDESC&amp;escaped+title&amp;not=a'),
		's=%26amp%3Border%3DDESC&amp;escaped+title&not=a',
	);
	assert.equal(
		queryText('x=a&#038;order=DESC&amp;note with spaces=x'),
		'x=a&#038;order=DESC&amp;note with spaces=x',
	);
	const nested = {
		additional: 'order=ASC&amp;meta_value=warm%26cold',
		custom: { term: 'A&amp;B' },
	};
	assert.deepEqual(changeQuery(nested, 'offset', 1), { ...nested, offset: 1 });
	assert.equal(queryValues(nested.additional).meta_value, 'warm&cold');
	const wrapped = 'additional=post__in%3D12%252C24%26amp%3Border%3DASC&amp;offset=2';
	assert.equal(queryText(queryValues(wrapped).additional), 'post__in=12%2C24&order=ASC');
	assert.equal(changeQuery(wrapped, 'offset', '3'), wrapped.slice(0, -1) + '3');
});
test('query edits do not re-encode additional parameters, zero and intentional blanks', () => {
	const original =
		'additional=s%3DPlan%2520a%2520route%26post_type%3Dpost&custom=%2f%23&custom=%2B';
	const changed = changeQuery(original, 'date_query', {
		after: '2026-01-01',
		before: '2026-03-31',
	});
	assert(changed.startsWith(original + '&'));
	assert.deepEqual(queryValues(changed).date_query, {
		after: '2026-01-01',
		before: '2026-03-31',
	});
	assert.equal(changeQuery(changed, 'date_query', undefined), original);
	assert.equal(queryValues(changeQuery(changed, 'offset', 0)).offset, '0');
	assert.equal(queryValues(changeQuery(changed, 'meta_value', '')).meta_value, '');
	const json = JSON.stringify({ post_type: ['post'], post__in: [1, 5], unknown: { meta: '0' } });
	assert.deepEqual(JSON.parse(patchQuery(json, { post__in: undefined, order: 'ASC' })), {
		post_type: ['post'],
		unknown: { meta: '0' },
		order: 'ASC',
	});
});
test('term chips preserve inherited taxonomy names and manual order', () => {
	assert.deepEqual(queryItems('beach,garden,region:city,cape,region:city', true), [
		'category:beach',
		'category:garden',
		'region:city',
		'region:cape',
	]);
	assert.deepEqual(queryItems(['4', 2, '4', '', 9]), ['4', '2', '9']);
	assert.deepEqual(queryItems(' 9,4,3,9 '), ['9', '4', '3']);
});
test('network defaults follow a new selection, preserving custom links, colors and deliberate blanks', () => {
	const name = ['networks', 0, 'name'];
	const settings = {
		type: 'select',
		preserve_custom: true,
		presets: {
			phone: { url: 'tel:', icon_color: '#fff', button_color: '#99e5aa' },
			website: { url: 'https://example.org/', icon_color: '#333', button_color: '#fff' },
		},
	};
	const start = { networks: [{}, { name: 'phone', url: 'tel:+123' }] };
	const selected = applyPreset(start, name, settings, 'phone');
	assert.deepEqual(selected.networks[0], { name: 'phone', ...settings.presets.phone });
	selected.networks[0].button_color = '';
	selected.networks[0].url = 'https://example.org/route/';
	const changed = applyPreset(selected, name, settings, 'website');
	assert.deepEqual(changed.networks[0], {
		name: 'website',
		url: 'https://example.org/route/',
		icon_color: '#333',
		button_color: '',
	});
	assert.equal(changed.networks[1], start.networks[1]);
	assert.equal(selected.networks[0].name, 'phone');
});
test('nested toggles respect classic open state and synchronize both generations on edits', () => {
	assert.equal(toggleEnabled({ so_field_container_state: 'open' }), true);
	assert.equal(toggleEnabled({ so_field_container_state: 'closed' }, true), false);
	assert.equal(toggleEnabled({ state: 'on', so_field_container_state: 'closed' }), true);
	assert.equal(
		toggleEnabled({ enabled: false, state: true, so_field_container_state: 'open' }),
		false,
	);
	assert.equal(toggleEnabled({}, { enabled: true }), true);
	const row = { so_field_container_state: 'open', color: '#425684' };
	const closed = toggleValue(row, false);
	assert.deepEqual(closed, {
		enabled: false,
		so_field_container_state: 'closed',
		color: '#425684',
	});
	assert.equal(row.so_field_container_state, 'open');
	assert.equal(toggleValue(closed, true).so_field_container_state, 'open');
	assert.deepEqual(
		newDefaults({
			shadow: {
				type: 'toggle',
				default: true,
				fields: { color: { type: 'color', default: '#000' } },
			},
		}),
		{ shadow: { enabled: true, so_field_container_state: 'open', color: '#000' } },
	);
});
