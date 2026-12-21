# Plugin compatibility

Use a staging copy when testing a migration. Each row distinguishes the behavior exercised on a local installation from behavior still awaiting an installation or service. The checks use disposable fixtures, never production visitor data. A successful run covers the stated cases, not every product configuration or future release.

## Search and translated pages

| Plugin | Scope | Evidence |
| --- | --- | --- |
| Yoast SEO 29.1 | Gutenberg content analysis, legacy and current block images in sitemaps, canonical URL and Open Graph title | A live observer received one copy of the updated paragraph. The provider's parser and published XML passed for seven documents including a mixed Layout with a stale widget copy. |
| Rank Math SEO 1.0.285 | Gutenberg content analysis, sitemap images, canonical URL and Open Graph title | Local setup used Skip Registration. A live `rank_math_content` observer received the edited text once. The image parser and final sitemap passed the same seven cases. |
| All in One SEO 5.0.7 | Public description and social title, canonical URL, image scanning and editor coexistence | The scheduled-scan field set and published XML passed six cases on SQLite and MariaDB. A local empty emoji dictionary replaced a CDN request, and the optional remote spell checker was disabled. |
| SEOPress 10.5.2 | Public description and social title, canonical URL and sitemap XML integration | The installed plugin produced the metadata. Both the image filter and published sitemap passed six cases including existing CDATA entries. |
| Polylang 3.9.3 | English, French and Arabic pages and linked target pages, page-aware autocomplete, language switch links, right-to-left text | Real plugin, REST round trips, browser content edits and public HTML. Fixtures set the language and translations using [Polylang functions](https://polylang.pro/documentation/support/developers/function-reference/). |
| WPML | Nested widget paths for Gutenberg, classic widgets and the shared legacy block. Language-restricted link lookup | Generated XML validates against the WPML 4.7.4 schema. It retains 150 block and 91 classic paths and adds three classic Button Grid paths. Filter tests cover language restoration after an exception. The commercial translation editor still needs a real installation. |

WordPress saves visible fallback HTML inside each widget block. Server-side analysis can also render an older self-closing block in a read-only preview scope. It ignores obsolete cached widget markup. It leaves other blocks in place, allowing Page Builder to handle its own layouts. The JavaScript API `window.SiteOriginWidgets.analysis(serializedDocument)` replaces resolved widgets with the latest matching portable preview. It leaves the editor document alone. A fresh preview emits the `siteorigin.widgets.analysisUpdated` action via `wp.hooks`.

The integration uses [Yoast's custom content analysis interface](https://developer.yoast.com/customization/yoast-seo/adding-custom-data-analysis/) and [Rank Math's analysis API](https://rankmath.com/kb/content-analysis-api/). A priority of 7 allows Page Builder's priority 5 filter to process layouts first.

Regenerate `wpml-config.xml` with `npm run translations`. Review the diff before committing. The generator separates text and links from purely visual settings, email recipients and service keys. Consult [WPML language configuration](https://wpml.org/documentation/support/language-configuration-files/), [Gutenberg field configuration](https://wpml.org/documentation/support/language-configuration-files/make-custom-gutenberg-blocks-translatable/) and the [language-switch action](https://wpml.org/wpml-hook/wpml_switch_language/) for the supported formats.

### Reproducing the provider checks

1. Prepare a disposable installation on localhost with a working WordPress CLI and a local administrator. Enable the bundle and one provider. The builder cases also need the Button widget. Enable Hero, Button, Accordion, Tabs and Contact Form on the WooCommerce and AMP sites. On the Polylang site, create English (`en`), French (`fr`) and Arabic (`ar`) languages.
2. Install dependencies and a browser with `npm ci`, `npm run build` and `npx playwright install chromium`.
3. Set `SOWB_TEST_URL`, `SOWB_TEST_USER`, `SOWB_TEST_PASS` and `SOWB_TEST_PATH` in the test environment. `SOWB_TEST_WP` optionally points to a CLI executable or local wrapper.
4. Choose `SOWB_TEST_PROVIDER` from `yoast`, `rankmath`, `aioseo`, `seopress`, `polylang`, `elementor`, `beaver`, `woo`, `amp` and `livemesh`, then run `npm run test:providers`. The Livemesh case requires its auto-activation setting for the full collection.

The SEO runs need post-name permalinks and the provider's page and image sitemaps enabled. Use a small installation so the test pages land on the first sitemap. Disable the optional AIOSEO spell checker in an offline environment.

The suite creates temporary published pages marked with a unique token. Builder runs edit a WordPress widget, publish the page and reopen it. SEO and language runs check repeated REST saves, preserved markup, current and legacy blocks, and public metadata. They then edit a translated or English paragraph in Chromium, save and verify the public response. The suite deletes its own marked pages when finished. Requests to external browser origins receive local stubs. Disable external requests from the local WordPress installation separately.

## Other integrations

| Area | Current coverage |
| --- | --- |
| SiteOrigin Page Builder and Premium | Companion editor embeds `SiteOriginWidgets.Fields`. The older Premium upgrade profile checks Post Carousel and Overlay templates, per-screen navigation, an explicit dot opt-out and a second page of Cards. Companion projects also test nested layouts, slider navigation and contact fields. |
| Block editor and Gutenberg | Native block registrations, legacy shared block, repeatable server saves, inspector edits, conversion to core blocks and readable fallback when the bundle is disabled. |
| WordPress classic widgets and third-party widgets | Public registration, folder discovery, form callbacks, templates, field sanitization and legacy field factories. Some external widgets use their own scripts or styles and need individual checks. |
| Livemesh SiteOrigin Widgets 3.9.2 | Verified registration, editor fields, templates and wrappers for 18 widget classes. Browser tests edit and reopen a Button, verify custom colors across two instances and compare Carousel gutters on three viewport widths. Vendor-defined link target quoting matches the released bundle. |
| WooCommerce 11.4.1 | Verified the [shop archive](https://developer.woocommerce.com/docs/theming/block-theme-development/shop-and-archive-page-theming/) on Ipsum and Vantage. Only the stock block template receives a missing description. The local suite temporarily selects its own shop page and restores the previous selection after testing. Use a disposable local storefront with Coming soon turned off. No checkout or transactions are exercised. |
| Elementor 4.4.3 | Verified the WordPress Widget bridge on an existing [container document](https://developers.elementor.com/docs/data-structure/general-structure/). Tests check the [control panel](https://developers.elementor.com/docs/scripts-styles/editor-scripts/) and [preview frame](https://developers.elementor.com/docs/scripts-styles/preview-scripts/), then publish and reopen the page. |
| Beaver Builder Lite 2.12.0.2 | Enable the [WordPress Widgets module](https://docs.wpbeaverbuilder.com/beaver-builder/layouts/modules/widgets/) on new installs before running this case. Tests open the [iframe editor](https://docs.wpbeaverbuilder.com/beaver-builder/developer/iframe-ui/), change a button, check that fields fit the sidebar, publish and reopen the page. |
| WPBakery | WordPress and Chromium exercise the `siteorigin_widget_vc` shortcode and a React [custom parameter](https://kb.wpbakery.com/devs/inner-api/vc_add_shortcode_param/), including edited and cancelled selections. The commercial editor and its live preview still need a staging installation. |
| Cache providers | Legacy stylesheet events bridge to LiteSpeed, Hummingbird, W3 Total Cache, WP Rocket and Breeze. No live cache service was flushed during development. |
| AMP 2.5.5 | Verified the regular and paired Reader URLs. On an [AMP request](https://amp-wp.org/reference/function/amp_is_request/), slides and panels appear in reading order. A link with the `noamphtml` relation opens the interactive contact form, including when AMP redirects mobile users. Hosted AMP scripts are outside this check. |
| Jetpack Photon | The Image widget lets WordPress generate attachment sizes and source sets. Hosted CDN delivery still needs a staging account. |
| [Really Simple CAPTCHA 2.5.1](https://wordpress.org/plugins/really-simple-captcha/) | `wp eval-file tests/captcha.php --user=administrator` runs on a local site with the plugin, GD and FreeType. It checks the public image, colors, dimensions, cleanup and absence of image generation during previews. An unavailable configured provider blocks delivery and displays an explanation. |
| Akismet and external services | The contact form supports the configured Akismet interface. Hosted CAPTCHA, map, email, media import and spam-classification services require staging accounts. Local tests use intercepted services. |
### Font choices and external requests

Version 2 retains the family and variant identifiers exposed by `siteorigin_widgets_fonts_google_webfonts()` in 1.77.1. Generate the data with `wp eval-file tools/font-catalog.php` on a clean reference installation. The packaged [metadata](https://developers.google.com/fonts/docs/developer_api) contains names and styles only. The six original web-safe families use local fallback stacks. An editor collects up to 64 matches from local data per search, including `siteorigin_widgets_font_families` choices. Search accepts both the stored identifier such as `Lato:700italic` and its label.

Fresh sites start with external Google Fonts off. Existing 0.x and 1.x installations keep their previous behavior, detected from `siteorigin_widget_bundle_version` even before the first version check. On upgrade, the version check adds `siteorigin_widgets_load_google_fonts` only when a local choice is absent. Deactivation, reinstalling and re-running a version check preserve any saved `'0'` or `'1'` preference. On multisite, setting the same option to `'0'` at the network level takes precedence without erasing the site's own value. A network permission by itself never opts in a fresh site. The editor and the settings page disclose when loading is disabled. A theme or add-on can use `siteorigin_widgets_can_load_google_fonts()` to check effective permission. Pass `true` as the default only for extensions with a separately configured provider.

The browser loads [selected weights and styles](https://developers.google.com/fonts/docs/getting_started) only when needed. Requests for multiple weights of one family are grouped until WordPress prints its stylesheet. Additional weights discovered in late sidebars are queued separately. [Google documents the request information received](https://developers.google.com/fonts/faq/privacy). Same-origin substitutes via `siteorigin_web_font_url` or `siteorigin_web_font_url_processed` continue to work when external requests are off. Existing `siteorigin_widgets_google_webfonts` and URL filters can suppress the provider, and `siteorigin_widget_get_custom_font_family` can supply locally hosted family stacks. Static copies never enqueue fonts. The setting has no effect on providers added separately by a theme or other plugin.

### Third-party styles

The `get_less_variables()` and `siteorigin_widgets_less_variables_{$id_base}` contracts remain available to PHP extensions. For Accordion, Tabs, Image, Image Grid, Map, Icon, Taxonomy, Video, Headline, Author Box, Features, Testimonials and Recent Posts, the renderer consumes compatible presentation overrides and validates them again for the target property. Custom headline, author, feature and testimonial breakpoints generate shared media rules as needed. The full block editor uses the same rules for its resizable preview. Existing menu items, links and consent are independent of styling. The `map_consent` variable describes an existing permission setting for styling. Changing it in a CSS filter cannot grant permission. Active image shapes resolve to the current plugin's own SVG URL.

Built-in widgets use static CSS, native properties and small instance rules. External widgets may still provide a local `styles/{name}.less` stylesheet. The compatibility reader handles scalar variables, nested selectors, parent pseudo-classes, media queries, numeric units, font stacks and simple equality guards. Each selector receives a widget-specific wrapper. The reader skips imports, JavaScript, resource URLs, arbitrary mixins and expressions. It has no disk cache and reads only the local style directory.

The old `base/inc/lessc.inc.php` and `base/inc/less-functions.php` entry points remain available for callers such as Premium Embed Blocker. The standalone compiler accepts complete stylesheets from PHP and keeps their top-level selectors. It can return compiled CSS from local plugin and active theme files. Its legacy file-output methods decline writes and callback registration never executes PHP from stylesheets.

An extension needing the full LESS language can ship a compiled stylesheet through its existing WordPress style handle, or add its own scoped CSS through `siteorigin_widgets_instance_css`. Check custom styles on staging. Editing and rendering an extension template still requires that extension to be active. New saves retain visible content inside each block.
## Rich text

The Gutenberg canvas uses the core RichText component. Visual fields inside a form use the site's installed [WordPress dynamic editor](https://developer.wordpress.org/reference/functions/wp_enqueue_editor/), including [initialization and removal](https://make.wordpress.org/core/2017/05/20/editor-api-changes-in-4-8/) when field groups open or close. The [tiny_mce_before_init filter](https://developer.wordpress.org/reference/hooks/tiny_mce_before_init/) can provide toolbar rows, formatting choices and visibility settings. External editor plugin scripts must be on an installed site or content host. Unsupported hosts, disabled rich editing and markup such as nested block comments use the source field. Original HTML is kept until a field actually changes.

The local browser trials covered the Gutenberg modal, classic widget sidebar, Vantage Customizer live preview and Page Builder's classic and Gutenberg editors. The Media Library check uses a temporary upload of the local WordPress logo. The tests remove it after completion.
### Classic editor exercise

On a disposable loopback site use an English installation of WordPress with Vantage, the classic widget screen, the default sidebar and the Editor widget enabled. The local trial used Vantage 1.20.33. Load `tests/fixtures/editor-toolbar.php` as a temporary mu-plugin on this site. Supply the same `SOWB_TEST_URL`, `SOWB_TEST_USER`, `SOWB_TEST_PASS` and WP-CLI configuration as the other browser tests and run `npm run test:classic`. It creates its own sidebar widget, uses a temporary toolbar option, checks the two editing modes and the Customizer preview, then removes its widget and option. Remove the fixture after testing. No browser tests or fixtures ship in the runtime ZIP.
## Markdown API

The public `SiteOrigin_Widget::parse_markdown()` method uses [Parsedown 1.8.0](https://github.com/erusev/parsedown/releases/tag/1.8.0) in [safe mode](https://packagist.org/packages/erusev/parsedown) and then WordPress post HTML filtering. Raw HTML typed into Markdown remains text. Existing source and visual HTML fields do not run through the Markdown parser. Plugins explicitly opt into Markdown by calling the API.

The Composer lock and the package step pin the source and MIT license. The build adds a private namespace to the parser. The running plugin includes only the scoped file when needed, never a global Composer autoloader. The upstream parser requires PHP 7.1 and multibyte string functions. A development checkout without its dependencies, PHP 7.0, or an unavailable string helper returns escaped paragraphs. The WordPress 6.6 and later test environments include the required features. Tests load the widget with no global parser and with another copy loaded on either side of the widget call.
## Lottie media

The player accepts earlier `text/plain` JSON attachments and current `application/json` media. When the player is active it uses [WordPress's allowed MIME filter](https://developer.wordpress.org/reference/hooks/upload_mimes/) and leaves [file type detection](https://developer.wordpress.org/reference/functions/wp_check_filetype_and_ext/) to core. For uploads enabled by the player, both the upload and sideload paths require a JSON animation up to 8 MB with layers, frame rate, frame range and dimensions. An independent JSON provider retains its existing policy. The player uses the light distribution without an expression interpreter and omits external font and segment loading.
## Gettext and editor translations

The plugin uses `so-widgets-bundle` in PHP and JavaScript. English source strings in the widget schemas are translated before third-party fields are added. This covers labels, descriptions, repeaters, option text and human-readable defaults. Widget data, enum keys, units and identifiers stay unchanged. WordPress language changes clear the schema cache.

1. After changing `schema/*.json`, run `npm run schema:labels`. The generated PHP contains literal gettext calls for extraction. The distribution check rejects an out-of-date generated file.
2. Run `npm run build` and `npm run pot` with WP-CLI available as `wp` or set `WP_CLI_PHAR` to a local CLI archive. Run `npm run check:pot` to compare the committed catalog and the production JavaScript. The check uses [WP-CLI's extractor](https://developer.wordpress.org/cli/commands/i18n/make-pot/) and compares all literal script calls and plural forms with their compiled counterparts.
3. The language fixture in `tests/fixtures/locale` uses `wp i18n make-mo` and `wp i18n make-json` with the bundled script path. The PHP extension suite loads and unloads its MO. The classic editor test uses both translations on the same screen and checks a plural count, an editor mode, the media action and an unchanged saved paragraph. These examples are test fixtures and are excluded from the plugin ZIP.
## Icon identity

The alias map is public compatibility data from released widget lookups. A catalog of candidate names came from [Font Awesome Free 6.7.2](https://www.npmjs.com/package/@fortawesome/fontawesome-free/v/6.7.2) metadata. Five intermediate spellings need a final lookup in the installed font. See the [Font Awesome license](https://fontawesome.com/license/free) and `assets/fonts/licenses.txt`. Rendering leaves the saved identifier intact.
## Image generation

The Media Library test requires a local installation with GD or Imagick, WP-CLI, a user with upload permissions and a recent WordPress installation with its about-page texture or Twenty Twenty-Five installed. It reads an existing WordPress image and deletes only its own test upload. Run the current site's profile with `wp eval-file tests/media.php --user=builder`. The optional fixture below changes the active widget list for one CLI request, without updating saved settings.

```sh
for profile in all none blog recent-posts post-carousel
do
  SOWB_TEST_CROP_PROFILE="$profile" wp eval-file tests/media.php --user=builder --require=tests/fixtures/crop-profile.php
done
```

These checks exercise five saved image names, physical dimensions, the public image helpers and rendering in the Image widget. Post Carousel registers its crop at init. Blog and Recent Posts register theirs at wp_loaded so themes can filter the Blog sizes. A theme or form that lists every crop should refresh that list after wp_loaded.
## Audience rules and portable copies

Both the standalone and shared legacy blocks retain the `siteoriginPremium` attribute. A conditional Group carries its rules down to nested widgets. When a schedule, sign-in rule, role selection, document visibility rule or visibility shortcode applies, saving omits the public HTML copy. Conditional widgets can still be edited. A missing visibility provider suppresses the affected widget on the front end. Device settings remain presentation controls. A conversion to native blocks wraps the output in a Group to preserve those settings.

The checks apply to generated widget content, editor conversion and the bundle's search and sitemap contributions. WordPress still stores the original editable data in its document and revisions. Use WordPress permissions for private material. An independently generated page cache, a copy exported by another plugin or a previously published document can retain older markup. Re-save older documents on staging and verify their public output before deactivating plugins.

A provider changing document metadata can regenerate the static bodies using `SiteOrigin\Widgets\Blocks::rewrite( $source, $source, $author_id, $restricted )`. Set the post context before invoking this function. A true final argument suppresses every widget body in that document. A false argument still respects individual widget and ancestor rules. This method returns a string. The caller owns persistence and revision handling.

### Search and image sitemaps

The provider suite covers standalone Gutenberg widgets and preserves adjacent markup. Opening or changing a visibility rule immediately clears the previous widget text from editor analysis. The PHP analysis hooks derive current public HTML without invoking shortcodes. For images, Yoast and Rank Math supply the source post ID in their final image filters. The bundle uses that ID to check document visibility, then passes each new URL through the provider's filters. Page Builder can use `SiteOrigin\Widgets\Indexing::withoutWidgets()` to leave standalone widget handling to the bundle.

Each suite requests the actual page sitemap as a visitor. The cases cover legacy self-closing blocks, current HTML, repeated uses of an image, distinct query strings, a conditional Group and a change to the document's visibility metadata. Yoast and Rank Math also cover a Layout beside two standalone widget blocks when Page Builder 3 is installed. All in One SEO reconciles its saved scan results in batches. Its 5.0.7 XML writer emits an HTML-escaped ampersand inside CDATA. That provider behavior is visible in the test. The SQLite integration did not store the AIOSEO image rows in this lab. The MariaDB run confirmed persisted image rows, and both sites returned the expected image entries over HTTP.

### Older Premium with the new Widgets Bundle

Use a local upgrade clone with the previous Premium generation's full set of 43 modules active and the default Related Posts settings. Run `npm run test:legacy-premium` using `SOWB_TEST_USER` and `SOWB_TEST_PATH` or a local `SOWB_TEST_WP` wrapper. Repeat once with Page Builder 2.39 and once with version 3. The test checks the usual plugin list as well as the earlier WP-CLI evaluation path. Both load the active plugins. It reads all modules' settings, tests a Premium shape, verifies the nested Blog presets and renders examples for all 28 widgets. No license or external account is required by the test.
## Public PHP contracts

The signature inventory in `tests/fixtures/public-api.json` comes from public reflection on WordPress with the 28 widgets of version 1.77.1 active. It covers 96 loaded classes, 587 public methods declared on those classes and 58 functions. An ampersand means pass by reference. A question mark marks an optional argument. Run `wp eval-file tests/extensions.php --user=builder` to check each class and signature, including named arguments, against the current plugin.

This inventory covers the classes and functions loaded in that setup. Optional integrations load additional code in their own environments. Signature checks cover calling conventions. Separate rendering, field, editor and provider tests check behavior.
### Slides and historical dimensions

Hero and Layout Slider read the old dimensions in `design` when the slide has no saved layout. Once present, the layout owns the dimensions even when a field is blank. Both editors display separate value and unit pairs together. A blank or zero phone height inherits the desktop size, while a zero side gutter removes the padding. A standard Slider can also specify only its phone height.

Themes can enable Layout Slider typography with `sow_layout_slider_show_heading_fields`. The public variable filters accept the earlier Layout Slider `slide_padding_top_responsive` name, Hero’s `slide_padding_extra_top_responsive`, separate font weights and styles, and per-widget responsive breakpoints. The slider uses the same breakpoint in the initial HTML, editor and interactive controls.

### Contact design and linked options

The contact widget exposes the original design names through `get_less_variables()` and `siteorigin_widgets_less_variables_sow-contact-form`. The renderer validates filtered values by property before using them. Labels, fields and success messages retain separate font variants. Set `design.submit.styled` to false to leave both idle and hover styling to the theme. A zero gradient or highlight disables that effect independently.

Links in checkbox labels remain interactive. When validation fails, each selected answer is matched against its exact configured value. Email receives plain text for linked options. The action `siteorigin_widgets_contact_post_var_field` passes the same submitted value and field to each observer. It does not replace input.

### Legacy Blog pagination

Set `SOWB_LEGACY_HTTP=1` when running `npm run test:legacy-premium` on a local upgrade clone with its own HTTP server. The test publishes a temporary index and four articles marked with a unique identifier. It requests page two as a guest through the earlier Premium AJAX endpoint in Standard, Previous/Next, Load More and Infinite modes. It checks that no data is returned for the same request after changing the index to private. It removes only its own marked documents at the end.

Current Premium owns its own AJAX protocol. Older Premium receives a short-lived query handle and the display settings required by its script. Regular navigation remains available for custom layouts, portfolios lacking the original isotope script and standard pagers above 200 pages. This keeps the older script's requirement for a separate indexed anchor per page from generating unbounded lists. User-supplied template names never select files outside the built-in set for this route.
### Third-party templates and styles

A custom widget can supply `get_html_content` or a PHP file in its template folder. Theme and plugin code can replace the selected file using `siteorigin_widgets_template_file_{id_base}`. Built-in widgets use the PHP override only for live rendering. Their portable output uses the bundled renderer. The file selector accepts readable PHP files in registered plugin or theme directories, including paths registered by WordPress for linked plugins. The general stylesheet filter accepts local CSS and LESS files from the same locations.

The declaration reader also accepts `get_less_content( $instance )` and the historical widget style filters. The supported subset covers local variables, ordinary declarations, scoped nested selectors and media rules. Extensions depending on arbitrary LESS functions or imports should supply compiled CSS. A widget opting in with `instance_storage` can select its stored values in `modify_stored_instance` and pass the template's `storage_hash` to a later request. An extension remains responsible for permissions, a nonce where required and checking current visibility before returning data. The handle carries no authorization.
### Standalone extension forms

The optional `SOWB_LEGACY_UI=1` mode of `npm run test:legacy-premium` requires Chromium, the same local clone and `SOWB_TEST_PASS` for the test administrator. It opens each visible add-on settings dialog, checks instructional fields and edits the nested Blog settings in Related Posts. The fixture snapshots the old Related Posts setting, verifies the stored title and template and restores the original setting in a finally block. The earlier Premium development version produces a PHP notice about passing a temporary value by reference in its own save handler. The saved data and full reload are verified independently.
### Translated queries

The fixture in `tests/fixtures/wpml-fields.json` records the field identifiers and editor types exposed by 1.77.1. The 150 block paths and 91 classic widget paths are checked against the XML with PHP SimpleXML. Button Grid also exposes its nested button text, title and link to classic translation. The generated descriptions follow the [WPML page builder guidance](https://wpml.org/documentation/support/language-configuration-files/how-to-register-page-builder-widgets-for-translation/). XML coverage and simulated PHP hooks do not certify a live WPML installation.

The Polylang provider test uses English, French and Arabic translations with their own linked categories. It verifies that the category picker, post selections, results count, Blog preview, saved copy, REST view and search analysis agree. It requests a second carousel slide while another translation is active and verifies that the original page's language is retained.
## Price Table colors

Themes that conditionally include `base/inc/color.php` can still construct `SiteOrigin_Widgets_Color_Object`. The color helpers use 8-bit RGB values, fractional HSV and normalized Lab values under a D65 reference white. The conversions follow the [sRGB transfer curve and XYZ transform](https://www.w3.org/TR/css-color-4/#color-conversion-code) using the rounded coefficients observable in the released widget and the [D65 reference values](https://www.easyrgb.com/en/math.php). These Lab values are part of the PHP theme interface. They use a different reference white and scale from CSS `lab()`. Hexadecimal output now rounds fractional RGB channels and limits each to one byte.

The Price Table exposes its color and typography map through `get_less_variables()`. Link filters on `siteorigin_widgets_price_table_button_attributes` receive the link attributes and the current column. A new-window link retains the required relationship values even when the filter adds its own entries.
## Classic and Modern styles

The site-wide style choice never rewrites a saved widget. The original presentation depends on which settings exist. For example a Button missing its theme uses Atom in Classic, and an explicitly saved Flat button stays Flat. New buttons have Flat in the editor. A saved number like `0.2` for a pre-measurement corner radius uses em in Classic. If a widget combines a complete dimension such as `1em` with a conflicting separate `font_size_unit` of `px`, the complete dimension takes precedence. The 1.77.1 helper that generated this contradictory pair could render one-pixel labels.

Classic uses modern browser features for the historical design. An Atom gradient uses standard linear gradients with computed color stops. Separate controls, typography, and content remain available in either mode. The tests compare the same WordPress page after switching modes and restore the previous preference. The fixture covers visible properties and interactions, including header and footer styles loaded through WordPress. It cannot establish exact parity for an individual theme's custom CSS or private templates.
An older Headline with an unspecified main tag inherits the theme's H2 typography. Explicit text settings such as a user-selected size or alignment still apply, even to incomplete imports where the original theme selector missed the heading. As for Buttons, the complete saved divider width (`80%`, for instance) wins over a conflicting unit field. A saved empty divider style preserves a spacer, while `none` hides the divider. The Editor's new-widget paragraph option comes from widget settings. With Classic selected, an existing Editor lacking an `autop` field displays the raw line breaks as before.
The Image widget's Classic mode uses the same desktop height and automatic phone height as the released widget when both custom dimensions and enforcement are selected. A missing axis uses local WordPress attachment metadata when available. A missing Bound setting still constrains oversized images so a sparse import cannot cause horizontal scrolling. An explicitly cleared Bound setting leaves sizing to the theme.

Older main Image controls stored a size name or `custom_size` plus width and height fields. The released renderer displayed WordPress's thumbnail for imported array values. Classic keeps that display and preserves the original pair. Editing a dimension in the new form opts that control into the explicit `custom_size` format. Other widgets' dimension arrays remain independent. In Image Grid, Classic preserves the earlier custom-size axis behavior and omits a title when no title position was saved. Modern uses the declared image dimensions normally.
