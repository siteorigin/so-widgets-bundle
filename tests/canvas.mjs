import assert from 'node:assert/strict';

/** Run against the existing selected Button without saving or changing the post. */
export async function canvasVisibility(page) {
	const report = await page.evaluate(() => {
		const { createBlock, serialize, parse, switchToBlockType } = wp.blocks;
		const [active] = wp.data.select('core/block-editor').getBlocks();
		const { attributes, name } = active;
		const mobile = { viewport: { mobile: false } };
		const attrs = (blockVisibility) => ({ metadata: { blockVisibility } });
		const button = (value) => createBlock(name, { ...attributes, ...attrs(value) });
		const copy = serialize([
			button(false),
			createBlock('core/group', attrs(false), [
				createBlock('core/paragraph', { content: 'Closed route' }),
				button(true),
			]),
			button(mobile),
		]);
		const previous = (flag) => {
			const content_layout = JSON.stringify({
				widgets: [{ panels_info: { style: { disable_logged_out: flag } } }],
			});
			const attrs = JSON.stringify({ widgetData: { panels: [{ content_layout }] } });
			return (
				'<!-- wp:sowb/previous ' +
				attrs +
				' --><p>Previous route</p><!-- /wp:sowb/previous -->'
			);
		};
		const analysis = window.SiteOriginWidgets.analysis(copy);
		const former = window.SiteOriginWidgets.analysis(previous(true) + previous(false));
		const preview = document.createElement('template');
		preview.innerHTML = analysis;
		const setting = (block) => block.attributes.metadata?.blockVisibility;
		const parsed = parse(copy).map(setting);
		const transfer = [false, mobile].map((visible) => {
			const native = createBlock('core/button', {
				text: 'Open the map',
				url: '/maps/',
				...attrs(visible),
			});
			const [converted] = switchToBlockType([native], name) || [];
			return converted && setting(converted);
		});
		return {
			parsed,
			transfer,
			count: preview.content.textContent.split(attributes.widgetData.text).length - 1,
			group: analysis.includes('Closed route'),
			former: former === previous(false),
		};
	});
	const mobile = { viewport: { mobile: false } };
	assert.deepEqual(
		report.parsed,
		[false, false, mobile],
		'Core visibility survives serialization and reopening.',
	);
	assert.deepEqual(
		report.transfer,
		[false, mobile],
		'Converting a core button keeps its visibility settings.',
	);
	assert.equal(report.count, 1, 'Only the public instance contributes its active preview.');
	assert.equal(report.group, false, 'Sibling text in the hidden Group stays out of analysis.');
	assert.equal(report.former, true, 'Unknown widgets can retain only their public source.');
}

