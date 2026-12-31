/** Use WordPress's real media frame while retaining inaccessible and repeated IDs. */
import assert from 'node:assert/strict';

export async function mediaSelection(page, attachment) {
	const missing = 99999001;
	const calls = [];
	const listen = (request) => {
		const address = new URL(request.url());
		const route = address.searchParams.get('rest_route') || address.pathname;
		if (route.endsWith('/wp/v2/media') && address.searchParams.has('include'))
			calls.push(address.searchParams.get('include'));
	};
	page.on('request', listen);
	const test = await page.evaluateHandle(
		({ attachment, missing }) => {
			const form = document.createElement('form');
			form.dataset.testMediaSelection = '1';
			Object.assign(form.style, {
				position: 'fixed',
				inset: '10% auto auto 15%',
				width: '388px',
				maxHeight: '75vh',
				overflow: 'auto',
				backgroundColor: 'white',
				padding: '12px',
				zIndex: 120000,
			});
			document.body.append(form);
			const source = document.createElement('div');
			source.className = 'sowb-mount';
			source.dataset.sowType = 'control';
			source.dataset.sowSchema = JSON.stringify({
				selection: {
					type: 'multiple-media',
					label: 'Trail gallery',
					choose: 'Pick photos',
					update: 'Use selected photos',
					thumbnail_dimensions: [58, 36],
				},
			});
			source.innerHTML =
				'<input type="hidden" class="sowb-value" name="guide[paths]"><div class="sowb-fields-root"></div>';
			const show = (items) => {
				const mounted = source.cloneNode(true);
				mounted.querySelector('input').value = items;
				form.replaceChildren(mounted);
			};
			show([attachment, missing, attachment].join(','));
			const saved = () => new FormData(form).get('guide[paths]');
			return { saved, reopen: () => show(saved()), close: () => form.remove() };
		},
		{ attachment, missing },
	);
	const host = page.locator('[data-test-media-selection]');
	try {
		const gallery = host.getByRole('group', { name: 'Trail gallery' });
		const rows = gallery.locator('.multiple-media-field-item');
		await rows.first().getByText('Blue trail marker').waitFor();
		assert.equal(await rows.count(), 3);
		assert.equal(await rows.first().locator('img').getAttribute('width'), '58');
		assert.equal(await rows.first().locator('img').getAttribute('height'), '36');
		assert.equal(await rows.nth(1).innerText(), 'Media #' + missing);
		assert.deepEqual(calls, [[attachment, missing].join(',')]);
		await rows
			.first()
			.getByRole('button', { name: /^Move .* down$/ })
			.click();
		assert.equal(
			await test.evaluate(({ saved }) => saved()),
			[missing, attachment, attachment].join(','),
		);
		assert.equal(calls.length, 1);
		await rows
			.last()
			.getByRole('button', { name: /^Remove / })
			.click();
		assert.equal(await test.evaluate(({ saved }) => saved()), [missing, attachment].join(','));
		await gallery.getByRole('button', { name: 'Pick photos' }).click();
		const dialog = page.locator('.media-modal').last();
		const library = dialog.getByRole('tab', { name: 'Media Library' });
		if (await library.isVisible()) await library.click();
		await dialog
			.locator('.attachment[data-id="' + attachment + '"]')
			.first()
			.click();
		await dialog.getByRole('button', { name: 'Use selected photos' }).click();
		await dialog.waitFor({ state: 'hidden' });
		assert.equal(
			await test.evaluate(({ saved }) => saved()),
			[missing, attachment, attachment].join(','),
		);
		await test.evaluate(({ reopen }) => reopen());
		await rows.last().getByText('Blue trail marker').waitFor();
		assert.deepEqual(
			await rows.evaluateAll((all) => all.map((item) => Number(item.dataset.id))),
			[missing, attachment, attachment],
		);
		await rows
			.first()
			.getByRole('button', { name: 'Remove Media #' + missing })
			.click();
		assert.equal(
			await test.evaluate(({ saved }) => saved()),
			[attachment, attachment].join(','),
		);
		console.log(
			'Reopened an ordered multiple selection after moving, removing and adding files with WordPress Media Library.',
		);
	} finally {
		page.off('request', listen);
		await test.evaluate(({ close }) => close());
		await test.dispose();
	}
}
