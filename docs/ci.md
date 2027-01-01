# Reproducing the local test suite

Use Node 22.14 or later, a PHP CLI with mbstring and Composer. The WordPress suites also use PDO SQLite, a working WordPress image editor such as GD with PNG support, and the PHP extensions required by WordPress and WP-CLI. Use a current PHP executable for tooling even when the plugins target an earlier runtime.

## Install once

```sh
npm ci
composer install
npx playwright install chromium
```

Only browser checks require Chromium. Cache these dependencies before offline use. Set `COMPOSER_PHAR` or `WP_CLI_PHAR` to a trusted local archive to override the corresponding tool.

## Verify the release files

```sh
npm run ci
```

The local checks run PHP formatting and compatibility checks, Prettier, the Node test suite, TypeScript and a production build. They fail if a committed frontend or editor asset differs after rebuilding. Packaging creates a deterministic archive under `dist/`, checks the release headers, verifies file contents and licenses, and validates widget schemas, WPML configuration and editor messages against the translation catalog. Supplying WP-CLI also re-extracts the PHP and minified JavaScript messages and verifies the complete catalog.

To compare the freshly built package byte for byte with a previously staged archive, add `-- --widgets=/path/to/staged.zip`. Keep the staged archive outside `dist/`.

## Reproducing ZIP timestamps

The builder removes indentation and spaces outside strings in the 28 widget schema files. The archive test checks every JSON token in source order. Numeric options such as font weights can move if a tool parses and re-serializes a schema.

