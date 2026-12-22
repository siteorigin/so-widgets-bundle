import { filePicker, type MediaItem } from './pickers.tsx';
import type { Definition, Instance } from './model.ts';
import { scalar } from './model.ts';
import { richSource } from './form-data.ts';

const { useLayoutEffect, useState, useRef } = wp.element;

type PickerProps = {
	descriptionId?: string;
	id: string;
	label: string;
	field: Definition;
	value: unknown;
	change: (value: unknown) => void;
};
type RichProps = PickerProps & {
	source: boolean;
	mode: (source: boolean) => void;
};
type VisualEditor = {
	getContent: () => string;
	setContent: (source: string) => void;
	insertContent: (source: string) => void;
	on: (events: string, action: () => void) => void;
	off: (events: string, action: () => void) => void;
	getBody: () => HTMLElement;
	getContainer: () => HTMLElement;
	focus: () => void;
	initialized: boolean;
	removed?: boolean;
};
declare global {
	interface Window {
		tinymce?: { get: (id: string) => VisualEditor | undefined; init: unknown };
	}
}
let sequence = 0;

function attachment(item: MediaItem) {
	const url = wpUrl(item.url);
	if (!url) return '';
	if (item.type === 'image') {
		const image = document.createElement('img');
		image.alt = item.alt || '';
		if (item.id) image.className = 'wp-image-' + Number(item.id);
		for (const dimension of ['width', 'height'] as const) {
			if ((item[dimension] || 0) > 0) image[dimension] = Number(item[dimension]);
		}
		image.src = url;
		return image.outerHTML;
	}
	const link = document.createElement('a');
	link.href = url;
	link.textContent =
		item.title || item.filename || wp.i18n.__('Download file', 'so-widgets-bundle');
	return link.outerHTML;
}
function wpUrl(value: string) {
	try {
		const url = new URL(value, location.href);
		if (url.protocol === 'http:' || url.protocol === 'https:') return url.href;
	} catch {}
	return '';
}

type Insert = (content: string) => void;
function Source({
	descriptionId,
	value,
	change,
	id,
	label,
	field,
	insert,
}: PickerProps & { insert: { current: Insert } }) {
	const area = useRef<HTMLTextAreaElement>(null);
	const decorate = (prefix: string, suffix: string) => {
		const input = area.current;
		if (!input) return;
		const start = input.selectionStart,
			end = input.selectionEnd;
		const raw = input.value;
		change(raw.slice(0, start) + prefix + raw.slice(start, end) + suffix + raw.slice(end));
		requestAnimationFrame(() => {
			input.focus();
			input.setSelectionRange(start + prefix.length, end + prefix.length);
		});
	};
	useLayoutEffect(() => {
		insert.current = (content) => {
			const node = area.current;
			if (!node) return;
			node.setRangeText(content, node.selectionStart, node.selectionEnd, 'end');
			change(node.value);
			node.focus();
		};
		return () => {
			insert.current = () => {};
		};
	}, [insert, change]);
	const controls: Record<string, string[]> = {
		strong: [wp.i18n.__('Bold', 'so-widgets-bundle'), 'editor-bold', '<strong>', '</strong>'],
		em: [wp.i18n.__('Italic', 'so-widgets-bundle'), 'editor-italic', '<em>', '</em>'],
		link: [wp.i18n.__('Link', 'so-widgets-bundle'), 'admin-links', '<a href="">', '</a>'],
		ul: [wp.i18n.__('List', 'so-widgets-bundle'), 'editor-ul', '<ul>\n<li>', '</li>\n</ul>'],
		block: [
			wp.i18n.__('Quote', 'so-widgets-bundle'),
			'editor-quote',
			'<blockquote>',
			'</blockquote>',
		],
		h3: [wp.i18n.__('Subheading', 'so-widgets-bundle'), 'heading', '<h3>', '</h3>'],
		del: [
			wp.i18n.__('Deleted text', 'so-widgets-bundle'),
			'editor-strikethrough',
			'<del>',
			'</del>',
		],
		ins: [
			wp.i18n.__('Inserted text', 'so-widgets-bundle'),
			'editor-underline',
			'<ins>',
			'</ins>',
		],
		ol: [
			wp.i18n.__('Numbered list', 'so-widgets-bundle'),
			'editor-ol',
			'<ol>\n<li>',
			'</li>\n</ol>',
		],
		li: [wp.i18n.__('List item', 'so-widgets-bundle'), 'editor-indent', '<li>', '</li>'],
		img: [
			wp.i18n.__('Image tag', 'so-widgets-bundle'),
			'format-image',
			'<img src="" alt="',
			'">',
		],
		code: [wp.i18n.__('Inline code', 'so-widgets-bundle'), 'editor-code', '<code>', '</code>'],
		more: [
			wp.i18n.__('Read More tag', 'so-widgets-bundle'),
			'editor-insertmore',
			'<!--more-->',
			'',
		],
	};
	const actions = [
		...new Set(field.quicktags_buttons ?? ['strong', 'em', 'link', 'ul', 'block', 'h3']),
	]
		.filter((key) => Object.hasOwn(controls, key))
		.map((key) => controls[key]);
	return (
		<div className="sowb-rich">
			<div className="sowb-controls">
				{actions.map(([title, icon, open, close]) => (
					<button
						key={title}
						type="button"
						className="sowb-icon"
						title={title}
						aria-label={title}
						onClick={() => decorate(open, close)}
					>
						<span className={'dashicons dashicons-' + icon} aria-hidden="true" />
					</button>
				))}
			</div>
			<textarea
				id={id}
				aria-describedby={descriptionId}
				ref={area}
				aria-label={label}
				value={scalar(value)}
				rows={Math.max(5, Math.min(field.rows || 5, 12))}
				onChange={(e) => change(e.target.value)}
			/>
		</div>
	);
}
/**
 * An editor instance owns a private DOM node. The current value is sent only
 * after a real edit. WordPress's normalized startup value is never a change.
 */
