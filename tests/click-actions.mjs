import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

/** Local CSP fixture. No external provider or network service is contacted. */
export async function clickActions(editor) {
	const origin = new URL(editor.url()).origin;
	const page = await editor.context().newPage();
	const unexpected = [];
	const failures = [];
	page.on('pageerror', (error) => failures.push(error.message));
	const files = new Map([
		[
			'/action-check.js',
			readFileSync(new URL('../assets/click-actions.js', import.meta.url), 'utf8'),
		],
		[
			'/local-provider.js',
			"window.calls=[];window.violations=[];document.addEventListener('securitypolicyviolation',e=>window.violations.push(e.violatedDirective));",
		],
	]);
	await page.route('**/*', (route) => {
		const url = new URL(route.request().url());
		if (url.origin === origin && files.has(url.pathname))
			return route.fulfill({ contentType: 'text/javascript', body: files.get(url.pathname) });
		if (url.origin === origin && url.pathname === '/action-preview')
			return route.fulfill({
				headers: {
					'Content-Security-Policy':
						"default-src 'none'; script-src 'self'; form-action 'none'; base-uri 'none'",
				},
				contentType: 'text/html',
				body: `<!doctype html>
					<html lang="en"><head><title>Saved action</title></head><body>
					<div class="ow-button-base">
						<a class="sowb-button" role="button" tabindex="0" data-sow-action='["popup",true,314]'>Book</a>
						<a class="sowb-button" href="#tour" data-sow-action='["popup",true,315]'><span>Tour</span></a>
						<a class="sowb-button" href="#walk" data-sow-action='["tag",false,"walk"]'>Walk</a>
					</div>
					<form class="sow-contact-form">
						<button class="sow-submit" type="submit" data-sow-action='["pixel",false,"Lead"]'>Contact</button>
					</form>
					<script src="/local-provider.js"></script><script src="/action-check.js"></script>
					</body></html>`,
			});
		unexpected.push(url.pathname);
		return route.abort();
	});
	try {
		await page.goto(origin + '/action-preview');
		const tour = page.getByText('Tour');
		await tour.click();
		await page.waitForURL('**/action-preview#tour');
		await page.evaluate(() => {
			history.replaceState(null, '', location.pathname);
			window.PUM = { open: (id) => window.calls.push(id) };
			window.gtag = (...args) => window.calls.push(args);
			window.fbq = (...args) => window.calls.push(args);
			document.querySelector('form').addEventListener('submit', (event) => {
				event.preventDefault();
				window.calls.push('submit');
			});
		});
		const book = page.getByRole('button', { name: 'Book' });
		await book.focus();
		await page.keyboard.press('Enter');
		await page.keyboard.press('Space');
		await tour.click();
		assert.equal(new URL(page.url()).hash, '', 'a successful provider can cancel the link');
		await page.getByRole('link', { name: 'Walk' }).click();
		await page.waitForURL('**/action-preview#walk');
		await page.getByRole('button', { name: 'Contact' }).click();
		assert.deepEqual(await page.evaluate(() => window.calls), [
			314,
			314,
			315,
			['event', 'walk'],
			['track', 'Lead'],
			'submit',
		]);
		assert.deepEqual(await page.evaluate(() => window.violations), []);
		assert.deepEqual(unexpected, []);
		assert.deepEqual(failures, []);
	} finally {
		await page.close();
	}
	for (const [widgetClass, group] of [
		['SiteOrigin_Widget_Button_Widget', 'attributes'],
		['SiteOrigin_Widgets_ContactForm_Widget', 'settings'],
	]) {
		const source = "Archive.record( 'Old  name', '%23walk' );";
		await editor.evaluate(
			({ widgetClass, group, source }) => {
				const host = document.createElement('div');
				host.id = 'sowb-saved-action-test';
				host.dataset.widgetClass = widgetClass;
				document.body.append(host);
				host.root = wp.element.createRoot(host);
				const { createElement, useState } = wp.element;
				function Form() {
					const [value, setValue] = useState({
						[group]: { onclick: source, on_click: 'PUM.open(314);', other: 'Retained' },
					});
					return createElement(window.SiteOriginWidgets.Fields, {
						widgetClass,
						value,
						onChange: (next) => {
							host.active = next[group];
							setValue(next);
						},
					});
				}
				host.root.render(createElement(Form));
			},
			{ widgetClass, group, source },
		);
		const host = editor.locator('#sowb-saved-action-test');
		try {
			const control = host.getByRole('textbox', { name: 'Saved click action' });
			await control.waitFor();
			assert.equal(await control.inputValue(), source);
			assert.match(
				await control.evaluate(
					(input) =>
						document.getElementById(input.getAttribute('aria-describedby')).textContent,
				),
				/Other code stays inactive/,
			);
			await control.fill('PUM.open(316);');
			assert.deepEqual(await host.evaluate((item) => item.active), {
				on_click: 'PUM.open(316);',
				other: 'Retained',
			});
			await control.fill('');
			assert.deepEqual(await host.evaluate((item) => item.active), {
				on_click: '',
				other: 'Retained',
			});
			await host.evaluate((item) =>
				item.root.render(
					wp.element.createElement(window.SiteOriginWidgets.Fields, {
						widgetClass: item.dataset.widgetClass,
						value: {},
						onChange() {},
					}),
				),
			);
			await control.waitFor({ state: 'detached' });
		} finally {
			await host.evaluate((item) => {
				item.root.unmount();
				item.remove();
			});
		}
	}
	console.log(
		'Preserved saved actions on Button and Contact, native fallbacks, keyboard activation and external-script CSP.',
	);
}
