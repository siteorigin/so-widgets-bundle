/** Build disposable, offline WordPress installations strictly from local archives. */
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { spawn } from 'node:child_process';
import {
	mkdirSync,
	mkdtempSync,
	cpSync,
	existsSync,
	readFileSync,
	writeFileSync,
	rmSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { createServer } from 'node:net';
import { setTimeout as delay } from 'node:timers/promises';
import { unzipSync } from 'fflate';

export function extract(archive, to, expected) {
	const files = unzipSync(readFileSync(archive));
	for (const [name, bytes] of Object.entries(files)) {
		assert(
			name.startsWith(expected + '/') &&
				!name.includes('\\') &&
				!name.includes(':') &&
				!name.split('/').some((segment) => segment === '.' || segment === '..'),
			'Unexpected path in ' + archive,
		);
		if (name.endsWith('/')) continue;
		const output = join(to, name);
		mkdirSync(dirname(output), { recursive: true });
		writeFileSync(output, bytes, { flag: 'wx' });
	}
	return join(to, expected);
}

export async function localPort() {
	const server = createServer();
	server.listen(0, '127.0.0.1');
	await once(server, 'listening');
	const { port } = server.address();
	server.close();
	await once(server, 'close');
	return port;
}
export function configure(root, sqlite, url) {
	const content = join(root, 'wp-content');
	const plugins = join(content, 'plugins');
	const driver = extract(sqlite, plugins, 'sqlite-database-integration');
	const dropin = readFileSync(join(driver, 'db.copy'), 'utf8')
		.replaceAll(
			'{SQLITE_IMPLEMENTATION_FOLDER_PATH}',
			driver.replaceAll('\\', '\\\\').replaceAll("'", "\\'"),
		)
		.replaceAll('{SQLITE_PLUGIN}', 'sqlite-database-integration/load.php');
	writeFileSync(join(content, 'db.php'), dropin);
	const database = join(dirname(root), 'sqlite');
	mkdirSync(database, { recursive: true });
	mkdirSync(join(content, 'mu-plugins'), { recursive: true });
	writeFileSync(
		join(content, 'mu-plugins', 'local-transport.php'),
		[
			'<?php',
			"defined( 'ABSPATH' ) || exit;",
			"add_filter( 'pre_http_request', static function () { return new WP_Error( 'offline', 'External requests are disabled.' ); }, PHP_INT_MAX );",
			"add_filter( 'pre_wp_mail', '__return_true', 1 );",
		].join('\n'),
	);
	const values = {
		DB_NAME: 'local',
		DB_USER: 'local',
		DB_PASSWORD: '',
		DB_HOST: '127.0.0.1:0',
		DB_COLLATE: '',
		DB_CHARSET: 'utf8mb4',
		DB_DIR: database,
		DB_FILE: 'wordpress.sqlite',
		WP_HOME: url,
		WP_SITEURL: url,
		WP_ENVIRONMENT_TYPE: 'local',
		WP_HTTP_BLOCK_EXTERNAL: true,
		DISALLOW_FILE_EDIT: true,
		DISABLE_WP_CRON: true,
		AUTOMATIC_UPDATER_DISABLED: true,
		WP_DEBUG: true,
		WP_DEBUG_LOG: join(dirname(root), 'wordpress.log'),
		WP_DEBUG_DISPLAY: false,
	};
	for (const name of ['AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE'])
		for (const suffix of ['KEY', 'SALT'])
			values[name + '_' + suffix] = randomBytes(48).toString('hex');
	const literal = (v) =>
		typeof v === 'string'
			? "'" + v.replaceAll('\\', '\\\\').replaceAll("'", "\\'") + "'"
			: String(v);
	writeFileSync(
		join(root, 'wp-config.php'),
		[
			'<?php',
			...Object.entries(values).map(
				([name, value]) => "define( '" + name + "', " + literal(value) + ' );',
			),
			"$table_prefix = 'sowb_';",
			"defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );",
			"require_once ABSPATH . 'wp-settings.php';",
		].join('\n'),
		{ mode: 0o600 },
	);
	return plugins;
}

export function command({ cli, run, env }, php, root, url) {
	const home = dirname(root);
	const config = join(home, 'cli.yml');
	writeFileSync(config, '---\n');
	const local = {
		...env,
		WP_CLI_CONFIG_PATH: config,
		WP_CLI_CACHE_DIR: join(home, 'cli-cache'),
		WP_CLI_PACKAGES_DIR: join(home, 'cli-packages'),
	};
	const args = [
		'-d',
		'memory_limit=512M',
		cli,
		'--path=' + root,
		'--url=' + url,
		'--skip-packages',
		'--no-color',
	];
	if (process.getuid?.() === 0) args.push('--allow-root');
	const wp = (...parts) =>
		run(php, [...args, ...parts, '--user=builder'], { env: local, cwd: root });
	const install = (secret) =>
		run(
			php,
			[
				...args,
				'core',
				'install',
				'--title=Local fixture',
				'--admin_user=builder',
				'--admin_email=offline@example.invalid',
				'--skip-email',
				'--prompt=admin_password',
			],
			{
				env: local,
				cwd: root,
				stdio: 'pipe',
				input: secret + '\n',
			},
		);
	return { wp, install, local };
}

/** Check packaged files and unpackaged test fixtures. Omit log values and site paths. */
export function diagnosticSources(log, directory) {
	const fixture = join(directory, 'tests').replaceAll('\\', '/') + '/';
	const issues = [];
	for (const line of log.split('\n')) {
		const fatal = /PHP (?:Fatal|Parse) error:/.test(line);
		if (!fatal && !/(?:Warning|Notice|Deprecated):/.test(line)) continue;
		const file = line.replaceAll('\\', '/');
		const relative =
			file.split('/plugins/so-widgets-bundle/').at(1) || file.split(fixture).at(1);
		if (relative !== undefined) {
			issues.push(relative.match(/^[\w./-]+\.php(?: on line \d+)?/)?.[0] || 'Widgets Bundle');
		} else if (fatal) {
			issues.push('core');
		}
	}
	return issues;
}

const sets = {
	standalone: [],
	panels: ['panels'],
	premium: ['premium'],
	both: ['panels', 'premium'],
};
export async function matrix(context) {
	const { directory, fixtures, flags, env, release, run } = context;
	const artifacts = {
		widgets: release,
		panels: flags.panels && resolve(flags.panels),
		premium: flags.premium && resolve(flags.premium),
	};
	const names = {
		widgets: 'so-widgets-bundle',
		panels: 'siteorigin-panels',
		premium: 'siteorigin-premium',
	};
	const selected = flags.profiles
		? flags.profiles.split(',')
		: Object.keys(sets).filter((key) => sets[key].every((id) => artifacts[id]));
	const sqlite = join(fixtures, 'sqlite.zip');
	const cores = new Map();
	for (const name of (flags.cores ?? 'wp66,wordpress').split(',')) {
		assert(['wp66', 'wordpress'].includes(name), 'Unknown core fixture ' + name);
		assert(!cores.has(name), 'Duplicate core fixture ' + name);
		cores.set(name, join(fixtures, name + '.zip'));
	}
	for (const key of selected) {
		assert(Object.hasOwn(sets, key), 'Unknown profile ' + key);
		for (const id of sets[key]) assert(artifacts[id], 'Supply --' + id + '=ZIP for ' + key);
	}
	for (const file of [sqlite, ...cores.values(), ...Object.values(artifacts).filter(Boolean)])
		assert(existsSync(file), 'Missing local archive ' + file);
	const temp = mkdtempSync(join(tmpdir(), 'sowb-wp-'));
	let complete = 0;
	try {
		for (const executable of flags.php || ['php']) {
			const php = executable.includes('/') ? resolve(executable) : executable;
			const version = Number(
				run(
					php,
					['-r', 'if(!extension_loaded("pdo_sqlite")) exit(1); echo PHP_VERSION_ID;'],
					{ stdio: 'pipe' },
				),
			);
			for (const [name, core] of cores) {
				const min = name === 'wp66' ? 70224 : 70400;
				if (version < min) continue;
				const wordpress = extract(
					core,
					join(temp, 'core-' + version + '-' + name),
					'wordpress',
				);
				for (const key of selected) {
					const sandbox = mkdtempSync(join(temp, 'profile-'));
					const root = join(sandbox, 'site');
					cpSync(wordpress, root, { recursive: true });
					const url = 'http://127.0.0.1:' + (await localPort());
					const plugins = configure(root, sqlite, url);
					const { wp, install, local } = command(context, php, root, url);
					const secret = randomBytes(32).toString('base64url');
					console.log(
						'Testing ' +
							(name === 'wp66' ? 'WordPress 6.6' : 'WordPress') +
							' on PHP ' +
							version +
							' with ' +
							key,
					);
					install(secret);
					const modules = ['widgets', ...sets[key]];
					for (const id of modules) extract(artifacts[id], plugins, names[id]);
					wp('plugin', 'activate', ...modules.map((id) => names[id]));
					const hasOwner =
						key === 'standalone'
							? 'if ( realpath( SITEORIGIN_INSTALLER_DIR ) !== realpath( SOW_BUNDLE_DIR . "src/Installer" ) ) WP_CLI::error( "Unexpected installer owner" );'
							: '';
					wp(
						'--context=admin',
						'eval',
						[
							'global $wp_version;',
							'if( ! defined("FQDB") || realpath( FQDB ) !== realpath( DB_DIR . "/" . DB_FILE ) ) WP_CLI::error("SQLite was not isolated.");',
							'if(!class_exists("SiteOrigin_Installer") || !has_action("wp_ajax_so_installer_status")) WP_CLI::error("Missing Installer.");',
							hasOwner,
							'$bundle = SiteOrigin_Widgets_Bundle::single();',
							'foreach(array_keys(SiteOrigin\\Widgets\\Catalog::all()) as $name) $bundle->activate_widget($name);',
							'WP_CLI::success("WordPress ".$wp_version." using the packaged Widgets Bundle.");',
						].join('\n'),
					);
					const test = join(plugins, 'sowb-ci', 'tests');
					cpSync(join(directory, 'tests'), test, { recursive: true });
					cpSync(
						join(directory, 'schema', 'button.json'),
						join(dirname(test), 'schema', 'button.json'),
					);
					if (key === selected[0])
						wp('eval-file', join(test, 'archive-readers.php'), artifacts.widgets);
					const session = randomBytes(8).toString('hex');
					const toggle = (phase) =>
						wp(
							'--context=admin',
							'eval-file',
							join(test, 'sidebar-toggles.php'),
							phase,
							session,
						);
					try {
						for (const phase of [
							'seed',
							'disable',
							'swap',
							'api',
							'enable',
							'verify',
							'move',
						])
							toggle(phase);
					} finally {
						toggle('cleanup');
					}
					for (const mode of ['alone', 'before', 'after'])
						wp('eval-file', join(directory, 'tests/markdown.php'), mode);
					for (const suite of [
						'rollback',
						'copies',
						'styles',
						'style-variables',
						'contact-options',
						'contact-services',
						'cache-services',
						'fonts',
						'css-mode',
						'wordpress',
						'labels',
						'template-filters',
						'history',
						'extensions',
						'media',
						'media-batch',
					])
						wp('eval-file', join(test, suite + '.php'));
					rmSync(dirname(test), { force: true, recursive: true });
					if (flags.browser)
						await browser({
							directory,
							php,
							root,
							local,
							secret,
							url,
							cli: context.cli,
						});
					if (key === 'standalone') {
						wp(
							'core',
							'multisite-convert',
							'--title=Local Network',
							'--base=/',
							'--skip-config',
						);
						const path = join(root, 'wp-config.php');
						const constants = [
							'<?php',
							"define( 'WP_ALLOW_MULTISITE', true );",
							"define( 'MULTISITE', true );",
							"define( 'SUBDOMAIN_INSTALL', false );",
							"define( 'DOMAIN_CURRENT_SITE', '" + new URL(url).host + "' );",
							"define( 'PATH_CURRENT_SITE', '/' );",
							"define( 'SITE_ID_CURRENT_SITE', 1 );",
							"define( 'BLOG_ID_CURRENT_SITE', 1 );",
						];
						writeFileSync(
							path,
							readFileSync(path, 'utf8').replace(/^<\?php/, constants.join('\n')),
						);
						wp('eval', 'if (!is_multisite()) WP_CLI::error("Expected multisite.");');
						wp('eval-file', join(directory, 'tests/fonts.php'));
						wp('eval-file', join(directory, 'tests/css-mode.php'), 'network');
						wp('eval-file', join(directory, 'tests/document-network.php'));
						wp('eval-file', join(directory, 'tests/registration-network.php'));
						const loader = join(directory, 'tests/registration-loader.php');
						const mu = join(root, 'wp-content', 'mu-plugins', 'sowb-registration.php');
						wp('eval-file', loader, 'create');
						try {
							cpSync(join(directory, 'tests/fixtures/network-mu.php'), mu, {
								force: false,
								errorOnExist: true,
							});
							try {
								for (const phase of ['check', 'hold', 'late'])
									wp('eval-file', loader, phase);
							} finally {
								rmSync(mu);
							}
						} finally {
							wp('eval-file', loader, 'remove');
						}
					}
					const log = join(sandbox, 'wordpress.log');
					if (existsSync(log)) {
						const issues = diagnosticSources(readFileSync(log, 'utf8'), directory);
						assert.equal(
							issues.length,
							0,
							'WordPress log contains ' +
								issues.length +
								' relevant errors at ' +
								issues.slice(0, 4).join(', '),
						);
					}
					complete++;
					rmSync(sandbox, { recursive: true, force: true });
				}
				rmSync(dirname(wordpress), { recursive: true, force: true });
			}
		}
		assert(complete > 0, 'No PHP runtime meets the minimum for these WordPress fixtures.');
		console.log(complete + ' isolated WordPress installations passed.');
	} finally {
		rmSync(temp, { recursive: true, force: true });
	}
}
async function browser({ directory, php, root, local, secret, url, cli }) {
	const { host } = new URL(url);
	const server = spawn(
		php,
		[
			'-d',
			'memory_limit=512M',
			'-d',
			'upload_max_filesize=15M',
			'-d',
			'post_max_size=20M',
			'-S',
			host,
			'-t',
			root,
			join(directory, 'tests/fixtures/ci-router.php'),
		],
		{
			cwd: root,
			env: local,
			stdio: 'ignore',
		},
	);
	const stop = () => {
		if (server.exitCode === null && server.signalCode === null) server.kill('SIGTERM');
	};
	process.once('exit', stop);
	try {
		await once(server, 'spawn');
		let online = false;
		for (let i = 0; i < 40 && server.exitCode === null; i++) {
			const response = await fetch(url + '/wp-login.php', {
				redirect: 'manual',
				signal: AbortSignal.timeout(6000),
			}).catch(() => null);
			await response?.body?.cancel();
			if (response?.ok) {
				online = true;
				break;
			}
			await delay(125);
		}
		assert(online, 'WordPress did not respond on the allocated loopback address.');
		const test = spawn(process.execPath, ['tests/browser.mjs'], {
			cwd: directory,
			stdio: 'inherit',
			env: {
				...local,
				SOWB_TEST_USER: 'builder',
				SOWB_TEST_PASS: secret,
				SOWB_TEST_PATH: root,
				SOWB_TEST_URL: url,
				SOWB_TEST_WP_CLI: cli,
				SOWB_TEST_PHP: php,
				SOWB_TEST_TOGGLE: '1',
				SOWB_TEST_LEGACY: '',
				SOWB_TEST_SCREEN: '',
			},
		});
		const [code] = await once(test, 'exit');
		assert.equal(code, 0, 'WordPress browser suite failed.');
	} finally {
		process.removeListener('exit', stop);
		if (server.exitCode === null && server.signalCode === null) {
			const exited = once(server, 'exit');
			stop();
			await exited;
		}
	}
}
