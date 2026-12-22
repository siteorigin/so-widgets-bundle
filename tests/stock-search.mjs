import assert from 'node:assert/strict';
import { modalCommand } from './modal-shortcuts.mjs';

/** A synthetic provider. The browser never contacts an image service. */
export async function stockSearch(page, outages) {
	const origin = new URL(page.url()).origin;
	const cdn = 'https://cdn.pixabay.com';
	const media = origin + '/wp-includes/images/w-logo-blue-white-bg.png';
	const searchLog = [];
	const imports = [];
	const previews = [];
	let authorized = true;
	const routeProvider = async (route) => {
		const request = route.request();
		const form = new URLSearchParams(request.postData() || '');
		const action = form.get('action');
		if (!['so_widgets_image_search', 'so_widgets_image_import'].includes(action))
			return route.fallback();
		authorized =
			authorized &&
			request.method() === 'POST' &&
			new URL(request.url()).origin === origin &&
			!!form.get('_sononce');
		if (action === 'so_widgets_image_import') {
			imports.push([form.get('full_url'), form.get('import_signature')]);
			const ok = imports.length > 1;
			if (!ok) outages.add(request);
			return route.fulfill({
				status: ok ? 200 : 503,
				json: ok
					? { error: false, attachment_id: 6789, url: media, thumb: media }
					: { error: true },
			});
		}
		const term = form.get('q');
		const index = Number(form.get('page'));
		searchLog.push([term, index]);
		if (term === 'unavailable') {
			outages.add(request);
			return route.fulfill({ status: 503, json: { success: false } });
		}
		const items =
			term === 'river'
				? []
				: [
						{
							full_url: cdn + '/large-' + index + '.jpg',
							thumbnail: cdn + '/small-' + index + '.jpg',
							preview: cdn + '/preview-' + index + '.jpg',
							import_signature: 'choice-' + index,
							url: 'https://pixabay.com/photos/river-' + index + '/',
							title: index === 1 ? 'Dune path' : 'Coastal path',
						},
					];
		return route.fulfill({ json: { page: index, pages: 2, items, keywords: ['river'] } });
	};
	const imageFixture = async (route) => {
		const request = route.request();
		previews.push([new URL(request.url()).pathname, !!request.headers().referer]);
		return route.fulfill({
			contentType: 'image/svg+xml',
			body: '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="80"><rect fill="#659d80" width="100%" height="100%"/></svg>',
		});
	};
	const ajaxPattern = '**/admin-ajax.php*';
	const imagePattern = cdn + '/**';
	await page.route(ajaxPattern, routeProvider);
	await page.route(imagePattern, imageFixture);
	try {
		await page.evaluate(() => {
			const host = document.createElement('div');
			host.id = 'sowb-stock-check';
			document.body.append(host);
			host.root = wp.element.createRoot(host);
			host.nonce = window.sowbConfig.nonces.images;
			const { createElement, useState } = wp.element;
			function Host() {
				const [value, setValue] = useState({
					image: 19,
					image_fallback: '/wp-includes/images/blank.gif',
					other: true,
				});
				return createElement(
					wp.components.Modal,
					{
						title: 'Fixture image picker',
						onRequestClose: () => {
							host.dismissed = true;
						},
					},
					createElement(window.SiteOriginWidgets.Fields, {
						schema: {
							image: { type: 'media', label: 'Cover image' },
							video: { type: 'media', label: 'Video', library: 'video' },
							all: { type: 'media', label: 'File', library: 'all' },
							animation: {
								type: 'media',
								label: 'Animation',
								library: 'application/json',
							},
							optout: { type: 'media', label: 'No search', image_search: false },
						},
						value,
						onChange: (next) => {
							host.selected = next;
							setValue(next);
						},
					}),
				);
			}
			host.refresh = (enabled) => {
				window.sowbConfig.nonces.images = enabled ? host.nonce : '';
				host.root.render(createElement(Host, { key: String(enabled) }));
			};
			host.refresh(false);
		});
		const host = page.locator('#sowb-stock-check');
		const parent = page.getByRole('dialog', { name: 'Fixture image picker' });
		await parent.getByRole('textbox', { name: 'Cover image' }).waitFor();
		const open = parent.getByRole('button', { name: 'Image Search' });
		assert.equal(await open.count(), 0);
		await host.evaluate((element) => element.refresh(true));
		await open.waitFor();
		assert.equal(await open.count(), 1, 'only image-only fields offer search');
		await open.click();
		const modal = page.getByRole('dialog', { name: 'Image Search' });
		const box = modal.getByRole('searchbox', { name: 'Image keywords' });
		await box.fill('River & hills');
		assert.deepEqual(searchLog, [], 'opening and typing make no search request');
		assert.deepEqual(previews, []);
		await page.keyboard.press('Escape');
		await modal.waitFor({ state: 'detached' });
		assert.equal(await host.evaluate((element) => !!element.dismissed), false);
		await open.click();
		await box.fill('unavailable');
		await modalCommand(page, box);
		await box.press('Enter');
		await modal.getByRole('alert').waitFor();
		assert.match(await modal.getByRole('alert').innerText(), /temporarily unavailable/i);
		await box.fill('River & hills');
		await modal.getByRole('button', { name: 'Search images' }).click();
		const first = modal.getByRole('button', { name: 'Dune path' });
		await first.waitFor();
		await modal.getByRole('button', { name: 'river', exact: true }).click();
		await modal.getByText(/No images found/).waitFor();
		await box.fill('River & hills');
		await box.press('Enter');
		await first.waitFor();
		await modal.getByRole('button', { name: 'Next images' }).click();
		const second = modal.getByRole('button', { name: 'Coastal path' });
		await second.click();
		assert.equal(await second.getAttribute('aria-pressed'), 'true');
		assert.equal(
			await modal.getByRole('link', { name: 'View image details' }).getAttribute('href'),
			'https://pixabay.com/photos/river-2/',
		);
		await modal.locator('.sowb-stock-preview img').evaluate((image) => image.decode());
		assert.deepEqual(imports, [], 'previewing a result never imports it');
		const apply = modal.getByRole('button', { name: 'Import image' });
		await apply.click();
		await modal.getByRole('alert').waitFor();
		assert.match(await modal.getByRole('alert').innerText(), /could not be confirmed/i);
		assert.equal(await host.evaluate((element) => element.selected), undefined);
		await apply.click();
		await modal.waitFor({ state: 'detached' });
		assert.deepEqual(await host.evaluate((element) => element.selected), {
			image: 6789,
			image_fallback: media,
			other: true,
		});
		assert.deepEqual(searchLog, [
			['unavailable', 1],
			['River & hills', 1],
			['river', 1],
			['River & hills', 1],
			['River & hills', 2],
		]);
		assert.deepEqual(imports, [
			[cdn + '/large-2.jpg', 'choice-2'],
			[cdn + '/large-2.jpg', 'choice-2'],
		]);
		assert.equal(authorized, true);
		assert.equal(
			outages.size,
			0,
			'The two simulated outages returned the expected HTTP status.',
		);
		assert(previews.some(([file]) => file === '/preview-2.jpg'));
		assert.deepEqual(
			previews.filter(([file, sentReferrer]) => sentReferrer || file.includes('large')),
			[],
		);
		assert.equal(await host.evaluate((element) => !!element.dismissed), false);
		console.log(
			'Selected the local attachment after explicit stock search, paging, preview, failure and retry.',
		);
	} finally {
		await page.evaluate(() => {
			const host = document.getElementById('sowb-stock-check');
			if (!host) return;
			window.sowbConfig.nonces.images = host.nonce;
			host.root?.unmount();
			host.remove();
		});
		await page.unroute(ajaxPattern, routeProvider);
		await page.unroute(imagePattern, imageFixture);
	}
}
