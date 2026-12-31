interface LatLng {
	lat: number;
	lng: number;
}
interface Marker {
	place: string;
	info?: string;
	infoMaxWidth?: number;
	icon?: string;
}
type RouteOptions = {
	origin: string;
	destination: string;
	travelMode: string;
	avoidTolls: boolean;
	avoidHighways: boolean;
	preserveViewport: boolean;
	optimizeWaypoints: boolean;
	waypoints: { location: string; stopover: boolean }[];
};
interface MapOptions {
	address: string;
	apiKey: string;
	static: boolean;
	staticSource?: string;
	zoom: number;
	mobileZoom: number;
	breakpoint: number;
	markerAtCenter: boolean;
	markerIcon: string;
	markerPositions: Marker[];
	markersDraggable: boolean;
	markerInfoMultiple: boolean;
	markerInfoDisplay: string;
	gestureHandling: string;
	disableUi: boolean;
	mapId: string;
	mapStyles: unknown[];
	styledMapName?: string;
	directions?: RouteOptions;
	locationControl?: { label: string; busy: string; done: string; error: string };
	contact?: boolean;
	loadError?: string;
}
type MapPoint = { lat: number | (() => number); lng: number | (() => number) };
interface MapView {
	addListener?(name: string, fn: (event: { latLng?: MapPoint }) => void): { remove(): void };
	mapTypes?: { set(id: string, style: unknown): void };
	setMapTypeId?(id: string): void;
	fitBounds(bounds: unknown): void;
	setZoom(zoom: number): void;
	setCenter(point: LatLng): void;
}
interface MapsLibrary {
	importLibrary?(name: string): Promise<any>;
	Map: new (node: Element, settings: object) => MapView;
	StyledMapType?: new (rules: unknown[], config: { name: string }) => unknown;
	InfoWindow: new (options: object) => { open(options: object): void; close(): void };
	Marker?: new (options: object) => { addListener(event: string, fn: () => void): void };
	Geocoder: new () => {
		geocode(options: {
			address: string;
		}): Promise<{ results: { geometry: { location: LatLng } }[] }>;
	};
	LatLngBounds: new () => { extend(value: LatLng): void };
}

declare global {
	interface Window {
		google?: { maps: MapsLibrary };
		sowbMapLoaded?: () => void;
	}
}

