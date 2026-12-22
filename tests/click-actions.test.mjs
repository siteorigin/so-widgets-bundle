import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { shouldCancel } from '../editor/click-actions.ts';

function services() {
	const log = [];
	const calls =
		(name) =>
		(...args) =>
			log.push([name, ...args]);
	const providers = {
		PUM: { open: calls('popup') },
		Calendly: { initPopupWidget: calls('calendar') },
		ga: calls('ga'),
		gtag: calls('gtag'),
		fbq: calls('fbq'),
		dataLayer: [],
	};
	return { providers, log };
}

const url = 'https://calendly.com/example/walk';
const metadata = { event_category: 'Walks', event_label: 'Guide' };
const supported = [
	[
		['popup', true, 314],
		['popup', 314],
	],
	[
		['calendar', true, url],
		['calendar', { url }],
	],
	[
		['analytics', false, 'Paths & walks', 'click'],
		['ga', 'send', 'event', 'Paths & walks', 'click'],
	],
	[
		['analytics', true, 'Walks', 'click', 'Guide'],
		['ga', 'send', 'event', 'Walks', 'click', 'Guide'],
	],
	[
		['tag', false, 'tour_2'],
		['gtag', 'event', 'tour_2'],
	],
	[
		['tag', true, 'click', metadata],
		['gtag', 'event', 'click', metadata],
	],
	[
		['pixel', false, 'Lead'],
		['fbq', 'track', 'Lead'],
	],
	[['layer', true, 'walk'], { event: 'walk' }],
];

test('only call the installed integration and preserve explicit native behavior', () => {
	for (const [payload, result] of supported) {
		const { providers, log } = services();
		const raw = JSON.stringify(payload);
		assert.equal(shouldCancel(raw, providers), payload[1]);
		assert.deepEqual(log.concat(providers.dataLayer), [result]);
		assert.equal(shouldCancel(raw, {}), false, 'an absent provider preserves navigation');
	}
});

test('an unavailable, throwing or invalid provider cannot block the form', () => {
	const raw = JSON.stringify(['popup', true, 314]);
	for (const PUM of [
		null,
		{},
		{ open: false },
		{
			open() {
				throw new Error('offline');
			},
		},
	])
		assert.equal(shouldCancel(raw, { PUM }), false);
	assert.equal(shouldCancel('["layer",true,"walk"]', { dataLayer: {} }), false);
});

test('reject unsupported field types and unknown or partial calls before invoking providers', () => {
	const { providers, log } = services();
	for (const item of [
		'PUM.open(314)',
		null,
		{},
		[],
		['popup'],
		['popup', 'true', 314],
		['popup', true, '314'],
		['popup', true, 0],
		['popup', true, 1.5],
		['popup', true, 1_000_000_000],
		['calendar', true, url + '?option=1'],
		['calendar', true, 'https://example.org/walk'],
		['calendar', true, 'http://calendly.com/walk'],
		['analytics', true, 'Walks'],
		['analytics', true, 'Walks', 1],
		['analytics', true, 'Walks', 'click', 'Guide', 2],
		['tag', true, 'tour', []],
		['tag', true, 'tour', {}],
		['tag', true, 'tour', { another: 'A' }],
		['tag', true, 'tour', { event_label: 17 }],
		['pixel', true, 'Lead', {}],
		['layer', true, ''],
		['missing', true, 1],
		['tag', true, 'a'.repeat(65)],
	])
		assert.equal(shouldCancel(JSON.stringify(item), providers), false);
	for (const raw of [' [', 'PUM.open(314);', ' '.repeat(1025) + '["popup",true,314]'])
		assert.equal(shouldCancel(raw, providers), false);
	assert.deepEqual(log, []);
	assert.deepEqual(providers.dataLayer, []);
});

test('the external adapter neither evaluates source text nor fetches provider libraries', () => {
	const source = readFileSync(new URL('../assets/click-actions.js', import.meta.url), 'utf8');
	assert.doesNotMatch(
		source,
		/\beval\s*\(|\bFunction\s*\(|\bimport\s*\(|\bfetch\s*\(|XMLHttpRequest|createElement\s*\(|\.innerHTML|\.setAttribute\(|\bonclick\s*=/,
	);
});
