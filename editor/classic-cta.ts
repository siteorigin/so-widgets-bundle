/**
 * The 1.x layout moved only the button when the copy was taller. Its offset
 * stayed on wrapped lines and centered layouts. Observe both content boxes to
 * respect font changes and late renders without polling or measuring on scroll.
 */
if (typeof ResizeObserver === 'function') {
	const selector = '.sow-cta-classic > .sow-cta-wrapper';
	const observer = new ResizeObserver((entries) => {
		const wrappers = new Set(entries.map(({ target }) => target.parentElement));
		for (const wrapper of wrappers) {
			if (!wrapper?.matches(selector)) continue;
			const text = wrapper.querySelector(':scope > .sow-cta-text');
			const button = wrapper.querySelector(':scope > .so-widget-sow-button');
			if (!text || !button) continue;
			const difference =
				text.getBoundingClientRect().height - button.getBoundingClientRect().height;
			wrapper.style.setProperty('--sow-cta-offset', Math.max(0, difference / 2) + 'px');
		}
	});
	const scan = (root: Element) => {
		if (root.matches(selector)) for (const item of root.children) observer.observe(item);
		for (const wrapper of root.querySelectorAll(selector))
			for (const item of wrapper.children) observer.observe(item);
	};
	scan(document.documentElement);
	new MutationObserver((records) => {
		for (const record of records) {
			for (const node of record.addedNodes) if (node instanceof Element) scan(node);
		}
	}).observe(document.body, { childList: true, subtree: true });
}
