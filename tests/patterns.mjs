import assert from 'node:assert/strict';

/** Detach the selected synced pattern or template part using the core toolbar. */
export async function detachSelected(page, client) {
	const toolbar = page.locator('.block-editor-block-toolbar:visible').first();
	await toolbar
		.getByRole('button', { name: /^(More options|Options)$/ })
		.first()
		.click();
	await page
		.getByRole('menuitem', { name: /^Detach/ })
		.first()
		.click();
	if (
		await page.evaluate(
			(client) => !!wp.data.select('core/block-editor').getBlockName(client),
			client,
		)
	) {
		await page.getByRole('button', { name: 'Detach', exact: true }).last().click();
	}
	await page.waitForFunction(
		(client) => !wp.data.select('core/block-editor').getBlockName(client),
		client,
	);
}

/** Operate on a disposable page and published patterns owned by this test only. */
export async function detachWidgets(page, post, load, save) {
	const created = [];
	const pattern = async (mixed, child) => {
		const id = await page.evaluate(
			async ({ mixed, child }) => {
				const editor = wp.data.select('core/block-editor');
				const source = editor.getBlocks().find((block) => block.name.startsWith('sowb/'));
				const content = [
					child
						? wp.blocks.createBlock('core/block', { ref: child })
						: wp.blocks.cloneBlock(source),
				];
				if (mixed)
					content.push(
						wp.blocks.createBlock('core/paragraph', { content: 'Shared ending' }),
					);
				const item = await wp.apiFetch({
					path: '/wp/v2/blocks',
					method: 'POST',
					data: {
						title: 'Temporary trail pattern',
						status: 'publish',
						content: wp.blocks.serialize(content),
					},
				});
				return item.id;
			},
			{ mixed, child },
		);
		created.push(id);
		return id;
	};
	const insert = async (ref) => {
		await page.evaluate(
			async ({ ref, id }) => {
				const blocks = [
					wp.blocks.createBlock('core/paragraph', { content: 'Before the pattern' }),
					wp.blocks.createBlock('core/block', {
						ref,
						siteoriginPremium: { disable_logged_out: true },
					}),
					wp.blocks.createBlock('core/paragraph', { content: 'After the pattern' }),
				];
				const type = wp.data.select('core/editor').getCurrentPostType();
				const base = wp.data.select('core').getPostType(type).rest_base;
				await wp.apiFetch({
					path: '/wp/v2/' + base + '/' + id,
					method: 'POST',
					data: { content: wp.blocks.serialize(blocks) },
				});
			},
			{ ref, id: post.id },
		);
		await load(post, 0);
		await page.waitForFunction(() => {
			const editor = wp.data.select('core/block-editor');
			const first = editor.getBlocks()[1];
			return (
				first?.name === 'core/block' &&
				editor
					.getClientIdsOfDescendants([first.clientId])
					.some((id) => editor.getBlockName(id)?.startsWith('sowb/'))
			);
		});
	};
	const detach = async () => {
		const client = await page.evaluate(
			() => wp.data.select('core/block-editor').getBlocks()[1].clientId,
		);
		const canvas =
			page.frames().find((frame) => frame.name() === 'editor-canvas') || page.mainFrame();
		await canvas
			.locator('[data-block="' + client + '"]')
			.first()
			.click();
		await detachSelected(page, client);
	};
	const check = async (reference) => {
		const state = await page.evaluate(() => {
			const list = wp.data.select('core/block-editor').getBlocks();
			const middle = list[1];
			return {
				count: list.length,
				reference: middle?.name === 'core/block',
				value: middle?.attributes?.siteoriginPremium,
				contents: list.map((block) => String(block.attributes.content || '')),
				title: middle?.attributes.widgetData?.text,
			};
		});
		assert.equal(state.reference, reference);
		assert.equal(state.count, 3);
		assert.deepEqual(state.value, { disable_logged_out: true });
		assert.deepEqual(state.contents, ['Before the pattern', '', 'After the pattern']);
		if (!reference) assert.equal(state.title, 'Trail guide 1');
	};
	try {
		const single = await pattern(false);
		const mixed = await pattern(true);
		const nested = await pattern(false, single);
		await insert(single);
		await check(true);
		await detach();
		await check(false);
		for (const label of ['Undo', 'Redo']) {
			await page.getByRole('button', { name: label, exact: true }).first().click();
			await check(label === 'Undo');
		}
		await save();
		const reopened = await load(post, 1);
		assert.equal(reopened.portable, 0, 'The gated button has no public snapshot.');
		await check(false);
		for (const ref of [mixed, nested]) {
			await insert(ref);
			await detach();
			await check(true);
			assert.equal(
				await page.evaluate(
					() => wp.data.select('core/block-editor').getBlocks()[1].attributes.ref,
				),
				ref,
			);
		}
		await insert(single);
		const draft = await page.evaluate(async (ref) => {
			const key = ['postType', 'wp_block', ref];
			const core = wp.data.select('core');
			await wp.data.dispatch('core').editEntityRecord(...key, { status: 'draft' });
			return {
				status: core.getEntityRecordEdits(...key)?.status,
				hasEditedSource: core.hasEntityRecord?.(...key),
				loaded: core.getEntityRecord(...key, { context: 'view' })?.status,
			};
		}, single);
		assert.equal(draft.status, 'draft');
		console.log('Pending synced source while detaching', draft);
		await detach();
		await check(true);
		await page.evaluate(
			(ref) =>
				wp.data.dispatch('core').editEntityRecord('postType', 'wp_block', ref, {
					status: 'publish',
				}),
			single,
		);
		console.log(
			'Verified Detach with audience settings, Undo, Redo, saving and mixed pattern protection.',
		);
	} finally {
		for (const id of created)
			await page.evaluate(
				(id) =>
					wp.apiFetch({ path: '/wp/v2/blocks/' + id + '?force=true', method: 'DELETE' }),
				id,
			);
	}
}
