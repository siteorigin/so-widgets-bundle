import { dialogCommand, localHistory } from './form-extensions.ts';
import { StockPicker } from './stock.tsx';
import { stockEndpoint } from './stock-data.ts';
import type { Definition, Instance } from './model.ts';
import { object, scalar, humanize, mediaId } from './model.ts';
import { Autocomplete, RelativeInputs } from './query.tsx';
const { useEffect, useState } = wp.element;
const { Modal, Spinner } = wp.components;

export type MediaItem = {
	id: number;
	url: string;
	width?: number;
	height?: number;
	alt?: string;
	type?: string;
	title?: string;
	filename?: string;
};
type PickerProps = {
	descriptionId?: string;
	id: string;
	label: string;
	field: Definition;
	value: unknown;
	change: (value: unknown) => void;
};

export function filePicker(
	multi: boolean,
	field: Definition,
	change: (items: MediaItem[]) => void,
) {
	const frame = wp.media({
		title: multi
			? field.choose || wp.i18n.__('Add files', 'so-widgets-bundle')
			: wp.i18n.__('Select a file', 'so-widgets-bundle'),
		multiple: multi ? 'add' : false,
		library:
			field.library === 'all' || field.library === '*'
				? {}
				: {
						type:
							field.library === 'application/json'
								? ['application/json', 'text/plain']
								: field.library || 'image',
					},
		button: {
			text: multi
				? field.update || wp.i18n.__('Add files', 'so-widgets-bundle')
				: wp.i18n.__('Use this file', 'so-widgets-bundle'),
		},
	});
	frame.on('select', () => {
		const selection = frame.state().get('selection').toJSON() as MediaItem[];
		if (selection.length) change(selection);
	});
	frame.on('close', () => setTimeout(() => frame.remove(), 0));
	frame.open();
}
export function MultipleMedia({
	descriptionId,
	field,
	add,
}: {
	field: Definition;
	add: (items: MediaItem[]) => void;
	descriptionId?: string;
}) {
	if (!window.sowbConfig.media || !wp.media) return null;
	return (
		<button
			type="button"
			className="sowb-button"
			aria-describedby={descriptionId}
			onClick={() => filePicker(true, field, add)}
		>
			{field.choose || field.label || wp.i18n.__('Add images', 'so-widgets-bundle')}
		</button>
	);
}

function localMedia(value: string): boolean {
	if (!value) return false;
	try {
		return new URL(value, location.href).origin === location.origin;
	} catch {
		return false;
	}
}

type LibraryRecord = {
	id: number;
	title?: { rendered?: string };
	mime_type?: string;
	source_url?: string;
	media_details?: { sizes?: { thumbnail?: { source_url?: string } } };
};

/** Look up only the selected files. Repeated items and sorting reuse the same request. */
export function useMediaHints(ids: number[]) {
	const selected = [...new Set(ids)].sort((a, b) => a - b).join(',');
	const [hints, setHints] = useState<Record<number, { caption: string; src: string }>>({});
	useEffect(() => {
		if (!selected) return;
		const controller = new AbortController();
		const signal = controller.signal;
		const batches = selected.split(',');
		const lookup = async () => {
			for (let at = 0; at < batches.length && !signal.aborted; at += 80) {
				const group = batches.slice(at, at + 80);
				const path =
					'/wp/v2/media?include=' +
					group.join(',') +
					'&per_page=' +
					group.length +
					'&_fields=id,title,mime_type,source_url,media_details.sizes.thumbnail';
				const media = await wp.apiFetch<LibraryRecord[]>({ path, signal });
				if (signal.aborted) return;
				const found: typeof hints = {};
				for (const item of media) {
					if (!group.includes(mediaId(item.id))) continue;
					const thumb =
						item.media_details?.sizes?.thumbnail?.source_url ||
						(item.mime_type?.startsWith('image/') && item.source_url) ||
						'';
					const caption = scalar(item.title?.rendered)
						.replace(/<[^>]*>/g, '')
						.trim();
					found[item.id] = { caption, src: localMedia(thumb) ? thumb : '' };
				}
				setHints((current) => ({ ...current, ...found }));
			}
		};
		// An unavailable file keeps its ID and can be moved or removed.
		void lookup().catch(() => {});
		return () => controller.abort();
	}, [selected]);
	return hints;
}

