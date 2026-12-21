/** Verify that the actual release files expose every editor message to WordPress. */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { parsers } from 'prettier/plugins/babel';

import { labels, checkSchema } from './schema-text.mjs';
checkSchema();
const domain = 'so-widgets-bundle';
const root = process.cwd();
const messages = new Map();
function visit(node, location) {
	if (!node || typeof node !== 'object') return;
	if (
		node.type === 'CallExpression' &&
		node.callee.type === 'MemberExpression' &&
		node.callee.object?.object?.name === 'wp' &&
		node.callee.object?.property?.name === 'i18n'
	) {
		const method = node.callee.property?.name;
		if (method === '__' || method === '_n') {
			const args = node.arguments;
			assert.equal(args.at(-1)?.value, domain, 'Missing text domain in ' + location);
			assert.equal(args[0].type, 'StringLiteral', 'Use a literal message in ' + location);
			if (method === '_n')
				assert.equal(args[1].type, 'StringLiteral', 'Use a literal plural in ' + location);
			messages.set(args[0].value, method === '_n' ? args[1].value : '');
		} else assert.equal(method, 'sprintf', 'Unrecognized translation call in ' + location);
	}
	for (const child of Object.values(node)) visit(child, location);
}
for (const name of readdirSync('editor').filter(
	(name) => /\.tsx?$/.test(name) && !name.endsWith('.d.ts'),
)) {
	const file = 'editor/' + name;
	visit(parsers['babel-ts'].parse(readFileSync(file, 'utf8')), file);
}
function entries(source, scriptOnly = false) {
	const records = new Map();
	for (const section of source.replaceAll('\r', '').split(/\n\n/)) {
		if (scriptOnly && !/^#: .*assets\/[^:\s]+\.js:/m.test(section)) continue;
		let key = '',
			plural = '',
			state = '';
		for (const line of section.split('\n')) {
			if (line.startsWith('msgid ')) state = 'one';
			else if (line.startsWith('msgid_plural ')) state = 'many';
			else if (!line.startsWith('"')) state = '';
			if (!state) continue;
			const value = JSON.parse(line.slice(line.indexOf('"')));
			if (state === 'one') key += value;
			else plural += value;
		}
		if (key) records.set(key, plural);
	}
	return records;
}
const temp = mkdtempSync(join(tmpdir(), 'sowb-gettext-'));
try {
	const phar = process.env.WP_CLI_PHAR;
	const target = 'languages/' + domain + '.pot';
	const local = process.argv.includes('--catalog');
	const destination = local ? target : join(temp, domain + '.pot');
	if (!local)
		execFileSync(
			phar ? 'php' : 'wp',
			[
				...(phar ? [phar] : []),
				'i18n',
				'make-pot',
				root,
				destination,
				'--slug=' + domain,
				'--domain=' + domain,
				'--include=assets,src,so-widgets-bundle.php',
				'--skip-audit',
			],
			{ stdio: 'inherit' },
		);
	const file = readFileSync(destination, 'utf8')
		.replace(/^"POT-Creation-Date: .+"\n/m, '')
		.replace(/^"X-Generator: .+"\n/m, '');
	const shipped = entries(file, true);
	assert.deepEqual(
		shipped,
		messages,
		'Editor source and extracted release translations differ. Rebuild assets and check translation call sites.',
	);
	const all = entries(file);
	for (const label of labels) assert(all.has(label), 'Missing schema translation: ' + label);
	if (process.argv.includes('--check') || local) {
		assert.equal(
			file,
			readFileSync(target, 'utf8'),
			'Regenerate the translation catalog with npm run pot.',
		);
	} else if (!process.argv.includes('--scripts-only')) {
		mkdirSync('languages', { recursive: true });
		writeFileSync(target, file);
	}
	console.log(
		entries(file).size +
			' plugin messages. All ' +
			shipped.size +
			(local
				? ' editor messages match the catalog, including plurals.'
				: ' editor messages match the built scripts, including plurals.'),
	);
} finally {
	rmSync(temp, { recursive: true, force: true });
}
