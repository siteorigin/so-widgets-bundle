type Device = {
	slides_to_show?: number;
	slides_to_scroll?: number;
	breakpoint?: number;
	navigation?: boolean;
	navigation_dots?: boolean;
};
type Responsive = {
	desktop?: Device;
	tablet?: { portrait?: Device; landscape?: Device };
	mobile?: Device;
};

const bounded = (input: unknown, min: number, max: number, fallback: number) => {
	const number = Number(input);
	return Number.isFinite(number) && number >= min ? Math.min(Math.floor(number), max) : fallback;
};

export function geometry(
	settings: Responsive,
	width: number,
	available: number,
	defaults: { visible: number; step: number },
) {
	const { desktop, tablet, mobile } = settings;
	let current = desktop;
	let fallback = defaults.visible;
	if (mobile && width <= bounded(mobile.breakpoint, 1, 10000, 480)) {
		current = mobile;
		fallback = 1;
	} else if (tablet?.portrait && width <= bounded(tablet.portrait.breakpoint, 1, 10000, 1025)) {
		current = tablet.portrait;
		fallback = Math.min(fallback, 2);
	} else if (tablet?.landscape && width <= bounded(tablet.landscape.breakpoint, 1, 10000, 1366)) {
		current = tablet.landscape;
		fallback = Math.min(fallback, 3);
	}
	const visible = Math.min(
		Math.max(1, available),
		bounded(current?.slides_to_show, 1, 24, fallback),
	);
	return {
		visible,
		step: Math.min(visible, bounded(current?.slides_to_scroll, 1, 24, defaults.step)),
		last: Math.max(available - visible, 0),
		arrows: current?.navigation !== false,
		dots: current?.navigation_dots !== false,
	};
}

export function position(
	current: number,
	direction: number,
	step: number,
	end: number,
	loop: boolean,
) {
	if (current >= end && direction > 0) return loop ? 0 : end;
	if (current <= 0 && direction < 0) return loop ? end : 0;
	return Math.max(0, Math.min(end, current + direction * step));
}

