import assert from 'node:assert/strict';

async function compareTaxonomy(preview, classic) {
	const terms = (type) => preview.locator('#appearance-terms-' + type + ' .sow-taxonomy');
	const style = (target, key) => target.evaluate((el, key) => getComputedStyle(el)[key], key);
	await preview.setViewportSize({ width: 1080, height: 820 });
	const links = terms('link').locator('a.so-taxonomy-link');
	const buttons = terms('button').locator('a.so-taxonomy-button');
	const list = terms('text');
	for (const items of [links, buttons]) {
		assert.equal(await items.count(), 3);
		const anchor = items.first();
		assert.match(await anchor.getAttribute('href'), /(?:trail-|cat=)/);
		assert.equal(await anchor.getAttribute('target'), '_blank');
		assert.deepEqual((await anchor.getAttribute('rel')).split(/\s+/).sort(), [
			'noopener',
			'noreferrer',
			'tag',
		]);
	}
	assert.equal(
		await terms('button').locator('.sow-taxonomy-label').textContent(),
		'Destinations',
	);
	assert.equal(await style(buttons.first(), 'backgroundColor'), 'rgb(52, 101, 41)');
	assert.equal(await style(links.first(), 'color'), 'rgb(52, 101, 41)');
	await buttons.first().hover();
	await preview.waitForFunction(
		() =>
			getComputedStyle(document.querySelector('#appearance-terms-button a'))
				.backgroundColor === 'rgb(158, 64, 34)',
	);
	await links.first().hover();
	await preview.waitForFunction(
		() =>
			getComputedStyle(document.querySelector('#appearance-terms-link a')).color ===
			'rgb(158, 64, 34)',
	);
	assert.equal(await list.locator('a').count(), 0);
	assert.equal(await list.locator('span.so-taxonomy-text').count(), 3);
	assert.equal(await list.locator('p').count(), classic ? 1 : 0);
	assert.equal((await list.textContent()).includes(', '), !classic);
	assert.equal(await terms('plain').locator('a').count(), 3);
	await preview.setViewportSize({ width: 390, height: 820 });
	assert.equal(
		await terms('button').evaluate((node) => node.scrollWidth <= node.clientWidth + 1),
		true,
	);
}

async function alignedTestimonials(preview, classic) {
	const style = await preview.addStyleTag({
		content:
			'[id^="appearance-align-"] :is(p,li,div){text-align:justify;} [id^="appearance-align-"] img{max-width:none;}',
	});
	try {
		for (const [width, expected] of [
			[1160, 62],
			[890, 42],
			[511, 42],
			[510, classic ? 62 : 32],
			[390, classic ? 62 : 32],
		]) {
			await preview.setViewportSize({ width, height: 970 });
			const results = await preview
				.locator('[id^="appearance-align-"]')
				.evaluateAll(async (nodes) => {
					return Promise.all(
						nodes.map(async (node) => {
							const text = node.querySelector('.sow-testimonial-text');
							const user = node.querySelector('.sow-testimonial-user');
							const photo = user.querySelector('img');
							photo.loading = 'eager';
							await photo.decode();
							const name = user
								.querySelector('.sow-testimonial-name')
								.getBoundingClientRect();
							const box = photo.getBoundingClientRect();
							const lines = [...text.querySelectorAll('p, li')];
							const title = node.id.slice('appearance-align-'.length);
							return {
								title,
								align: lines.map((el) => getComputedStyle(el).textAlign),
								order: lines.map((el) => el.getBoundingClientRect().top),
								position: getComputedStyle(user).textAlign,
								rectangle: [box.width, box.height].map(Math.round),
								fit: getComputedStyle(photo).objectFit,
								clear: name.top + 1 >= box.bottom,
								wide: photo.naturalWidth > photo.naturalHeight,
							};
						}),
					);
				});
			assert.deepEqual(
				results.map((item) => item.title),
				['left', 'center', 'right'],
			);
			for (const { title, align, order, position, rectangle, fit, clear, wide } of results) {
				const label = title + ' / ' + width;
				assert.deepEqual(align, [title, title, 'center', 'right'], label);
				assert(
					order.every((top, index) => index === 0 || order[index - 1] < top),
					label,
				);
				assert.equal(
					position,
					width <= 510 ? title : title === 'right' ? 'left' : 'right',
					label,
				);
				assert(wide && clear, label);
				assert.deepEqual(rectangle, [expected, expected], label);
				assert.equal(fit, 'cover', label);
			}
		}
	} finally {
		await style.evaluate((node) => node.remove());
	}
}

async function compareTestimonials(preview, classic) {
	const sparse = preview.locator('#appearance-reviews-sparse');
	const reviews = preview.locator('#appearance-reviews');
	const above = preview.locator('#appearance-reviews-above');
	const cards = reviews.locator('.sow-testimonial-wrapper');
	const first = cards.first();
	const image = first.locator('.sow-testimonial-user img');
	const style = (target, key) => target.evaluate((el, key) => getComputedStyle(el)[key], key);
	const screen = async (width) => preview.setViewportSize({ width, height: 970 });
	const paired = async (container) =>
		container.locator('.sow-testimonial-wrapper').evaluateAll((nodes) => {
			const positions = nodes.map((card) => card.getBoundingClientRect().top);
			return positions.length === 2 && Math.abs(positions[0] - positions[1]) < 1;
		});
	await screen(1160);
	assert.equal(
		await paired(sparse),
		!classic,
		'An old block without column settings kept one card per line.',
	);
	assert(await paired(reviews));
	assert.equal(await first.locator('.sow-testimonial-user a').count(), 3);
	assert.equal(await image.getAttribute('alt'), 'Kei Ridge');
	await image.evaluate((node) => node.decode());
	assert.equal(await style(first.locator('.sow-text a').first(), 'color'), 'rgb(49, 117, 51)');
	assert.equal(await style(first.locator('.sow-text a').last(), 'color'), 'rgb(154, 51, 65)');
	const text = first.locator('.sow-testimonial-text');
	assert.equal(await style(text, 'borderRadius'), '7px');
	assert.equal(await style(text, 'backgroundColor'), 'rgb(237, 248, 253)');
	assert.equal(
		await style(text, 'height'),
		await style(cards.last().locator('.sow-testimonial-text'), 'height'),
	);
	const firstAbove = above.locator('.sow-testimonial').first();
	assert.equal(
		await firstAbove.locator(':scope > :first-child').getAttribute('class'),
		'sow-testimonial-text',
	);
	const top = firstAbove.locator('.sow-testimonial-text p');
	assert.equal(await top.count(), 2);
	assert.equal(await style(top.first(), 'marginTop'), '0px');
	assert.equal(await style(top.last(), 'marginBottom'), '0px');
	const shape = classic ? first.locator('.sow-round-image-frame') : image;
	const square = classic
		? firstAbove.locator('.sow-image-wrapper-shape-square')
		: firstAbove.locator('img');
	assert.equal(await style(shape, 'height'), '62px');
	if (classic) {
		assert.equal(await style(text, 'padding'), '16px 24px');
		assert.equal(
			await style(firstAbove.locator('.sow-testimonial-user'), 'textAlign'),
			'right',
		);
		assert.equal(await style(square, 'height'), '62px');
	}
	await screen(891);
	assert.equal(await style(shape, 'height'), '62px');
	await screen(890);
	assert.equal(await style(shape, 'height'), '42px');
	if (classic) assert.equal(await style(square, 'height'), '42px');
	await screen(511);
	assert(await paired(reviews));
	await screen(510);
	assert(!(await paired(reviews)));
	assert.equal(await style(shape, 'height'), '32px');
	assert.equal(await style(first.locator('.sow-testimonial'), 'flexDirection'), 'column');
	if (classic) {
		assert.equal(await style(first, 'marginBottom'), '30px');
		assert.equal(
			await style(firstAbove.locator('.sow-testimonial-text'), 'marginBottom'),
			'15px',
		);
		assert.equal(
			await style(firstAbove.locator('.sow-testimonial-user'), 'textAlign'),
			'center',
		);
		assert.equal(await style(square.locator('img'), 'height'), '62px');
	}
	await alignedTestimonials(preview, classic);
}

