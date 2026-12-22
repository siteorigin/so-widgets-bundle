/**
 * Exercise one isolated widget in the classic Widgets screen and Customizer.
 * Use a fresh loopback site, the Vantage theme and fixtures/editor-toolbar.php.
 */
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const url = new URL(process.env.SOWB_TEST_URL);
assert(['127.0.0.1', 'localhost', '[::1]'].includes(url.hostname));
const user = process.env.SOWB_TEST_USER;
const password = process.env.SOWB_TEST_PASS;
assert(user && password);
const key = '_sowb_test_editor_mode';
const sidebar = 'sidebar-1';
const session = 'WB classic ' + randomBytes(8).toString('hex');
function wp(...args) {
	const flags = ['--user=' + user];
	if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
	return execFileSync(process.env.SOWB_TEST_WP || 'wp', [...args, ...flags], {
		encoding: 'utf8',
	}).trim();
}
assert.equal(
	wp('option', 'get', 'siteurl'),
	url.origin,
	'Use the matching disposable local WordPress site.',
);
assert.equal(
	wp(
		'eval',
		"echo (int) ( defined( 'SOWB_TEST_TOOLBAR_LOADED' ) && ! wp_use_widgets_block_editor() && is_registered_sidebar( 'sidebar-1' ) && ! get_option( '_sowb_test_editor_mode' ) );",
	),
	'1',
	'Use a fresh classic widget area and install the local toolbar fixture.',
);
const browser = await chromium.launch();
const context = await browser.newContext({
	baseURL: url.href,
	viewport: { width: 1440, height: 1040 },
});
await context.route('**/*', (route) => {
	const next = new URL(route.request().url());
	if (next.origin === url.origin || ['data:', 'blob:'].includes(next.protocol))
		return route.continue();
	return route.fulfill({ status: 204 });
});
const errors = [];
const page = await context.newPage();
page.on('pageerror', (error) => errors.push(error.message.slice(0, 110)));
page.on('response', (response) => {
	const endpoint = new URL(response.url());
	if (response.status() >= 400 && endpoint.origin === url.origin)
		errors.push(String(response.status()) + ' ' + endpoint.pathname);
});
page.setDefaultTimeout(12000);
const original = '<p>Watch for rollers.</p>';
const saved = () => JSON.parse(wp('option', 'get', 'widget_sow-editor', '--format=json'));
const icons = () => JSON.parse(wp('option', 'get', 'widget_sow-icon', '--format=json'));
let iconItem;
let item;
let mode = false;
try {
	await page.goto('/wp-login.php');
	await page.locator('#user_login').fill(user);
	await page.locator('#user_pass').fill(password);
	await page.locator('#wp-submit').click();
	await page.waitForURL('**/wp-admin/**');
	wp(
		'widget',
		'add',
		'sow-editor',
		sidebar,
		'1',
		'--title=' + session,
		'--text=' + original,
		'--autop=0',
	);
	item = Object.entries(saved()).find(([, data]) => data?.title === session)?.[0];
	assert.match(item || '', /^\d+$/);
	const widget = page.locator('#sidebar-1 .widget[id$="_sow-editor-' + item + '"]').first();
	const field = widget.locator('[data-field="text"]');
	const source = field.locator('textarea');
	const visual = field.frameLocator('.sowb-visual iframe').locator('body');
	const open = async (html = false) => {
		await page.goto('/wp-admin/widgets.php');
		await widget.locator('.widget-top').click();
		if (html) await source.waitFor();
		else await field.locator('iframe[title="Text"]').waitFor();
	};
	const save = async () => {
		const response = page.waitForResponse(
			(request) =>
				request.url().includes('admin-ajax.php') &&
				request.request().postData()?.includes('save-widget'),
		);
		await widget.locator('.widget-control-save').click();
		assert((await response).ok());
	};
	await open();
	await visual.click();
	await visual.press('End');
	await page.keyboard.insertText(' Bring binoculars.');
	await save();
	assert.match(saved()[item].text, /Bring binoculars\./);
	await open();
	assert.match(await visual.innerText(), /Bring binoculars\./);
	await field.getByRole('button', { name: 'HTML', exact: true }).click();
	assert.match(await source.inputValue(), /Bring binoculars\./);
	const formatted =
		'<p><span data-font-info="{&quot;font&quot;:&quot;Work Sans&quot;}">Sand &amp; Sea</span></p>';
	await source.fill(formatted);
	await save();
	assert.equal(saved()[item].text, formatted);
	await open(true);
	assert.equal(await source.inputValue(), formatted);
	await field.getByRole('button', { name: 'Visual', exact: true }).click();
	assert.equal(
		await visual.locator('span[data-font-info]').getAttribute('data-font-info'),
		'{"font":"Work Sans"}',
	);
	assert.equal(await visual.innerText(), 'Sand & Sea');
	await field.getByRole('button', { name: 'HTML', exact: true }).click();
	assert.equal(await source.inputValue(), formatted);
	await source.fill(original);
	await field.getByRole('button', { name: 'Visual', exact: true }).click();
	await visual.waitFor();
	await save();
	assert.equal(saved()[item].text, original);
	console.log('Saved, reopened and restored exact HTML using the classic Widgets screen.');
	const notice = widget.getByRole('group', { name: 'Unsaved widget changes' });
	const editUnfinished = async (html) => {
		await field.getByRole('button', { name: 'HTML', exact: true }).click();
		await source.fill(html);
	};
	await open();
	assert.equal(await notice.count(), 0, 'A successful save clears any previous text.');
	assert.equal(await widget.locator('.sowb-mount[data-sow-draft]').count(), 1);
	assert.equal(await page.evaluate(() => !!window.sowbConfig.classicDrafts), true);
	const unsaved = '<p>Walk after the tide turns.</p>';
	await editUnfinished(unsaved);
	await open();
	await notice.waitFor();
	assert.equal(await visual.innerText(), 'Watch for rollers.');
	assert.equal(saved()[item].text, original);
	await notice.getByRole('button', { name: 'Restore changes' }).click();
	await source.waitFor();
	assert.equal(
		await source.inputValue(),
		unsaved,
		'A manual restore shows the recovered HTML in source mode.',
	);
	assert.equal(saved()[item].text, original, 'Restore does not submit the form.');
	await save();
	await open(true);
	assert.equal(await notice.count(), 0);
	assert.equal(saved()[item].text, unsaved);
	await source.fill(original);
	await field.getByRole('button', { name: 'Visual', exact: true }).click();
	await visual.waitFor();
	await save();
	await open();
	await editUnfinished('<p>Do not keep.</p>');
	await open();
	await notice.getByRole('button', { name: 'Discard changes' }).click();
	await open();
	assert.equal(await notice.count(), 0, 'Discard cannot reappear after another reload.');
	await editUnfinished(unsaved);
	const separate = '<p>Already saved in another window.</p>';
	wp('option', 'patch', 'update', 'widget_sow-editor', item, 'text', separate);
	await open();
	assert.equal(await notice.count(), 0, 'A stale form cannot replace an intervening edit.');
	assert.equal(await visual.innerText(), 'Already saved in another window.');
	wp('option', 'patch', 'update', 'widget_sow-editor', item, 'text', original);
	await open();
	await editUnfinished(unsaved);
	wp('option', 'update', key, 'drafts-off', '--autoload=no');
	mode = true;
	await open();
	assert.equal(await page.evaluate(() => window.sowbConfig.classicDrafts), '');
	assert.equal(await notice.count(), 0, 'The legacy opt-out stops a pending restore.');
	await editUnfinished(unsaved);
	wp('option', 'delete', key);
	mode = false;
	await open();
	assert.equal(await notice.count(), 0, 'A disabled draft is never written.');
	assert.equal(saved()[item].text, original);
	console.log(
		'Verified manual recovery, discard, new baseline, legacy opt-out and save confirmation.',
	);
	// WordPress leaves the form active between submitting and replacing the
	// controls. Keep typing after the server accepts the first request.
	const responseReady = Promise.withResolvers();
	const resume = Promise.withResolvers();
	const routeName = '**/admin-ajax.php*';
	const delayWidget = async (route) => {
		if (!route.request().postData()?.includes('save-widget')) return route.continue();
		const response = await route.fetch();
		responseReady.resolve(true);
		await resume.promise;
		await route.fulfill({ response });
	};
	await editUnfinished('<p>Saved on the server.</p>');
	await page.route(routeName, delayWidget);
	const pending = save();
	try {
		await Promise.race([
			responseReady.promise,
			pending.then(() => {
				throw new Error('The save completed without a delayed response.');
			}),
		]);
		await source.fill('<p>Typed after Save.</p>');
	} finally {
		resume.resolve(true);
		await pending;
		await page.unroute(routeName, delayWidget);
	}
	await notice.waitFor();
	assert.equal(saved()[item].text, '<p>Saved on the server.</p>');
	await notice.getByRole('button', { name: 'Restore changes' }).click();
	assert.equal(await source.inputValue(), '<p>Typed after Save.</p>');
	await save();
	await open(true);
	assert.equal(await source.inputValue(), '<p>Typed after Save.</p>');
	assert.equal(await notice.count(), 0);
	await source.fill(original);
	await field.getByRole('button', { name: 'Visual', exact: true }).click();
	await visual.waitFor();
	await save();
	assert.equal(saved()[item].text, original);
	console.log(
		'Recovered a late edit after WordPress replaced the form and verified it after a second save.',
	);
	for (const variant of ['additional', 'toggle', 'source']) {
		wp('option', 'update', key, variant, '--autoload=no');
		mode = true;
		await open(variant === 'source');
		if (variant === 'source') {
			assert.equal(await field.locator('.sowb-visual').count(), 0);
			assert.equal(await source.inputValue(), original);
			continue;
		}
		const active = await field.evaluate((root) => {
			const editor = window.tinymce.get(root.querySelector('.sowb-visual textarea').id);
			return {
				rows: [...root.querySelectorAll('.mce-toolbar-grp .mce-toolbar')].map(
					(node) => node.offsetHeight > 0,
				),
				toggle: editor.settings.toolbar1.includes('wp_adv'),
				hidden: editor.settings.wordpress_adv_hidden,
			};
		});
		assert.deepEqual(active, {
			rows: [true, true, true],
			toggle: variant === 'toggle',
			hidden: false,
		});
	}
	wp('option', 'update', key, 'restricted', '--autoload=no');
	await open();
	assert.equal(await field.getByRole('button', { name: 'Add media' }).count(), 0);
	assert.equal(
		await field.evaluate(
			(el) =>
				window.tinymce.get(el.querySelector('.sowb-visual textarea').id).settings.toolbar1,
		),
		'bold',
	);
	await field.getByRole('button', { name: 'HTML', exact: true }).click();
	await field.getByRole('button', { name: 'Bold', exact: true }).waitFor();
	await field.getByRole('button', { name: 'Inline code', exact: true }).waitFor();
	assert.equal(await field.getByRole('button', { name: 'Italic', exact: true }).count(), 0);
	console.log('Honored field-local Visual and HTML controls with media disabled.');
	await page.route('**/shore/toolbar.js*', (route) =>
		route.fulfill({
			contentType: 'text/javascript',
			body: "tinymce.PluginManager.add('shore-extension',function(editor){editor.addButton('shore-button',{text:'Insert tide',onclick:function(){editor.insertContent('<strong>Low tide</strong>')}})});",
		}),
	);
	wp('option', 'update', key, 'extension', '--autoload=no');
	await open();
	await visual.click();
	await visual.press('End');
	await field.getByText('Insert tide', { exact: true }).click();
	assert.match(await visual.innerText(), /Low tide/);
	await visual.press('Meta+z');
	if ((await visual.innerText()).includes('Low tide')) await visual.press('Control+z');
	assert.doesNotMatch(await visual.innerText(), /Low tide/);
	console.log(
		'A local TinyMCE extension registered a command in the widget editor and supported Undo.',
	);
	wp('option', 'update', key, 'language', '--autoload=no');
	await page.goto('/wp-admin/widgets.php');
	await widget.locator('.widget-top').click();
	await field.locator('iframe[title="Texte"]').waitFor();
	await field.getByRole('button', { name: 'Visuel', exact: true }).waitFor();
	await field.getByRole('button', { name: 'Ajouter un média', exact: true }).waitFor();
	await field.getByRole('group', { name: 'Mode de modification pour Texte' }).waitFor();
	await widget.getByText('Ajouter automatiquement des paragraphes', { exact: true }).waitFor();
	assert.equal(
		await page.evaluate(() =>
			wp.i18n.sprintf(
				wp.i18n._n('%d matching post', '%d matching posts', 2, 'so-widgets-bundle'),
				2,
			),
		),
		'2 articles correspondants',
	);
	assert.equal(saved()[item].text, original);
	console.log('WordPress applied the French MO and JavaScript translations to the same form.');
	wp('option', 'delete', key);
	mode = false;
	console.log('Verified filtered toolbar rows with and without a toggle, and HTML-only mode.');
	wp('widget', 'add', 'sow-icon', sidebar, '2', '--title=' + session);
	iconItem = Object.entries(icons()).find(([, data]) => data?.title === session)?.[0];
	assert.match(iconItem || '', /^\d+$/);
	await page.goto('/wp-admin/customize.php?autofocus[panel]=widgets');
	await page
		.locator('#accordion-section-sidebar-widgets-sidebar-1 .accordion-section-title')
		.click();
	const control = page.locator('#customize-control-widget_sow-editor-' + item);
	await control.locator('.widget-top').click();
	const panel = control.locator('[data-field="text"]');
	const iframe = panel.frameLocator('.sowb-visual iframe').locator('body');
	await panel.locator('iframe[title="Text"]').waitFor();
	await iframe.click();
	await iframe.press('End');
	await page.keyboard.type(' Stay together.', { delay: 30 });
	await page
		.frameLocator('#customize-preview iframe')
		.last()
		.getByText('Watch for rollers. Stay together.')
		.first()
		.waitFor();
	assert.equal(await iframe.evaluate((body) => body.ownerDocument.hasFocus()), true);
	await panel.getByRole('button', { name: 'HTML', exact: true }).click();
	assert.match(await panel.locator('textarea').inputValue(), /Stay together\./);
	await panel.getByRole('button', { name: 'Visual', exact: true }).click();
	await panel.locator('iframe[title="Text"]').waitFor();
	assert.match(await iframe.innerText(), /Stay together\./);
	await control.locator('.widget-top').click();
	const icon = page.locator('#customize-control-widget_sow-icon-' + iconItem);
	await icon.locator('.widget-top').click();
	await icon.getByRole('button', { name: 'Choose icon' }).click();
	const picker = page.locator('.sowb-icon-modal');
	await picker.getByRole('searchbox', { name: 'Search icons' }).fill('anchor');
	await picker.locator('.sowb-glyphs button').first().click();
	await picker.waitFor({ state: 'hidden' });
	await icon.getByRole('button', { name: 'Replace icon' }).waitFor();
	assert.match(await icon.locator('[data-field="icon"]').innerText(), /anchor/i);
	console.log('A picker opened above the Customizer preview and returned its selected icon.');
	await icon.getByRole('button', { name: 'Replace icon' }).click();
	await picker.getByRole('searchbox', { name: 'Search icons' }).fill('');
	await picker.getByLabel('Icon family').selectOption('shore');
	await picker.getByRole('button', { name: /North star.*Dark sky/i }).click();
	await picker.waitFor({ state: 'hidden' });
	assert.match(await icon.locator('[data-field="icon"]').innerText(), /shore night north star/i);
	await page
		.frameLocator('#customize-preview iframe')
		.last()
		.locator('.sow-icon-shore.night[data-sow-icon="★"]')
		.first()
		.waitFor();
	console.log('A custom icon family appeared in the picker and the live preview.');
	assert.deepEqual(errors, []);
	console.log(
		'The Customizer kept the caret during preview refresh and retained the final edit.',
	);
} finally {
	await browser.close();
	if (mode) wp('option', 'delete', key);
	if (iconItem && icons()[iconItem]?.title === session)
		wp('widget', 'delete', 'sow-icon-' + iconItem);
	if (item && saved()[item]?.title === session) wp('widget', 'delete', 'sow-editor-' + item);
}
