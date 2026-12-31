import type { ReactNode } from 'react';
import { trackForm, rememberForm } from './validation.ts';
import { conflictingMailbox } from './form-data.ts';
import { dateChoice, measurementUnit, selectChoice, slideFields } from './legacy.ts';
import type { Definition, Instance, Props, Row, Schema } from './model.ts';
import {
	checked,
	toggleEnabled,
	toggleValue,
	choices,
	get,
	humanize,
	itemName,
	keys,
	mediaItem,
	mediaList,
	applyPreset,
	newDefaults,
	duplicateRow,
	move,
	object,
	ordered,
	record,
	rows,
	scalar,
	set,
} from './model.ts';
import type { MediaItem } from './pickers.tsx';
import {
	DateRange,
	IconPicker,
	LinkPicker,
	MediaPicker,
	MultipleMedia,
	useMediaHints,
} from './pickers.tsx';
import { Builder } from './builder.tsx';
import { RichField } from './rich.tsx';
import { FontField } from './font.tsx';
import { Autocomplete, PostQuery } from './query.tsx';
import { Measurement } from './measurement.tsx';
import { ChoiceInput } from './select.tsx';
import { swatches, editableColor, withOpacity } from './color.ts';
import { createVisibility } from './visibility.ts';

const { useId, useRef, useState } = wp.element;

type Context = {
	schema: Schema;
	path: Row;
	root: Instance;
	commit: (next: Instance) => void;
	slug: string;
	visible: (path: Row) => boolean;
};
type Single = Context & { name: string; field: Definition };
type Action = { title: string; icon: string; disabled?: boolean; onClick: () => void };

function Tool({ title, icon, disabled, onClick }: Action) {
	return (
		<button
			type="button"
			className="sowb-icon"
			title={title}
			aria-label={title}
			disabled={disabled}
			onClick={onClick}
		>
			<span className={'dashicons dashicons-' + icon} aria-hidden="true" />
		</button>
	);
}

function MediaSelection({
	field,
	value,
	change,
	descriptionId,
}: {
	field: Definition;
	value: unknown;
	change: (next: unknown) => void;
	descriptionId?: string;
}) {
	const ids = mediaList(value);
	const labels = useMediaHints(ids);
	const [width, height] = field.thumbnail_dimensions || [64, 64];
	const occurrences = new Map<number, number>();
	return (
		<>
			{ids.length > 0 && (
				<div className="sowb-order multiple-media-field-items">
					{ids.map((id, index) => {
						const hint = labels[id];
						const fallback = wp.i18n.sprintf(
							wp.i18n.__('Media #%d', 'so-widgets-bundle'),
							id,
						);
						const title = field.title === false ? fallback : hint?.caption || fallback;
						const occurrence = occurrences.get(id) || 0;
						occurrences.set(id, occurrence + 1);
						return (
							<div
								className="sowb-line multiple-media-field-item"
								key={id + '-' + occurrence}
								data-id={id}
							>
								<span className="sowb-controls">
									{hint?.src && (
										<img
											src={hint.src}
											width={width}
											height={height}
											loading="lazy"
											alt=""
										/>
									)}
									<span
										className={
											field.title === false && hint?.src
												? 'screen-reader-text'
												: ''
										}
									>
										{title}
									</span>
								</span>
								<Tool
									title={wp.i18n.sprintf(
										wp.i18n.__('Move %s up', 'so-widgets-bundle'),
										title,
									)}
									icon="arrow-up-alt2"
									disabled={!index}
									onClick={() => change(move(ids, index, index - 1))}
								/>
								<Tool
									title={wp.i18n.sprintf(
										wp.i18n.__('Move %s down', 'so-widgets-bundle'),
										title,
									)}
									icon="arrow-down-alt2"
									disabled={index === ids.length - 1}
									onClick={() => change(move(ids, index, index + 1))}
								/>
								<Tool
									title={wp.i18n.sprintf(
										wp.i18n.__('Remove %s', 'so-widgets-bundle'),
										title,
									)}
									icon="trash"
									onClick={() => change(ids.filter((_, row) => row !== index))}
								/>
							</div>
						);
					})}
				</div>
			)}
			<MultipleMedia
				field={field}
				descriptionId={descriptionId}
				add={(items) => change([...ids, ...mediaList(items.map((file) => file.id))])}
			/>
		</>
	);
}

