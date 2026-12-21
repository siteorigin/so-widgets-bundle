import { isHTML } from './dom.ts';
// The light player deliberately omits the expression interpreter.
import lottie from 'lottie-web/build/player/lottie_light';
const attached = new WeakSet<HTMLElement>();
interface Animation {
	layers: unknown[];
	w: number;
	h: number;
	op: number;
	ip: number;
	fr: number;
	assets?: { p?: string; u?: string }[];
	fonts?: { list?: { fPath?: string }[] };
	segments?: unknown[];
}

async function animation(source: URL, signal: AbortSignal) {
	const result = await fetch(source, { signal, credentials: 'omit' });
	if (!result.ok) throw Error();
	const data = (await result.json()) as Animation;
	if (
		!Array.isArray(data.layers) ||
		!(data.w > 0 && data.h > 0 && data.fr > 0 && data.op > data.ip)
	)
		throw Error();
	// Avoid loading remote fonts, scripts or additional animation segments.
	delete data.segments;
	data.fonts?.list?.forEach((font) => {
		delete font.fPath;
	});
	data.assets?.forEach((asset) => {
		if (!asset.p) return;
		if (/^data:image\/(?:jpeg|png|gif|webp);base64,/i.test(asset.p)) return;
		const image = new URL((asset.u || '') + asset.p, source);
		if (image.origin !== source.origin || !['https:', 'http:'].includes(image.protocol))
			throw Error();
		asset.p = image.href;
		asset.u = '';
	});
	return data;
}
async function start(root: HTMLElement, controller: AbortController) {
	const artwork = root.querySelector<HTMLElement>('.sow-motion-art');
	const fallback = artwork?.querySelector<HTMLAnchorElement>('a');
	const toggle = root.querySelector<HTMLButtonElement>('.sow-motion-toggle');
	const endpoint = root.dataset.src;
	const { signal } = controller;
	if (!artwork || !endpoint) return;
	const source = new URL(endpoint, document.baseURI);
	if (!['http:', 'https:'].includes(source.protocol)) return;
	const data = await animation(source, signal);
	if (signal.aborted) return;
	const canvas = document.createElement('div');
	const label = fallback?.textContent || '';
	if (fallback && root.dataset.link) {
		fallback.setAttribute('aria-label', label);
		fallback.replaceChildren(canvas);
	} else artwork.replaceChildren(canvas);
	const player = lottie.loadAnimation({
		container: canvas,
		renderer: 'svg',
		animationData: data,
		autoplay: false,
		loop: root.dataset.loop === '1',
	});
	signal.addEventListener('abort', () => player.destroy());
	const reduced = matchMedia('(prefers-reduced-motion: reduce)');
	let active = root.dataset.autoplay === '1' && !reduced.matches;
	const update = () => {
		if (active && !document.hidden) player.play();
		else player.pause();
		toggle?.setAttribute('aria-pressed', String(active));
	};
	player.addEventListener('complete', () => {
		active = false;
		update();
	});
	toggle?.addEventListener(
		'click',
		() => {
			active = !active;
			if (active && player.currentFrame >= player.totalFrames - 1)
				player.goToAndStop(0, true);
			update();
		},
		{ signal },
	);
	reduced.addEventListener(
		'change',
		() => {
			if (reduced.matches) {
				active = false;
				update();
			}
		},
		{ signal },
	);
	document.addEventListener('visibilitychange', update, { signal });
	root.dataset.ready = '1';
	update();
	root.dispatchEvent(
		new CustomEvent('sowb:lottie', {
			bubbles: true,
			detail: {
				player,
				signal,
				play: (enabled: boolean) => {
					if (signal.aborted) return;
					active = enabled === true;
					update();
				},
			},
		}),
	);
}
function setup(node: Element) {
	if (!isHTML(node) || !node.matches('.sow-lottie-player') || attached.has(node)) return;
	attached.add(node);
	const controller = new AbortController();
	const observer = new IntersectionObserver(
		(items) => {
			if (items.some((item) => item.isIntersecting)) {
				observer.disconnect();
				start(node, controller).catch(() => {
					node.dispatchEvent(new CustomEvent('sowb:animation-error', { bubbles: true }));
				});
			}
		},
		{ rootMargin: '120px' },
	);
	observer.observe(node);
	node.addEventListener(
		'sowb:removed',
		() => {
			observer.disconnect();
			controller.abort();
			attached.delete(node);
		},
		{ once: true },
	);
}
document.querySelectorAll('.sow-lottie-player').forEach(setup);
document.addEventListener('sowb:ready', (event) => {
	if (isHTML(event.target)) setup(event.target);
});
