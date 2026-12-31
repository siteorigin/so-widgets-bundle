import test from 'node:test';
import assert from 'node:assert/strict';
import { canDetach, detachedWidgets } from '../editor/pattern-detach.ts';

const button = () => ({
	clientId: 'child',
	name: 'sowb/button',
	attributes: {
		widgetClass: 'Button',
		widgetData: { text: 'Guide' },
		fallback: '<a>Guide</a>',
		sowFallbackHash: 'old',
	},
});
const login = { disable_logged_out: true };
const gated = { siteoriginPremium: login };
const child = () => ({ clientId: 'nested', name: 'core/block', attributes: { ref: 8 } });

function detach({
	children = [button()],
	source = gated,
	owner = 'core/block',
	panels = true,
	publicPattern = true,
	transform = (blocks) => blocks,
	order,
	nested,
} = {}) {
	const reference = { name: owner, clientId: 'controlled', attributes: source };
	const mount = { reference, children, parent: 'root', order: ['before', 'controlled', 'after'] };
	const blocks = transform(
		children.map((block) => ({ ...block, clientId: block.clientId + '-new' })),
	);
	const store = {
		getBlockOrder: () => order || ['before', ...blocks.map((block) => block.clientId), 'after'],
		getBlock: (id) => blocks.find((block) => block.clientId === id),
	};
	const prior = new Map();
	if (nested) prior.set('nested', { children: nested });
	return detachedWidgets(mount, store, () => publicPattern, panels, prior);
}

test('Template part drafts and passwords veto Detach without requesting other entities', () => {
	const source = { name: 'core/template-part', attributes: { theme: 'coast', slug: 'banner' } };
	const key = ['postType', 'wp_template_part', 'coast//banner'];
	const core = {
		hasFinishedResolution: () => false,
		getEntityRecord: assert.fail,
		getEditedEntityRecord: assert.fail,
		getCurrentTheme: assert.fail,
	};
	assert(canDetach(source, core), 'A theme file has no publication record.');
	for (const denied of [
		{ status: 'draft' },
		{ status: 'private' },
		{ password: '0' },
		{ content: { protected: true } },
	]) {
		const check = (...args) => {
			assert.deepEqual(args, key);
			return denied;
		};
		assert.equal(canDetach(source, { ...core, getEntityRecordEdits: check }), false);
		assert.equal(
			canDetach(source, {
				...core,
				hasEntityRecord: () => true,
				getEditedEntityRecord: check,
				getEntityRecordEdits: () => ({ status: 'publish' }),
			}),
			false,
		);
	}
	const shorthand = { ...source, attributes: { slug: 'banner' } };
	assert(canDetach(shorthand, core));
	assert.equal(
		canDetach(shorthand, {
			...core,
			hasFinishedResolution: (selector) => selector === 'getCurrentTheme',
			getCurrentTheme: () => ({ stylesheet: 'coast' }),
			getEntityRecordEdits: (...args) => {
				assert.deepEqual(args, key);
				return { status: 'draft' };
			},
		}),
		false,
	);
	assert.equal(
		canDetach(child(), core),
		false,
		'A synced pattern needs positive publication evidence.',
	);
});

test('A lone detached widget inherits only its audience, leaving all source data unchanged', () => {
	const existing = button();
	existing.attributes.siteoriginPremium = { tooltip: { label: 'More' } };
	const copy = structuredClone(existing);
	const change = detach({
		children: [existing],
		source: { siteoriginPremium: { ...login, tooltip: { label: 'Less' } } },
	});
	assert.deepEqual(change, {
		ids: ['child-new'],
		attrs: {
			siteoriginPremium: { ...login, tooltip: { label: 'More' } },
			fallback: '',
			sowFallbackHash: undefined,
		},
	});
	assert.deepEqual(existing, copy);
	assert.equal(detach({ source: {} }), undefined);
	assert.equal(
		detach({ source: { siteoriginPremium: { disable_logged_in: false } } }),
		undefined,
	);
});

test('Preserve core visibility, schedule, roles and responsive display in either generation of widget', () => {
	const old = button();
	old.name = 'sowb/widget-block';
	old.attributes.metadata = { name: 'Area' };
	const source = { metadata: { blockVisibility: false, foo: 'unknown' } };
	assert.deepEqual(detach({ children: [old], source, owner: 'core/template-part' }).attrs, {
		metadata: { name: 'Area', blockVisibility: false },
		fallback: '',
		sowFallbackHash: undefined,
	});
	for (const rule of [
		{ toggle_scheduling: [], toggle_scheduling_toggle_date_to: '2070-06-01' },
		{ toggle_user_role: { state: true, roles: ['editor'], toggle_display: 'show' } },
	]) {
		const change = detach({ source: { siteoriginPremium: rule } });
		assert.deepEqual(change.attrs.siteoriginPremium, rule);
		assert.equal(change.attrs.fallback, '');
	}
	const viewport = {
		metadata: { blockVisibility: { mobile: false } },
		siteoriginPremium: { disable_tablet: true },
	};
	assert.deepEqual(detach({ source: viewport }).attrs, viewport);
});

test('Protect unknown publication status, competing rules, and multiple or grouped descendants', () => {
	const other = button();
	other.attributes.siteoriginPremium = { disable_logged_in: true };
	assert.equal(detach({ children: [other] }).reference.name, 'core/block');
	assert.equal(detach({ source: {}, publicPattern: false }).reference.name, 'core/block');
	const paragraph = { name: 'core/paragraph', attributes: {}, clientId: 'intro' };
	assert.equal(detach({ children: [paragraph, button()] }).reference.name, 'core/block');
	assert.equal(
		detach({ children: [{ ...paragraph, name: 'core/group', innerBlocks: [button()] }] })
			.reference.name,
		'core/block',
	);
	assert.equal(detach({ children: [paragraph] }), undefined);
	assert.equal(detach({ children: [child()], nested: [button()] }).reference.name, 'core/block');
	assert.equal(detach({ children: [child()], nested: [paragraph] }), undefined);
});

test('Let Page Builder own mixed patterns, including Layouts reached through nested references', () => {
	const layout = { clientId: 'layout', name: 'siteorigin-panels/layout-block', attributes: {} };
	assert.equal(detach({ children: [layout, button()] }), undefined);
	assert.equal(detach({ children: [child(), button()], nested: [layout] }), undefined);
	assert.equal(
		detach({ children: [button(), layout], panels: false }).reference.name,
		'core/block',
	);
});

test('Pastes, moves, neighboring deletions and different pattern IDs keep native behavior', () => {
	assert.equal(detach({ transform: (blocks) => structuredClone(blocks) }), undefined);
	assert.equal(detach({ order: ['before', 'child-new'] }), undefined);
	assert.equal(detach({ order: ['child-new', 'before', 'after'] }), undefined);
	assert.equal(
		detach({
			children: [child()],
			nested: [button()],
			transform: ([ref]) => [{ ...ref, attributes: { ref: 9 } }],
		}),
		undefined,
	);
});
