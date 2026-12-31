/** Exercise the original Custom Layouts importer through its own AJAX hooks. */
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';

export async function legacyImporter(page, site, run) {
	const title = 'Layout source ' + randomBytes(8).toString('hex');
	const source = {
		grids: [{ cells: 2, label: 'Crossing' }],
		grid_cells: [
			{ grid: 0, weight: 0.4 },
			{ grid: 0, weight: 0.6 },
		],
		widgets: ['Tide line', 'Footbridge'].map((label, index) => ({
			title: label,
			text: label + ' notes',
			panels_info: { id: index, grid: 0, cell: index, class: 'WP_Widget_Text', label },
		})),
	};
	const id = run(
		'post',
		'create',
		'--post_type=page',
		'--post_status=private',
		'--post_title=' + title,
		'--porcelain',
	).trim();
	assert.match(id, /^[1-9]\d*$/);
	const screen = new URL('wp-admin/post-new.php?post_type=so_custom_layouts', site);
	const form = page.locator('#siteorigin_premium_metabox');
	const field = form.locator('.siteorigin-widget-field-custom_layouts_importer');
	const editor = page.locator('#post-body-content');
	const drafts = new Set();
	const dismiss = (dialog) =>
		dialog.type() === 'beforeunload' ? dialog.accept() : dialog.dismiss();
	page.on('dialog', dismiss);
	const active = async () => {
		await page.goto(screen.href);
		const draft = await page.locator('#post_ID').inputValue();
		assert.match(draft, /^[1-9]\d*$/);
		drafts.add(draft);
		await form.locator('button.so-premium-custom-layouts-skip').waitFor();
		await editor.waitFor({ state: 'hidden' });
		assert.equal(await form.locator('[name="soprem-document"]').count(), 0);
		return draft;
	};
	try {
		run('post', 'meta', 'update', id, 'panels_data', JSON.stringify(source), '--format=json');
		const draft = await active();
		const scoped = await field.evaluate((node) =>
			Boolean(JSON.parse(node.dataset.searchSettings).ajax_data?.so_premium_custom_layouts),
		);
		const search = field.getByRole('combobox');
		const response = page.waitForResponse(
			(res) =>
				(scoped
					? new URL(res.url()).searchParams
					: new URLSearchParams(res.request().postData())
				).get('query') === title,
		);
		await search.fill(title);
		await search.evaluate(async (input) => {
			// WordPress may focus its hidden Classic editor during wpAutoResize.
			window.jQuery(document).trigger('wp-window-resized');
			await new Promise((resolve) =>
				requestAnimationFrame(() => requestAnimationFrame(resolve)),
			);
			if (document.activeElement !== input)
				throw new Error('Resizing lost the search caret.');
		});
		const result = await response;
		assert.equal(result.status(), 200);
		const values = new URLSearchParams(result.request().postData());
		assert.equal(values.get('postId'), draft);
		assert.equal(values.get('so_premium_custom_layouts'), scoped ? '1' : null);
		assert.equal(values.get('action'), 'so_widgets_search_posts');
		assert(values.get('_widgets_nonce'));
		assert(!new URL(result.url()).searchParams.has('_widgets_nonce'));
		await field.getByRole('option').filter({ hasText: title }).waitFor();
		assert.equal(
			await field.getByRole('option').count(),
			1,
			'Only the requested layout is offered.',
		);
		await search.press('ArrowDown');
		await search.press('Enter');
		assert.equal(await field.locator('.siteorigin-widget-autocomplete-input').inputValue(), id);
		await form.locator('button.so-premium-custom-layouts-submit').press('Enter');
		await editor.waitFor();
		await form.waitFor({ state: 'hidden' });
		await page.waitForFunction(() =>
			Array.from(document.querySelectorAll('[name=panels_data]')).some((input) =>
				input.value.includes('Footbridge'),
			),
		);
		const applied = await page
			.locator('[name="panels_data"]')
			.evaluateAll((inputs) =>
				JSON.parse(inputs.find((input) => input.value.includes('Footbridge')).value),
			);
		assert.equal(applied.grids[0].label, 'Crossing');
		assert.deepEqual(
			applied.widgets.map((w) => [w.title, Number(w.panels_info.cell)]),
			[
				['Tide line', 0],
				['Footbridge', 1],
			],
		);
		await active();
		await form.locator('button.so-premium-custom-layouts-skip').press('Space');
		await editor.waitFor();
		await form.waitFor({ state: 'hidden' });
		assert.equal(
			await page
				.locator('[name="panels_data"]')
				.evaluateAll((inputs) =>
					inputs.some((input) => input.value.includes('Footbridge')),
				),
			false,
		);
		assert.deepEqual(
			JSON.parse(run('post', 'meta', 'get', id, 'panels_data', '--format=json')).widgets.map(
				({ title }) => title,
			),
			['Tide line', 'Footbridge'],
		);
		console.log(
			'Verified original Custom Layouts search, single selection, imported cells and Skip.',
		);
	} finally {
		await page.goto('about:blank');
		page.off('dialog', dismiss);
		run('post', 'delete', id, '--force');
		for (const draft of drafts) {
			const record = JSON.parse(
				run('post', 'get', draft, '--fields=post_type,post_status', '--format=json'),
			);
			if (record.post_type === 'so_custom_layouts' && record.post_status === 'auto-draft')
				run('post', 'delete', draft, '--force');
		}
	}
}
