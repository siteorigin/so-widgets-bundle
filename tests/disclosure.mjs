import assert from 'node:assert/strict';

/** Use the public controller on dynamically inserted widgets in an already loaded article. */
export async function disclosureChecks(page) {
	const results = await page.evaluate(async () => {
		const wrapper = document.createElement('div');
		wrapper.style.cssText = 'padding:180vh 0;width:200vw;overflow-anchor:none;clear:both';
		wrapper.innerHTML = `
			<div class="sow-tabs" data-scroll="1" data-scroll-offset="122">
				<div class="sow-tabs-tab-container">
					<button type="button" class="sow-tabs-tab">First trail</button>
					<button type="button" class="sow-tabs-tab">Next trail</button>
				</div>
				<div class="sow-tabs-panel-container">
					<div class="sow-tabs-panel">North</div><div class="sow-tabs-panel">South</div>
				</div>
			</div>
			<div class="sow-accordion" data-scroll="0" data-scroll-offset="0">
				<details><summary>Open trail</summary><p>Visitor information</p></details>
			</div>`;
		const [first, next] = wrapper.querySelectorAll('button');
		const tabs = wrapper.querySelector('.sow-tabs');
		const accordion = wrapper.querySelector('.sow-accordion');
		const details = wrapper.querySelector('details');
		const summary = wrapper.querySelector('summary');
		let ready = false;
		accordion.addEventListener(
			'sowb:ready',
			() => {
				ready = true;
			},
			{ once: true },
		);
		const tick = () =>
			new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
		const position = (node) => Math.round(node.getBoundingClientRect().top);
		const move = (node, y) =>
			window.scrollTo({
				top: window.scrollY + node.getBoundingClientRect().top - y,
				left: 45,
				behavior: 'instant',
			});
		const before = { left: window.scrollX, top: window.scrollY, behavior: 'instant' };
		document.body.append(wrapper);
		try {
			await tick();
			if (!ready) throw Error('The inserted disclosure did not initialize.');
			move(first, 240);
			const initialX = window.scrollX;
			first.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
			await tick();
			const focus =
				document.activeElement === next && next.getAttribute('aria-selected') === 'true';
			const visible = position(first);
			move(first, -30);
			tabs.dataset.scroll = '0';
			first.click();
			await tick();
			const disabled = position(first);
			tabs.dataset.scroll = '1';
			next.click();
			await tick();
			const offset = position(next);
			move(first, 300);
			tabs.dataset.alwaysScroll = '1';
			first.click();
			await tick();
			const forced = position(first);
			const sameX = window.scrollX === initialX;
			move(details, -35);
			summary.click();
			await tick();
			const closedOffset = position(details);
			details.open = false;
			accordion.dataset.scroll = '1';
			summary.click();
			await tick();
			return {
				focus,
				visible,
				disabled,
				offset,
				forced,
				sameX,
				closedOffset,
				zero: position(details),
			};
		} finally {
			wrapper.remove();
			window.scrollTo(before);
		}
	});
	assert(results.focus, 'The next tab is focused and active.');
	assert(results.sameX, 'Delayed tab updates preserve the horizontal position.');
	for (const [name, target] of Object.entries({
		visible: 240,
		disabled: -30,
		offset: 122,
		forced: 122,
		closedOffset: -35,
		zero: 0,
	})) {
		assert(
			Math.abs(results[name] - target) <= 1,
			name + ' is ' + results[name] + ', expected ' + target,
		);
	}
	const path = '**/sowb-accordion-frame.html';
	let requests = 0;
	const respond = (route) => {
		requests++;
		return route.fulfill({ contentType: 'text/html', body: '<p>Water level</p>' });
	};
	await page.route(path, respond);
	const inserted = await page.evaluateHandle(() => {
		const panel = document.createElement('div');
		panel.className = 'sow-accordion';
		panel.dataset.scroll = '0';
		panel.style.cssText = 'position:fixed;top:40vh;left:20vw;background:white;z-index:200000';
		panel.innerHTML =
			'<details><summary>Water stations</summary><iframe title="Visitor map" loading="lazy" src="/sowb-accordion-frame.html"></iframe></details>';
		document.body.append(panel);
		return panel;
	});
	try {
		const header = page.locator('summary').filter({ hasText: 'Water stations' });
		await header.hover();
		assert.equal(requests, 0, 'A closed details panel makes no frame request.');
		await header.click();
		await page.frameLocator('iframe[title="Visitor map"]').getByText('Water level').waitFor();
		await header.click();
		await header.click();
		assert.equal(requests, 1, 'Reopening the same panel retains the loaded frame.');
	} finally {
		await inserted.evaluate((panel) => panel.remove());
		await inserted.dispose();
		await page.unroute(path, respond);
	}
	console.log(
		'Verified scrolling preferences, keyboard focus and per-widget offsets without moving horizontally.',
	);
}