type Guidance = { descriptionId?: string; helper: ReactNode };
function Group({
	descriptionId,
	helper,
	widget,
	label,
	open = false,
	children,
}: {
	label: string;
	widget?: boolean;
	open?: boolean;
	children: ReactNode;
} & Guidance) {
	const [expanded, setExpanded] = useState(open);
	return (
		<details
			className="sowb-group"
			data-sowb-widget={widget || undefined}
			open={expanded}
			onToggle={(e) => {
				if (e.currentTarget === e.target) setExpanded(e.currentTarget.open);
			}}
		>
			<summary aria-describedby={descriptionId}>{label}</summary>
			{helper}
			{expanded && <div className="sowb-group-body">{children}</div>}
		</details>
	);
}
function Repeater(ctx: Single & Guidance) {
	const { root, path, field, commit, name } = ctx;
	const items = rows(get(root, path) ?? field.default);
	const [expanded, setExpanded] = useState<number[]>([]);
	const [removed, setRemoved] = useState<{ item: Instance; index: number }>();
	const itemTitle = field.item_name || wp.i18n.__('Item', 'so-widgets-bundle');
	const changed = (items: Instance[]) => commit(set(root, path, items));
	const switchIndex = (from: number, to: number) => {
		changed(move(items, from, to));
		setExpanded(expanded.map((index) => (index === from ? to : index === to ? from : index)));
	};
	const add = (item: Instance, index = items.length) => {
		const list = items.slice();
		list.splice(index, 0, item);
		setExpanded([...expanded.map((i) => (i >= index ? i + 1 : i)), index]);
		changed(list);
	};
	const remove = (index: number) => {
		setRemoved({ item: items[index], index });
		changed(items.filter((_, i) => i !== index));
		setExpanded(expanded.filter((i) => i !== index).map((i) => (i > index ? i - 1 : i)));
	};
	const uid = useId();
	return (
		<div
			className="sowb-repeater"
			role="group"
			aria-labelledby={uid + '-label'}
			aria-describedby={ctx.descriptionId}
		>
			<div className="sowb-line">
				<span className="sowb-label" id={uid + '-label'}>
					{field.label || humanize(name)}
				</span>
				<span className="sowb-count">{items.length}</span>
			</div>
			{ctx.helper}
			{items.map((item, index) => {
				const title = itemName(item) || itemTitle + ' ' + (index + 1);
				const open = expanded.includes(index);
				const id = uid + '-' + index;
				return (
					<section className="sowb-item" key={index}>
						<div className="sowb-line">
							<button
								type="button"
								className="sowb-item-title"
								aria-expanded={open}
								aria-controls={id}
								onClick={() =>
									setExpanded(
										open
											? expanded.filter((i) => i !== index)
											: [...expanded, index],
									)
								}
							>
								<span
									className={
										'dashicons dashicons-arrow-' +
										(open ? 'down' : 'right') +
										'-alt2'
									}
									aria-hidden="true"
								/>
								<span>{title}</span>
							</button>
							<Tool
								title={wp.i18n.sprintf(
									wp.i18n.__('Move %s up', 'so-widgets-bundle'),
									title,
								)}
								icon="arrow-up-alt2"
								disabled={index === 0}
								onClick={() => switchIndex(index, index - 1)}
							/>
							<Tool
								title={wp.i18n.sprintf(
									wp.i18n.__('Move %s down', 'so-widgets-bundle'),
									title,
								)}
								icon="arrow-down-alt2"
								disabled={index === items.length - 1}
								onClick={() => switchIndex(index, index + 1)}
							/>
							<Tool
								title={wp.i18n.sprintf(
									wp.i18n.__('Duplicate %s', 'so-widgets-bundle'),
									title,
								)}
								icon="admin-page"
								onClick={() =>
									add(duplicateRow(item, field.fields || {}), index + 1)
								}
							/>
							<Tool
								title={wp.i18n.sprintf(
									wp.i18n.__('Remove %s', 'so-widgets-bundle'),
									title,
								)}
								icon="trash"
								onClick={() => remove(index)}
							/>
						</div>
						<div id={id} hidden={!open} className="sowb-item-body">
							{open && (
								<Stack
									{...ctx}
									path={[...path, index]}
									schema={field.fields || {}}
								/>
							)}
						</div>
					</section>
				);
			})}
			<div className="sowb-controls">
				<button
					type="button"
					className="sowb-button"
					onClick={() => add(newDefaults(field.fields || {}))}
				>
					<span className="dashicons dashicons-plus-alt2" aria-hidden="true" />
					{wp.i18n.sprintf(wp.i18n.__('Add %s', 'so-widgets-bundle'), itemTitle)}
				</button>
				{removed && (
					<button
						type="button"
						className="sowb-action"
						onClick={() => {
							add(removed.item, removed.index);
							setRemoved(undefined);
						}}
					>
						{wp.i18n.__('Undo removal', 'so-widgets-bundle')}
					</button>
				)}
			</div>
		</div>
	);
}

