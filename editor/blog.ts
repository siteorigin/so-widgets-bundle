/**
 * Place the next article on the shortest stack, keeping document order
 * for readers and keyboard navigation. CSS sets each card's width. Read
 * its fractional dimensions before rounding the visible offsets.
 */
export function stackCards(width: number, step: number, advances: number[]) {
	const count = Math.max(1, Math.min(advances.length, Math.floor((width + 0.5) / step)));
	const heights = Array<number>(count).fill(0);
	const positions = advances.map((advance) => {
		const index = heights.indexOf(Math.min(...heights));
		const position = { x: Math.floor(index * step), y: Math.floor(heights[index]) };
		heights[index] += advance;
		return position;
	});
	return { positions, height: Math.max(...heights) };
}

export function waterfall(host: HTMLElement, signal: AbortSignal) {
	const view = host.ownerDocument.defaultView;
	if (!view?.ResizeObserver) return;
	let frame = 0;
	const cards = new Set<HTMLElement>();
	const release = (node: HTMLElement) => {
		node.style.removeProperty('--sow-stack-x');
		node.style.removeProperty('--sow-stack-y');
	};
	const clear = () => {
		delete host.dataset.sowWaterfall;
		host.style.removeProperty('--sow-stack-height');
		cards.forEach(release);
	};
	const layout = () => {
		frame = 0;
		const style = view.getComputedStyle(host);
		// A transformed preview iframe can report a scaled bounding rectangle.
		// Computed dimensions use the same units as the offsets we are writing.
		const width = parseFloat(style.width);
		// Theme templates can add unrelated nodes. Let them keep normal flow.
		if (!width || cards.size !== host.children.length || style.display !== 'flex') {
			clear();
			return;
		}
		const items = [];
		for (const node of cards) {
			const item = view.getComputedStyle(node);
			const width = parseFloat(item.width);
			const height = parseFloat(item.height);
			if (!width || item.display === 'none' || !Number.isFinite(height)) continue;
			const gap = parseFloat(item.marginBottom) || 0;
			items.push({ node, width, advance: height + gap });
		}
		if (!items.length) {
			clear();
			return;
		}
		const { positions, height } = stackCards(
			width,
			items[0].width,
			items.map((item) => item.advance),
		);
		items.forEach(({ node }, index) => {
			node.style.setProperty('--sow-stack-x', positions[index].x + 'px');
			node.style.setProperty('--sow-stack-y', positions[index].y + 'px');
		});
		host.style.setProperty('--sow-stack-height', height + 'px');
		host.dataset.sowWaterfall = '';
	};
	const queue = () => {
		if (!signal.aborted && !frame) frame = view.requestAnimationFrame(layout);
	};
	// Image decoding, font changes, category filtering and hidden tabs
	// all change the observed boxes without necessarily resizing a window.
	const resize = new view.ResizeObserver(queue);
	const observe = () => {
		for (const node of cards) {
			resize.unobserve(node);
			if (node.parentElement !== host) release(node);
		}
		cards.clear();
		for (const node of host.querySelectorAll<HTMLElement>(
			':scope > article.sow-masonry-item',
		)) {
			cards.add(node);
			resize.observe(node);
		}
		queue();
	};
	const changes = new view.MutationObserver(observe);
	changes.observe(host, { childList: true });
	resize.observe(host);
	observe();
	signal.addEventListener(
		'abort',
		() => {
			view.cancelAnimationFrame(frame);
			resize.disconnect();
			changes.disconnect();
			clear();
		},
		{ once: true },
	);
}
