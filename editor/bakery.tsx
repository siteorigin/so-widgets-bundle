import { Fields } from './fields.tsx';
import { newDefaults, object, record, scalar } from './model.ts';
import type { Instance } from './model.ts';

type Parameters = { widget_class: string; widget_data: Instance };

const entities: Record<string, string> = {
	'&': '&amp;',
	'<': '&lt;',
	'>': '&gt;',
	'"': '&quot;',
	"'": '&#039;',
	'[': '&#91;',
	']': '&#93;',
	'\\': '&#92;',
};

/** Keep the shortcode parser from treating a nested list as a closing tag. */
function parameter(value: Parameters) {
	const escaped = JSON.stringify(value).replace(
		/[&<>"'\[\]\\]/g,
		(character) => entities[character],
	);
	return escaped.replace(/&/g, '&amp;');
}

export function Bakery({ host, input }: { host: HTMLElement; input: HTMLInputElement }) {
	const { useId, useState, useRef } = wp.element;
	const id = useId();
	const [pending, choose] = useState('');
	const initial = object(host.dataset.sowValue || '');
	const [params, setParams] = useState<Parameters>(() => ({
		widget_class: scalar(initial.widget_class),
		widget_data: record(initial.widget_data),
	}));
	const recent = useRef(new Map<string, Instance>());
	const definitions = window.sowbConfig.widgets;
	const active = params.widget_class;
	const selected = active && Object.hasOwn(definitions, active) ? definitions[active] : undefined;
	const unavailable = !!(active && !selected) || !!(host.dataset.sowInvalid && !active);
	function commit(key: string, value: Instance) {
		const updated = { widget_class: key, widget_data: value };
		recent.current.set(key, value);
		setParams(updated);
		input.value = parameter(updated);
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}
	function activate(name: string) {
		if (!Object.hasOwn(definitions, name)) return;
		recent.current.set(active, params.widget_data);
		const widget = definitions[name];
		commit(name, recent.current.get(name) ?? newDefaults(widget.fields, widget.defaults));
		choose('');
	}
	return (
		<div className="sowb-fields sowb-stack">
			<div className="sowb-field">
				<label className="sowb-label" htmlFor={id}>
					{wp.i18n.__('Choose a widget', 'so-widgets-bundle')}
				</label>
				<select
					id={id}
					name="so_widget_class"
					value={pending || active}
					onChange={(event) => {
						const next = event.target.value;
						if (next === active) choose('');
						else if (active || unavailable) choose(next);
						else activate(next);
					}}
				>
					<option disabled value="">
						{wp.i18n.__('Select a widget', 'so-widgets-bundle')}
					</option>
					{active && !selected && (
						<option value={active} disabled>
							{active}
						</option>
					)}
					{Object.entries(definitions)
						.filter(([key, item]) => item.active || key === active)
						.sort(([, a], [, b]) => a.name.localeCompare(b.name))
						.map(([key, widget]) => (
							<option key={key} value={key}>
								{widget.name}
							</option>
						))}
				</select>
			</div>
			{pending && (
				<div role="group" className="sowb-field">
					<p>
						{wp.i18n.__(
							'Switch widgets? Only the selected widget will be saved.',
							'so-widgets-bundle',
						)}
					</p>
					<div className="sowb-controls">
						<button
							type="button"
							className="sowb-button"
							onClick={() => activate(pending)}
						>
							{wp.i18n.__('Switch widget', 'so-widgets-bundle')}
						</button>
						<button type="button" className="sowb-button" onClick={() => choose('')}>
							{wp.i18n.__('Cancel', 'so-widgets-bundle')}
						</button>
					</div>
				</div>
			)}
			{unavailable && (
				<p role="alert">
					{wp.i18n.__(
						'This widget could not be loaded. The saved data has been left unchanged.',
						'so-widgets-bundle',
					)}
				</p>
			)}
			{selected && (
				<Fields
					key={active}
					widgetClass={active}
					value={params.widget_data}
					onChange={(value) => commit(active, value)}
				/>
			)}
		</div>
	);
}