function toggleState(source: unknown, entry: string) {
	const list = keys(source);
	return list.includes(entry) ? list.filter((item) => item !== entry) : [...list, entry];
}

const shapes = [
	'circle',
	'oval',
	'triangle',
	'square',
	'diamond',
	'rhombus',
	'parallelogram',
	'pentagon',
	'hexagon',
];
/** Only offer this migration control for a pre-existing, hidden action. */
function SavedAction({ root, path, commit }: Context) {
	const id = 'sowb-action-' + useId();
	const settings = record(get(root, path));
	const source = scalar(settings.onclick ?? settings.on_click);
	const [editing, setEditing] = useState(false);
	if (!source && !editing) return null;
	return (
		<div className="sowb-field">
			<label className="sowb-label" htmlFor={id}>
				{wp.i18n.__('Saved click action', 'so-widgets-bundle')}
			</label>
			<textarea
				id={id}
				aria-describedby={id + '-help'}
				spellCheck={false}
				rows={2}
				value={source}
				onChange={(event) => {
					setEditing(true);
					const next: Instance = { ...settings, on_click: event.target.value };
					delete next.onclick;
					commit(set(root, path, next));
				}}
			/>
			<p className="sowb-helper" id={id + '-help'}>
				{wp.i18n.__(
					'Only supported Popup Maker, Calendly and analytics actions work with an installed provider. Other code stays inactive. Use the Button ID to connect a replacement, then clear this field.',
					'so-widgets-bundle',
				)}
			</p>
		</div>
	);
}

