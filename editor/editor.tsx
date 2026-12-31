import { themeWidget } from './theme-widget.ts';
import { Bakery } from './bakery.tsx';
import { isHTML } from './dom.ts';
import { analysis, registerAnalysis } from './analysis.ts';
import { registerBlocks } from './blocks.tsx';
import { preserveDetachedWidgets } from './pattern-detach.ts';
import { bindValidation } from './validation.ts';
import { Fields } from './fields.tsx';
import { RichField } from './rich.tsx';
import { ClassicPicker } from './pickers.tsx';
import { object, readForm, scalar } from './model.ts';
import type { Instance, Schema } from './model.ts';

const config = window.sowbConfig;
const { useState } = wp.element;

const Recovery =
	config?.classicDrafts !== undefined ? window.sowbClassicRecovery?.(config) : undefined;

function Classic({ host, input }: { host: HTMLElement; input: HTMLInputElement }) {
	wp.element.useLayoutEffect(() => themeWidget(host, input), [host, input]);
	const control = host.dataset.sowType === 'control';
	const [state, setState] = useState<Instance | undefined>(() =>
		control ? { selection: input.value } : readForm(input.value),
	);
	if (host.dataset.sowType === 'wpbakery') return <Bakery host={host} input={input} />;
	const schema = host.dataset.sowSchema
		? (readForm(host.dataset.sowSchema) as Schema | undefined)
		: undefined;
	if (!state || (host.dataset.sowSchema && !schema)) {
		return (
			<p role="alert">
				{wp.i18n.__(
					'This widget could not be loaded. The saved data has been left unchanged.',
					'so-widgets-bundle',
				)}
			</p>
		);
	}
	const change = (next: Instance) => {
		const submitted = control ? next.selection : next;
		if (Array.isArray(submitted)) input.value = submitted.map(scalar).join(',');
		else
			input.value =
				submitted && typeof submitted === 'object'
					? JSON.stringify(submitted)
					: scalar(submitted);
		setState(next);
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.dispatchEvent(new Event('change', { bubbles: true }));
		// Beaver Builder binds key listeners to the original widget fields
		// before React inserts the controls, including the hidden value.
		if (host.closest('form.fl-builder-settings'))
			input.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
	};
	const props = { widgetClass: host.dataset.sowClass, schema, value: state, onChange: change };
	return Recovery && host.dataset.sowDraft ? (
		<Recovery host={host} input={input} Component={Fields} {...props} />
	) : (
		<Fields {...props} />
	);
}
function LegacyRich({ host, input }: { host: HTMLElement; input: HTMLTextAreaElement }) {
	const selected = host.querySelector<HTMLInputElement>(':scope > .sowb-visual-mode');
	const [html, setHtml] = useState(selected?.value === 'html');
	const [options] = useState(() => object(host.dataset.editorSettings));
	const [value, setValue] = useState(
		typeof options.display === 'string' ? options.display : input.value,
	);
	const tools = object(options.media_tools);
	wp.element.useLayoutEffect(() => {
		input.hidden = true;
		return () => {
			input.hidden = false;
		};
	}, [input]);
	const notify = (node: HTMLElement) => {
		node.dispatchEvent(new Event('input', { bubbles: true }));
		node.dispatchEvent(new Event('change', { bubbles: true }));
	};
	return (
		<RichField
			id={input.id + '-control'}
			label={input.getAttribute('aria-label') || wp.i18n.__('Text', 'so-widgets-bundle')}
			field={{
				type: 'tinymce',
				rows: input.rows,
				visual: options.tinymce ? object(options.tinymce) : undefined,
				media_buttons: options.media_buttons !== false,
				media_tools:
					typeof tools.html === 'string' && typeof tools.target === 'string'
						? { html: tools.html, target: tools.target }
						: undefined,
				quicktags_buttons: options.quicktags
					? String(object(options.quicktags).buttons || '').split(',')
					: undefined,
			}}
			source={html}
			mode={(next) => {
				if (selected) {
					selected.value = next ? 'html' : 'tinymce';
					notify(selected);
				}
				setHtml(next);
			}}
			value={value}
			change={(next) => {
				input.value = String(next);
				setValue(input.value);
				notify(input);
			}}
		/>
	);
}
function bindClassic() {
	const mounts = new Map<HTMLElement, () => void>();
	function mount(host: HTMLElement) {
		const root = host.querySelector<HTMLElement>(':scope > .sowb-fields-root');
		const input = host.querySelector<HTMLInputElement | HTMLTextAreaElement>(
			':scope > .sowb-value',
		);
		if (!root || !input || mounts.has(root) || host.closest('#available-widgets')) return;
		const content =
			input instanceof HTMLTextAreaElement ? (
				<LegacyRich host={host} input={input} />
			) : host.dataset.sowType === 'link' || host.dataset.sowType === 'autocomplete' ? (
				<ClassicPicker host={host} input={input} />
			) : (
				<Classic host={host} input={input} />
			);
		root.replaceChildren();
		if (wp.element.createRoot) {
			const target = wp.element.createRoot(root);
			target.render(content);
			mounts.set(root, () => target.unmount());
		} else if (wp.element.render) {
			wp.element.render(content, root);
			mounts.set(root, () => wp.element.render?.(null, root));
		}
	}
	function scan(el: Element) {
		if (isHTML(el) && el.matches('.sowb-mount')) mount(el);
		el.querySelectorAll<HTMLElement>('.sowb-mount').forEach(mount);
	}
	scan(document.documentElement);
	new MutationObserver((events) => {
		for (const [node, dispose] of mounts)
			if (!node.isConnected) {
				dispose();
				mounts.delete(node);
			}
		for (const event of events)
			for (const node of event.addedNodes) if (isHTML(node)) scan(node);
	}).observe(document.body, { childList: true, subtree: true });
}
function bindAdmin() {
	const admin = document.querySelector('.sowb-admin');
	if (!admin) return;
	const cards = admin.querySelectorAll<HTMLElement>('.sowb-admin-grid article');
	const search = admin.querySelector<HTMLInputElement>('input[type=search]');
	search?.addEventListener('input', () => {
		const query = search.value.toLowerCase().trim();
		cards.forEach((card) => {
			card.hidden = !card.textContent?.toLowerCase().includes(query);
		});
	});
	admin.querySelectorAll<HTMLElement>('[data-enable]').forEach((action) =>
		action.addEventListener('click', () => {
			cards.forEach((card) => {
				const input = card.querySelector<HTMLInputElement>('input[type=checkbox]');
				if (!card.hidden && input) input.checked = action.dataset.enable === '1';
			});
		}),
	);
}
function init() {
	window.SiteOriginWidgets = {
		Fields,
		analysis,
		widgets: config.widgets,
		hasWidget: (name) => Object.hasOwn(config.widgets, name),
	};
	registerBlocks();
	if (config.editor) registerAnalysis();
	wp.domReady(() => {
		registerBlocks();
		if (config.editor) preserveDetachedWidgets();
		bindValidation();
		bindAdmin();
		bindClassic();
	});
}
if (config) init();
