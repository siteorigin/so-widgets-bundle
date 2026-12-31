import test from 'node:test';
import { expandPatterns, publishedPattern } from '../editor/index-patterns.ts';
import assert from 'node:assert/strict';
import { analysis, updateAnalysis, removeAnalysis, visitorContent } from '../editor/analysis.ts';

const body =
	'<!-- wp:sowb/example {"widgetData":{"text":"River"}} --><p>Old river</p><!-- /wp:sowb/example -->';
const voidBlock =
	'<!--  wp:sowb/widget-block {"widgetClass":"Example","widgetData":{"text":"Forest"}} /-->';
const convert = (name, data, attributes) =>
	name === 'sowb/example' || attributes.widgetClass === 'Example'
		? '<p>' + data.text + '</p>'
		: undefined;

test('analysis reads a fresh preview once per leaf and preserves all other content', () => {
	const before =
		'<!-- wp:group --><div class="wp-block-group">\n<!-- wp:siteorigin-panels/layout {"panelsData":{"title":"Title"}} /-->';
	const after = '<!-- wp:paragraph --><p>Next</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
	const combined = before + body + '\n' + voidBlock + after;
	assert.equal(visitorContent(combined, convert), before + '<p>River</p>\n<p>Forest</p>' + after);
	assert.equal(visitorContent(body + body, convert), '<p>River</p><p>River</p>');
	assert.equal(
		visitorContent(combined, () => undefined),
		combined,
	);
});

test('analysis leaves malformed, unsupported or nested widget blocks alone', () => {
	for (const content of [
		'<!-- wp:sowb/example {} /-->',
		'<!-- wp:sowb/example {"widgetData":null} /-->',
		'<!-- wp:sowb/example {"widgetData":[]} /-->',
		'<!-- wp:sowb/example {"widgetData": /-->',
		'<!-- wp:sowb/unknown {"widgetData":{}} /-->',
		'<!-- wp:sowb/example {"widgetData":{}} -->missing end',
		'<!-- wp:sowb/example {"widgetData":{}} --><!-- wp:paragraph /--><!-- /wp:sowb/example -->',
	])
		assert.equal(visitorContent(content, convert), content);
});

test('analysis handles escaped punctuation, whitespace and empty previews', () => {
	const source =
		'<!--\nwp:sowb/example {"widgetData":{"text":"\\u003cBay\\u003e \\u0026 浜"}} /-->';
	assert.equal(visitorContent(source, convert), '<p><Bay> & 浜</p>');
	assert.equal(
		visitorContent('A' + source + 'B', () => ''),
		'AB',
	);
});
test('analysis discards strictly hidden blocks including stale previews and hidden siblings', () => {
	const hidden = (markup, setting = false) =>
		markup.replace(
			'{"widget',
			'{"metadata":{"blockVisibility":' + JSON.stringify(setting) + '},"widget',
		);
	const start = '<!-- wp:group {"metadata":{"blockVisibility":false}} --><div>';
	const middle = '<!-- wp:group --><div>' + body + '</div><!-- /wp:group -->';
	const note = '<!-- wp:paragraph --><p>Private note</p><!-- /wp:paragraph -->';
	const stop = '</div><!-- /wp:group -->';
	const input =
		'A' +
		hidden(body) +
		start +
		note +
		voidBlock +
		middle +
		stop +
		hidden(voidBlock) +
		'B' +
		body;
	const visits = [];
	assert.equal(
		visitorContent(input, (name, data, attrs) => {
			visits.push(data.text);
			return convert(name, data, attrs);
		}),
		'AB<p>River</p>',
	);
	assert.deepEqual(visits, ['River']);
	for (const setting of [true, 'false', 0, null, { viewport: { mobile: false } }]) {
		assert.equal(visitorContent(hidden(body, setting), convert), '<p>River</p>');
	}
});