The installed changelog includes all releases since 1.60.0 and links to the [earlier entries](https://github.com/siteorigin/so-widgets-bundle/blob/1.77.1/changelog.txt). The repository retains the full history. The archive test checks the retained entries and URL, the 28 widget illustrations and the Bundle logo. All other unpacked files must match their source bytes. Run `npm run test:archive` to check these files and the 2 MiB dashboard upload limit. The test reserves 4 KiB for the multipart form because some hosts also limit the entire POST to 2 MiB.

The builder compares storage with zlib at level 9 and also tries three Zopfli iterations on non-font entries whose compressed size reaches 1 KiB. It keeps the shortest result. Both compressors emit standard DEFLATE. These dependencies run only during packaging, with no change to the WordPress runtime.

For a tagged release, set `SOURCE_DATE_EPOCH` to the release commit time before packaging. Keep the same value when checking the staged ZIP. For example, in a clean checkout at that commit, run `export SOURCE_DATE_EPOCH="$(git log -1 --format=%ct)"` before `npm run package`. Use a distinct timestamp for each different release. ZIP records have two-second precision.

Local builds without that variable derive a stable timestamp from the shipped paths and bytes. The file dates in these development archives are synthetic. With the same build tools the same source produces identical bytes across time zones. Keep the Node version and its bundled zlib version fixed when reproducing archives. The pinned `@zip.js/zip.js` writer records each file’s size, CRC and UTC calendar fields directly in both headers. This avoids a 16-byte data descriptor per entry. `fflate` independently verifies the file order and contents after each build. The WordPress fixture checks the bytes of every installed file through core’s PclZip reader and PHP’s ZipArchive extension when available.

Test an in-place upgrade and a rollback under an active PHP process if the installer preserves file dates. Reusing a single timestamp for different builds left the old PHP class in OPcache in our local test. Even when file dates changed, the first request after each replacement could still run the previous code until PHP checked the files again. Refresh OPcache in the serving PHP workers before reopening traffic. On a managed host, use the host’s deployment or cache controls. A separate PHP command running in a terminal may use a different cache. Verify both the upgrade and the rollback over HTTP.

## Test a dashboard replacement

On staging, start with Widgets Bundle 1.77.1 active and its SiteOrigin Installer notice visible. Publish a Button block with a recognizable label and link. Record the saved `post_content` and open the page while signed out. Disable Page Builder and Premium for this check. In the browser’s Network panel disable the HTTP cache. Upload the 2.0 ZIP through Plugins, choose to replace the installed plugin and keep recording until the confirmation screen finishes loading.

The first response can still reference the outgoing Installer. Check that `base/inc/installer/css/menu-icon.css`, `css/notices.css` and `js/notices.js` under that same folder return the expected styles and script directly. A redirect to an HTML page is a failure even when the final status is 200. Dismiss the notice and open the Plugins page again. The new dashboard should remember that choice and make no further requests under `base/inc/installer/`.

Confirm the active plugin version and compare the installed files against the ZIP. Check the Button again while signed out and compare the saved post bytes. Repeat those checks after replacing the plugin with the original 1.77.1 archive through the dashboard. Keep recording network requests during the downgrade too. Allow enough upload space for **both** archives. Our staging server accepted the 2.0 candidate under a 2 MiB upload limit. The 1.77.1 ZIP in our fixture was 5,075,738 bytes, so we used 8 MiB for the rollback upload.

Where the host supports both archive readers, repeat the exercise on a disposable installation with the WordPress `unzip_file_use_ziparchive` filter returning `false`. This checks PclZip extraction.

## Exercise an isolated installation

Supply a directory of trusted local test fixtures. Nothing is downloaded by this command.

| File | Expected contents |
| --- | --- |
| `wp66.zip` | WordPress 6.6 with its bundled themes in a `wordpress/` directory |
| `wordpress.zip` | The current WordPress test version in a `wordpress/` directory |
| `sqlite.zip` | SQLite Database Integration with `sqlite-database-integration/db.copy` |
| `wp-cli.phar` | WP-CLI including its internationalization commands |
| `composer.phar` | Composer for the host PHP runtime |

```sh
npm run ci -- --fixtures=/path/to/downloads
npm run ci -- --fixtures=/path/to/downloads --browser
npm run ci -- --fixtures=/path/to/downloads \
  --panels=/path/to/siteorigin-panels-3.0.0.zip \
  --premium=/path/to/siteorigin-premium.2.0.0.zip \
  --browser
```

Each profile receives a fresh installation of the packaged Widgets Bundle and a disposable SQLite database outside the document root. The runner checks database isolation and the shared installer, activates every widget, and runs the Markdown, saved-copy, rollback, stylesheet, public style, contact choice, font, WordPress, label formatting, template filters, history, extension and image tests. After the standalone profile completes, WP-CLI converts that temporary site to multisite and checks the effective network and local preferences. WordPress HTTP requests and mail delivery are intercepted locally. The optional browser pass starts PHP on a random loopback port with a random test administrator password. Chromium exercises both block generations, saves and reopens edits, follows frontend interactions, performs conversions, checks saved copies, previews rollback and checks deactivation. The runner removes the temporary sites when it finishes.

With no companion ZIPs the runner checks only the standalone plugin. Adding a companion checks both standalone and combined operation. Supplying both companions selects four profiles per WordPress version. To run a subset specify `--profiles=standalone`, `--profiles=panels,premium`, or `--profiles=both`. Every selected companion must have a supplied ZIP.

The default matrix uses both `wp66.zip` and `wordpress.zip`. To repeat a particular profile, pass the fixture name without the file extension, for example `--cores=wordpress --profiles=panels`. The runner still creates a clean installation and uses the original time limits. Keep the logs of the first run and any repeats separate. A navigation failure reports the response status, elapsed milliseconds and counts of pending resource types, without query strings or request bodies.

The optional repeatable `--php=/path/to/php` selects one or more executables for the WordPress suites. PHP 7.2.24 is the minimum for the 6.6 fixture. The newer fixture uses PHP 7.4 or later. Use a WP-CLI archive compatible with the chosen PHP runtime. The suite reports the core version and PHP version ID for each installation.

The browser run also makes anonymous REST requests from a separate local client. It checks a Group containing a native paragraph, an Editor and a Button with the same conditional text. Each article is fetched individually and in a collection, covering an automatic summary, a partially restricted manual excerpt and a fully restricted excerpt. The fixture removes its temporary posts on completion.

The isolated runner exercises [classic sidebar positions](compatibility.md#restoring-classic-sidebar-positions) in separate WordPress requests. `tests/sidebar-toggles.php` starts without saved activation preferences, submits the Widgets Bundle settings, opens the WordPress Widgets REST collection and switches types through the public activation API. It checks both sidebars, Inactive Widgets and an explicit move before restoring the original options. Run these phases together through the isolated runner.

## Run an individual check

Use `composer format` to apply WordPress formatting, `composer check` and `composer check:php` to verify it. Use `npm test`, `npm run check`, `npm run package`, `npm run test:archive` and `npm run check:pot` independently. Regenerate the catalog with `npm run pot` after a production build.

For an existing disposable loopback test installation, run a PHP suite in a fresh process such as `wp eval-file /path/to/tests/styles.php --user=builder`. The direct browser and third-party plugin checks can change temporary posts, site options and plugin activation. Use the [compatibility guide](compatibility.md) for those profiles.

`node tools/css-names.mjs` checks the bundled CSS color names against the local Chromium canvas. Run `node tools/css-names.mjs --write` to rebuild the data with the pinned browser. Both commands run offline.

## Optional WordPress Importer check

Use a disposable single site with `WP_ENVIRONMENT_TYPE` set to `local`, `WP_HTTP_BLOCK_EXTERNAL` enabled and a `127.0.0.1` home URL. Activate WordPress Importer 0.9.7 and the Bundle. Run once with the Bundle alone and again with Page Builder 3 to exercise the combined importer.

```sh
wp --user=builder --exec='defined("WP_LOAD_IMPORTERS") || define("WP_LOAD_IMPORTERS", true);' eval-file /path/to/tests/wordpress-importer.php
wp --user=builder --exec='defined("WP_LOAD_IMPORTERS") || define("WP_LOAD_IMPORTERS", true); define("DISALLOW_UNFILTERED_HTML", true);' eval-file /path/to/tests/wordpress-importer.php
```

The second command keeps the administrator’s import permission and applies WordPress HTML filtering for that process. The fixture uses a local WordPress image in place of a network download. The actual importer reads a sequence of WXR files. Checks cover occupied and retained IDs, late attachments, reused pages and files, manual edits, skipped media, account changes and withdrawn permissions. A site move with URL rewriting enabled includes native images on both sides of an Image widget and an article edited during the import. Other fixtures inspect the first saved copy and the finished page for public, role-based and login-dependent visibility rules. Select Content tests cover public posts and pages imported before and after their referring widgets, reused records, all 17 built-in Link fields and permissions withdrawn just before the update. Post selector cases verify the requested order and exclusions on six named and generic widget blocks with changed and retained post IDs. Withdrawing access to an unchanged ID prevents a partial update to that list. The runner cleans up its posts and media. The importer itself flushes WordPress caches.

## Optional cache integrations

Use `npm run test:caches -- --fixtures=/path/to/downloads --plugins=/path/to/cache-plugins` after building the ZIP. The [cache integration guide](compatibility.md#testing-cache-plugins) lists the six optional archives and explains how to run one provider. Each profile uses a separate installation and submits the Classic style change in its own request. W3 Total Cache coalesces multiple site-wide purges in one request.

## Multisite review checks

The network checks include simulated importer events with identical IDs on two sites, nested imports, conflicting mappings and changes in attachment permissions during a save.

The standalone profile converts its temporary site to multisite and runs `tests/document-network.php`. For a separate run use `wp eval-file tests/document-network.php --user=builder` as a super administrator on an isolated loopback network. The suite creates a temporary administrator, a subsite and identical draft IDs on both sites. It checks snapshot ownership, widget reads and updates, nested saves, permission and lock changes, revision hooks, late site and account switches, raw storage and cold WordPress caches, then removes the fixtures. During the check, the primary site's block widget option is replaced temporarily. Use a disposable database.

Run `wp eval-file tests/registration-network.php --user=builder` on the same kind of disposable network to check widget availability. The first checks use `wp_insert_site()` for a public site and a private site. They observe the switches before the new tables exist, then verify consent on the initialized sites and their parent. Both temporary sites are removed. The test then creates a site through `wpmu_create_blog()`, changes both sites’ active widget lists more than once and temporarily replaces the primary site's Editor settings and date format. It verifies all 28 built-in registrations, individual sidebar forms, the block inserter, WordPress Abilities, image sizes, active and inactive block rendering, and the original widget object after a nested return. The runner includes both network suites on each standalone WordPress version.

The final network check uses a temporary must-use plugin and separate WP-CLI processes. It switches to a subsite with a historical activation key and a provider filter at six registration stages. It repeats the test with one switch held across startup, then with a switch after widget registration but before the delayed image hooks. The runner compares the original site’s options, removes the test plugin and deletes its temporary site.

Early stylesheet invalidations are also checked during the must-use plugin run. It simulates two changes on the subsite, then verifies only one cleanup there. The held-switch cases also request a main-site cleanup and verify that each site receives its own event in request order.

## Media Library query checks

Run `wp eval-file /path/to/tests/media-batch.php --user=builder` on an isolated loopback installation. The test creates and removes twelve attachment rows with synthetic metadata. The separate `tests/media.php` suite uploads a real image and verifies generated sizes, shared file ownership and visibility changes.

The batch test reports cold and warm counts for SQL reads of posts, post metadata and upload ownership. A cold run removes only the test attachments from the WordPress object cache. These figures exclude WordPress startup and unrelated SQL. With the twelve-image fixture, ordinary block content, sidebar blocks, Image Grid, Simple Masonry and Slider use two cold reads and zero warm reads. Saving, preparing an older copy and projecting HTML for SEO each need one additional ownership query per operation. This fresh check allows the next operation to see metadata or visibility changes. Large galleries can require several bounded batches. The fixture checks image URLs, responsive candidates, alt text, dimensions and copy bytes. It also verifies that text-only content, examples in code blocks and URLs with no attachment IDs cause no media preloading.

## Focused browser checks

The catalogue check opens the Widgets Bundle screen, verifies all 28 illustrations, changes the view and checks the available controls down to 320px. It saves and restores a selection after a filter hides the last matching widget. The browser fixture also checks the full and compact views with axe.

Use a disposable English WordPress installation with all 28 widgets enabled. For the Site Editor, activate a block theme. Set `SOWB_TEST_URL` to the loopback origin, `SOWB_TEST_PATH` to the WordPress root and `SOWB_TEST_USER` to a test administrator. Supply the temporary password through the local `SOWB_TEST_PASS` environment variable. WP-CLI runs through `wp` or the executable in `SOWB_TEST_WP`.

```sh
SOWB_TEST_CATALOGUE=1 npm run test:browser
SOWB_TEST_RESIZE=1 SOWB_TEST_BROWSER=webkit npm run test:browser
SOWB_TEST_TYPOGRAPHY=1 npm run test:browser
SOWB_TEST_CHOICES=1 npm run test:browser
SOWB_TEST_CONTRIBUTOR=1 npm run test:browser
SOWB_TEST_CANVAS=1 SOWB_TEST_BROWSER=webkit npm run test:browser
SOWB_TEST_PRESS=1 SOWB_TEST_BROWSER=chromium npm run test:browser
SOWB_TEST_DETACH=1 SOWB_TEST_BROWSER=chromium npm run test:browser
SOWB_TEST_SHORTCUTS=1 SOWB_TEST_BROWSER=firefox npm run test:browser
SOWB_TEST_COPIES=1 npm run test:browser
SOWB_TEST_GALLERY=1 npm run test:browser
SOWB_TEST_VIDEO_FORMAT=1 npm run test:browser
SOWB_TEST_RICH_TOOLS=1 npm run test:browser
npm run test:site-editor
```

The resize check visits the public page with both CSS modes. It crosses the custom mobile and tablet boundaries and the 781px to 780px slide boundary, which can change a media query without changing a fixed-width slide's width. It verifies slide heights, portrait crops, paragraph positions, carousel paging and uncaught browser errors. Cleanup restores the previous mode.

The Video format check needs Unwind with Button, Image and Video Player active. It edits a neighboring paragraph, saves and reopens the post. A separate signed-out WP-CLI request skips all three SiteOrigin plugins and checks both links and the local player in the theme output. The check removes its temporary post.

The gallery check opens an Editor block that mixes private and public photos, a linked caption, and a table and list with optional HTML tags. On a disposable test site, add `SOWB_TEST_TOGGLE=1` to disable the bundle briefly, read the guest page and reactivate it. The test checks that no private image is present, the public image and caption remain, and the source reopens without validation errors.

The typography check tests a 635px breakpoint immediately above the cutoff and at the cutoff. It reads actual column counts for Features and Testimonials, checks Author Box and Headline text alignment and saves an edit from the block preview. Cleanup restores the widget settings.

The rich text check delays a local stylesheet and switches to HTML during startup. It then simulates a one-time error in a WordPress editor hook, edits the HTML and retries Visual. The check also verifies media insertion targets and Quicktags.

The Site Editor check saves and reopens a template part with nine widgets and two paragraphs. It opens that part in a disposable template and tries Detach first with an unsaved draft status and then with the original published status. Only the latter should detach. The check removes both the template and the part.

The contributor check creates a temporary contributor and a draft on a single-site installation. It saves changes to two image descriptions, reopens the draft and checks the original media IDs and Editor text. It also checks that providing `wp.media` independently does not enable single, multiple or rich text media pickers without upload permission. Cleanup removes that draft and account. WordPress 6.6 requests its settings and active theme’s global styles even in a plain editor without plugins. The test accepts 403 responses only on those specific GET requests by the contributor.

The canvas check selects a linked widget by pointer and focuses its edit button. It exercises clipboard events in the frame, the configured block shortcuts and activation with Enter. It then selects a placeholder and an adjacent paragraph and checks that repeated keys on the placeholder preserve both blocks. These checks use a disposable draft and an in-memory clipboard. The separate press test saves an empty widget among other blocks and reopens it at 390 and 680 pixels. It verifies that the first tap or mouse click opens the widget editor and leaves the document unchanged.

The choices check covers keyboard selection, filtering a multiple select, changing a partial order and editing two kinds of date ranges. It also checks a direct Posts field restricted to pages and its behavior when permitted post types are unavailable. It checks form submission and preserves hidden choices and adjacent data. The shortcuts check covers undo and redo inside a widget. Run each focused scenario separately. Set `SOWB_TEST_BROWSER` to an installed Playwright browser such as `chromium` (the default), `firefox` or `webkit`.

Set `SOWB_TEST_COPIES=1` for a focused browser check of the saved-copy review, preparation and restore workflows. It uses the normal disposable fixtures. The default timeout for the main editor page is 15 seconds. On an unusually busy host, `SOWB_TEST_NAVIGATION_TIMEOUT=45000` changes only navigation waits to 45 seconds. An explicit override or a failed restore logs response status, elapsed time and whether the document still matches the original. Element and interaction timeouts remain unchanged. Record any override next to the results.
