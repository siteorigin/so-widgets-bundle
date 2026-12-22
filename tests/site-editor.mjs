/** Run against a disposable English block theme site on loopback. */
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
const file = fileURLToPath(new URL('site-editor.php', import.meta.url));

function wp(...args) {
	const options = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) options.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...options], {
		encoding: 'utf8',
	}).trim();
}
function fixture(mode) {
	const result = wp('eval-file', file, mode, session);
	if (mode !== 'cleanup') return JSON.parse(result);
}
assert.equal(wp('option', 'get', 'siteurl'), url.origin);
const browser = await { chromium, firefox, webkit }[engine].launch();
const page = await browser.newPage({ baseURL: url.origin, viewport: { width: 1480, height: 982 } });
page.setDefaultTimeout(18000);
const errors = [];
const requests = new Map();
page.on('pageerror', (error) => errors.push(error.message));
await page.route('**/*', (route) => {
	const request = route.request();
	const target = new URL(request.url());
	if (target.origin !== url.origin && !['blob:', 'data:'].includes(target.protocol))
		return route.fulfill({ status: 204 });
	const rest = target.searchParams.get('rest_route') || target.pathname;
	if (request.method() === 'POST' && rest.endsWith('/sowb/v2/preview')) {
		const name = request.postDataJSON()?.widgetClass;
		if (name) requests.set(name, (requests.get(name) || 0) + 1);
	}
	return route.continue();
});
// On first launch the welcome guide can appear after the iframe has mounted.
await page.addLocatorHandler(
	page.locator('.components-guide.edit-site-welcome-guide'),
	async () => {
		await page.keyboard.press('Escape');
	},
);
const canvas = page.frameLocator('iframe[name="editor-canvas"]');
const side = page.locator('.sowb-workspace-modal .sowb-side');
let part;
const widgets = canvas.locator('.sowb-editable');
function block(name) {
	return widgets.nth(Object.keys(part.classes).indexOf(name));
}
function field(parent, key) {
	return parent.locator('[data-field="' + key + '"]').first();
}
async function load() {
	requests.clear();
	await page.goto(part.link);
	await canvas.getByText('Opening ' + session).waitFor();
	await block('button').locator('.sowb-result a').waitFor();
	await block('blog').locator('.sowb-screen[aria-busy=false]').waitFor();
	assert.equal(await widgets.count(), Object.keys(part.classes).length);
	assert.equal(await canvas.locator('.sowb-issue').count(), 0);
	assert.equal(
		await block('button')
			.locator('.sowb-result')
			.evaluate((node) => getComputedStyle(node).pointerEvents),
		'none',
	);
	assert.equal(
		await page.evaluate(
			(id) =>
				wp.data.select('core').hasEditsForEntityRecord('postType', 'wp_template_part', id),
			part.id,
		),
		false,
	);
	assert.equal(
		requests.get(part.classes.editor),
		1,
		'Opening a single Editor block makes one preview request.',
	);
}
async function open(name) {
	const target = block(name);
	await target.locator('.sowb-screen').click();
	await target.locator('.sowb-block-bar button').click();
	await side.waitFor();
	assert.equal(await side.count(), 1);
}
async function done() {
	await page.locator('.sowb-workbar').getByRole('button', { name: 'Done' }).click();
	await side.waitFor({ state: 'detached' });
}
async function save() {
	const saved = await page.evaluate(async (id) => {
		const store = wp.data.select('core');
		const entity = store.getEditedEntityRecord('postType', 'wp_template_part', id);
		if (entity?.id !== id || !store.hasEditsForEntityRecord('postType', 'wp_template_part', id))
			return false;
		const result = await wp.data
			.dispatch('core')
			.saveEditedEntityRecord('postType', 'wp_template_part', id);
		return (
			result?.id === id && !store.hasEditsForEntityRecord('postType', 'wp_template_part', id)
		);
	}, part.id);
	assert.equal(saved, true, 'WordPress saved just the synthetic template part.');
}
async function run() {
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
	await load();
	const payload = '"vendorPayload":{"0":"Numeric key","1":{}}';
	assert.equal(fixture('read').split(payload).length - 1, 9);
	await open('button');
	const label = field(side, 'text').locator('input');
	assert.equal(await label.inputValue(), 'Explore the coast');
	await label.fill('Return to the bay');
	await done();
	await open('editor');
	const visual = side.frameLocator('.sowb-visual iframe').locator('body[contenteditable=true]');
	await visual.getByText('On the trail above the sea.').waitFor();
	await visual.click();
	await page.keyboard.press('ControlOrMeta+End');
	await page.keyboard.type(' Turn north.');
	await done();
	await open('icon');
	await side.getByRole('button', { name: 'Replace icon' }).click();
	const picker = page.locator('.sowb-icon-modal');
	await picker.getByRole('searchbox', { name: 'Search icons' }).fill('anchor');
	await picker.locator('.sowb-glyphs button').first().click();
	await done();
	await open('features');
	await side.getByRole('button', { name: 'Move Cycle up' }).click();
	const first = side.locator('.sowb-item').first();
	const toggle = first.locator('.sowb-item-title').first();
	if ((await toggle.getAttribute('aria-expanded')) !== 'true') await toggle.click();
	const title = field(first, 'title').locator('input');
	assert.equal(await title.inputValue(), 'Cycle');
	await title.fill('Cycle to the bay');
	await done();
	await save();
	const saved = fixture('read');
	assert.equal(
		saved.split(payload).length - 1,
		9,
		'Retain extension object containers in edited and unchanged blocks.',
	);
	assert(
		saved.startsWith(
			'<!-- wp:paragraph -->\n<p>Opening ' + session + '</p>\n<!-- /wp:paragraph -->',
		),
	);
	assert(
		saved.endsWith(
			'<!-- wp:paragraph -->\n<p>Closing ' + session + '</p>\n<!-- /wp:paragraph -->',
		),
	);
	assert(
		saved.includes('Return to the bay') &&
			saved.includes('Turn north.') &&
			saved.includes('anchor'),
	);
	assert(saved.indexOf('Cycle to the bay') < saved.indexOf('Camp'));
	await load();
	assert.equal(await block('button').locator('.sowb-result a').innerText(), 'Return to the bay');
	await block('editor')
		.getByText(/Turn north\./)
		.first()
		.waitFor();
	await open('features');
	assert.match(await toggle.innerText(), /Cycle to the bay/);
	await done();
	assert.equal(fixture('read'), saved, 'Reopening leaves saved data untouched.');
	await page.goto('/');
	assert.equal(await page.locator('#sowb-editor-js, #sowb-editor-css').count(), 0);
	assert.deepEqual(errors, []);
	console.log(
		'Site Editor retained template part edits, numeric object fields, siblings, visual text and row order.',
	);
}
try {
	part = fixture('seed');
	assert.equal(new URL(part.link).origin, url.origin);
	assert(part.id.endsWith('//sowb-site-' + session));
	await run();
} catch (error) {
	const state = await page
		.evaluate(() => ({
			dialogs: Array.from(
				document.querySelectorAll('[role=dialog]'),
				(node) => node.className,
			),
			workspaces: document.querySelectorAll('.sowb-workspace-modal').length,
			previews: document
				.querySelector('iframe[name="editor-canvas"]')
				?.contentDocument?.querySelectorAll('.sowb-editable').length,
		}))
		.catch(() => null);
	console.error('Site Editor state', state);
	throw error;
} finally {
	await browser.close();
	fixture('cleanup');
}
