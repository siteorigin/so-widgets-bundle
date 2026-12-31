import assert from 'node:assert/strict';

/** Exercise a real anonymous REST request with WordPress's REST_REQUEST constant set. */
export async function summaryRest(url, fixture) {
	assert(['localhost', '127.0.0.1', '[::1]'].includes(url.hostname));
	try {
		const ids = JSON.parse(fixture('summary-seed'));
		assert.deepEqual(Object.keys(ids), ['auto', 'manual', 'empty']);
		const get = async (route, include = '') => {
			const query = new URL('/', url);
			query.searchParams.set('rest_route', '/wp/v2/posts' + route);
			query.searchParams.set('_fields', 'id,content,excerpt');
			if (include) query.searchParams.set('include', include);
			const response = await fetch(query, {
				redirect: 'error',
				signal: AbortSignal.timeout(15000),
			});
			assert.equal(response.status, 200);
			return response.json();
		};
		const verify = (post) => {
			assert.equal(post.content.raw, undefined);
			assert.equal(post.excerpt.raw, undefined);
			const body = post.content.rendered;
			const summary = post.excerpt.rendered;
			assert.doesNotMatch(body + summary, /MembersDock/);
			assert.match(body, /Harbor[\s\S]*Path/);
			assert.match(body, /North[\s\S]*Shore/);
			if (post.id === ids.empty) {
				assert.equal(summary.replace(/<[^>]*>/g, '').trim(), '');
			} else {
				assert.match(
					summary,
					post.id === ids.auto ? /Harbor[\s\S]*Path/ : /Hill[\s\S]*Cove/,
				);
			}
		};
		for (const id of Object.values(ids)) {
			const item = await get('/' + id);
			assert.equal(item.id, id);
			verify(item);
		}
		const batch = await get('', Object.values(ids).join(','));
		assert.deepEqual(new Set(batch.map(({ id }) => id)), new Set(Object.values(ids)));
		batch.forEach(verify);
		console.log(
			'Verified public content and three summary modes over REST, individually and in a collection.',
		);
	} finally {
		fixture('summary-cleanup');
	}
}
