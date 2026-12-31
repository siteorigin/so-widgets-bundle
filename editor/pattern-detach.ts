import { conditional, publicPatternRecords, publishedPattern } from './index-patterns.ts';
import { record, type Instance } from './model.ts';

type Block = {
	clientId: string;
	name: string;
	attributes: Instance;
	innerBlocks?: Block[];
};
type Mount = {
	reference: Block;
	children: Block[];
	parent: string;
	order: string[];
};
type Store = {
	getBlocksByName(names: string[]): string[];
	getBlocks(parent: string): Block[];
	getBlockOrder(parent: string): string[];
	getBlockRootClientId(id: string): string | null;
	getBlock(id: string): Block | null;
};

const references = ['core/block', 'core/template-part'];
const visibilityKey =
	/^(disable_(row|widget|desktop|tablet|mobile|logged_in|logged_out)|toggle_(user_role|scheduling|date|time)(_.+)?)$/;
const widget = (block: Block) => block.name.startsWith('sowb/');

function visibility(input: unknown) {
	const settings = record(input);
	if (
		!conditional(settings) &&
		!['desktop', 'tablet', 'mobile'].some((device) =>
			conditional({ disable_widget: settings['disable_' + device] }),
		)
	)
		return;
	return Object.fromEntries(Object.entries(settings).filter(([key]) => visibilityKey.test(key)));
}

/** A single widget may carry the wrapper's rules. Keep independent layers
 * when flattening would replace an existing choice or apply a rule to siblings.
 */
function inherit(parent: Instance, blocks: Block[]): Instance | false | undefined {
	const rules = visibility(parent.siteoriginPremium);
	const display = record(parent.metadata).blockVisibility;
	const screen = display !== undefined && display !== true;
	if (!rules && !screen) return;
	if (blocks.length !== 1 || !widget(blocks[0])) return false;
	const attrs = blocks[0].attributes;
	const change: Instance = {};
	if (rules) {
		const current = record(attrs.siteoriginPremium);
		if (attrs.siteoriginPremium != null && current !== attrs.siteoriginPremium) return false;
		const guarded = visibility(current);
		for (const [key, value] of Object.entries(rules)) {
			if ((guarded || Object.hasOwn(current, key)) && value !== current[key]) return false;
		}
		if (!guarded) change.siteoriginPremium = { ...current, ...rules };
	}
	if (screen) {
		const metadata = record(attrs.metadata);
		if (attrs.metadata != null && metadata !== attrs.metadata) return false;
		if (metadata.blockVisibility === undefined)
			change.metadata = { ...metadata, blockVisibility: display };
		else if (metadata.blockVisibility !== display) return false;
	}
	if (!Object.keys(change).length) return;
	if (display === false || conditional(rules)) {
		change.fallback = '';
		change.sowFallbackHash = undefined;
	}
	return change;
}

/** A detach moves or shallow-clones the mounted blocks in place. Require
 * the original widget data objects, not just matching names or pasted JSON.
 */
export function detachedWidgets(
	mount: Mount,
	store: Store,
	canCopy: () => boolean,
	panels: boolean,
	prior: ReadonlyMap<string, Mount>,
) {
	const { reference, children, parent, order } = mount;
	const offset = order.indexOf(reference.clientId);
	const current = store.getBlockOrder(parent);
	if (offset < 0 || !children.length || current.length !== order.length + children.length - 1)
		return;
	const ids = current.slice(offset, offset + children.length);
	if (
		!order.every(
			(id, index) =>
				index === offset ||
				id === current[index < offset ? index : index + children.length - 1],
		)
	)
		return;
	let owns = false;
	const matches = (a: Block, b: Block | null): boolean => {
		if (!b || a.name !== b.name || (panels && a.name === 'siteorigin-panels/layout-block'))
			return false;
		if (references.includes(a.name)) {
			const keys = a.name === 'core/block' ? ['ref'] : ['slug', 'theme'];
			if (keys.some((key) => a.attributes[key] !== b.attributes[key])) return false;
			// A cloned reference still points at the same controlled list. It
			// carries no innerBlocks until the editor mounts the new reference.
			const nested = prior.get(a.clientId);
			if (nested) return nested.children.every((block) => matches(block, block));
		}
		if (widget(a)) {
			const data = a.attributes.widgetData;
			if (
				!data ||
				typeof data !== 'object' ||
				data !== b.attributes.widgetData ||
				a.attributes.widgetClass !== b.attributes.widgetClass
			)
				return false;
			owns = true;
		}
		const inner = b.innerBlocks || [];
		return (
			(a.innerBlocks?.length || 0) === inner.length &&
			inner.every((node, i) => matches(a.innerBlocks![i], node))
		);
	};
	const inserted = ids.map((id) => store.getBlock(id));
	if (!children.every((block, i) => matches(block, inserted[i])) || !owns) return;
	const attrs = canCopy() && inherit(reference.attributes, inserted as Block[]);
	if (attrs === false) return { ids, reference };
	if (attrs) return { ids, attrs };
}

