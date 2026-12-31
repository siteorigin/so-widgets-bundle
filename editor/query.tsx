import type { Definition, Instance } from './model.ts';
import { queryTypes } from './post-types.ts';
import {
	changeQuery,
	move,
	object,
	patchQuery,
	queryItems,
	queryText,
	queryValues,
	scalar,
} from './model.ts';

import { lookup, lookupOptions } from './autocomplete.ts';
import type { Suggestion } from './autocomplete.ts';
const { useEffect, useId, useState } = wp.element;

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
	field?: Definition;
};
function postId() {
	return (
		Number(wp.data?.select('core/editor')?.getCurrentPostId?.()) ||
		window.sowbConfig.postId ||
		0
	);
}

/** Standalone 1.x fields store an editable ID list and use classic WP AJAX
 * so provider-specific requests still run before the normal search. */
export function Autocomplete({
	field,
	value,
	change,
}: {
	field: Definition;
	value: unknown;
	change: (next: unknown) => void;
}) {
	const kind = field.source ?? 'posts';
	if ((kind !== 'posts' && kind !== 'terms') || !window.sowbConfig?.nonces?.widgets) return null;
	return (
		<Finder
			kind={kind}
			field={field}
			value={value}
			change={change}
			postTypes={Array.isArray(field.post_types) ? field.post_types.join(',') : ''}
			label={
				kind === 'terms'
					? wp.i18n.__('Find a category or tag', 'so-widgets-bundle')
					: wp.i18n.__('Find a post or page', 'so-widgets-bundle')
			}
		/>
	);
}

/** Search across the current language and content types. Mouse and keyboard
 * selection both return focus to the search field for the next item. */