test('identical widget text remains scoped to the enclosing visibility rules', () => {
	const enclosing = '<!-- wp:group {"siteoriginPremium":{"disable_mobile":true}} --><div>';
	const close = '</div><!-- /wp:group -->';
	const own = voidBlock.replace(
		'{"widgetClass"',
		'{"siteoriginPremium":{"disable_desktop":true},"widgetClass"',
	);
	const visited = [];
	const output = visitorContent(
		enclosing + body + own + close + body,
		(name, data, attrs, audiences) => {
			visited.push(audiences);
			return audiences.length ? '' : convert(name, data, attrs);
		},
	);
	assert.deepEqual(visited, [
		[{ disable_mobile: true }],
		[{ disable_mobile: true }, { disable_desktop: true }],
		[],
	]);
	assert.equal(output, enclosing + close + '<p>River</p>');
});
test('pending analysis never offers a stale fallback or unpublished attributes', () => {
	const saved = globalThis.window;
	globalThis.window = {
		sowbConfig: { widgets: { Example: { blockName: 'sowb/example', defaults: { level: 1 } } } },
		setTimeout: () => 0,
	};
	try {
		const wrapped = (block) =>
			'<!-- wp:group {"siteoriginPremium":{"disable_widget":true}} -->' +
			block +
			'<!-- /wp:group -->';
		assert.equal(analysis(body), '');
		updateAnalysis('one', 'Example', { level: 1, text: 'River' }, '<p>River</p>');
		assert.equal(analysis(body + body), '<p>River</p><p>River</p>');
		assert.equal(analysis(wrapped(body)), wrapped(''));
		assert.equal(analysis(body.replace('River', 'Lake')), '');
		removeAnalysis('one');
		assert.equal(analysis(body), '');
	} finally {
		if (saved === undefined) delete globalThis.window;
		else globalThis.window = saved;
	}
});
function shared() {
	const reference = (clientId, content) => ({
		name: 'core/block',
		clientId,
		attributes: { ref: 9, content },
	});
	const row = {
		name: 'core/paragraph',
		clientId: 'marker',
		attributes: {
			content: 'River district',
			metadata: {
				name: 'Region',
				bindings: { content: { source: 'core/pattern-overrides' } },
			},
		},
	};
	const control = {
		name: 'sowb/example',
		clientId: 'widget',
		attributes: { widgetData: { text: 'See trails' } },
	};
	const marker = '<!-- wp:block {"ref":9} /-->';
	const modified =
		'<!-- wp:block {"ref":9,"content":{"Region":{"content":"Ocean overlook"}}} /-->';
	const roots = [
		reference('first', { Region: { content: 'Ocean overlook' } }),
		{
			name: 'core/group',
			clientId: 'group',
			attributes: { siteoriginPremium: { disable_logged_out: true } },
			innerBlocks: [reference('hidden')],
		},
		reference('last'),
	];
	const document = 'A' + modified + 'B' + marker + 'C' + marker + 'D';
	const children = [row, control];
	const source = {
		document,
		published: () => true,
		blocks: (id) => (id ? children : roots),
		serialize: (nodes) =>
			nodes
				.map(({ attributes }) => attributes.content ?? attributes.widgetData.text)
				.join(':'),
	};
	return { marker, modified, roots, children, source, reference };
}
test('the locked template resolves patterns through the page’s own Post Content area', () => {
	const saved = { window: globalThis.window, wp: globalThis.wp };
	const { roots, children, source, reference } = shared();
	const slot = (clientId) => ({ name: 'core/post-content', clientId });
	const part = (name) => ({ name, clientId: name, innerBlocks: [slot(name + '-copy')] });
	const layout = [
		reference('header'),
		...[
			'core/query',
			'core/post-template',
			'core/template-part',
			'core/widget-area',
			'custom/reusable',
		].map(part),
		{ name: 'core/group', clientId: 'body', innerBlocks: [slot('page')] },
	];
	const snapshot = JSON.stringify([layout, roots, children]);
	let locked = false;
	const reads = [];
	const stores = {
		'core/editor': {
			getRenderingMode: () => (locked ? 'template-locked' : 'post-only'),
			getEditedPostContent: () => source.document,
		},
		'core/block-editor': {
			areInnerBlocksControlled: (id) => id === 'custom/reusable',
			getBlocks: (id) => {
				if (!id) return locked ? layout : roots;
				reads.push(id);
				return id === 'page' ? roots : children;
			},
		},
		core: { getEntityRecord: () => ({ status: 'publish', siteoriginCanDetachWidgets: true }) },
	};
	globalThis.window = { sowbConfig: { widgets: { Example: { blockName: 'sowb/example' } } } };
	globalThis.wp = {
		data: { select: (name) => stores[name] },
		blocks: { serialize: source.serialize },
	};
	try {
		for (locked of [false, true, false]) {
			reads.length = 0;
			assert.equal(
				expandPatterns(source.document),
				'AOcean overlook:See trailsBCRiver district:See trailsD',
			);
			assert.equal(reads.includes('page'), locked);
			assert(reads.every((id) => ['page', 'first', 'hidden', 'last'].includes(id)));
			assert.equal(JSON.stringify([layout, roots, children]), snapshot);
		}
		stores.core.hasEntityRecord = () => false;
		for (const edit of [
			{ status: 'draft' },
			{ status: 'private' },
			{ password: '0' },
			{ content: { protected: true } },
			{ meta: { siteorigin_premium_meta: { toggle_visibility: { target: 'page' } } } },
		]) {
			stores.core.getEntityRecordEdits = () => edit;
			assert.equal(
				expandPatterns(source.document),
				'ABCD',
				'Pending restrictions override a published view while the edit context loads.',
			);
		}
		stores.core.getEntityRecordEdits = () => ({ title: 'Fresh label', password: '' });
		assert.equal(
			expandPatterns(source.document),
			'AOcean overlook:See trailsBCRiver district:See trailsD',
		);
		for (const hint of [false, undefined]) {
			stores.core.getEntityRecord = () => ({
				status: 'publish',
				siteoriginCanDetachWidgets: hint,
			});
			assert.equal(
				expandPatterns(source.document),
				'ABCD',
				'Require a public editor record for a synced widget.',
			);
		}
		stores.core.hasEntityRecord = () => true;
		stores.core.getEditedEntityRecord = () => ({
			status: 'publish',
			siteoriginCanDetachWidgets: true,
		});
		assert.equal(
			expandPatterns(source.document),
			'AOcean overlook:See trailsBCRiver district:See trailsD',
		);
		stores.core.getEntityRecord = () => ({
			status: 'publish',
			siteoriginCanDetachWidgets: false,
		});
		assert.equal(
			expandPatterns(source.document),
			'ABCD',
			'An explicit denial overrides a second copy loaded in another context.',
		);
		locked = true;
		layout.pop();
		assert.equal(
			expandPatterns(source.document),
			source.document,
			'Leave other entities untouched while the page mounts.',
		);
	} finally {
		for (const [key, value] of Object.entries(saved)) {
			if (value === undefined) delete globalThis[key];
			else globalThis[key] = value;
		}
	}
});