let loading: Promise<MapsLibrary> | undefined;
function load(key: string): Promise<MapsLibrary> {
	if (window.google?.maps?.Map) return Promise.resolve(window.google.maps);
	if (loading) return loading;
	loading = new Promise((resolve, reject) => {
		const script = document.createElement('script');
		const callback = 'sowbMapLoaded';
		window.sowbMapLoaded = () => {
			delete window.sowbMapLoaded;
			const maps = window.google?.maps;
			if (maps?.Map) resolve(maps);
			else reject();
		};
		script.src =
			'https://maps.googleapis.com/maps/api/js?' +
			new URLSearchParams({ key, loading: 'async', callback, libraries: 'geometry,marker' });
		script.async = true;
		script.onerror = () => {
			delete window.sowbMapLoaded;
			loading = undefined;
			reject();
		};
		document.head.append(script);
	});
	return loading;
}
function valid(point: LatLng) {
	return (
		Number.isFinite(point?.lat) &&
		Number.isFinite(point?.lng) &&
		Math.abs(point.lat) <= 90 &&
		Math.abs(point.lng) <= 180
	);
}
function coords(value: string): LatLng | undefined {
	const parts = value.replace(/[()]/g, '').split(',');
	if (parts.length !== 2 || parts.some((part) => !part.trim())) return;
	const [lat, lng] = parts.map(Number);
	if (Math.abs(lat) <= 90 && Math.abs(lng) <= 180) return { lat, lng };
}
function size(host: HTMLElement, options: MapOptions) {
	return host.offsetWidth <= options.breakpoint ? options.mobileZoom : options.zoom;
}
function publicURL(url: string) {
	const target = new URL(url, location.href);
	return ['https:', 'http:'].includes(target.protocol) ? target.href : '';
}
function details(content: string): Element {
	const output = document.createElement('div');
	const source = new DOMParser().parseFromString(content, 'text/html');
	const transfer = (from: Node, to: Node) => {
		for (const child of from.childNodes) {
			if (child instanceof Text) {
				to.appendChild(document.createTextNode(child.data));
				continue;
			}
			if (!(child instanceof HTMLElement)) continue;
			if (
				!['P', 'STRONG', 'EM', 'A', 'UL', 'LI', 'OL', 'BR', 'B', 'I', 'H3', 'H4'].includes(
					child.tagName,
				)
			) {
				transfer(child, to);
				continue;
			}
			const node = document.createElement(child.localName);
			if (
				node instanceof HTMLAnchorElement &&
				child instanceof HTMLAnchorElement &&
				child.href
			) {
				node.href = publicURL(child.href);
				node.rel = 'noopener noreferrer';
			}
			transfer(child, node);
			to.appendChild(node);
		}
	};
	transfer(source.body, output);
	return output;
}
async function markerFactory(
	maps: MapsLibrary,
	map: MapView,
	options: MapOptions,
	signal: AbortSignal,
) {
	const library =
		options.mapId && maps.importLibrary ? await maps.importLibrary('marker') : undefined;
	let geocoder: InstanceType<MapsLibrary['Geocoder']> | undefined;
	const locate = async (place: string) => {
		const literal = coords(place);
		if (literal) return literal;
		geocoder ??= new maps.Geocoder();
		return (await geocoder.geocode({ address: place })).results[0]?.geometry.location;
	};
	let current: { close(): void } | undefined;
	return async (node: Marker, initial?: LatLng) => {
		const position = initial || (await locate(node.place));
		if (!position || signal.aborted) return;
		const icon = node.icon || options.markerIcon;
		const settings = { position, map, title: node.place };
		let marker;
		if (library?.AdvancedMarkerElement) {
			marker = new library.AdvancedMarkerElement({
				...settings,
				gmpDraggable: options.markersDraggable,
				gmpClickable: !!node.info,
			});
			if (icon) {
				const image = document.createElement('img');
				image.src = publicURL(icon);
				image.alt = '';
				marker.replaceChildren(image);
			}
		} else if (maps.Marker) {
			marker = new maps.Marker({
				...settings,
				draggable: options.markersDraggable,
				icon: icon ? publicURL(icon) : undefined,
			});
		}
		if (marker)
			signal.addEventListener(
				'abort',
				() => {
					if (typeof marker.setMap === 'function') marker.setMap(null);
					else marker.map = null;
				},
				{ once: true },
			);
		if (marker && node.info) {
			const info = new maps.InfoWindow({
				content: details(node.info),
				maxWidth: node.infoMaxWidth || undefined,
			});
			const open = () => {
				if (!options.markerInfoMultiple) current?.close();
				current = info;
				info.open({ map, anchor: marker, shouldFocus: false });
			};
			if (options.markerInfoDisplay === 'always') open();
			marker.addListener('click', open);
			if (options.markerInfoDisplay === 'mouseover') {
				if (marker instanceof HTMLElement)
					marker.addEventListener('mouseenter', open, { signal });
				else marker.addListener('mouseover', open);
			}
		}
		return marker;
	};
}
async function route(
	maps: MapsLibrary,
	map: MapView,
	directions: RouteOptions,
	signal: AbortSignal,
) {
	const library = await maps.importLibrary?.('routes');
	if (!library?.Route) return;
	const {
		origin,
		destination,
		travelMode,
		avoidHighways,
		avoidTolls,
		optimizeWaypoints,
		waypoints,
	} = directions;
	const request = {
		origin,
		destination,
		travelMode,
		fields: ['path'],
		routeModifiers: { avoidHighways, avoidTolls },
		intermediates: waypoints.map((point) => ({
			location: point.location,
			via: !point.stopover,
		})),
		optimizeWaypointOrder: optimizeWaypoints,
	};
	const response = await library.Route.computeRoutes(request);
	const first = response.routes?.[0];
	if (!first || signal.aborted) return;
	for (const polyline of first.createPolylines()) polyline.setMap(map);
	if (!directions.preserveViewport) {
		const area = new maps.LatLngBounds();
		for (const point of first.path) area.extend(point);
		map.fitBounds(area);
	}
}
function locationControl(
	host: HTMLElement,
	labels: MapOptions['locationControl'],
	recenter: (point: LatLng) => boolean,
	signal: AbortSignal,
	field?: HTMLInputElement,
) {
	if (!labels || !navigator.geolocation || host.closest('.soprem-map, .soprem-map-preview'))
		return;
	const controls = host.ownerDocument.createElement('div');
	controls.className = 'sow-map-location';
	const button = host.ownerDocument.createElement('button');
	button.type = 'button';
	button.textContent = labels.label;
	const status = host.ownerDocument.createElement('span');
	status.setAttribute('role', 'status');
	controls.append(button, ' ', status);
	host.after(controls);
	signal.addEventListener('abort', () => controls.remove(), { once: true });
	let original: string | undefined;
	const finish = (position?: GeolocationPosition) => {
		if (signal.aborted || !host.isConnected) return;
		if (field && field.value !== original) {
			status.textContent = '';
			button.disabled = false;
			return;
		}
		const coords = position?.coords;
		const moved = coords && recenter({ lat: coords.latitude, lng: coords.longitude });
		status.textContent = moved ? labels.done : labels.error;
		button.disabled = false;
	};
	button.addEventListener(
		'click',
		() => {
			if (button.disabled) return;
			button.disabled = true;
			original = field?.value;
			status.textContent = labels.busy;
			try {
				navigator.geolocation.getCurrentPosition(finish, () => finish(), {
					timeout: 15000,
				});
			} catch {
				finish();
			}
		},
		{ signal },
	);
}

