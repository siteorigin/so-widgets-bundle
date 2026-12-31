/** Read-only search projection of live Gutenberg synced pattern occurrences. */
import { record, scalar } from './model.ts';
import type { Instance } from './model.ts';

type Node = {
	name: string;
	clientId: string;
	attributes: Instance;
	innerBlocks?: Node[];
};
type Position = { start: number; end: number; ref: number };
type Reference = { node: Node; hidden: boolean };
export interface PatternSource {
	document: string;
	blocks: (root?: string) => Node[];
	published: (ref: number) => boolean;
	supports?: (node: Node) => boolean;
	serialize: (nodes: Node[]) => string;
}

function on(value: unknown): boolean {
	if (Array.isArray(value)) return value.length > 0;
	if (value && typeof value === 'object') {
		const group = record(value);
		return on(group.enabled ?? group.state ?? Boolean(Object.keys(group).length));
	}
	return !['', '0', 'false', 'off', 'no'].includes(
		String(value ?? '')
			.trim()
			.toLowerCase(),
	);
}

/** Role selections and authored date fields use PHP nonempty values. */
function filled(value: unknown): boolean {
	if (Array.isArray(value)) return value.length > 0;
	if (value && typeof value === 'object') return Object.keys(value).length > 0;
	return value !== '0' && Boolean(value);
}

export function hiddenBlock(attributes: Instance | undefined) {
	return record(attributes?.metadata).blockVisibility === false;
}

export function conditional(input: unknown) {
	if (!input || typeof input !== 'object') return false;
	const rules = record(input);
	if (
		['disable_widget', 'disable_row', 'disable_logged_in', 'disable_logged_out'].some((key) =>
			on(rules[key]),
		)
	)
		return true;
	if (
		on(rules.toggle_user_role) &&
		filled(record(rules.toggle_user_role).roles ?? rules.toggle_user_role_roles)
	)
		return true;
	const schedule = rules.toggle_scheduling ?? true;
	const dates = record(schedule);
	if (!on(typeof schedule === 'object' ? (dates.enabled ?? dates.state ?? true) : schedule))
		return false;
	return ['toggle_date_from', 'toggle_date_to'].some((key) =>
		filled(rules['toggle_scheduling_' + key] ?? dates[key] ?? rules[key]),
	);
}

