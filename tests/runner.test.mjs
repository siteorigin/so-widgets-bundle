import assert from 'node:assert/strict';
import { test } from 'node:test';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { diagnosticSources, matrix } from '../tools/wordpress-ci.mjs';

test('the WordPress log check reports package and fixture locations without request data', () => {
	const lines = [
		'PHP Warning: Example in /checkout/tests/portable-media.php on line 131',
		'PHP Notice: Example in /web/wp-content/plugins/other-plugin/file.php',
		'PHP Deprecated: Example in /web/wp-content/plugins/so-widgets-bundle/src/Test.php on line 3',
		'PHP Parse error: Example in /checkout/tests/fixtures/nested.php',
		'PHP Fatal error: Example in /site-config.php',
		'PHP Warning: Example in /checkout/tests-old/setup.php',
	];
	assert.deepEqual(diagnosticSources(lines.join('\n'), '/checkout'), [
		'portable-media.php on line 131',
		'src/Test.php on line 3',
		'fixtures/nested.php',
		'core',
	]);
});

test('selecting one core retains its minimum PHP version and excludes other archives', async () => {
	const fixtures = mkdtempSync(join(tmpdir(), 'sowb-cores-'));
	const release = join(fixtures, 'plugin.zip');
	const run = (cores, php) =>
		matrix({ fixtures, release, flags: { cores }, run: () => String(php) });
	try {
		for (const file of ['sqlite.zip', 'wordpress.zip', 'plugin.zip'])
			writeFileSync(join(fixtures, file), '');
		await assert.rejects(run('unknown', 70400), /Unknown core fixture/);
		await assert.rejects(run('wordpress,wordpress', 70400), /Duplicate core fixture/);
		await assert.rejects(run('wordpress', 70224), /No PHP runtime meets/);
		await assert.rejects(run(undefined, 70400), /Missing local archive.*wp66.zip/);
	} finally {
		rmSync(fixtures, { recursive: true, force: true });
	}
});
