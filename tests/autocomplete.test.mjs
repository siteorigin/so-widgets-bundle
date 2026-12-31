import test from 'node:test';
import assert from 'node:assert/strict';
import { lookup, lookupOptions, lookupRows } from '../editor/autocomplete.ts';

test('A classic field keeps provider options separate from request and form keys', () => {
	const flags = lookupOptions({
		type: 'autocomplete',
		ajax_data: {
			scope: 22,
			tax: 'Name & Range',
			nested: {},
			_widgets_nonce: 'test',
			ACTION: 'replace',
			postTypes: 'pick',
			term: 'override',
			postId: 40,
			query: 'override',
			'unwanted[]': 2,
			constructor: 'reserved',
		},
	});
	assert.deepEqual(Object.fromEntries(new URLSearchParams(flags)), {
		scope: '22',
		tax: 'Name & Range',
	});
});
test('PHP results with holes work without changing the active identifier or title', () => {
	const raw = {
		2: { value: 27, label: 'Tide', type: 'page' },
		4: { value: '27', label: 'duplicate' },
		9: { value: '123456789012345678903' },
		10: { value: '0' },
		12: { value: '38', label: 'Forest', type: 'post' },
	};
	assert.deepEqual(lookupRows('posts', raw), [
		{ value: '27', label: 'Tide', type: 'page' },
		{ value: '38', label: 'Forest', type: 'post' },
	]);
	assert.deepEqual(
		lookupRows('terms', [
			{ value: 'post_tag:%e6%b0%b4', label: '水', type: 'post_tag' },
			{ value: 'a,b' },
		]),
		[{ value: 'post_tag:%e6%b0%b4', label: '水', type: 'post_tag' }],
	);
});
test('Unsupported lookups never send a credential, and the old layout provider finds the title in the URL', async (t) => {
	const origin = 'https://example.test',
		nonce = 'sample nonce';
	const original = globalThis.window;
	const config = {
		ajax: 'https://outside.test/wp-admin/admin-ajax.php',
		nonces: { widgets: nonce },
	};
	globalThis.window = {
		location: { origin, href: origin + '/wp-admin/' },
		sowbConfig: config,
		icl_this_lang: 'fr',
	};
	t.after(() => {
		if (original === undefined) delete globalThis.window;
		else globalThis.window = original;
	});
	const send = t.mock.method(globalThis, 'fetch', async () => new Response('[]'));
	const query = (source, params = '') =>
		lookup(source, params, 'Sur la côte', 'page', 43, new AbortController().signal);
	await assert.rejects(query('posts'));
	config.ajax = '/wp-admin/admin-ajax.php';
	await assert.rejects(query('other'));
	config.nonces.widgets = '';
	await assert.rejects(query('terms'));
	assert.equal(send.mock.callCount(), 0);
	config.nonces.widgets = nonce;
	await query('posts', 'so_premium_custom_layouts=1');
	await query('terms');
	await query('posts');
	const [[url, options], [terms, termOptions], [posts, postOptions]] = send.mock.calls.map(
		(call) => call.arguments,
	);
	assert.equal(url.searchParams.get('query'), 'Sur la côte');
	assert.equal(url.searchParams.has('_widgets_nonce'), false);
	assert.equal(options.mode, 'same-origin');
	assert.equal(options.redirect, 'error');
	assert.deepEqual(Object.fromEntries(options.body), {
		action: 'so_widgets_search_posts',
		_widgets_nonce: nonce,
		so_premium_custom_layouts: '1',
		postTypes: 'page',
		postId: '43',
		language: 'fr',
	});
	assert.equal(terms.search, '');
	assert.equal(termOptions.body.get('term'), 'Sur la côte');
	assert.equal(termOptions.body.get('action'), 'so_widgets_search_terms');
	assert.equal(posts.search, '');
	assert.equal(postOptions.body.get('query'), 'Sur la côte');
});