/** Use a fresh in-memory clipboard in the canvas's own browser realm. */
export async function canvasClipboard(page) {
	const results = await page.evaluate(async () => {
		const canvas =
			document.querySelector('iframe[name="editor-canvas"]')?.contentDocument ?? document;
		const editor = wp.data.select('core/block-editor');
		const serialized = () => wp.blocks.serialize(editor.getBlocks());
		const initial = serialized();
		const id = editor.getSelectedBlockClientId();
		const view = canvas.defaultView;
		const original = canvas.activeElement;
		const results = [];
		for (const type of ['copy', 'cut', 'paste']) {
			for (const target of ['button', 'body']) {
				const button = canvas.querySelector('.sowb-editable .sowb-block-bar button');
				if (!button)
					throw new Error('Lost the selected widget after ' + results.at(-1)?.type);
				button.focus({ preventScroll: true });
				if (canvas.activeElement !== button)
					throw new Error('The edit button needs keyboard focus.');
				// Firefox creates a fresh data object on construction. Set
				// and inspect the clipboard the listener will actually see.
				const event = new view.ClipboardEvent(type, {
					bubbles: true,
					cancelable: true,
					clipboardData: new view.DataTransfer(),
				});
				if (!event.clipboardData)
					Object.defineProperty(event, 'clipboardData', {
						value: new view.DataTransfer(),
					});
				const data = event.clipboardData;
				if (type === 'paste') data.setData('text/plain', 'Sample from a second window');
				const before = data.getData('text/plain');
				let global = false;
				const received = () => {
					global = true;
				};
				canvas.addEventListener(type, received);
				try {
					(target === 'body' ? canvas.body : button).dispatchEvent(event);
				} finally {
					canvas.removeEventListener(type, received);
				}
				await new Promise((done) =>
					view.requestAnimationFrame(() => view.requestAnimationFrame(done)),
				);
				const status = {
					type,
					target,
					global,
					selected: editor.getSelectedBlockClientId() === id,
					unchanged: serialized() === initial,
					clipboard: before === data.getData('text/plain') && !data.getData('text/html'),
				};
				results.push(status);
				if (!status.unchanged || !status.selected) return results;
			}
		}
		if (original?.isConnected && original !== canvas.body)
			original.focus({ preventScroll: true });
		return results;
	});
	for (const { type, target, ...status } of results) {
		assert.deepEqual(
			status,
			{ global: false, selected: true, unchanged: true, clipboard: true },
			type + ' on ' + target + ' must leave the enclosing block alone',
		);
	}
	assert.equal(results.length, 6);
}
/** Buttons keep their activation keys even while WordPress has a block selection. */
async function focusedControl(page, selector, presses) {
	const state = await page.evaluateHandle(() => {
		const editor = wp.data.select('core/block-editor');
		const serialized = wp.blocks.serialize(editor.getBlocks());
		const ids = editor.getBlockOrder();
		return () =>
			serialized === wp.blocks.serialize(editor.getBlocks()) &&
			ids.join() === editor.getBlockOrder().join();
	});
	try {
		for (const key of presses) {
			await page.evaluate((selector) => {
				const canvas =
					document.querySelector('iframe[name="editor-canvas"]')?.contentDocument ??
					document;
				const control = canvas.querySelector('.sowb-editable ' + selector);
				if (!control) throw new Error('Missing widget control');
				control.focus({ preventScroll: true });
				if (canvas.activeElement !== control)
					throw new Error('Widget control cannot receive focus');
			}, selector);
			await page.keyboard.press(key);
			const same = await state.evaluate(async (unchanged) => {
				await new Promise((done) =>
					requestAnimationFrame(() => requestAnimationFrame(done)),
				);
				return unchanged();
			});
			assert(same, key + ' on the editing control must keep the enclosing blocks.');
		}
	} finally {
		await state.dispose();
	}
}

