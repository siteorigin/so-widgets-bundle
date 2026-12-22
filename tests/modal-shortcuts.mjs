import assert from 'node:assert/strict';

/** Leave draft fields and the active modal in place when WordPress also listens for search. */
export async function modalCommand(page, control) {
	const ready = await page.evaluate(
		() => typeof wp.data.select('core/commands')?.isOpen === 'function',
	);
	if (!ready) return false;
	await control.focus();
	const before = await control.inputValue();
	const open = () => page.evaluate(() => wp.data.select('core/commands').isOpen());
	assert.equal(await open(), false, 'The global command palette starts closed.');
	await control.press('ControlOrMeta+k');
	await page.evaluate(
		() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))),
	);
	assert.equal(await open(), false, 'A local dialog keeps the global command palette closed.');
	assert.equal(await page.locator('.commands-command-menu [role=combobox]:visible').count(), 0);
	assert.equal(await control.evaluate((node) => node === node.ownerDocument.activeElement), true);
	assert.equal(await control.inputValue(), before);
	return true;
}
