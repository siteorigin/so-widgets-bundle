/** Build twice with fixed timestamps and verify every file before publishing locally. */
import { readFileSync, writeFileSync, readdirSync, mkdirSync, renameSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { relative, sep } from 'node:path';
import { zipSync, unzipSync } from 'fflate';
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
		assert(
			entry.isFile() && pattern.test(path) && !path.includes('/.'),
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
const contents = Object.fromEntries(
	files.sort().map((path) => {
		const data = readFileSync(path);
		assert(data.length, 'Unexpected empty file ' + path);
		return [name + '/' + path, [data, { mtime: new Date(2026, 0, 1, 0, 0, 0) }]];
	}),
);
const zip = zipSync(contents, { level: 9 });
assert.deepEqual(zip, zipSync(contents, { level: 9 }), 'Build must be deterministic');
const unpacked = unzipSync(zip);
assert.deepEqual(Object.keys(unpacked), Object.keys(contents));
for (const [path, [original]] of Object.entries(contents)) {
	assert(original.equals(unpacked[path]), 'Archive mismatch ' + path);
}
mkdirSync('dist', { recursive: true });
const destination = 'dist/' + name + '-' + version + '.zip';
const temporary = destination + '.' + process.pid + '.tmp';
writeFileSync(temporary, zip);
renameSync(temporary, destination);
console.log(destination, files.length, 'files', zip.length, 'bytes');