function Control(ctx: Single) {
	const { root, path, name, commit, field, slug } = ctx;
	const id = 'sowb-' + useId();
	const { type } = field;
	const [presetUndo, setPresetUndo] = useState<{ before: Instance; after: string }>();
	const multi = field.multiple || type === 'multi-select';
	const label = field.label || humanize(name);
	const options = choices(field);
	const siteDate = name === 'date_output_format' && type === 'select' && !multi;
	const value =
		get(root, path) ??
		(siteDate ? get(root, [...path.slice(0, -1), 'date_format']) : undefined) ??
		field.default ??
		(type === 'select' && !multi ? options[0]?.[0] : '') ??
		'';
	const parent = path.slice(0, -1);
	const child = (key: string) => [...parent, key];
	if (
		name === 'content_text' &&
		!ctx.schema.content_layout &&
		['accordion', 'tabs', 'anything-carousel'].includes(slug) &&
		get(root, child('content_type')) === 'layout'
	) {
		return (
			<p role="status" className="sowb-helper">
				{wp.i18n.__(
					'This item uses a saved layout. Reactivate the layout add-on to edit it.',
					'so-widgets-bundle',
				)}
			</p>
		);
	}
	const change = (next: unknown) => {
		if (
			siteDate &&
			value !== next &&
			(slug === 'blog' || slug === 'recent-posts') &&
			!Object.hasOwn(ctx.schema, 'date_format')
		) {
			const group = { ...record(get(root, parent)) };
			if (group.date_format !== next) delete group.date_format;
			return commit(set(root, parent, { ...group, date_output_format: next }));
		}
		return commit(set(root, path, next));
	};
	const guidance = scalar(field.description)
		.replace(/<[^>]*>/g, '')
		.trim();
	const descriptionId = guidance ? id + '-help' : undefined;
	const helper = descriptionId ? (
		<p className="sowb-helper" id={descriptionId}>
			{guidance}
		</p>
	) : null;
	const props = { value, change, field, id, label, descriptionId };
	const placeholder = field.placeholder || '';
	const dimensions =
		(type === 'image-size' || type === 'image_size') && Array.isArray(value)
			? value
			: undefined;
	const selected =
		type === 'select' && !multi
			? selectChoice(scalar(value), options, field.value_aliases)
			: scalar(value);
	const text = dimensions ? 'custom_size' : siteDate ? dateChoice(selected, options) : selected;
	const raw = object(value);
	const control = () => {
		switch (type) {
			case 'checkbox':
			case 'toggle':
				return (
					<label className="sowb-check">
						<input
							type="checkbox"
							id={id}
							aria-describedby={descriptionId}
							checked={checked(value)}
							onChange={(e) => change(e.target.checked)}
						/>
						<span>{label}</span>
					</label>
				);
			case 'image-radio':
			case 'image_radio':
				return (
					<div className="sowb-image-options">
						{Object.entries(field.options || {}).map(([key, option]) => {
							const item = record(option);
							const source = scalar(item.image || item.url || option);
							const thumbnail = /^(?:https?:\/\/|\/?[\w.%-]+\/)/i.test(source);
							const caption =
								scalar(item.label || item.title) ||
								(!thumbnail && scalar(option)) ||
								humanize(key);
							return (
								<label className="sowb-image-option" key={key}>
									<input
										type="radio"
										name={id}
										value={key}
										checked={text === key}
										onChange={() => change(key)}
									/>
									{thumbnail && (
										<img
											src={source}
											alt=""
											width="64"
											height="52"
											loading="lazy"
										/>
									)}
									<span>{caption}</span>
								</label>
							);
						})}
					</div>
				);
			case 'radio':
			case 'checkboxes':
				return (
					<div className="sowb-options">
						{options.map(([key, textLabel]) => (
							<label key={key} className="sowb-check">
								<input
									type={type === 'radio' ? 'radio' : 'checkbox'}
									name={type === 'radio' ? id : undefined}
									checked={
										type === 'radio' ? key === text : keys(value).includes(key)
									}
									onChange={() =>
										change(type === 'radio' ? key : toggleState(value, key))
									}
								/>
								<span>{textLabel}</span>
							</label>
						))}
					</div>
				);
			case 'order': {
				const order = ordered(
					value,
					options.map(([key]) => key),
				);
				const counts = new Map<string, number>();
				return (
					<div className="sowb-order siteorigin-widget-order-items">
						{order.map((key, index) => {
							const title =
								options.find(([name]) => name === key)?.[1] || humanize(key);
							const occurrence = counts.get(key) ?? 0;
							counts.set(key, occurrence + 1);
							return (
								<div
									className="sowb-line siteorigin-widget-order-item"
									key={key + '-' + occurrence}
									data-value={key}
								>
									<span>{title}</span>
									<Tool
										title={wp.i18n.sprintf(
											wp.i18n.__('Move %s up', 'so-widgets-bundle'),
											title,
										)}
										icon="arrow-up-alt2"
										disabled={!index}
										onClick={() => change(move(order, index, index - 1))}
									/>
									<Tool
										title={wp.i18n.sprintf(
											wp.i18n.__('Move %s down', 'so-widgets-bundle'),
											title,
										)}
										icon="arrow-down-alt2"
										disabled={index === order.length - 1}
										onClick={() => change(move(order, index, index + 1))}
									/>
								</div>
							);
						})}
					</div>
				);
			}
			case 'multi-select':
			case 'select':
			case 'image_shape':
			case 'image-size':
			case 'image_size':
			case 'presets': {
				const custom =
					(type === 'image-size' || type === 'image_size') &&
					(slug === 'image' || field.custom_size || text === 'custom_size');
				const choices: [string, string][] = options.length
					? options
					: (type === 'image_shape'
							? shapes
							: type === 'image-size' || type === 'image_size'
								? window.sowbConfig.images
								: []
						).map((key) => [key, humanize(key)]);
				if (custom && !choices.some(([key]) => key === 'custom_size'))
					choices.push([
						'custom_size',
						wp.i18n.__('Custom dimensions', 'so-widgets-bundle'),
					]);
				const update = (item: string) => {
					if (type !== 'presets' && !field.presets && !field.values) return change(item);
					const next = applyPreset(root, path, field, item);
					setPresetUndo({ before: root, after: JSON.stringify(next) });
					commit(next);
				};
				return (
					<>
						{' '}
						<ChoiceInput
							id={id}
							label={label}
							descriptionId={descriptionId}
							field={field}
							choices={choices}
							value={multi ? keys(value) : text}
							onSingle={update}
							onMultiple={change}
						/>
						{presetUndo && presetUndo.after === JSON.stringify(root) && (
							<button
								type="button"
								className="button-link"
								onClick={() => {
									commit(presetUndo.before);
									setPresetUndo(undefined);
								}}
							>
								{wp.i18n.__('Undo preset', 'so-widgets-bundle')}
							</button>
						)}
						{custom && text === 'custom_size' && (
							<>
								<div className="sowb-controls">
									{Object.entries({
										_width: wp.i18n.__('Width', 'so-widgets-bundle'),
										_height: wp.i18n.__('Height', 'so-widgets-bundle'),
									}).map(([suffix, caption], index) => (
										<label key={suffix}>
											{caption}
											<input
												type="number"
												min={0}
												max={65535}
												value={scalar(
													dimensions
														? dimensions[index]
														: get(root, child(name + suffix)),
												)}
												onChange={(e) => {
													if (!dimensions) {
														commit(
															set(
																root,
																child(name + suffix),
																e.target.value,
															),
														);
														return;
													}
													const next = dimensions.slice();
													next[index] =
														e.target.value === ''
															? ''
															: e.target.valueAsNumber;
													// Old imported Image arrays displayed a thumbnail.
													// An actual edit opts this one size into explicit dimensions.
													if (slug === 'image' && name === 'size') {
														let updated = set(
															root,
															path,
															'custom_size',
														);
														updated = set(
															updated,
															child('size_width'),
															next[0],
														);
														commit(
															set(
																updated,
																child('size_height'),
																next[1],
															),
														);
													} else {
														change(next);
													}
												}}
											/>
										</label>
									))}
								</div>
								{(field.custom_size_enforce ??
									(name === 'size' && slug === 'image')) && (
									<label className="sowb-check">
										<input
											type="checkbox"
											checked={checked(get(root, child(name + '_enforce')))}
											onChange={(e) =>
												commit(
													set(
														root,
														child(name + '_enforce'),
														e.target.checked,
													),
												)
											}
										/>
										{wp.i18n.__('Enforce both dimensions', 'so-widgets-bundle')}
									</label>
								)}
							</>
						)}
					</>
				);
			}
			case 'slider': {
				const min = field.min ?? 0,
					max = field.max ?? 100;
				return (
					<div className="sowb-controls">
						<input
							type="range"
							id={id}
							aria-describedby={descriptionId}
							min={min}
							max={max}
							step={field.step}
							value={text || min}
							onChange={(e) => change(Number(e.target.value))}
						/>
						<input
							className="sowb-short"
							type="number"
							aria-describedby={descriptionId}
							aria-label={label}
							min={min}
							max={max}
							step={field.step}
							value={text}
							onChange={(e) => change(e.target.value)}
						/>
						{field.unit && <span>{field.unit}</span>}
					</div>
				);
			}
			case 'number':
				return (
					<input
						id={id}
						aria-describedby={descriptionId}
						type="number"
						min={field.min}
						max={field.max}
						step={field.step ?? 'any'}
						placeholder={placeholder}
						value={text}
						onChange={(e) => change(e.target.value)}
					/>
				);
			case 'font':
				return (
					<FontField
						id={id}
						descriptionId={descriptionId}
						value={text}
						onChange={change}
					/>
				);
			case 'color': {
				const palette = swatches(window.sowbConfig.palettes, field.palettes);
				const current = editableColor(text);
				const opacity = current?.opacity ?? 1;
				return (
					<>
						<div className="sowb-controls">
							<input
								type="color"
								aria-describedby={descriptionId}
								aria-label={wp.i18n.__('Choose color', 'so-widgets-bundle')}
								value={current?.base || '#000000'}
								onChange={(e) =>
									change(withOpacity(e.target.value, field.alpha ? opacity : 1))
								}
							/>
							<input
								type="text"
								id={id}
								aria-describedby={descriptionId}
								value={text}
								placeholder={
									placeholder || wp.i18n.__('Default', 'so-widgets-bundle')
								}
								onChange={(e) => change(e.target.value)}
							/>
							{text && (
								<Tool
									title={wp.i18n.__('Clear color', 'so-widgets-bundle')}
									icon="no-alt"
									onClick={() => change('')}
								/>
							)}
						</div>
						{field.alpha && current && (
							<label className="sowb-controls">
								{wp.i18n.__('Opacity', 'so-widgets-bundle')}
								<input
									type="range"
									min={0}
									max={100}
									step={1}
									value={Math.round(opacity * 100)}
									onChange={(e) =>
										change(
											withOpacity(current.base, Number(e.target.value) / 100),
										)
									}
								/>
								<span>{Math.round(opacity * 100)}%</span>
							</label>
						)}
						{palette.length > 0 && (
							<div
								className="sowb-palette"
								role="group"
								aria-label={wp.i18n.__('Color palette', 'so-widgets-bundle')}
							>
								{palette.map((color) => (
									<button
										type="button"
										key={color}
										title={color}
										aria-label={wp.i18n.sprintf(
											wp.i18n.__('Use color %s', 'so-widgets-bundle'),
											color,
										)}
										style={{ backgroundColor: color }}
										aria-pressed={text.toLowerCase() === color.toLowerCase()}
										onClick={() => change(color)}
									/>
								))}
							</div>
						)}
					</>
				);
			}
			case 'measurement':
				return (
					<Measurement
						id={id}
						descriptionId={descriptionId}
						label={label}
						text={text}
						change={change}
						field={field}
						saved={measurementUnit(slug, name, text, get(root, child(name + '_unit')))}
					/>
				);
			case 'multi-measurement':
			case 'multi_measurement':
				return (
					<input
						type="text"
						id={id}
						aria-describedby={descriptionId}
						value={text}
						placeholder={placeholder || '0px 0px 0px 0px'}
						onChange={(e) => change(e.target.value)}
					/>
				);
			case 'media': {
				const fallback = child(name + '_fallback');
				return (
					<MediaPicker
						{...props}
						fallback={scalar(get(root, fallback))}
						change={(next) => commit(set(set(root, path, next), fallback, ''))}
						select={(file) => commit(set(set(root, path, file.id), fallback, file.url))}
					/>
				);
			}
			case 'multiple_media':
			case 'multiple-media': {
				const config = field.repeater;
				if (!config) return <MediaSelection {...props} />;
				const target = child(config.field);
				const add = (files: MediaItem[]) =>
					commit(
						set(root, target, [
							...rows(get(root, target)),
							...files.map((file) => mediaItem(config.setting, file.id, file.url)),
						]),
					);
				return <MultipleMedia field={field} descriptionId={descriptionId} add={add} />;
			}
			case 'icon':
				return <IconPicker {...props} />;
			case 'autocomplete':
				return (
					<div
						className={
							'siteorigin-widget-field-type-autocomplete siteorigin-widget-field-' +
							name.replace(/[^a-zA-Z0-9_-]/g, '')
						}
					>
						<input
							id={id}
							className="siteorigin-widget-input siteorigin-widget-autocomplete-input"
							aria-describedby={descriptionId}
							placeholder={placeholder}
							autoComplete="off"
							value={Array.isArray(value) ? value.map(scalar).join(',') : text}
							onChange={(event) => change(event.target.value)}
						/>
						<Autocomplete field={field} value={value} change={change} />
					</div>
				);
			case 'link':
				return <LinkPicker {...props} />;
			case 'tinymce': {
				const editor = child(name + '_selected_editor');
				return (
					<RichField
						{...props}
						source={get(root, editor) === 'html'}
						mode={(source) => commit(set(root, editor, source ? 'html' : 'tinymce'))}
					/>
				);
			}
			case 'posts':
				return <PostQuery {...props} />;
			case 'builder':
				return (
					<Builder
						value={value}
						onChange={change}
						builderType={field.builder_type || 'sow-builder-field'}
					/>
				);
			case 'location': {
				const location =
					scalar(raw.address || raw.location || raw.name) ||
					(raw.lat !== undefined && raw.lng !== undefined
						? scalar(raw.lat) + ', ' + scalar(raw.lng)
						: text);
				return (
					<textarea
						rows={field.rows ?? 2}
						id={id}
						aria-describedby={descriptionId}
						placeholder={
							placeholder || wp.i18n.__('Address or coordinates', 'so-widgets-bundle')
						}
						value={location}
						onChange={(e) => change(e.target.value)}
					/>
				);
			}
			case 'date_range':
			case 'date-range':
				return <DateRange {...props} />;
			case 'textarea':
			case 'html':
			case 'code':
				return (
					<textarea
						id={id}
						aria-describedby={descriptionId}
						rows={field.rows ?? 4}
						placeholder={placeholder}
						value={text}
						onChange={(e) => change(e.target.value)}
					/>
				);
			case 'label':
			case 'message':
			case 'information':
				return <p>{label}</p>;
			default: {
				const kind = /secret_key|password/i.test(name)
					? 'password'
					: ['email', 'date', 'url', 'time', 'password'].includes(type)
						? type
						: 'text';
				return (
					<input
						id={id}
						aria-describedby={descriptionId}
						type={kind}
						autoComplete={kind === 'password' ? 'new-password' : undefined}
						value={text}
						placeholder={placeholder}
						onChange={(e) => change(e.target.value)}
					/>
				);
			}
		}
	};
	if (type === 'html' && field.markup !== undefined) {
		// PHP supplies strictly filtered instructional markup, never an instance value.
		return (
			<div
				className="sowb-instructions"
				data-field={name}
				dangerouslySetInnerHTML={{ __html: field.markup }}
			/>
		);
	}
	if (type === 'toggle' && field.fields) {
		const enabled = toggleEnabled(value, field.default ?? field.state);
		return (
			<div className="sowb-stack">
				<label className="sowb-check">
					<input
						id={id}
						aria-describedby={descriptionId}
						type="checkbox"
						checked={enabled}
						onChange={(e) => change(toggleValue(value, e.target.checked))}
					/>
					<span>{label}</span>
				</label>
				{helper}
				{enabled && <Stack {...ctx} schema={field.fields} />}
			</div>
		);
	}
	if (type === 'section' || type === 'widget' || type === 'tabs') {
		const nested = field.class && window.sowbConfig.widgets[field.class];
		const schema = field.fields || (nested ? nested.fields : {});
		const legacyAction =
			schema.on_click?.hidden &&
			((slug === 'button' && name === 'attributes') ||
				(slug === 'contact' && name === 'settings'));
		const saved = legacyAction && record(value);
		const scope =
			type === 'widget'
				? {
						slug: nested ? nested.slug : '',
						visible: createVisibility(nested ? nested.slug : '', schema, root, path),
					}
				: {};
		return (
			<Group
				widget={type === 'widget'}
				descriptionId={descriptionId}
				helper={helper}
				label={label}
				open={
					(slug === 'headline' && name === 'headline') ||
					!!(saved && (saved.onclick ?? saved.on_click))
				}
			>
				{legacyAction && <SavedAction {...ctx} />}
				{Object.keys(schema).length ? (
					<Stack {...ctx} {...scope} schema={schema} />
				) : (
					<p className="sowb-helper">
						{wp.i18n.__(
							'This component is unavailable. Your values are preserved.',
							'so-widgets-bundle',
						)}
					</p>
				)}
			</Group>
		);
	}
	if (type === 'repeater')
		return <Repeater {...ctx} descriptionId={descriptionId} helper={helper} />;
	if (
		type === 'posts' ||
		(field.repeater && (type === 'multiple-media' || type === 'multiple_media'))
	)
		return (
			<>
				{control()}
				{helper}
			</>
		);
	const check = ['checkbox', 'toggle', 'message', 'label', 'information'].includes(type);
	const group = [
		'builder',
		'image-radio',
		'image_radio',
		'radio',
		'checkboxes',
		'order',
		'multiple_media',
		'multiple-media',
		'date_range',
		'date-range',
		'icon',
	].includes(type);
	return (
		<div
			className={'sowb-field sowb-field-' + type}
			data-field={name}
			data-sow-field-type={type}
			role={group ? 'group' : undefined}
			aria-labelledby={group ? id + '-label' : undefined}
			aria-describedby={group ? descriptionId : undefined}
		>
			{!check &&
				(group ? (
					<span className="sowb-label" id={id + '-label'}>
						{label}
					</span>
				) : (
					<label className="sowb-label" htmlFor={id}>
						{label}
					</label>
				))}
			{control()}
			{slug === 'contact' &&
				name === 'from' &&
				path[0] === 'settings' &&
				conflictingMailbox(root.settings) && (
					<p className="sowb-helper" role="status">
						{wp.i18n.__(
							'The sender and recipient use the same email address. Use a different sender address on your site’s domain to help messages reach your inbox.',
							'so-widgets-bundle',
						)}
					</p>
				)}
			{wp.hooks.applyFilters('siteorigin.widgets.field', null, {
				id,
				label,
				field,
				name,
				descriptionId,
				path,
				value,
				onChange: change,
				root,
				commit,
				slug,
			})}
			{helper}
		</div>
	);
}

