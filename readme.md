# SiteOrigin Widgets Bundle 2

Development branch. Validate on a staging copy with backups before testing on a site that matters. Do not publish development builds.

Run `composer install` to install the locked PHP tooling and prepare the private Markdown dependency. Install PHP's mbstring extension for the build. Use `composer format` to apply the shared WordPress formatting rules, `composer check` to check them without writing files and `composer check:php` to check first-party PHP compatibility.

Use Node 22.14 or later to run `npm ci`, `npm test` and `npm run package`. The archive in `dist/` contains the PHP runtime and compiled assets. The editor uses the React implementation bundled with WordPress. `npm run dev` rebuilds files during development.
Run `npm run schema:labels` after changing a widget schema. With WP-CLI installed, run `npm run build`, `npm run pot` and `npm run check:pot` to generate and verify the translation catalog. Set `WP_CLI_PHAR` to use a local CLI archive. [Compatibility tests](docs/compatibility.md) describe local language and provider tests. [History](docs/history.md) records the original behavior behind regression checks.
Run `npm run ci` for local quality checks, packaging and archive verification. Supply `-- --fixtures=/path/to/downloads --browser` for isolated WordPress and Chromium checks. See the [local test guide](docs/ci.md) for prerequisites, companion ZIP profiles and individual commands.

Review [saved copies for older blocks](docs/copies.md) before testing deactivation and [rollback preparation](docs/rollback.md) before downgrading the editor. Both tools support an explicit, reversible selection in Tools or WP-CLI.