function Finder({ kind, postTypes, value, label, change, description, field }: Search) {
	const id = useId();
	const [text, setText] = useState('');
	const [open, setOpen] = useState(false);
	const [loading, setLoading] = useState(false);
	const [failed, setFailed] = useState(false);
	const [index, setIndex] = useState(-1);
	const [rows, setRows] = useState<Suggestion[]>([]);
	const [names, setNames] = useState<Record<string, string>>({});
	const options = field ? lookupOptions(field) : null;
	const selected = queryItems(value, kind === 'terms' && !field);
	const remaining = rows.filter((row) => !selected.includes(row.value));
	const context = postId();
	const selection = selected.slice(0, 12).join(',');
	const args = { kind, postTypes, postId: String(context) };
	function update(next: string[]) {
		change(!field && Array.isArray(value) ? next : next.join(','));
	}
	function choose(row: Suggestion) {
		if (field?.multiple === false) {
			update([row.value]);
			setOpen(false);
		} else update([...selected, row.value]);
		setNames((previous) => ({ ...previous, [row.value]: row.label }));
		setText('');
		setIndex(-1);
	}
	useEffect(() => {
		if (!selection || options !== null) return;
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
	}, [kind, selection, postTypes, context, options]);
	useEffect(() => {
		if (!open) return;
		const controller = new AbortController();
		setIndex(-1);
		setLoading(true);
		setFailed(false);
		setRows([]);
		const timer = setTimeout(
			() => {
				const request =
					options === null
						? wp.apiFetch<Suggestion[]>({
								path:
									'/sowb/v2/query-options?' +
									new URLSearchParams({ ...args, query: text }),
								signal: controller.signal,
							})
						: lookup(kind, options, text, postTypes, context, controller.signal);
				request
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
	}, [open, kind, postTypes, text, context, options]);
	useEffect(() => {
		if (index >= 0)
			document.getElementById(id + '-' + index)?.scrollIntoView({ block: 'nearest' });
	}, [index, id]);
	const manual = kind !== 'terms' && /^\d+$/.test(text.trim()) && !selected.includes(text.trim());
	const hint =
		kind === 'authors'
			? wp.i18n.__('Find an author', 'so-widgets-bundle')
			: kind === 'terms'
				? wp.i18n.__('Find a category or tag', 'so-widgets-bundle')
				: wp.i18n.__('Search by title or ID', 'so-widgets-bundle');
	return (
		<div className="sowb-field sowb-finder">
			<label htmlFor={id} className="sowb-label">
				{label}
			</label>
			{selected.length > 0 && (
				<ul
					className="sowb-selected"
					aria-label={wp.i18n.sprintf(
						wp.i18n.__('Selected for %s', 'so-widgets-bundle'),
						label,
					)}
				>
					{selected.map((key, i) => {
						const name =
							(Object.hasOwn(names, key) && names[key]) ||
							(kind === 'terms' ? key : '#' + key);
						return (
							<li key={key}>
								<span title={key}>{name}</span>
								{kind === 'posts' && selected.length > 1 && (
									<button
										className="sowb-action"
										type="button"
										aria-label={wp.i18n.sprintf(
											wp.i18n.__('Move %s earlier', 'so-widgets-bundle'),
											name,
										)}
										disabled={!i}
										onClick={() => update(move(selected, i, i - 1))}
									>
										↑
									</button>
								)}
								<button
									className="sowb-action"
									type="button"
									aria-label={wp.i18n.sprintf(
										wp.i18n.__('Remove %s', 'so-widgets-bundle'),
										name,
									)}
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
				aria-describedby={description ? id + '-help' : undefined}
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
								<span>
									{row.label || wp.i18n.__('Untitled', 'so-widgets-bundle')}
								</span>
								<small>{kind === 'terms' ? row.type : '#' + row.value}</small>
							</li>
						))}
					</ul>
					{!remaining.length && (
						<span role="status" className="sowb-helper">
							{loading
								? wp.i18n.__('Searching…', 'so-widgets-bundle')
								: failed
									? wp.i18n.__(
											'Search unavailable. Edit the query directly under Advanced.',
											'so-widgets-bundle',
										)
									: manual
										? wp.i18n.__(
												'Press Enter to use this ID.',
												'so-widgets-bundle',
											)
										: wp.i18n.__('No matches', 'so-widgets-bundle')}
						</span>
					)}
				</>
			)}
			{description && (
				<p className="sowb-helper" id={id + '-help'}>
					{description}
				</p>
			)}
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
				? wp.i18n.__('Post count unavailable', 'so-widgets-bundle')
				: total === undefined
					? wp.i18n.__('Counting posts…', 'so-widgets-bundle')
					: wp.i18n.sprintf(
							wp.i18n._n(
								'%d matching post',
								'%d matching posts',
								total,
								'so-widgets-bundle',
							),
							total,
						)}
		</div>
	);
}
type QueryControls = NonNullable<Definition['query_fields']>;
type QueryControl = QueryControls[string];
function PostTypes({
	selection,
	change,
	label,
	config,
}: Omit<Input, 'value'> & { selection: ReturnType<typeof queryTypes>; config?: QueryControl }) {
	const help = useId();
	const { options, selected, fallback, multiple, missing } = selection;
	function toggle(key: string, active: boolean) {
		const next = active
			? key === '_all'
				? [key]
				: [...selected.filter((entry) => entry !== '_all'), key]
			: selected.filter((entry) => entry !== key);
		if (!next.length && fallback) next.push(fallback);
		change(multiple ? next : next.join(','));
	}
	return (
		<fieldset
			className="sowb-query-types"
			aria-describedby={config?.description ? help : undefined}
		>
			<legend className="sowb-label">{label}</legend>
			{missing.length > 0 && (
				<p className="sowb-helper">
					{wp.i18n.sprintf(
						wp.i18n.__(
							'Choosing a new post type will replace the unavailable selections (%s).',
							'so-widgets-bundle',
						),
						missing.join(', '),
					)}
				</p>
			)}
			{Object.keys(options).length === 0 && (
				<p className="sowb-helper">
					{wp.i18n.__(
						'None of the supported post types are available on this site.',
						'so-widgets-bundle',
					)}
				</p>
			)}
			<div className="sowb-controls">
				{Object.entries(options).map(([key, name]) => (
					<label key={key} className="sowb-check">
						<input
							type="checkbox"
							value={key}
							checked={selected.includes(key)}
							disabled={
								!missing.length &&
								key === fallback &&
								selected.length === 1 &&
								selected[0] === fallback
							}
							onChange={(event) => toggle(key, event.target.checked)}
						/>
						<span>{name}</span>
					</label>
				))}
			</div>
			{config?.description && (
				<span className="sowb-helper" id={help}>
					{config.description}
				</span>
			)}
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
export function RelativeInputs({
	relative,
	setRelative,
	standalone = false,
}: {
	relative: Instance;
	setRelative: (key: string, part: Instance) => void;
	standalone?: boolean;
}) {
	const units: Record<string, string> = {
		hours: wp.i18n.__('Hours', 'so-widgets-bundle'),
		days: wp.i18n.__('Days', 'so-widgets-bundle'),
		weeks: wp.i18n.__('Weeks', 'so-widgets-bundle'),
		months: wp.i18n.__('Months', 'so-widgets-bundle'),
		years: wp.i18n.__('Years', 'so-widgets-bundle'),
	};
	if (standalone) delete units.hours;
	return (
		<>
			{Object.entries({
				from: wp.i18n.__('Start', 'so-widgets-bundle'),
				to: wp.i18n.__('End', 'so-widgets-bundle'),
			}).map(([key, name]) => {
				const row = object(relative[key]);
				return (
					<div className="sowb-controls" key={key}>
						<span className="sowb-label">{name}</span>
						<input
							className="sowb-short"
							type="number"
							min={standalone && key === 'to' && scalar(row.value) !== '0' ? 1 : 0}
							max={9999}
							value={scalar(row.value)}
							aria-label={wp.i18n.sprintf(
								wp.i18n.__('%s amount', 'so-widgets-bundle'),
								name,
							)}
							onChange={(event) =>
								setRelative(key, {
									value: event.target.value,
									unit: row.unit || 'days',
								})
							}
						/>
						<select
							aria-label={wp.i18n.sprintf(
								wp.i18n.__('%s unit', 'so-widgets-bundle'),
								name,
							)}
							value={scalar(row.unit) || 'days'}
							onChange={(event) => setRelative(key, { unit: event.target.value })}
						>
							{Object.entries(units).map(([unit, title]) => (
								<option key={unit} value={unit}>
									{title}
								</option>
							))}
						</select>
						<span className="sowb-helper">
							{wp.i18n.__('ago', 'so-widgets-bundle')}
						</span>
					</div>
				);
			})}
		</>
	);
}
function Dates({
	settings,
	change,
	config,
}: {
	settings: Instance;
	change: QueryChange;
	config: QueryControls;
}) {
	const date = useId();
	const absolute = object(settings.date_query);
	const relative = object(settings.date_query_relative);
	const mode =
		scalar(settings.date_type ?? config.date_type?.default) ||
		(settings.date_query ? 'specific' : '');
	const choices = config.date_type?.options ?? {
		'': wp.i18n.__('All dates', 'so-widgets-bundle'),
		specific: wp.i18n.__('Specific dates', 'so-widgets-bundle'),
		relative: wp.i18n.__('Relative to today', 'so-widgets-bundle'),
	};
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

	return (
		<div className="sowb-field">
			<label className="sowb-field">
				<span className="sowb-label" id={date + '-label'}>
					{config.date_type?.label || wp.i18n.__('Date range', 'so-widgets-bundle')}
				</span>
				<select
					aria-labelledby={date + '-label'}
					aria-describedby={config.date_type?.description ? date + '-help' : undefined}
					value={mode}
					onChange={(event) => setRange(event.target.value)}
				>
					{!Object.hasOwn(choices, mode) && <option value={mode}>{mode}</option>}
					{Object.entries(choices).map(([key, name]) => (
						<option key={key} value={key}>
							{name}
						</option>
					))}
				</select>
				{config.date_type?.description && (
					<span className="sowb-helper" id={date + '-help'}>
						{config.date_type.description}
					</span>
				)}
			</label>
			{!config.date_query?.remove &&
				mode === 'specific' &&
				(simple ? (
					<div className="sowb-query-pair">
						{Object.entries({
							after: wp.i18n.__('From date', 'so-widgets-bundle'),
							before: wp.i18n.__('Through date', 'so-widgets-bundle'),
						}).map(([key, name]) => (
							<label key={key} className="sowb-field">
								<span className="sowb-label">{name}</span>
								<input
									type="date"
									value={scalar(absolute[key])}
									onChange={(event) => setAbsolute(key, event.target.value)}
								/>
							</label>
						))}
					</div>
				) : (
					<p className="sowb-helper">
						{wp.i18n.__(
							'This date query contains extra rules. Edit the full query under Advanced.',
							'so-widgets-bundle',
						)}
					</p>
				))}
			{!config.date_query_relative?.remove && mode === 'relative' && (
				<RelativeInputs relative={relative} setRelative={setRelative} />
			)}
			{mode && (
				<div className="sowb-controls">
					<button type="button" className="sowb-action" onClick={() => setRange('')}>
						{wp.i18n.__('Clear dates', 'so-widgets-bundle')}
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
			{error && (
				<span role="alert">
					{wp.i18n.__('Enter a JSON object with query settings.', 'so-widgets-bundle')}
				</span>
			)}
			<div className="sowb-controls">
				<button
					type="button"
					className="sowb-button"
					disabled={draft === source}
					onClick={apply}
				>
					{wp.i18n.__('Apply query', 'so-widgets-bundle')}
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
					{wp.i18n.__('Reset', 'so-widgets-bundle')}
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

export function PostQuery({
	value,
	change,
	label,
	field,
	descriptionId,
}: Input & { field: Definition; descriptionId?: string }) {
	const scope = useId();
	const [open, setOpen] = useState(false);
	const settings = queryValues(value);
	const config = field.query_fields || {};
	const selection = queryTypes(value, field, {
		...window.sowbConfig.postTypes,
		_all: wp.i18n.__('All public types', 'so-widgets-bundle'),
	});
	const { initial, types } = selection;
	const update = (key: string) => (item: unknown) => change(changeQuery(initial, key, item));
	const control = (
		key: string,
		title: string,
		fallback = '',
		options?: Record<string, string>,
		mode = 'text',
	) => {
		if (config[key]?.remove) return null;
		const raw = scalar(settings[key] ?? config[key]?.default ?? fallback);
		const current = key === 'additional' ? queryText(raw) : raw;
		const choices = config[key]?.options ?? options;
		const name = scope + '-' + key + '-label';
		const help = config[key]?.description ? scope + '-' + key + '-help' : undefined;
		return (
			<label className="sowb-field">
				<span className="sowb-label" id={name}>
					{config[key]?.label || title}
				</span>
				{choices ? (
					<select
						aria-labelledby={name}
						aria-describedby={help}
						value={current}
						onChange={(event) => update(key)(event.target.value)}
					>
						{!Object.hasOwn(choices, current) && (
							<option value={current}>{current}</option>
						)}
						{Object.entries(choices).map(([code, name]) => (
							<option key={code} value={code}>
								{name}
							</option>
						))}
					</select>
				) : (
					<input
						type={mode}
						aria-labelledby={name}
						aria-describedby={help}
						value={current}
						placeholder={config[key]?.placeholder}
						onChange={(event) => update(key)(event.target.value)}
					/>
				)}
				{config[key]?.description && (
					<span className="sowb-helper" id={help}>
						{config[key]?.description}
					</span>
				)}
			</label>
		);
	};
	const search = (key: string, kind: Lookup, title: string) =>
		!types || config[key]?.remove ? null : (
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
			<summary aria-describedby={descriptionId}>{label}</summary>
			{open && (
				<div className="sowb-stack">
					{types && field.show_count !== false && <Total value={initial} />}
					{!config.post_type?.remove && (
						<PostTypes
							selection={selection}
							config={config.post_type}
							change={update('post_type')}
							label={
								config.post_type?.label ||
								wp.i18n.__('Post types', 'so-widgets-bundle')
							}
						/>
					)}
					<div className="sowb-query-pair">
						{control(
							'posts_per_page',
							wp.i18n.__('Number of posts', 'so-widgets-bundle'),
							'10',
							undefined,
							'number',
						)}
						{(field.posts_limit || settings.posts_limit !== undefined) &&
							control(
								'posts_limit',
								wp.i18n.__('Maximum posts', 'so-widgets-bundle'),
								'',
								undefined,
								'number',
							)}
					</div>
					<div className="sowb-query-pair">
						{control('orderby', wp.i18n.__('Order by', 'so-widgets-bundle'), 'date', {
							date: wp.i18n.__('Published date', 'so-widgets-bundle'),
							modified: wp.i18n.__('Modified date', 'so-widgets-bundle'),
							author: wp.i18n.__('Author', 'so-widgets-bundle'),
							title: wp.i18n.__('Title', 'so-widgets-bundle'),
							comment_count: wp.i18n.__('Comment count', 'so-widgets-bundle'),
							rand: wp.i18n.__('Random', 'so-widgets-bundle'),
							post__in: wp.i18n.__('Selected post order', 'so-widgets-bundle'),
							menu_order: wp.i18n.__('Menu order', 'so-widgets-bundle'),
							ID: wp.i18n.__('ID', 'so-widgets-bundle'),
							name: wp.i18n.__('Slug', 'so-widgets-bundle'),
							parent: wp.i18n.__('Parent', 'so-widgets-bundle'),
							none: wp.i18n.__('None', 'so-widgets-bundle'),
							meta_value: wp.i18n.__('Custom field', 'so-widgets-bundle'),
							meta_value_num: wp.i18n.__('Numeric custom field', 'so-widgets-bundle'),
						})}
						{control('order', wp.i18n.__('Order', 'so-widgets-bundle'), 'DESC', {
							ASC: wp.i18n.__('Ascending', 'so-widgets-bundle'),
							DESC: wp.i18n.__('Descending', 'so-widgets-bundle'),
						})}
					</div>
					{search('post__in', 'posts', wp.i18n.__('Include posts', 'so-widgets-bundle'))}
					{search(
						'post__not_in',
						'posts',
						wp.i18n.__('Exclude posts', 'so-widgets-bundle'),
					)}
					{!config.tax_query?.remove && structured(settings.tax_query) ? (
						<p className="sowb-helper">
							{wp.i18n.__(
								'This query has custom taxonomy rules. Edit them under Advanced.',
								'so-widgets-bundle',
							)}
						</p>
					) : (
						<>
							{search(
								'tax_query',
								'terms',
								wp.i18n.__('Categories and tags', 'so-widgets-bundle'),
							)}
							{control(
								'tax_query_relation',
								wp.i18n.__('Match terms', 'so-widgets-bundle'),
								'OR',
								{
									OR: wp.i18n.__('Any', 'so-widgets-bundle'),
									AND: wp.i18n.__('All', 'so-widgets-bundle'),
								},
							)}
						</>
					)}
					{search('author', 'authors', wp.i18n.__('Authors', 'so-widgets-bundle'))}
					{control('sticky', wp.i18n.__('Sticky posts', 'so-widgets-bundle'), '', {
						'': wp.i18n.__('Default', 'so-widgets-bundle'),
						ignore: wp.i18n.__('Ignore status', 'so-widgets-bundle'),
						only: wp.i18n.__('Only sticky posts', 'so-widgets-bundle'),
						exclude: wp.i18n.__('Exclude sticky posts', 'so-widgets-bundle'),
					})}
					{!config.date_type?.remove && (
						<Dates
							config={config}
							settings={settings}
							change={(changes) => change(patchQuery(initial, changes))}
						/>
					)}
					{control('s', wp.i18n.__('Search text', 'so-widgets-bundle'))}
					{control(
						'offset',
						wp.i18n.__('Offset', 'so-widgets-bundle'),
						'',
						undefined,
						'number',
					)}
					{(settings.meta_key !== undefined ||
						['meta_value', 'meta_value_num'].includes(scalar(settings.orderby))) &&
						control('meta_key', wp.i18n.__('Custom field key', 'so-widgets-bundle'))}
					<details className="sowb-compact">
						<summary>{wp.i18n.__('Advanced', 'so-widgets-bundle')}</summary>
						<div className="sowb-stack">
							{!structured(settings.additional) &&
								control(
									'additional',
									wp.i18n.__('Additional query parameters', 'so-widgets-bundle'),
								)}
							{typeof value === 'object' && value !== null ? (
								<JsonQuery
									label={wp.i18n.__('Query settings', 'so-widgets-bundle')}
									value={value}
									change={change}
								/>
							) : (
								<label className="sowb-field">
									<span className="sowb-label">
										{wp.i18n.__('Query string', 'so-widgets-bundle')}
									</span>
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
