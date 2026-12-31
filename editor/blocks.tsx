import { dialogCommand, localHistory } from './form-extensions.ts';
import type { Instance, Widget } from './model.ts';
import { newDefaults, record, scalar, set } from './model.ts';
import { updateAnalysis, removeAnalysis } from './analysis.ts';
import { previewScheduler } from './preview.ts';
import { Fields } from './fields.tsx';
import { canvasControls, isolateControl } from './clipboard.ts';
import { connectCanvas } from './validation.ts';
import { FontNotice, previewFonts } from './font.tsx';

const { useState, useEffect, useLayoutEffect, useRef, RawHTML } = wp.element;
const { Button, ToolbarButton, Modal, Spinner, PanelBody } = wp.components;
const legacy = 'sowb/widget-block';
function blockIcon(widget?: Widget, placeholder = false) {
	const picture = widget?.iconImage;
	if (picture?.startsWith('data:image/svg+xml;base64,'))
		return <img src={picture} alt="" width={24} height={24} aria-hidden="true" />;
	const icon = widget?.icon || 'screenoptions';
	return placeholder ? (
		<span className={'dashicons dashicons-' + icon} aria-hidden="true" />
	) : (
		icon
	);
}
interface Attributes {
	widgetClass?: string;
	widgetData?: Instance;
	widgetMarkup?: string;
	widgetIcons?: unknown[];
	sowVersion?: number;
	siteoriginPremium?: Instance;
	metadata?: Instance;
	fallback?: string;
	className?: string;
	anchor?: string;
	align?: string;
}
type Preview = {
	html: string;
	fallback: string;
	media?: string;
	fonts?: string[];
	unavailableFonts?: boolean;
};
type EditorProps = {
	attributes: Attributes;
	setAttributes: (next: Attributes) => void;
	isSelected: boolean;
	clientId: string;
	context?: { postId?: number | string };
};
function clean(name: string, value: Instance): Attributes {
	return {
		widgetClass: name,
		// Set only during an actual edit in a widget area. Preview responses
		// must never mark previously stored content as changed.
		widgetData: window.sowbConfig.widgetArea ? { ...value, _sow_plain_title: true } : value,
		sowVersion: 2,
		widgetMarkup: '',
		widgetIcons: [],
		fallback: '',
	};
}
type BlockStore = {
	getBlockParents: (clientId: string) => string[];
	getBlockAttributes: (clientId: string) => Attributes | undefined;
};
function usePreview(
	name: string,
	data: Instance,
	postId: number,
	clientId: string,
	settings?: Instance,
) {
	const ancestry = wp.data.useSelect(
		(select: (name: string) => BlockStore) => {
			const editor = select('core/block-editor');
			const rules = editor
				.getBlockParents(clientId)
				.map((id) => editor.getBlockAttributes(id)?.siteoriginPremium)
				.filter(Boolean);
			return JSON.stringify(rules);
		},
		[clientId],
	);
	const audiences = JSON.parse(ancestry);
	if (settings) audiences.push(settings);
	useEffect(() => () => removeAnalysis(clientId), [clientId]);
	const [preview, setPreview] = useState<Preview>();
	const last = useRef('');
	const [busy, setBusy] = useState(true);
	const [error, setError] = useState(false);
	const [retry, setRetry] = useState(0);
	const [schedule] = useState(previewScheduler);
	const payload = JSON.stringify({
		widgetClass: name,
		widgetData: data,
		...(postId > 0 ? { postId } : {}),
		...(audiences.length ? { audiences } : {}),
	});
	useEffect(() => {
		if (!name) return;
		setError(false);
		setBusy(true);
		return schedule(clientId + ':' + name, retry, (signal) => {
			wp.apiFetch<Preview>({
				path: '/sowb/v2/preview',
				method: 'POST',
				data: JSON.parse(payload),
				signal,
			})
				.then((result) => {
					if (!signal.aborted) {
						last.current = payload;
						setPreview(result);
						updateAnalysis(clientId, name, data, result.fallback, audiences);
					}
				})
				.catch(() => {
					if (!signal.aborted) setError(true);
				})
				.finally(() => {
					if (!signal.aborted) setBusy(false);
				});
		});
	}, [payload, retry, name, clientId, schedule]);
	return {
		preview,
		busy: busy || (!error && last.current !== payload),
		error,
		refresh: () => setRetry(retry + 1),
	};
}

function useControlFocus() {
	const stop = useRef<(() => void) | undefined>(undefined);
	useEffect(() => () => stop.current?.(), []);
	return (event: React.FocusEvent<HTMLElement>) => {
		stop.current?.();
		stop.current = isolateControl(event.currentTarget);
	};
}

