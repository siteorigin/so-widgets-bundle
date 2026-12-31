import { isHTML } from './dom.ts';
import { slideMedia } from './slide-media.ts';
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

/** Fixed post thumbnails can leave part of the following item in view. */
export function thumbnailWindow(width: number, crop: number, gap: number) {
	if (!Number.isFinite(width) || width <= 0 || !Number.isFinite(crop) || crop <= 0) return null;
	const spacing = Number.isFinite(gap) ? Math.max(0, gap) : 0;
	const stride = Math.min(crop, width) + spacing;
	const count = Math.floor((width + spacing + 0.25) / stride);
	return {
		stride,
		visible: Math.min(24, Math.max(1, count)),
		partial: width - count * stride > 1,
	};
}

export function geometry(
	settings: Responsive,
	width: number,
	available: number,
	defaults: { visible: number; step: number },
	fixed?: ReturnType<typeof thumbnailWindow>,
	navigation?: number[],
	landscape = true,
) {
	const { desktop, tablet, mobile } = settings;
	// The previous carousel changed item counts below a breakpoint. Its
	// navigation styles used an inclusive CSS max-width at the same point.
	const screens: [Device | undefined, number, number][] = [
		[mobile, 480, 1],
		[tablet?.portrait, 1025, 2],
		[tablet?.landscape, 1366, 3],
	];
	const range = (inclusive: boolean) =>
		screens.find(([screen, fallback]) => {
			const edge = bounded(screen?.breakpoint, 1, 10000, fallback);
			return screen && (inclusive ? width <= edge : width < edge);
		});
	// Only landscape tablets used the landscape count. A tall editor
	// canvas can be just as wide while still using desktop dimensions.
	const band = range(false);
	const selected = !landscape && band && band[0] === tablet?.landscape ? undefined : band;
	const current = selected?.[0] ?? desktop;
	const controls = range(true)?.[0] ?? desktop;
	// Classic navigation came from inclusive stylesheet ranges. At a shared
	// edge either range could suppress a control, independently of movement.
	const enabled = (key: 'navigation' | 'navigation_dots') => {
		if (navigation?.length !== 3) return controls?.[key] !== false;
		return [mobile, tablet?.portrait, tablet?.landscape, desktop].every(
			(device, n) =>
				device?.[key] !== false ||
				width < (navigation[n - 1] ?? 0) ||
				width > (navigation[n] ?? Infinity),
		);
	};
	const fallback = Math.min(defaults.visible, selected?.[2] ?? defaults.visible);
	const visible = Math.min(
		Math.max(1, available),
		fixed?.visible ?? bounded(current?.slides_to_show, 1, 24, fallback),
	);
	return {
		visible,
		step: Math.min(visible, bounded(current?.slides_to_scroll, 1, 24, defaults.step)),
		last: Math.max(available - visible, 0),
		arrows: enabled('navigation'),
		dots: enabled('navigation_dots'),
	};
}

/** In a looping strip a smaller step can wrap the last view back to item one. */
export function finalStop(total: number, visible: number, step: number, loop: boolean) {
	const last = Math.max(0, total - visible);
	if (!loop || !last || step < 1 || step >= visible) return last;
	return Math.floor((total - 1) / step) * step;
}