function show(ctx: Context, name: string, field: Definition): boolean {
	if (field.hidden || field.type === 'hidden') return false;
	const { slug, root, path, schema } = ctx;
	const sibling = (other: string) => get(root, [...path, other]) ?? schema[other]?.default;
	let visible = ctx.visible([...path, name]);
	if (schema.content_type && schema.content_layout && schema.content_text) {
		if (name === 'content_layout') visible = sibling('content_type') === 'layout';
		if (name === 'content_text') visible = sibling('content_type') !== 'layout';
	}
	return !!wp.hooks.applyFilters('siteorigin.widgets.fieldVisible', visible, {
		slug,
		name,
		field,
		path: [...path, name],
		root,
		sibling,
	});
}

function Stack(ctx: Context) {
	if (ctx.path.length > 24)
		return <p>{wp.i18n.__('This item is nested too deeply.', 'so-widgets-bundle')}</p>;
	return (
		<div className="sowb-stack">
			{Object.entries(ctx.schema).map(([name, field]) =>
				field && show(ctx, name, field) ? (
					<Control
						key={name}
						{...ctx}
						name={name}
						field={field}
						path={[...ctx.path, name]}
					/>
				) : null,
			)}
		</div>
	);
}

export function Fields({ widgetClass = '', schema, value, onChange }: Props) {
	const host = useRef<HTMLDivElement>(null);
	const widget = window.sowbConfig.widgets[widgetClass];
	const fields = schema || widget?.fields;
	if (!fields)
		return (
			<p>{wp.i18n.__('Widget unavailable. Your data is preserved.', 'so-widgets-bundle')}</p>
		);
	const initial = !schema && widget ? widget.defaults : {};
	const saved = slideFields(schema ? '' : widget?.slug || '', { ...initial, ...record(value) });
	const root = Object.keys(record(value)).some(
		(key) =>
			Object.hasOwn(fields, key) ||
			(key === 'date_format' && Object.hasOwn(fields, 'date_output_format')),
	)
		? saved
		: newDefaults(fields, saved);
	const visible = createVisibility(widget?.slug || '', fields, root);
	const update = (next: Instance) => {
		rememberForm(host.current, next);
		onChange(next);
	};
	return (
		<div
			className="sowb-fields sowb-form"
			data-id-base={widget?.id}
			ref={(node) => {
				host.current = node;
				trackForm(node, widgetClass, widget?.id || '', root, fields, visible, update);
			}}
		>
			<Stack
				schema={fields}
				root={root}
				commit={update}
				path={[]}
				slug={widget?.slug || ''}
				visible={visible}
			/>
		</div>
	);
}