// Read only the already resolved record. Starting another request after the
// editor discarded the reference would race a subsequent edit or Undo.
export function canDetach(reference: Block, core = wp.data.select('core')) {
	const part = reference.name === 'core/template-part';
	let key = ['postType', 'wp_block', reference.attributes.ref];
	if (part) {
		const { slug } = reference.attributes;
		let theme = reference.attributes.theme;
		if (theme === undefined && core?.hasFinishedResolution?.('getCurrentTheme', []))
			theme = core.getCurrentTheme?.()?.stylesheet;
		if (!theme || typeof theme !== 'string' || !slug || typeof slug !== 'string') return true;
		key = ['postType', 'wp_template_part', theme + '//' + slug];
	}
	const records: unknown[] = [];
	const loaded =
		core?.hasEntityRecord?.(...key) ??
		core?.hasFinishedResolution?.('getEditedEntityRecord', key);
	if (loaded) records.push(core.getEditedEntityRecord(...key));
	for (const args of [[...key, { context: 'view' }], key]) {
		if (core?.hasFinishedResolution?.('getEntityRecord', args)) {
			records.push(core.getEntityRecord(...args));
		}
	}
	const edits = core?.getEntityRecordEdits?.(...key);
	// A theme file has no publication status. A pending draft or a
	// restricted database copy still takes precedence over that file.
	if (part)
		return [...records, edits].every((item) =>
			publishedPattern({ status: 'publish', ...record(item) }),
		);
	return publicPatternRecords(records, edits);
}

export function preserveDetachedWidgets() {
	const store: Store = wp.data?.select?.('core/block-editor');
	if (!store?.getBlocksByName || !wp.data?.subscribe) return;
	let mounted = new Map<string, Mount>();
	let documentId: string;
	let queued = false;
	function inspect() {
		queued = false;
		const ids = store.getBlocksByName(references);
		if (!ids.length && !mounted.size) return;
		const editor = wp.data.select('core/editor');
		const context = [
			editor?.getCurrentPostType?.(),
			editor?.getCurrentPostId?.(),
			editor?.getRenderingMode?.(),
		].join('/');
		const prior = context === documentId ? mounted : undefined;
		documentId = context;
		mounted = new Map();
		for (const id of ids) {
			const reference = store.getBlock(id);
			const parent = store.getBlockRootClientId(id);
			if (!reference || parent == null) continue;
			const children = store.getBlocks(id);
			if (children.length)
				mounted.set(id, {
					reference,
					children,
					parent,
					order: store.getBlockOrder(parent),
				});
		}
		if (!prior) return;
		for (const [id, previous] of prior) {
			if (store.getBlock(id)) continue;
			const change = detachedWidgets(
				previous,
				store,
				() => canDetach(previous.reference),
				window.SiteOriginPanels?.preservesDetachedLayouts === true,
				prior,
			);
			if (!change) continue;
			const actions = wp.data.dispatch('core/block-editor');
			// Keep the correction and the user's Detach in one Undo step.
			actions.__unstableMarkNextChangeAsNotPersistent?.();
			if (change.attrs) actions.updateBlockAttributes(change.ids[0], change.attrs);
			else {
				actions.replaceBlocks(change.ids, [wp.blocks.cloneBlock(change.reference)]);
				wp.data
					.dispatch('core/notices')
					?.createWarningNotice?.(
						wp.i18n.__(
							'Kept this pattern connected because detaching its widgets could change who can see them.',
							'so-widgets-bundle',
						),
						{ id: 'sowb-pattern-visibility' },
					);
			}
		}
	}
	wp.data.subscribe(() => {
		if (queued) return;
		queued = true;
		queueMicrotask(inspect);
	}, 'core/block-editor');
	inspect();
}