async function comparePrices(preview, classic) {
	const root = preview.locator('#appearance-prices');
	const custom = preview.locator('#appearance-prices-custom');
	const col = '.ow-pt-column';
	const action = '.ow-pt-button';
	const style = (target, key) => target.evaluate((el, key) => getComputedStyle(el)[key], key);
	const base = async (target) => parseFloat(await style(target, 'fontSize'));
	const first = root.locator(col).first();
	const second = root.locator(col).last();
	const configured = custom.locator(col).first();
	const offer = custom.locator(col).last();
	const button = configured.locator('a.ow-pt-link');
	const price = first.locator('.ow-pt-price');
	const discount = offer.locator('ins.ow-pt-sale-price');
	const special = offer.locator('del.ow-pt-original-price');
	await preview.setViewportSize({ width: 1040, height: 800 });
	const photograph = second.locator('img');
	await photograph.scrollIntoViewIfNeeded();
	await preview.waitForFunction(
		(image) => image.complete && image.naturalWidth > 0,
		await photograph.elementHandle(),
	);
	await photograph.evaluate((node) => node.decode());
	assert.equal(await price.textContent(), '0');
	assert.equal(await discount.textContent(), '$25');
	assert.equal(await special.textContent(), '$30');
	assert.equal(await base(discount), 23);
	assert.equal(await base(special), 16);
	assert.equal(await button.getAttribute('target'), '_blank');
	assert.equal(await first.locator('.ow-pt-feature strong').textContent(), 'Plan');
	assert.equal(
		await first.locator('.ow-pt-feature').first().getAttribute('title'),
		'Choose a route.',
	);
	const titles = configured.locator(classic ? '.ow-pt-title-text' : '.ow-pt-title');
	const feature = configured.locator(classic ? '.sow-feature-text p' : '.ow-pt-features').first();
	const size = await base(configured);
	assert(Math.abs((await base(titles)) - size * 1.3) < 0.05);
	assert(Math.abs((await base(feature)) - size * 1.1) < 0.05);
	assert.equal(await style(feature, 'color'), 'rgb(28, 77, 123)');
	assert.equal(await style(offer.locator('.ow-pt-title'), 'color'), 'rgb(252, 221, 167)');
	const aligned = async () => {
		const rect = await root
			.locator(action)
			.evaluateAll((nodes) => nodes.map((el) => el.getBoundingClientRect().y));
		return Math.abs(rect[0] - rect[1]) < 0.1;
	};
	assert(await aligned(), 'Price Table aligns the actions after image load.');
	await first
		.locator('.sow-feature-text')
		.first()
		.evaluate((el) => {
			el.textContent = 'Independent mountain walks and overnight stops. '.repeat(8);
		});
	assert(await aligned(), 'Row alignment follows text reflow.');
	if (classic) {
		const top = (node) => node.evaluate((element) => element.getBoundingClientRect().top);
		const primary = first.locator('.ow-pt-title');
		const secondary = second.locator('.ow-pt-title');
		assert.equal((await top(primary)) - (await top(secondary)), 20);
		assert.equal(await top(secondary), await top(second));
		assert.equal(
			await top(first.locator('.ow-pt-details')),
			await top(second.locator('.ow-pt-details')),
		);
		const mixed = preview.locator('#appearance-prices-mixed');
		const shadows = await mixed
			.locator(col)
			.evaluateAll((columns) =>
				columns.map((column) =>
					['.ow-pt-title', '.ow-pt-price', '.ow-pt-link'].map(
						(selector) =>
							getComputedStyle(column.querySelector(selector)).textShadow !== 'none',
					),
				),
			);
		assert.deepEqual(
			shadows,
			[
				[false, false, true],
				[true, true, false],
			],
			'Classic shadows depend on each foreground and background pair.',
		);
		assert.notEqual(await style(mixed.locator('.ow-pt-sale-price'), 'textShadow'), 'none');
		const border = await style(button, 'borderTopColor');
		assert.equal(border, 'rgb(2, 33, 21)');
		await button.hover();
		assert.equal(await style(button, 'borderTopColor'), 'rgb(3, 48, 30)');
		assert.equal(await style(button, 'color'), 'rgb(254, 255, 255)');
		assert.equal(await style(first.locator('.ow-pt-title'), 'paddingTop'), '20px');
		assert.equal(await style(second.locator('.ow-pt-title'), 'paddingTop'), '30px');
		assert.equal(
			await style(first.locator('.ow-pt-image'), 'height'),
			await style(second.locator('.ow-pt-image'), 'height'),
		);
	}
	const mobile = classic ? 680 : 780;
	await preview.setViewportSize({ width: mobile + 1, height: 800 });
	assert(await aligned(), 'Two columns remain side by side above the saved stacking breakpoint.');
	await preview.setViewportSize({ width: mobile, height: 800 });
	assert(!(await aligned()), 'Price Table drops equal heights on narrow screens.');
	if (classic) assert.equal(await style(first.locator('.ow-pt-image'), 'height'), '0px');
}

async function compareContact(preview, classic) {
	const form = (profile) =>
		preview.locator('#appearance-contact-' + profile + ' .sow-contact-form');
	const style = (profile, selector, ...keys) =>
		form(profile)
			.locator(selector)
			.first()
			.evaluate((node, keys) => {
				const css = getComputedStyle(node);
				return keys.map((key) => css[key]);
			}, keys);
	const field = '.sow-form-field-text';
	const label = field + ' label';
	const box = field + ' .sow-field-container';
	const button = '.sow-submit';
	const sparse = form('sparse');
	assert.equal(await sparse.locator(button).textContent(), 'Contact Us');
	assert.equal(await sparse.locator('.sow-submit-styled').count(), classic ? 0 : 1);
	assert(
		await sparse
			.locator(button)
			.evaluate((node) => parseFloat(getComputedStyle(node).fontSize) > 0),
	);
	assert.equal(
		await sparse.locator('.sow-submit').evaluate((node) => node.style.length === 0),
		classic,
	);
	const detailed = form('side');
	assert.equal(await detailed.locator(button).textContent(), 'Request details');
	assert.deepEqual(await style('side', button, 'fontSize', 'padding'), [
		'18px',
		classic ? '8px 16px' : '8px',
	]);
	assert.deepEqual(await style('side', label + (classic ? ' strong' : ''), 'fontSize', 'color'), [
		'17px',
		'rgb(101, 67, 33)',
	]);
	assert.deepEqual(await style('side', classic ? box : field, 'margin'), ['8px 3px 16px 4px']);
	assert.deepEqual(
		await style(
			'side',
			field + ' .sow-form-field-description',
			'marginTop',
			'color',
			'fontSize',
		),
		['7px', 'rgb(187, 51, 51)', '12px'],
	);
	assert.deepEqual(
		await style(
			'side',
			field + ' input',
			'padding',
			'borderStyle',
			'borderColor',
			'borderRadius',
		),
		['6px 9px', 'dashed', 'rgb(81, 178, 41)', '4px'],
	);
	for (const width of [780, 779, 390]) {
		await preview.setViewportSize({ width, height: 1000 });
		assert.deepEqual(await style('side', field + ' input', 'maxWidth'), [
			width >= 780 ? '340px' : '100%',
		]);
		assert.deepEqual(await style('side', label, 'float'), [classic ? 'left' : 'none']);
		assert.deepEqual(await style('side', field, 'display'), [classic ? 'block' : 'flex']);
	}
	assert.equal(
		await form('below')
			.locator('.sow-submit-wrapper')
			.evaluate((node) => node.style.textAlign),
		classic ? '' : 'right',
	);
	assert.equal(
		await form('below')
			.locator('.sow-form-field-checkboxes')
			.evaluate((node) => node.lastElementChild.classList.contains('sow-form-field-label')),
		classic,
	);
	assert.equal(await form('inside').getByRole('textbox', { name: 'Route' }).count(), 1);
	assert.equal(
		await form('inside').locator('.sow-submit-theme-background').count(),
		classic ? 1 : 0,
	);
}

async function compareButtons(preview, classic) {
	await preview.setViewportSize({ width: 1040, height: 800 });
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
	for (const variant of ['empty', 'zero', 'space']) {
		const inline = classic && variant !== 'space' ? '13px' : '26px';
		assert.deepEqual(await style('button-' + variant, 'paddingTop', 'paddingInlineStart'), [
			'13px',
			inline,
		]);
	}
	assert.equal((await button('button-zero').textContent()).trim(), '0');
	if (classic) {
		const [block, inline] = await style('cta-empty-label', 'paddingTop', 'paddingInlineStart');
		assert.equal(inline, block, 'An embedded button without a label keeps square padding.');
	}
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
	const signs = preview.locator('#appearance-signs .sow-buttons-grid');
	const sizes = async () =>
		signs.evaluate((host) => {
			const cells = [...host.querySelectorAll('.ow-button-base')];
			return {
				align: cells.map((item) => getComputedStyle(item).textAlign),
				gap: getComputedStyle(host).gap,
				vertical: getComputedStyle(host).alignItems,
				width: cells.map((item) =>
					Math.round(item.querySelector('a').getBoundingClientRect().width),
				),
			};
		});
	await preview.setViewportSize({ width: 1370, height: 870 });
	const desktop = await sizes();
	assert.deepEqual(
		desktop.align,
		classic ? ['right', 'right', 'right', 'right'] : ['right', 'left', 'right', 'justify'],
	);
	assert.equal(desktop.gap, classic ? '20px' : '0px');
	assert.equal(desktop.vertical, classic ? 'center' : 'stretch');
	assert.equal(desktop.width[3] === 118, classic);
	await preview.setViewportSize({ width: 390, height: 860 });
	const mobile = await sizes();
	assert.deepEqual(
		mobile.align,
		classic ? ['left', 'right', 'justify', 'right'] : ['left', 'center', 'justify', 'center'],
	);
	assert.equal(mobile.gap, '0px');
	assert.equal(mobile.width[2] === 118, classic);
	assert.equal(await align('light'), 'center');
	assert.equal(await align('wire'), 'right');
	assert.equal(await full('wire'), false);
}

async function compareFigures(preview, classic) {
	const host = preview.locator('#appearance-figures .sow-headline-container');
	const results = await host.evaluate((row) => {
		const label = row.querySelector('h3');
		const words = row.querySelector('p');
		const inner = label.querySelector('.sow-headline-number') || label;
		const measure = (width, size) => {
			row.style.width = width + 'px';
			row.style.fontSize = size + 'px';
			const style = getComputedStyle(label);
			return {
				size: parseFloat(getComputedStyle(inner).fontSize),
				line: Math.round(parseFloat(style.lineHeight)),
				height: label.offsetHeight,
				overflow: Math.max(
					label.scrollWidth - label.clientWidth,
					words.scrollWidth - words.clientWidth,
				),
			};
		};
		const before = [row.style.cssText, label.style.cssText];
		try {
			label.style.fontFamily = 'Arial, sans-serif';
			return ['ltr', 'rtl'].map((direction) => {
				row.style.direction = direction;
				return [measure(260, 15), measure(101.4, 15), measure(101.4, 30), measure(260, 15)];
			});
		} finally {
			[row.style.cssText, label.style.cssText] = before;
		}
	});
	for (const [wide, narrow, zoom, restored] of results) {
		assert.equal(wide.size, 60);
		assert.deepEqual(restored, wide);
		for (const layout of [wide, narrow, zoom])
			assert(layout.overflow <= 1, JSON.stringify(layout));
		assert(zoom.size > narrow.size, 'The number can enlarge and wrap at 200% text size.');
		if (classic) {
			assert.equal(
				narrow.line,
				narrow.height,
				'Keep the original line box in a narrow column.',
			);
			assert(narrow.size >= 36 && narrow.size < 60);
		} else assert.equal(narrow.size, wide.size);
	}
}