export async function canvasKeys(page) {
	await focusedControl(page, '.sowb-block-bar button', [
		'Control+Alt+z',
		'ControlOrMeta+Shift+d',
		'ControlOrMeta+Alt+t',
		'ControlOrMeta+Alt+y',
		'Backspace',
		'Delete',
		'Enter',
	]);
	const modal = page.locator('.sowb-workspace-modal');
	await modal.waitFor({ state: 'visible' });
	await page.keyboard.press('Escape');
	await modal.waitFor({ state: 'detached' });
}
/** A placeholder control stays mounted while two blocks are selected. */
export async function canvasSelection(page) {
	const restore = await page.evaluateHandle(() => {
		const editor = wp.data.select('core/block-editor');
		const dispatch = wp.data.dispatch('core/block-editor');
		const previous = editor.getBlocks();
		const selected = editor.getSelectedBlockClientId();
		const first = previous[0];
		const placeholder = wp.blocks.createBlock(first.name, {
			...first.attributes,
			widgetData: { text: '', url: '' },
		});
		const adjacent = wp.blocks.createBlock('core/paragraph', { content: 'Second trail' });
		dispatch.resetBlocks([placeholder, adjacent]);
		return () => {
			dispatch.resetBlocks(previous);
			if (selected) dispatch.selectBlock(selected);
		};
	});
	try {
		await page.waitForFunction(() => {
			const d =
				document.querySelector('iframe[name="editor-canvas"]')?.contentDocument ?? document;
			return !!d.querySelector('.sowb-editable .sowb-empty button');
		});
		// Gutenberg moves focus to the frame body on a later task. Dispatch
		// in the control's own realm while it still owns keyboard focus.
		for (const [key, code] of [
			['Backspace', 8],
			['Delete', 46],
			['Enter', 13],
			[' ', 32],
			['x', 88],
		]) {
			const result = await page.evaluate(
				([key, code]) => {
					const d =
						document.querySelector('iframe[name="editor-canvas"]')?.contentDocument ??
						document;
					const button = d.querySelector('.sowb-editable .sowb-empty button');
					const editor = wp.data.select('core/block-editor');
					const [first, last] = editor.getBlockOrder();
					const initial = wp.blocks.serialize(editor.getBlocks());
					button.focus({ preventScroll: true });
					wp.data.dispatch('core/block-editor').multiSelect(first, last);
					const active = d.activeElement === button && editor.hasMultiSelection();
					if (!active) return { active };
					const event = new d.defaultView.KeyboardEvent('keydown', {
						key,
						keyCode: code,
						bubbles: true,
						cancelable: true,
					});
					let forwarded = false;
					const bubbled = () => {
						forwarded = true;
					};
					d.addEventListener('keydown', bubbled);
					try {
						button.dispatchEvent(event);
					} finally {
						d.removeEventListener('keydown', bubbled);
					}
					return {
						active,
						forwarded,
						canceled: event.defaultPrevented,
						same:
							initial === wp.blocks.serialize(editor.getBlocks()) &&
							editor.hasMultiSelection(),
					};
				},
				[key, code],
			);
			assert.deepEqual(
				result,
				{ active: true, forwarded: false, canceled: key === 'Backspace', same: true },
				key + ' on a focused placeholder while two blocks are selected.',
			);
		}
	} finally {
		await restore.evaluate((reset) => reset());
		await restore.dispose();
	}
}
/** Reopen a saved, unselected placeholder with no visible block toolbar. */
export async function canvasPress(page, post, load, save, close) {
	await load(post, 1);
	await page.evaluate(() => {
		const [source] = wp.data.select('core/block-editor').getBlocks();
		wp.data.dispatch('core/block-editor').insertBlocks(
			[
				wp.blocks.createBlock('core/paragraph', { content: 'Walk the coast' }),
				wp.blocks.createBlock(source.name, {
					widgetClass: source.attributes.widgetClass,
					widgetData: { text: '', url: '' },
				}),
				wp.blocks.createBlock('core/paragraph', { content: 'Trail entrance' }),
			],
			0,
			undefined,
			false,
		);
	});
	await save();
	for (const width of [390, 680]) {
		await page.setViewportSize({ width, height: 820 });
		await load(post, 2);
		await page.waitForFunction(() => {
			const document =
				window.document.querySelector('iframe[name="editor-canvas"]')?.contentDocument ??
				window.document;
			return (
				document.querySelector('.sowb-editable .sowb-empty button') &&
				document.querySelector('.sowb-editable .sowb-result a[href="/walk/"]')
			);
		});
		const frame =
			page.frames().find((item) => item.name() === 'editor-canvas') || page.mainFrame();
		const button = frame.locator('.sowb-editable .sowb-empty button');
		await button.evaluate((node) => {
			node.ownerDocument.activeElement?.blur();
			window.top.wp.data.dispatch('core/block-editor').clearSelectedBlock();
		});
		await page.waitForFunction(
			() => !wp.data.select('core/block-editor').getBlockSelectionStart(),
		);
		if (width === 390) await button.tap();
		else await button.click({ delay: 130 });
		await page.locator('.sowb-workspace-modal').waitFor();
		assert.equal(
			await page.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()),
			false,
		);
		await close();
	}
}