test('synced pattern projection checks actual core hidden state on every occurrence', () => {
	const { source, roots, children } = shared();
	roots[1].attributes = { metadata: { blockVisibility: false } };
	assert.equal(
		expandPatterns(source.document, source),
		'AOcean overlook:See trailsBCRiver district:See trailsD',
	);
	roots[0].attributes.metadata = { blockVisibility: false };
	assert.equal(expandPatterns(source.document, source), 'ABCRiver district:See trailsD');
	roots[1].attributes.metadata = { blockVisibility: { viewport: { mobile: false } } };
	children[1].attributes.metadata = { blockVisibility: false };
	assert.equal(expandPatterns(source.document, source), 'ABRiver districtCRiver districtD');
	roots[2].attributes.metadata = { blockVisibility: false };
	children[0].attributes.metadata.blockVisibility = false;
	assert.equal(expandPatterns(source.document, source), 'ABCD');
});

test('a synced pattern inherits visibility and each host occurrence has independent core overrides', () => {
	const { roots, children, source } = shared();
	const immutable = JSON.stringify([roots, children]);
	assert.equal(
		expandPatterns(source.document, source),
		'AOcean overlook:See trailsBCRiver district:See trailsD',
	);
	assert.equal(
		expandPatterns('prefix' + source.document + 'suffix', source),
		'prefixAOcean overlook:See trailsBCRiver district:See trailsDsuffix',
	);
	assert.equal(JSON.stringify([roots, children]), immutable);
	assert.equal(expandPatterns(source.document, { ...source, published: () => false }), 'ABCD');
});
test('only the exact Yoast substitution of the whole post qualifies for de-duplication', () => {
	const { source, marker, modified } = shared();
	const sourceText = source.document;
	const inflated = 'A' + sourceText + 'B' + sourceText + 'C' + sourceText + 'D';
	assert.equal(expandPatterns(inflated, source), expandPatterns(sourceText, source));
	const plain = 'A' + modified + 'B' + sourceText + 'C' + sourceText + 'D';
	assert.equal(expandPatterns(plain, source), expandPatterns(sourceText, source));
	const modifiedSibling = inflated.replace('B' + sourceText, 'other' + sourceText);
	assert.equal(expandPatterns(modifiedSibling, source), modifiedSibling);
	for (const unchanged of [
		marker,
		modified,
		plain.replace('B' + sourceText, 'Changed' + sourceText),
		'A' + sourceText + 'B' + marker + 'C' + sourceText + 'D',
		sourceText + sourceText,
		sourceText.replaceAll('"ref":9', '"ref":5'),
	]) {
		assert.equal(expandPatterns(unchanged, source), unchanged);
	}
});
test('cycles, unavailable editor stores and unrelated references cannot expand the post', () => {
	const { children, roots, source, reference } = shared();
	children.push(reference('loop'));
	assert.equal(
		expandPatterns(source.document, source),
		'AOcean overlook:See trailsBCRiver district:See trailsD',
	);
	const group = roots[1].attributes;
	for (const rule of [
		{ toggle_scheduling_toggle_date_to: '2028-02-02' },
		{ toggle_scheduling: [], toggle_scheduling_toggle_date_to: '2028-02-02' },
		{ toggle_scheduling: {}, toggle_date_from: '2028-02-02' },
		{ toggle_user_role: { enabled: true, roles: ['subscriber'] } },
		{ disable_row: '1' },
	]) {
		group.siteoriginPremium = rule;
		assert.equal(expandPatterns(source.document, source).includes('BC'), true);
	}
	for (const rule of [
		{ disable_desktop: true, toggle_scheduling: false, toggle_date_to: '2029-01-01' },
		{ toggle_scheduling: { enabled: false }, toggle_scheduling_toggle_date_from: '2029-01-01' },
		{
			toggle_scheduling: { toggle_date_to: '2029-01-01' },
			toggle_scheduling_toggle_date_to: '',
		},
		{ toggle_user_role: [], toggle_user_role_roles: ['author'] },
		{ toggle_user_role: { enabled: true, roles: [] }, toggle_user_role_roles: ['author'] },
	]) {
		group.siteoriginPremium = rule;
		assert.equal(expandPatterns(source.document, source).split('See trails').length, 4);
	}
	children.splice(1);
	assert.equal(expandPatterns(source.document, source), source.document);
	assert.equal(expandPatterns(source.document), source.document);
});
test('index a synced pattern only when its edited record is visibly published', () => {
	const wrap = (toggle_visibility) => ({
		status: 'publish',
		meta: { siteorigin_premium_meta: { toggle_visibility } },
	});
	assert(publishedPattern({ status: 'publish' }));
	assert.equal(publishedPattern({ status: 'publish', siteoriginCanDetachWidgets: false }), false);
	assert.equal(publishedPattern({ status: 'publish', siteoriginPatternPublic: false }), false);
	assert.equal(publishedPattern({ status: 'publish', content: { protected: true } }), false);
	assert(publishedPattern(wrap({ target: 'content', action: 'show' })));
	assert(
		publishedPattern(wrap({ target: 'content', action: 'show', advanced: { user_roles: [] } })),
	);
	assert(
		publishedPattern(wrap({ target: 'content', action: 'show', advanced: { user_roles: '' } })),
	);
	assert(publishedPattern(wrap({ target: 'none', action: 'show', advanced: 'unknown' })));
	assert(
		publishedPattern(
			wrap({
				target: 'content',
				action: 'show',
				toggle_user_roles_data: { roles: ['unused'] },
			}),
		),
	);
	for (const post of [
		undefined,
		{},
		{ status: 'draft' },
		{ status: 'private' },
		{ status: 'publish', password: 'fixture' },
		wrap({ target: 'page', status: 'disabled' }),
		wrap({ target: 'page', action: 'show', advanced: 'unknown' }),
		wrap({ target: 'content', action: 'show', advanced: { scheduling: 'unknown' } }),
		wrap({ target: 'content', action: 'show', advanced: { user_roles: 'author' } }),
		wrap({ target: 'page', action: 'show', advanced: { user_roles: { roles: [] } } }),
		wrap({ target: 'page', status: 'show', toggle_user_roles_data: { roles: 'subscriber' } }),
		wrap({ target: 'content', status: 'show', toggle_user_roles_data: 'unknown' }),
		wrap({ target: 'content', status: 'show', toggle_scheduling_data: 'unknown' }),
		wrap({ target: 'content', action: 'show', advanced: { user_roles: ['editor'] } }),
		wrap({
			target: 'content',
			status: 'show',
			toggle_scheduling_data: { toggle_date_to: '2029-01-01' },
		}),
	])
		assert.equal(publishedPattern(post), false);
});

