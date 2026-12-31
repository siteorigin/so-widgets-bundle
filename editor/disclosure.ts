import { panelIndex } from './panel-anchor.ts';

function anchor() {
	try {
		return decodeURIComponent(location.hash.substring(1));
	} catch {
		return '';
	}
}
/** Keep author choices for tab changes separate from navigation to an explicit fragment. */
function reveal(host: HTMLElement, node: HTMLElement, navigation = false) {
	if (!node.isConnected || (!navigation && host.dataset.scroll === '0')) return;
	const offset = Number(host.dataset.scrollOffset ?? 90);
	const inset = Number.isFinite(offset) ? Math.max(0, Math.min(offset, innerHeight * 0.8)) : 90;
	const rect = node.getBoundingClientRect();
	// Avoid scrolling the whole document to an already visible choice. In
	// particular horizontal keyboard navigation must not move a wide page.
	if (
		!navigation &&
		host.dataset.alwaysScroll !== '1' &&
		rect.top >= 0 &&
		rect.top <= innerHeight * 0.85
	)
		return;
	const top = Math.max(0, window.scrollY + rect.top - inset);
	window.scrollTo({ top, behavior: 'instant' });
}
export function tabs(host: HTMLElement, signal: AbortSignal) {
	const items = Array.from(
		host.querySelectorAll<HTMLButtonElement>(
			':scope > .sow-tabs-tab-container > .sow-tabs-tab',
		),
	);
	const panes = Array.from(
		host.querySelectorAll<HTMLElement>(':scope > .sow-tabs-panel-container > .sow-tabs-panel'),
	);
	if (!panes.length || panes.length !== items.length) return;
	const rtl = getComputedStyle(host).direction === 'rtl';
	const activate = (index: number, focus = false) => {
		const selected = items[index];
		items.forEach((item, n) => {
			const on = n === index;
			item.tabIndex = on ? 0 : -1;
			item.setAttribute('aria-selected', String(on));
			item.classList.toggle('sow-tabs-tab-selected', on);
			panes[n].hidden = !on;
		});
		if (focus) {
			selected.focus({ preventScroll: true });
			reveal(host, selected);
		}
		selected.dispatchEvent(new CustomEvent('sowb:tab', { bubbles: true, detail: { index } }));
	};
	const navigate = () => {
		const fragment = anchor();
		if (!fragment) return false;
		const exact = items.findIndex(
			(item, n) => item.id === fragment || panes[n].id === fragment,
		);
		const index =
			exact >= 0
				? exact
				: panelIndex(
						location.hash,
						items.map((item) => item.dataset.anchorId || ''),
					);
		if (index >= 0) {
			activate(index);
			reveal(host, items[index], true);
			return true;
		}
		return false;
	};
	items.forEach((item, index) => {
		item.addEventListener('click', () => activate(index, true), { signal });
		item.addEventListener(
			'keydown',
			(event) => {
				let next = index;
				switch (event.key) {
					case 'ArrowRight':
						next += rtl ? -1 : 1;
						break;
					case 'ArrowLeft':
						next += rtl ? 1 : -1;
						break;
					case 'Home':
						next = 0;
						break;
					case 'End':
						next = items.length - 1;
						break;
					default:
						return;
				}
				event.preventDefault();
				activate((next + items.length) % items.length, true);
			},
			{ signal },
		);
	});
	if (!navigate())
		activate(
			Math.max(
				0,
				items.findIndex((item) => item.getAttribute('aria-selected') === 'true'),
			),
		);
	window.addEventListener('hashchange', navigate, { signal });
}
export function accordion(host: HTMLElement, signal: AbortSignal) {
	const panels = Array.from(host.querySelectorAll<HTMLDetailsElement>(':scope > details'));
	// Earlier Premium supplies these flags on the outer widget. Newer wrappers
	// coordinate their own open panels and may contain a nested accordion.
	const data = host.parentElement?.matches('.so-widget-sow-accordion')
		? host.parentElement.dataset
		: {};
	const limit = Number(data.maxOpenPanels);
	if (Number.isInteger(limit) && limit > 0) {
		const opened: HTMLDetailsElement[] = [];
		const remember = (panel: HTMLDetailsElement) => {
			const previous = opened.indexOf(panel);
			if (previous >= 0) opened.splice(previous, 1);
			if (panel.open) opened.push(panel);
			while (opened.length > limit) {
				const first = opened.shift();
				if (first) first.open = false;
			}
		};
		panels.forEach((panel) => {
			remember(panel);
			panel.addEventListener('toggle', () => remember(panel), { signal });
		});
	}
	const initial = panels[Number(data.initialScrollPanel) - 1];
	if (initial && !anchor()) {
		initial.open = true;
		requestAnimationFrame(() => reveal(host, initial, true));
	}
	const navigate = () => {
		const fragment = anchor();
		if (!fragment) return;
		const target =
			panels.find((panel) => panel.id === fragment) ??
			panels[
				panelIndex(
					location.hash,
					panels.map((panel) => panel.dataset.anchorId || ''),
					true,
				)
			];
		if (target) {
			target.open = true;
			reveal(host, target, true);
		}
	};
	panels.forEach((panel) => {
		panel.querySelector('summary')?.addEventListener(
			'click',
			() => {
				if (!panel.open && host.dataset.scroll !== '0')
					requestAnimationFrame(() => {
						if (panel.open && !signal.aborted) reveal(host, panel);
					});
			},
			{ signal },
		);
	});
	navigate();
	window.addEventListener('hashchange', navigate, { signal });
}
export function fitText(host: HTMLElement, signal: AbortSignal) {
	const view = host.ownerDocument.defaultView;
	if (!view?.ResizeObserver || signal.aborted) return;
	const compressor = Number(host.dataset.fitTextCompressor) || 0.85;
	const headings = host.querySelectorAll<HTMLElement>(
		'.sow-headline,.sow-sub-headline,.sow-slider-image-wrapper :is(h1,h2,h3,h4,h5,h6)',
	);
	if (!headings.length) return;
	let frame: number | undefined;
	const calculate = () => {
		frame = undefined;
		if (signal.aborted || !host.isConnected) return;
		headings.forEach((item) => {
			const baseline = item.dataset.sowFontSize ?? item.style.fontSize;
			item.dataset.sowFontSize = baseline;
			item.style.fontSize = baseline;
			const style = view.getComputedStyle(item);
			const max = parseFloat(style.fontSize);
			// Legacy FitText sized percentage-width slides to the fractional pixel.
			const width = item.closest('.sow-slider-classic')
				? parseFloat(style.width) || item.clientWidth
				: item.clientWidth;
			const limit = width / (compressor * 10);
			if (limit > 0 && max > limit) item.style.fontSize = Math.max(12, limit) + 'px';
		});
	};
	// Changing a heading's size also resizes the observed slider. Let the
	// browser finish notifying parent rows before measuring the new width.
	const observer = new view.ResizeObserver(() => {
		if (!signal.aborted && frame === undefined) frame = view.requestAnimationFrame(calculate);
	});
	// Queue the first fit at mount, before the first observed resize needs a correction.
	frame = view.requestAnimationFrame(calculate);
	observer.observe(host);
	signal.addEventListener(
		'abort',
		() => {
			observer.disconnect();
			if (frame !== undefined) view.cancelAnimationFrame(frame);
		},
		{ once: true },
	);
}
export function masonry(host: HTMLElement, signal: AbortSignal) {
	function layout() {
		const width = innerWidth;
		host.dataset.size =
			width <= Number(host.dataset.mobile ?? 480)
				? 'mobile'
				: width <= Number(host.dataset.tablet ?? 768)
					? 'tablet'
					: 'desktop';
	}
	layout();
	window.addEventListener('resize', layout, { passive: true, signal });

	// Keep content available even without JavaScript. A broken image, a
	// deferred off-screen request or a replaced preview must not strand a loader.
	const loader = host.previousElementSibling;
	if (!(loader instanceof HTMLElement && loader.classList.contains('sow-masonry-grid-preloader')))
		return;
	const pending = Array.from(host.querySelectorAll('img')).filter((image) => !image.complete);
	if (!pending.length) return;
	const cleanup = new AbortController();
	const finish = () => {
		loader.hidden = true;
		host.removeAttribute('aria-busy');
		window.clearTimeout(limit);
		cleanup.abort();
		signal.removeEventListener('abort', finish);
	};
	const limit = window.setTimeout(finish, 6000);
	signal.addEventListener('abort', finish, { once: true });
	loader.hidden = false;
	host.setAttribute('aria-busy', 'true');
	const check = () => {
		if (pending.every((image) => image.complete)) finish();
	};
	for (const image of pending) {
		image.addEventListener('load', check, { once: true, signal: cleanup.signal });
		image.addEventListener('error', check, { once: true, signal: cleanup.signal });
	}
	check();
}
