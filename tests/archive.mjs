/** Inspect the actual ZIP as an independent installation, without WordPress. */
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { unzipSync } from 'fflate';
import { checkSchema } from '../tools/schema-text.mjs';
import { configuration } from '../tools/wpml.mjs';

const { name, version } = JSON.parse(readFileSync('package.json', 'utf8'));
const payload = readFileSync('dist/' + name + '-' + version + '.zip');
// The full POST also includes the nonce, redirects, controls and form boundaries.
assert(
	payload.length + 4096 <= 2 * 1024 * 1024,
	'Reserve 4 KiB for the 2 MiB dashboard upload form.',
);
if (process.argv[2])
	assert(
		payload.equals(readFileSync(process.argv[2])),
		'Supplied archive does not match this build.',
	);
const files = unzipSync(payload);
const paths = Object.keys(files);
const contents = (file) => {
	const entry = files[name + '/' + file];
	assert(entry?.length, 'Missing ' + file);
	return Buffer.from(entry).toString('utf8');
};
for (const path of paths) {
	assert(
		path.startsWith(name + '/') &&
			!path.includes('\\') &&
			!path.split('/').some((part) => !part || part.startsWith('.')),
		path,
	);
	assert(!/\/(tests|vendor|node_modules|editor|tools|docs|dist)\//.test(path), path);
	assert(!/\.(?:map|tsx?|zip|log|sqlite|phar|sql)$/.test(path), path);
	const relative = path.slice(name.length + 1);
	const source = readFileSync(relative);
	const installed = Buffer.from(files[path]);
	if (/^schema\/[^/]+\.json$/.test(relative)) {
		// Compare every quoted string and every non-space character in source order.
		const tokens = source.toString().match(/"(?:\\.|[^\\"])*"|[^" \t\r\n]+/g);
		assert(installed.equals(Buffer.from(tokens.join(''))), 'Changed schema tokens in ' + path);
		assert.deepEqual(JSON.parse(installed), JSON.parse(source));
	} else if (relative === 'changelog.txt') {
		const history = source.toString().split('\n= 1.59.0 - ')[0];
		assert(history.includes('\n= 1.60.0 - '));
		assert.equal(
			installed.toString(),
			history +
				'\nEarlier releases\nhttps://github.com/siteorigin/so-widgets-bundle/blob/1.77.1/changelog.txt\n',
		);
	} else {
		assert(installed.equals(source), 'Release differs from ' + path);
	}
}
for (const folder of ['src', 'base', 'widgets', 'schema', 'assets']) {
	for (const file of readdirSync(folder, { recursive: true, withFileTypes: true })) {
		if (file.isFile() && !file.name.startsWith('.'))
			contents(file.parentPath.replaceAll('\\', '/') + '/' + file.name);
	}
}
// The outgoing dashboard requests three files while WordPress replaces the
// directory in place. A fresh installation must supply no old Installer PHP.
const bridge = 'base/inc/installer/';
assert.deepEqual(
	paths
		.filter((path) => path.startsWith(name + '/' + bridge))
		.map((path) => path.slice(name.length + bridge.length + 1))
		.sort(),
	['css/menu-icon.css', 'css/notices.css', 'js/notices.js'],
);
for (const file of ['Admin', 'Loader', 'Products']) {
	assert(!contents('src/Installer/' + file + '.php').includes(bridge));
}

const sheets = readdirSync('editor')
	.filter((file) => /^front-[a-z-]+\.css$/.test(file))
	.sort();
assert.deepEqual(
	paths
		.filter((path) => path.startsWith(name + '/assets/front-') && path.endsWith('.css'))
		.map((path) => path.split('/').at(-1))
		.sort(),
	sheets,
	'Public style files must match the source widgets.',
);
const aggregate = readFileSync('editor/front.css', 'utf8');
for (const sheet of sheets) {
	assert.equal(
		aggregate.includes('./' + sheet),
		sheet !== 'front-base.css',
		'The editor must include each optional sheet and use the shared base dependency.',
	);
}
contents('assets/visibility-schema.js');
contents('assets/admin.js');
contents('assets/admin.css');
const artwork = contents('assets/widget-art.svg');
const views = Array.from(artwork.matchAll(/<view id="([^"]+)"/g), (match) => match[1]);
const widgetNames = readdirSync('schema')
	.filter((file) => file.endsWith('.json'))
	.map((file) => file.slice(0, -5));
assert.deepEqual(views.sort(), ['bundle', ...widgetNames].sort());
assert.doesNotMatch(
	artwork,
	/<script|<foreignObject|\son\w+=|href="(?!data:image\/png;base64,)|url\((?!#[\w-]+\))/i,
);
contents('assets/classic-cta.js');
contents('assets/contact-select.js');
contents('assets/click-actions.js');
contents('assets/classic-recovery.js');
const fonts = JSON.parse(contents('assets/fonts/web-families.json'));
assert.equal(Object.keys(fonts).length, 1810);
assert.equal(Object.values(fonts).flat().length, 6826);
assert(fonts['Lato'].includes('700italic'));
contents('assets/fonts/web-families-notice.txt');
const boot = contents(name + '.php');
assert(boot.includes('Version: ' + version + '\n'));
assert(boot.includes("define( 'SOW_BUNDLE_VERSION', '" + version + "' );"));
assert(contents('readme.txt').includes('Stable tag: ' + version + '\n'));
assert(contents('changelog.txt').includes('= ' + version + ' '));
assert.equal(contents('wpml-config.xml'), configuration());
checkSchema();
const schemas = paths.filter((file) => file.startsWith(name + '/schema/'));
assert.equal(schemas.length, 28);
for (const file of schemas)
	assert(Object.keys(JSON.parse(contents(file.slice(name.length + 1)))).length);
for (const module of [
	'ClassicDrafts',
	'ClickAction',
	'Stock',
	'TemplateTypes',
	'DocumentChange',
	'SavedCopies',
	'SavedCopiesTools',
	'SavedCopiesCommand',
	'Rollback',
	'RollbackTools',
])
	assert(contents('src/' + module + '.php').includes('ABSPATH'));
for (const module of ['Loader', 'Admin', 'Products'])
	assert(contents('src/Installer/' + module + '.php').includes('ABSPATH'));
assert(
	contents('runtime/parsedown/Parsedown.php').includes('namespace SiteOrigin\\Widgets\\Vendor;'),
);
for (const license of ['license.txt', 'assets/lottie-license.txt', 'runtime/parsedown/LICENSE.txt'])
	contents(license);
assert(contents('languages/' + name + '.pot').includes('Enable SiteOrigin Installer'));
console.log(
	paths.length +
		' files in ' +
		name +
		' ' +
		version +
		', SHA-256 ' +
		createHash('sha256').update(payload).digest('hex'),
);
