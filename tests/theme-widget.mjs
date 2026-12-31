/** Real SiteOrigin theme controls. Select Corp or Unwind on a disposable site first. */
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { chromium, firefox, webkit } from 'playwright';

const url = new URL(process.env.SOWB_TEST_URL);
assert(['127.0.0.1', 'localhost', '[::1]'].includes(url.hostname));
const user = process.env.SOWB_TEST_USER;
const password = process.env.SOWB_TEST_PASS;
const engine = process.env.SOWB_TEST_BROWSER || 'chromium';
assert(user && password);
const session = randomBytes(8).toString('hex');
const file = fileURLToPath(new URL('theme-widget.php', import.meta.url));
const changesets = new Set();

function wp(...args) {
	const options = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) options.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...options], {
		encoding: 'utf8',
	}).trim();
}
function fixture(mode) {
	const result = wp('eval-file', file, mode, session, ...changesets);
	if (mode !== 'cleanup') return JSON.parse(result);
}
function localOnly(route) {
	const target = new URL(route.request().url());
	return target.origin === url.origin || ['data:', 'blob:'].includes(target.protocol)
		? route.continue()
		: route.fulfill({ status: 204 });
}

assert.equal(wp('option', 'get', 'siteurl'), url.origin);
const browser = await { chromium, firefox, webkit }[engine].launch();
const page = await browser.newPage({
	baseURL: url.origin,
	viewport: { width: 1410, height: 990 },
	reducedMotion: 'reduce',
});
const errors = [];
let seeded = false;
try {
	const { key, value } = fixture('seed');
	seeded = true;
	const saved = 'https://example.org/' + session + '/shelter';
	page.setDefaultTimeout(15000);
	page.on('pageerror', (error) => errors.push(error.message));
	await page.route('**/*', localOnly);
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');

	const menu = page.locator('#customize-control-' + key);
	const form = menu.locator('.so-widget-form');
	const first = form.locator('.sowb-item').first();
	const get = () => page.evaluate((id) => wp.customize.control(id).setting.get(), key);
	async function open() {
		const target = new URL('/wp-admin/customize.php', url);
		target.searchParams.set('autofocus[control]', key);
		await page.goto(target.href, { waitUntil: 'domcontentloaded' });
		await page.waitForFunction((id) => !!window.wp?.customize?.control?.(id)?.setting, key);
		changesets.add(await page.evaluate(() => wp.customize.settings.changeset.uuid));
		await menu.locator('.so-edit-widget').click();
		await first.waitFor();
		const toggle = first.locator('.sowb-item-title');
		if ((await toggle.getAttribute('aria-expanded')) !== 'true') await toggle.click();
	}
	function check(data) {
		assert(!Object.hasOwn(data, '_sow_data'), 'The theme consumes widget fields directly.');
		assert.equal(data.panels_info.class, 'SiteOrigin_Widget_SocialMediaButtons_Widget');
		assert.equal(data.title, value.title);
		assert.equal(data.networks[0].url, saved);
		assert.equal(data.networks[0].icon_color, value.networks[0].icon_color);
		assert.equal(data.networks[0].badge, value.networks[0].badge);
		assert.deepEqual(data.networks[1], value.networks[1]);
		assert.deepEqual(data.legacy_tag, value.legacy_tag);
	}
	await open();
	await first.locator('input[value="' + value.networks[0].url + '"]').fill(saved);
	await form.locator('.so-widget-close').first().click();
	check(await get());
	await page.locator('#save').click();
	await page.waitForFunction(
		() => wp.customize.state('saved').get() && !wp.customize.state('saving').get(),
	);
	changesets.add(await page.evaluate(() => wp.customize.settings.changeset.uuid));
	check(fixture('read').value);
	const visitor = await browser.newPage();
	await visitor.route('**/*', localOnly);
	await visitor.goto(url.origin);
	for (const href of [saved, value.networks[1].url]) {
		assert.ok(
			await visitor.locator('a[href="' + href + '"]').count(),
			'Both social links are on the public page.',
		);
	}
	await visitor.close();
	await open();
	check(await get());
	await first.locator('input[value="' + saved + '"]').waitFor();
	await form.locator('.so-widget-close').last().click();
	check(await get());
	assert.deepEqual(errors, []);
	console.log(engine, key, 'edited, published, visited and reopened');
} finally {
	await browser.close();
	if (seeded) fixture('cleanup');
}
