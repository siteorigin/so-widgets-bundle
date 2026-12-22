/** Native widget areas require a classic theme with a visible sidebar. */
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { chromium, firefox, webkit } from 'playwright';

const url = new URL(process.env.SOWB_TEST_URL);
assert(['127.0.0.1', 'localhost', '[::1]'].includes(url.hostname));
const user = process.env.SOWB_TEST_USER;
const password = process.env.SOWB_TEST_PASS;
const sidebar = process.env.SOWB_TEST_AREA || 'sidebar-1';
const engine = process.env.SOWB_TEST_BROWSER || 'chromium';
assert(user && password && /^[-_a-z0-9]+$/i.test(sidebar));
const session = randomBytes(8).toString('hex');
const file = fileURLToPath(new URL('widget-area.php', import.meta.url));

function wp(...args) {
	const options = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) options.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...options], {
		encoding: 'utf8',
	}).trim();
}
function fixture(mode) {
	const result = wp('eval-file', file, mode, session, sidebar);
	if (mode !== 'cleanup') return JSON.parse(result);
}
function read() {
	const entries = fixture('read');
	assert.equal(entries.length, 1, 'One test entry is assigned to the selected sidebar.');
	return entries[0];
}
assert.equal(wp('option', 'get', 'siteurl'), url.origin);
const browser = await { chromium, firefox, webkit }[engine].launch();
const page = await browser.newPage({ baseURL: url.origin, viewport: { width: 1460, height: 960 } });
page.setDefaultTimeout(13000);
const errors = [];
let pause;
function matching(request, title) {
	if (request.method() !== 'POST') return false;
	const path = new URL(request.url());
	if (
		!path.pathname.endsWith('/sowb/v2/preview') &&
		path.searchParams.get('rest_route') !== '/sowb/v2/preview'
	)
		return false;
	return request.postDataJSON()?.widgetData?.title === title;
}
page.on('pageerror', (error) => errors.push(error.message));
await page.route('**/*', (route) => {
	const request = route.request();
	const target = new URL(request.url());
	if (target.origin !== url.origin && !['blob:', 'data:'].includes(target.protocol))
		return route.fulfill({ status: 204 });
	if (pause && matching(request, pause.title)) return pause.resume.then(() => route.continue());
	return route.continue();
});
const name = 'sowb/siteorigin-widget-editor-widget';
const section = 'sidebar-widgets-' + sidebar;
async function open(customize) {
	await page.goto('/wp-admin/' + (customize ? 'customize.php' : 'widgets.php'));
	await page.waitForFunction(
		(name) => window.sowbConfig?.widgetArea && wp.blocks?.getBlockType(name),
		name,
	);
	if (customize) {
		await page.waitForFunction((id) => wp.customize.section(id)?.active.get(), section);
		await page.evaluate((id) => wp.customize.section(id).expand(), section);
	} else {
		const dismiss = page
			.locator('.components-modal__screen-overlay .components-modal__header button')
			.last();
		if (await dismiss.isVisible()) await dismiss.click();
		await page.waitForFunction(
			({ sidebar, name }) => {
				const canvas = wp.data.select('core/block-editor');
				const area = canvas.getBlocks().find((block) => block.attributes.id === sidebar);
				if (!area) return false;
				wp.data.dispatch('core/edit-widgets').setIsWidgetAreaOpen(area.clientId, true);
				return canvas.getBlocks(area.clientId).some((block) => block.name === name);
			},
			{ sidebar, name },
		);
	}
	const scope = page.locator(
		customize ? '#sub-accordion-section-' + section : '[data-widget-area-id="' + sidebar + '"]',
	);
	const preview = scope.locator('.sowb-editable').filter({ hasText: session }).first();
	if (customize) {
		const welcome = scope.locator('.customize-widgets-welcome-guide button');
		await preview.or(welcome).first().waitFor();
		if (await welcome.isVisible()) await welcome.click();
	}
	await preview.waitFor();
	return preview;
}
async function changed(customize) {
	return page.evaluate(
		(customize) =>
			customize
				? !wp.customize.state('saved').get()
				: wp.data.select('core/edit-widgets').getEditedWidgetAreas().length > 0,
		customize,
	);
}
async function save(customize) {
	if (customize) {
		await page.waitForFunction(() => !wp.customize.state('saved').get());
		assert.equal(
			await page.evaluate(() => wp.customize.state('selectedChangesetStatus').get()),
			'publish',
		);
		await page.locator('#save').click();
		await page.waitForFunction(
			() => wp.customize.state('saved').get() && !wp.customize.state('saving').get(),
		);
	} else {
		await page.waitForFunction(
			() => wp.data.select('core/edit-widgets').getEditedWidgetAreas().length > 0,
		);
		await page.getByRole('button', { name: 'Update', exact: true }).first().click();
		await page.waitForFunction(() => {
			const state = wp.data.select('core/edit-widgets');
			return !state.getEditedWidgetAreas().length && !state.isSavingWidgetAreas();
		});
	}
}
async function edit(customize, box, previous, expected) {
	await box.click();
	await box.getByRole('button', { name: 'Edit widget' }).click();
	const dialog = page.locator('.sowb-workspace-modal');
	const title = dialog.locator('[data-field="title"] input').first();
	assert.equal(await title.inputValue(), previous);
	const payload = dialog.locator('[data-field="text"] textarea:visible').first();
	assert.equal(await payload.inputValue(), '<p>Check the tide ' + session + '</p>');
	const { promise, resolve } = Promise.withResolvers();
	pause = { title: expected, resume: promise };
	const started = page.waitForRequest((request) => matching(request, expected));
	try {
		await title.fill(expected);
		await dialog.getByRole('button', { name: 'Done' }).click();
		await dialog.waitFor({ state: 'detached' });
		await started;
		await save(customize);
		const saved = read();
		assert.equal(saved.attrs.widgetData.title, expected);
		assert.equal(saved.attrs.widgetData.text, '<p>Check the tide ' + session + '</p>');
		assert.equal(saved.attrs.widgetData._sow_plain_title, true);
		assert.equal(saved.attrs.widgetMarkup, '');
		for (const output of [saved.copy, saved.active]) {
			assert(output.includes(expected), 'The saved sidebar title is visible.');
			assert(!output.includes('widget-title'), 'A marked sidebar label stays plain.');
		}
		assert(saved.post.includes('widget-title'), 'Post headings stay intact.');
		return saved;
	} finally {
		pause = null;
		resolve();
	}
}
let seeded = false;
try {
	const entry = fixture('seed');
	seeded = true;
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
	let raw = entry.raw;
	let previous = 'Bay trail ' + session;
	for (const custom of [false, true]) {
		const box = await open(custom);
		assert.equal(await changed(custom), false, 'Opening a stored widget is read-only.');
		assert.equal(read().raw, raw);
		const expected = (custom ? 'Custom trail ' : 'Widget trail ') + session;
		const saved = await edit(custom, box, previous, expected);
		await box.getByText(expected, { exact: false }).first().waitFor();
		assert.equal(await changed(custom), false, 'The delayed preview leaves the screen clean.');
		const reopened = await open(custom);
		assert((await reopened.innerText()).includes(expected), 'Reopened with the edited title.');
		assert.equal(await changed(custom), false);
		assert.equal(read().raw, saved.raw);
		raw = saved.raw;
		previous = expected;
		console.log(
			'Verified first save, delayed preview and reload on ' +
				(custom ? 'Customizer' : 'Widgets') +
				' in ' +
				engine +
				'.',
		);
	}
	assert.deepEqual(errors, []);
} catch (error) {
	console.error('Local editor errors', errors.slice(0, 3));
	throw error;
} finally {
	await browser.close();
	if (seeded) fixture('cleanup');
}
