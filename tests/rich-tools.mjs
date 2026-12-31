import assert from 'node:assert/strict';
import { fileURLToPath } from 'node:url';

/** A deferred stylesheet must not tie insertion to a discarded iframe. */
async function recoverVisual(page, field) {
	const delayed = '**/sowb-delayed-style.css*';
	const gate = Promise.withResolvers();
	const respond = async (route) => {
		await gate.promise;
		await route.fulfill({ contentType: 'text/css', body: 'body { line-height: 1.5 }' });
	};
	await page.route(delayed, respond);
	const requested = page.waitForRequest(delayed);
	const form = await page.evaluateHandle((field) => {
		const host = document.createElement('section');
		host.id = 'sowb-recovery';
		host.style.cssText =
			'position:fixed;inset:2rem;overflow:auto;background:white;z-index:1000000';
		const target = document.createElement('textarea');
		target.id = 'sowb-previous-target';
		const group = document.createElement('div');
		host.append(target, group);
		document.body.append(host);
		const previous = window.wpActiveEditor;
		window.wpActiveEditor = undefined;
		const root = wp.element.createRoot(group);
		field.visual.content_css = location.origin + '/sowb-delayed-style.css';
		delete field.media_tools;
		const render = (value) =>
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					widgetClass: 'SiteOrigin_Widget_Editor_Widget',
					schema: { text: field },
					value,
					onChange: render,
				}),
			);
		render({ text: '<p>Harbour</p>' });
		return () => {
			root.unmount();
			host.remove();
			window.wpActiveEditor = previous;
			jQuery(document).off('wp-before-tinymce-init.sowbRetry');
		};
	}, field);
	try {
		const app = page.locator('#sowb-recovery');
		const tab = (name) => app.getByRole('button', { name, exact: true });
		const source = app.locator('.sowb-rich textarea');
		const id = () => app.locator('.sowb-visual textarea').getAttribute('id');
		const active = () => page.evaluate(() => window.wpActiveEditor);
		await requested;
		const initial = await id();
		assert.equal(await active(), initial);
		await tab('HTML').click();
		gate.resolve();
		assert.equal(await source.inputValue(), '<p>Harbour</p>');
		assert.notEqual(await active(), initial);
		await page.evaluate(() => {
			jQuery(document).on('wp-before-tinymce-init.sowbRetry', (event, options) => {
				if (!document.querySelector('#sowb-recovery ' + options.selector)) return;
				jQuery(document).off('wp-before-tinymce-init.sowbRetry');
				throw new Error('Synthetic editor startup failure');
			});
		});
		await tab('Visual').click();
		await app
			.getByRole('status')
			.filter({ hasText: /could not start/ })
			.waitFor();
		const changed = '<p>Walk <strong>east</strong>.</p>';
		await source.fill(changed);
		await page.evaluate(() => {
			window.wpActiveEditor = 'sowb-previous-target';
		});
		await tab('Visual').click();
		await app.frameLocator('.sowb-visual:not([inert]) iframe').getByText('east').waitFor();
		const fresh = await id();
		assert.notEqual(fresh, initial);
		await page.evaluate((fresh) => {
			window.wpActiveEditor = fresh;
		}, fresh);
		await tab('HTML').click();
		assert.equal(await source.inputValue(), changed);
		assert.equal(await active(), 'sowb-previous-target');
	} finally {
		gate.resolve();
		await form.evaluate((dispose) => dispose());
		await form.dispose();
		await page.unroute(delayed, respond);
	}
}

