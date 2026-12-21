import test from 'node:test';
import assert from 'node:assert/strict';
import {
	applyPreset,
	newDefaults,
	checked,
	choices,
	get,
	itemName,
	keys,
	mediaItem,
	merge,
	move,
	object,
	rows,
	set,
	queryValues,
	changeQuery,
} from '../editor/model.ts';
import { carouselSource, geometry, position } from '../editor/slider.ts';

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

test('carousels wrap only at either endpoint and partial pages stop at the last item', () => {
	assert.equal(position(2, 1, 2, 3, true), 3);
	assert.equal(position(3, 1, 2, 3, true), 0);
	assert.equal(position(3, 1, 2, 3, false), 3);
	assert.equal(position(0, -1, 2, 3, true), 3);
	assert.equal(position(0, -1, 2, 3, false), 0);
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
