import assert from 'node:assert/strict';

async function compareButtons(preview, classic) {
	const button = (name) => preview.locator('#appearance-' + name + ' .sowb-button');
	const style = async (name, ...keys) =>
		button(name).evaluate((node, list) => {
			const value = getComputedStyle(node);
			return list.map((property) => value[property]);
		}, keys);
	const hover = async (name) => {
		const target = button(name);
		await target.hover();
		await target.evaluate((node) =>
			Promise.all(node.getAnimations().map((animation) => animation.finished)),
		);
	};
	const align = async (name) =>
		button(name).evaluate((node) => getComputedStyle(node.parentElement).textAlign);
	const full = async (name) =>
		button(name).evaluate(
			(node) =>
				Math.abs(
					node.clientWidth +
						2 * parseFloat(getComputedStyle(node).borderLeftWidth) -
						node.parentElement.clientWidth,
				) < 1,
		);
	assert.equal(
		await button('sparse').evaluate((node) => node.parentElement.dataset.theme),
		classic ? 'atom' : 'flat',
	);
	assert.equal(
		await button('sparse').evaluate((node) => node.classList.contains('ow-button-hover')),
		!classic,
	);
	assert.equal(
		await button('flat').evaluate(
			(node) =>
				getComputedStyle(node).fontSize === getComputedStyle(node.parentElement).fontSize,
		),
		true,
		'An explicit combined unit wins over a stale unit selector.',
	);
	assert.equal(await align('flat'), 'center');
	assert.equal(await align('light'), 'right');
	assert.equal(await full('wire'), true);
	assert.deepEqual(await style('light', 'height', 'borderRadius', 'padding', 'color'), [
		'45px',
		'6px 4px 2px 0px',
		'12px 24px',
		'rgb(240, 243, 230)',
	]);
	if (classic) {
		assert.equal(
			await button('sparse').evaluate(
				(node) =>
					getComputedStyle(node.parentElement).textAlign ===
					getComputedStyle(node.parentElement.parentElement).textAlign,
			),
			true,
		);
		assert.deepEqual(await style('camera', 'width', 'height'), ['74px', '74px']);
		assert.deepEqual(await style('flat', 'backgroundColor', 'borderColor'), [
			'rgb(65, 169, 213)',
			'rgb(65, 169, 213)',
		]);
		assert.deepEqual(await style('light', 'backgroundImage'), [
			'linear-gradient(rgb(24, 73, 98), rgb(14, 42, 57))',
		]);
		await hover('sparse');
		assert.deepEqual(await style('sparse', 'color'), ['rgb(255, 255, 255)']);
		await hover('flat');
		assert.deepEqual(await style('flat', 'backgroundColor'), ['rgb(82, 177, 217)']);
		await hover('light');
		assert.deepEqual(await style('light', 'backgroundImage', 'borderColor'), [
			'linear-gradient(rgb(26, 79, 106), rgb(16, 49, 65))',
			'rgb(28, 85, 114) rgb(26, 79, 106) rgb(23, 70, 94)',
		]);
	} else {
		assert.equal(await align('sparse'), 'center');
		assert.deepEqual(await style('flat', 'backgroundColor'), ['rgb(37, 133, 182)']);
	}
	await hover('wire');
	assert.deepEqual(await style('wire', 'backgroundColor', 'color'), [
		'rgb(233, 238, 243)',
		'rgb(52, 86, 119)',
	]);
	await preview.setViewportSize({ width: 390, height: 860 });
	assert.equal(await align('light'), 'center');
	assert.equal(await align('wire'), 'right');
	assert.equal(await full('wire'), false);
}

export async function compareAppearance(preview, url, mode) {
	const initial = preview.viewportSize();
	try {
		await preview.goto(url);
		await preview.evaluate(() => document.fonts.ready);
		await compareButtons(preview, mode === 'legacy');
	} finally {
		await preview.setViewportSize(initial);
	}
}