export function MediaPicker({
	descriptionId,
	id,
	label,
	value,
	field,
	fallback,
	change,
	select,
}: PickerProps & { fallback: string; select: (file: MediaItem) => void }) {
	const numeric = /^\d+$/.test(scalar(value));
	const selected = mediaId(value);
	const url = fallback || (!numeric ? scalar(value) : '');
	const [thumbnail, setThumbnail] = useState('');
	const [search, setSearch] = useState(false);
	const available =
		(!field.library || field.library === 'image') &&
		field.image_search !== false &&
		!!stockEndpoint(window.sowbConfig, window.location.href);
	const [error, setError] = useState('');
	function choose(file: MediaItem) {
		if (
			field.library === 'application/json' &&
			!/\.json(?:$|[?#])/i.test(file.filename || file.url)
		) {
			setError(wp.i18n.__('Select a JSON animation file.', 'so-widgets-bundle'));
			return;
		}
		setError('');
		select(file);
	}
	useEffect(() => {
		setThumbnail('');
		if (!selected || (field.library && field.library !== 'image') || url) return;
		const controller = new AbortController();
		const path = '/wp/v2/media/' + selected + '?_fields=source_url,media_details';
		wp.apiFetch<{
			source_url: string;
			media_details: { sizes?: { thumbnail?: { source_url: string } } };
		}>({ path, signal: controller.signal })
			.then((media) => {
				if (!controller.signal.aborted)
					setThumbnail(
						media.media_details.sizes?.thumbnail?.source_url || media.source_url,
					);
			})
			.catch(() => {});
		return () => controller.abort();
	}, [selected, url, field.library]);
	const src = thumbnail || url;
	return (
		<div className="sowb-media">
			{error && <p role="alert">{error}</p>}
			{(!field.library || field.library === 'image') && localMedia(src) && (
				<img src={src} alt="" loading="lazy" />
			)}
			<div className="sowb-controls">
				{window.sowbConfig.media && wp.media && (
					<button
						type="button"
						className="sowb-button"
						onClick={() => filePicker(false, field, (items) => choose(items[0]))}
					>
						{wp.i18n.__('Media Library', 'so-widgets-bundle')}
					</button>
				)}
				{available && (
					<button type="button" className="sowb-button" onClick={() => setSearch(true)}>
						{field.image_search || wp.i18n.__('Image Search', 'so-widgets-bundle')}
					</button>
				)}
				{(url || numeric) && (
					<button type="button" className="sowb-action" onClick={() => change('')}>
						{wp.i18n.__('Remove', 'so-widgets-bundle')}
					</button>
				)}
			</div>
			{available && search && <StockPicker select={choose} close={() => setSearch(false)} />}
			<input
				type="text"
				id={id}
				aria-describedby={descriptionId}
				aria-label={label}
				placeholder={
					selected
						? wp.i18n.sprintf(
								wp.i18n.__('Media #%d', 'so-widgets-bundle'),
								Number(value),
							)
						: wp.i18n.__('File URL or media ID', 'so-widgets-bundle')
				}
				onChange={(e) => {
					setError('');
					change(e.target.value);
				}}
				value={url || (numeric && !selected ? scalar(value) : '')}
			/>
		</div>
	);
}

type Glyph = [string, string[]] | string;
type Family = Record<string, Glyph>;
const families = new Map<string, Family>();
const names: Record<string, string> = {
	'sow-fas': 'Solid',
	'sow-fab': 'Brands',
	'sow-far': 'Regular',
};
function decode(value: string): string {
	const match = value.match(/^&#x([a-f0-9]+);?$/i);
	return match ? String.fromCodePoint(parseInt(match[1], 16)) : value;
}
function variant(style: string) {
	return names[style] || humanize(style.replace('sowm-', ''));
}
function token(family: string, name: string, style: string) {
	return [family, style, name].filter(Boolean).join('-');
}
export function IconPicker({ value, id, label, change }: PickerProps) {
	const [open, setOpen] = useState(false);
	const [query, setQuery] = useState('');
	const [selected, setSelected] = useState('');
	const [count, setCount] = useState(96);
	const { icons, families: fonts, iconLibraries, iconStyles } = window.sowbConfig;
	const [family, setFamily] = useState(() => {
		const stored = scalar(value).split('-')[0];
		return Object.hasOwn(fonts, stored) ? stored : Object.keys(fonts)[0] || '';
	});
	const styleLabel = (style: string) => iconStyles?.[family]?.[style] || variant(style);
	const [library, setLibrary] = useState<Family>({});
	const [error, setError] = useState(false);

	useEffect(() => {
		setError(false);
		if (!open || !Object.hasOwn(fonts, family)) return;
		const existing = iconLibraries?.[family] || families.get(family);
		if (existing) {
			setLibrary(existing);
			return;
		}
		const controller = new AbortController();
		setLibrary({});
		fetch(icons + encodeURIComponent(family) + '.json', { signal: controller.signal })
			.then((response) => {
				if (!response.ok) throw Error();
				return response.json() as Promise<Family>;
			})
			.then((data) => {
				if (!controller.signal.aborted) {
					families.set(family, data);
					setLibrary(data);
				}
			})
			.catch(() => {
				if (!controller.signal.aborted) setError(true);
			});
		return () => controller.abort();
	}, [family, open, fonts, icons, iconLibraries]);
	const styles = new Set<string>();
	const options = Object.entries(library).flatMap(([name, glyph]) => {
		const [character, modes] = typeof glyph === 'string' ? [glyph, ['']] : glyph;
		return modes.flatMap((style) => {
			if (style) styles.add(style);
			if (
				(selected && style !== selected) ||
				!name.toLowerCase().includes(query.toLowerCase().trim().replaceAll(' ', '-'))
			)
				return [];
			return [
				{ value: token(family, name, style), style, name, character: decode(character) },
			];
		});
	});
	return (
		<>
			<div className="sowb-controls">
				<button
					type="button"
					className="sowb-button"
					id={id}
					disabled={!family}
					onClick={() => setOpen(true)}
				>
					{scalar(value)
						? wp.i18n.__('Replace icon', 'so-widgets-bundle')
						: wp.i18n.__('Choose icon', 'so-widgets-bundle')}
				</button>
				{scalar(value) && (
					<button type="button" className="sowb-action" onClick={() => change('')}>
						{wp.i18n.__('Clear', 'so-widgets-bundle')}
					</button>
				)}
			</div>
			{scalar(value) && <p className="sowb-helper">{humanize(scalar(value))}</p>}
			{open && (
				<Modal
					className="sowb-icon-modal"
					overlayClassName="sowb-icon-overlay"
					title={label}
					onKeyDown={dialogCommand}
					onRequestClose={() => setOpen(false)}
				>
					<div className="sowb-controls" onKeyDown={localHistory}>
						<input
							type="search"
							value={query}
							aria-label={wp.i18n.__('Search icons', 'so-widgets-bundle')}
							placeholder={wp.i18n.__('Search icons', 'so-widgets-bundle')}
							onChange={(e) => {
								setQuery(e.target.value);
								setCount(96);
							}}
						/>
						<select
							aria-label={wp.i18n.__('Icon family', 'so-widgets-bundle')}
							value={family}
							onChange={(e) => {
								setFamily(e.target.value);
								setCount(96);
								setSelected('');
							}}
						>
							{Object.entries(fonts).map(([name, title]) => (
								<option key={name} value={name}>
									{title}
								</option>
							))}
						</select>
						{styles.size > 1 && (
							<select
								value={selected}
								aria-label={wp.i18n.__('Icon style', 'so-widgets-bundle')}
								onChange={(e) => setSelected(e.target.value)}
							>
								<option value="">
									{wp.i18n.__('All styles', 'so-widgets-bundle')}
								</option>
								{Array.from(styles).map((style) => (
									<option value={style} key={style}>
										{styleLabel(style)}
									</option>
								))}
							</select>
						)}
					</div>
					{error ? (
						<p role="alert">
							{wp.i18n.__(
								'The icon library could not be loaded.',
								'so-widgets-bundle',
							)}
						</p>
					) : !Object.keys(library).length ? (
						<Spinner />
					) : options.length === 0 ? (
						<p>{wp.i18n.__('No matching icons.', 'so-widgets-bundle')}</p>
					) : null}
					<div className="sowb-glyphs">
						{options.slice(0, count).map((glyph) => {
							const title = [humanize(glyph.name), styleLabel(glyph.style)]
								.filter(Boolean)
								.join(' · ');
							return (
								<button
									type="button"
									title={title}
									aria-label={title}
									aria-pressed={value === glyph.value}
									key={glyph.value}
									onClick={() => {
										change(glyph.value);
										setOpen(false);
									}}
								>
									<span
										className={'sow-icon-' + family + ' ' + glyph.style}
										data-sow-icon={glyph.character}
										aria-hidden="true"
									/>
								</button>
							);
						})}
					</div>
					{count < options.length && (
						<button
							type="button"
							className="sowb-button"
							onClick={() => setCount(count + 96)}
						>
							{wp.i18n.__('More icons', 'so-widgets-bundle')}
						</button>
					)}
				</Modal>
			)}
		</>
	);
}

export function DateRange({ value, change, field }: PickerProps) {
	const dates = object(value);
	const update = (next: Instance) =>
		change(
			typeof value === 'string' && (field.date_type || value.trimStart().startsWith('{'))
				? JSON.stringify(next)
				: next,
		);
	if (field.date_type === 'relative') {
		const relative: Instance = {
			...dates,
			from: { value: 0, unit: 'days', ...object(dates.from) },
			to: { value: 1, unit: 'days', ...object(dates.to) },
		};
		return (
			<RelativeInputs
				standalone
				relative={relative}
				setRelative={(key, part) =>
					update({ ...relative, [key]: { ...object(relative[key]), ...part } })
				}
			/>
		);
	}
	const specific = field.date_type === 'specific';
	const current: Instance = specific
		? {
				...dates,
				after: dates.after ?? dates.from ?? '',
				before: dates.before ?? dates.to ?? '',
			}
		: dates;
	const labels: Record<string, string> = specific
		? {
				after: wp.i18n.__('From date', 'so-widgets-bundle'),
				before: wp.i18n.__('Through date', 'so-widgets-bundle'),
			}
		: {
				from: wp.i18n.__('From', 'so-widgets-bundle'),
				to: wp.i18n.__('To', 'so-widgets-bundle'),
			};
	const edit = (key: string, date: string) => {
		const next = { ...current, [key]: date };
		if (specific) {
			delete next.from;
			delete next.to;
		}
		update(next);
	};
	return (
		<div className="sowb-controls">
			{Object.entries(labels).map(([key, name]) => (
				<label key={key}>
					{name}
					<input
						type="date"
						value={scalar(current[key])}
						onChange={(event) => edit(key, event.target.value)}
					/>
				</label>
			))}
		</div>
	);
}

type LinkResult = { id: number; title: string };

function links(options: string, query: string, selected: string, signal: AbortSignal) {
	const postId =
		Number(wp.data.select('core/editor')?.getCurrentPostId?.()) ||
		window.sowbConfig.postId ||
		0;
	const args = new URLSearchParams(options);
	args.set('query', query);
	args.set('postId', String(postId));
	if (selected) args.set('selected', selected);
	return wp.apiFetch<LinkResult[]>({ path: '/sowb/v2/links?' + args, signal });
}

/** Shared by the editor and by extensions rendering a PHP link field. */
export function LinkChoices({
	value,
	change,
	field,
}: Pick<PickerProps, 'value' | 'change' | 'field'>) {
	const details = wp.element.useRef<HTMLDetailsElement>(null);
	const [results, setResults] = useState<LinkResult[]>([]);
	const [chosen, setChosen] = useState<LinkResult>();
	const [query, setQuery] = useState('');
	const [status, setStatus] = useState('');
	const types = Array.isArray(field.post_types) ? field.post_types.join(',') : '';
	const pageOnly = types === 'page';
	const options = new URLSearchParams();
	if (types) options.set('postTypes', types);
	if (field.published_only) options.set('publishedOnly', 'true');
	const key = options.toString();
	const raw = scalar(value);
	const selected =
		field.readonly || field.single ? mediaId(raw.trim().replace(/^post:\s*/i, '')) : '';
	const active = selected && chosen && String(chosen.id) === selected ? chosen : undefined;

	useEffect(() => {
		if (!selected || active) return;
		const controller = new AbortController();
		links(key, '', selected, controller.signal)
			.then(([item]) => {
				if (!controller.signal.aborted && item && String(item.id) === selected)
					setChosen(item);
			})
			.catch(() => {
				/* Keep the saved value if the target cannot be selected. */
			});
		return () => controller.abort();
	}, [key, selected, active]);

	useEffect(() => {
		if (query.trim().length < 2) return;
		const controller = new AbortController();
		const timer = setTimeout(() => {
			links(key, query, '', controller.signal)
				.then((items) => {
					if (controller.signal.aborted) return;
					setResults(items);
					setStatus(items.length ? '' : wp.i18n.__('No matches', 'so-widgets-bundle'));
				})
				.catch(() => {
					if (!controller.signal.aborted)
						setStatus(
							wp.i18n.__(
								'Could not load suggestions. Try again.',
								'so-widgets-bundle',
							),
						);
				});
		}, 350);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	}, [key, query]);

	function search(next: string) {
		setQuery(next);
		setResults([]);
		setStatus(next.trim().length < 2 ? '' : wp.i18n.__('Searching…', 'so-widgets-bundle'));
	}
	function choose(item?: LinkResult) {
		setChosen(item);
		search('');
		change(item ? 'post: ' + item.id : '');
		if (details.current) {
			details.current.open = false;
			details.current.querySelector('summary')?.focus();
		}
	}

	return (
		<>
			{active && (
				<span className="sowb-helper">
					{active.title || wp.i18n.__('Untitled', 'so-widgets-bundle')}
				</span>
			)}
			{field.readonly && raw && (
				<button type="button" className="sowb-action" onClick={() => choose()}>
					{wp.i18n.__('Remove', 'so-widgets-bundle')}
				</button>
			)}
			<details ref={details} className="sowb-compact">
				<summary>
					{pageOnly
						? wp.i18n.__('Find a page', 'so-widgets-bundle')
						: wp.i18n.__('Find a page or post', 'so-widgets-bundle')}
				</summary>
				<input
					type="search"
					maxLength={256}
					aria-label={
						pageOnly
							? wp.i18n.__('Page title', 'so-widgets-bundle')
							: wp.i18n.__('Page or post title', 'so-widgets-bundle')
					}
					value={query}
					onChange={(e) => search(e.target.value)}
					onKeyDown={(event) => {
						if (event.key === 'Enter') {
							event.preventDefault();
							if (results.length === 1) choose(results[0]);
						}
					}}
				/>
				{status && (
					<span role="status" className="sowb-helper">
						{status}
					</span>
				)}
				<ul>
					{results.map((item) => (
						<li key={item.id}>
							<button
								type="button"
								className="sowb-action"
								onClick={() => choose(item)}
							>
								{item.title || wp.i18n.__('Untitled', 'so-widgets-bundle')}
							</button>
						</li>
					))}
				</ul>
			</details>
		</>
	);
}

export function LinkPicker({ value, change, id, label, field, descriptionId }: PickerProps) {
	return (
		<>
			<input
				id={id}
				aria-describedby={descriptionId}
				value={scalar(value)}
				placeholder={
					field.placeholder ||
					(field.readonly
						? wp.i18n.__('Select content', 'so-widgets-bundle')
						: wp.i18n.__('URL or post ID', 'so-widgets-bundle'))
				}
				aria-label={label}
				readOnly={field.readonly}
				onChange={(e) => {
					if (!field.readonly) change(e.target.value);
				}}
			/>
			<LinkChoices value={value} change={change} field={field} />
		</>
	);
}

/** While the old layout importer is open, WordPress may resize the hidden
 * Classic editor and accidentally focus its TinyMCE frame. A real focus
 * move to any other control, including the revealed editor, is respected. */
function keepImportFocus(host: HTMLElement) {
	const container = host.closest<HTMLElement>('.sowb-layout-importer');
	if (!container) return;
	const doc = host.ownerDocument;
	function restore(event: FocusEvent) {
		const control = event.target;
		if (!(control instanceof HTMLElement) || event.relatedTarget) return;
		requestAnimationFrame(() => {
			if (
				control.isConnected &&
				doc.activeElement?.id === 'content_ifr' &&
				doc.getElementById('post-body-content')?.getClientRects().length === 0
			)
				control.focus({ preventScroll: true });
		});
	}
	container.addEventListener('focusout', restore);
	return () => container.removeEventListener('focusout', restore);
}

export function ClassicPicker({ host, input }: { host: HTMLElement; input: HTMLInputElement }) {
	const [value, setValue] = useState(input.value);
	const autocomplete = host.dataset.sowType === 'autocomplete';
	useEffect(() => (autocomplete ? keepImportFocus(host) : undefined), [autocomplete, host]);
	const [options] = useState(() =>
		object(autocomplete ? host.dataset.searchSettings : host.dataset.linkSettings),
	);
	useEffect(() => {
		const sync = () => setValue(input.value);
		input.addEventListener('input', sync);
		input.addEventListener('change', sync);
		return () => {
			input.removeEventListener('input', sync);
			input.removeEventListener('change', sync);
		};
	}, [input]);
	const change = (next: unknown) => {
		input.value = scalar(next);
		setValue(input.value);
		const EventType = input.ownerDocument.defaultView?.Event ?? Event;
		for (const name of ['input', 'change'])
			input.dispatchEvent(new EventType(name, { bubbles: true }));
	};
	return autocomplete ? (
		<Autocomplete value={value} field={{ ...options, type: 'autocomplete' }} change={change} />
	) : (
		<LinkChoices value={value} field={{ ...options, type: 'link' }} change={change} />
	);
}
