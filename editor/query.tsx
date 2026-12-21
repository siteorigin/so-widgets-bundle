import type { Definition, Instance } from './model.ts';
import { changeQuery, move, object, patchQuery, queryItems, queryValues, scalar } from './model.ts';
import { t, format } from './i18n.ts';

const { useEffect, useId, useState } = wp.element;
type Suggestion = { label: string; value: string; type: string };
type Lookup = 'posts' | 'terms' | 'authors';
type Input = {
	value: unknown;
	label: string;
	change: (value: unknown) => void;
};
type Search = Input & {
	kind: Lookup;
	postTypes: string;
	description?: string;
};
function postId() {
	return (
		Number(wp.data?.select('core/editor')?.getCurrentPostId?.()) ||
		window.sowbConfig.postId ||
		0
	);
}

/** Search across the current language and content types. Mouse and keyboard
 * selection both return focus to the search field for the next item. */
function Finder({ kind, postTypes, value, label, change, description }: Search) {
	const id = useId();
	const [text, setText] = useState('');
	const [open, setOpen] = useState(false);
	const [loading, setLoading] = useState(false);
	const [failed, setFailed] = useState(false);
	const [index, setIndex] = useState(-1);
	const [rows, setRows] = useState<Suggestion[]>([]);
	const [names, setNames] = useState<Record<string, string>>({});
	const selected = queryItems(value, kind === 'terms');
	const remaining = rows.filter((row) => !selected.includes(row.value));
	const context = postId();
	const selection = selected.slice(0, 12).join(',');
	const args = { kind, postTypes, postId: String(context) };
	function update(next: string[]) {
		change(Array.isArray(value) ? next : next.join(','));
	}
	function choose(row: Suggestion) {
		update([...selected, row.value]);
		setNames((previous) => ({ ...previous, [row.value]: row.label }));
		setText('');
		setIndex(-1);
	}
	useEffect(() => {
		if (!selection) return;
		const controller = new AbortController();
		wp.apiFetch<Suggestion[]>({
			path: '/sowb/v2/query-options?' + new URLSearchParams({ ...args, selected: selection }),
			signal: controller.signal,
		})
			.then((chosen) => {
				if (!controller.signal.aborted) {
					const labels = Object.fromEntries(
						chosen.map(({ value, label }) => [value, label]),
					);
					setNames((prior) => ({ ...prior, ...labels }));
				}
			})
			.catch(() => {
				/* The stored IDs remain usable without a title. */
			});
		return () => controller.abort();
	}, [kind, selection, postTypes, context]);
	useEffect(() => {
		if (!open) return;
		const controller = new AbortController();
		setIndex(-1);
		setLoading(true);
		setFailed(false);
		setRows([]);
		const timer = setTimeout(
			() => {
				wp.apiFetch<Suggestion[]>({
					path: '/sowb/v2/query-options?' + new URLSearchParams({ ...args, query: text }),
					signal: controller.signal,
				})
					.then((items) => {
						if (!controller.signal.aborted) setRows(items);
					})
					.catch(() => {
						if (!controller.signal.aborted) setFailed(true);
					})
					.finally(() => {
						if (!controller.signal.aborted) setLoading(false);
					});
			},
			text ? 300 : 80,
		);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	}, [open, kind, postTypes, text, context]);
	useEffect(() => {
		if (index >= 0)
			document.getElementById(id + '-' + index)?.scrollIntoView({ block: 'nearest' });
	}, [index, id]);
	const manual = kind !== 'terms' && /^\d+$/.test(text.trim()) && !selected.includes(text.trim());
	const hint =
		kind === 'authors'
			? t('Find an author')
			: kind === 'terms'
				? t('Find a category or tag')
				: t('Search by title or ID');
	return (
		<div className="sowb-field sowb-finder">
			<label htmlFor={id} className="sowb-label">
				{label}
			</label>
			{selected.length > 0 && (
				<ul className="sowb-selected" aria-label={format('Selected for %s', label)}>
					{selected.map((key, i) => {
						const name = names[key] || (kind === 'terms' ? key : '#' + key);
						return (
							<li key={key}>
								<span title={key}>{name}</span>
								{kind === 'posts' && selected.length > 1 && (
									<button
										className="sowb-action"
										type="button"
										aria-label={format('Move %s earlier', name)}
										disabled={!i}
										onClick={() => update(move(selected, i, i - 1))}
									>
										↑
									</button>
								)}
								<button
									className="sowb-action"
									type="button"
									aria-label={format('Remove %s', name)}
									onClick={() => update(selected.filter((item) => item !== key))}
								>
									×
								</button>
							</li>
						);
					})}
				</ul>
			)}
			<input
				id={id}
				role="combobox"
				type="search"
				value={text}
				placeholder={hint}
				autoComplete="off"
				maxLength={256}
				aria-autocomplete="list"
				aria-expanded={open}
				aria-controls={open ? id + '-list' : undefined}
				aria-activedescendant={
					open && index >= 0 && remaining[index] ? id + '-' + index : undefined
				}
				onChange={(event) => {
					setOpen(true);
					setText(event.target.value);
				}}
				onFocus={() => setOpen(true)}
				onClick={() => setOpen(true)}
				onBlur={() => {
					setOpen(false);
					setIndex(-1);
				}}
				onKeyDown={(event) => {
					if (event.key === 'Escape' && open) {
						event.stopPropagation();
						event.preventDefault();
						setOpen(false);
					} else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
						event.preventDefault();
						setOpen(true);
						if (remaining.length)
							setIndex(
								event.key === 'ArrowDown'
									? (index + 1) % remaining.length
									: index <= 0
										? remaining.length - 1
										: index - 1,
							);
					} else if (event.key === 'Enter') {
						event.preventDefault();
						if (remaining[index]) choose(remaining[index]);
						else if (manual)
							choose({ label: '#' + text.trim(), value: text.trim(), type: kind });
						else if (remaining.length === 1) choose(remaining[0]);
						else setOpen(true);
					}
				}}
			/>
			{open && (
				<>
					<ul
						role="listbox"
						id={id + '-list'}
						aria-label={label}
						className="sowb-results"
						aria-busy={loading}
					>
						{remaining.map((row, i) => (
							<li
								role="option"
								key={row.value}
								id={id + '-' + i}
								aria-selected={i === index}
								onMouseDown={(event) => event.preventDefault()}
								onClick={() => choose(row)}
							>
								<span>{row.label || t('Untitled')}</span>
								<small>{kind === 'terms' ? row.type : '#' + row.value}</small>
							</li>
						))}
					</ul>
					{!remaining.length && (
						<span role="status" className="sowb-helper">
							{loading
								? t('Searching…')
								: failed
									? t(
											'Search unavailable. Edit the query directly under Advanced.',
										)
									: manual
										? t('Press Enter to use this ID.')
										: t('No matches')}
						</span>
					)}
				</>
			)}
			{description && <p className="sowb-helper">{description}</p>}
		</div>
	);
}