export function carouselSource(source: string | undefined, base: string) {
	if (!source) return null;
	try {
		const address = new URL(source, base);
		if (
			address.origin !== new URL(base).origin ||
			address.searchParams.get('action') !== 'sow_carousel_load' ||
			!address.pathname.endsWith('/admin-ajax.php')
		)
			return null;
		return address;
	} catch {
		return null;
	}
}
export function slider(host: HTMLElement, signal: AbortSignal) {
	const track = host.querySelector<HTMLElement>(
		':scope > .sow-slider-images,:scope > .sow-carousel-wrapper > .sow-carousel-items',
	);
	if (!track) return;
	const items = Array.from(track.children).filter(
		(item): item is HTMLElement => item instanceof HTMLElement,
	);
	if (!items.length) return;
	const controls = host.querySelector<HTMLElement>(':scope > .sow-slide-controls');
	const more = host.querySelector<HTMLButtonElement>(':scope > .sow-carousel-more');
	const source = carouselSource(host.dataset.sowMore, location.href);
	let hasMore = Boolean(source && more),
		page = 1,
		loading = false;
	const previous = controls?.querySelector<HTMLButtonElement>('[data-action=prev]');
	const next = controls?.querySelector<HTMLButtonElement>('[data-action=next]');
	const pause = controls?.querySelector<HTMLButtonElement>('[data-action=pause]');
	const dots = Array.from(controls?.querySelectorAll<HTMLButtonElement>('[data-goto]') || []);
	const reduced = matchMedia('(prefers-reduced-motion: reduce)');
	const settings = host.dataset;
	const mobile = matchMedia('(max-width: ' + (settings.breakpoint || '780px') + ')');
	let reported = 0;
	let responsive: Responsive = {};
	try {
		responsive = JSON.parse(settings.responsive || '{}') || {};
	} catch {}
	const defaults = {
		visible: bounded(getComputedStyle(host).getPropertyValue('--sow-visible'), 1, 24, 1),
		step: bounded(settings.step, 1, 24, 1),
	};
	const thumbnail = parseFloat(getComputedStyle(host).getPropertyValue('--sow-thumbnail-width'));
	const rtl = getComputedStyle(host).direction === 'rtl';
	const loop = settings.loop === '1';
	const continuous = settings.continuous === '1';
	const timeout = continuous ? 1 : bounded(settings.timeout, 1, 3600000, 0);
	const speed = bounded(settings.speed, 1, 60000, 0);
	const dynamicHeight = settings.adaptive === '1';
	let options = geometry(responsive, innerWidth, items.length, defaults);
	let index = 0,
		animation = 0,
		timer = 0,
		scrollFrame = 0;
	let paused = reduced.matches,
		hover = false,
		visible = true;
	const direction = rtl ? -1 : 1;
	const distance = () => track.clientWidth / options.visible || 1;

	function update() {
		if (!track) return;
		items.forEach((item, n) => {
			const active = n >= index && n < index + options.visible;
			if (!item.contains(document.activeElement)) item.inert = !active;
			item.classList.toggle('sow-current', active);
			const video = item.querySelector<HTMLVideoElement>(
				':scope > video.sow-slider-background-video',
			);
			if (!video) return;
			const mayPlay =
				active &&
				visible &&
				!document.hidden &&
				!(mobile.matches && settings.mobileVideo === '0');
			video.controls = !video.autoplay || reduced.matches;
			if (!mayPlay || (video.autoplay && paused && !reduced.matches)) video.pause();
			else if (video.autoplay && !reduced.matches && !paused) video.play().catch(() => {});
		});
		if (dynamicHeight) {
			const height = Math.max(
				...items.slice(index, index + options.visible).map((item) => item.offsetHeight),
			);
			if (height > 0) track.style.height = height + 'px';
		}
		if (previous) previous.disabled = !loop && index === 0;
		if (next) next.disabled = loading || (!hasMore && !loop && index === options.last);
		if (more) {
			more.hidden = !hasMore || (options.last > 0 && options.arrows && Boolean(next));
			more.disabled = loading;
		}
		dots.forEach((dot, n) => dot.setAttribute('aria-current', String(index === n)));
		if (reported !== index) {
			reported = index;
			host.dispatchEvent(new CustomEvent('sowb:slide', { detail: { index } }));
		}
		if (pause) {
			pause.setAttribute('aria-pressed', String(paused));
			pause.textContent = paused ? '▶' : 'Ⅱ';
		}
	}
	function schedule() {
		clearTimeout(timer);
		if (
			!timeout ||
			paused ||
			hover ||
			!visible ||
			document.hidden ||
			loading ||
			!options.last ||
			(!loop && !hasMore && index === options.last)
		)
			return;
		timer = window.setTimeout(
			() => navigate(1),
			continuous ? speed + 25 : Math.max(timeout, speed + 350),
		);
	}
	function stopAnimation() {
		if (!animation || !track) return;
		cancelAnimationFrame(animation);
		animation = 0;
		track.style.removeProperty('scroll-snap-type');
	}
	function go(target: number, immediate = false) {
		if (!track) return;
		stopAnimation();
		index = Math.max(0, Math.min(options.last, target));
		const left = direction * distance() * index;
		const start = track.scrollLeft;
		if (immediate || reduced.matches || !speed || Math.abs(left - start) < 1) {
			track.scrollLeft = left;
		} else {
			const begin = performance.now();
			track.style.scrollSnapType = 'none';
			const advance = (now: number) => {
				const progress = Math.min(1, Math.max(0, (now - begin) / speed));
				track.scrollLeft =
					start +
					(left - start) *
						(continuous || settings.animation === 'linear'
							? progress
							: 1 - Math.pow(1 - progress, 3));
				if (progress < 1) animation = requestAnimationFrame(advance);
				else stopAnimation();
			};
			animation = requestAnimationFrame(advance);
		}
		update();
		schedule();
	}
	async function loadMore() {
		if (!hasMore || !source || !more || !track || loading || signal.aborted) return;
		const previousIndex = index;
		loading = true;
		host.setAttribute('aria-busy', 'true');
		update();
		try {
			const nextPage = page + 1;
			source.searchParams.set('paged', String(nextPage));
			const response = await fetch(source, {
				signal,
				credentials: 'same-origin',
				mode: 'same-origin',
			});
			if (!response.ok) throw Error();
			const result = await response.json();
			if (signal.aborted) return;
			if (result.page !== nextPage || typeof result.html !== 'string') throw Error();
			const content = document.createElement('template');
			content.innerHTML = result.html;
			const added = Array.from(content.content.children).filter(
				(node): node is HTMLElement =>
					node instanceof HTMLElement && node.classList.contains('sow-carousel-item'),
			);
			page = nextPage;
			hasMore = Boolean(result.more);
			items.push(...added);
			track.append(...added);
			resize();
			if (index === previousIndex && added.length)
				go(Math.min(options.last, previousIndex + options.step));
		} catch {
			if (!signal.aborted) hasMore = false;
		} finally {
			loading = false;
			host.removeAttribute('aria-busy');
			if (!signal.aborted) {
				update();
				schedule();
				if (more.hidden && document.activeElement === more)
					track.focus({ preventScroll: true });
			}
		}
	}
	function navigate(direction: number) {
		if (direction > 0 && index === options.last && hasMore) {
			void loadMore();
		} else go(position(index, direction, options.step, options.last, loop));
	}
	more?.addEventListener('click', () => void loadMore(), { signal });
	function resize() {
		if (Number.isFinite(thumbnail) && thumbnail > 0 && !responsive.desktop?.slides_to_show)
			defaults.visible = Math.min(24, Math.max(1, Math.floor(host.clientWidth / thumbnail)));
		options = geometry(responsive, innerWidth, items.length, defaults);
		if (settings.kind) {
			settings.small = mobile.matches ? '1' : '0';
			settings.alwaysShow =
				(mobile.matches ? settings.mobileNav : settings.desktopNav) || '0';
		}
		host.style.setProperty('--sow-visible', String(options.visible));
		if (controls) {
			controls.hidden = options.last === 0;
			if (previous) previous.hidden = !options.arrows;
			if (next) next.hidden = !options.arrows;
			const list = controls.querySelector<HTMLOListElement>('.sow-carousel-dots');
			if (list && list.dataset.label) {
				while (dots.length <= options.last) {
					const item = document.createElement('li');
					const dot = document.createElement('button');
					dot.type = 'button';
					dot.dataset.goto = String(dots.length);
					dot.setAttribute(
						'aria-label',
						list.dataset.label.replace(/%(?:1\$)?d/, String(dots.length + 1)),
					);
					dots.push(dot);
					item.append(dot);
					list.append(item);
				}
			}
			dots.forEach((dot, n) => {
				const item = dot.parentElement;
				if (item) item.hidden = !options.dots || n > options.last;
			});
		}
		go(index, true);
	}
	host.addEventListener(
		'sowb:goto',
		(event) => {
			if (event.target !== host || !(event instanceof CustomEvent)) return;
			const target = event.detail?.index;
			if (Number.isSafeInteger(target) && target >= 0 && target < items.length) go(target);
		},
		{ signal },
	);
	track.addEventListener(
		'click',
		(event) => {
			const trigger = (event.target as Element).closest<HTMLElement>(
				'.sow-slider-unmute, .sow-slide-control',
			);
			if (!trigger || trigger.closest('[data-sow-slides]') !== host) return;
			if (trigger.classList.contains('sow-slider-unmute')) {
				const video = trigger.parentElement?.querySelector<HTMLVideoElement>(
					':scope > video.sow-slider-background-video',
				);
				if (!video) return;
				video.muted = !video.muted;
				trigger.setAttribute('aria-pressed', String(!video.muted));
				if (!video.muted && video.paused) video.play().catch(() => {});
				return;
			}
			const action = trigger.getAttribute('href')?.slice(1);
			if (!action) return;
			if (action === 'next') navigate(1);
			else if (action === 'prev' || action === 'previous') navigate(-1);
			else if (/^[0-9]+$/.test(action)) go(Number(action) - 1);
			else return;
			event.preventDefault();
			track.focus({ preventScroll: true });
		},
		{ signal },
	);
	controls?.addEventListener(
		'click',
		(event) => {
			const button = (event.target as Element).closest<HTMLButtonElement>('button');
			if (!button || button.disabled) return;
			if (button.dataset.goto !== undefined) {
				go(Number(button.dataset.goto));
				return;
			}
			if (button.dataset.action === 'pause') {
				paused = !paused;
				if (!paused && !loop && index === options.last) go(0);
				update();
				schedule();
				return;
			}
			navigate(button.dataset.action === 'prev' ? -1 : 1);
		},
		{ signal },
	);
	track.addEventListener(
		'keydown',
		(event) => {
			if (
				event.key === ' ' &&
				event.target instanceof HTMLElement &&
				event.target.matches('.sow-slide-control') &&
				event.target.closest('[data-sow-slides]') === host
			) {
				event.preventDefault();
				event.target.click();
				return;
			}
			if (event.target !== track || event.ctrlKey || event.altKey || event.metaKey) return;
			switch (event.key) {
				case 'ArrowLeft':
					navigate(-direction);
					break;
				case 'ArrowRight':
					navigate(direction);
					break;
				case 'Home':
					go(0);
					break;
				case 'End':
					go(options.last);
					break;
				default:
					return;
			}
			event.preventDefault();
		},
		{ signal },
	);
	track.addEventListener(
		'scroll',
		() => {
			if (animation || scrollFrame) return;
			scrollFrame = requestAnimationFrame(() => {
				scrollFrame = 0;
				if (animation) return;
				const current = Math.min(
					options.last,
					Math.max(0, Math.round(Math.abs(track.scrollLeft) / distance())),
				);
				if (index !== current) {
					index = current;
					update();
					schedule();
				}
			});
		},
		{ passive: true, signal },
	);
	track.addEventListener('pointerdown', stopAnimation, { passive: true, signal });
	host.addEventListener(
		'focusin',
		(event) => {
			if (
				event.target !== pause &&
				timeout &&
				!(event.target as Element).closest('.sow-slider-unmute')
			) {
				paused = true;
				update();
				schedule();
			}
		},
		{ signal },
	);
	if (settings.pauseOnHover === '1') {
		host.addEventListener(
			'mouseenter',
			() => {
				hover = true;
				schedule();
			},
			{ signal },
		);
		host.addEventListener(
			'mouseleave',
			() => {
				hover = false;
				schedule();
			},
			{ signal },
		);
	}
	const monitor = new IntersectionObserver((entries) => {
		visible = entries[0].isIntersecting;
		update();
		schedule();
	});
	monitor.observe(host);
	const observer = new ResizeObserver(() => resize());
	observer.observe(host);
	if (dynamicHeight) {
		track.style.alignItems = 'flex-start';
		items.forEach((item) => observer.observe(item));
	}
	reduced.addEventListener(
		'change',
		() => {
			if (reduced.matches) paused = true;
			update();
			schedule();
		},
		{ signal },
	);
	document.addEventListener(
		'visibilitychange',
		() => {
			update();
			schedule();
		},
		{ signal },
	);
	window.addEventListener('resize', resize, { passive: true, signal });
	signal.addEventListener('abort', () => {
		observer.disconnect();
		monitor.disconnect();
		clearTimeout(timer);
		stopAnimation();
		cancelAnimationFrame(scrollFrame);
	});
	host.dataset.ready = '1';
	resize();
}
