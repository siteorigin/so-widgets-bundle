/** Boot a mixed upgrade through the normal plugin list and WP-CLI's early eval-file path. */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const wp = process.env.SOWB_TEST_WP || 'wp';
const user = process.env.SOWB_TEST_USER;
assert(user, 'Specify an administrator on a local clone using SOWB_TEST_USER.');
const flags = ['--user=' + user];
if (process.env.SOWB_TEST_PATH) flags.push('--path=' + process.env.SOWB_TEST_PATH);
const run = (...args) => execFileSync(wp, [...args, ...flags], { encoding: 'utf8' });
const site = new URL(run('option', 'get', 'home', '--skip-plugins', '--skip-themes').trim());
assert(['127.0.0.1', 'localhost', '[::1]'].includes(site.hostname), 'Use a local clone.');
const plugins = JSON.parse(
	run('plugin', 'list', '--skip-update-check', '--format=json', '--fields=name,status,version'),
);
for (const slug of ['siteorigin-panels', 'siteorigin-premium', 'so-widgets-bundle']) {
	const plugin = plugins.find(({ name }) => name === slug);
	assert.equal(plugin?.status, 'active', slug);
	console.log(slug, plugin.version);
}
console.log(run('eval-file', fileURLToPath(new URL('legacy-premium.php', import.meta.url))).trim());