async function compareText(preview, classic) {
	await compareFigures(preview, classic);
	for (const [id, count] of [
		['words', classic ? 0 : 2],
		['paragraphs', 2],
		['plain', 0],
	]) {
		const text = preview.locator('#appearance-' + id + ' .textwidget');
		assert.equal(await text.locator('p').count(), count);
		assert.match(await text.textContent(), /Walk south\.\s+Look left\./);
	}
	const untagged = preview.locator('#appearance-untagged');
	const expected = classic
		? await untagged.evaluate((node) => getComputedStyle(node).textAlign)
		: 'center';
	assert.equal(
		await untagged
			.locator('h2.sow-headline')
			.evaluate((node) => getComputedStyle(node).textAlign),
		expected,
	);
	assert.equal(
		await untagged
			.locator('.decoration-inside')
			.evaluate((node) => getComputedStyle(node).borderTopWidth),
		classic ? '0px' : '1px',
	);
	assert.equal(await preview.locator('#appearance-hidden .decoration').count(), 0);
	const title = preview.locator('#appearance-divider');
	const metrics = () =>
		title.evaluate((host) => {
			const row = host.querySelector('.sow-headline-container');
			const gap = row.querySelector('.decoration');
			const rule = gap.firstElementChild;
			const label = row.querySelector('h2');
			return {
				order: [...row.children].map((child) => child.tagName),
				width: Math.round((100 * rule.getBoundingClientRect().width) / gap.clientWidth),
				height: rule.getBoundingClientRect().height,
				thickness: getComputedStyle(rule).borderTopWidth,
				align: getComputedStyle(gap).textAlign,
				margin: getComputedStyle(gap).margin,
				lineHeight: getComputedStyle(label).lineHeight,
			};
		});
	const wide = await metrics();
	assert.deepEqual(wide.order, ['P', 'H2', 'DIV']);
	assert.equal(wide.width, 60);
	assert.equal(wide.height, classic ? 4 : 3);
	assert.equal(wide.thickness, '3px');
	assert.equal(wide.align, 'left');
	assert.equal(wide.margin, classic ? '11px 0px 0px' : '11px 0px');
	if (classic) assert.equal(wide.lineHeight, '35px');
	await preview.setViewportSize({ width: 390, height: 860 });
	assert.equal((await metrics()).align, 'right');
}

async function compareImages(preview, classic) {
	const photo = preview.locator('#appearance-photo');
	const link = photo.locator('.widget-title a');
	assert.equal(await link.innerText(), 'The coast at sunset');
	assert.equal(await link.getAttribute('href'), '/photographs/');
	assert.equal(await link.getAttribute('target'), '_blank');
	assert((await link.getAttribute('rel')).includes('noopener'));
	const dimensions = async (selector) => {
		const image = preview.locator('#appearance-' + selector + ' img').first();
		await image.scrollIntoViewIfNeeded();
		return image.evaluate(async (node) => {
			await node.decode();
			const rect = node.getBoundingClientRect();
			return [Math.round(rect.width), Math.round(rect.height)];
		});
	};
	assert.deepEqual(await dimensions('photo'), [64, 48]);
	assert.deepEqual(await dimensions('width-only'), [34, 34]);
	assert.deepEqual(await dimensions('grid'), classic ? [48, 48] : [24, 24]);
	if (classic) {
		const pair = preview.locator('#appearance-legacy-pair img');
		await pair.scrollIntoViewIfNeeded();
		assert.equal(await pair.evaluate((node) => node.width === node.naturalWidth), true);
		assert.deepEqual(await dimensions('capped'), [36, 36]);
		const card = preview.locator('#appearance-grid .sow-image-grid-image');
		assert.equal(await card.evaluate((node) => node.getBoundingClientRect().width), 72);
		assert.equal(
			await card
				.locator('.image-title')
				.evaluate((node) => node.getBoundingClientRect().height),
			28,
		);
		assert.equal(
			await card.locator('a').evaluate((node) => node.getBoundingClientRect().height),
			48,
		);
		assert.equal(await card.locator('a').getAttribute('href'), '/walk/');
	}
	await preview.setViewportSize({ width: 781, height: 860 });
	assert.deepEqual(await dimensions('photo'), [64, 48]);
	await preview.setViewportSize({ width: 780, height: 860 });
	assert.deepEqual(await dimensions('photo'), classic ? [64, 64] : [64, 48]);
	await preview.setViewportSize({ width: 390, height: 860 });
	assert.deepEqual(await dimensions('photo'), classic ? [64, 64] : [64, 48]);
}

async function compareCall(preview, classic) {
	const root = preview.locator('#appearance-call .sow-cta-base');
	const copy = preview.locator('#appearance-plain-call .sow-cta-base');
	assert.match(await copy.innerText(), /Choose a route\./);
	assert.equal(await copy.locator('a').innerText(), 'Plan');
	assert.equal(
		(await preview.locator('script[src*="/assets/classic-cta.js"]').count()) > 0,
		classic,
	);
	const inspect = async () =>
		root.evaluate((item) => {
			const text = item.querySelector('.sow-cta-text');
			const title = text.querySelector('.sow-cta-title');
			const sub = text.querySelector('.sow-cta-subtitle');
			const button = item.querySelector('a');
			const layout = item.querySelector('.sow-cta-wrapper');
			const box = (element) => element.getBoundingClientRect();
			const center = (el) => box(el).top + box(el).height / 2;
			const style = getComputedStyle(item);
			return {
				paint: [style.backgroundColor, style.borderTopColor],
				ems: [parseFloat(style.paddingTop), parseFloat(style.paddingLeft)].map(
					(value) => value / parseFloat(style.fontSize),
				),
				weight: getComputedStyle(sub).fontWeight,
				gap: Math.round(box(sub).top - box(title).bottom),
				left: Math.round(box(button).left - box(layout).left),
				right: Math.round(box(text).right - box(layout).right),
				centered: Math.abs(center(text) - center(button)) < 1,
				distance: (box(button).top - box(text).bottom) / parseFloat(style.fontSize),
				align: getComputedStyle(text).textAlign,
				fits: layout.scrollWidth <= layout.clientWidth + 1,
			};
		});
	await preview.setViewportSize({ width: 1480, height: 860 });
	await root.scrollIntoViewIfNeeded();
	const wide = await inspect();
	assert.deepEqual(wide.paint, ['rgb(243, 238, 187)', 'rgb(190, 130, 18)']);
	assert(wide.fits);
	if (classic) {
		assert.deepEqual(wide.ems, [2, 2.5]);
		assert.equal(wide.weight, '400');
		assert.equal(wide.gap, 10);
		assert.equal(wide.left, 0);
		assert.equal(wide.right, 0);
		assert(wide.centered);
		assert.deepEqual(
			await copy.evaluate((node) => [
				getComputedStyle(node).backgroundColor,
				getComputedStyle(node).borderTopWidth,
			]),
			['rgba(0, 0, 0, 0)', '0px'],
		);
	}
	await preview.setViewportSize({ width: 390, height: 860 });
	const phone = await inspect();
	assert(phone.fits);
	assert.equal(phone.align, 'center');
	if (classic) assert(Math.abs(phone.distance - 1) < 0.02);
}

async function comparePageLinks(preview, classic) {
	const section = preview.locator('#appearance-index');
	const nav = section.locator('.sow-post-navigation');
	const next = nav.locator('a.next');
	const second = nav.locator('a.page-numbers').first();
	const read = (node) =>
		node.evaluate((link) => {
			const style = getComputedStyle(link);
			const box = link.getBoundingClientRect();
			return {
				size: [box.width, box.height],
				spacing: [style.marginRight, style.marginBottom],
				colors: [style.color, style.backgroundColor, style.borderTopColor],
				type: [style.fontFamily, style.fontSize],
				radius: style.borderTopLeftRadius,
			};
		});
	await preview.setViewportSize({ width: 1280, height: 800 });
	await nav.scrollIntoViewIfNeeded();
	await preview.mouse.move(0, 0);
	const ordinary = await read(second);
	assert.deepEqual(ordinary.size, classic ? [41, 38] : [39, 36]);
	assert.deepEqual(ordinary.colors, [
		'rgb(49, 82, 130)',
		'rgb(233, 250, 218)',
		'rgb(22, 113, 53)',
	]);
	assert.match(ordinary.type[0], /^Georgia/);
	assert.equal(ordinary.type[1], '19px');
	assert.equal(ordinary.radius, '7px');
	assert.equal(await nav.locator('.prev').count(), 0);
	if (classic) {
		const sparse = preview.locator('#appearance-index-plain article.sow-blog-entry').first();
		assert.equal(
			await sparse
				.locator('.sow-entry-thumbnail, .sow-entry-date, .sow-entry-author')
				.count(),
			0,
		);
		assert.equal(
			await sparse
				.locator('.sow-blog-content-wrapper')
				.evaluate((node) => getComputedStyle(node).borderTopWidth),
			'0px',
		);
		assert.match(
			(await sparse.locator('.sow-entry-content').innerText()).trim(),
			/^(?:…|\.\.\.)$/,
		);
		assert.deepEqual(ordinary.spacing, ['14px', '4px']);
		assert.deepEqual((await read(next)).spacing, ['0px', '4px']);
		assert.equal(
			await nav.evaluate(
				(node) =>
					node.getBoundingClientRect().top -
					node.parentElement.querySelector('article').getBoundingClientRect().bottom,
			),
			40,
		);
		assert.equal(
			await preview
				.locator('#appearance-index-plain .page-numbers.current')
				.evaluate((node) => getComputedStyle(node).borderTopWidth),
			'0px',
		);
	}
	await second.hover();
	await second.evaluate((node) =>
		Promise.all(node.getAnimations().map((effect) => effect.finished)),
	);
	assert.deepEqual((await read(second)).colors, [
		'rgb(247, 246, 233)',
		'rgb(133, 66, 26)',
		'rgb(168, 7, 89)',
	]);
}