/** Match Audience::restricted without rendering or mutating a missing widget. */
export function protectedWidget(value: unknown, depth = 0): boolean {
	if (depth > 64) return true;
	if (typeof value === 'string') {
		if (/\[\s*toggle_visibility(?=[\s\]/])/i.test(value)) return true;
		if (/^\s*[\[{]/.test(value) && /disable_|toggle_/.test(value)) {
			try {
				return protectedWidget(JSON.parse(value), depth + 1);
			} catch {
				// Text which resembles JSON is still an ordinary editable field.
			}
		}
		return false;
	}
	if (!value || typeof value !== 'object') return false;
	const data = record(value);
	if (conditional(data.siteoriginPremium) || conditional(data.style)) return true;
	return Object.values(value).some(
		(item) =>
			(typeof item === 'string' || (item !== null && typeof item === 'object')) &&
			protectedWidget(item, depth + 1),
	);
}

const bindings: Record<string, string[]> = {
	'core/heading': ['content'],
	'core/paragraph': ['content'],
	'core/list-item': ['content'],
	'core/button': ['text', 'url', 'linkTarget', 'rel'],
	'core/image': ['url', 'alt', 'title', 'id', 'caption', 'href'],
};

/** Override just the named core fields selected by the pattern author. */
function applyBindings(node: Node, occurrence: Instance) {
	const properties = bindings[node.name];
	if (!properties) return node;
	const metadata = record(node.attributes.metadata);
	const label = scalar(metadata.name);
	if (!label || !Object.hasOwn(occurrence, label)) return node;
	const supplied = record(occurrence[label]);
	const values = record(supplied.values ?? supplied);
	const sources = record(metadata.bindings);
	const attributes = { ...node.attributes };
	for (const key of properties) {
		const binding = record(sources[key] ?? sources.__default);
		const value = values[key];
		if (
			binding.source === 'core/pattern-overrides' &&
			(typeof value === 'string' || typeof value === 'number')
		)
			attributes[key] = value;
	}
	return { ...node, attributes };
}

function positions(document: string): Position[] {
	const spans: Position[] = [];
	for (const match of document.matchAll(/<!--\s*wp:(?:core\/)?block\s+(\{[\s\S]*?\})\s*\/-->/g)) {
		const ref = JSON.parse(match[1])?.ref;
		if (!Number.isSafeInteger(ref) || ref < 1 || spans.length >= 256) return [];
		spans.push({ start: match.index, end: match.index + match[0].length, ref });
	}
	return spans;
}

/**
 * On a page with both plain and overridden references Yoast 29 can replace
 * only the plain ones with the entire post. Match every surrounding byte
 * before treating this as an editor artifact rather than repeated content.
 */
function original(content: string, source: string, spans: Position[]): string {
	if (!source || content.length <= source.length) return content;
	const plain = spans.filter(
		({ start, end, ref }) =>
			source.slice(start, end) === '<!-- wp:block ' + JSON.stringify({ ref }) + ' /-->',
	);
	if (plain.length && plain.length < spans.length && matchesPost(content, source, plain))
		return source;
	return matchesPost(content, source, spans) ? source : content;
}

function matchesPost(content: string, source: string, spans: Position[]): boolean {
	let length = source.length;
	for (const span of spans) length += source.length - (span.end - span.start);
	if (length !== content.length) return false;
	let from = 0;
	let offset = 0;
	for (const { start, end } of spans) {
		if (!content.startsWith(source.slice(from, start), offset)) return false;
		offset += start - from;
		if (!content.startsWith(source, offset)) return false;
		offset += source.length;
		from = end;
	}
	return content.startsWith(source.slice(from), offset);
}

export function publishedPattern(value: unknown): boolean {
	const post = record(value);
	if (
		post.status !== 'publish' ||
		post.password ||
		record(post.content).protected === true ||
		post.siteoriginCanDetachWidgets === false ||
		post.siteoriginPatternPublic === false
	)
		return false;
	const settings = record(record(post.meta).siteorigin_premium_meta);
	const rule = record(settings.toggle_visibility);
	if (!['page', 'content'].includes(scalar(rule.target))) return true;
	if ((rule.status ?? rule.action) !== 'show') return false;
	const advanced = record(rule.advanced);
	const legacy = rule.action == null || rule.status != null;
	const groups = [rule.advanced, advanced.scheduling];
	if (legacy) groups.push(rule.toggle_user_roles_data, rule.toggle_scheduling_data);
	if (groups.some((value) => filled(value) && typeof value !== 'object')) return false;
	if (
		filled(advanced.user_roles) ||
		(legacy && filled(record(rule.toggle_user_roles_data).roles))
	)
		return false;
	const dates = [record(advanced.scheduling)];
	if (legacy) dates.push(record(rule.toggle_scheduling_data));
	return !dates.some((group) => filled(group.toggle_date_from) || filled(group.toggle_date_to));
}

/** An editor can hold just the changes while only a view-context post has
 * loaded. Changes can veto publication, but cannot grant access on their own.
 */
export function publicPatternRecords(records: unknown[], edits: unknown): boolean {
	const loaded = records.filter(Boolean);
	return (
		loaded.some((item) => record(item).siteoriginCanDetachWidgets === true) &&
		loaded.every(publishedPattern) &&
		publishedPattern({ status: 'publish', ...record(edits) })
	);
}

/**
 * Showing a template moves the editable page below Post Content. Ignore
 * other posts and controlled entities, even if they reuse the same pattern.
 */
function postContentId(
	nodes: Node[],
	controlled: (id: string) => boolean,
	depth = 0,
): string | undefined {
	if (depth > 32) return;
	for (const node of nodes) {
		if (node.name === 'core/post-content') return node.clientId;
		if (
			!node.innerBlocks?.length ||
			[
				'core/block',
				'core/query',
				'core/post-template',
				'core/template-part',
				'core/widget-area',
			].includes(node.name) ||
			controlled(node.clientId)
		)
			continue;
		const match = postContentId(node.innerBlocks, controlled, depth + 1);
		if (match) return match;
	}
}

function editorSource(): PatternSource | undefined {
	if (typeof wp === 'undefined' || !wp.data?.select || !wp.blocks?.serialize) return;
	const editor = wp.data.select('core/block-editor');
	if (!editor?.getBlocks) return;
	const post = wp.data.select('core/editor');
	let root: string | undefined;
	if (post?.getRenderingMode?.() === 'template-locked') {
		root = postContentId(editor.getBlocks(), (id) => editor.areInnerBlocksControlled?.(id));
		if (!root) return;
	}
	const blocks = (id?: string) => editor.getBlocks(id ?? root);
	const entities = wp.data.select('core');
	const definitions = window.sowbConfig.widgets;
	const names = new Set(Object.values(definitions).map((widget) => widget.blockName));
	return {
		document: post?.getEditedPostContent?.() ?? wp.blocks.serialize(blocks()),
		blocks,
		supports: (node) =>
			node.name === 'sowb/widget-block'
				? Object.hasOwn(definitions, scalar(node.attributes.widgetClass))
				: names.has(node.name),
		published: (id) => {
			// A published wp_block can still have a gated document whose
			// metadata isn't exposed to this editor. Use the server decision
			// from the loaded record and honor a denial in either context.
			const key = ['postType', 'wp_block', id];
			const view = entities?.getEntityRecord?.(...key, { context: 'view' });
			const edit =
				!view || entities?.hasEntityRecord?.(...key)
					? entities?.getEditedEntityRecord?.(...key)
					: undefined;
			return publicPatternRecords([view, edit], entities?.getEntityRecordEdits?.(...key));
		},
		serialize: (items) => wp.blocks.serialize(items),
	};
}

/**
 * Controlled lists are intentionally absent from getBlocks().innerBlocks.
 * A separate look-up by clientId gives each use its current edited content.
 */
export function expandPatterns(content: string, supplied?: PatternSource): string {
	if (!/wp:(?:core\/)?block\s/.test(content)) return content;
	try {
		const source = supplied ?? editorSource();
		if (!source) return content;
		const expected = positions(source.document);
		if (!expected.length) return content;
		const candidate = original(content, source.document, expected);
		const spans = candidate === source.document ? expected : positions(candidate);
		if (
			spans.length !== expected.length ||
			spans.some((value, i) => value.ref !== expected[i].ref)
		)
			return content;
		const roots: Reference[] = [];
		function collect(nodes: Node[], hidden: boolean, depth: number) {
			if (depth > 32) return;
			for (const node of nodes) {
				const restricted =
					hidden ||
					hiddenBlock(node.attributes) ||
					conditional(node.attributes?.siteoriginPremium);
				if (node.name === 'core/block') roots.push({ node, hidden: restricted });
				else if (node.innerBlocks?.length) collect(node.innerBlocks, restricted, depth + 1);
			}
		}
		collect(source.blocks(), false, 0);
		if (
			roots.length !== spans.length ||
			roots.some(({ node }, i) => node.attributes.ref !== spans[i].ref)
		)
			return content;
		let found = 0;
		let visits = 0;
		let size = 0;
		const expand = (
			node: Node,
			hidden: boolean,
			path: number[],
			depth: number,
			values: Instance,
		): Node[] => {
			const attrs = node.attributes;
			const widget = node.name.startsWith('sowb/');
			const restricted =
				hidden ||
				hiddenBlock(attrs) ||
				conditional(attrs?.siteoriginPremium) ||
				(widget && protectedWidget(attrs));
			if (depth > 32) return [];
			if (node.name === 'core/block') {
				const id = Number(attrs.ref);
				if (!Number.isSafeInteger(id) || id < 1 || path.includes(id) || ++visits > 256)
					return [];
				const overrides = record(attrs.content ?? attrs.overrides);
				const denied = restricted || !source.published(id);
				const children = source.blocks(node.clientId);
				return children.flatMap((child) =>
					expand(child, denied, [...path, id], depth + 1, overrides),
				);
			}
			if (widget && (restricted || !source.supports || source.supports(node))) found++;
			if (node.innerBlocks?.length) {
				const innerBlocks = node.innerBlocks.flatMap((child) =>
					expand(child, restricted, path, depth + 1, values),
				);
				return restricted ? [] : [{ ...node, innerBlocks }];
			}
			return restricted ? [] : [applyBindings(node, values)];
		};
		let offset = 0;
		let output = '';
		for (const [i, span] of spans.entries()) {
			const { node, hidden } = roots[i];
			const count = found;
			const expanded = expand(node, hidden, [], 0, {});
			if (found === count) continue;
			const body = source.serialize(expanded);
			size += body.length;
			if (size > 16 * 1024 * 1024) return content;
			output += candidate.slice(offset, span.start) + body;
			offset = span.end;
		}
		return found ? output + candidate.slice(offset) : content;
	} catch {
		// A malformed marker or unavailable store must not interrupt analysis.
		return content;
	}
}
