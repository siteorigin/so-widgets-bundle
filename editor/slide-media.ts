/**
 * Slides may contain a video background and nested Video widgets. A parent
 * carousel must leave the state of an inner slideshow to its own controller.
 */
import { isVideo } from './dom.ts';

type Action = 'play' | 'pause' | 'mute' | 'unmute';
type Media = HTMLVideoElement | HTMLIFrameElement;
type Mode = 'play' | 'pause' | 'manual' | 'hidden';

/** Only send player commands to an actual, recognized embed origin. */
export function providerCommand(src: string, action: Action) {
	let url: URL;
	try {
		url = new URL(src);
	} catch {
		return null;
	}
	const origin = url.origin;
	if (
		(origin === 'https://www.youtube.com' || origin === 'https://www.youtube-nocookie.com') &&
		url.pathname.startsWith('/embed/')
	) {
		const methods = { play: 'playVideo', pause: 'pauseVideo', mute: 'mute', unmute: 'unMute' };
		return { origin, message: { event: 'command', func: methods[action], args: [] } };
	}
	if (origin === 'https://player.vimeo.com' && url.pathname.startsWith('/video/')) {
		const message =
			action === 'mute' || action === 'unmute'
				? { method: 'setMuted', value: action === 'mute' }
				: { method: action };
		return { origin, message };
	}
	return null;
}

function send(frame: HTMLIFrameElement, action: Action) {
	const payload = providerCommand(frame.src, action);
	if (payload) frame.contentWindow?.postMessage(JSON.stringify(payload.message), payload.origin);
}

export function slideMedia(host: HTMLElement, signal: AbortSignal) {
	const state = new WeakMap<Media, Mode>();
	function synchronize(node: Media, mode: Mode) {
		if (mode === 'manual') return;
		if (mode === 'hidden') mode = 'pause';
		if (isVideo(node)) {
			if (mode === 'pause') node.pause();
			else node.play().catch(() => {});
		} else {
			if (
				mode === 'play' &&
				node.parentElement?.querySelector(
					':scope > .sow-slider-unmute[aria-pressed=true]',
				) === null
			)
				send(node, 'mute');
			send(node, mode);
		}
	}

	function update(
		item: HTMLElement,
		visible: boolean,
		backgrounds: boolean,
		paused: boolean,
		reduced: boolean,
	) {
		for (const player of item.querySelectorAll<Media>(
			':scope > .sow-slider-background-video:is(video,iframe), .sow-video-wrapper > :is(video, iframe)',
		)) {
			if (player.closest('[data-sow-slides]') !== host) continue;
			const background = player.classList.contains('sow-slider-background-video');
			const autoplay = isVideo(player) ? player.autoplay : player.dataset.autoplay === '1';
			const allowed = visible && (!background || backgrounds);
			let mode: Mode = 'manual';
			if (!allowed) mode = 'hidden';
			else if (autoplay) mode = paused || reduced ? 'pause' : 'play';
			if (isVideo(player) && background) player.controls = !autoplay || reduced;
			if (state.get(player) === mode) continue;
			if (!state.has(player) && !isVideo(player)) {
				// Deferred loading and consent banners can create a player after
				// the first update, by which time the selected slide can differ.
				player.addEventListener(
					'load',
					() => {
						synchronize(player, state.get(player) ?? 'pause');
					},
					{ signal },
				);
			}
			state.set(player, mode);
			synchronize(player, mode);
		}
	}

	function sound(button: HTMLElement) {
		const media = button.parentElement?.querySelector<Media>(
			':scope > .sow-slider-background-video:is(video,iframe)',
		);
		if (!media) return;
		const enable = button.getAttribute('aria-pressed') !== 'true';
		button.setAttribute('aria-pressed', String(enable));
		if (isVideo(media)) {
			media.muted = !enable;
			if (enable && media.paused) media.play().catch(() => {});
		} else {
			send(media, enable ? 'unmute' : 'mute');
			if (enable) send(media, 'play');
		}
	}
	return { update, sound };
}