async function compareGrid(preview, classic) {
	const section = preview.locator('#appearance-stories .sow-blog-layout-grid');
	const list = section.locator('.sow-blog-posts');
	const items = list.locator('article');
	await preview.setViewportSize({ width: 1370, height: 850 });
	await list.scrollIntoViewIfNeeded();
	await list
		.locator('img')
		.first()
		.evaluate((image) => image.decode());
	const row = async () =>
		list.evaluate((node) => {
			const rect = (element) => element.getBoundingClientRect();
			const first = node.firstElementChild;
			const second = first.nextElementSibling;
			const thumb = first.querySelector('.sow-entry-thumbnail img');
			const title = first.querySelector('h4.sow-entry-title');
			const copy = first.querySelector('.sow-blog-content-wrapper');
			return {
				width: rect(node).width,
				gap: rect(second).left - rect(first).right,
				sameRow: Math.abs(rect(first).top - rect(second).top) < 1,
				oneColumn: Math.abs(rect(node).width - rect(first).width) < 1,
				padding: getComputedStyle(copy).padding,
				heading: [getComputedStyle(title).fontSize, getComputedStyle(title).marginBottom],
				img: rect(thumb).width,
				fits: rect(thumb).width <= rect(first).width + 1,
				margin: getComputedStyle(first).marginBottom,
			};
		});
	assert.equal(await items.count(), 3);
	const wide = await row();
	assert(wide.sameRow && wide.fits);
	if (classic) {
		assert(Math.abs(wide.gap - wide.width * 0.015) < 1);
		assert.deepEqual(wide.heading, ['16px', '5px']);
		assert.equal(wide.margin, '30px');
		assert.equal(wide.padding, '25px 30px 33px');
		assert(wide.img <= 150);
		await list.evaluate((node) => (node.style.width = '172px'));
		const constrained = await list.evaluate((node) => [
			node.clientWidth,
			node.scrollWidth,
			getComputedStyle(node).overflowX,
		]);
		assert(constrained[1] > constrained[0]);
		assert.equal(constrained[2], 'auto');
		await list.evaluate((node) => node.style.removeProperty('width'));
	}
	await preview.setViewportSize({ width: 780, height: 850 });
	const single = await row();
	assert(single.oneColumn && !single.sameRow && single.fits);
}

async function compareWaterfall(preview, classic) {
	const selector = '#appearance-waterfall .sow-blog-posts';
	const list = preview.locator(selector);
	await preview.setViewportSize({ width: 1370, height: 840 });
	await list.scrollIntoViewIfNeeded();
	await list
		.locator('.sow-entry-thumbnail img')
		.first()
		.evaluate((image) => image.decode());
	assert.equal(await list.locator(':scope > article').count(), 4);
	if (!classic) {
		assert.equal(await list.evaluate((row) => getComputedStyle(row).columnCount), '2');
		assert.equal(await list.getAttribute('data-sow-waterfall'), null);
		return;
	}
	await preview.waitForFunction((selector) => {
		const list = document.querySelector(selector);
		const [a, b, c] = [...list.children].map((item) => item.getBoundingClientRect());
		return list.hasAttribute('data-sow-waterfall') && a.height > b.height && b.left === c.left;
	}, selector);
	const sample = () =>
		list.evaluate((row) => {
			const first = row.firstElementChild;
			const copy = getComputedStyle(first.querySelector('.sow-blog-content-wrapper'));
			const [a, b, c] = [...row.children].map((item) => item.getBoundingClientRect());
			return {
				ratio: a.width / row.getBoundingClientRect().width,
				gap: c.top - b.bottom,
				order: c.left === b.left && a.top === b.top,
				fromFirst: c.top - a.bottom,
				byline: Boolean(first.querySelector('.sow-entry-meta .sow-entry-categories a')),
				style: [copy.borderTopWidth, copy.borderColor, copy.backgroundColor, copy.padding],
			};
		});
	const wide = await sample();
	assert(Math.abs(wide.ratio - 0.49) < 0.001);
	assert(wide.order && Math.abs(wide.gap - 30) <= 1 && wide.byline);
	assert.deepEqual(wide.style, [
		'1px',
		'rgb(41, 73, 58)',
		'rgb(243, 246, 242)',
		'25px 30px 33px',
	]);
	// An AJAX update and subsequent category filter each change the boxes.
	await list.evaluate((row) => {
		row.appendChild(row.lastElementChild.cloneNode(true));
		row.children[1].hidden = true;
	});
	await preview.waitForFunction((selector) => {
		const row = document.querySelector(selector);
		return (
			row.lastElementChild.style.getPropertyValue('--sow-stack-x') &&
			row.children[0].offsetTop === row.children[2].offsetTop
		);
	}, selector);
	await preview.setViewportSize({ width: 780, height: 840 });
	await preview.waitForFunction((selector) => {
		const row = document.querySelector(selector);
		return row.children[2].offsetTop > row.children[0].offsetHeight;
	}, selector);
	const single = await sample();
	assert(Math.abs(single.ratio - 1) < 0.001 && Math.abs(single.fromFirst - 30) <= 1);
	await list.evaluate((row) => {
		row.lastElementChild.remove();
		row.children[1].hidden = false;
	});
}

async function comparePortfolio(preview, classic) {
	const parent = preview.locator('#appearance-projects .sow-blog-layout-portfolio');
	const list = parent.locator('.sow-blog-posts');
	const cards = list.locator(':scope > article');
	const button = parent.locator('.sow-portfolio-filter-terms button').first();
	await preview.setViewportSize({ width: 1370, height: 850 });
	await list.scrollIntoViewIfNeeded();
	const first = cards.first();
	await first
		.locator('img')
		.first()
		.evaluate((image) => image.decode());
	assert.equal(await cards.count(), 4);
	assert.equal(await button.getAttribute('aria-pressed'), 'true');
	const ratio = () =>
		first.evaluate(
			(node) =>
				node.getBoundingClientRect().width /
				node.parentElement.getBoundingClientRect().width,
		);
	if (classic) {
		await preview.mouse.move(1, 1);
		const link = first.locator('.sow-entry-link-overlay');
		const content = first.locator('.sow-entry-content');
		assert.equal(await first.locator('a').count(), 1);
		assert.equal(await link.getAttribute('aria-label'), 'Trail North');
		assert.equal(await content.evaluate((node) => getComputedStyle(node).visibility), 'hidden');
		assert(Math.abs((await ratio()) - 0.3294) < 0.001);
		await link.focus();
		await content.waitFor({ state: 'visible' });
		await first.evaluate((node) =>
			Promise.all(
				node.getAnimations({ subtree: true }).map((animation) => animation.finished),
			),
		);
		const styles = await first.evaluate((node) => {
			const css = (key) => getComputedStyle(node.querySelector(key));
			const overlay = css('.sow-entry-overlay');
			return [
				overlay.borderTopWidth,
				overlay.borderColor,
				overlay.backgroundColor,
				css('.sow-entry-title').fontSize,
				css('.sow-entry-project-type').letterSpacing,
				css('.sow-entry-divider').marginBottom,
			];
		});
		assert.deepEqual(styles, [
			'2px',
			'rgb(41, 73, 58)',
			'rgba(255, 255, 255, 0.9)',
			'15px',
			'1px',
			'13px',
		]);
		const empty = cards.nth(1);
		assert.equal(await empty.evaluate((node) => node.offsetHeight), 0);
		await link.press('Tab');
		assert.equal(
			await empty.evaluate(
				(node) => node.contains(document.activeElement) && node.offsetHeight > 0,
			),
			true,
		);
		await button.focus();
	}
	const cliff = parent.locator('button[data-sow-term$="-trail-0"]');
	await cliff.focus();
	await cliff.press('Space');
	assert.equal(await cliff.getAttribute('aria-pressed'), 'true');
	assert.equal(await list.locator('article:not([hidden])').count(), 1);
	assert.equal(await cards.nth(1).getAttribute('hidden'), null);
	await button.click();
	assert.equal(await list.locator('article:not([hidden])').count(), 4);
	await preview.setViewportSize({ width: 390, height: 844 });
	assert(Math.abs((await ratio()) - (classic ? 0.3294 : 1)) < 0.001);
}

