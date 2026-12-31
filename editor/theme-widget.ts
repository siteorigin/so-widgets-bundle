import { readForm } from './model.ts';
import type { Instance } from './model.ts';

type ThemeSetting = {
	container: { 0?: HTMLElement };
	params: { type?: string };
	setting: { get: () => unknown };
	getFormValues: () => { siteorigin_settings_widget?: Record<number, Instance> };
};

/** Corp and Unwind collect named inputs on Close. Restore their nested theme
 * setting before the theme adds panels_info and updates the preview. */
export function themeWidget(host: HTMLElement, input: HTMLInputElement) {
	if (input.name !== 'siteorigin_settings_widget[1][_sow_data]') return;
	const form = host.closest<HTMLElement>('.so-widget-form[data-widget-class]');
	if (!form || !host.dataset.sowClass || form.dataset.widgetClass !== host.dataset.sowClass)
		return;
	const element = form.closest<HTMLElement>('.customize-control-siteorigin-widget-setting');
	const prefix = 'customize-control-';
	if (!element?.id.startsWith(prefix)) return;

	const api = wp.customize;
	let disposed = false;
	let release: (() => void) | undefined;
	api?.control?.(element.id.slice(prefix.length), (control: ThemeSetting) => {
		if (
			disposed ||
			control.container?.[0] !== element ||
			control.params?.type !== 'siteorigin-widget-setting' ||
			typeof control.getFormValues !== 'function'
		)
			return;
		const collect = control.getFormValues;
		const nested = function (this: ThemeSetting) {
			const result = collect.call(this);
			if (disposed || this !== control) return result;
			const fields = result?.siteorigin_settings_widget;
			const row = fields?.[1];
			if (
				fields &&
				row &&
				typeof row._sow_data === 'string' &&
				row._sow_data === input.value
			) {
				const { _sow_data, ...other } = row;
				const data = (_sow_data ? readForm(_sow_data) : undefined) ?? control.setting.get();
				fields[1] = data && typeof data === 'object' ? { ...data, ...other } : other;
			}
			return result;
		};
		control.getFormValues = nested;
		release = () => {
			if (control.getFormValues === nested) control.getFormValues = collect;
		};
	});
	return () => {
		disposed = true;
		release?.();
	};
}
