/** Exercise optional third-party APIs using one new local installation per cache plugin. */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { parseArgs } from 'node:util';
import { command, configure, diagnosticSources, extract, localPort } from './wordpress-ci.mjs';

const { values } = parseArgs({
	options: {
		fixtures: { type: 'string' },
		plugins: { type: 'string' },
		providers: { type: 'string' },
		widgets: { type: 'string' },
		php: { type: 'string', default: 'php' },
		core: { type: 'string', default: 'wordpress' },
	},
});
assert(values.fixtures && values.plugins, 'Provide --fixtures=DIR and --plugins=DIR.');
assert(['wordpress', 'wp66'].includes(values.core), 'Use --core=wordpress or --core=wp66.');
const supported = [
	'wp-optimize',
	'litespeed-cache',
	'hummingbird-performance',
	'breeze',
	'w3-total-cache',
	'swift-performance-lite',
];
const providers = values.providers?.split(',') ?? supported;
const { name, version } = JSON.parse(readFileSync('package.json', 'utf8'));
const bundle = resolve(values.widgets ?? join('dist', name + '-' + version + '.zip'));
const fixture = resolve('tests/cache-providers.php');
const core = resolve(values.fixtures, values.core + '.zip');
const cli = resolve(values.fixtures, 'wp-cli.phar');
const sqlite = resolve(values.fixtures, 'sqlite.zip');
const php = values.php.includes('/') ? resolve(values.php) : values.php;

const archive = (slug) => resolve(values.plugins, slug + '.zip');
assert.equal(providers.length, new Set(providers).size, 'Specify each provider only once.');
for (const slug of providers) assert(supported.includes(slug), 'Unsupported provider ' + slug);
for (const file of [cli, bundle, fixture, core, sqlite, ...providers.map(archive)])
	assert(existsSync(file), 'Missing local file ' + file);

function run(executable, args, options) {
	const result = spawnSync(executable, args, {
		...options,
		stdio: 'pipe',
		encoding: 'utf8',
		timeout: 90000,
	});
	if (result.error) throw result.error;
	const output = result.stdout + '\n' + result.stderr;
	if (result.status !== 0)
		throw Error(
			output.match(/^Error: [^\n]{1,160}$/m)?.[0] || 'WP-CLI failed in the temporary site.',
		);
	return output;
}

for (const provider of providers) {
	const temp = mkdtempSync(join(tmpdir(), 'sowb-cache-'));
	try {
		console.log('Testing ' + provider + ' in a new local WordPress installation.');
		const root = extract(core, temp, 'wordpress');
		const url = 'http://127.0.0.1:' + (await localPort());
		const plugins = configure(root, sqlite, url);
		const env = { ...process.env, HOME: temp, TMPDIR: temp, SOWB_CACHE_FIXTURE: root };
		const { wp, install } = command({ cli, run, env }, php, root, url);
		install(randomBytes(32).toString('base64url'));
		extract(bundle, plugins, name);
		wp('plugin', 'activate', name);
		extract(archive(provider), plugins, provider);
		wp('plugin', 'activate', provider);
		if (provider === 'hummingbird-performance') wp('eval-file', fixture, provider, 'activate');
		for (const action of ['stylesheets', 'mode']) {
			const output = wp('eval-file', fixture, provider, action);
			const result = output.match(
				/^Success: Verified stylesheet events for [A-Za-z0-9.-]+ [A-Za-z0-9.-]+\.$/m,
			);
			assert(
				result?.[0].includes('for ' + provider + ' '),
				'Missing completion message from ' + provider,
			);
			if (action === 'mode') console.log(result[0]);
		}
		const debug = join(temp, 'wordpress.log');
		if (existsSync(debug))
			assert.deepEqual(diagnosticSources(readFileSync(debug, 'utf8'), process.cwd()), []);
	} finally {
		rmSync(temp, { recursive: true, force: true });
	}
}
