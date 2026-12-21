import test from 'node:test';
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
test('identical widget text remains scoped to the enclosing visibility rules', () => {
	const enclosing = '<!-- wp:group {"siteoriginPremium":{"disable_logged_in":true}} --><div>';
	const close = '</div><!-- /wp:group -->';
	const own = voidBlock.replace(
		'{"widgetClass"',
		'{"siteoriginPremium":{"disable_widget":true},"widgetClass"',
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
		[{ disable_logged_in: true }],
		[{ disable_logged_in: true }, { disable_widget: true }],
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