async function compareSplitPosts(preview, classic) {
	const alternate = preview.locator('#appearance-alternate article.sow-blog-entry').first();
	const offset = preview.locator('#appearance-offset article.sow-blog-entry').first();
	await preview.setViewportSize({ width: 1370, height: 810 });
	await alternate.scrollIntoViewIfNeeded();
	await alternate.locator('.sow-entry-thumbnail img').evaluate((img) => img.decode());
	const row = () =>
		alternate.evaluate((item) => {
			const image = item.querySelector('.sow-entry-thumbnail');
			const wrapper = item.querySelector('.sow-blog-content-wrapper');
			const bounds = wrapper.getBoundingClientRect();
			const thumb = image.getBoundingClientRect();
			return {
				width: item.clientWidth,
				image: thumb.width,
				copy: bounds.width,
				margin: getComputedStyle(item).marginBottom,
				gap: getComputedStyle(item.querySelector('.sow-entry-content')).marginTop,
				padding: getComputedStyle(wrapper).padding,
				stacked: bounds.top >= thumb.bottom - 1,
			};
		});
	const column = () =>
		offset.evaluate((item) => {
			const side = item.querySelector('.sow-blog-entry-offset');
			const avatar = side.querySelector('.avatar');
			const main = item.querySelector('.sow-blog-main');
			const bounds = side.getBoundingClientRect();
			return {
				width: item.clientWidth,
				side: bounds.width,
				avatar: avatar
					? [avatar.getAttribute('width'), getComputedStyle(avatar).width]
					: null,
				date: main.querySelector('.sow-posted-on')?.textContent.trim(),
				margin: getComputedStyle(side).marginBottom,
				labels: [...side.querySelectorAll('.sow-meta-text')].map((el) => el.innerText),
				stacked: main.getBoundingClientRect().top >= bounds.bottom - 1,
			};
		});
	const wide = await row();
	assert(!wide.stacked);
	if (classic) {
		assert.equal(wide.margin, '30px');
		assert.equal(wide.gap, '18px');
		assert.equal(wide.padding, '25px 30px 33px');
		assert(Math.abs(wide.copy - wide.image - 60) < 1);
		const side = await column();
		assert(Math.abs(side.side - side.width * 0.22) < 1);
		assert(!side.stacked);
		assert.deepEqual(side.labels.slice(0, 2), ['Written by', 'Posted in']);
		assert.match(side.date, /^Posted on /);
		if (side.avatar) assert.deepEqual(side.avatar, ['140', '70px']);
	}
	await preview.setViewportSize({ width: 390, height: 810 });
	const phone = await row();
	assert(phone.stacked);
	if (classic) {
		assert(Math.abs(phone.width - phone.image) < 1);
		assert(Math.abs(phone.width - phone.copy) < 1);
		const side = await column();
		assert(side.stacked && Math.abs(side.width - side.side) < 1);
		assert.equal(side.margin, '15px');
	}
}

async function compareFeatureSpacing(preview, classic) {
	const list = preview.locator('#appearance-stops .sow-features-list');
	const theme = await preview.addStyleTag({
		content: 'ul.sow-features-list > li { padding: 7px 5px 3px 11px }',
	});
	try {
		for (const width of [1024, 780, 779, 390]) {
			await preview.setViewportSize({ width, height: 820 });
			const padding = await list.locator(':scope > li').evaluateAll((items) =>
				items.map((item) => {
					const style = getComputedStyle(item);
					return [
						style.paddingTop,
						style.paddingRight,
						style.paddingBottom,
						style.paddingLeft,
					];
				}),
			);
			assert.equal(padding.length, 3);
			for (const [index, values] of padding.entries()) {
				if (classic) {
					assert.deepEqual(values, [
						'7px',
						width >= 780 && index === 1 ? '0px' : '5px',
						'3px',
						width >= 780 && index % 2 === 0 ? '0px' : '11px',
					]);
				} else {
					assert.deepEqual(values, Array(4).fill('0px'));
				}
			}
		}
	} finally {
		await theme.evaluate((node) => node.remove());
	}
}

async function compareFeatures(preview, classic) {
	await preview.setViewportSize({ width: 1280, height: 870 });
	const individual = async (narrow) => {
		const shapes = await preview.evaluate(() => {
			const boxes = (name) => {
				const host = document.getElementById('appearance-one-' + name);
				const rect = (selector) => host.querySelector(selector)?.getBoundingClientRect();
				const icon = rect('.sow-icon-container');
				const image = rect('img.sow-icon-image');
				const text = rect('.textwidget');
				const more = rect('.sow-more-text');
				const paragraph = rect('.sow-features-feature-text p');
				const row = rect('.sow-features-feature');
				return {
					width: Math.round(image.width),
					height: Math.round(image.height),
					below: Math.round(text.top - icon.bottom),
					above: Math.round(icon.top - more?.bottom),
					aboveMore: Math.round(more?.top - icon.bottom),
					side: Math.round(Math.abs(text.top - icon.top)),
					adjacent: Math.round(
						Math.abs(Math.max(icon.left - text.right, text.left - icon.right)),
					),
					iconFirst: icon.left < text.left,
					first: Math.round(paragraph?.top - icon.bottom),
					center: Math.round(image.x + image.width / 2 - row.x - row.width / 2),
					ordered: text.bottom <= more?.top + 1,
					reversed: more?.bottom <= text.top + 1,
					overflow: host.scrollWidth - host.clientWidth,
				};
			};
			return [boxes('stop'), boxes('side'), boxes('bottom'), boxes('column'), boxes('unset')];
		});
		const [solo, side, bottom, custom, unset] = shapes;
		assert.equal(unset.side, 0);
		assert.equal(unset.adjacent, 0);
		assert.equal(unset.iconFirst, narrow);
		assert.equal(solo.below, 10, 'A single top icon keeps the classic default spacing.');
		assert.equal(side.width, 84);
		assert.equal(side.height, 84);
		assert(side.overflow <= 1, 'The image fits within a narrow feature column.');
		assert.equal(custom.width, 48);
		assert.equal(custom.height, 48);
		if (narrow) {
			assert.equal(side.center, 10);
			assert.equal(custom.first, 15, 'The first paragraph contributes no extra mobile gap.');
			assert.equal(bottom.aboveMore, 13);
			assert(bottom.reversed, 'Pinned content follows the link and bottom icon on mobile.');
		} else {
			assert.equal(custom.side, 0);
			assert.equal(bottom.above, 13);
			assert(bottom.ordered, 'The pinned link belongs between the text and the bottom icon.');
		}
	};
	if (classic) await individual(false);
	const host = preview.locator('#appearance-stops .sow-features-list');
	const geometry = () =>
		host.evaluate((list) => {
			const rect = (element) => element.getBoundingClientRect();
			const feature = [...list.querySelectorAll('.sow-features-feature')];
			const icon = (index) => rect(feature[index].querySelector('.sow-icon-container'));
			const title = (index) =>
				rect(feature[index].querySelector('.sow-features-feature-title'));
			const content = rect(feature[0].querySelector('.sow-features-feature-text p'));
			return {
				count: feature.length,
				columns: feature.filter((item) => rect(item).top === rect(feature[0]).top).length,
				reserved: Math.round(rect(list).width - 2 * rect(feature[0]).width),
				centered:
					Math.abs(
						rect(feature[2]).left * 2 +
							rect(feature[2]).width -
							rect(list).left * 2 -
							rect(list).width,
					) < 1,
				after: Math.round(icon(1).left - title(1).right),
				before: Math.round(title(2).left - icon(2).right),
				iconGap: Math.round(title(0).top - icon(0).bottom),
				textGap: Math.round(content.top - title(0).bottom),
				stacked: icon(1).bottom <= title(1).top && icon(2).bottom <= title(2).top,
				visible: feature.every((item) => item.scrollWidth <= item.clientWidth + 1),
			};
		});
	const wide = await geometry();
	assert.equal(wide.count, 3);
	assert.equal(wide.columns, 2);
	assert.equal(wide.reserved, classic ? 46 : 23);
	assert(wide.centered);
	assert.equal(wide.after, 11);
	assert.equal(wide.before, 11);
	assert.equal(wide.iconGap, 11);
	assert.equal(wide.textGap, 7);
	assert.equal(await host.locator('a.sow-icon-container[title="Map of the trail"]').count(), 3);
	assert.equal(await host.locator('.sow-features-feature-title a').count(), 3);
	const linked = preview.locator('#appearance-linked');
	assert.equal(
		await linked.locator('a.sow-features-feature-linked-column[tabindex="-1"]').count(),
		3,
	);
	assert.equal(await linked.locator('.sow-more-text a').count(), 0);
	assert.equal(await linked.locator('.sow-features-feature-title a[target="_blank"]').count(), 3);
	await preview.setViewportSize({ width: 370, height: 830 });
	const mobile = await geometry();
	assert.equal(mobile.columns, 1);
	assert(mobile.visible);
	if (classic) {
		assert(mobile.stacked);
		await individual(true);
	}
}

async function compareRecent(preview, classic) {
	const rows = preview.locator('#appearance-journal .sow-recent-posts-item-inner');
	assert.equal(await rows.count(), 2);
	assert.equal(await rows.last().locator('.sow-recent-posts-thumbnail').count(), 0);
	for (const width of [1100, 635, 634, 390]) {
		await preview.setViewportSize({ width, height: 800 });
		const view = await rows.first().evaluate((row) => {
			const title = row.querySelector('.sow-recent-posts-title');
			const date = row.querySelector('.sow-recent-posts-date');
			const image = row.querySelector('.sow-recent-posts-thumbnail img');
			const text = title.getBoundingClientRect();
			const photo = image.getBoundingClientRect();
			return {
				display: getComputedStyle(row).display,
				color: getComputedStyle(title.querySelector('a')).color,
				titleHeight: getComputedStyle(title).lineHeight,
				dateHeight: getComputedStyle(date).lineHeight,
				gap: date.getBoundingClientRect().top - text.bottom,
				photoBorder: getComputedStyle(image).borderTopWidth,
				position:
					photo.left >= text.right
						? 'right'
						: photo.bottom <= text.top + 1
							? 'above'
							: 'other',
			};
		});
		assert.equal(view.color, 'rgb(36, 69, 102)');
		if (classic) {
			assert.equal(view.display, width >= 635 ? 'grid' : 'block');
			assert.equal(view.titleHeight, '14px');
			assert.equal(view.dateHeight, '12px');
			assert.equal(view.photoBorder, '2px');
			assert.equal(view.gap, 5);
			assert.equal(view.position, width >= 635 ? 'right' : 'above');
		} else assert.equal(view.display, 'flex');
	}
}

