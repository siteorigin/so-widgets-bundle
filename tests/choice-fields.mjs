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
			destination: 'sao',
			alternates: ['0', 'rio', 'porto'],
			regular: 'sao',
			extension: { code: 0 },
		});
		assert.equal((await mounted.evaluate((draft) => draft.state(false))).length, 2);
		console.log(
			'Filtered a native extension select without changing hidden choices or adjacent fields.',
		);
	} finally {
		await mounted.evaluate((draft) => draft.close());
		await mounted.dispose();
	}
}
