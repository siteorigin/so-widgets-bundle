import { builderSource } from './legacy.ts';
import type { Instance } from './model.ts';

const { useLayoutEffect, useState, useRef } = wp.element;

type FieldProps = {
	value: unknown;
	onChange: (value: unknown) => void;
	builderType: string;
};
type Controller = {
	dialog: {
		openDialog(): void;
		on(event: 'close_dialog', handler: () => void): void;
		off(event: 'close_dialog', handler: () => void): void;
		remove?(): void;
	};
	remove?(): void;
	setData(data: Instance): void;
	model: {
		loadFailed?: boolean;
		getPanelsData(): Instance;
	};
};
type Legacy = {
	(element: Element): {
		soPanelsSetupBuilderWidget(config: { builderType: string }): void;
		data(key: 'builder'): Controller | undefined;
	};
	fn: { soPanelsSetupBuilderWidget?: unknown };
};

function legacy() {
	const api = (window as Window & { jQuery?: Legacy }).jQuery;
	return typeof api?.fn?.soPanelsSetupBuilderWidget === 'function' ? api : undefined;
}

type Editor = {
	view: Controller;
	text: string;
	dispose(): void;
	load(text: string): void;
};

/** Page Builder 2 provides a jQuery dialog adapter with an unnamed JSON data field. */
export function Builder({ value, onChange, builderType }: FieldProps) {
	const container = useRef<HTMLDivElement>(null);
	const editor = useRef<Editor | undefined>(undefined);
	const [failed, setFailed] = useState(false);
	const [, loaded] = useState(false);
	const Layout = window.SiteOriginPanels?.LayoutField;
	const provider = legacy();
	const source = Layout ? undefined : builderSource(value);
	const latest = useRef({ source, onChange });
	latest.current = { source, onChange };

	useLayoutEffect(() => {
		if (Layout || provider || document.readyState === 'complete') return;
		// A footer script can register after the form was first mounted.
		const ready = () => loaded(true);
		window.addEventListener('load', ready, { once: true });
		return () => window.removeEventListener('load', ready);
	}, [Layout, provider]);

	useLayoutEffect(() => {
		return () => {
			editor.current?.dispose();
			editor.current = undefined;
		};
	}, [Layout, provider, builderType]);

	useLayoutEffect(() => {
		const mounted = editor.current;
		if (!mounted || !source || source.text === mounted.text) return;
		try {
			mounted.load(source.text);
		} catch {
			setFailed(true);
		}
	}, [source?.text]);

	if (Layout) return <Layout value={value || {}} onChange={onChange} builderType={builderType} />;
	if (!provider)
		return (
			<p className="sowb-helper">
				{wp.i18n.__(
					'Activate SiteOrigin Page Builder to edit this saved layout.',
					'so-widgets-bundle',
				)}
			</p>
		);
	if (failed || !source)
		return (
			<p role="alert" className="sowb-helper">
				{wp.i18n.__(
					'The saved layout could not be opened. Its data is preserved.',
					'so-widgets-bundle',
				)}
			</p>
		);

	function open() {
		const root = container.current;
		if (!root || !provider || !source) return;
		try {
			if (!editor.current) {
				// Load on demand so collapsed repeater rows do not create hidden
				// dialogs. PB owns this subtree and React owns the surrounding form.
				const input = root.ownerDocument.createElement('input');
				input.type = 'hidden';
				input.className = 'panels-data';
				input.value = source.text;
				root.replaceChildren(input);
				provider(root).soPanelsSetupBuilderWidget({ builderType });
				const field = provider(input);
				const view = field.data('builder');
				if (!view?.dialog) {
					setFailed(true);
					return;
				}
				// The old widget adapter normally synchronizes its hidden field at
				// parent dialog close. React must see nested edits before that happens.
				const snapshot = () => JSON.stringify(view.model.getPanelsData());
				let previous = snapshot();
				const save = () => {
					const saved = latest.current;
					if (!saved.source || view.model.loadFailed) return;
					const current = snapshot();
					if (current === previous) return;
					previous = current;
					const next = saved.source.write(JSON.parse(current));
					const updated = builderSource(next);
					if (!updated || updated.text === bridge.text) return;
					bridge.text = updated.text;
					saved.onChange(next);
				};
				const bridge: Editor = {
					text: source.text,
					view,
					load(text) {
						view.setData(
							text ? JSON.parse(text) : { grids: [], grid_cells: [], widgets: [] },
						);
						previous = snapshot();
						this.text = text;
					},
					dispose() {
						view.dialog.off('close_dialog', save);
						view.dialog.remove?.();
						view.remove?.();
						root.replaceChildren();
					},
				};
				editor.current = bridge;
				view.dialog.on('close_dialog', save);
			}
			editor.current.view.dialog.openDialog();
		} catch {
			setFailed(true);
		}
	}

	return (
		<>
			<button
				type="button"
				className="button-secondary siteorigin-panels-display-builder"
				onClick={open}
			>
				{wp.i18n.__('Open Builder', 'so-widgets-bundle')}
			</button>
			<div
				ref={container}
				className="siteorigin-page-builder-field"
				data-mode="dialog"
				data-type={builderType}
			/>
		</>
	);
}
