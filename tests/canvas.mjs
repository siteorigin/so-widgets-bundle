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
		const analysis = window.SiteOriginWidgets.analysis(copy);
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
}