async function compareSocial(preview, classic) {
	const buttons = (suffix) =>
		preview.locator('#appearance-profiles' + suffix + ' .sow-social-media-button');
	await preview.setViewportSize({ width: 1200, height: 800 });
	assert.equal(
		await buttons('')
			.first()
			.evaluate((button) => getComputedStyle(button).display),
		classic ? 'inline' : 'inline-flex',
	);
	const metrics = async (button) =>
		button.evaluate((el) => {
			const style = getComputedStyle(el);
			return {
				content:
					(el.getBoundingClientRect().width - 2 * parseFloat(style.borderLeftWidth)) /
					parseFloat(style.fontSize),
				border: style.borderTopWidth,
				color: style.color,
				background: style.backgroundColor,
				gradient: style.backgroundImage,
				edge: style.borderTopColor,
				align: getComputedStyle(el.parentElement).textAlign,
			};
		});
	for (const theme of ['atom', 'flat', 'wire']) {
		await preview.mouse.move(0, 0);
		const group = buttons('-' + theme);
		const button = group.first();
		assert.equal(await group.count(), 2);
		const idle = await metrics(button);
		assert.equal(idle.align, 'left');
		if (classic) {
			assert.ok(Math.abs(idle.content - 2) < 0.01);
			assert.equal(idle.border, theme === 'wire' ? '2px' : '1px');
			assert.equal((await metrics(group.last())).border, theme === 'atom' ? '1px' : '0px');
			assert.equal(idle.color, theme === 'wire' ? 'rgb(24, 103, 130)' : 'rgb(254, 222, 170)');
			if (theme === 'atom') assert.match(idle.gradient, /rgb\(16, 69, 87\)/);
			if (theme === 'wire') assert.equal(idle.edge, 'rgb(102, 136, 34)');
		}
		await button.hover();
		await button.evaluate((el) =>
			Promise.all(el.getAnimations().map((effect) => effect.finished)),
		);
		const hot = await metrics(button);
		assert.equal(hot.color, 'rgb(242, 231, 221)');
		if (classic && theme === 'atom') {
			assert.match(hot.gradient, /rgb\(102, 41, 122\)/);
			assert.equal(hot.edge, 'rgb(93, 37, 111)');
		} else assert.equal(hot.background, 'rgb(128, 51, 153)');
	}
	await preview.setViewportSize({ width: 390, height: 800 });
	assert.equal((await metrics(buttons('-wire').first())).align, 'right');
}

async function compareAuthor(preview, classic) {
	const host = preview.locator('#appearance-byline .sow-author-box');
	assert.equal(await host.locator('.sow-author-box-avatar').count(), 0);
	assert.equal(await host.locator('.sow-author-box-author-all').count(), 1);
	for (const width of [1200, 390]) {
		await preview.setViewportSize({ width, height: 800 });
		const byline = await host.locator('h4.sow-author-box-title').evaluate((title) => {
			const wrapper = getComputedStyle(title.parentElement);
			return {
				flow: wrapper.display,
				margin: wrapper.marginBottom,
				height: getComputedStyle(title).lineHeight,
				color: getComputedStyle(title.querySelector('a')).color,
			};
		});
		assert.equal(byline.flow, 'flex');
		assert.equal(byline.margin, '7px');
		assert.equal(byline.color, 'rgb(107, 66, 46)');
		if (classic) assert.equal(byline.height, '19px');
	}
}

async function comparePanels(preview, classic) {
	await preview.setViewportSize({ width: 1190, height: 830 });
	const accordion = preview.locator('#appearance-questions .sow-accordion');
	const summary = accordion.locator('summary').first();
	const opened = () => accordion.locator('details[open]').count();
	for (const heading of await accordion.locator('summary').all()) {
		const title = await heading.locator('.sow-accordion-title').textContent();
		assert.equal(await heading.textContent(), title);
		assert.equal((await heading.innerText()).trim(), title.trim());
		assert.doesNotMatch(await heading.ariaSnapshot(), /[+−]/);
	}
	if (classic)
		assert.equal(
			await summary
				.locator('.sow-accordion-open-close-button[aria-hidden=true] [data-sow-icon]')
				.count(),
			2,
		);
	assert.equal(await opened(), classic ? 1 : 0);
	assert.equal(
		await summary.evaluate((node) => getComputedStyle(node).backgroundColor),
		classic ? 'rgba(0, 0, 0, 0)' : 'rgb(117, 117, 117)',
	);
	await summary.focus();
	await summary.press('Enter');
	assert.equal(await opened(), classic ? 0 : 1);
	if (classic) {
		await summary.press('Space');
		assert.equal(await opened(), 1);
		assert.equal(await summary.evaluate((node) => getComputedStyle(node).padding), '15px 30px');
	}
	const tabs = preview.locator('#appearance-routes .sow-tabs');
	const first = tabs.locator('[role=tab]').first();
	const layout = await tabs.evaluate((node) =>
		[
			'.sow-tabs-tab-container',
			'.sow-tabs-tab',
			'.sow-tabs-title',
			'.sow-tabs-panel-container',
			'.sow-tabs-panel',
			'.sow-tabs-panel-content',
		].map((selector) => {
			const style = getComputedStyle(node.querySelector(selector));
			return [
				style.padding,
				style.borderWidth,
				style.fontSize,
				style.borderTopColor,
				style.backgroundColor,
			];
		}),
	);
	const [list, tab, title, body, pane, text] = layout;
	assert.equal(body[1], classic ? '3px' : '0px');
	assert.equal(pane[1], classic ? '0px' : '3px');
	assert.equal(tab[3], classic ? 'rgb(34, 102, 119)' : 'rgb(221, 119, 68)');
	assert.equal((classic ? body : pane)[4], 'rgb(255, 221, 136)');
	if (classic) {
		assert.equal(list[0], '12px 10px 0px');
		assert.equal(tab[0], '16px 15px');
		assert.equal(title[2], '18px');
		assert.equal(pane[0], '30px 30px 30px 35px');
		assert.equal(text[2], '16px');
	}
	await first.focus();
	await first.press('ArrowRight');
	assert.equal(await first.getAttribute('aria-selected'), 'false');
	assert.equal(
		await tabs.locator('[role=tabpanel]:visible').innerText(),
		'Bring a bottle of water.',
	);
	await preview.setViewportSize({ width: 368, height: 740 });
	assert(await tabs.evaluate((node) => node.scrollWidth <= node.clientWidth + 1));
}

async function compareSlides(preview, classic) {
	const hero = preview.locator('#appearance-harbour .sow-slider-base');
	const slider = preview.locator('#appearance-slides .sow-slider-base');
	await slider.scrollIntoViewIfNeeded();
	for (const host of [slider, hero]) {
		assert.equal(await host.locator('.sow-slide-controls').textContent(), '');
		assert.equal(await host.getByRole('button', { name: 'Previous slide' }).count(), 1);
	}
	const images = slider.locator('.sow-slider-background-image, .sow-slider-foreground-image');
	// The browser may only schedule lazy requests after the next layout.
	await preview.waitForFunction(() => {
		const photos = document.querySelectorAll(
			'#appearance-slides .sow-slider-background-image, #appearance-slides .sow-slider-foreground-image',
		);
		return (
			photos.length === 2 &&
			[...photos].every((node) => node.complete && node.naturalWidth > 0)
		);
	});
	await images.evaluateAll((nodes) => Promise.all(nodes.map((node) => node.decode())));
	const button = hero.locator('.sowb-button');
	assert.deepEqual(
		await button.evaluate((node) => {
			const style = getComputedStyle(node);
			return [style.fontSize, style.padding, style.color];
		}),
		['16px', '8px 16px', 'rgb(255, 255, 255)'],
	);
	const h2 = hero.locator('h2').first();
	const headingPixels = await h2.evaluate((node) => parseFloat(getComputedStyle(node).fontSize));
	assert(Math.abs(headingPixels - (classic ? 27.2 : 32)) < 0.001);
	if (classic) {
		// Themes may style headings separately and reset the last paragraph
		// even when a row of buttons comes after it, as in Corp.
		const theme = await preview.addStyleTag({
			content: `
				.sow-slider-base h2 { font-family: monospace; font-weight: 600; font-style: italic }
				body:not(.single) .sow-slider-base p:last-of-type,
				body:not(.single) .sow-slider-base p:only-of-type { margin-bottom: 0 }
			`,
		});
		try {
			const typography = (node) => {
				const css = getComputedStyle(node);
				return [css.fontFamily, css.fontWeight, css.fontStyle];
			};
			assert.deepEqual(await h2.evaluate(typography), ['monospace', '600', 'italic']);
			const paragraph = hero.locator('.sow-slider-image-wrapper > p').first();
			const spacing = await paragraph.evaluate((node) => {
				const style = getComputedStyle(node);
				return {
					beforeButtons: node.nextElementSibling?.classList.contains('sow-hero-buttons'),
					margin: style.marginBottom,
					size: style.fontSize,
				};
			});
			assert.equal(spacing.beforeButtons, true);
			assert.equal(spacing.margin, spacing.size);
			const custom = preview.locator('#appearance-harbour-type .sow-slider-image-wrapper h2');
			const [family, weight] = await custom.evaluate(typography);
			assert.match(family, /Georgia/);
			assert.equal(weight, '400');
		} finally {
			await theme.evaluate((node) => node.remove());
		}
	}
	const prev = hero.getByRole('button', { name: 'Previous slide' });
	if (classic) {
		const box = await prev.boundingBox();
		assert.equal(box.height, 61);
		assert.equal(Math.round(box.width), 50);
		assert.equal(
			await prev.evaluate((node) => getComputedStyle(node).color),
			'rgb(220, 239, 232)',
		);
	}
	for (const width of [1370, 781, 780, 390]) {
		await preview.setViewportSize({ width, height: 900 });
		const small = width <= 780;
		for (const id of ['slides', 'harbour']) {
			await preview
				.locator(
					'#appearance-' + id + ' .sow-slider-base[data-small="' + Number(small) + '"]',
				)
				.waitFor();
		}
		assert.equal(Math.round((await hero.boundingBox()).height), small ? 318 : 340);
		if (!classic) continue;
		assert.equal(Math.round((await slider.boundingBox()).height), small ? 112 : 190);
		const wrapper = hero.locator('.sow-slider-image-wrapper').first();
		const style = await wrapper.evaluate((node) => {
			const computed = getComputedStyle(node);
			return [computed.paddingTop, computed.paddingLeft, computed.maxWidth];
		});
		assert.deepEqual(style, ['24px', small ? '7px' : '10px', '436px']);
		// A theme may resize content above the slider after the breakpoint.
		// Read the frame and both images in the same layout pass.
		const [frame, ...pictures] = await slider.evaluate((host) => {
			const images = host.querySelectorAll(
				'.sow-slider-background-image, .sow-slider-foreground-image',
			);
			return [host, ...images].map((node) => {
				const { y, width, height } = node.getBoundingClientRect();
				return { y, width, height };
			});
		});
		for (const [index, size] of [
			[0, small ? 112 : 190],
			// The 80px WordPress logo can grow as a background only.
			[1, 80],
		]) {
			const rect = pictures[index];
			assert.equal(Math.round(rect.height), size);
			assert.equal(Math.round(rect.width), size);
			assert(Math.abs(rect.y + rect.height / 2 - frame.y - frame.height / 2) < 1);
		}
	}
}

