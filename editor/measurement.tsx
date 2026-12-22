import type { Definition } from './model.ts';
import { measurementParts } from './legacy.ts';

const { useState } = wp.element;

type Props = {
	descriptionId?: string;
	id: string;
	label: string;
	field: Definition;
	text: string;
	saved: string;
	change: (value: string) => void;
};

/**
 * Keep a local draft so typing a decimal does not jump past a suffix.
 * Commit the complete length immediately, including on a quick Apply.
 */
export function Measurement({ id, descriptionId, label, field, text, saved, change }: Props) {
	const [draft, setDraft] = useState<{ visible: string; accepted: string; unit: string }>();
	const local = draft?.accepted === text ? draft : undefined;
	const visible = local?.visible ?? text;
	const parts = measurementParts(field, visible, saved, local?.unit);
	const input = (visible: string) => {
		const next = measurementParts(field, visible, saved, parts.selected);
		const accepted = next.bare ? visible + next.selected : visible;
		setDraft({ visible, accepted, unit: next.selected });
		change(accepted);
	};
	const select = (unit: string) => {
		if (!parts.number) {
			setDraft({ visible, accepted: text, unit });
			return;
		}
		setDraft(undefined);
		change(parts.number + unit);
	};
	return (
		<div className="sowb-controls">
			<input
				type="text"
				id={id}
				aria-describedby={descriptionId}
				placeholder={field.placeholder || wp.i18n.__('Default', 'so-widgets-bundle')}
				value={visible}
				onChange={(event) => input(event.target.value)}
				onBlur={() => {
					if (visible) setDraft(undefined);
				}}
			/>
			<select
				aria-describedby={descriptionId}
				className="sowb-short"
				aria-label={wp.i18n.sprintf(wp.i18n.__('%s unit', 'so-widgets-bundle'), label)}
				value={parts.selected}
				disabled={!!visible && !parts.number}
				onChange={(event) => select(event.target.value)}
			>
				{parts.units.map((unit) => (
					<option key={unit} value={unit}>
						{unit}
					</option>
				))}
			</select>
		</div>
	);
}