test('withhold stale markup from widgets without a current registration', () => {
	const layout = (style) => ({ widgets: [{ panels_info: { style } }] });
	const denied = layout({ disable_logged_out: true });
	const custom = (attributes, inner = '') =>
		'<!-- wp:sowb/previous ' +
		JSON.stringify(attributes) +
		' --><div>Old markup' +
		inner +
		'</div><!-- /wp:sowb/previous -->';
	const before = '<!-- wp:group {"siteoriginPremium":{"disable_logged_in":true}} --><div>';
	const after = '</div><!-- /wp:group -->';
	const current = custom({ widgetData: { heading: 'Public' } });
	const blocked = [
		custom({ widgetData: { panels: [{ content_layout: denied }] } }),
		custom({ widgetData: { panels: [{ content_layout: JSON.stringify(denied) }] } }, body),
		custom({
			widgetData: {
				content: '[toggle_visibility roles="member"]Reserve[/toggle_visibility]',
			},
		}),
		custom({
			widgetData: {
				nested: {
					siteoriginPremium: { toggle_scheduling: [], toggle_date_from: '2030-01-01' },
				},
			},
		}),
		custom({ siteoriginPremium: { disable_widget: true } }),
		voidBlock.replace(
			'{"widgetClass"',
			'{"siteoriginPremium":{"disable_widget":true},"widgetClass"',
		),
		body.replace('"River"', JSON.stringify(JSON.stringify(denied))),
	];
	for (const item of blocked) {
		const visits = [];
		assert.equal(
			visitorContent('Head' + item + current + body, (name, data, attrs) => {
				visits.push(name);
				return convert(name, data, attrs);
			}),
			'Head' + current + '<p>River</p>',
		);
		assert.deepEqual(visits, ['sowb/previous', 'sowb/example']);
	}
	assert.equal(
		visitorContent(before + current + body + after + body, convert),
		before + after + '<p>River</p>',
	);
	for (const data of [
		layout({ disable_mobile: true }),
		'{ disable_widget',
		'toggle_visibility',
		'[toggle_visibility_example]',
	]) {
		const sample = custom({ widgetData: { content_layout: data } });
		assert.equal(visitorContent(sample, convert), sample);
	}
});

test('a synced pattern may retain a former widget extension with a nested audience', () => {
	const { source, children, roots } = shared();
	source.supports = () => false;
	children[1].name = 'sowb/previous';
	roots[1].attributes = {};
	assert.equal(expandPatterns(source.document, source), source.document);
	children[1].attributes.widgetData.panels = [
		{ content_layout: JSON.stringify({ grids: [{ style: { disable_row: true } }] }) },
	];
	const snapshot = JSON.stringify(children);
	assert.equal(
		expandPatterns(source.document, source),
		'AOcean overlookBRiver districtCRiver districtD',
	);
	assert.equal(JSON.stringify(children), snapshot);
	roots[1].attributes.siteoriginPremium = { disable_logged_out: true };
	assert.equal(expandPatterns(source.document, source), 'AOcean overlookBCRiver districtD');
});
