import type { Definition } from './model.ts';
import { changeVisible, matchingChoices, selectClasses, type Option } from './selection.ts';

const { useState } = wp.element;

type Props = {
	id: string;
	label: string;
	descriptionId?: string;
	field: Definition;
	choices: Option[];
	value: string | string[];
	onSingle: (value: string) => void;
	onMultiple: (value: string[]) => void;
};

/** A native select keeps the extension's classes, selection and keyboard controls. */
export function ChoiceInput({
	id,
	label,
	descriptionId,
	field,
	choices,
	value,
	onSingle,
	onMultiple,
}: Props) {
	const [search, setSearch] = useState('');
	const searchEnabled = !!field.select2;
	const visible = searchEnabled ? matchingChoices(choices, search) : choices;
	const filtered = visible !== choices;
	const current =
		typeof value === 'string' && !visible.some(([key]) => key === value)
			? choices.find(([key]) => key === value)?.[1] ||
				value ||
				wp.i18n.__('Choose…', 'so-widgets-bundle')
			: undefined;
	return (
		<>
			{searchEnabled && (
				<input
					type="search"
					aria-label={wp.i18n.sprintf(
						wp.i18n.__('Search %s', 'so-widgets-bundle'),
						label,
					)}
					aria-controls={id}
					placeholder={wp.i18n.__('Search choices', 'so-widgets-bundle')}
					autoComplete="off"
					value={search}
					onChange={(event) => setSearch(event.target.value)}
					onKeyDown={(event) => {
						if (event.nativeEvent.isComposing) return;
						if (event.key === 'Escape' && search) {
							event.preventDefault();
							event.stopPropagation();
							setSearch('');
						} else if (event.key === 'Enter') {
							event.preventDefault();
							event.stopPropagation();
							if (filtered && visible.length === 1 && typeof value === 'string')
								onSingle(visible[0][0]);
							event.currentTarget.ownerDocument.getElementById(id)?.focus();
						}
					}}
				/>
			)}
			<select
				id={id}
				aria-describedby={descriptionId}
				className={selectClasses(field)}
				multiple={Array.isArray(value)}
				value={value}
				onChange={(event) => {
					if (!Array.isArray(value)) return onSingle(event.target.value);
					const selected = Array.from(
						event.target.selectedOptions,
						(option) => option.value,
					);
					onMultiple(filtered ? changeVisible(value, visible, selected) : selected);
				}}
			>
				{current !== undefined && <option value={value}>{current}</option>}
				{visible.map(([key, title]) => (
					<option key={key} value={key}>
						{title}
					</option>
				))}
			</select>
			{filtered && (
				<small role="status">
					{wp.i18n.sprintf(
						wp.i18n._n(
							'%d matching choice',
							'%d matching choices',
							visible.length,
							'so-widgets-bundle',
						),
						visible.length,
					)}
				</small>
			)}
		</>
	);
}