/** A contact map only receives the address when its own preview button is pressed. */
function contactPreview(
	host: HTMLElement,
	button: HTMLButtonElement,
	options: MapOptions,
	signal: AbortSignal,
) {
	const field = host.previousElementSibling;
	const prompt = host.querySelector<HTMLElement>('.sow-map-consent');
	if (!prompt || !field?.matches('input.sow-google-map-autocomplete')) return;
	const input = field as HTMLInputElement;
	const status = host.ownerDocument.createElement('span');
	status.setAttribute('role', 'status');
	prompt.append(status);
	let view: AbortController | undefined;
	let marking = false;
	const reset = () => {
		if (marking) return;
		view?.abort();
		prompt.hidden = false;
		button.disabled = false;
		status.textContent = '';
	};
	const supply = ({ lat, lng }: LatLng, pin = false) => {
		if (!valid({ lat, lng })) return false;
		input.value = [lat.toFixed(5), lng.toFixed(5)].join(', ');
		marking = pin;
		input.dispatchEvent(new Event('input', { bubbles: true }));
		marking = false;
		input.dispatchEvent(new Event('change', { bubbles: true }));
		return true;
	};
	locationControl(host, options.locationControl, supply, signal, input);
	input.addEventListener('input', reset, { signal });
	signal.addEventListener(
		'abort',
		() => {
			reset();
			status.remove();
		},
		{ once: true },
	);
	button.addEventListener(
		'click',
		() => {
			const address = input.value.trim();
			if (!address) return input.focus();
			if (button.disabled) return;
			button.disabled = true;
			status.textContent = '';
			view = new AbortController();
			const session = view.signal;
			prepare(host, { ...options, address }, session, (point) => supply(point, true)).catch(
				() => {
					if (session.aborted) return;
					reset();
					status.textContent = options.loadError ?? '';
				},
			);
		},
		{ signal },
	);
}