/** Partial final pages have a separate stop even when the previous page overlaps. */
export function pageStart(index: number, step: number, last: number) {
	return index >= last ? last : index - (index % step);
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
	if (direction < 0) return pageStart(current - 1, step, end);
	return Math.min(end, pageStart(current, step, end) + step);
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
	const items = Array.from(track.children).filter((item): item is HTMLElement => isHTML(item));
	if (!items.length) return;
	const classicPost =
		host.dataset.sowClassic === 'post' &&
		Boolean(host.parentElement?.classList.contains('sow-post-carousel-theme-base'));
	const region = (classicPost && host.parentElement) || host;
	const controls = region.querySelector<HTMLElement>(
		classicPost
			? ':scope > .sow-carousel-title > .sow-carousel-navigation > .sow-slide-controls'
			: ':scope > .sow-slide-controls',
	);
	const more = host.querySelector<HTMLButtonElement>(':scope > .sow-carousel-more');
	const source = carouselSource(host.dataset.sowMore, location.href);
	let hasMore = Boolean(source && more),
		page = 1,
		prefetched = 0,
		loading = false;
	const previous = controls?.querySelector<HTMLButtonElement>('[data-action=prev]');
	const next = controls?.querySelector<HTMLButtonElement>('[data-action=next]');
	const pause = controls?.querySelector<HTMLButtonElement>('[data-action=pause]');
	const dots = Array.from(controls?.querySelectorAll<HTMLButtonElement>('[data-goto]') || []);
	const reduced = matchMedia('(prefers-reduced-motion: reduce)');
	const settings = host.dataset;
	const navigation = settings.sowNavigation?.split(',').map(Number);
	const classicItems = settings.sowClassic === 'anything';
	const media = slideMedia(host, signal);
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
		visible = false;
	const direction = rtl ? -1 : 1;
	const fixedCrop = host.classList.contains('sow-post-carousel-base');
	let fixed: ReturnType<typeof thumbnailWindow> = null;
	let slot = 0;
	let trailing = 0;
	const distance = () => fixed?.stride ?? (slot || track.clientWidth / options.visible || 1);

	const setDisabled = (button: HTMLButtonElement, disabled: boolean) => {
		// A disabled button immediately drops browser focus onto the page.
		if (fixedCrop && disabled && button.ownerDocument.activeElement === button)
			track.focus({ preventScroll: true });
		button.disabled = disabled;
	};

	function update(duration = 0) {
		if (!track) return;
		const from = reported;
		if (from !== index) {
			const target = index;
			reported = index;
			host.dispatchEvent(
				new CustomEvent('sowb:before-slide', {
					detail: { index, previous: from, duration },
				}),
			);
			// An extension may have requested a different slide synchronously.
			if (index !== target) return;
		}
		items.forEach((item, n) => {
			const active = (n >= index && n < index + options.visible) || n < trailing;
			const edge =
				fixed?.partial &&
				(index === options.last ? n === index - 1 : n === index + options.visible);
			if (!item.contains(document.activeElement)) item.inert = !active && !edge;
			item.classList.toggle('sow-current', active);
			media.update(
				item,
				active && visible && !document.hidden,
				!(mobile.matches && settings.mobileVideo === '0'),
				paused,
				reduced.matches,
			);
		});
		if (dynamicHeight) {
			// The visible cards in Classic shared their tallest natural height.
			// Measure without the previous height so a shorter page can shrink.
			if (classicItems) track.style.alignItems = 'flex-start';
			const height = Math.max(
				...items
					.slice(index, index + options.visible)
					.concat(items.slice(0, trailing))
					.map((item) => {
						if (!classicItems) return item.offsetHeight;
						const style = getComputedStyle(item);
						return (
							item.getBoundingClientRect().height +
							parseFloat(style.marginTop) +
							parseFloat(style.marginBottom)
						);
					}),
			);
			if (height > 0) track.style.height = height + 'px';
			if (classicItems && options.visible > 1) track.style.alignItems = 'stretch';
		}
		if (previous) setDisabled(previous, !options.last || (!loop && index === 0));
		if (next)
			setDisabled(
				next,
				loading || (!hasMore && (!options.last || (!loop && index === options.last))),
			);
		if (settings.sowClassic) {
			if (previous) previous.classList.toggle('sow-carousel-disabled', previous.disabled);
			if (next) next.classList.toggle('sow-carousel-disabled', next.disabled);
		}
		if (more) {
			// A Classic strip without arrows originally occupied just the
			// thumbnail row. Offer a visible fallback at the end of that row.
			const canAdvance =
				(options.arrows && Boolean(next)) || (classicPost && index < options.last);
			more.hidden =
				!hasMore || (loading && prefetched > page) || (options.last > 0 && canAdvance);
			setDisabled(more, loading);
		}
		const selected = pageStart(index, options.step, options.last);
		dots.forEach((dot, n) => dot.setAttribute('aria-current', String(selected === n)));
		if (from !== index) {
			host.dispatchEvent(
				new CustomEvent('sowb:slide', { detail: { index, previous: from, duration } }),
			);
		}
		if (pause) {
			pause.setAttribute('aria-pressed', String(paused));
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
		// Complete a circular view with the original elements. Cloning them
		// duplicates field IDs, media state and nested widget handlers.
		const wrap = classicItems && loop ? Math.max(0, index + options.visible - items.length) : 0;
		if (trailing !== wrap) {
			for (let i = 0; i < Math.max(trailing, wrap); i++) {
				items[i].classList.toggle('sow-carousel-trailing', i < wrap);
			}
			trailing = wrap;
		}
		const left =
			direction *
			Math.min(
				distance() * (index - trailing),
				Math.max(0, track.scrollWidth - track.clientWidth),
			);
		const start = track.scrollLeft;
		const duration = immediate || reduced.matches || Math.abs(left - start) < 1 ? 0 : speed;
		if (!duration) {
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
		update(duration);
		schedule();
	}
	// The original strip moved focus one article at a time. Keep native
	// links and Enter behavior while revealing the full card on each move.
	const articleTitle = ':scope > .sow-carousel-item-title > a[href]';
	const articleImage = ':scope > .sow-carousel-thumbnail > a[href]';
	// Appended batches come from a separate WordPress request. Its first
	// article may already be in another carousel on this page.
	function labelArticles(cards: HTMLElement[]) {
		if (!classicPost) return;
		const reserved = new Set<string>();
		const doc = host.ownerDocument;
		for (const card of cards) {
			const title = card.querySelector<HTMLElement>(articleTitle);
			const base = title && /^(sow-carousel-id-\d+)(?:-\d+)?$/.exec(title.id)?.[1];
			if (!title || !base) continue;
			const oldId = title.id;
			let copy = 2;
			let id = oldId;
			let owner = doc.getElementById(id);
			while ((owner && owner !== title) || reserved.has(id)) {
				id = base + '-' + copy++;
				owner = doc.getElementById(id);
			}
			reserved.add(id);
			if (oldId === id) continue;
			title.id = id;
			const image = card.querySelector(articleImage);
			if (image?.getAttribute('aria-labelledby') === oldId) {
				image.setAttribute('aria-labelledby', id);
			}
		}
	}
	labelArticles(items);

	function focusArticle(target: number, from: HTMLElement) {
		const card = items[target];
		if (!card || from.ownerDocument.activeElement !== from) return;
		const thumbnail = from.parentElement?.classList.contains('sow-carousel-thumbnail');
		const image = card.querySelector<HTMLElement>(articleImage);
		const title = card.querySelector<HTMLElement>(articleTitle);
		const link =
			thumbnail && image && !image.classList.contains('sow-carousel-default-thumbnail')
				? image
				: (title ?? image);
		if (!link) return;
		const start = Math.max(Math.min(index, target), target - options.visible + 1);
		if (start !== index) go(start, true);
		if (from.ownerDocument.activeElement === from) {
			link.focus({ preventScroll: true });
			// The previous card may have been kept interactive while focused.
			update();
		}
	}
	async function loadMore(focus?: HTMLElement, preload = false) {
		if (!hasMore || !source || !more || !track || loading || signal.aborted) return;
		const previousIndex = index;
		const firstNew = items.length;
		if (preload) prefetched = page + 1;
		if (fixedCrop && !preload && more.ownerDocument.activeElement === more) {
			track.focus({ preventScroll: true });
			focus = track;
		}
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
					isHTML(node) && node.classList.contains('sow-carousel-item'),
			);
			page = nextPage;
			hasMore = Boolean(result.more);
			items.push(...added);
			labelArticles(added);
			track.append(...added);
			resize();
			if (!preload && index === previousIndex && added.length) {
				if (focus) focusArticle(firstNew, focus);
				else go(position(previousIndex, 1, options.step, options.last, false));
			}
		} catch {
			// A failed preload can still be retried from the last card.
			if (!signal.aborted && !preload) hasMore = false;
		} finally {
			loading = false;
			host.removeAttribute('aria-busy');
			if (!signal.aborted) {
				update();
				schedule();
				if (more.hidden && more.ownerDocument.activeElement === more)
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
		if (!track) return;
		if (fixedCrop) {
			fixed = thumbnailWindow(
				track.clientWidth,
				thumbnail,
				parseFloat(getComputedStyle(track).columnGap),
			);
		} else if (
			Number.isFinite(thumbnail) &&
			thumbnail > 0 &&
			!responsive.desktop?.slides_to_show
		) {
			defaults.visible = Math.min(24, Math.max(1, Math.floor(host.clientWidth / thumbnail)));
		}
		const landscape = (!classicItems && !classicPost) || innerWidth > innerHeight;
		options = geometry(
			responsive,
			innerWidth,
			items.length,
			defaults,
			fixed,
			navigation,
			landscape,
		);
		if (settings.kind) {
			settings.small = mobile.matches ? '1' : '0';
			settings.alwaysShow =
				(mobile.matches ? settings.mobileNav : settings.desktopNav) || '0';
		}
		let slots = options.visible;
		if (classicItems) {
			options.last = finalStop(items.length, options.visible, options.step, loop);
			// Standard rows keep their assigned width when there are too few
			// items to fill the available slots. Only actual items can receive focus.
			if (!options.last) {
				slots = geometry(
					responsive,
					innerWidth,
					24,
					defaults,
					undefined,
					navigation,
					landscape,
				).visible;
			}
			slot = Math.ceil(track.getBoundingClientRect().width / slots);
			host.style.setProperty('--sow-item-width', slot + 'px');
			track.style.justifyContent = slots > items.length ? 'center' : '';
		}
		host.style.setProperty('--sow-visible', String(slots));
		if (controls) {
			// Classic keeps the title row aligned even when all items fit.
			controls.hidden = !options.last && (!settings.sowClassic || hasMore || !previous);
			if (previous) previous.hidden = !options.arrows;
			if (next) next.hidden = !options.arrows;
			if (classicPost) {
				const space = (previous && !previous.hidden ? 40 : 0) + (pause ? 20 : 0);
				region.style.setProperty('--sow-nav-reserve', (controls.hidden ? 0 : space) + 'px');
				region.dataset.controls = '1';
			}
			const list = controls.querySelector<HTMLOListElement>('.sow-carousel-dots');
			if (list && classicItems) list.hidden = !options.last || !options.dots;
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
				if (item)
					item.hidden = !options.dots || n !== pageStart(n, options.step, options.last);
			});
		}
		go(index, true);
	}
	host.addEventListener(
		'sowb:goto',
		(event) => {
			if (event.target !== host) return;
			const target = (event as CustomEvent<{ index: number }>).detail?.index;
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
				media.sound(trigger);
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
				isHTML(event.target) &&
				event.target.matches('.sow-slide-control') &&
				event.target.closest('[data-sow-slides]') === host
			) {
				event.preventDefault();
				event.target.click();
				return;
			}
			if (event.defaultPrevented || event.ctrlKey || event.altKey || event.metaKey) return;
			if (event.target !== track) {
				const from = event.target;
				if (
					!fixedCrop ||
					event.shiftKey ||
					event.isComposing ||
					(event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') ||
					!isHTML(from) ||
					from.isContentEditable ||
					!from.matches('a[href]')
				)
					return;
				const card = from.closest<HTMLElement>('.sow-carousel-item');
				if (
					!card ||
					card.parentElement !== track ||
					(card.querySelector(articleTitle) !== from &&
						card.querySelector(articleImage) !== from)
				)
					return;
				const current = items.indexOf(card);
				if (current < 0) return;
				event.preventDefault();
				const step = event.key === 'ArrowRight' ? direction : -direction;
				if (step > 0 && current === items.length - 1 && hasMore) void loadMore(from);
				else focusArticle(position(current, step, 1, items.length - 1, loop), from);
				return;
			}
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
				const offset = Math.abs(track.scrollLeft);
				const atEnd = offset > 0 && offset >= track.scrollWidth - track.clientWidth - 1;
				const current =
					fixed && atEnd
						? options.last
						: Math.min(options.last, trailing + Math.round(offset / distance()));
				if (index !== current) {
					if (trailing) {
						go(current, true);
						return;
					}
					// Native swipes and horizontal scrolling have no Next click.
					// Request just one page as the visitor reaches the last cards.
					const preload =
						classicPost &&
						hasMore &&
						!loading &&
						prefetched <= page &&
						current > index &&
						current >= options.last - 1;
					index = current;
					if (preload) void loadMore(undefined, true);
					else update();
					schedule();
				}
			});
		},
		{ passive: true, signal },
	);
	track.addEventListener('pointerdown', stopAnimation, { passive: true, signal });
	region.addEventListener(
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
		region.addEventListener(
			'mouseenter',
			() => {
				hover = true;
				schedule();
			},
			{ signal },
		);
		region.addEventListener(
			'mouseleave',
			() => {
				hover = false;
				schedule();
			},
			{ signal },
		);
	}
	// Consent plugins can insert a player only after user interaction.
	track.addEventListener(
		'load',
		(event) => {
			if (
				isHTML(event.target) &&
				event.target.localName === 'iframe' &&
				event.target.closest('[data-sow-slides]') === host
			)
				update();
		},
		{ capture: true, signal },
	);
	const monitor = new IntersectionObserver((entries) => {
		visible = entries[0].isIntersecting;
		update();
		schedule();
	});
	monitor.observe(host);
	// A breakpoint can change the height of the observed slider itself.
	// Finish this layout pass first and coalesce changes from the other
	// observed slide surfaces before measuring and writing the next state.
	let resizeFrame: number | undefined;
	const observer = new ResizeObserver(() => {
		if (signal.aborted || resizeFrame !== undefined) return;
		resizeFrame = requestAnimationFrame(() => {
			resizeFrame = undefined;
			if (!signal.aborted && host.isConnected) resize();
		});
	});
	observer.observe(host);
	if (classicPost) observer.observe(track);
	if (dynamicHeight) {
		track.style.alignItems = 'flex-start';
		items.forEach((item) => {
			observer.observe(item);
			if (classicItems) {
				// A stretched item itself does not resize as its content loads.
				for (const child of item.children) observer.observe(child);
			}
		});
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
	// WebKit can dispatch window.resize just before its media queries
	// change. A fixed-width parent won't deliver another size observation.
	mobile.addEventListener('change', resize, { signal });
	window.addEventListener('resize', resize, { passive: true, signal });
	signal.addEventListener('abort', () => {
		observer.disconnect();
		if (resizeFrame !== undefined) cancelAnimationFrame(resizeFrame);
		monitor.disconnect();
		if (trailing) items.forEach((item) => item.classList.remove('sow-carousel-trailing'));
		clearTimeout(timer);
		stopAnimation();
		cancelAnimationFrame(scrollFrame);
	});
	host.dataset.ready = '1';
	resize();
}
