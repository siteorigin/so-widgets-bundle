import type { Definition, Instance } from './model.ts';
import { object, scalar, queryValues, changeQuery, humanize } from './model.ts';
import { t, format } from './i18n.ts';
const { useEffect, useState, useRef } = wp.element;
const { Modal, Spinner } = wp.components;

export type MediaItem = { id: number; url: string };
type PickerProps = {
	id: string;
	label: string;
	field: Definition;
	value: unknown;
	change: (value: unknown) => void;
};

function filePicker(multi: boolean, field: Definition, change: (items: MediaItem[]) => void) {
	const frame = wp.media({
		title: multi ? t('Add files') : t('Select a file'),
		multiple: multi ? 'add' : false,
		library: { type: field.library || 'image' },
		button: { text: multi ? t('Add files') : t('Use this file') },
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
			{field.label || t('Add images')}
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
	const url = fallback || (!numeric ? scalar(value) : '');
	const [thumbnail, setThumbnail] = useState('');
	useEffect(() => {
		setThumbnail('');
		if (!numeric || (field.library && field.library !== 'image') || url) return;
		const controller = new AbortController();
		const path = '/wp/v2/media/' + scalar(value) + '?_fields=source_url,media_details';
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
	}, [value, url, numeric, field.library]);
	const src = thumbnail || url;
	return (
		<div className="sowb-media">
			{(!field.library || field.library === 'image') && localMedia(src) && (
				<img src={src} alt="" loading="lazy" />
			)}
			<div className="sowb-controls">
				{window.sowbConfig.media && wp.media && (
					<button
						type="button"
						className="sowb-button"
						onClick={() => filePicker(false, field, (items) => select(items[0]))}
					>
						{t('Media Library')}
					</button>
				)}
				{(url || numeric) && (
					<button type="button" className="sowb-action" onClick={() => change('')}>
						{t('Remove')}
					</button>
				)}
			</div>
			<input
				type="text"
				id={id}
				aria-label={label}
				placeholder={
					numeric ? format('Media #%d', Number(value)) : t('File URL or media ID')
				}
				onChange={(e) => change(e.target.value)}
				value={url}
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
	const [family, setFamily] = useState(() => scalar(value).split('-')[0] || 'fontawesome');
	const [library, setLibrary] = useState<Family>({});
	const [error, setError] = useState(false);
	const { icons, families: fonts } = window.sowbConfig;
	useEffect(() => {
		setError(false);
		if (!open || !Object.hasOwn(fonts, family)) return;
		const existing = families.get(family);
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
	}, [family, open, fonts, icons]);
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
				<button type="button" className="sowb-button" id={id} onClick={() => setOpen(true)}>
					{scalar(value) ? t('Replace icon') : t('Choose icon')}
				</button>
				{scalar(value) && (
					<button type="button" className="sowb-action" onClick={() => change('')}>
						{t('Clear')}
					</button>
				)}
			</div>
			{scalar(value) && <p className="sowb-helper">{humanize(scalar(value))}</p>}
			{open && (
				<Modal
					className="sowb-icon-modal"
					title={label}
					onRequestClose={() => setOpen(false)}
				>
					<div className="sowb-controls">
						<input
							type="search"
							value={query}
							aria-label={t('Search icons')}
							placeholder={t('Search icons')}
							onChange={(e) => {
								setQuery(e.target.value);
								setCount(96);
							}}
						/>
						<select
							aria-label={t('Icon family')}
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
								aria-label={t('Icon style')}
								onChange={(e) => setSelected(e.target.value)}
							>
								<option value="">{t('All styles')}</option>
								{Array.from(styles).map((style) => (
									<option value={style} key={style}>
										{variant(style)}
									</option>
								))}
							</select>
						)}
					</div>
					{error ? (
						<p role="alert">{t('The icon library could not be loaded.')}</p>
					) : !Object.keys(library).length ? (
						<Spinner />
					) : options.length === 0 ? (
						<p>{t('No matching icons.')}</p>
					) : null}
					<div className="sowb-glyphs">
						{options.slice(0, count).map((glyph) => {
							const title = [humanize(glyph.name), variant(glyph.style)]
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
							{t('More icons')}
						</button>
					)}
				</Modal>
			)}
		</>
	);
}

export function PostQuery({ value, change, label }: PickerProps) {
	const record = queryValues(value);
	const field = (
		key: string,
		caption: string,
		defaultValue = '',
		options?: Record<string, string>,
		mode = 'text',
	) => {
		const current = scalar(record[key] ?? defaultValue);
		const update = (item: string) => change(changeQuery(value, key, item));
		return (
			<label className="sowb-field">
				<span className="sowb-label">{caption}</span>
				{options ? (
					<select value={current} onChange={(e) => update(e.target.value)}>
						{!Object.hasOwn(options, current) && (
							<option value={current}>{current}</option>
						)}
						{Object.entries(options).map(([item, description]) => (
							<option key={item} value={item}>
								{description}
							</option>
						))}
					</select>
				) : (
					<input type={mode} value={current} onChange={(e) => update(e.target.value)} />
				)}
			</label>
		);
	};
	return (
		<details className="sowb-group">
			<summary>{label}</summary>
			<div className="sowb-stack">
				{field('post_type', t('Post type'), 'post', {
					...window.sowbConfig.postTypes,
					_all: t('All public types'),
				})}
				{field('posts_per_page', t('Number of posts'), '5', undefined, 'number')}
				{field('posts_limit', t('Maximum posts'), '', undefined, 'number')}
				{field('orderby', t('Order by'), 'date', {
					date: t('Published date'),
					modified: t('Modified date'),
					author: t('Author'),
					title: t('Title'),
					comment_count: t('Comment count'),
					rand: t('Random'),
					post__in: t('Post IDs'),
					menu_order: t('Menu order'),
					ID: t('ID'),
					meta_value: t('Custom field'),
					meta_value_num: t('Numeric custom field'),
				})}
				{field('order', t('Order'), 'DESC', { ASC: t('Ascending'), DESC: t('Descending') })}
				{field('sticky', t('Sticky posts'), '', {
					'': t('Default'),
					ignore: t('Ignore status'),
					only: t('Only sticky posts'),
					exclude: t('Exclude sticky posts'),
				})}
				{field('tax_query', t('Taxonomy and terms (category:news,events)'))}
				{field('tax_query_relation', t('Match terms'), 'OR', {
					OR: t('Any'),
					AND: t('All'),
				})}
				{field('post__in', t('Include IDs'))}
				{field('post__not_in', t('Exclude IDs'))}
				{field('author', t('Author ID'))}
				{field('s', t('Search text'))}
				{field('offset', t('Offset'), '', undefined, 'number')}
				{field('additional', t('Additional query parameters'))}
				{typeof value === 'string' && (
					<label className="sowb-field">
						<span className="sowb-label">{t('Query string')}</span>
						<textarea rows={3} value={value} onChange={(e) => change(e.target.value)} />
					</label>
				)}
			</div>
		</details>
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
			{Object.entries({ from: t('From'), to: t('To') }).map(([key, name]) => (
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
				placeholder={field.placeholder || t('URL or post ID')}
				aria-label={label}
				onChange={(e) => change(e.target.value)}
			/>
			<details className="sowb-compact">
				<summary>{t('Find a page or post')}</summary>
				<input
					type="search"
					aria-label={t('Page or post title')}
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

export function RichField({ value, change, id, label, field }: PickerProps) {
	const area = useRef<HTMLTextAreaElement>(null);
	const decorate = (prefix: string, suffix: string) => {
		const input = area.current;
		if (!input) return;
		const start = input.selectionStart,
			end = input.selectionEnd;
		const raw = input.value;
		change(raw.slice(0, start) + prefix + raw.slice(start, end) + suffix + raw.slice(end));
		requestAnimationFrame(() => {
			input.focus();
			input.setSelectionRange(start + prefix.length, end + prefix.length);
		});
	};
	const actions = [
		[t('Bold'), 'editor-bold', '<strong>', '</strong>'],
		[t('Italic'), 'editor-italic', '<em>', '</em>'],
		[t('Link'), 'admin-links', '<a href="">', '</a>'],
		[t('List'), 'editor-ul', '<ul>\n<li>', '</li>\n</ul>'],
		[t('Quote'), 'editor-quote', '<blockquote>', '</blockquote>'],
		[t('Subheading'), 'heading', '<h3>', '</h3>'],
	];
	return (
		<div className="sowb-rich">
			<div className="sowb-controls">
				{actions.map(([title, icon, open, close]) => (
					<button
						key={title}
						type="button"
						className="sowb-icon"
						title={title}
						aria-label={title}
						onClick={() => decorate(open, close)}
					>
						<span className={'dashicons dashicons-' + icon} aria-hidden="true" />
					</button>
				))}
			</div>
			<textarea
				id={id}
				ref={area}
				aria-label={label}
				value={scalar(value)}
				rows={Math.max(5, Math.min(field.rows || 5, 12))}
				onChange={(e) => change(e.target.value)}
			/>
		</div>
	);
}
