# Plugin compatibility

Use a staging copy when testing a migration. Each row distinguishes the behavior exercised on a local installation from behavior still awaiting an installation or service. The checks use disposable fixtures, never production visitor data. A successful run covers the stated cases, not every product configuration or future release.

## Search and translated pages

| Plugin | Scope | Evidence |
| --- | --- | --- |
| Yoast SEO 29.1 | Gutenberg content analysis, legacy and current block images in sitemaps, canonical URL and Open Graph title | A live observer received one copy of the updated paragraph. The provider's parser and published XML passed for eleven documents including a mixed Layout with a stale widget copy and two pages sharing a single photograph. |
| Rank Math SEO 1.0.285 | Gutenberg content analysis, sitemap images, canonical URL and Open Graph title | Local setup used Skip Registration. A live `rank_math_content` observer received the edited text once. The image parser and final sitemap passed the same eleven cases. |
| All in One SEO 5.0.7 | Public description and social title, canonical URL, image scanning and editor coexistence | The scheduled-scan fields and ten public XML pages passed on SQLite and MariaDB with Page Builder 3. See the SQLite storage limitation below. A local empty emoji dictionary replaced a CDN request, and the optional remote spell checker was disabled. |
| SEOPress 10.5.2 | Public description and social title, canonical URL and sitemap XML integration | The installed plugin produced the metadata. Both the image filter and published sitemap passed ten cases including existing CDATA entries and duplicate uses of an image. |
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
| Livemesh SiteOrigin Widgets 3.9.2 | Verified registration, editor fields, templates and wrappers for 18 widget classes. Browser tests edit and reopen a Button, verify scoped colors across two instances, switch Tabs, and measure Carousel gutters, Hero padding, Heading type, Icon List hover colors and Services sizing at three widths. Run this case under both CSS modes. In legacy mode the vendor stylesheet wins equal-specificity ties. The modern mode favors the configured instance size. The same fixtures verify fallback text without the vendor plugin. Vendor-defined link target quoting matches the released bundle. |
| Vantage header | The real `sidebar-header` renders with its temporary image optimization opt-out. Images before and after the sidebar keep WordPress's normal behavior. The media suite also covers `siteorigin_widgets_image_grid_lazy_load`, `siteorigin_widgets_masonry_grid_lazy_load` and `siteorigin_widgets_sliders_lazy_load`. |
| WooCommerce 11.4.1 | Verified the [shop archive](https://developer.woocommerce.com/docs/theming/block-theme-development/shop-and-archive-page-theming/) on Ipsum and Vantage. Only the stock block template receives a missing description. The local suite temporarily selects its own shop page and restores the previous selection after testing. Use a disposable local storefront with Coming soon turned off. No checkout or transactions are exercised. |
| Elementor 4.4.3 | Verified the WordPress Widget bridge on an existing [container document](https://developers.elementor.com/docs/data-structure/general-structure/). Tests check the [control panel](https://developers.elementor.com/docs/scripts-styles/editor-scripts/) and [preview frame](https://developers.elementor.com/docs/scripts-styles/preview-scripts/), then publish and reopen the page. |
| Beaver Builder Lite 2.12.0.2 | Enable the [WordPress Widgets module](https://docs.wpbeaverbuilder.com/beaver-builder/layouts/modules/widgets/) on new installs before running this case. Tests open the [iframe editor](https://docs.wpbeaverbuilder.com/beaver-builder/developer/iframe-ui/), change a button, check that fields fit the sidebar, publish and reopen the page. |
| WPBakery | WordPress and Chromium exercise the `siteorigin_widget_vc` shortcode and a React [custom parameter](https://kb.wpbakery.com/devs/inner-api/vc_add_shortcode_param/), including edited and cancelled selections. The commercial editor and its live preview still need a staging installation. |
| Cache providers | Legacy stylesheet events dispatch to installed LiteSpeed, Hummingbird, W3 Total Cache, Swift Performance, WP-Optimize, WP Rocket and Breeze APIs. The isolated `tests/cache-services.php` uses observers in place of these providers. No live cache service was flushed during development. |
| AMP 2.5.5 | Verified the regular and paired Reader URLs. On an [AMP request](https://amp-wp.org/reference/function/amp_is_request/), slides and panels appear in reading order. A link with the `noamphtml` relation opens the interactive contact form, including when AMP redirects mobile users. Hosted AMP scripts are outside this check. |
| Jetpack 16.5 | Local provider code verified Markdown on HTML-mode Editor content, project taxonomy selection for Portfolio and image filters for the Editor, Slider and Image widgets. Hosted Image CDN delivery still needs a staging account. |
| [Really Simple CAPTCHA 2.5.1](https://wordpress.org/plugins/really-simple-captcha/) | `wp eval-file tests/captcha.php --user=administrator` runs on a local site with the plugin, GD and FreeType. It checks the public image, colors, dimensions, cleanup and absence of image generation during previews. An unavailable configured provider blocks delivery and displays an explanation. |
| Akismet and external services | The contact form supports the configured Akismet interface. Hosted CAPTCHA, map, email, media import and spam-classification services require staging accounts. Local tests use intercepted services. |
### Switching sites in multisite

A site switch after theme setup updates the 28 built-in widget types in the WordPress factory, sidebar display and form callbacks, the Gutenberg inserter and the discovery API. A local change to `siteorigin_widgets_active` takes effect within the same request. A disabled widget that is already in a page can still render. Opening that page leaves the activation preference unchanged.

The bundle loads current sidebar instance numbers and applies the switched site's Editor paragraph preference, date format and registered image sizes. A nested return restores the caller's widget object, including its current field number. Site switches do not run a second plugin bootstrap or load another site's themes. Network extensions with custom widget classes remain responsible for their own registration and site-specific filters. Individual sites still need each provider enabled on a separate request.

### Font choices and external requests

Version 2 retains the family and variant identifiers exposed by `siteorigin_widgets_fonts_google_webfonts()` in 1.77.1. Generate the data with `wp eval-file tools/font-catalog.php` on a clean reference installation. The packaged [metadata](https://developers.google.com/fonts/docs/developer_api) contains names and styles only. The six original web-safe families use local fallback stacks. An editor collects up to 64 matches from local data per search, including `siteorigin_widgets_font_families` choices. Search accepts both the stored identifier such as `Lato:700italic` and its label.

Fresh sites start with external Google Fonts off. Existing 0.x and 1.x installations keep their previous behavior, detected from `siteorigin_widget_bundle_version` even before the first version check. On upgrade, the version check adds `siteorigin_widgets_load_google_fonts` only when a local choice is absent. Deactivation, reinstalling and re-running a version check preserve any saved `'0'` or `'1'` preference. On multisite, setting the same option to `'0'` at the network level takes precedence without erasing the site's own value. A network permission by itself never opts in a fresh site. The editor and the settings page disclose when loading is disabled. A theme or add-on can use `siteorigin_widgets_can_load_google_fonts()` to check effective permission. Pass `true` as the default only for extensions with a separately configured provider.

The browser loads [selected weights and styles](https://developers.google.com/fonts/docs/getting_started) only when needed. Requests for multiple weights of one family are grouped until WordPress prints its stylesheet. Additional weights discovered in late sidebars are queued separately. [Google documents the request information received](https://developers.google.com/fonts/faq/privacy). Same-origin substitutes via `siteorigin_web_font_url` or `siteorigin_web_font_url_processed` continue to work when external requests are off. Existing `siteorigin_widgets_google_webfonts` and URL filters can suppress the provider, and `siteorigin_widget_get_custom_font_family` can supply locally hosted family stacks. Static copies never enqueue fonts. The setting has no effect on providers added separately by a theme or other plugin.

### Third-party styles

The `get_less_variables()` and `siteorigin_widgets_less_variables_{$id_base}` contracts remain available to PHP extensions. For Accordion, Tabs, Image, Image Grid, Map, Icon, Taxonomy, Video, Headline, Author Box, Features, Testimonials and Recent Posts, the renderer consumes compatible presentation overrides and validates them again for the target property. Custom headline, author, feature and testimonial breakpoints generate shared media rules as needed. The full block editor uses the same rules for its resizable preview. Existing menu items, links and consent are independent of styling. The `map_consent` variable describes an existing permission setting for styling. Changing it in a CSS filter cannot grant permission. Active image shapes resolve to the current plugin's own SVG URL.

Built-in widgets use static CSS, native properties and small instance rules. External widgets may still provide a local `styles/{name}.less` stylesheet. The compatibility reader handles scalar variables, nested selectors, parent pseudo-classes, media queries, numeric units, font stacks and simple equality guards. Each selector receives a widget-specific wrapper. The reader skips imports, JavaScript, resource URLs, arbitrary mixins and expressions. It has no disk cache and reads only the local style directory.

If an extension provides local widget styles, `siteorigin_widgets_less_compiler` still receives the compatibility compiler, widget instance and widget. It may adjust variables with `setVariable`, `setVariables` or `unsetVariable`. Variables are validated again before the widget rules are scoped. Replacing the object with a different evaluator is unsupported.

The old `base/inc/lessc.inc.php` and `base/inc/less-functions.php` entry points remain available for callers such as Premium Embed Blocker. The standalone compiler accepts complete stylesheets from PHP and keeps their top-level selectors. It can return compiled CSS from local plugin and active theme files. Its legacy file-output methods decline writes and callback registration never executes PHP from stylesheets.

An extension needing the full LESS language can ship a compiled stylesheet through its existing WordPress style handle, or add its own scoped CSS through `siteorigin_widgets_instance_css`. Check custom styles on staging. Editing and rendering an extension template still requires that extension to be active. New saves retain visible content inside each block.
## Rich text

The Gutenberg canvas uses the core RichText component. Visual fields inside a form use the site's installed [WordPress dynamic editor](https://developer.wordpress.org/reference/functions/wp_enqueue_editor/), including [initialization and removal](https://make.wordpress.org/core/2017/05/20/editor-api-changes-in-4-8/) when field groups open or close. The [tiny_mce_before_init filter](https://developer.wordpress.org/reference/hooks/tiny_mce_before_init/) can provide toolbar rows, formatting choices and visibility settings. External editor plugin scripts must be on an installed site or content host. Unsupported hosts, disabled rich editing and markup such as nested block comments use the source field. Original HTML is kept until a field actually changes.

The local browser trials covered the Gutenberg modal, classic widget sidebar, Vantage Customizer live preview and Page Builder's classic and Gutenberg editors. The Media Library check uses a temporary upload of the local WordPress logo. The tests remove it after completion.
### Classic editor exercise

On a disposable loopback site use an English installation of WordPress with Vantage, the classic widget screen, the default sidebar and the Editor widget enabled. The local trial used Vantage 1.20.33. Load `tests/fixtures/editor-toolbar.php` as a temporary mu-plugin on this site. Supply the same `SOWB_TEST_URL`, `SOWB_TEST_USER`, `SOWB_TEST_PASS` and WP-CLI configuration as the other browser tests and run `npm run test:classic`. It creates its own sidebar widget, uses a temporary toolbar option, checks the two editing modes and the Customizer preview, then removes its widget and option. Remove the fixture after testing. No browser tests or fixtures ship in the runtime ZIP.
## Markdown API

The public `SiteOrigin_Widget::parse_markdown()` method uses [Parsedown 1.8.0](https://github.com/erusev/parsedown/releases/tag/1.8.0) in [safe mode](https://packagist.org/packages/erusev/parsedown) and then WordPress post HTML filtering. Raw HTML typed into Markdown remains text. This API runs only when a plugin calls it.

Sites that enabled Jetpack’s Markdown module have a separate historical integration. On a live page, the Editor widget sends explicit HTML-mode text to Jetpack’s own parser, preserving readable links and applying WordPress post HTML filtering to the result. Visual mode, unspecified mode, editor previews and saved fallback copies skip the provider. Turning the module off leaves the original Markdown editable.

To verify this integration, run `wp eval-file tests/jetpack.php --user=builder` on a disposable loopback installation with Jetpack 16.5 active and `WP_HTTP_BLOCK_EXTERNAL` enabled. The checks temporarily select module behavior with in-process filters. They also exercise Jetpack’s Portfolio post type and Image CDN URL processor, including repeated processing and site-specific opt-outs. No module preference is saved and no external request is sent.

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

For older blocks, [review missing copies](copies.md) in Tools or WP-CLI. A preview only counts candidates. A separate [rollback procedure](rollback.md) prepares older editors to read version 2 blocks.

Both the standalone and shared legacy blocks retain the `siteoriginPremium` attribute. A conditional Group carries its rules down to nested widgets. When a schedule, sign-in rule, role selection, document visibility rule or visibility shortcode applies, saving omits the public HTML copy. Conditional widgets can still be edited. A missing visibility provider suppresses the affected widget on the front end. Device settings remain presentation controls. A conversion to native blocks wraps the output in a Group to preserve those settings.

The checks apply to generated widget content, editor conversion and the bundle's search and sitemap contributions. WordPress still stores the original editable data in its document and revisions. Use WordPress permissions for private material. An independently generated page cache, a copy exported by another plugin or a previously published document can retain older markup. Re-save older documents on staging and verify their public output before deactivating plugins.

A provider changing document metadata can regenerate the static bodies using `SiteOrigin\Widgets\Blocks::rewrite( $source, $source, $author_id, $restricted )`. Set the post context before invoking this function. A true final argument suppresses every widget body in that document. A false argument still respects individual widget and ancestor rules. This method returns a string. The caller owns persistence and revision handling.

### Search and image sitemaps

The provider suite covers standalone Gutenberg widgets and preserves adjacent markup. Opening or changing a visibility rule immediately clears the previous widget text from editor analysis. The PHP analysis hooks derive current public HTML without invoking shortcodes. For images, Yoast and Rank Math supply the source post ID in their final image filters. The bundle uses that ID to check document visibility, then passes each new URL through the provider's filters. Page Builder can use `SiteOrigin\Widgets\Indexing::withoutWidgets()` to leave standalone widget handling to the bundle.

In Gutenberg the analysis adapter reads controlled pattern children by their current editor ID, applies core overrides to an independent copy, and uses the existing widget preview. A sibling use of the same pattern can contain different text. Yoast 29.1 can substitute the entire host post at each unresolved pattern location. Only an exact reconstruction of that arrangement triggers correction. The suite counts repeated controls through the live Yoast and Rank Math filters.

A page may contain only a reference to a synced pattern. In this case the PHP reader follows positive integer references to published, unpassworded `wp_block` posts. Each occurrence can supply its own core text or image overrides. The original page, pattern, unrelated references, and adjacent markup remain intact. The reader skips circular paths, limits a request to 256 references, 32 levels and 16 MiB of pattern source, and applies parent, item and document visibility rules. It does not run a dynamic block or shortcode to discover a neighboring image.

Each suite requests the actual page sitemap as a visitor. The cases cover legacy self-closing blocks, current HTML, repeated uses of an image, distinct query strings, a conditional Group and a change to the document's visibility metadata. All four providers cover a reference-only page with a legacy Image widget and a core image in the published pattern. With Page Builder 3 enabled they also check a pattern containing all three image sources. Yoast and Rank Math check a Layout beside two standalone widget blocks as well. All in One SEO reconciles its saved scan results in batches. Its 5.0.7 XML writer emits an HTML-escaped ampersand inside CDATA. That provider behavior is visible in the test. The SQLite integration did not persist AIOSEO image rows in this lab. Use MariaDB to check actual stored data. With an empty scan, Widgets Bundle can reconstruct its own blocks and an independently authored public Image block that shares the exact URL of a withdrawn widget photo. It skips blocked groups, dynamic image bindings and other plugins’ markup. Unrelated core or Page Builder images depend on the provider or their own integration. Both databases passed all ten page cases over HTTP, including the mixed synced pattern when Page Builder 3 supplied its layout image.

A dedicated fixture saves a Media Library image in a widget and later puts a password on the photograph’s parent page. There is no resave of the widget page. All four image parsers must drop an earlier record for the widget-only photo. They retain a single entry when the page also uses the URL in an independently authored core Image block. The tests also verify that the first public caption and unrelated provider rows survive reconciliation.

### Older Premium with the new Widgets Bundle

Use a local upgrade clone with the previous Premium generation's full set of 43 modules active and the default Related Posts settings. Run `npm run test:legacy-premium` using `SOWB_TEST_USER` and `SOWB_TEST_PATH` or a local `SOWB_TEST_WP` wrapper. Repeat once with Page Builder 2.39 and once with version 3. The test checks the usual plugin list as well as the earlier WP-CLI evaluation path. Both load the active plugins. It reads all modules' settings, tests a Premium shape, verifies the nested Blog presets and renders examples for all 28 widgets. No license or external account is required by the test.
## Public PHP contracts

The signature inventory in `tests/fixtures/public-api.json` comes from public reflection on WordPress with the 28 widgets of version 1.77.1 active. It covers 96 loaded classes, 587 public methods declared on those classes, 11 public properties, six class constants and 58 functions. An ampersand means pass by reference. A question mark marks an optional argument. Run `wp eval-file tests/extensions.php --user=builder` to check each class and signature, including named arguments, against the current plugin.

This inventory covers the classes and functions loaded in that setup. Optional integrations load additional code in their own environments. Signature checks cover calling conventions. Separate rendering, field, editor and provider tests check behavior.
### Slides and historical dimensions

Hero and Layout Slider read the old dimensions in `design` when the slide has no saved layout. Once present, the layout owns the dimensions even when a field is blank. Both editors display separate value and unit pairs together. A blank or zero phone height inherits the desktop size, while a zero side gutter removes the padding. A standard Slider can also specify only its phone height.

Classic uses the original proportional heading sizes in Hero and includes both gutters inside the content width. The top and bottom padding on a Hero stay at their desktop values on phones. The Layout Slider has separate mobile padding. Slider frames with a fixed height center their image. The controls retain accessible names and keyboard focus without adding decorative characters to excerpts or clipboard text.

For Buttons, including the ones inside Hero, a complete CSS length such as `1em` takes priority over a leftover unit selector. A bare number with a saved unit uses that unit. Without either, the original font size, padding and rounding controls used em. This avoids two conflicting interpretations in 1.77.1 where the same saved values could show 1px text in a native block or expand beyond the page width in a sidebar.

Themes can enable Layout Slider typography with `sow_layout_slider_show_heading_fields`. The public variable filters accept the earlier Layout Slider `slide_padding_top_responsive` name, Hero’s `slide_padding_extra_top_responsive`, separate font weights and styles, and per-widget responsive breakpoints. The slider uses the same breakpoint in the initial HTML, editor and interactive controls.

### Nested builder fields

A PHP Builder field returns the layout array and sets `panels_info.builder` on its direct children. An intentional blank stays blank. If a form encoded an existing JSON string a second time, the PHP field removes one layer. Native blocks keep their submitted representation. Templates receive a normalized layout copy, including the builder marker, and the source document keeps its existing placement data. Reusing the same third-party widget in a sidebar on multiple pages produces a common selector and stylesheet for a given design.

The editor passes the public `builder_type` field option to Page Builder as `LayoutField.builderType`. Ordinary embedded builders use `sow-builder-field`. Layout Slider uses `layout_slider_builder` so a style control can identify its frames.

For Page Builder 2, the widget editor opens the installed layout dialog on demand. Opening a frame without changes leaves its original field intact. Changes retain the envelope, any extra layout fields and the original JSON encoding. A field that cannot be decoded remains in the widget. The dialog cannot open until Page Builder is available.

Use `npm run test:legacy-builder` on a local classic editor with Page Builder 2 and Layout Slider active. Supply `SOWB_TEST_URL`, `SOWB_TEST_USER` and `SOWB_TEST_PASS`, plus a local WP-CLI command via `SOWB_TEST_WP` or WordPress path via `SOWB_TEST_PATH`. The test edits a temporary draft, reopens the frame and deletes its draft.

An extension can request a zero-based index by dispatching `sowb:goto` with `detail.index` on a `[data-sow-slides]` element. `sowb:before-slide` fires while the previous items still have `.sow-current`. `sowb:slide` follows when the visible set changes. Both expose `detail.index`, `detail.previous` and `detail.duration` in milliseconds. Immediate changes and reduced motion report zero duration. Neither event runs merely because the carousel initialized or received the current index again.

### Custom post queries

The PHP `posts` field takes per-control settings under `fields`. The React form receives `query_fields` and accepts the same metadata when used directly. A named control may override `label`, `description`, `placeholder`, `default`, `remove` and `options`. Supply select options as a map of stored keys to display labels, such as `array( 'OR' => 'ANY', 'AND' => 'ALL' )` for `tax_query_relation`. Hiding a control or the automatic count keeps its stored values in the query.

### Contact design and linked options

The contact widget exposes the original design names through `get_less_variables()` and `siteorigin_widgets_less_variables_sow-contact-form`. The renderer validates filtered values by property before using them. Labels, fields and success messages retain separate font variants. Set `design.submit.styled` to false to leave both idle and hover styling to the theme. A zero gradient or highlight disables that effect independently.

Links in checkbox labels remain interactive. When validation fails, each selected answer is matched against its exact configured value. Email receives plain text for linked options. The action `siteorigin_widgets_contact_post_var_field` passes the same submitted value and field to each observer. It does not replace input.

Classic uses the theme button and input borders for unconfigured native forms. Direct widget output keeps its insertion defaults. The left and right label widths remain independent of the input maximum width at the 780px breakpoint. The theme controls alignment when button styling is off. A blank gradient leaves the background to the theme. A numeric zero requests a solid color.

There is an intentional readability difference in older native blocks. Version 1.77.1 could render a blank submit button, zero-size labels or a description in 0.9 pixels. The button now falls back to the translated **Contact Us** when it has no text. Unusable sizes inherit a readable font. Explicit text and valid sizes keep their configured units. An inside label also stays available to assistive technology.

A multiple-choice list retains its original named select control. When search is available, type or use arrow keys to select an option and press Enter to toggle it. Escape closes the list. Backspace on an empty search removes the last selected item in option order. Search terms are never submitted. Validation failures restore selected values, including the literal value `0`. A browser without the enhancement can use the native control.

### Legacy Blog pagination

Set `SOWB_LEGACY_HTTP=1` when running `npm run test:legacy-premium` on a local upgrade clone with its own HTTP server. The test publishes a temporary index and four articles marked with a unique identifier. It requests page two as a guest through the earlier Premium AJAX endpoint in Standard, Previous/Next, Load More and Infinite modes. It checks that no data is returned for the same request after changing the index to private. It removes only its own marked documents at the end.

Current Premium owns its own AJAX protocol. Older Premium receives a short-lived query handle and the display settings required by its script. Regular navigation remains available for custom layouts, portfolios lacking the original isotope script and standard pagers above 200 pages. This keeps the older script's requirement for a separate indexed anchor per page from generating unbounded lists. User-supplied template names never select files outside the built-in set for this route.
### Third-party templates and styles

A custom widget can supply `get_html_content` or a PHP file in its template folder. Theme and plugin code can replace the selected file using `siteorigin_widgets_template_file_{id_base}`. Built-in widgets use the PHP override only for live rendering. Their portable output uses the bundled renderer. The file selector accepts readable PHP files in registered plugin or theme directories, including paths registered by WordPress for linked plugins. The general stylesheet filter accepts local CSS and LESS files from the same locations.

Extensions requiring `base/inc/less-value-guard.php` can check values, ordered named arguments and stylesheet structure with `SiteOrigin_Widgets_Less_Value_Guard`. A check returns `true` or a diagnostic string. Compare with `true` strictly. These checks describe the limited local syntax only. Continue to use the built-in reader for scoped output and avoid passing a checked string to an external evaluator.

The declaration reader also accepts `get_less_content( $instance )` and the historical widget style filters. The supported subset covers local variables, ordinary declarations, scoped nested selectors and media rules. Extensions depending on arbitrary LESS functions or imports should supply compiled CSS. A widget opting in with `instance_storage` can select its stored values in `modify_stored_instance` and pass the template's `storage_hash` to a later request. An extension remains responsible for permissions, a nonce where required and checking current visibility before returning data. The handle carries no authorization.
### Standalone extension forms

The optional `SOWB_LEGACY_UI=1` mode of `npm run test:legacy-premium` requires Chromium, the same local clone and `SOWB_TEST_PASS` for the test administrator. It opens each visible add-on settings dialog, checks instructional fields and edits the nested Blog settings in Related Posts. The fixture snapshots the old Related Posts setting, verifies the stored title and template and restores the original setting in a finally block. The earlier Premium development version produces a PHP notice about passing a temporary value by reference in its own save handler. The saved data and full reload are verified independently.
### Translated queries

The fixture in `tests/fixtures/wpml-fields.json` records the field identifiers and editor types exposed by 1.77.1. The 150 block paths and 91 classic widget paths are checked against the XML with PHP SimpleXML. Button Grid also exposes its nested button text, title and link to classic translation. The generated descriptions follow the [WPML page builder guidance](https://wpml.org/documentation/support/language-configuration-files/how-to-register-page-builder-widgets-for-translation/). XML coverage and simulated PHP hooks do not certify a live WPML installation.

The Polylang provider test uses English, French and Arabic translations with their own linked categories. It verifies that the category picker, post selections, results count, Blog preview, saved copy, REST view and search analysis agree. It requests a second carousel slide while another translation is active and verifies that the original page's language is retained.
## Price Table fields and colors

Themes that conditionally include `base/inc/color.php` can still construct `SiteOrigin_Widgets_Color_Object`. The color helpers use 8-bit RGB values, fractional HSV and normalized Lab values under a D65 reference white. The conversions follow the [sRGB transfer curve and XYZ transform](https://www.w3.org/TR/css-color-4/#color-conversion-code) using the rounded coefficients observable in the released widget and the [D65 reference values](https://www.easyrgb.com/en/math.php). These Lab values are part of the PHP theme interface. They use a different reference white and scale from CSS `lab()`. Hexadecimal output now rounds fractional RGB channels and limits each to one byte.

The Price Table exposes its color and typography map through `get_less_variables()`. Link filters on `siteorigin_widgets_price_table_button_attributes` receive the link attributes and the current column. A new-window link retains the required relationship values even when the filter adds its own entries.

Classic Price Tables use a 680px stacking breakpoint, alternating column and row gradients, separate featured header colors, optional sale typography and the original button container. When equal heights are requested, browsers with CSS subgrid support align title, detail, image, feature and button tracks as text wraps or images load. Browsers without subgrid retain natural heights. A column with a button label and no destination displays that label without a link.

Two deliberate corrections affect older Gutenberg Price Tables. In version 1.77.1, a price entered as `0` could render as blank in a native block. A relative title size such as `1.3em` could render as `1.3px`. Both Classic and Modern now display the zero price and honor the saved unit, consistent with the direct widget. Classic retains the original `0` sale-price sentinel that disables a sale. No saved values change when switching modes.

## Testimonials

Classic retains the original split between square portraits and rounded frames, custom stacking and tablet widths, paragraph margins and optional equal height. A block without any saved layout settings displays one testimonial per row with a plain, unpositioned attribution. A widget rendered directly uses its original three-column default. The mobile square portrait keeps its saved desktop size. Round portraits use their mobile size.

The 1.77.1 theme method `testimonial_user_image()` still returns a circular background frame when requested. The live widget uses a real image with alternative text in the same frame. That allows the portrait to survive deactivation. When a URL is present, Classic links the location and also links the name and portrait if a portrait source was configured. Modern uses the separate name and image checkboxes. Empty attributions never create empty links. Quote text supports formatting and reproduces literal shortcode examples without running them.

## Taxonomy

The Taxonomy widget now uses the registered public taxonomies for its selector and its rendered terms. It preserves an unavailable saved key when editing another field. If a taxonomy is missing, its title and label remain and no categories are substituted. Re-registering that taxonomy restores the terms. Older versions also listed internal WordPress registrations such as navigation menus. Those are excluded.

If a site intentionally displays terms from a registered custom taxonomy whose `public` flag is false, a trusted theme or site plugin can add its name to the `siteorigin_widgets_taxonomy_names` filter. This makes those terms available for front-end display and in the widget selector. It does not change the registration in WordPress.

Classic retains the original spacing and the `so-taxonomy-link`, `so-taxonomy-button` and `so-taxonomy-text` item classes. The label uses a span with the same `sow-taxonomy-label` class because it has no associated form control. Term links opening a new window keep `tag`, `noopener` and `noreferrer` together. Custom templates can select the source via the original `taxonomy_name` variable. The Author Box and Taxonomy widgets omit the context-free legacy preview button.

## Classic and Modern styles

The site-wide style choice never rewrites a saved widget. The original presentation depends on which settings exist. The original native block and direct widget paths interpreted missing controls differently. In Classic a sparse native Button uses Atom and inherits alignment. Page Builder and sidebar buttons without a design use the original centered Flat default with hover enabled. Both paths honor a saved theme. New buttons have Flat in the editor. A saved number like `0.2` for a pre-measurement corner radius uses em in Classic. If a widget combines a complete dimension such as `1em` with a conflicting separate `font_size_unit` of `px`, the complete dimension takes precedence. The 1.77.1 helper that generated this contradictory pair could render one-pixel labels.

Classic uses modern browser features for the historical design. An Atom gradient uses standard linear gradients with computed color stops. Separate controls, typography, and content remain available in either mode. The tests compare the same WordPress page after switching modes and restore the previous preference. The fixture covers visible properties and interactions, including header and footer styles loaded through WordPress. It cannot establish exact parity for an individual theme's custom CSS or private templates.
An older block Headline with an unspecified main tag inherits the theme's H2 typography. Direct widgets default to centered headings and preserve the original 1px divider. An Editor without a paragraph flag keeps raw text in early native blocks and follows its widget setting in sidebars and Page Builder. Explicit text settings such as a user-selected size or alignment still apply, even to incomplete imports where the original theme selector missed the heading. As for Buttons, the complete saved divider width (`80%`, for instance) wins over a conflicting unit field. A saved empty divider style preserves a spacer, while `none` hides the divider. The Editor's new-widget paragraph option comes from widget settings. With Classic selected, an existing Editor lacking an `autop` field displays the raw line breaks as before.
The Image widget's Classic mode uses the same desktop height and automatic phone height as the released widget when both custom dimensions and enforcement are selected. A missing axis uses local WordPress attachment metadata when available. A direct widget uses the checked Bound default when the key is absent. A legacy native block with an absent or unchecked Bound setting leaves sizing to the theme. In particular, an oversized image can extend beyond the mobile column on Ipsum, while Vantage limits it to the available width. Check Bound to constrain the image, or opt into Modern to apply a responsive limit to every Image widget.

Classic Simple Masonry sizes a row to the column width when no explicit height exists. It honors desktop, tablet and phone gutters, with a blank value inheriting the previous level and zero removing a gap. Direct widgets and unedited blocks have distinct defaults. The optional loading indicator occupies no layout space, never hides the images and finishes after a load, an error or at most six seconds. Custom templates can still read or filter `layouts`, `layout_origin_left`, `preloader_enabled`, `items` and their link attributes.

Older main Image controls stored a size name or `custom_size` plus width and height fields. An early native Image block displayed WordPress's thumbnail for imported arrays. The original direct widget passed both dimensions to the WordPress attachment API. Classic preserves the stored pair and uses the appropriate crop for each path. Editing a dimension in the new form opts that control into the explicit `custom_size` format. Other widgets' dimension arrays remain independent. In Image Grid, Classic preserves the earlier custom-size axis behavior and omits a title in early blocks when no title position was saved. Modern uses the declared image dimensions normally.
Classic Call to Action uses the saved button position, a configurable stacking breakpoint and the historical 640px centering rule. Unset background and border colors remain unpainted on older sparse blocks. Direct widgets receive the original light gray frame. A small local script uses ResizeObserver to keep the original button offset when the text wraps or a hidden panel opens. Two old rendering defects are intentionally corrected. A missing design section no longer hides existing text or the button label, and an individually selected subtitle tag is honored. Classic treats the original form's `h4` and `h5` pair as two `h4` elements because that is how the released template displayed them. Modern honors the two controls separately. The title level remains the default for an older subtitle without a tag.
Classic Blog page links honor the original content-box dimensions and negative ellipsis spacing. Empty options retain theme styling. Supported dimensions keep their saved units. An imported width of `2.2em`, which is outside the original dimension selector's documented choices, now uses the declared unit instead of becoming a two-pixel button.
Classic Grid keeps the original column gutters and spacing. Natural-size images are capped at the width of their track. In a narrow nested listing the grid itself can scroll, keeping the rest of the page within the viewport. A sparse Grid with no Post Content field uses a readable excerpt where 1.77.1 could show a lone ellipsis. For read-more links on generated excerpts, Classic uses the released conditional behavior and Modern defaults to always including an enabled link. The `siteorigin_widgets_blog_always_add_read_more` filter can change this decision.

`siteorigin_widgets_blog_full_post_content($html, $post, $settings)` allows an extension to append an author box or related articles to a full Blog item. `siteorigin_widgets_blog_post_content` then filters the complete result, so access controls can replace everything together. The full-body hook does not run for excerpts. A listing may contain other listings. The renderer stops repeated selectors on the same call path, an article body already being rendered, and nesting beyond four listings.
Classic uses the original Tabs header spacing and draws a single border around the panel group. Independent tab and content text sizes, selected borders and the theme's paragraph margins remain visible. Accordion titles keep the original plus and minus glyphs. A saved open or closed state takes precedence. An early native widget block with no saved state opened every unfinished row, while the same raw data in Page Builder and sidebars used the closed form default. The compatibility tests render both forms and check keyboard interaction in both modes.
Features in Classic reserves the original end gutter. The historical `left` and `right` keys name the text side, so a left-aligned label places the icon to its right. An explicit spacing control replaces theme spacing only on the corresponding edge. A fixed column too narrow for its icon and text wraps them to avoid overlapping adjacent content. Column links retain a keyboard-accessible heading, and the overlay is skipped during keyboard navigation when it duplicates that destination.
### Button Grid

Classic uses the grid’s desktop alignment for each button. A saved button’s phone alignment applies when its desktop selector matched the grid’s alignment or was set to Default. An omitted selector in an older block may leave the desktop alignment in place. A bare `0` gap used the 20px form fallback. Use `0px` for no gap.

Classic preserves the historical 100px minimum column width. Three columns with 20px gaps need at least 340px, so they can extend beyond a narrow phone column. Reduce the mobile column count or switch to Modern. Modern allows tracks to shrink, honors per-button alignment at each breakpoint and treats both zero formats as no gap.

### Post and Anything Carousel

Classic Post Carousel keeps arrows beside the title, reserves space for a missing thumbnail and uses the saved crop. Earlier Gutenberg blocks could omit the arrow option entirely. Classic identifies those unconfigured blocks separately from a direct widget with the default controls enabled. Post and Anything Carousel have separate Classic stylesheets so a page with one type can skip the other's rules.

Classic Anything Carousel retains the original theme text size, heading size, card margins and 34px side arrows. Modern uses the stored body size. Both styles keep live nodes while looping, including form fields and media. For overlapping pages the Classic strip places the first cards at the end to complete the last page. An adaptive strip measures only the visible cards. The landscape tablet count in Classic depends on the orientation as well as the width. A change of orientation is applied immediately. In 1.77.1 a first paint or resize at some landscape widths could keep the previous count until another resize.

Two local Vantage installations compared 1.77.1 and Classic, each with both standalone blocks and direct widgets. For Post Carousel, 14 configurations across 14 widths yielded 22,736 position and size measurements within one pixel and 42,224 matching text and thumbnail style values. For Anything Carousel, 20 configurations at 1370px, 900px, 779px and 390px yielded 9,080 position and size measurements within one pixel. All 24,180 card, content, container and title style values matched across those widths plus 1120px. At 1120px the older first paint kept the desktop count on two custom records before landscape sizing took effect. Navigation glyphs use native buttons and CSS shapes. The comparisons cover the visible dimensions and colors of the controls separately from their underlying icon font or margin technique.

### Alternate and Offset Blog templates

Classic mode keeps Alternate’s content padding in addition to its share of the row, centers a small thumbnail vertically and lets an article with no image use the complete row. Offset preserves the labeled author, category, tag and comment links. Its avatar requests the higher resolution while displaying at 70px. A 22% sidebar switches to a stacked layout at the Blog breakpoint. The browser fixture covers both layouts with a thumbnail and a text-only article.

Paired Vantage measurements on 1.77.1 and the Classic mode build covered eleven records per layout, direct and standalone block rendering, at viewport widths of 1370, 781, 780 and 390 pixels. All 12,304 measured positions and dimensions matched within one pixel. The tests also compared 19,232 font, color and border properties. This is a bounded comparison on one theme.
### Masonry Blog template

The Classic list renders articles in document order, with linked categories in the byline. The browser places each visible item in the shortest column as its content size becomes known. The list also responds to late image loads, tab reveals, newly appended articles and category filtering. Without ResizeObserver or scripting the cards form ordinary wrapping rows in the same reading order.

Paired Vantage pages in 1.77.1 and Classic mode covered eleven records with one to six columns, sparse and complete settings, custom colors, small images and missing featured images. For both direct and block rendering at 1370, 781, 780 and 390 pixels, all 6,000 position and size comparisons agreed within one pixel. All 15,444 sampled font, line, alignment, margin, padding, border and color values matched.
### Portfolio Blog template

Classic keeps the selected number of columns, including on phones and short final rows. A named registered image size caps the thumbnail. Category captions, title, divider, border and fill appear together on hover. The same controls work with keyboard focus, including a link named after the post. A post with no available thumbnail preserves its old empty slot when skipping is disabled, revealing its label on focus. In Modern the label stays visible.

Across the same eleven Classic records and four widths used for Masonry, 5,920 position and size observations were within one pixel of 1.77.1 and 19,240 sampled style values matched. Separate pointer and keyboard checks confirmed the original hover fill and border, visibility on focus and proper category filtering. The fade follows reduced-motion preferences.
## Label formatting

Version 1.77.1 allowed HTML in widget headings and selected text fields. The editor keeps emphasis in headings, captions and nested button labels through unrelated changes. The renderer permits the WordPress post markup used by headings. Buttons and disclosure controls permit inline formatting, with a single interactive element. Plain headings still use the theme’s `widget_title` filter. Authored heading markup follows the 1.x widget’s own rendering path so a theme that escapes ordinary labels does not display the markup as text.

The Post Carousel and Anything Carousel headings and item names remain literal. So do image attributes, testimonial attribution, submit labels and the Taxonomy prefix. Run `wp eval-file tests/labels.php --user=builder` with the bundled widgets active. The same checks run against the unpacked package in the WordPress matrix.

## Encoded destinations

The URL control used in older Testimonials and Social Media Buttons forms remains a text field. Saving preserves international path segments, spaces, query strings and percent-encoded values. The same applies to the background video controls in Slider, Layout Slider and Hero. Sites that supply an explicit contact scheme keep it. A phone network given a bare telephone number now dials the number and an email network given a bare address opens the mail application. The older widget interpreted those two unqualified values as HTTP addresses. Registered `siteorigin_esc_url_protocols` schemes are allowed in a widget's saved copy as well as its active output.

Button’s Destination URL also accepts a shortcode that returns an address or part of one. The Link control preserves quoted attributes and percent escapes when `allow_shortcode` is set. Only the live Button resolves a provider, after template filters have had a chance to replace the destination. A missing provider or one returning HTML leaves the label visible with no link. Editor previews, saved copies and Page Builder caches also keep the label without resolving a dynamic address. Previously escaped single and double quotes around arguments still work.

## Dialog shortcuts

Use `SOWB_TEST_SHORTCUTS=1 SOWB_TEST_BROWSER=firefox npm run test:browser` on a disposable site configured with the browser test environment above. Select `chromium` or `webkit` to run the same checks in those engines. The focused run types into a Button field and the icon search dialog, checks Undo and Redo with the platform’s primary key, then verifies the original Gutenberg block still exists. The same run exercises the real widget variable endpoint and the restricted link picker on both editor and PHP controls.

A rendered link in the block editor acts as part of its block for selection. The preview stays outside keyboard navigation, so following an actual destination requires the public page or WordPress preview. The same test checks real pointer selection in the current canvas, a single mounted link, no navigation to its target and unchanged post data.

## Measurement controls

Widget records can contain a complete dimension or a number with its own `_unit` sibling. A complete length takes precedence over stale metadata in a stored record. In a classic field submission, the unit from the selector overrides any suffix in the numeric input. A user can replace a number in the editor and immediately apply the change. The committed value already includes the unit.

The PHP `siteorigin_widgets_get_measurements_list` filter changes the default list of supported units. A form can supply a subset through `units` or specify a `default_unit`. Widget arrays keep CSS lengths such as `1.25rem`, an explicit zero and a deliberately cleared measurement. The direct PHP field accepts a single length. It preserves valid global CSS keywords and rejects a multi-value string in a single-value control. The original field coerced those examples to zero or the first number.

## Reordered accounts and repeated fields

For Social Media Buttons, a unique provider and URL identify an account across a reorder or deletion. A provider alone is sufficient only if unique in both lists and one side omitted its URL. The saved account supplies unavailable extension controls. New accounts cannot introduce hidden settings. Other repeated fields can retain the same previously stored add-on data when that exact data accompanies a moved item. A missing value without an identifiable source cannot be reconstructed. An explicitly empty list still removes all rows.
## Disclosure and media preferences

Accordion and Tabs read the site’s **Scroll top** setting. Switching between visible choices keeps the current position. A direct fragment still navigates to its section, using the filtered offset (90 pixels by default). The Tabs always-scroll filter applies only when scrolling is enabled. Iframes supplied by a provider inside an Accordion use native lazy loading unless the provider already set a policy or the per-panel filter opts out. A consent placeholder keeps its missing source.

Classic Author Box requests twice the filtered avatar resolution without changing its layout size. Classic Button keeps a styleable anchor without an address for an unlinked label, while Modern defaults to a span. The `siteorigin_widgets_button_always_add_anchor` filter can select either behavior. A saved copy always uses a plain label without a destination.

On self-hosted videos, `sow_video_add_controls` receives the original **Hide controls** choice. Returning false retains native controls. The replacement play and pause button takes over only after initialization. Autoplay requests are muted unless the theme opts out with `sow_video_autoplay_mute_self_hosted`. Browsers can decline autoplay with sound. Saved copies always include native controls and wait for input.

Run `SOWB_TEST_DISCLOSURE=1 npm run test:browser` using the disposable WordPress test environment to check focus, scroll preferences, iframe requests and horizontal position.
## Partial widget updates

The `sowb/widget-update` ability updates one widget on an editable draft. Select the current widget index using `sowb/widget-get` when several widgets share the document. A partial change passes through the field schema and the active widget’s own update routine. A supplied text value is filtered even when the supplied text matches what is stored. Existing text, checkbox representations and extension fields omitted from the request retain their values if the validator keeps those keys.

Within repeated fields, a key refers to the saved row at that key. Submitting an empty list clears the collection. Interactive editor saves still follow the displayed order. Patches are separate from ordinary full-form submissions, stay subject to draft permissions and post locks, and use the usual WordPress save for revisions and portable content.
## Titles on block widget screens

Opening an old widget leaves the document unchanged. Editing the block on **Appearance → Widgets** or in the Customizer records the plain sidebar title preference in block data. It is presentation state and does not pass into the widget form validator. An ordinary post keeps its heading. Blog, Recent Posts, Contact Form and Post Carousel retain their normal live headings in a sidebar. An extension can also ask for a live heading through `siteorigin_widgets_block_exclude_widget`. The saved sidebar copy uses the same title presentation.

The browser check is `npm run test:widget-areas` with the local WordPress browser test variables. Use a disposable English-language classic theme with the **block-based** widget editor and a visible sidebar named `sidebar-1`, or set `SOWB_TEST_AREA` to another visible sidebar ID. Use a local test administrator, no pending Customizer changes and no simultaneous widget edits. The test temporarily adds an Editor block and saves the sidebar locally on both screens. Its cleanup restores the initial widget and sidebar options. The test has passed on Vantage with the block-based editor enabled for Chromium, Firefox and WebKit.

## Classic widget recovery

On Appearance → Widgets in classic mode, the bundle can offer unfinished edits when WordPress replaces an existing form or when you reload the same tab. **Restore changes** puts the values back into the form. Review them before selecting **Save**. Recovered rich text opens in HTML mode. **Discard changes** removes the offer. A response to Save must match the values submitted for a later edit to be recoverable.

Recovery uses in-memory state and, at page exit, a one-use `sessionStorage` entry in that tab. The classic screen consumes it on the next visit and rejects entries older than five minutes. At most twelve edited widgets and 131,072 serialized characters are eligible. The server supplies opaque identifiers for the account, session, site, permissions and saved widget. A changed identifier prevents a restore. Navigation that preserves the document in the browser's back-forward cache keeps the form in memory. Disabled or full browser storage leaves normal editing and saving available.

Only eligible changed controls from built-in widget definitions are included. Forms for Contact, Maps, Lottie, global settings and newly unnumbered widgets are excluded. Credential and hidden controls, extension-only controls, unsupported complex fields and unresolved nested layouts prevent a changed record from being kept. Ordinary text and HTML can contain private material chosen by an author. On shared machines or sites handling sensitive content, use `add_filter( 'siteorigin_widgets_backup', '__return_false' );` to opt out. Page Builder, Gutenberg, the Customizer and other hosts keep their own recovery mechanisms.

`tests/classic-drafts.test.mjs` checks the handoff, sensitive fields, changed context, stale records, browser storage errors, maximum size and post-submit edits. `tests/extensions.php` checks a second WordPress account, capability changes, signature stability and asset selection. `npm run test:classic` covers visible recovery, opt-out, discard, saving after a delayed response and reading the saved values back.
## Existing Button and Contact click actions

Older Button widgets (including nested Buttons) and Contact submit controls can contain an `onclick` or `on_click` string. On a released 1.77.1 document with both values, the older `onclick` wins. Import keeps that behavior. An explicit change or reset in the new editor retires the old spelling. The **Saved click action** control appears only on a widget that already has a value. Unsupported plain text stays available for review and editing. To replace it, assign a **Button ID** and configure a site integration for that ID before clearing the field.

The public renderer recognizes one literal call from this table. Single and double quotes work. Identifiers, numeric IDs and argument shapes are checked again in a small local external script. The widget never outputs the saved statement or loads a provider library. With the provider already installed, these commands use its existing browser API. Review consent and data handling with the provider before enabling it.

| Integration | Supported stored example |
| --- | --- |
| Popup Maker | `PUM.open(314); return false;` |
| Calendly | `Calendly.initPopupWidget({url:'https://calendly.com/example/walk'})` |
| Google Analytics | `ga('send','event','Walks','click','Guide')` |
| Google tag | `gtag('event','click',{'event_category':'Walks','event_label':'Guide'})` |
| Meta Pixel | `fbq('track','Lead')` |
| Tag Manager | `dataLayer.push({'event':'walk'})` |

A popup ID is a positive decimal of up to nine digits. Calendly accepts one or two plain path components on its HTTPS host. The analytics label and tag metadata are optional. Event names begin with a letter and use at most 64 ASCII letters, numbers, hyphens and underscores. Labels use a limited plain-text alphabet. Additional options, sequences of calls and arbitrary JavaScript are inactive. A trailing `return false` cancels default behavior only after a recognized provider accepts the call. Missing providers and exceptions preserve ordinary links and native submit behavior. Keyboard users can trigger a URL-less Button with Enter or Space.

`siteorigin_widgets_onclick_allowlist_functions` may remove the lowercase names of supported integrations. Adding a name cannot register a command. The old switches `siteorigin_widgets_onclick_disallowlist` and `siteorigin_widgets_onclick_allowlist` cannot disable these limits. The old `siteorigin_widget_onclick()` helper intentionally returns an empty string. No click adapter loads for ordinary pages, unsupported actions, previews or saved public copies.

`tests/extensions.php` includes server contracts for both aliases, mixed fields, unrelated edits, explicit removal, nested Buttons and unavailable handlers. `tests/click-actions.test.mjs` covers the adapter with local test doubles. With a local browser fixture, run `SOWB_TEST_ACTIONS=1 npm run test:browser` to check editing, native behavior and keyboard activation with a content security policy that permits local script files only.
## Stock images

The [Image widget](https://siteorigin.com/widgets-bundle/image-widget/) and [Button icon](https://siteorigin.com/widgets-bundle/button-widget-documentation/) both expose Image Search. The picker is available only for an image field, with an uploader account and an authenticated WordPress endpoint on the current origin. Administrators can turn off both the picker and the request handlers using `add_filter( 'siteorigin_widgets_image_search_enabled', '__return_false' );`. An extension can also set `image_search` to a custom button label or `false` on an individual media control.

Opening the picker and typing stay local. Submitting a query, requesting another page or selecting a suggested keyword sends the term and page number through WordPress to SiteOrigin’s stock service over HTTPS. A result can request a preview from Pixabay. The browser sets the no-referrer policy before assigning the image address. Selecting a preview alone does not import it. **Import image** downloads a signed result and assigns the new WordPress attachment ID and URL. Ordinary Media Library selection and direct URLs remain available.

WordPress requires upload permission, a current form nonce, selection proof tied to the exact image, and edit permission on the attachment’s parent when one is specified. Requests are limited to the stock and Pixabay hosts, with HTTPS and no redirects. Imports are bounded by the smaller of 16 MiB and the site upload limit. Files over 40 megapixels, unrecognized file contents, missing results and unsupported formats leave the current selection unchanged. The upload keeps the source address without the query string. Check provider terms and licensing before importing a photo.

The tests use a synthetic service and a real local WordPress attachment. Run `wp eval-file tests/media.php --user=administrator` on a disposable local installation for file, cleanup, permissions, result and pagination checks. The focused browser test is `SOWB_TEST_STOCK=1 npm run test:browser`. It intercepts search, import and previews and verifies the same shared form inside another editor dialog, including a failed import and retry. The deployed provider still needs a live staging check for transport, returned hosts, licensing links and supported search results.
## Site Editor documents

WordPress uses separate REST controllers for templates, template parts and synced patterns. Each document can contain the common 1.x widget block and current individual widget blocks. The server builds a readable copy on save for eligible widgets. A parent with an audience condition keeps the underlying widget data without a public copy.

Template responses can contain new markup inserted by WordPress Block Hooks and resolved patterns. During that work, core can serialize a JSON object with consecutive numeric keys as an array. The bundle checks the final REST response against the matching stored template. It recovers the object shape only for corresponding saved widget data. WordPress additions, other plugins’ edits and the order of native siblings remain intact. A theme file with no database record has no previous source for this comparison.

The local administrator run of `tests/wordpress.php` exercises these entities through their own REST routes, including content-only fields, list results, title-only updates, repeat saves, native siblings, audience rules and modified attributes. The test removes its synthetic records and revisions.

## Existing video embeds in Editor blocks

Both generations of the SiteOrigin Editor block keep a supported saved video visible to signed-out readers of a published, public WordPress post. The Embed Blocker extension can still gate that video on consent. Media are third-party resources and visitors’ browsers may contact the player when it loads.

WordPress [filters block attributes at save](https://developer.wordpress.org/reference/functions/wp_pre_kses_block_attributes/). Widgets Bundle also applies the saving account’s HTML permissions when updating the text. Assigning a different post author during import, submitting other users’ posts and restoring revisions do not grant the current user `unfiltered_html`. The historical `siteorigin_widgets_field_allow_unfiltered_html` flag cannot override the capability check.

A player is eligible only in the public content of its own post, with identical stored Editor text and a post author still permitted to save unfiltered HTML. It must be a complete iframe with an HTTPS [YouTube player URL](https://developers.google.com/youtube/player_parameters) (including the privacy-enhanced host) or [Vimeo player URL](https://help.vimeo.com/hc/en-us/articles/30021987305873-How-do-I-embed-parameters-to-a-Vimeo-com-URL). Local [WordPress provider registration](https://developer.wordpress.org/reference/classes/wp_oembed/get_provider/) must also permit the service. Discovery is off. The renderer rebuilds the frame with validated dimensions, limited media permissions, a sandbox and the [recommended cross-origin referrer policy](https://developers.google.com/youtube/terms/required-minimum-functionality). Stricter sandbox and privacy settings remain in effect.

This is narrower than Widgets Bundle 1.x. Other frame origins, arbitrary HTML in a raw layout, direct widget calls, pattern-only references, previews, and saved copies for deactivation use normal post HTML filtering. Existing administrator-authored source stays editable. Use the Video widget or a dedicated provider block for other services and for embeds inside layouts. The offline checks exercise markup and permissions without requesting a player. Test actual playback and any required consent on staging.

## Site Editor regression test

Run `npm run test:site-editor` with the local browser variables above, a block theme and a disposable administrator account. Use `SOWB_TEST_BROWSER=firefox` or `SOWB_TEST_BROWSER=webkit` to change engines. The fixture creates one temporary, unreferenced template part using WordPress’s template API, opens the part directly in the Site Editor, saves only that entity, and deletes it after the run. It leaves existing theme templates and widget areas alone. Opening the Site Editor can dismiss its welcome guide on the test account.

The test uses nine widgets and two native paragraphs. It checks the initial requests, inert canvas links, nested icon picker, immediate save after visual typing, repeater order and field values after reopening. Data saved by a temporarily active extension must survive while the extension is absent, including a numeric-keyed object containing an empty object. The final front page check verifies editor scripts and styles are absent.

## Empty and older visibility settings

Review imported scheduled pages before generating disabled-plugin copies. A schedule with dates and an empty options group still applies. Explicitly disabling that schedule or clearing its current date takes priority over old fields. An empty role switch is off. A role list saved as a single selection can still restrict a document.

An active page or content visibility rule with unreadable settings is omitted from public widget copies and search projections. Repair the rule in SiteOrigin Premium, then refresh saved copies. No role, schedule or third-party metadata is deleted by the review. The same checks run on a Widgets Bundle-only site and when an older Page Builder installation does not recognize the saved shape.

## Editor filters, media URLs and shortcodes

The Editor uses the WordPress `widget_text` filter before paragraph formatting. It temporarily suspends the theme’s `do_shortcode` callback on that filter, restores the original priority, and runs shortcodes once after formatting. The same text is available to custom widget templates. Page Builder copy and cache operations, normal previews, and portable HTML do not call these live filters.

For an existing `[embed]` shortcode or a URL on its own line, the Editor uses [WordPress’s formatting rules](https://developer.wordpress.org/reference/classes/wp_embed/autoembed/). It can build a YouTube or Vimeo player locally when the site enables the WordPress provider. It keeps supported time offsets, the YouTube privacy host, Vimeo’s unlisted identifier and Do Not Track parameter. Local [audio](https://developer.wordpress.org/reference/functions/wp_audio_shortcode/) and [video](https://developer.wordpress.org/reference/functions/wp_video_shortcode/) attachments use WordPress players without preloading the media. The Editor leaves other URLs readable. It makes no server-side discovery or provider request.

Player support on a plain media URL differs from support for raw HTML. The narrow saved-frame checks above still apply to authored iframe elements. Site owners using other services should check staging and move unsupported players to their provider block. The fixture compares player markup only and does not stream external media.
### Contact verification on staging

Review the selected reCAPTCHA version and its matching site and secret keys. A single old checkbox means v2. A selected version with an incomplete pair remains unavailable. Turn the option off explicitly if you intend to accept messages without the check. You can move storage to the server with the [credential filter](contracts.md#contact-verification). Existing widget records remain unchanged until explicitly edited.

Run `wp eval-file tests/contact-services.php --user=administrator` on a disposable local WordPress install. This exercises two generations of the block, a synced pattern, another page using that pattern, visitor-facing REST views and authorized editor saves. The fixture creates and then deletes its own synthetic records, without sending any mail. WordPress HTTP calls use local replies. With the Akismet plugin active the suite also checks the [spam decision request](https://akismet.com/developers/detailed-docs/comment-check/) and both classifications. Tested with Akismet 5.7.2. The normal test suite covers a theme queue, two challenges, rejected clicks and changed fields before validation completes. Check production provider credentials, consent policy, email delivery and any other plugins that supply the same scripts on a separately configured staging site.
### Contact forms in Visual Composer and WPBakery

Widgets Bundle keeps the `siteorigin_widget_vc` shortcode registered when the other editor is unavailable. An inactive or unrecognized widget returns no editable parameter text. When a widget containing this shortcode is saved with a static copy, the parameter is omitted there. The original shortcode still stores its own settings in the WordPress source. If Widgets Bundle itself is removed, WordPress can display unprocessed shortcode text. Use the [read-only review](copies.md#check-wpbakery-pages-before-turning-off-widgets-bundle) to find possible references. Move private verification keys to server-managed storage, clear the old fields and review the source of older pages before turning off the shortcode handler. See [Contact verification](contracts.md#contact-verification).