function Screen({
	state,
	definition,
	open,
}: {
	state: ReturnType<typeof usePreview>;
	definition: Widget;
	open?: () => void;
}) {
	const view = useRef<HTMLDivElement>(null);
	const { preview, busy, error, refresh } = state;
	// Make the inserted markup inert before the canvas can paint or focus
	// a link. Gutenberg owns selection and keyboard navigation here.
	useLayoutEffect(() => {
		view.current?.setAttribute('inert', '');
	}, [preview]);
	useEffect(() => {
		if (view.current) connectCanvas(view.current);
		if (view.current && preview?.fonts?.length)
			previewFonts(view.current.ownerDocument, preview.fonts);
	}, [preview]);
	const visible =
		!!preview?.html?.replace(/<[^>]+>/g, '').trim() ||
		/<(?:img|iframe|video|svg|input|canvas|hr)\b|data-sow-icon|sow-lottie/i.test(
			preview?.html || '',
		);
	return (
		<div className="sowb-screen" aria-busy={busy}>
			{visible && preview?.media && <style>{preview.media}</style>}
			{visible && preview && (
				<div
					ref={view}
					className="sowb-result"
					dangerouslySetInnerHTML={{ __html: preview.html }}
				/>
			)}
			{!visible && !error && (
				<div className="sowb-empty" contentEditable={false}>
					{blockIcon(definition, true)}
					<strong>{definition.name}</strong>
					{open && !busy && (
						<Button variant="primary" onClick={open}>
							{wp.i18n.__('Edit widget', 'so-widgets-bundle')}
						</Button>
					)}
				</div>
			)}
			{busy && (
				<span className="sowb-spinner">
					<Spinner />
				</span>
			)}
			{error && (
				<div className="sowb-issue" contentEditable={false} role="alert">
					<span>
						{wp.i18n.__(
							'Preview unavailable. Your settings are preserved.',
							'so-widgets-bundle',
						)}
					</span>
					<Button variant="link" onClick={refresh}>
						{wp.i18n.__('Retry', 'so-widgets-bundle')}
					</Button>
				</div>
			)}
		</div>
	);
}
function Inspector({
	definition,
	widgetClass,
	value,
	change,
	expand,
	unavailableFonts,
	portable,
	convert,
}: {
	definition: Widget;
	widgetClass: string;
	value: Instance;
	change: (data: Instance) => void;
	expand: () => void;
	unavailableFonts?: boolean;
	portable: boolean;
	convert: () => void;
}) {
	const { InspectorControls } = wp.blockEditor;
	return (
		<InspectorControls>
			<PanelBody title={definition.name}>
				<div className="sowb-inspector">
					<Button variant="secondary" icon="editor-expand" onClick={expand}>
						{wp.i18n.__('Open full editor', 'so-widgets-bundle')}
					</Button>
					{unavailableFonts && <FontNotice />}
					<Fields widgetClass={widgetClass} value={value} onChange={change} />
				</div>
			</PanelBody>
			{portable && (
				<PanelBody
					title={wp.i18n.__('Convert widget', 'so-widgets-bundle')}
					initialOpen={false}
				>
					<p>
						{wp.i18n.__(
							'Keep the visible content as WordPress blocks. Interactive features and widget settings will be removed. You can undo this change.',
							'so-widgets-bundle',
						)}
					</p>
					<Button variant="secondary" onClick={convert}>
						{wp.i18n.__('Convert to WordPress blocks', 'so-widgets-bundle')}
					</Button>
				</PanelBody>
			)}
		</InspectorControls>
	);
}
function Workspace({
	definition,
	widgetClass,
	value,
	change,
	close,
	state,
}: {
	definition: Widget;
	widgetClass: string;
	value: Instance;
	change: (data: Instance) => void;
	close: () => void;
	state: ReturnType<typeof usePreview>;
}) {
	const [size, setSize] = useState('100%');
	const modes = [
		['100%', wp.i18n.__('Desktop', 'so-widgets-bundle'), 'desktop'],
		['740px', wp.i18n.__('Tablet', 'so-widgets-bundle'), 'tablet'],
		['375px', wp.i18n.__('Phone', 'so-widgets-bundle'), 'smartphone'],
	];
	return (
		<Modal
			title={definition.name}
			className="sowb-workspace-modal"
			overlayClassName="sowb-workspace-overlay"
			onKeyDown={dialogCommand}
			onRequestClose={close}
		>
			<div className="sowb-workspace">
				<div className="sowb-side" onKeyDown={localHistory}>
					<Fields widgetClass={widgetClass} value={value} onChange={change} />
				</div>
				<div className="sowb-stage">
					<div className="sowb-workbar">
						<strong>{wp.i18n.__('Preview', 'so-widgets-bundle')}</strong>
						<div className="sowb-modes">
							{modes.map(([key, label, icon]) => (
								<Button
									key={key}
									label={label}
									icon={icon}
									isPressed={size === key}
									onClick={() => setSize(key)}
								/>
							))}
						</div>
						<Button variant="primary" onClick={close}>
							{wp.i18n.__('Done', 'so-widgets-bundle')}
						</Button>
					</div>
					<div className="sowb-scroll">
						<div className="sowb-canvas" style={{ maxWidth: size }}>
							<Screen definition={definition} state={state} />
						</div>
					</div>
				</div>
			</div>
		</Modal>
	);
}