function describe(frame: HTMLIFrameElement, label: string, descriptionId?: string) {
	frame.title = label;
	if (descriptionId) frame.setAttribute('aria-describedby', descriptionId);
	else frame.removeAttribute('aria-describedby');
}

function Visual({
	descriptionId,
	options,
	insert,
	value,
	change,
	label,
	id,
	failed,
}: PickerProps & { options: Instance; failed: () => void; insert: { current: Insert } }) {
	const container = useRef<HTMLDivElement>(null);
	const latest = useRef({ change, value: scalar(value), label, failed, descriptionId });
	const editor = useRef<VisualEditor | undefined>(undefined);
	const sent = useRef(scalar(value));
	const shown = useRef('');
	const syncing = useRef(false);
	const bridge = useRef<(html: string) => void>(() => {});
	useLayoutEffect(() => {
		const next = scalar(value);
		const previous = latest.current.value;
		if (latest.current.label !== label || latest.current.descriptionId !== descriptionId) {
			const iframe = container.current?.querySelector('iframe');
			if (iframe) describe(iframe, label, descriptionId);
		}
		latest.current = { change, value: next, label, failed, descriptionId };
		// An unrelated parent render refreshes callbacks and labels. Its
		// unchanged text must not replace input awaiting acknowledgement.
		if (next === previous || next === sent.current) return;
		sent.current = next;
		bridge.current(next);
	}, [value, change, label, failed, descriptionId]);
	useLayoutEffect(() => {
		const host = container.current;
		if (!host) return;
		// TinyMCE creates an iframe before it has populated its document.
		// Do not offer focus until the input listener is installed.
		host.inert = true;
		host.setAttribute('aria-busy', 'true');
		const api = wp.oldEditor?.initialize ? wp.oldEditor : wp.editor;
		const key = 'sowbvisual' + ++sequence;
		const input = document.createElement('textarea');
		input.id = key;
		input.value = latest.current.value;
		input.setAttribute('aria-label', latest.current.label);
		input.readOnly = true;
		host.replaceChildren(input);
		let live = true;
		let started = false;
		let ready = false;
		let queued: string | undefined;
		let timer: ReturnType<typeof setTimeout>;
		const events = 'input change undo redo keyup paste cut blur';
		const read = (flushing: boolean) => {
			const current = editor.current;
			if (
				!live ||
				!current ||
				!ready ||
				syncing.current ||
				current.removed ||
				current.initialized === false
			)
				return;
			const html = richSource(current.getContent());
			if (shown.current === html) {
				// A refreshed host may have collected a snapshot before it
				// accepted our last edit. Reapply that edit to the latest form.
				if (flushing && sent.current !== latest.current.value)
					latest.current.change(sent.current);
				return;
			}
			shown.current = html;
			sent.current = html;
			latest.current.change(html);
		};
		const send = () => read(false);
		const flush = () => read(true);
		host.addEventListener('sowb:flush', flush);
		const incoming = (html: string) => {
			const current = editor.current;
			input.value = html;
			if (!ready) {
				queued = html;
				return;
			}
			if (!live || !current || current.removed || html === shown.current) return;
			syncing.current = true;
			try {
				current.setContent(html);
				shown.current = richSource(current.getContent());
			} finally {
				syncing.current = false;
			}
		};
		bridge.current = incoming;
		const setup = (current: VisualEditor) => {
			if (!live) return;
			editor.current = current;
			current.on('init', () => {
				if (!live || current.removed) return;
				clearTimeout(timer);
				shown.current = richSource(current.getContent());
				ready = true;
				const body = current.getBody();
				body.setAttribute('aria-label', latest.current.label);
				const iframe = current.getContainer().querySelector('iframe');
				if (iframe) describe(iframe, latest.current.label, latest.current.descriptionId);
				insert.current = (html) => {
					if (!live || current.removed) return;
					current.focus();
					current.insertContent(html);
					send();
				};
				current.on(events, send);
				if (queued !== undefined) incoming(queued);
				host.inert = false;
				host.removeAttribute('aria-busy');
			});
		};
		function start() {
			if (
				started ||
				!live ||
				!host?.isConnected ||
				host.offsetWidth === 0 ||
				!input.getClientRects().length
			)
				return;
			started = true;
			input.readOnly = false;
			if (!window.tinymce?.init || !api?.initialize || !wp.editor?.getDefaultSettings) {
				latest.current.failed();
				return;
			}
			timer = setTimeout(() => {
				if (live && !ready) latest.current.failed();
			}, 8000);
			try {
				api.initialize(key, {
					tinymce: { ...options, setup },
					quicktags: false,
					mediaButtons: false,
				});
			} catch {
				latest.current.failed();
			}
		}
		const observer =
			typeof ResizeObserver === 'function' ? new ResizeObserver(start) : undefined;
		observer?.observe(host);
		const frame = requestAnimationFrame(start);
		return () => {
			live = false;
			host.removeEventListener('sowb:flush', flush);
			clearTimeout(timer);
			cancelAnimationFrame(frame);
			observer?.disconnect();
			bridge.current = () => {};
			insert.current = () => {};
			if (editor.current && !editor.current.removed && ready)
				editor.current.off(events, send);
			if (started && window.tinymce?.get(key)) api?.remove?.(key);
			editor.current = undefined;
			host.inert = false;
			host.removeAttribute('aria-busy');
			host.replaceChildren();
		};
	}, []);
	return (
		<div
			className="sowb-visual wp-core-ui"
			data-editor={id}
			data-wait={wp.i18n.__('Loading editor…', 'so-widgets-bundle')}
			ref={container}
		/>
	);
}

