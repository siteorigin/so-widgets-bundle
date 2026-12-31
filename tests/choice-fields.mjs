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
			stops: {
				type: 'repeater',
				label: 'Stops',
				item_name: 'stop',
				fields: {
					title: { type: 'text', label: 'Place' },
					origin: {
						type: 'password',
						label: 'Local key',
						description: 'Leave this blank to keep any saved password.',
					},
				},
			},
			regular: { type: 'select', label: 'Other', options, input_css_classes: 'other-option' },
		};
		let saved = {
			stops: [
				{ title: 'Port', _sow_password_row: 'first' },
				{ title: 'Market', _sow_password_row: 'second' },
			],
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
			stops: [
				{ title: 'Port', _sow_password_row: 'first' },
				{ title: 'Market', _sow_password_row: 'second' },
			],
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
		const stops = panel.getByRole('group', { name: 'Stops', exact: true }).last();
		const rows = stops.locator('.sowb-item');
		const snapshot = () => mounted.evaluate((draft) => draft.state(true).stops);
		await rows.first().locator('.sowb-item-title').click();
		const inputKey = rows.first().getByLabel('Local key');
		assert.equal(await inputKey.getAttribute('autocomplete'), 'new-password');
		assert.equal(
			await inputKey.evaluate((node) =>
				document.getElementById(node.getAttribute('aria-describedby')).textContent.trim(),
			),
			'Leave this blank to keep any saved password.',
		);
		await inputKey.fill('sowb-browser-local-change');
		await stops.getByRole('button', { name: 'Duplicate Port' }).click();
		assert.equal(await rows.nth(1).getByLabel('Local key').inputValue(), '');
		assert.deepEqual((await snapshot())[1], { title: 'Port' });
		await stops.getByRole('button', { name: 'Move Market up' }).click();
		const moved = [
			{ title: 'Port', _sow_password_row: 'first', origin: 'sowb-browser-local-change' },
			{ title: 'Market', _sow_password_row: 'second' },
			{ title: 'Port' },
		];
		assert.deepEqual(await snapshot(), moved);
		await stops.getByRole('button', { name: 'Remove Market' }).click();
		assert.deepEqual(await snapshot(), [moved[0], moved[2]]);
		await stops.getByRole('button', { name: 'Undo removal' }).click();
		assert.deepEqual(await snapshot(), moved);
		await stops.getByRole('button', { name: 'Add stop' }).click();
		assert.deepEqual((await snapshot())[3], {});
		console.log('Moved, duplicated, removed, restored and added password-bearing rows.');
		console.log(
			'Selected and removed comma-separated posts, replaced a single term and left unsupported search providers inactive.',
		);
		await directControls(page);
		console.log(
			'Filtered a native extension select without changing hidden choices or adjacent fields.',
		);
	} finally {
		await mounted.evaluate((draft) => draft.close());
		await mounted.dispose();
	}
}
async function directControls(page) {
	const form = await page.evaluateHandle(() => {
		const host = document.createElement('form');
		host.dataset.sowbTestCompound = '1';
		Object.assign(host.style, {
			position: 'fixed',
			inset: '10% auto auto 10%',
			width: '460px',
			maxHeight: '75vh',
			overflow: 'auto',
			backgroundColor: 'white',
			padding: '12px',
			zIndex: 900001,
		});
		function add(name, definition, value) {
			const div = document.createElement('div');
			div.className = 'sowb-mount';
			div.dataset.sowType = 'control';
			div.dataset.sowSchema = JSON.stringify({ selection: definition });
			const input = document.createElement('input');
			input.className = 'sowb-value';
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			const fields = document.createElement('div');
			fields.className = 'sowb-fields-root';
			div.append(input, fields);
			host.append(div);
		}
		add(
			'parts',
			{
				type: 'order',
				label: 'Heading order',
				options: { main: 'Main title', line: 'Divider', sub: 'Subtitle' },
			},
			'sub,main',
		);
		add(
			'specific',
			{ type: 'date-range', label: 'Days', date_type: 'specific' },
			'{"after":"2024-02-29","before":"2024-04-23"}',
		);
		add(
			'relative',
			{ type: 'date-range', label: 'Recent', date_type: 'relative' },
			'{"from":{"value":4,"unit":"weeks"},"to":{"value":0,"unit":"days"}}',
		);
		add(
			'pages',
			{
				type: 'posts',
				post_types: ['page'],
				label: 'Recent pages',
				show_count: false,
				posts_limit: true,
				query_fields: { author: { remove: true }, order: { label: 'Sort pages' } },
			},
			'posts_per_page=4&additional=meta_key%3Dtrail%26order%3DASC&vendor=1%2F2',
		);
		add(
			'former',
			{ type: 'posts', post_types: [], label: 'Missing sources' },
			'post_type=former&posts_per_page=2',
		);
		document.body.append(host);
		return host;
	});
	try {
		const controls = page.locator('[data-sowb-test-compound]');
		await controls.getByRole('button', { name: 'Move Subtitle down' }).click();
		assert.deepEqual(await controls.locator('.sowb-line > span').allTextContents(), [
			'Main title',
			'Subtitle',
		]);
		assert.equal(
			await controls
				.locator('.siteorigin-widget-order-item')
				.first()
				.getAttribute('data-value'),
			'main',
		);
		const start = controls.getByLabel('From date');
		assert.equal(await start.inputValue(), '2024-02-29');
		await start.fill('2024-01-02');
		assert.equal(await controls.getByLabel('Through date').inputValue(), '2024-04-23');
		assert.equal(await controls.getByLabel('Start unit').inputValue(), 'weeks');
		assert.equal(await controls.getByLabel('End amount').inputValue(), '0');
		assert(await form.evaluate((el) => el.checkValidity()));
		assert.equal(await controls.getByLabel('End unit').locator('option').count(), 4);
		await controls.getByLabel('Start amount').fill('7');
		await controls.getByLabel('End unit').selectOption('months');
		const pages = controls.locator('.sowb-query').filter({ hasText: 'Recent pages' });
		await pages.locator(':scope > summary').click();
		const pageType = pages.locator('.sowb-query-types input[type=checkbox]');
		await pageType.waitFor();
		assert.equal(await pageType.count(), 1);
		assert.equal(await pageType.inputValue(), 'page');
		assert(await pageType.isChecked());
		assert.equal(await pages.locator('.sowb-query-total').count(), 0);
		assert.equal(await pages.getByLabel('Authors').count(), 0);
		await pages.getByLabel('Number of posts').fill('8');
		await pages.getByLabel('Maximum posts').fill('17');
		await pages.getByLabel('Sort pages').selectOption('ASC');
		const request = page.waitForRequest((req) => {
			const address = new URL(req.url());
			return (
				(address.pathname.endsWith('/sowb/v2/query-options') ||
					address.searchParams.get('rest_route') === '/sowb/v2/query-options') &&
				address.searchParams.get('kind') === 'posts'
			);
		});
		const include = pages.getByRole('combobox', { name: 'Include posts' });
		await include.focus();
		assert.equal(new URL((await request).url()).searchParams.get('postTypes'), 'page');
		await pages
			.getByRole('option')
			.filter({ has: page.locator('small') })
			.first()
			.waitFor();
		await include.press('Escape');
		const missing = controls.locator('.sowb-query').filter({ hasText: 'Missing sources' });
		await missing.locator(':scope > summary').click();
		await missing
			.getByText('None of the supported post types are available on this site.')
			.waitFor();
		assert.equal(await missing.getByRole('combobox', { name: 'Include posts' }).count(), 0);
		assert.equal(await missing.locator('.sowb-query-total').count(), 0);
		await missing.getByLabel('Number of posts').fill('5');
		const submitted = await form.evaluate((el) => Object.fromEntries(new FormData(el)));
		assert.deepEqual(Object.fromEntries(new URLSearchParams(submitted.pages)), {
			post_type: 'page',
			posts_per_page: '8',
			posts_limit: '17',
			order: 'ASC',
			vendor: '1/2',
			additional: 'meta_key=trail&order=ASC',
		});
		assert.match(submitted.pages, /additional=meta_key%3Dtrail%26order%3DASC&vendor=1%2F2/);
		assert.equal(submitted.former, 'post_type=former&posts_per_page=5');
		assert.equal(submitted.parts, 'main,sub');
		assert.deepEqual(JSON.parse(submitted.specific), {
			after: '2024-01-02',
			before: '2024-04-23',
		});
		const relative = JSON.parse(submitted.relative);
		assert.equal(Number(relative.from.value), 7);
		assert.equal(relative.from.unit, 'weeks');
		assert.deepEqual(relative.to, { value: 0, unit: 'months' });
		console.log(
			'Standalone controls retained a partial order, both date formats and the original form field names.',
		);
	} finally {
		await form.evaluate((el) => el.remove());
		await form.dispose();
	}
}