export async function richTools(page, wp) {
	const php = fileURLToPath(new URL('fixtures/rich-tools.php', import.meta.url));
	const options = JSON.parse(wp('eval-file', php, '--context=admin').trim().split('\n').at(-1));
	await recoverVisual(page, options.field);
	const css = '**/sowb-sample-text.css*';
	const style = (route) =>
		route.fulfill({ contentType: 'text/css', body: 'body{--sowb-field-color: ocean}' });
	await page.route(css, style);
	let previousEditors = [];
	const form = await page.evaluateHandle(({ field, markup }) => {
		const demo = document.createElement('section');
		demo.id = 'sowb-routes';
		demo.style.cssText =
			'position:fixed;inset:2rem;overflow:auto;background:white;padding:1rem;z-index:1000000';
		const group = document.createElement('div');
		demo.innerHTML = markup;
		demo.prepend(group);
		document.body.append(demo);
		const root = wp.element.createRoot(group);
		const edits = [];
		const targets = [];
		const render = (value) =>
			root.render(
				wp.element.createElement(window.SiteOriginWidgets.Fields, {
					widgetClass: 'SiteOrigin_Widget_Editor_Widget',
					schema: { first: field, second: field },
					value,
					onChange: (next) => {
						edits.push(next);
						render(next);
					},
				}),
			);
		render({
			first: 'Visual page',
			second: 'Text page\r\nDraft',
			second_selected_editor: 'html',
		});
		demo.addEventListener('click', (event) => {
			const control = event.target.closest('.sowb-route');
			if (!control) return;
			const id = control.dataset.editor;
			const target = document.getElementById(id);
			targets.push(
				!!target &&
					target.closest('.sowb-rich-editor').contains(control) &&
					window.wpActiveEditor === id,
			);
			const editor = window.tinymce?.get(id);
			if (editor) editor.insertContent('<em>Harbour</em>');
			else if (window.QTags) window.QTags.insertContent('Jetty');
			else if (target) {
				target.value += 'Jetty';
				target.dispatchEvent(new Event('change'));
			}
		});
		return {
			edits,
			targets,
			dispose() {
				root.unmount();
				demo.remove();
			},
		};
	}, options);
	try {
		const app = page.locator('#sowb-routes');
		const body = app.frameLocator('.sowb-visual:not([aria-busy]) iframe').locator('body');
		await body.waitFor();
		const styleValue = await body.evaluate((node) =>
			getComputedStyle(node).getPropertyValue('--sowb-field-color').trim(),
		);
		assert.equal(styleValue, 'ocean');
		const buttons = app.getByRole('button', { name: 'Add route' });
		await buttons.nth(2).waitFor();
		assert.equal(await buttons.count(), 3);
		assert.equal(await app.locator('.insert-media.add_media').count(), 0);
		assert.equal(await app.getByRole('button', { name: /^add media$/i }).count(), 3);
		const ids = await buttons.evaluateAll((all) => all.map((b) => b.dataset.editor));
		assert.equal(new Set(ids).size, 3);
		assert(!ids.includes(options.field.media_tools.target));
		assert.equal(await form.evaluate(({ edits }) => edits.length), 0);
		const direct = app.locator('[data-sow-type=rich]');
		const original = direct.locator(':scope > textarea.sowb-value');
		assert.equal(await original.inputValue(), 'source & details');
		assert.equal(await direct.getByRole('textbox').inputValue(), 'Display source & details');
		await buttons.nth(0).click();
		const values = await app
			.locator('.sowb-form')
			.evaluate((node) => window.sowbForms.getWidgetFormSnapshot(node));
		assert.match(values.first, /Harbour/);
		assert.equal(values.second, 'Text page\r\nDraft');
		await buttons.nth(1).click();
		await page.waitForFunction((state) => state.edits.at(-1)?.second?.includes('Jetty'), form);
		await buttons.nth(2).click();
		assert.match(await original.inputValue(), /Jetty/);
		const text = await form.evaluate(({ edits, targets }) => ({ last: edits.at(-1), targets }));
		assert.deepEqual(text.targets, [true, true, true]);
		assert.match(text.last.first, /Harbour/);
		assert(!text.last.first.includes('Jetty'));
		assert.match(text.last.second, /Jetty/);
		await app
			.locator('[data-field=first]')
			.getByRole('button', { name: 'HTML', exact: true })
			.click();
		await app.locator('[data-field=first] textarea').waitFor();
		assert.notEqual(await buttons.first().getAttribute('data-editor'), ids[0]);
		previousEditors = [...ids, await buttons.first().getAttribute('data-editor')];
		await buttons.first().click();
		await page.waitForFunction((state) => state.edits.at(-1)?.first?.includes('Jetty'), form);
		assert.equal(await form.evaluate(({ targets }) => targets.at(-1)), true);
		console.log(
			'Verified TinyMCE retry with HTML edits, local styles, media targeting and independent Quicktags edits.',
		);
	} finally {
		await form.evaluate((state) => state.dispose());
		await form.dispose();
		await page.unroute(css, style);
	}
	assert(
		!previousEditors.includes(await page.evaluate(() => window.wpActiveEditor)),
		'Closing the form leaves no retired editor active.',
	);
}