async function prepare(
	host: HTMLElement,
	options: MapOptions,
	signal: AbortSignal,
	pick?: (point: LatLng) => void,
) {
	const fallback = host.querySelector<HTMLElement>('.sow-map-fallback');
	const consent = host.querySelector<HTMLElement>('.sow-map-consent');
	const width = host.offsetWidth;
	if (options.static) {
		const image = document.createElement('img');
		image.alt = options.address;
		const params = new URLSearchParams({
			key: options.apiKey,
			center: options.address,
			zoom: String(size(host, options)),
			scale: '2',
			size:
				Math.max(1, Math.min(640, width)) +
				'x' +
				Math.max(1, Math.min(640, host.offsetHeight)),
		});
		const pins = options.markerPositions.map((point) => point.place);
		if (options.markerAtCenter) pins.push(options.address);
		if (pins.length) params.set('markers', pins.join('|'));
		image.src = options.staticSource
			? publicURL(options.staticSource)
			: 'https://maps.googleapis.com/maps/api/staticmap?' + params;
		await image.decode();
		if (signal.aborted) return;
		fallback?.querySelector('img')?.remove();
		const link = fallback?.querySelector('a');
		if (link) {
			const label = document.createElement('span');
			label.textContent = link.textContent;
			image.alt = '';
			link.classList.add('sow-map-static');
			link.replaceChildren(image, label);
		} else fallback?.prepend(image);
		if (consent) consent.hidden = true;
		return;
	}
	const maps = await load(options.apiKey);
	if (signal.aborted) return;
	const location =
		coords(options.address) ||
		(await new maps.Geocoder().geocode({ address: options.address })).results[0]?.geometry
			.location;
	if (!location && pick) throw Error();
	if (!location || signal.aborted) return;
	const canvas = document.createElement('div');
	canvas.className = 'sow-map-live';
	host.prepend(canvas);
	const styleName = options.styledMapName?.trim() || '';
	const Style = !options.mapId && styleName && options.mapStyles?.length && maps.StyledMapType;
	const map = new maps.Map(canvas, {
		center: location,
		zoom: size(host, options),
		gestureHandling: options.gestureHandling,
		disableDefaultUI: options.disableUi,
		...(options.mapId
			? { mapId: options.mapId }
			: Style
				? {
						mapTypeControlOptions: {
							mapTypeIds: ['roadmap', 'satellite', 'hybrid', 'terrain', 'sow-styled'],
						},
					}
				: { styles: options.mapStyles }),
	});
	if (Style && map.mapTypes && map.setMapTypeId) {
		const style = new Style(options.mapStyles, { name: styleName });
		map.mapTypes.set('sow-styled', style);
		map.setMapTypeId('sow-styled');
	}
	if (consent) consent.hidden = true;
	if (fallback) fallback.hidden = true;
	let zoom = size(host, options);
	const observer = new ResizeObserver(() => {
		const next = size(host, options);
		if (next !== zoom) {
			zoom = next;
			map.setZoom(zoom);
		}
	});
	observer.observe(host);
	signal.addEventListener('abort', () => {
		observer.disconnect();
		canvas.remove();
	});
	const pins = options.markerPositions.slice(0, 200);
	const create = await markerFactory(maps, map, options, signal);
	const centerMarker = options.markerAtCenter
		? await create({ place: options.address }, location)
		: undefined;
	if (signal.aborted) return;
	function recenter(point: LatLng) {
		if (signal.aborted || !valid(point)) return false;
		map.setCenter(point);
		if (centerMarker) {
			if (typeof centerMarker.setPosition === 'function') centerMarker.setPosition(point);
			else centerMarker.position = point;
		}
		return true;
	}
	if (pick) {
		const select = (event: { latLng?: MapPoint }) => {
			const source = event.latLng || centerMarker?.position;
			if (!source || signal.aborted || !host.isConnected) return;
			const point = {
				lat: typeof source.lat === 'function' ? source.lat() : source.lat,
				lng: typeof source.lng === 'function' ? source.lng() : source.lng,
			};
			if (recenter(point)) pick(point);
		};
		const click = map.addListener?.('click', select);
		const drag = centerMarker?.addListener?.('dragend', select);
		signal.addEventListener(
			'abort',
			() => {
				click?.remove?.();
				drag?.remove?.();
			},
			{ once: true },
		);
	} else locationControl(host, options.locationControl, recenter, signal);
	host.dispatchEvent(
		new CustomEvent('sowb:map', {
			bubbles: true,
			detail: { map, signal, centerMarker, recenter },
		}),
	);
	await Promise.allSettled(pins.map((pin) => create(pin)));
	if (!signal.aborted && options.directions) await route(maps, map, options.directions, signal);
}
export function map(host: HTMLElement, signal: AbortSignal) {
	let options: MapOptions;
	try {
		options = JSON.parse(host.dataset.options || '{}');
	} catch {
		return;
	}
	const button = host.querySelector<HTMLButtonElement>('.sow-map-load');
	if (options.contact && options.apiKey && button)
		return contactPreview(host, button, options, signal);
	if ((!options.apiKey && !(options.static && options.staticSource)) || !options.address) {
		if (button) button.hidden = true;
		return;
	}
	const start = () => {
		if (button) button.disabled = true;
		prepare(host, options, signal).catch(() => {
			if (button) button.disabled = false;
			host.dispatchEvent(new CustomEvent('sowb:map-error', { bubbles: true }));
		});
	};
	if (button) button.addEventListener('click', start, { signal });
	else {
		const observer = new IntersectionObserver(
			(entries) => {
				if (entries.some((entry) => entry.isIntersecting)) {
					observer.disconnect();
					start();
				}
			},
			{ rootMargin: '150px' },
		);
		observer.observe(host);
		signal.addEventListener('abort', () => observer.disconnect());
	}
}
