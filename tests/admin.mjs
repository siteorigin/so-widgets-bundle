import assert from 'node:assert/strict';

/** Exercise the actual preferences form on the isolated WordPress fixture. */
export async function widgetCatalogue(page, accessible) {
	const source = page.url();
	const viewport = page.viewportSize();
	const panel = page.locator('.sowb-admin');
	const grid = panel.locator('.sowb-admin-grid');
	const filters = panel.locator('.sowb-admin-actions');
	const search = filters.getByRole('searchbox');
	const visible = grid.locator('article:visible');
	const filter = (key) => filters.locator('[data-filter="' + key + '"]');
	const choices = grid.locator('input[type=checkbox]');
	const state = () =>
		choices.evaluateAll((items) =>
			Object.fromEntries(items.map((item) => [item.value, item.checked])),
		);
	const save = async (selector) => {
		await Promise.all([page.waitForURL(/saved=1/), panel.locator(selector).click()]);
		await panel.locator('.notice-success').waitFor();
		await filter('all').waitFor();
	};
	await filter('all').waitFor();
	const before = await state();
	const target = choices.and(grid.locator('[value=button-grid]'));
	// The art shares a URL. A broken SVG view reference can load successfully
	// while showing the same image for every widget.
	const illustrations = await grid
		.locator('img.so-widget-banner[src*="widget-art.svg"]')
		.evaluateAll(async (images) => {
			const canvas = document.createElement('canvas');
			canvas.width = canvas.height = 84;
			const context = canvas.getContext('2d');
			const seen = new Set();
			for (const image of images) {
				image.loading = 'eager';
				await image.decode();
				context.clearRect(0, 0, 84, 84);
				context.drawImage(image, 0, 0, 84, 84);
				seen.add(canvas.toDataURL());
			}
			return seen.size;
		});
	assert.equal(illustrations, 28);
	const button = grid.getByRole('article', { name: 'Button', exact: true });
	assert.match(await button.locator('.sowb-summary p').first().innerText(), /link/);
	assert.equal(
		await button.getByText('Documentation').getAttribute('href'),
		'https://siteorigin.com/widgets-bundle/button-widget-documentation/',
	);
	await accessible('.sowb-admin');
	try {
		for (const width of [1440, 390, 320]) {
			await page.setViewportSize({ width, height: 990 });
			const sizing = await grid.evaluate((board) => {
				const cards = Array.from(board.querySelectorAll('article'));
				const first = cards[0].getBoundingClientRect();
				return {
					columns: cards.filter((card) => card.getBoundingClientRect().top === first.top)
						.length,
					height: first.height,
					fits: [board, ...cards, document.querySelector('.sowb-admin-actions')].every(
						(item) => item.scrollWidth <= item.clientWidth + 1,
					),
				};
			});
			assert.equal(sizing.columns, width === 1440 ? 3 : 1);
			assert(sizing.fits, 'Controls and cards fit ' + width + 'px');
			assert(sizing.height < 210, 'The illustrated card stays compact');
		}
		await filters.getByRole('button', { name: 'Compact view' }).click();
		await page.reload();
		await panel.locator('.sowb-admin-grid.is-compact').waitFor();
		assert(await button.locator('.dashicons').isVisible());
		assert(await button.locator('.so-widget-banner').isHidden());
		await accessible('.sowb-admin');
	} finally {
		await page.setViewportSize(viewport);
	}
	await filters.getByRole('button', { name: 'Illustrated view' }).click();
	await button.getByText('Settings').click();
	await page.locator('.sowb-settings .sowb-fields').first().waitFor();
	await page.getByRole('link', { name: 'All widgets', exact: true }).click();
	await filter('all').waitFor();
	await search.fill('  bUtToN GRID  ');
	await search.press('Enter');
	assert.equal(await visible.count(), 1);
	assert.equal(page.url(), source);
	const active = before['button-grid'];
	await filter(active ? 'enabled' : 'disabled').click();
	await target.press('Space');
	assert.equal(await visible.count(), 0);
	assert.equal(
		await panel.locator('.sowb-results').innerText(),
		'No widgets match these filters.',
	);
	assert(await search.evaluate((el) => el === document.activeElement));
	assert(await filters.locator('[data-enable="0"]').isDisabled());
	await save('.sowb-admin-actions input[type=submit]');
	assert.deepEqual(await state(), { ...before, 'button-grid': !active });
	// Now empty the opposite filter with a bulk change. Other controls in
	// the same form must remain enabled, even with no cards showing.
	await page.goto(source);
	await search.fill('Button Grid');
	await filter(active ? 'disabled' : 'enabled').click();
	await filters.locator('[data-enable="' + Number(active) + '"]').click();
	assert.equal(await visible.count(), 0);
	await save('p.submit input[type=submit]');
	assert.deepEqual(await state(), before);
	await page.goto(source);
	console.log(
		'Verified all illustrated widget cards, compact mode, responsive layout, filters and saved hidden choices.',
	);
}