function InlineText({ data, change }: { data: Instance; change: (value: Instance) => void }) {
	const { RichText } = wp.blockEditor;
	return (
		<div className="sowb-inline">
			{scalar(data.title) && (
				<RichText
					tagName="h3"
					value={scalar(data.title)}
					onChange={(title: string) => change({ ...data, title })}
					allowedFormats={[]}
					placeholder={wp.i18n.__('Title', 'so-widgets-bundle')}
				/>
			)}
			<RichText
				tagName="div"
				className="siteorigin-widget-tinymce textwidget"
				value={scalar(data.text)}
				onChange={(text: string) => change({ ...data, text })}
				placeholder={wp.i18n.__('Write text…', 'so-widgets-bundle')}
			/>
		</div>
	);
}
function Editor({
	fixed,
	attributes,
	setAttributes,
	isSelected,
	clientId,
	context,
}: EditorProps & { fixed: string }) {
	const controlFocus = useControlFocus();
	const { useBlockProps, BlockControls } = wp.blockEditor;
	const registry = wp.data.useRegistry?.() ?? wp.data;
	const canvas = useRef<HTMLDivElement>(null);
	const props = useBlockProps({ className: 'sowb-editable', ref: canvas });
	useLayoutEffect(() => {
		if (!canvas.current) return;
		return canvasControls(
			canvas.current,
			() =>
				window.matchMedia('(max-width: 782px)').matches &&
				!registry.select('core/block-editor')?.getBlockSelectionStart?.(),
		);
	}, [registry]);
	const widgetClass = fixed || attributes.widgetClass || '';
	const definition = window.sowbConfig.widgets[widgetClass];
	const value =
		definition && attributes.widgetData === undefined
			? newDefaults(definition.fields, definition.defaults)
			: { ...definition?.defaults, ...record(attributes.widgetData) };
	const state = usePreview(
		definition ? widgetClass : '',
		value,
		Number(context?.postId),
		clientId,
		attributes.siteoriginPremium,
	);
	const [expanded, setExpanded] = useState(false);
	const open = () => setExpanded(true);
	const change = (next: Instance) => setAttributes(clean(widgetClass, next));
	useEffect(() => {
		if (isSelected && definition && attributes.widgetData === undefined) change(value);
	}, [isSelected, widgetClass]);
	if (!definition)
		return (
			<div {...props}>
				<p>
					{wp.i18n.__(
						'This widget is unavailable. Its saved content will be preserved.',
						'so-widgets-bundle',
					)}
				</p>
			</div>
		);
	// Multiple native blocks need one parent to hold the original audience
	// settings. Do not offer a conversion the editor cannot round-trip.
	const premium = record(attributes.siteoriginPremium);
	const hasSettings = Object.keys(premium).length > 0;
	const visibility = attributes.metadata?.blockVisibility;
	const hasVisibility = visibility !== undefined;
	const group = wp.blocks.getBlockType('core/group')?.attributes;
	const canConvert =
		(!hasSettings || !!group?.siteoriginPremium) && (!hasVisibility || !!group?.metadata);
	const convert = () => {
		const html = state.preview?.fallback;
		if (!html || state.busy || state.error || !canConvert) return;
		const converted = wp.blocks.rawHandler({ HTML: html });
		const blocks =
			converted.length &&
			!converted.some((block: { name: string }) => block.name === 'core/missing')
				? converted
				: [wp.blocks.createBlock('core/html', { content: html }, [], [html])];
		const result =
			hasSettings || hasVisibility
				? [
						wp.blocks.createBlock(
							'core/group',
							{
								...(hasSettings ? { siteoriginPremium: premium } : {}),
								...(hasVisibility
									? { metadata: { blockVisibility: visibility } }
									: {}),
							},
							blocks,
						),
					]
				: blocks;
		wp.data.dispatch('core/block-editor').replaceBlocks([clientId], result);
	};
	const inline =
		definition.slug === 'editor' &&
		!/<(?:address|blockquote|div|figure|iframe|li|ol|p|pre|table|ul|h[1-6])\b|[\n\[]/i.test(
			scalar(value.text),
		);
	return (
		<>
			<BlockControls group="other">
				<ToolbarButton
					icon="edit"
					onFocus={controlFocus}
					label={wp.i18n.__('Edit widget', 'so-widgets-bundle')}
					onClick={open}
				/>
			</BlockControls>
			{isSelected && !expanded && (
				<Inspector
					definition={definition}
					widgetClass={widgetClass}
					value={value}
					change={change}
					expand={open}
					unavailableFonts={state.preview?.unavailableFonts}
					portable={
						canConvert &&
						!!state.preview?.fallback &&
						!state.busy &&
						!state.error &&
						definition.slug !== 'contact'
					}
					convert={convert}
				/>
			)}
			<div {...props}>
				{inline && isSelected ? (
					<InlineText data={value} change={change} />
				) : (
					<Screen state={state} definition={definition} open={open} />
				)}
				{isSelected && (
					<div className="sowb-block-bar" contentEditable={false}>
						<Button variant="secondary" icon="edit" onClick={open}>
							{wp.i18n.__('Edit widget', 'so-widgets-bundle')}
						</Button>
					</div>
				)}
			</div>
			{expanded && (
				<Workspace
					definition={definition}
					widgetClass={widgetClass}
					value={value}
					change={change}
					state={state}
					close={() => setExpanded(false)}
				/>
			)}
		</>
	);
}

function transforms(widgetClass: string, definition: Widget) {
	const from = (source: string, translate: (attrs: Instance) => Instance) => ({
		type: 'block',
		blocks: [source],
		transform: (attrs: Instance) =>
			wp.blocks.createBlock(definition.blockName, {
				...clean(widgetClass, translate(attrs)),
				...(attrs.siteoriginPremium ? { siteoriginPremium: attrs.siteoriginPremium } : {}),
				...(record(attrs.metadata).blockVisibility !== undefined
					? { metadata: { blockVisibility: record(attrs.metadata).blockVisibility } }
					: {}),
				...(attrs.anchor ? { anchor: attrs.anchor } : {}),
				...(attrs.className ? { className: attrs.className } : {}),
				...(['wide', 'full'].includes(String(attrs.align)) ? { align: attrs.align } : {}),
			}),
	});
	switch (definition.slug) {
		case 'editor':
			return {
				from: [
					from('core/paragraph', (attrs) => ({
						text: String(attrs.content || ''),
						autop: true,
					})),
				],
			};
		case 'headline':
			return {
				from: [
					from('core/heading', (attrs) => ({
						headline: {
							text: String(attrs.content || ''),
							tag: 'h' + (attrs.level || 2),
						},
					})),
				],
			};
		case 'image':
			return {
				from: [
					from('core/image', (attrs) => ({
						image: attrs.id || '',
						image_fallback: attrs.url || '',
						alt: attrs.alt || '',
						size: attrs.sizeSlug || 'full',
						url: attrs.href || '',
					})),
				],
			};
		case 'button':
			return {
				from: [
					from('core/button', (attrs) => ({
						text: String(attrs.text || ''),
						url: attrs.url || '',
						new_window: attrs.linkTarget === '_blank',
					})),
				],
			};
		default:
			return {};
	}
}

export function registerBlocks() {
	if (!wp.blocks || !wp.blockEditor || !window.sowbConfig.editor) return;
	const definitions = Object.entries(window.sowbConfig.widgets);
	const shared = {
		widgetClass: { type: 'string' },
		widgetData: { type: 'object' },
		widgetMarkup: { type: 'string' },
		widgetIcons: { type: 'array' },
		siteoriginPremium: { type: 'object' },
		metadata: { type: 'object' },
		widgetNotFound: { type: 'boolean' },
		anchor: { type: 'string' },
		className: { type: 'string' },
		align: { type: 'string' },
	};
	const register = (fixed: string, widget?: Widget) => {
		const name = widget?.blockName || legacy;
		if (wp.blocks.getBlockType(name)) return;
		wp.blocks.registerBlockType(name, {
			apiVersion: 3,
			description: widget?.description,
			title: widget?.name || wp.i18n.__('SiteOrigin Widget', 'so-widgets-bundle'),
			category: 'siteorigin',
			icon: blockIcon(widget),
			usesContext: ['postId', 'postType'],
			supports: {
				inserter: !!widget?.active,
				anchor: true,
				align: ['wide', 'full'],
				html: false,
				customClassName: true,
			},
			attributes: {
				...shared,
				sowVersion: { type: 'number' },
				sowFallbackHash: { type: 'string' },
				fallback: { type: 'string', source: 'html' },
			},
			edit: (props: EditorProps) => <Editor fixed={fixed} {...props} />,
			save: ({ attributes }: EditorProps) =>
				attributes.fallback ? <RawHTML>{attributes.fallback}</RawHTML> : null,
			deprecated: [{ attributes: shared, save: () => null }],
			transforms: widget?.active ? transforms(fixed, widget) : {},
		});
	};
	definitions.forEach(([name, widget]) => register(name, widget));
	register('');
}