function Total({ value }: { value: unknown }) {
	const query = typeof value === 'string' ? value || '{}' : JSON.stringify(value || {});
	const context = postId();
	const [total, setTotal] = useState<number>();
	const [problem, setProblem] = useState(false);
	useEffect(() => {
		const controller = new AbortController();
		setProblem(false);
		setTotal(undefined);
		const timer = setTimeout(() => {
			wp.apiFetch<{ count: number }>({
				path: '/sowb/v2/query-count',
				method: 'POST',
				data: { query, postId: context },
				signal: controller.signal,
			})
				.then((response) => {
					if (!controller.signal.aborted) setTotal(response.count);
				})
				.catch(() => {
					if (!controller.signal.aborted) setProblem(true);
				});
		}, 420);
		return () => {
			clearTimeout(timer);
			controller.abort();
		};
	}, [query, context]);
	return (
		<div className="sowb-query-total" role="status" aria-live="polite">
			{problem
				? t('Post count unavailable')
				: total === undefined
					? t('Counting posts…')
					: total === 1
						? t('1 matching post')
						: format('%d matching posts', total)}
		</div>
	);
}
function PostTypes({ value, change, label }: Input) {
	const options = { ...window.sowbConfig.postTypes, _all: t('All public types') };
	const current = queryItems(value);
	const selected = current.length ? current : ['post'];
	function toggle(key: string, active: boolean) {
		const next = active
			? key === '_all'
				? [key]
				: [...selected.filter((entry) => entry !== '_all'), key]
			: selected.filter((entry) => entry !== key);
		if (!next.length) next.push('post');
		change(Array.isArray(value) ? next : next.join(','));
	}
	return (
		<fieldset className="sowb-query-types">
			<legend className="sowb-label">{label}</legend>
			<div className="sowb-controls">
				{Object.entries(options).map(([key, name]) => (
					<label key={key} className="sowb-check">
						<input
							type="checkbox"
							value={key}
							checked={selected.includes(key)}
							disabled={
								key === 'post' && selected.length === 1 && selected[0] === 'post'
							}
							onChange={(event) => toggle(key, event.target.checked)}
						/>
						<span>{name}</span>
					</label>
				))}
			</div>
		</fieldset>
	);
}

