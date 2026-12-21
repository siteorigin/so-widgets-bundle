/** Boot a mixed upgrade through the normal plugin list and WP-CLI's early eval-file path. */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const wp = process.env.SOWB_TEST_WP || 'wp';
const user = process.env.SOWB_TEST_USER;
assert(user, 'Specify an administrator on a local clone using SOWB_TEST_USER.');
const flags = ['--user=' + user];
if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
const run = (...args) => execFileSync(wp, [...args, ...flags], { encoding: 'utf8' });
const site = new URL(run('option', 'get', 'home', '--skip-plugins', '--skip-themes').trim());
assert(['127.0.0.1', 'localhost', '[::1]'].includes(site.hostname), 'Use a local clone.');
const plugins = JSON.parse(
	run('plugin', 'list', '--skip-update-check', '--format=json', '--fields=name,status,version'),
);
for (const slug of ['siteorigin-panels', 'siteorigin-premium', 'so-widgets-bundle']) {
	const plugin = plugins.find(({ name }) => name === slug);
	assert.equal(plugin?.status, 'active', slug);
	console.log(slug, plugin.version);
}
console.log(run('eval-file', fileURLToPath(new URL('legacy-premium.php', import.meta.url))).trim());

if (process.env.SOWB_LEGACY_HTTP === '1') {
	const { randomBytes } = await import('node:crypto');
	const marker = 'sow-admin-blog-' + randomBytes(10).toString('hex');
	const file = fileURLToPath(new URL('fixtures/legacy-blog.php', import.meta.url));
	const fixture = (action) => run('eval-file', file, action, marker);
	const get = async (url) => {
		assert.equal(url.origin, site.origin);
		const response = await fetch(url, {
			redirect: 'error',
			signal: AbortSignal.timeout(45000),
		});
		assert(response.ok, 'Expected a local WordPress response.');
		return response.text();
	};
	try {
		const page = JSON.parse(fixture('create'));
		const body = await get(new URL(page.url));
		const localized = body.match(/\bvar sowBlogAddon\s*=\s*({[^}]+})\s*;/);
		assert(localized, 'The older add-on localized its Blog controls.');
		const endpoint = new URL(JSON.parse(localized[1])['ajax-url']);
		const hooks = [
			...body.matchAll(/<div\b[^>]*\bclass="sow-blog sow-blog-layout-grid\b[^"]*"[^>]*>/g),
		];
		assert.equal(hooks.length, 5);
		const links = [];
		for (const row of hooks) {
			const key = row[0].match(/\bdata-hash="([0-9a-z]+)"/)?.[1];
			if (!key) continue;
			const url = new URL(endpoint);
			url.searchParams.set('action', 'sow_blog_load_posts');
			url.searchParams.set('paged', '2');
			url.searchParams.set('instance_hash', key);
			const result = JSON.parse(await get(url));
			assert(
				result.html.includes(marker + ' Route 3') &&
					result.html.includes(marker + ' Route 4'),
			);
			assert(!result.html.includes(marker + ' Route 1'));
			links.push(url);
		}
		assert.equal(links.length, 4);
		fixture('hide');
		const hidden = await get(links[0]);
		assert(!hidden.includes(marker), 'Hidden listing no longer supplies public AJAX content.');
		console.log('Verified guest AJAX with four pagination modes and a newly private document.');
	} finally {
		fixture('clean');
	}
}
