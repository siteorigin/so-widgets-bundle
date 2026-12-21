import type { Definition, Instance } from './model.ts';
import { object, scalar, humanize, mediaId } from './model.ts';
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
			? wp.i18n.__('Add files', 'so-widgets-bundle')
			: wp.i18n.__('Select a file', 'so-widgets-bundle'),
		multiple: multi ? 'add' : false,
		library: {
			type:
				field.library === 'application/json'
					? ['application/json', 'text/plain']
					: field.library || 'image',
		},
		button: {
			text: multi
				? wp.i18n.__('Add files', 'so-widgets-bundle')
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
	field,
	add,
}: {
	field: Definition;
	add: (items: MediaItem[]) => void;
}) {
	if (!window.sowbConfig.media || !wp.media) return null;
	return (
		<button type="button" className="sowb-button" onClick={() => filePicker(true, field, add)}>
			{field.label || wp.i18n.__('Add images', 'so-widgets-bundle')}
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

export function MediaPicker({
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
				{(url || numeric) && (
					<button type="button" className="sowb-action" onClick={() => change('')}>
						{wp.i18n.__('Remove', 'so-widgets-bundle')}
					</button>
				)}
			</div>
			<input
				type="text"
				id={id}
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
					onRequestClose={() => setOpen(false)}
				>
					<div className="sowb-controls">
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

export function DateRange({ value, change }: PickerProps) {
	const dates = object(value);
	const update = (key: string, date: string) => {
		const next = { ...dates, [key]: date };
		change(typeof value === 'string' && value.startsWith('{') ? JSON.stringify(next) : next);
	};
	return (
		<div className="sowb-controls">
			{Object.entries({
				from: wp.i18n.__('From', 'so-widgets-bundle'),
				to: wp.i18n.__('To', 'so-widgets-bundle'),
			}).map(([key, name]) => (
				<label key={key}>
					{name}
					<input
						type="date"
						value={scalar(dates[key])}
						onChange={(e) => update(key, e.target.value)}
					/>
				</label>
			))}
		</div>
	);
}

export function LinkPicker({ value, change, id, label, field }: PickerProps) {
	const [results, setResults] = useState<{ id: number; title: string }[]>([]);
	const [query, setQuery] = useState('');
	useEffect(() => {
		const controller = new AbortController();
		const timer = setTimeout(() => {
			if (query.trim().length < 2) {
				setResults([]);
				return;
			}
			const postId =
				Number(wp.data.select('core/editor')?.getCurrentPostId?.()) ||
				window.sowbConfig.postId ||
				0;
			wp.apiFetch<typeof results>({
				path: '/sowb/v2/links?' + new URLSearchParams({ query, postId: String(postId) }),
				signal: controller.signal,
			})
				.then((items) => {
					if (!controller.signal.aborted) setResults(items);
				})
				.catch(() => {
					if (!controller.signal.aborted) setResults([]);
				});
		}, 350);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	}, [query]);
	return (
		<>
			<input
				id={id}
				value={scalar(value)}
				placeholder={field.placeholder || wp.i18n.__('URL or post ID', 'so-widgets-bundle')}
				aria-label={label}
				onChange={(e) => change(e.target.value)}
			/>
			<details className="sowb-compact">
				<summary>{wp.i18n.__('Find a page or post', 'so-widgets-bundle')}</summary>
				<input
					type="search"
					aria-label={wp.i18n.__('Page or post title', 'so-widgets-bundle')}
					value={query}
					onChange={(e) => setQuery(e.target.value)}
				/>
				<ul>
					{results.map((item) => (
						<li key={item.id}>
							<button
								type="button"
								className="sowb-action"
								onClick={() => {
									change('post: ' + item.id);
									setQuery('');
								}}
							>
								{item.title}
							</button>
						</li>
					))}
				</ul>
			</details>
		</>
	);
}