/** Retain an encoded nested object in its original representation. */
function nested(original: unknown, next: Instance) {
	return typeof original === 'string' && original.trimStart().startsWith('{')
		? JSON.stringify(next)
		: next;
}
type QueryChange = (changes: Instance) => void;
function Dates({ settings, change }: { settings: Instance; change: QueryChange }) {
	const absolute = object(settings.date_query);
	const relative = object(settings.date_query_relative);
	const mode = scalar(settings.date_type) || (settings.date_query ? 'specific' : '');
	const simple =
		!Array.isArray(settings.date_query) &&
		Object.entries(absolute).every(
			([key, v]) =>
				['inclusive', 'column', 'relation'].includes(key) ||
				(['after', 'before'].includes(key) &&
					(!v || /^\d{4}-\d{2}-\d{2}$/.test(scalar(v)))),
		);
	const setRange = (type: string) => {
		if (!type)
			change({ date_type: undefined, date_query: undefined, date_query_relative: undefined });
		else change({ date_type: type });
	};
	const setAbsolute = (key: string, date: string) => {
		const next = { ...absolute };
		if (date) next[key] = date;
		else delete next[key];
		change({
			date_query: Object.keys(next).length ? nested(settings.date_query, next) : undefined,
		});
	};
	const setRelative = (key: string, part: Instance) => {
		const next = { ...relative, [key]: { ...object(relative[key]), ...part } };
		change({ date_query_relative: nested(settings.date_query_relative, next) });
	};
	const units: Record<string, string> = {
		hours: t('Hours'),
		days: t('Days'),
		weeks: t('Weeks'),
		months: t('Months'),
		years: t('Years'),
	};
	return (
		<div className="sowb-field">
			<label className="sowb-field">
				<span className="sowb-label">{t('Date range')}</span>
				<select value={mode} onChange={(event) => setRange(event.target.value)}>
					<option value="">{t('All dates')}</option>
					<option value="specific">{t('Specific dates')}</option>
					<option value="relative">{t('Relative to today')}</option>
				</select>
			</label>
			{mode === 'specific' &&
				(simple ? (
					<div className="sowb-query-pair">
						{Object.entries({ after: t('From date'), before: t('Through date') }).map(
							([key, name]) => (
								<label key={key} className="sowb-field">
									<span className="sowb-label">{name}</span>
									<input
										type="date"
										value={scalar(absolute[key])}
										onChange={(event) => setAbsolute(key, event.target.value)}
									/>
								</label>
							),
						)}
					</div>
				) : (
					<p className="sowb-helper">
						{t(
							'This date query contains extra rules. Edit the full query under Advanced.',
						)}
					</p>
				))}
			{mode === 'relative' &&
				Object.entries({ from: t('Start'), to: t('End') }).map(([key, name]) => {
					const row = object(relative[key]);
					return (
						<div className="sowb-controls" key={key}>
							<label className="sowb-label">{name}</label>
							<input
								className="sowb-short"
								type="number"
								min={0}
								max={9999}
								value={scalar(row.value)}
								aria-label={format('%s amount', name)}
								onChange={(event) =>
									setRelative(key, {
										value: event.target.value,
										unit: row.unit || 'days',
									})
								}
							/>
							<select
								aria-label={format('%s unit', name)}
								value={scalar(row.unit) || 'days'}
								onChange={(event) => setRelative(key, { unit: event.target.value })}
							>
								{Object.entries(units).map(([unit, title]) => (
									<option key={unit} value={unit}>
										{title}
									</option>
								))}
							</select>
							<span className="sowb-helper">{t('ago')}</span>
						</div>
					);
				})}
			{mode && (
				<div className="sowb-controls">
					<button type="button" className="sowb-action" onClick={() => setRange('')}>
						{t('Clear dates')}
					</button>
				</div>
			)}
		</div>
	);
}