async function comparePostCarousel(preview, classic) {
	await preview.setViewportSize({ width: 1470, height: 860 });
	const card = preview.locator('#appearance-route');
	const host = card.locator('.sow-carousel-container');
	const step = card.locator('.sow-carousel-next');
	const back = card.locator('.sow-carousel-previous');
	const strip = card.locator('.sow-carousel-items');
	const untitled = preview.locator('#appearance-untitled-route .sow-carousel-container');
	const reserved = () =>
		untitled.evaluate(
			(el) => el.clientWidth - el.querySelector('.sow-carousel-wrapper').clientWidth,
		);
	await step.waitFor();
	await card.evaluate((el) => {
		el.style.maxWidth = '610px';
	});
	await preview.waitForFunction(() => {
		const el = document.querySelector('#appearance-route .sow-carousel-container');
		return getComputedStyle(el).getPropertyValue('--sow-visible').trim() === '2';
	});
	assert.equal(await back.isDisabled(), true);
	assert.equal(
		await step.evaluate((el) => getComputedStyle(el).backgroundColor),
		'rgb(23, 53, 67)',
	);
	const arrow = await step.boundingBox();
	const bounds = await strip.boundingBox();
	const title = await card.locator('.sow-carousel-title').boundingBox();
	assert.equal(arrow.width, classic ? 18 : 36);
	if (classic) {
		assert(arrow.y + arrow.height <= bounds.y + 1);
		assert(Math.abs(arrow.y + arrow.height / 2 - title.y - title.height / 2) <= 4);
		const thumbnails = await card
			.locator('.sow-carousel-thumbnail')
			.evaluateAll((els) => els.map((el) => [el.childElementCount, el.offsetHeight]));
		assert.deepEqual(thumbnails.slice(0, 2), [
			[1, 164],
			[1, 164],
		]);
		const placeholder = card.locator('.sow-carousel-default-thumbnail').first();
		const empty = await placeholder.evaluate((link) => {
			const title = link
				.closest('.sow-carousel-item')
				.querySelector('.sow-carousel-item-title a');
			return {
				url: link.href === title.href,
				accessible: link.getAttribute('aria-labelledby') === title.id,
				tab: link.tabIndex,
				picture: getComputedStyle(link).backgroundImage.includes('linear-gradient'),
				overlay: link.querySelector(':scope > span.overlay')?.offsetHeight,
			};
		});
		assert.deepEqual(empty, {
			url: true,
			accessible: true,
			tab: -1,
			picture: true,
			overlay: 164,
		});
		const details = await host
			.locator('.sow-carousel-item-title a')
			.first()
			.evaluate((el) => {
				const css = getComputedStyle(el);
				return [css.fontSize, css.color, css.textDecorationLine];
			});
		assert.deepEqual(details, ['15px', 'rgb(71, 71, 71)', 'none']);
	} else {
		assert(arrow.y >= bounds.y + bounds.height - 1);
	}
	assert.equal(await reserved(), classic ? 40 : 0);
	await step.click();
	await card.locator('.sow-carousel-item:first-child.sow-current').waitFor({ state: 'hidden' });
	assert.equal(await back.isEnabled(), true);
	await back.click();
	await card.locator('.sow-carousel-item:first-child.sow-current').waitFor();
	// The old stylesheet used the site-wide portrait limit of 1025px.
	// The instance's own 780px starts controlling navigation in Modern.
	for (const width of [1025, 900, 780, 480, 479]) {
		await preview.setViewportSize({ width, height: 860 });
		const visible = classic ? width < 480 : width > 780 || width <= 480;
		await step.waitFor({ state: visible ? 'visible' : 'hidden' });
		assert.equal(await reserved(), classic && visible ? 40 : 0);
	}

	await preview.setViewportSize({ width: 390, height: 820 });
	const paged = (kind) =>
		preview.locator('#appearance-route-' + kind + ' .sow-carousel-container');
	const stories = paged('paged');
	const links = stories.locator('.sow-carousel-item-title a');
	// North supplies its own heading weight. The old base template sets
	// 500 only when it has a matching tag for the item heading.
	const typography = await preview.addStyleTag({
		content: '.sow-post-carousel-base .sow-carousel-item-title { font-weight: 300 }',
	});
	try {
		const weight = (inside) =>
			inside
				.locator('.sow-carousel-item-title')
				.first()
				.evaluate((node) => getComputedStyle(node).fontWeight);
		assert.equal(await weight(host), classic ? '500' : '300');
		assert.equal(await weight(stories), '300');
	} finally {
		await typography.evaluate((node) => node.remove());
	}
	const more = stories.locator('.sow-carousel-more');
	await stories.scrollIntoViewIfNeeded();
	await stories.waitFor();
	assert.equal(await stories.locator('.sow-carousel-next:visible').count(), 0);
	assert.equal(await links.count(), 2);
	assert.equal(await more.isVisible(), !classic);

	// Keep focus on the real destination, including the next server batch.
	const selected = (n) =>
		stories.locator('.sow-carousel-item:nth-child(' + n + ') .sow-carousel-item-title a:focus');
	await stories.locator('.sow-carousel-thumbnail a').first().focus();
	await preview.keyboard.press('ArrowRight');
	await selected(2).waitFor();
	await more.waitFor();
	await preview.keyboard.press('ArrowLeft');
	await selected(1).waitFor();
	assert.equal(await more.isVisible(), !classic);
	await preview.keyboard.press('ArrowRight');
	await preview.keyboard.press('ArrowRight');
	await selected(3).waitFor();
	assert.deepEqual(await links.allTextContents(), [
		'Trail North',
		'Trail East',
		'Trail West',
		'Trail South',
	]);
	if (classic) {
		const ids = await preview
			.locator('.sow-carousel-item-title a[id^="sow-carousel-id-"]')
			.evaluateAll((titles) =>
				titles.map((title) => {
					const item = title.closest('.sow-carousel-item');
					const image = item.querySelector('.sow-carousel-thumbnail a');
					if (!image || image.getAttribute('aria-labelledby') !== title.id) return null;
					return title.id;
				}),
			);
		assert.ok(
			ids.length >= 12 && !ids.includes(null),
			'Both batches reference their own titles.',
		);
		assert.equal(new Set(ids).size, ids.length, 'Loading a second copy does not repeat IDs.');
	}
	assert.equal(await more.isVisible(), false);
	assert.equal(
		await links.first().evaluate((link) => link.closest('.sow-carousel-item').inert),
		true,
	);

	// A horizontal swipe can reach an otherwise hidden batch without pressing
	// a button. Modern retains its explicit load action.
	const scrolled = paged('scroll');
	const track = scrolled.locator('.sow-carousel-items');
	await track.scrollIntoViewIfNeeded();
	const fetchPage = scrolled.locator('.sow-carousel-more');
	assert.equal(await fetchPage.isVisible(), !classic);
	if (classic) {
		await track.evaluate((el) => {
			el.scrollLeft = el.scrollWidth;
		});
	} else {
		await fetchPage.focus();
		await preview.keyboard.press('Enter');
		await scrolled
			.locator('.sow-carousel-item:nth-child(3) .sow-carousel-item-title a:focus')
			.waitFor();
	}
	await scrolled.locator('.sow-carousel-item:nth-child(4)').waitFor({ state: 'attached' });
	assert.equal(await fetchPage.isVisible(), false);
	assert.equal(await scrolled.locator('.sow-carousel-item').count(), 4);
}

