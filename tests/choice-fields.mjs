import assert from 'node:assert/strict';

export async function searchableFields(page) {
	const mounted = await page.evaluateHandle(() => {
		const host = document.createElement('div');
		host.dataset.sowbTestChoices = '1';
		Object.assign(host.style, {
			position: 'fixed',
			inset: '90px auto auto 70px',
			backgroundColor: 'white',
			width: '360px',
			maxHeight: '70vh',
			overflow: 'auto',
			padding: '12px',
			zIndex: 900000,
		});
		document.body.append(host);
		const root = wp.element.createRoot(host);
		const options = {
			0: 'None',
			alpha: 'Alpine',
			rio: 'Rio Grande',
			porto: 'Porto',
			sao: 'São Paulo',
		};
		const schema = {
			sources: {
				type: 'autocomplete',
				label: 'Source page IDs',
				post_types: ['page'],
				multiple: true,
				ajax_data: { test_scope: 2, action: 'skip_this', postId: 'zero' },
			},
			topic: {
				type: 'autocomplete',
				label: 'Topic slug',
				source: 'terms',
				multiple: false,
				post_types: ['post'],
			},
			dormant: { type: 'autocomplete', label: 'Offline source', source: 'other' },
			destination: {
				type: 'select',
				label: 'Destination',
				select2: true,
				options,
				input_css_classes: ['external-choice', 'sow-select2'],
			},
			alternates: {
				type: 'select',
				label: 'Alternates',
				multiple: true,
				select2: true,
				options,
				input_css_classes: ['vendor-hook'],
			},
			regular: { type: 'select', label: 'Other', options, input_css_classes: 'other-option' },
		};
		let saved = {
			sources: '99999991,99999992',
			topic: 'category:unavailable',
			destination: 'alpha',
			alternates: ['0', 'rio'],
			regular: 'sao',
			extension: { code: 0 },
		};
		const changes = [];
		function Form() {
			const [value, setValue] = wp.element.useState(saved);
			return wp.element.createElement(window.SiteOriginWidgets.Fields, {
				schema,
				value,
				onChange: (next) => {
					changes.push(next);
					saved = next;
					setValue(next);
				},
			});
		}
		root.render(wp.element.createElement(Form));
		return {
			state(parent) {
				return parent ? saved : changes;
			},
			close() {
				root.unmount();
				host.remove();
			},
		};
	});
	try {
		const panel = page.locator('[data-sowb-test-choices]');
		const search = panel.getByRole('searchbox', { name: 'Search Destination' });
		const single = panel.locator('select.external-choice.sow-select2');
		const multi = panel.locator('select.vendor-hook.sow-select2');
		await search.waitFor();
		assert.equal(await panel.getByRole('searchbox').count(), 2);
		assert.equal(await panel.locator('select.other-option').inputValue(), 'sao');
		assert.equal(await single.getAttribute('class'), 'external-choice sow-select2');
		assert.equal(await search.getAttribute('aria-controls'), await single.getAttribute('id'));
		await search.fill('sao paulo');
		await panel.getByRole('status').filter({ hasText: '1 matching choice' }).waitFor();
		assert.equal(await single.inputValue(), 'alpha');
		assert.deepEqual(await mounted.evaluate((draft) => draft.state(false)), []);
		await search.press('Enter');
		await single.locator('option:checked[value="sao"]').waitFor({ state: 'attached' });
		const filter = panel.getByRole('searchbox', { name: 'Search Alternates' });
		await filter.fill('port');
		await multi.locator('option[value="rio"]').waitFor({ state: 'detached' });
		await multi.selectOption(['porto']);
		await filter.press('Escape');
		await multi.locator('option:checked[value="rio"]').waitFor({ state: 'attached' });
		assert.equal(await filter.inputValue(), '');
		assert.deepEqual(await mounted.evaluate((draft) => draft.state(true)), {
			sources: '99999991,99999992',
			topic: 'category:unavailable',
			destination: 'sao',
			alternates: ['0', 'rio', 'porto'],
			regular: 'sao',
			extension: { code: 0 },
		});
		assert.equal((await mounted.evaluate((draft) => draft.state(false))).length, 2);
		const posts = panel.locator('[data-field="sources"]');
		assert.equal(
			await panel.locator('.sowb-layout-importer, .so-premium-custom-layouts-submit').count(),
			0,
		);
		assert.equal(await panel.locator('[data-field="dormant"] [role=combobox]').count(), 0);
		const postSearch = posts.getByRole('combobox');
		const request = page.waitForRequest(
			(req) =>
				req.method() === 'POST' &&
				new URLSearchParams(req.postData()).get('test_scope') === '2',
		);
		await postSearch.focus();
		const args = new URLSearchParams((await request).postData());
		assert.equal(args.get('action'), 'so_widgets_search_posts');
		assert.match(args.get('postId'), /^[1-9]\d*$/);
		assert.equal(args.get('postTypes'), 'page');
		assert(args.get('_widgets_nonce'));
		const entry = posts.getByRole('option').first();
		await entry.waitFor();
		const id = (await entry.locator('small').innerText()).replace('#', '');
		assert.match(id, /^[1-9]\d*$/);
		await postSearch.press('ArrowDown');
		await postSearch.press('Enter');
		const input = posts.locator('input.siteorigin-widget-autocomplete-input');
		assert.equal(await input.inputValue(), '99999991,99999992,' + id);
		await postSearch.press('Escape');
		await posts
			.locator('.sowb-selected li')
			.nth(1)
			.getByRole('button', { name: /^Remove/ })
			.click();
		assert.equal(await input.inputValue(), '99999991,' + id);
		const terms = panel.locator('[data-field="topic"]');
		const termSearch = terms.getByRole('combobox');
		await termSearch.focus();
		await terms.getByRole('option').first().click();
		const chosen = await terms
			.locator('input.siteorigin-widget-autocomplete-input')
			.inputValue();
		assert.match(chosen, /^[\w-]+:[^,]+$/);
		assert.notEqual(chosen, 'category:unavailable');
		assert.equal(await termSearch.getAttribute('aria-expanded'), 'false');
		await input.fill('9,44');
		const value = await mounted.evaluate((draft) => draft.state(true));
		assert.equal(value.sources, '9,44');
		assert.equal(value.topic, chosen);
		assert.deepEqual(value.extension, { code: 0 });
		console.log(
			'Selected and removed comma-separated posts, replaced a single term and left unsupported search providers inactive.',
		);
		console.log(
			'Filtered a native extension select without changing hidden choices or adjacent fields.',
		);
	} finally {
		await mounted.evaluate((draft) => draft.close());
		await mounted.dispose();
	}
}