function JsonQuery({ value, change, label }: Input) {
	const source = JSON.stringify(value, null, 2);
	const [draft, setDraft] = useState(source);
	const [error, setError] = useState(false);
	useEffect(() => {
		setDraft(source);
		setError(false);
	}, [source]);
	const apply = () => {
		try {
			const next = JSON.parse(draft);
			if (!next || typeof next !== 'object' || Array.isArray(next)) throw new Error();
			change(next);
			setError(false);
		} catch {
			setError(true);
		}
	};
	return (
		<div className="sowb-field">
			<label className="sowb-label">
				{label}
				<textarea
					rows={6}
					value={draft}
					spellCheck={false}
					aria-invalid={error}
					onChange={(event) => setDraft(event.target.value)}
				/>
			</label>
			{error && <span role="alert">{t('Enter a JSON object with query settings.')}</span>}
			<div className="sowb-controls">
				<button
					type="button"
					className="sowb-button"
					disabled={draft === source}
					onClick={apply}
				>
					{t('Apply query')}
				</button>
				<button
					type="button"
					className="sowb-action"
					disabled={draft === source}
					onClick={() => {
						setDraft(source);
						setError(false);
					}}
				>
					{t('Reset')}
				</button>
			</div>
		</div>
	);
}

function structured(value: unknown) {
	return Boolean(
		value && (typeof value === 'object' || /^[{\[]/.test(scalar(value).trimStart())),
	);
}

export function PostQuery({ value, change, label, field }: Input & { field: Definition }) {
	const [open, setOpen] = useState(false);
	const settings = queryValues(value);
	const config = field.query_fields || {};
	const types = queryItems(settings.post_type).join(',') || 'post';
	const update = (key: string) => (item: unknown) => change(changeQuery(value, key, item));
	const control = (
		key: string,
		title: string,
		fallback = '',
		options?: Record<string, string>,
		mode = 'text',
	) => {
		if (config[key]?.remove) return null;
		const current = scalar(settings[key] ?? config[key]?.default ?? fallback);
		return (
			<label className="sowb-field">
				<span className="sowb-label">{config[key]?.label || title}</span>
				{options ? (
					<select value={current} onChange={(event) => update(key)(event.target.value)}>
						{!Object.hasOwn(options, current) && (
							<option value={current}>{current}</option>
						)}
						{Object.entries(options).map(([code, name]) => (
							<option key={code} value={code}>
								{name}
							</option>
						))}
					</select>
				) : (
					<input
						type={mode}
						value={current}
						placeholder={config[key]?.placeholder}
						onChange={(event) => update(key)(event.target.value)}
					/>
				)}
				{config[key]?.description && (
					<span className="sowb-helper">{config[key]?.description}</span>
				)}
			</label>
		);
	};
	const search = (key: string, kind: Lookup, title: string) =>
		config[key]?.remove ? null : (
			<Finder
				label={config[key]?.label || title}
				kind={kind}
				value={settings[key]}
				postTypes={types}
				change={update(key)}
				description={config[key]?.description}
			/>
		);
	return (
		<details
			className="sowb-group sowb-query"
			onToggle={(event) => {
				if (event.currentTarget === event.target) setOpen(event.currentTarget.open);
			}}
		>
			<summary>{label}</summary>
			{open && (
				<div className="sowb-stack">
					{field.show_count !== false && <Total value={value} />}
					{!config.post_type?.remove && (
						<PostTypes
							value={settings.post_type}
							change={update('post_type')}
							label={config.post_type?.label || t('Post types')}
						/>
					)}
					<div className="sowb-query-pair">
						{control('posts_per_page', t('Number of posts'), '10', undefined, 'number')}
						{(field.posts_limit || settings.posts_limit !== undefined) &&
							control('posts_limit', t('Maximum posts'), '', undefined, 'number')}
					</div>
					<div className="sowb-query-pair">
						{control('orderby', t('Order by'), 'date', {
							date: t('Published date'),
							modified: t('Modified date'),
							author: t('Author'),
							title: t('Title'),
							comment_count: t('Comment count'),
							rand: t('Random'),
							post__in: t('Selected post order'),
							menu_order: t('Menu order'),
							ID: t('ID'),
							name: t('Slug'),
							parent: t('Parent'),
							none: t('None'),
							meta_value: t('Custom field'),
							meta_value_num: t('Numeric custom field'),
						})}
						{control('order', t('Order'), 'DESC', {
							ASC: t('Ascending'),
							DESC: t('Descending'),
						})}
					</div>
					{search('post__in', 'posts', t('Include posts'))}
					{search('post__not_in', 'posts', t('Exclude posts'))}
					{structured(settings.tax_query) ? (
						<p className="sowb-helper">
							{t('This query has custom taxonomy rules. Edit them under Advanced.')}
						</p>
					) : (
						<>
							{search('tax_query', 'terms', t('Categories and tags'))}
							{control('tax_query_relation', t('Match terms'), 'OR', {
								OR: t('Any'),
								AND: t('All'),
							})}
						</>
					)}
					{search('author', 'authors', t('Authors'))}
					{control('sticky', t('Sticky posts'), '', {
						'': t('Default'),
						ignore: t('Ignore status'),
						only: t('Only sticky posts'),
						exclude: t('Exclude sticky posts'),
					})}
					{!config.date_type?.remove && (
						<Dates
							settings={settings}
							change={(changes) => change(patchQuery(value, changes))}
						/>
					)}
					{control('s', t('Search text'))}
					{control('offset', t('Offset'), '', undefined, 'number')}
					{(settings.meta_key !== undefined ||
						['meta_value', 'meta_value_num'].includes(scalar(settings.orderby))) &&
						control('meta_key', t('Custom field key'))}
					<details className="sowb-compact">
						<summary>{t('Advanced')}</summary>
						<div className="sowb-stack">
							{!structured(settings.additional) &&
								control('additional', t('Additional query parameters'))}
							{typeof value === 'object' && value !== null ? (
								<JsonQuery
									label={t('Query settings')}
									value={value}
									change={change}
								/>
							) : (
								<label className="sowb-field">
									<span className="sowb-label">{t('Query string')}</span>
									<textarea
										rows={5}
										spellCheck={false}
										value={scalar(value)}
										onChange={(event) => change(event.target.value)}
									/>
								</label>
							)}
						</div>
					</details>
				</div>
			)}
		</details>
	);
}