async function compareCarousel(preview, classic) {
	const host = preview.locator('#appearance-pages .sow-carousel-container');
	assert.equal(await host.locator('.sow-slide-controls').textContent(), '');
	const dots = host.locator('.sow-carousel-dots button:visible');
	const targets = async () =>
		dots.evaluateAll((nodes) => nodes.map((node) => Number(node.dataset.goto)));
	const selected = () =>
		host.locator('.sow-carousel-dots [aria-current=true]:visible').getAttribute('data-goto');
	await host.scrollIntoViewIfNeeded();
	await dots.nth(4).waitFor({ state: 'visible' });
	assert.deepEqual(await targets(), [0, 1, 2, 3, 4]);
	await dots.nth(1).click();
	assert.equal(await selected(), '1');
	await preview.setViewportSize({ width: 1470, height: 860 });
	await dots.nth(3).waitFor({ state: 'hidden' });
	assert.deepEqual(await targets(), [0, 2, 3]);
	assert.equal(await selected(), '0');
	await dots.last().click();
	assert.equal(await selected(), '3');
	await host.locator('[data-action=prev]').click();
	assert.equal(await selected(), '2');
	assert.equal(await dots.nth(1).getAttribute('aria-label'), 'Show slide 3');

	const sequence = preview.locator('#appearance-sequence .sow-carousel-container');
	const track = sequence.locator('.sow-carousel-items');
	const positions = sequence.locator('.sow-carousel-dots button:visible');
	const arrow = sequence.locator('.sow-carousel-previous');
	const pair = sequence.locator('.sow-carousel-item.sow-current');
	await sequence.scrollIntoViewIfNeeded();
	assert.equal(await positions.count(), classic ? 5 : 4);
	assert.equal((await arrow.boundingBox()).width, classic ? 34 : 36);
	const dimensions = await sequence.evaluate((el) => {
		const strip = el.querySelector('.sow-carousel-items');
		const card = strip.querySelector('.sow-carousel-item');
		const header = card.querySelector('.sow-carousel-item-title');
		return {
			reserve: Math.round(
				el.getBoundingClientRect().width - strip.getBoundingClientRect().width,
			),
			gap:
				Math.ceil(strip.getBoundingClientRect().width / 2) -
				card.getBoundingClientRect().width,
			size: getComputedStyle(card.querySelector('.sow-carousel-content')).fontSize,
			inherited: getComputedStyle(strip).fontSize,
			color: getComputedStyle(card.querySelector('.sow-carousel-content')).color,
			heading: getComputedStyle(header).fontSize,
			margin: getComputedStyle(header).marginBottom,
		};
	});
	assert.equal(dimensions.reserve, classic ? 112 : 124);
	assert.equal(dimensions.size, classic ? dimensions.inherited : '23px');
	assert.equal(dimensions.color, 'rgb(117, 51, 37)');
	assert.equal(dimensions.heading, '19px');
	assert.equal(dimensions.margin, '11px');
	if (!classic) return;
	assert.equal(dimensions.gap, 22);
	const short = (await track.boundingBox()).height;
	await positions.nth(1).click();
	const heights = await pair.evaluateAll((els) => els.map((el) => el.offsetHeight));
	assert.equal(heights.length, 2);
	assert.equal(heights[0], heights[1]);
	assert((await track.boundingBox()).height > short);
	await positions.last().click();
	assert.equal(await sequence.locator('.sow-carousel-item').count(), 5);
	const shown = () =>
		pair.evaluateAll((els) =>
			els
				.sort((a, b) => a.getBoundingClientRect().x - b.getBoundingClientRect().x)
				.map((el) => el.querySelector('h5').textContent),
		);
	assert.deepEqual(await shown(), ['Beach 5', 'Beach 1']);
	assert(Math.abs((await track.boundingBox()).height - short) < 1);
	await sequence.locator('.sow-carousel-next').click();
	assert.deepEqual(await shown(), ['Beach 1', 'Beach 2']);
	await arrow.click();
	assert.deepEqual(await shown(), ['Beach 5', 'Beach 1']);
	// At the same width, orientation determines whether the old landscape
	// setting is used. Controls and the original item nodes must survive.
	for (const [height, visible] of [
		[670, 3],
		[1100, 2],
	]) {
		await preview.setViewportSize({ width: 900, height });
		await preview.waitForFunction(
			(n) => document.querySelectorAll('#appearance-sequence .sow-current').length === n,
			visible,
		);
		assert.equal(await positions.count(), 5);
		assert.equal(await sequence.locator('.sow-carousel-item').count(), 5);
	}
	await preview.setViewportSize({ width: 1470, height: 860 });
}

async function compareMasonry(preview, classic) {
	const base = preview.locator('#appearance-masonry');
	const grid = base.locator('.sow-masonry-grid');
	const first = grid.locator('.sow-masonry-grid-item').first();
	const height = async (el) => (await el.boundingBox()).height;
	await preview.setViewportSize({ width: 1200, height: 860 });
	await base.scrollIntoViewIfNeeded();
	await grid
		.locator('img')
		.evaluateAll((images) => Promise.all(images.map((image) => image.decode())));
	await base.locator('.sow-masonry-grid[aria-busy]').waitFor({ state: 'hidden' });
	assert.equal(await grid.evaluate((el) => getComputedStyle(el).direction), 'rtl');
	assert.equal(await first.locator('a .image-title').count(), classic ? 1 : 0);
	if (classic) {
		const tile = await first.boundingBox();
		assert(Math.abs(tile.width - tile.height) < 1);
		assert.equal(await height(first.locator('.image-title')), 28);
		assert(Math.abs((await height(first.locator('img'))) - tile.height + 28) < 1);
	}
	for (const [width, mode, expected] of [
		[780, 'tablet', 191],
		[390, 'mobile', classic ? 80 : 165],
	]) {
		await preview.setViewportSize({ width, height: 860 });
		await base.locator('.sow-masonry-grid[data-size="' + mode + '"]').waitFor();
		assert.equal(await height(first), expected);
	}
	const sparse = preview.locator('#appearance-masonry-sparse .sow-masonry-grid');
	assert.equal(await sparse.getAttribute('data-size'), classic ? 'desktop' : 'mobile');
	const columns = await sparse.evaluate(
		(el) => getComputedStyle(el).gridTemplateColumns.split(' ').length,
	);
	assert.equal(columns, classic ? 3 : 1);
	// Hold a real image request while a new grid is mounted, then fail its
	// decode. Grid content must remain visible and the spinner must leave.
	const pattern = '**/sowb-delayed-masonry.png';
	let release;
	const held = new Promise((resolve) => {
		release = resolve;
	});
	await preview.route(pattern, async (route) => {
		await held;
		await route.fulfill({ contentType: 'image/png', body: 'Incomplete image' });
	});
	try {
		await base.evaluate((original) => {
			const copy = original.cloneNode(true);
			copy.id = 'appearance-masonry-pending';
			const grid = copy.querySelector('.sow-masonry-grid');
			grid.replaceChildren(grid.firstElementChild);
			const img = grid.querySelector('img');
			img.removeAttribute('srcset');
			img.loading = 'eager';
			img.src = '/sowb-delayed-masonry.png';
			original.after(copy);
		});
		const copy = preview.locator('#appearance-masonry-pending');
		const loader = copy.locator('.sow-masonry-grid-preloader');
		await loader.waitFor();
		assert.equal(await loader.evaluate((el) => getComputedStyle(el).color), 'rgb(137, 67, 41)');
		assert.equal(
			await height(loader),
			Math.min(105, await height(copy.locator('.sow-masonry-grid'))),
		);
		assert.equal(await copy.locator('[aria-busy=true]').count(), 1);
		assert(await copy.getByText('Estuary', { exact: true }).isVisible());
		release();
		await loader.waitFor({ state: 'hidden', timeout: 4000 });
		assert.equal(await copy.locator('[aria-busy=true]').count(), 0);
		await copy.evaluate((el) => el.remove());
	} finally {
		release();
		await preview.unroute(pattern);
	}
}

/** Observe repeated breakpoint crossings, including a fixed-width theme. */
export async function compareResize(preview, url, mode) {
	await preview.goto(url);
	await preview.evaluate(() => document.fonts.ready);
	const classic = mode === 'legacy';
	await compareFigures(preview, classic);
	await compareTestimonials(preview, classic);
	await compareSlides(preview, classic);
	await compareCarousel(preview, classic);
	await comparePostCarousel(preview, classic);
	await compareFeatureSpacing(preview, classic);
}

export async function compareAppearance(preview, url, mode) {
	const initial = preview.viewportSize();
	try {
		await preview.goto(url);
		await preview.evaluate(() => document.fonts.ready);
		await compareTaxonomy(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await compareTestimonials(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await comparePrices(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await compareContact(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await compareButtons(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await compareText(preview, mode === 'legacy');
		await preview.setViewportSize(initial);
		await compareImages(preview, mode === 'legacy');
		await compareMasonry(preview, mode === 'legacy');
		await compareCall(preview, mode === 'legacy');
		await comparePostCarousel(preview, mode === 'legacy');
		await compareCarousel(preview, mode === 'legacy');
		await comparePageLinks(preview, mode === 'legacy');
		await compareGrid(preview, mode === 'legacy');
		await compareWaterfall(preview, mode === 'legacy');
		await comparePortfolio(preview, mode === 'legacy');
		await compareSplitPosts(preview, mode === 'legacy');
		await comparePanels(preview, mode === 'legacy');
		await compareFeatures(preview, mode === 'legacy');
		await compareFeatureSpacing(preview, mode === 'legacy');
		await compareAuthor(preview, mode === 'legacy');
		await compareSocial(preview, mode === 'legacy');
		await compareRecent(preview, mode === 'legacy');
		await compareSlides(preview, mode === 'legacy');
	} finally {
		await preview.setViewportSize(initial);
	}
}
