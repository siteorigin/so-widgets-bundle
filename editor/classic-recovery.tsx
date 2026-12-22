import type { ComponentType } from 'react';
import { isHTML } from './dom.ts';
import { ClassicDrafts } from './classic-drafts.ts';
import { readForm } from './model.ts';
import type { Instance, Props, Settings } from './model.ts';

type ClassicForm = Props & {
	host: HTMLElement;
	input: HTMLInputElement;
	Component: ComponentType<Props>;
};
declare global {
	interface Window {
		sowbClassicRecovery?: (config: Settings) => ComponentType<ClassicForm> | undefined;
	}
}

window.sowbClassicRecovery = (config) => {
	const { useState } = wp.element;
	const drafts = new ClassicDrafts(config?.classicDrafts || '');
	const intentional = new WeakSet<HTMLElement>();
	if (config?.classicDrafts !== undefined) drafts.receive(() => window.sessionStorage);
	if (config?.classicDrafts) {
		window.addEventListener('pagehide', (event) =>
			drafts.handoff(() => window.sessionStorage, event.persisted),
		);
		for (const name of ['input', 'pointerdown', 'keydown', 'click'])
			document.addEventListener(
				name,
				(event) => {
					const target = event.target;
					if (!event.isTrusted || !isHTML(target)) return;
					const form = target.closest<HTMLElement>('.sowb-mount[data-sow-draft]');
					if (form) intentional.add(form);
					if (
						name !== 'click' ||
						!target.closest(
							'.widget-control-close,.widget-control-remove,.widget-control-save',
						)
					)
						return;
					const current = target
						.closest('.widget')
						?.querySelector<HTMLElement>('.sowb-mount[data-sow-draft]');
					const input = current?.querySelector<HTMLInputElement>('.sowb-value');
					if (current && input) {
						const fields = config.widgets[current.dataset.sowClass || '']?.fields;
						const value = readForm(input.value);
						if (
							target.closest('.widget-control-save') &&
							fields &&
							value &&
							current.dataset.sowDraft
						)
							drafts.submit(input.name, current.dataset.sowDraft, value, fields);
						else drafts.forget(input.name);
						current.dispatchEvent(new Event('sowb:discard-draft'));
					}
				},
				true,
			);
	}

	if (!config.classicDrafts) return;
	return function Recovery({ host, input, Component, onChange, ...props }: ClassicForm) {
		const [initial] = useState(props.value);
		const baseline =
			config.classicDrafts && host.dataset.sowDraft?.startsWith(config.classicDrafts + '.')
				? host.dataset.sowDraft
				: undefined;
		const fields = config.widgets[host.dataset.sowClass || '']?.fields;
		const [draft, setDraft] = useState(() =>
			baseline && fields && initial
				? drafts.offer(input.name, baseline, initial, fields)
				: undefined,
		);
		wp.element.useEffect(() => {
			if (!draft) return;
			const clear = () => setDraft(undefined);
			host.addEventListener('sowb:discard-draft', clear);
			return () => host.removeEventListener('sowb:discard-draft', clear);
		}, [host, draft]);
		const change = (next: Instance, restore = false) => {
			if (draft) setDraft(undefined);
			const focused = host.ownerDocument.activeElement;
			if (
				config?.classicDrafts &&
				baseline &&
				fields &&
				initial &&
				(restore ||
					intentional.has(host) ||
					(focused?.matches('.sowb-visual iframe') && host.contains(focused)))
			)
				drafts.remember(input.name, baseline, initial, next, fields);
			onChange(next);
		};
		return (
			<>
				{draft && (
					<div
						className="sowb-recovery"
						role="group"
						aria-label={wp.i18n.__('Unsaved widget changes', 'so-widgets-bundle')}
					>
						<p>
							{wp.i18n.__(
								'This tab has unsaved changes to this widget. Restoring replaces the fields you edited. Save the widget to keep the changes.',
								'so-widgets-bundle',
							)}
						</p>
						<button
							type="button"
							className="button button-primary"
							onClick={() => change(draft, true)}
						>
							{wp.i18n.__('Restore changes', 'so-widgets-bundle')}
						</button>{' '}
						<button
							type="button"
							className="button"
							onClick={() => {
								drafts.forget(input.name);
								setDraft(undefined);
							}}
						>
							{wp.i18n.__('Discard changes', 'so-widgets-bundle')}
						</button>
					</div>
				)}
				<Component {...props} onChange={change} />
			</>
		);
	};
};
