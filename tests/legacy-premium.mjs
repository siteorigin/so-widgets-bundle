/** Boot a mixed upgrade through the normal plugin list and WP-CLI's early eval-file path. */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { legacyImporter } from './legacy-importer.mjs';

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
console.log(
	run(
		'--context=admin',
		'eval-file',
		fileURLToPath(new URL('fixtures/legacy-document.php', import.meta.url)),
	).trim(),
);

async function guestControls(url, marker) {
	const { chromium } = await import('playwright');
	const browser = await chromium.launch({ headless: true });
	try {
		const page = await browser.newPage({ viewport: { width: 1200, height: 690 } });
		const issues = [];
		page.setDefaultTimeout(15000);
		page.on('pageerror', (error) => issues.push(error.name));
		page.on('response', (response) => {
			if (response.status() >= 400 && new URL(response.url()).origin === site.origin)
				issues.push(response.status() + ' ' + new URL(response.url()).pathname);
		});
		await page.route('**/*', (route) =>
			new URL(route.request().url()).origin === site.origin
				? route.continue()
				: route.fulfill({ status: 204 }),
		);
		assert.equal(new URL(url).origin, site.origin);
		await page.goto(url);
		const listings = page.locator('.sow-blog');
		assert.equal(await listings.count(), 6);
		const [numbered, links, load, infinite, disabled, masonry] = Array.from(
			{ length: 6 },
			(_, index) => listings.nth(index),
		);
		const items = async (listing, order) => {
			const articles = listing.locator('.sow-blog-posts > article');
			await articles
				.filter({ hasText: marker + ' Route ' + order.at(-1) })
				.first()
				.waitFor({ state: 'visible' });
			const posts = await articles.allTextContents();
			assert.deepEqual(
				posts.map((text) => Number(text.match(/Route (\d+)/)?.[1])),
				order,
			);
		};
		await items(numbered, [1, 2]);
		await numbered.locator('a.page-numbers').filter({ hasText: '2' }).click();
		await items(numbered, [3, 4]);
		await items(links, [1, 2]);
		await numbered.locator('a.page-numbers').filter({ hasText: '1' }).click();
		await items(numbered, [1, 2]);
		await links.locator('.sow-next').click();
		await items(links, [3, 4]);
		await links.locator('.sow-previous').click();
		await items(links, [1, 2]);
		await load.locator('.sow-blog-load-more').click();
		await items(load, [1, 2, 3, 4]);
		await infinite.scrollIntoViewIfNeeded();
		await items(infinite, [1, 2, 3, 4]);
		await items(disabled, [1, 2]);
		assert.equal(await disabled.locator('nav').count(), 0);
		await masonry.locator('.sow-blog-load-more').click();
		await items(masonry, [1, 2, 3, 4]);
		await items(numbered, [1, 2]);
		assert.equal(new URL(page.url()).pathname, new URL(url).pathname);
		assert.deepEqual(issues, []);
		console.log(
			'Verified guest page numbers, previous and next, load more, infinite scroll, disabled and Masonry listings.',
		);
	} finally {
		await browser.close();
	}
}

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
		if (process.env.SOWB_LEGACY_UI === '1') await guestControls(page.url, marker);
		fixture('hide');
		const hidden = await get(links[0]);
		assert(!hidden.includes(marker), 'Hidden listing no longer supplies public AJAX content.');
		console.log('Verified guest AJAX with four pagination modes and a newly private document.');
	} finally {
		fixture('clean');
	}
}
if (process.env.SOWB_LEGACY_UI === '1') {
	const { chromium } = await import('playwright');
	const { randomBytes } = await import('node:crypto');
	const token = randomBytes(11).toString('hex');
	const file = fileURLToPath(new URL('fixtures/legacy-dialog.php', import.meta.url));
	const fixture = (action) => run('eval-file', file, action, token);
	const password = process.env.SOWB_TEST_PASS;
	assert(password, 'Provide a local SOWB_TEST_PASS for the editor test.');
	const browser = await chromium.launch({ headless: true });
	try {
		const page = await browser.newPage({ viewport: { width: 1320, height: 920 } });
		page.setDefaultTimeout(15000);
		const errors = [];
		page.on('pageerror', (e) => errors.push(e.name));
		await page.route('**/*', (route) =>
			new URL(route.request().url()).origin === site.origin
				? route.continue()
				: route.fulfill({ status: 204 }),
		);
		await page.goto(new URL('wp-login.php', site).href);
		await page.locator('#user_login').fill(user);
		await page.locator('#user_pass').fill(password);
		await page.locator('#wp-submit').click();
		await page.waitForURL('**/wp-admin/**');
		await legacyImporter(page, site, run);
		await page.goto(new URL('wp-admin/plugins.php?page=so-widgets-plugins', site).href);
		await page.locator('.sowb-admin-grid article').first().waitFor();
		assert.equal(
			await page.locator('.sowb-admin input.installer_status').count(),
			0,
			'When both companion plugins are present the installer preference is not repeated here.',
		);
		const addons = new URL('wp-admin/admin.php?page=siteorigin-premium-addons', site);
		const dialog = page.locator('#siteorigin-premium-settings-dialog');
		await page.goto(addons.href);
		const panels = page.locator('.so-addon-settings:visible');
		const total = await panels.count();
		assert(total >= 10, 'Use the full set of old Premium modules.');
		for (let index = 0; index < total; index++) {
			const button = panels.nth(index);
			await button.click();
			const form = dialog.locator('.so-content:not(.so-loading) .sowb-fields').first();
			await form.waitFor();
			assert(
				!(await form.innerText()).includes('Widget unavailable.'),
				'Dynamic schema loads without registration.',
			);
			if ((await button.getAttribute('data-form-url')).includes('cross-domain-copy-paste')) {
				assert(
					await form.locator('.sowb-instructions').count(),
					'Static HTML field renders help.',
				);
				assert.equal(
					await form
						.locator('.sowb-instructions input, .sowb-instructions textarea')
						.count(),
					0,
				);
			}
			await dialog.locator('.so-close').first().click();
			await form.waitFor({ state: 'hidden' });
		}
		console.log('Checked ' + total + ' older Premium settings dialogs.');
		const open = async () => {
			await page.goto(addons.href);
			await page
				.locator('.so-addon-settings[data-form-url*="related-posts"]')
				.first()
				.click();
			await dialog.locator('.so-content .sowb-fields').first().waitFor();
			await dialog.locator('summary').first().click();
			const title = dialog.locator('[data-field="title"] input').first();
			const template = dialog.locator('[data-field="template"] select').first();
			await title.waitFor();
			return { title, template };
		};
		const label = 'Walks ' + token + ' & routes';
		fixture('start');
		try {
			const fields = await open();
			await fields.template.selectOption('masonry');
			await fields.title.fill(label);
			const saved = page.waitForResponse(
				(reply) =>
					reply.request().method() === 'POST' &&
					reply.request().frame().name() === 'so-premium-addon-settings-save',
			);
			await dialog.locator('.so-save').click();
			assert((await saved).ok(), 'Saved through the original Premium form.');
			fixture('verify');
			const reopened = await open();
			assert(
				(await reopened.title.inputValue()) === label &&
					(await reopened.template.inputValue()) === 'masonry',
				'Nested Blog fields survived a full page reload.',
			);
			assert.equal(errors.length, 0, 'No exceptions when editing legacy Premium settings.');
			console.log(
				'Verified a Related Posts preset, edited nested title, actual save and reopen.',
			);
		} finally {
			fixture('restore');
		}
	} finally {
		await browser.close();
	}
}
