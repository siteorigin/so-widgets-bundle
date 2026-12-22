/**
 * Content-analysis integrations need visitor-facing HTML without changing the
 * Gutenberg document or adding a second copy of widgets saved in old markup.
 */
import { record, scalar } from './model.ts';
import type { Instance } from './model.ts';
import { conditional, expandPatterns, hiddenBlock, protectedWidget } from './index-patterns.ts';

type Modification = (value: string) => string;
interface Yoast {
	registerPlugin: (id: string, parameters: { status: string }) => void;
	registerModification: (field: string, fn: Modification, id: string, priority: number) => void;
	refresh?: () => void;
}
declare global {
	interface Window {
		YoastSEO?: { app?: Yoast };
		rankMathEditor?: { refresh?: (field: string) => void };
	}
}
type Fragment = { signature: string; html: string };
const snapshots = new Map<string, Fragment>();
let announced = 0;
let provider: Yoast | undefined;
const signature = (name: string, data: unknown, audiences: Instance[]) =>
	JSON.stringify([name, record(data), audiences]);

function notify() {
	clearTimeout(announced);
	announced = window.setTimeout(() => {
		wp.hooks.doAction('siteorigin.widgets.analysisUpdated');
		provider?.refresh?.();
		window.rankMathEditor?.refresh?.('content');
	}, 180);
}

export function updateAnalysis(
	id: string,
	widgetClass: string,
	data: Instance,
	html: string,
	audiences: Instance[] = [],
) {
	const value = { signature: signature(widgetClass, data, audiences), html };
	const before = snapshots.get(id);
	if (before?.signature === value.signature && before.html === value.html) return;
	snapshots.set(id, value);
	notify();
}

export function removeAnalysis(id: string) {
	if (snapshots.delete(id)) notify();
}

type Widget = { name: string; start: number; attrs: Instance; audiences: Instance[] };
type Lookup = (
	name: string,
	data: Instance,
	attributes: Instance,
	audiences: Instance[],
) => string | undefined;

/**
 * Only replace complete public leaf blocks. Keep unavailable public widgets,
 * groups, Page Builder markup and invalid documents byte-for-byte.
 */
export function visitorContent(content: string, lookup: Lookup): string {
	if (typeof content !== 'string' || !content.includes('wp:sowb/')) return content;
	const tokens = /<!--\s*(\/?)wp:([\w-]+(?:\/[\w-]+)?)\b([\s\S]*?)-->/g;
	const ancestors: (Instance | undefined)[] = [];
	let pending: Widget | undefined;
	let hiddenDepth = 0;
	let result = '';
	let start = 0;
	function resolve(block: Widget, end: number) {
		const data = block.attrs.widgetData;
		if (!data || typeof data !== 'object' || Array.isArray(data)) return;
		const fragment = lookup(block.name, record(data), block.attrs, block.audiences);
		if (fragment === undefined) return;
		result += content.slice(start, block.start) + fragment;
		start = end;
	}
	for (const match of content.matchAll(tokens)) {
		const [, closing, name, body] = match;
		const index = match.index;
		const end = index + match[0].length;
		if (hiddenDepth) {
			if (closing && --hiddenDepth === 0) start = end;
			else if (!closing && !body.trim().endsWith('/')) hiddenDepth++;
			continue;
		}
		if (closing && pending?.name === name) resolve(pending, end);
		pending = undefined;
		if (closing) {
			ancestors.pop();
			continue;
		}
		const tail = body.trim();
		const selfClosing = tail.endsWith('/');
		let attrs: Instance = {};
		try {
			if (tail.includes('{'))
				attrs = record(JSON.parse(selfClosing ? tail.slice(0, -1) : tail));
		} catch {
			if (!selfClosing) ancestors.push(undefined);
			continue;
		}
		// The editor may unmount hidden views before their old preview is retired.
		// Exclude the complete range, including native children of a hidden Group.
		const widget = name.startsWith('sowb/');
		if (
			hiddenBlock(attrs) ||
			(widget && (ancestors.some(conditional) || protectedWidget(attrs)))
		) {
			result += content.slice(start, index);
			start = selfClosing ? end : content.length;
			hiddenDepth = selfClosing ? 0 : 1;
			continue;
		}
		const rule = attrs.siteoriginPremium ? record(attrs.siteoriginPremium) : undefined;
		if (!selfClosing) ancestors.push(rule);
		if (!widget) continue;
		const audiences = ancestors.filter((item): item is Instance => !!item);
		if (selfClosing && rule) audiences.push(rule);
		const block = { name, start: index, attrs, audiences };
		if (selfClosing) resolve(block, end);
		else pending = block;
	}
	return result + content.slice(start);
}

/** Called by web editors with the serialized post, never with an entire page DOM. */
export function analysis(content: string) {
	if (typeof content !== 'string') return content;
	content = expandPatterns(content);
	if (!content.includes('wp:sowb/')) return content;
	const definitions = window.sowbConfig.widgets;
	const types = new Map(Object.entries(definitions).map(([name, w]) => [w.blockName, name]));
	const views = new Map(Array.from(snapshots.values(), (pair) => [pair.signature, pair.html]));
	return visitorContent(content, (name, data, attrs, audiences) => {
		const type = name === 'sowb/widget-block' ? scalar(attrs.widgetClass) : types.get(name);
		if (!type || !Object.hasOwn(definitions, type)) return;
		const key = signature(type, { ...definitions[type].defaults, ...data }, audiences);
		// The old fallback can contain text which just became conditional.
		// Keep it out of the analysis copy while the new preview is pending.
		return views.get(key) ?? '';
	});
}

export function registerAnalysis() {
	const extension = 'siteorigin-widgets';
	const yoast = () => {
		const app = window.YoastSEO?.app;
		if (
			!app ||
			provider === app ||
			typeof app.registerPlugin !== 'function' ||
			typeof app.registerModification !== 'function'
		)
			return;
		app.registerPlugin(extension, { status: 'ready' });
		app.registerModification('content', analysis, extension, 7);
		provider = app;
	};
	wp.hooks.addFilter('rank_math_content', 'siteorigin-widgets/analysis', analysis, 7);
	window.addEventListener('YoastSEO:ready', yoast);
	wp.domReady(yoast);
}
