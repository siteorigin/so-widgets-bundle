/**
 * Verify a mixed upgrade using Page Builder 2 and the current bundle in a
 * local classic post editor. The fixture owns one uniquely titled draft.
 */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { chromium } from 'playwright';

const { SOWB_TEST_USER: user, SOWB_TEST_PASS: password } = process.env;
assert(user && password, 'Supply SOWB_TEST_USER and SOWB_TEST_PASS on a local site.');
const root = new URL(process.env.SOWB_TEST_URL);
assert(['127.0.0.1', 'localhost', '[::1]'].includes(root.hostname));
const wp = (...args) => {
	const flags = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...flags], {
		encoding: 'utf8',
	}).trim();
};
assert.equal(new URL(wp('option', 'get', 'siteurl')).origin, root.origin);
assert.equal(wp('eval', 'echo wp_get_environment_type();'), 'local');
assert.match(wp('plugin', 'get', 'siteorigin-panels', '--field=version'), /^2\./);
const title = 'Nested layout ' + randomBytes(8).toString('hex');
const row = (name, fields) => ({
	grids: [{ cells: 1, style: {} }],
	grid_cells: [{ grid: 0, weight: 1 }],
	widgets: [{ ...fields, panels_info: { class: name, grid: 0, cell: 0, id: 0 } }],
});
const child = (text) => row('WP_Widget_Text', { text });
const label = 'Eastern cove';
const first = child('Reef path');
first.extra = { theme: 'terrace' };
const second = child('Forest trail');
const layout = row('SiteOrigin_Widget_LayoutSlider_Widget', {
	controls: { speed: 0, autoplay: false },
	frames: [{ content: first }, { content: second }],
});
const id = wp(
	'post',
	'create',
	'--post_type=page',
	'--post_title=' + title,
	'--post_status=draft',
	'--porcelain',
);
assert.match(id, /^[1-9]\d*$/);
let browser;
try {
	wp('post', 'meta', 'update', id, 'panels_data', JSON.stringify(layout), '--format=json');
	browser = await chromium.launch();
	const page = await browser.newPage({
		baseURL: root.href,
		viewport: { width: 1420, height: 1000 },
	});
	page.setDefaultTimeout(20000);
	const errors = [];
	page.on('pageerror', (error) => errors.push(error.name));
	await page.route('**/*', (route) =>
		new URL(route.request().url()).origin === root.origin
			? route.continue()
			: route.fulfill({ status: 204 }),
	);
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await Promise.all([page.waitForURL('**/wp-admin/**'), page.locator('#wp-submit').click()]);
	const edit = '/wp-admin/post.php?post=' + id + '&action=edit';
	const card = page.locator('.so-widget:visible').first();
	const owner = page.locator('.so-panels-dialog-edit-widget').first();
	const done = page.locator('.so-panels-dialog-wrapper input.so-close:visible');
	const open = async () => {
		await page.goto(edit);
		await card.hover();
		await card.locator('a.widget-edit').click();
		await owner.locator('.sowb-item-title').first().click();
		const trigger = owner.locator('button.siteorigin-panels-display-builder:visible').first();
		await trigger.waitFor();
		assert.equal(
			await owner.locator('.siteorigin-page-builder-field').first().getAttribute('data-type'),
			'layout_slider_builder',
		);
		await trigger.click();
		const nested = page.locator('.so-panels-dialog-add-builder').first();
		const item = nested.locator('.so-widget:visible').first();
		await item.waitFor();
		return { item, nested };
	};
	const { item, nested } = await open();
	const source = owner.locator('input.sowb-value').first();
	const original = await source.inputValue();
	assert.match(await item.innerText(), /Reef path/);
	await done.last().click();
	await item.waitFor({ state: 'hidden' });
	assert.equal(
		await source.inputValue(),
		original,
		'Opening a frame alone must preserve the exact widget data.',
	);
	await owner.locator('button.siteorigin-panels-display-builder:visible').first().click();
	await item.hover();
	await item.locator('a.widget-edit').click();
	const field = page.locator('.so-panels-dialog-edit-widget input.title:visible').last();
	await field.fill(label);
	await done.last().click();
	await nested.getByText(label, { exact: false }).first().waitFor({ state: 'attached' });
	await done.last().click();
	await item.waitFor({ state: 'hidden' });
	assert(
		(await source.inputValue()).includes(label),
		'The nested edit reaches the parent before Apply.',
	);
	await done.last().click();
	await page.locator('#save-post').click();
	await page.waitForLoadState('networkidle');
	const saved = JSON.parse(wp('post', 'meta', 'get', id, 'panels_data', '--format=json'))
		.widgets[0];
	assert.equal(saved.frames.length, 2);
	assert.equal(saved.frames[0].content.widgets[0].title, label);
	assert.equal(saved.frames[0].content.widgets[0].text, 'Reef path');
	assert.deepEqual(saved.frames[0].content.extra, first.extra);
	assert.equal(saved.frames[1].content.widgets[0].text, 'Forest trail');
	assert.match(await (await open()).item.innerText(), /Eastern cove/);
	assert.deepEqual(errors, []);
	console.log(
		'Nested classic Page Builder edits saved and reopened with both frames and extension metadata.',
	);
} finally {
	await browser?.close();
	assert.equal(wp('post', 'get', id, '--field=post_title'), title);
	wp('post', 'delete', id, '--force');
}
