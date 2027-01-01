/** Local verification. Dependencies are installed explicitly before this command. */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { resolve, join } from 'node:path';
import { parseArgs } from 'node:util';
import { fileURLToPath } from 'node:url';
import { matrix } from './wordpress-ci.mjs';

const { values: flags } = parseArgs({
	options: {
		fixtures: { type: 'string' },
		panels: { type: 'string' },
		premium: { type: 'string' },
		widgets: { type: 'string' },
		profiles: { type: 'string' },
		cores: { type: 'string' },
		php: { type: 'string', multiple: true },
		browser: { type: 'boolean' },
		help: { type: 'boolean' },
	},
});
if (flags.help) {
	console.log('npm run ci [-- --fixtures=DIR --panels=ZIP --premium=ZIP --widgets=ZIP]');
	console.log('           [--profiles=standalone,panels,premium,both] [--cores=wp66,wordpress]');
	console.log('           [--php=BINARY ...] [--browser]');
	process.exit(0);
}
const directory = fileURLToPath(new URL('../', import.meta.url));
process.chdir(directory);
const fixtures = flags.fixtures && resolve(flags.fixtures);
if (!fixtures)
	assert(
		!flags.browser &&
			!flags.panels &&
			!flags.premium &&
			!flags.php &&
			!flags.profiles &&
			!flags.cores,
		'Supply --fixtures=DIR for WordPress checks.',
	);
const composer = process.env.COMPOSER_PHAR || (fixtures && join(fixtures, 'composer.phar'));
const cli = process.env.WP_CLI_PHAR || (fixtures && join(fixtures, 'wp-cli.phar'));
const { version, name } = JSON.parse(readFileSync('package.json', 'utf8'));
const release = resolve('dist', name + '-' + version + '.zip');
const env = {
	...process.env,
	COMPOSER_DISABLE_NETWORK: '1',
	COMPOSER_NO_INTERACTION: '1',
	npm_config_offline: 'true',
	npm_config_update_notifier: 'false',
	...(cli ? { WP_CLI_PHAR: resolve(cli) } : {}),
};
function run(bin, args, options = {}) {
	const result = spawnSync(bin, args, {
		cwd: directory,
		env,
		encoding: 'utf8',
		stdio: 'inherit',
		...options,
	});
	if (result.error) throw result.error;
	if (result.status !== 0) {
		if (result.stderr) console.error(result.stderr);
		throw Error(bin + ' exited with ' + (result.status ?? result.signal));
	}
	return result.stdout?.trim();
}
const npm = (...args) => run('npm', ['run', ...args]);
assert(
	existsSync('node_modules/.bin/prettier') && existsSync('vendor/bin/phpcs'),
	'Run npm ci and composer install before checking the plugin.',
);
for (const item of [composer, cli].filter(Boolean))
	assert(existsSync(item), 'Missing local tool ' + item);
for (const action of ['check', 'check:php']) {
	if (composer) run('php', [resolve(composer), action]);
	else run('composer', [action]);
}
run('node_modules/.bin/prettier', [
	'--check',
	'editor/**/*.{ts,tsx,css}',
	'tests/*.mjs',
	'tools/*.mjs',
	'build.mjs',
	'package.mjs',
]);
npm('test');
const generated = [
	'admin.js',
	'admin.css',
	'front.js',
	'classic-cta.js',
	'contact-select.js',
	'visibility-schema.js',
	'editor.js',
	'classic-recovery.js',
	'click-actions.js',
	'front.css',
	'editor.css',
	'lottie.js',
	...readdirSync('editor').filter((name) => /^front-[a-z-]+\.css$/.test(name)),
].map((file) => join('assets', file));
const saved = generated.map((file) => readFileSync(file));
npm('package');
for (const [index, file] of generated.entries())
	assert(
		saved[index].equals(readFileSync(file)),
		'Stale asset. Rebuild ' + file + ' before committing.',
	);
run(process.execPath, ['tools/gettext.mjs', cli ? '--check' : '--catalog']);
run(process.execPath, ['tests/archive.mjs', ...(flags.widgets ? [resolve(flags.widgets)] : [])]);
if (fixtures) await matrix({ directory, fixtures, cli: resolve(cli), flags, release, env, run });
console.log('All requested checks passed.');
