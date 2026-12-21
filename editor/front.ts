import { isHTML, isVideo } from './dom.ts';
import { waterfall } from './blog.ts';
import { slider } from './slider.ts';
import { accordion, tabs, fitText, masonry } from './disclosure.ts';
import { map } from './maps.ts';
import { contact } from './contact.ts';

type Setup = (node: HTMLElement, signal: AbortSignal) => void;
const setups: Record<string, Setup> = {
	'video[data-toggle-playback], video[data-show-cover]': (node, signal) => {
		if (!isVideo(node)) return;
		if (node.dataset.togglePlayback) {
			const button = node.ownerDocument.createElement('button');
			button.className = 'sow-video-toggle';
			button.type = 'button';
			button.setAttribute('aria-label', node.dataset.togglePlayback);
			if (node.id) button.setAttribute('aria-controls', node.id);
			const sync = () =>
				button.setAttribute('aria-pressed', String(!node.paused && !node.ended));
			const fallback = () => {
				button.remove();
				node.controls = true;
			};
			button.addEventListener(
				'click',
				() => {
					if (!node.paused) node.pause();
					else node.play().catch(fallback);
				},
				{ signal },
			);
			for (const name of ['play', 'pause', 'ended', 'emptied'])
				node.addEventListener(name, sync, { signal });
			signal.addEventListener('abort', fallback, { once: true });
			sync();
			node.after(button);
			node.controls = false;
		}
		if (node.dataset.showCover === '1')
			node.addEventListener(
				'ended',
				() => {
					if (node.poster) {
						node.autoplay = false;
						node.load();
					}
				},
				{ signal },
			);
	},
	'.sow-tabs': tabs,
	'.sow-lottie-player': () => {},
	'.sow-accordion': accordion,
	'[data-sow-slides]': slider,
	'[data-fit-text-compressor]': fitText,
	'.sow-masonry-grid': masonry,
	'.sow-google-map-canvas': map,
	'form.sow-contact-form': contact,
	'.sow-blog-classic.sow-blog-layout-masonry > .sow-blog-posts': waterfall,
	'.sow-portfolio-filter-terms': (menu, signal) => {
		const blog = menu.closest('.sow-blog');
		const buttons = menu.querySelectorAll<HTMLButtonElement>('button[data-sow-term]');
		if (!blog || !buttons.length) return;
		const entries = () =>
			blog.querySelectorAll<HTMLElement>(':scope > .sow-blog-posts > article');
		const show = (choice: HTMLButtonElement) => {
			for (const button of buttons) {
				button.setAttribute('aria-pressed', String(button === choice));
				button.classList.toggle('active', button === choice);
			}
			const slug = choice.dataset.sowTerm || '*';
			for (const article of entries()) {
				const tags = (article.dataset.sowTerms || '').split(/\s+/);
				article.hidden = slug !== '*' && !tags.includes(slug);
			}
		};
		for (const button of buttons)
			button.addEventListener('click', () => show(button), { signal });
		// A paged or appended view can replace the entire menu while retaining a choice.
		const chosen = menu.querySelector<HTMLButtonElement>(
			'button[data-sow-term][aria-pressed="true"]',
		);
		show(chosen ?? buttons[0]);
		menu.hidden = false;
		signal.addEventListener(
			'abort',
			() => {
				menu.hidden = true;
				// A replacement is mounted before disconnected nodes are cleaned up.
				const current = blog.querySelector(':scope > .sow-portfolio-filter-terms');
				if (!current || current === menu) show(buttons[0]);
			},
			{ once: true },
		);
	},
	'[data-sow-blog-scroll]': (host, signal) => {
		const view = host.ownerDocument.defaultView;
		const key = host.dataset.sowBlogScroll;
		// Never move an editor's preview pane or override an explicit anchor.
		if (
			!view ||
			view !== view.top ||
			!key ||
			view.location.hash ||
			!new URL(view.location.href).searchParams.has(key)
		)
			return;
		const focus = () => {
			if (signal.aborted || !host.isConnected) return;
			const top =
				host.getBoundingClientRect().top +
				view.scrollY -
				(Number(host.dataset.sowBlogOffset) || 0);
			view.scrollTo({ top: Math.max(0, top), behavior: 'instant' });
			host.setAttribute('tabindex', '-1');
			host.focus({ preventScroll: true });
		};
		if (host.ownerDocument.readyState === 'complete') focus();
		else view.addEventListener('load', focus, { once: true, signal });
	},
	'.sow-contact-submitted': (host) => {
		const target = host.querySelector<HTMLElement>('.sow-form-errors') || host;
		target.focus({ preventScroll: true });
		if (host.dataset.scroll !== '0') target.scrollIntoView({ block: 'start' });
	},
};
// The optional contact multi-select script uses the same mount and removal events.
const selector = [...Object.keys(setups), 'select[data-sow-choices]'].join(',');
const controllers = new Map<HTMLElement, AbortController>();
function mount(node: Element) {
	if (!isHTML(node) || controllers.has(node)) return;
	const controller = new AbortController();
	controllers.set(node, controller);
	for (const [query, init] of Object.entries(setups))
		if (node.matches(query)) init(node, controller.signal);
	node.dispatchEvent(new CustomEvent('sowb:ready', { bubbles: true }));
}
function scan(scope: Element) {
	if (scope.matches(selector)) mount(scope);
	scope.querySelectorAll(selector).forEach(mount);
}
function start() {
	scan(document.documentElement);
	const observer = new MutationObserver((records) => {
		let removed = false;
		for (const record of records) {
			if (record.removedNodes.length) removed = true;
			for (const node of record.addedNodes) if (isHTML(node)) scan(node);
		}
		if (removed)
			for (const [node, controller] of controllers)
				if (!node.isConnected) {
					node.dispatchEvent(new CustomEvent('sowb:removed'));
					controller.abort();
					controllers.delete(node);
				}
	});
	observer.observe(document.body, { subtree: true, childList: true });
}
if (document.readyState === 'loading')
	document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
