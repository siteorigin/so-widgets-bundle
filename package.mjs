/** Build twice with reproducible timestamps and verify every file before publishing locally. */
import { readFileSync, writeFileSync, readdirSync, mkdirSync, renameSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { relative, sep } from 'node:path';
import { unzipSync } from 'fflate';
import { compactSchema, releaseZip } from './tools/release-zip.mjs';
import assert from 'node:assert/strict';
import { checkSchema } from './tools/schema-text.mjs';

checkSchema();

const { name, version } = JSON.parse(readFileSync('package.json', 'utf8'));
assert.equal(name, 'so-widgets-bundle');
assert.match(version, /^\d+\.\d+\.\d+$/);
const entry = name + '.php';
const info = readFileSync('readme.txt', 'utf8');
const header = readFileSync(entry, 'utf8');
assert(header.includes('Version: ' + version + '\n'));
assert(header.includes("define( 'SOW_BUNDLE_VERSION', '" + version + "' );"));
assert(info.includes('Stable tag: ' + version + '\n'));
assert(readFileSync('changelog.txt', 'utf8').includes('= ' + version + ' '));

execFileSync('php', ['tools/scoped-markdown.php'], { stdio: 'inherit' });
const files = [
	entry,
	'runtime/parsedown/Parsedown.php',
	'runtime/parsedown/LICENSE.txt',
	'readme.txt',
	'changelog.txt',
	'license.txt',
	'wpml-config.xml',
	'languages/so-widgets-bundle.pot',
];
// The WordPress upload response still contains the 1.x dashboard's asset URLs.
const installerAssets = [
	'base/inc/installer/css/menu-icon.css',
	'base/inc/installer/css/notices.css',
	'base/inc/installer/js/notices.js',
];
const allowed = {
	base: /\.php$/,
	widgets: /\.(?:php|json)$/,
	assets: /\.(?:js|css|svg|woff2?|txt|json)$/,
	src: /\.php$/,
	schema: /\.json$/,
};
for (const [folder, pattern] of Object.entries(allowed)) {
	for (const entry of readdirSync(folder, { recursive: true, withFileTypes: true })) {
		if (entry.isDirectory() || entry.name === '.DS_Store') continue;
		const path = relative('.', entry.parentPath + sep + entry.name)
			.split(sep)
			.join('/');
		const supported = path.startsWith('base/inc/installer/')
			? installerAssets.includes(path)
			: pattern.test(path);
		assert(
			entry.isFile() && supported && !path.includes('/.'),
			'Unexpected build file ' + path,
		);
		files.push(path);
	}
}
assert.equal(files.filter((item) => item.startsWith('schema/')).length, 28);
for (const file of [
	'src/Installer/Loader.php',
	'src/Installer/Admin.php',
	'src/Installer/Products.php',
	...installerAssets,
	'assets/admin.js',
	'assets/admin.css',
	'assets/widget-art.svg',
	'assets/editor.js',
	'assets/classic-recovery.js',
	'assets/click-actions.js',
	'assets/visibility-schema.js',
	'assets/editor.css',
	'assets/front.js',
	'assets/classic-cta.js',
	'assets/contact-select.js',
	'assets/front.css',
	...readdirSync('editor')
		.filter((name) => /^front-[a-z-]+\.css$/.test(name))
		.map((name) => 'assets/' + name),
	'assets/lottie.js',
	'assets/lottie-license.txt',
	'widgets/social-media-buttons/data/networks.php',
	'widgets/social-media-buttons/data/defaults.json',
	...['standard', 'grid', 'masonry', 'portfolio', 'offset', 'alternate'].map(
		(layout) => 'widgets/blog/tpl/' + layout + '.php',
	),
]) {
	assert(files.includes(file), 'Missing asset ' + file);
}
// Save the dashboard upload budget for plugin assets. The full release
// history stays in source and is also accessible from the installed file.
function packagedFile(path) {
	const data = readFileSync(path);
	assert(data.length, 'Unexpected empty file ' + path);
	if (path.startsWith('schema/')) return compactSchema(data);
	if (path !== 'changelog.txt') return data;
	const history = data.indexOf('\n= 1.59.0 - ');
	assert(history > 0, 'Missing release history boundary');
	return Buffer.concat([
		data.subarray(0, history),
		Buffer.from(
			'\nEarlier releases\nhttps://github.com/siteorigin/so-widgets-bundle/blob/1.77.1/changelog.txt\n',
		),
	]);
}
const contents = Object.fromEntries(
	files.sort().map((path) => {
		return [name + '/' + path, packagedFile(path)];
	}),
);
const zip = await releaseZip(contents);
assert.deepEqual(zip, await releaseZip(contents), 'Build must be deterministic');
const unpacked = unzipSync(zip);
assert.deepEqual(Object.keys(unpacked), Object.keys(contents));
for (const [path, original] of Object.entries(contents)) {
	assert(original.equals(unpacked[path]), 'Archive mismatch ' + path);
}
mkdirSync('dist', { recursive: true });
const destination = 'dist/' + name + '-' + version + '.zip';
const temporary = destination + '.' + process.pid + '.tmp';
writeFileSync(temporary, zip);
renameSync(temporary, destination);
console.log(destination, files.length, 'files', zip.length, 'bytes');