export function RichField(props: RichProps) {
	const { field, mode, source, label, value } = props;
	const insert = useRef<Insert>(() => {});
	const media = Boolean(field.media_buttons !== false && window.sowbConfig.media && wp.media);
	const choose = () =>
		filePicker(true, { type: 'media', library: [] }, (items) => {
			const html = items.map(attachment).filter(Boolean).join(' ');
			if (html) insert.current(html);
		});
	const [failed, setFailed] = useState(false);
	const options = field.visual;
	// A visual editor cannot represent nested block comments or executable
	// elements. Preserve those exactly through the HTML tab.
	const preserve =
		/<(?:!--\s*\/?wp:|script\b|style\b|iframe\b|form\b|object\b|embed\b|svg\b)/i.test(
			scalar(value),
		);
	const available = !failed && !preserve && !!options && !Array.isArray(options);
	const html = source || !available;
	return (
		<div className="sowb-rich-editor" role="group" aria-label={label}>
			<div className="sowb-rich-header">
				{media && (
					<button type="button" className="sowb-button" onClick={choose}>
						<span aria-hidden="true" className="dashicons dashicons-admin-media" />
						{wp.i18n.__('Add media', 'so-widgets-bundle')}
					</button>
				)}
				{available && (
					<div
						className="sowb-edit-modes"
						role="group"
						aria-label={wp.i18n.sprintf(
							wp.i18n.__('Editing mode for %s', 'so-widgets-bundle'),
							label,
						)}
					>
						<button type="button" aria-pressed={!html} onClick={() => mode(false)}>
							{wp.i18n.__('Visual', 'so-widgets-bundle')}
						</button>
						<button type="button" aria-pressed={html} onClick={() => mode(true)}>
							{wp.i18n.__('HTML', 'so-widgets-bundle')}
						</button>
					</div>
				)}
			</div>
			{failed && (
				<p role="status" className="sowb-helper">
					{wp.i18n.__(
						'The visual editor could not start. You can still edit the HTML.',
						'so-widgets-bundle',
					)}
				</p>
			)}
			{preserve && (
				<p className="sowb-helper">
					{wp.i18n.__(
						'Edit these blocks or embeds as HTML to keep their original markup.',
						'so-widgets-bundle',
					)}
				</p>
			)}
			{html ? (
				<Source {...props} insert={insert} />
			) : (
				<Visual
					{...props}
					insert={insert}
					options={options}
					failed={() => setFailed(true)}
				/>
			)}
		</div>
	);
}
