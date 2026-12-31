# Interoperability data

The schema directory describes the public form fields available from the 28 widgets registered in a clean installation of Widgets Bundle 1.77.1. These JSON documents record identifiers, input types, presentational labels, option values, constraints and defaults. They contain no PHP callbacks, JavaScript, stylesheets or template code. Dynamic choices such as taxonomies must be resolved on the site where the widget is edited.

The icon maps associate persisted icon names with the glyphs of their respective typefaces. Font binaries are the corresponding original third-party resources. See assets/fonts/licenses.txt for attribution. They do not require any of the former widget implementation at runtime.
## Map extension controls

`siteorigin_widgets_template_variables_sow-google-map` has two shapes. Interactive templates receive `map_id`, `map_data`, `fallback_image_data`, `map_consent`, `map_consent_notice`, `map_consent_btn_text` and `consent_background_image`. Change `map_data.mapName`, `map_data.mapStyles`, marker positions or directions before browser conversion. The template retains the stored entity encoding and travel mode casing. The client receives plain locations and the provider’s enum values. `map_id` is the suffix of the canvas ID. A cloud map ID comes from `settings.map_id`.

Static templates receive `src_url`, `destination_url`, `new_window`, `fallback_image_data` and `breakpoint`. A custom static source replaces Google’s generated request and receives no automatically appended API key. The browser waits for consent where configured and downloads the static image only when needed. A saved copy retains the configured public image and address link. It omits all client settings, static provider URLs and consent controls.

The `siteorigin_widgets_google_maps_widget_styles` filter receives a map descriptor containing `styles` and `map_name`, followed by the current instance. Add consent settings through `siteorigin_widgets_settings_form_sow-google-map`. The map canvas emits a bubbling `sowb:map` event after consent and provider initialization. Its detail contains the map, an optional center marker, an abort signal tied to the canvas lifetime and a `recenter` function.

```js
document.addEventListener('sowb:map', (event) => {
	const { recenter, signal } = event.detail;
	event.target.querySelector('.garden-location')?.addEventListener('click', () => {
		recenter({ lat: -33.988, lng: 18.431 });
	}, { signal });
});
```

The method updates the map and its configured center marker. It accepts finite latitude and longitude values in degrees and returns false for invalid coordinates or a removed canvas. Browser fixtures exercise both legacy and advanced markers, independent of an external API key.

With Premium 1.x Map Styles enabled, an interactive map with “Center on user's location” checked offers a **Use my location** button after the map loads and any required map consent. Only pressing the button asks the browser for a location. A denied request leaves the configured center intact and allows another attempt. The browser needs to support geolocation, usually over HTTPS. Current Premium supplies its own button. Static maps and saved copies have no location action.

Premium 1.x Contact Form location fields keep the same numbered answer names as the other controls. With a map key and “Show Google Map” enabled, the button previews the address in its own field. Configured consent text and button labels appear before the map loads. Pressing **Use my location** or moving the pin puts coordinates in the editable answer. Typing a new address closes the previous preview. Only the form’s submit button sends the answer to the site. The preview uses the map and geocoding services and leaves address entry manual.

## Automatic Author Box and Related Posts

Premium 1.x can add an Author Box or a Blog widget to every post. Disabling one of these widgets leaves the article and the other add-on available. Re-enabling the widget restores the saved settings. An Author Box also skips unavailable Recent Posts and Social Media Buttons children independently.

The original Premium callbacks retain their positions on `the_content`. When a required widget is unavailable, reading that add-on’s form with defaults during its registered priority returns an empty `widget` value. This applies at priority 11 for Author Box and 13 for Related Posts. The stored option, editor settings and reads outside that priority retain the configuration.

## Numbers and image shapes

A direct Number field returns a float for a valid entry, an empty string for an omitted entry and false for invalid input. Signed limits apply before the optional absolute value. A numeric zero constrains the range even when the opposite limit is blank.

The Image Shape field uses the named choices from `siteorigin_widgets_image_shapes`. A blank selection defaults to a circle. When an extension providing a saved mask is absent, an unrelated update preserves the original name. The public image has no mask until the shape returns or the editor selects another one. The name alone cannot select a file.

## Multiple media

Use `type => 'multiple_media'` or `'multiple-media'` for a list of Media Library attachment IDs. The standalone PHP input submits one comma-separated value under its original name. Widget forms accept that value or a stored array. Positive IDs keep their order and repetitions. Missing files retain their positions and can be moved or removed by ID. A structured draft patch addresses numeric positions like other partial updates. An explicitly empty list clears the selection.

Set `choose` and `update` for the two picker labels. `thumbnail_dimensions` accepts a width and height in pixels. Set `title` to false to hide titles under available thumbnails. An optional `repeater` with `field` and `setting` appends items to the specified rows instead. A repeater button has no separate value. The Media Library requires the current user to have upload permission.

## Order and date ranges

The standalone `order` control submits comma-separated option keys under its original PHP name. Widget updates accept the same string or an ordered array. They trim whitespace and remove unrecognized names while retaining positions, repetitions and partial selections. The Headline widget honors this order when rendering. The editor also recognizes a JSON list or a numeric-keyed JSON object from an intermediate Widgets Bundle 2.0 form.

For a `date-range` field use `date_type => 'specific'` with `after` and `before` in `YYYY-MM-DD` format. Invalid dates clear the affected boundary. Use `date_type => 'relative'` with `from` and `to` objects containing a nonnegative `value` and a `unit` of `days`, `weeks`, `months` or `years`. A new relative end defaults to one day. A saved zero remains valid. Standalone PHP controls submit JSON strings and structured fields can keep arrays. The posts query editor also accepts hours in its own relative date setting.

## Posts fields

Use `type => 'posts'` for a post query. The standalone PHP field submits one URL query string. Reopening a saved string preserves the original encoding, including the nested `additional` query. Structured widget forms can keep an array or a JSON string. Filters and counts use the same underlying query reader.

Set `post_types` to a list of public type names to limit the chooser and suggestions. Include `_all` to offer All public types. A chooser limited to pages uses `page` for the initial search and count, and writes the type with the first explicit query edit. A temporarily unavailable type remains in the saved data until the editor replaces it. Advanced query parameters can select other public types. Apply any additional access policy in the server-side query handler.

Set `show_count` to false to skip counts or `posts_limit` to true to enable the cap. The `fields` and `query_fields` settings accept labels, options, default values and `remove` overrides.

## Autocomplete fields

Use `type => 'autocomplete'` in a widget form for a text field with a search control. Set `source` to `posts` (the default) or `terms`. Optional `post_types` is a list of public post type names. For terms, the list limits suggestions to assignable taxonomies registered to those types. The default `multiple` setting allows several choices in display order. Set it to false to replace the current choice when selecting another result. In both modes the saved value is a string, for example `35,42` or `category:coast,post_tag:harbour`. The raw value stays editable when a saved item becomes unavailable.

Search requests use the site's authenticated `so_widgets_search_posts` or `so_widgets_search_terms` AJAX action after the search box receives focus. Use `ajax_data` for extra named, public scalar parameters. The editor owns the action, nonce, post ID, post types, query and language. Keep credentials and private values out of the field definition. A provider handling a request before the default callback must verify the `widgets_action` nonce in `_widgets_nonce` and check capabilities for the destination and each source.

The direct PHP control keeps `.siteorigin-widget-field-{name}` and `.siteorigin-widget-autocomplete-input`. Choosing a suggestion in this adapter updates that same submitted input and dispatches bubbling input and change events. For an embedded React form, use `SiteOriginWidgets.Fields` with a controlled `onChange` as for the other field types. The host needs no second form.

## Conditional editor fields

A `siteorigin.widgets.fieldVisible` JavaScript filter receives the visibility decision and a context containing `slug`, `name`, `field`, `path`, `root` and `sibling`. Paths include the current field name. Calling `sibling('style_method')` reads from the same section or repeated item and falls back to the local field default. Hidden metadata stays hidden. Changing the visibility of a control leaves its stored value intact.

```js
wp.hooks.addFilter('siteorigin.widgets.fieldVisible', 'my-site/map-option', (visible, context) => {
	if (context.slug === 'google-map' && context.name === 'trail_color') {
		return context.sibling('style_method') === 'custom';
	}
	return visible;
});
```
## Editor form snapshots

`window.sowbForms` is available to widget editor extensions. Pass a form element, a jQuery wrapper, or the specific dialog which contains the form. The getter returns a detached record with the control defaults and extension fields. A snapshot is for reading editor state. For an untouched historical document, continue using the stored instance to preserve the difference between an omitted value and a default.

- `getWidgetIdBase(form)` and `getWidgetFormValues(form)` read the current form synchronously.
- `registerFieldFlusher(type, callback)` registers a reader for each mounted field of that type. It receives its own field and the caller’s options. With jQuery available the field is wrapped. Return a promise for any unfinished work. Register a unique control type to leave the built-in TinyMCE reader in place.
- `await flushWidgetForm(form, { signal })` waits for registered readers. An optional abort signal cancels the wait when a dialog is dismissed. Readers should observe the signal before publishing a late change.
- `await getWidgetFormSnapshot(form, { signal })` waits, then reads the form. If a different widget has replaced that form the result is undefined.
- `setWidgetFormValues(form, changes)` updates declared controls through the host’s change handler. It merges sections, preserves unmentioned fields and replaces an explicitly supplied list. Select a preset through the editor to apply its coordinated values.
- `validateFields(form, false)` returns the extension and required-field result without asking whether to save. The normal dialog path honors a `sow_validate_widget_data` veto. Empty required controls permit a separate confirmation where supported by the host.

The WordPress canvas and parent editor share the readers. The visual text reader ignores incomplete initialization and never replaces a saved value with the empty contents of a failed TinyMCE instance. Selection markers are removed from visual edits only. An untouched HTML tab preserves its source.

If a visual editor fails to start, the field switches to HTML. Choose **Visual** to try again with any changes made in HTML. Widgets Bundle makes no automatic retries. Closing a field or switching modes releases its WordPress media target and keeps an editor selected elsewhere active.

## Select field aliases

For a single select, add a `value_aliases` map of older stored values to current option keys. For instance, `array( 'backward' => '-1', 'forward' => '1' )` lets a legacy Lottie animation display the matching direction. The PHP and React editors ignore the alias if the old key still exists or the new key is unavailable. A new import writes the canonical key. A value supplied unchanged to `update( $new, $old )` retains its original spelling.
## Media in public copies

Use `SiteOrigin\Widgets\PortableMedia::restricted( $attachment_id )` to test a known attachment against its status, password and Premium document policy, including the parent post. An empty or missing ID allows an authored fallback. Existing non-attachment IDs and restricted attachments reject their cached fallback. The active renderer keeps its own display rules.

For authored HTML, `PortableMedia::markup( $html )` removes identified restricted media sources while keeping unrelated content. Continue to sanitize the HTML for its output context. `PortableMedia::blocked( $urls )` accepts a list of URL strings and returns a map keyed by exact input URLs that have confirmed, restricted local owners. `PortableMedia::allowsUrl( $url )` handles a single URL. Use these helpers for public copies and administrative review. They do not contact remote hosts or change file permissions.
## Upload lookups during a saved copy

A layout renderer can call `SiteOrigin\Widgets\UploadLookup::withAttachments( $ids, $render )` around a single public copy. Supply a list of known positive Media Library IDs and a callable that returns the finished copy. The callback runs once. The helper waits for a local upload in rendered output before checking file ownership. It never fetches image URLs and never keeps results across independently rendered copies. Nested calls and exceptions restore their caller’s context.

The lookup verifies exact file paths and registered intermediate sizes together. Multiple attachment records can share one physical file. An explicitly restricted attachment ID stays hidden. An independently authored URL can still refer to a public owner. Changes to the attachment file, registered sizes, post cache or multisite blog reset the owner index. Current attachment and parent visibility are checked on each use.
## Image template filter order

`siteorigin_widgets_image_attr` receives source metadata, the prepared instance and the image widget. The metadata includes `src`, any known dimensions and responsive candidates. A later `siteorigin_widgets_image_args` call receives the complete template arguments, the same instance and the same widget. Use `attributes` for the image and `link_attributes` for the anchor. A custom source can also replace `srcset` and `sizes` to keep the browser’s choices consistent. The final widget hook remains `siteorigin_widgets_template_variables_sow-image`.

WordPress chooses loading priority during final attachment rendering. Its decision may add the automatic `sizes` prefix in supported versions. The normal frontend avoids a redundant source resolution when no extension inspects the early image values. Imported missing IDs keep an explicit fallback URL. Visibility exclusions for saved copies still take precedence.
## Carousel item templates

Post Carousel and Anything Carousel expose an absolute `settings.item_template` path in their template variables. A local PHP theme receives the complete item list once per page, with `$this` bound to the widget and `$settings`, `$instance` and `$args` in scope. Post Carousel supplies a WordPress query in `$settings['posts']`. The total count is in `$settings['attributes']['item_count']`. Anything Carousel supplies `$settings['items']`. Read the controls JSON for the actual loop setting.

A Post Carousel extension can replace the first list through `siteorigin_post_carousel_item_template` and later pages through `siteorigin_post_carousel_ajax_item_template`. The second filter receives `tpl/item.php` and the stored instance. Return the default unchanged or select an absolute local PHP path from a registered theme or plugin. You can wrap the built-in list by including `SOW_BUNDLE_DIR . 'widgets/post-carousel/tpl/item.php'` or `SOW_BUNDLE_DIR . 'widgets/anything-carousel/tpl/item.php'` inside your template.

The file choice belongs to the PHP provider. Later pages resolve it again independently of saved page content and browser requests. Public deactivation copies use plain markup without invoking the theme.
## Detaching a synced pattern

WordPress can replace a pattern or template part with its inner blocks, dropping settings on the original reference. When a single widget can carry the same visibility rules, Widgets Bundle moves those rules onto it. If rules conflict or cover several blocks, the editor keeps the pattern connected and explains why. Edit the source pattern or make a separate copy with the intended audience before replacing the reference.

For a saved pattern containing widgets, the WordPress REST response can include `siteoriginCanDetachWidgets` alongside the raw content for someone allowed to edit it. The value is true only for a published pattern with no password and no document-level audience. Without this confirmation the editor keeps the pattern connected. Pending changes to Draft, Private or password protection also keep the pattern connected and exclude it from the editor’s SEO analysis, even while WordPress still shows the published record. The editor reads the already loaded record. It makes no new request during Detach.

A template part supplied by a theme file can be detached without a stored publication status. If the Site Editor has loaded a restricted part or the user has marked it as a draft, Widgets Bundle keeps the reference connected. Returning an otherwise public part to Published enables Detach again without saving the temporary status.

The check follows the controlled blocks in a mounted reference. Ordinary insertions, pasted JSON, changes to neighboring blocks and sources without Widgets Bundle blocks keep their native behavior. When Page Builder sets `window.SiteOriginPanels.preservesDetachedLayouts` to true, it handles references containing a Layout, including references shared by both plugins.

## Extension data and notices

The form bridge supports the following calls in the normal editor and the WordPress canvas.

- `getContainerFieldId(field, type, selector)` reads or assigns the nearest matching container’s identifier. Repeater and widget containers have separate sequences.
- `getWidgetFieldVariable(widgetClass, elementName, key)` reads a field’s declared `javascript_variables` or its PHP `get_javascript_variables()` result. Use the real bracketed element name. Repeater rows share their field definition.
- `fetchWidgetVariable(key, widgetClass, callback)` loads the widget’s public editor data through the authenticated WordPress endpoint. Calls in progress share one request per widget. Later reads can invoke the callback synchronously. Missing values return `undefined`.
- `displayNotice(container, title, message, buttons, before)` inserts an accessible notice above a field or at the start of the container. Use plain text, and a list of objects with `label`, optional `url` and optional `callback`. The callback receives the notice as a jQuery object when available, otherwise a native element.

Declare only data intended for editors. Keep private server settings and stored post-specific values out of JavaScript variable providers.
## Selecting an existing page

A link control can use `readonly: true` to keep the destination input read-only while allowing search, selection and removal. Set `single: true` and `post_types: ['page']` to show one page reference and its title. The optional `published_only: true` also excludes password-protected and unpublished targets. Existing URLs and bare IDs remain until an editor chooses another destination. A new choice uses `post: ID`.

The authenticated links endpoint accepts `postTypes` as a comma-separated list, `publishedOnly` as a boolean, and `selected` as a single positive identifier to resolve the current choice. These controls narrow suggestions for the editor. Continue to check eligibility where the destination is used, especially for pages whose status can change later.
## Layouts in panels and carousel items

A selected layout can retain earlier text in the editor. When a layout add-on is unavailable the widget keeps the item title and displays no body. The inactive text and layout remain in the block for future editing.

Live providers receive the usual content hooks. For a selected layout, supply static HTML using `siteorigin_widgets_accordion_portable_panel_content`, `siteorigin_widgets_tabs_portable_panel_content` or `siteorigin_widgets_anything_carousel_portable_item_content`. Each receives an initially empty body, the item and the widget instance. Preserve audience and media restrictions, and avoid executing shortcodes, private requests or a live Page Builder render in a public copy. Plain text items continue to use their normal text hooks.

## Slider frame metadata

The `siteorigin_widgets_template_variables_sow-slider` filter receives a `frames` list. Each entry includes `custom_height` with the desktop measurement or zero and `link_attributes` with the target and relation for a new window. A theme can change a single frame's height, add link metadata, set an accessible name or assign a gallery class here. The live anchor retains `sow-slider-link` for navigation. A saved copy keeps the ordinary destination and accessible name and omits runtime `data-*` attributes. Classic styles cap foreground images at their original Media Library height.
## Password controls in extensions

Use `'type' => 'password'` for a private control. Widgets Bundle removes its default from the public editor definition, including copies in enclosing defaults, repeated rows and presets. For active widgets, WordPress Abilities also omit these fields from their descriptions and returned values. A structured patch cannot change them.

Settings in the Widgets Bundle dashboard and its post metaboxes have a separate saved record. The editor leaves existing passwords blank. Leaving the control blank or omitting it keeps the current value. Entering a replacement sends it through the registered validator. Removing a repeater item removes its password. Duplicating an item starts with empty password controls, even when you just typed a replacement.

For these forms only, each saved row containing a password control has a temporary `_sow_password_row` reference. Keep it with that row when reordering items in a custom editor or sanitizer. It is never saved. Reusing an identifier or submitting an out-of-date row leaves the previous collection intact.

A password written into a post or widget instance can remain in source, revisions, exports and backups. Keep service credentials in a server-side setting or key store where possible. If an extension is absent, its declarations are unavailable and a field with an arbitrary name cannot be recognized by type.

## Contact verification

The optional `siteorigin_widgets_contact_recaptcha_secret` filter selects a secret at verification time. It also runs when determining whether the form has a complete key pair. The initial value is `null`, followed by the trimmed public site key and `v2` or `v3`. Return `null` to use the saved setting, a non-empty string for a server-managed key or an empty string to make that configured pair unavailable. Confirm both the public key and the version before supplying a credential. Keep the callback local and side-effect free.

For example, a small site plugin can read a deployment-specific environment variable. Replace the example public site key with the one assigned to the site.

```php
add_filter(
	'siteorigin_widgets_contact_recaptcha_secret',
	static function ( $prior, $site, $version ) {
		if ( null !== $prior || 'v3' !== $version || 'your-public-site-key' !== $site ) {
			return $prior;
		}
		return (string) getenv( 'SITE_RECAPTCHA_V3_SECRET' );
	},
	10,
	3
);
```

The override never changes the widget, post content, editor response or stored key. Clearing a saved key requires an explicit edit. Old revisions, reusable patterns, exports, backups and earlier copies of the widget may still hold that value. Rotate an old key with its provider when moving to server-managed storage.

A configured version needs its own pair. Switching from v2 to v3 cannot combine keys across versions. Disabled challenges remain off even on a form with previously saved credentials. The server checks the response status and confirmation and, on v3, the `sowb_contact` action and score. The existing `siteorigin_widgets_contact_recaptcha_threshold` filter defaults to 0.5.

## Optional viewer controls

WordPress can inline small stylesheets. Count both linked and inline styles when checking a visitor page. The Headline, Blog and Video widgets load the shared script when their filtered output needs FitText, interactive listings or custom playback. Native playback, plain headings and static grids keep their styles without loading that script. A request from another widget still applies to the whole page.

Extensions that insert controls after page load can call `\SiteOrigin\Widgets\Assets::frontend( 'headline' )` before WordPress prints footer scripts. Use the slug of the widget being inserted. AMP requests still omit the script.

## Legacy stylesheet cache events

A theme or earlier widget implementation may still publish `siteorigin_widgets_stylesheet_added` and `siteorigin_widgets_stylesheet_deleted`. The first argument can be a handle ending in `-{post_id}` or a filename ending in `-{post_id}.css`. With cache compatibility enabled, a valid, existing post ID selects a single-post purge. Placement metadata has no bearing on the page ID. The `siteorigin_widgets_stylesheet_cleared` event requests a global purge.

Widget styles in 2.0 ship as small static assets and instance rules. A widget update does not remove a legacy stylesheet on disk or send a deletion event for a file it did not delete. Use the normal WordPress save hooks to observe post or widget changes. The standalone integration test loads its own in-process observers and refuses to run when it detects active providers.
## Searchable choices

Set `select2` to `true` on a `select` or `multi-select` field to request search. A plain search input narrows the adjacent native select locally. The original option identifiers and `multiple` behavior are unchanged. Enter picks the only matching single choice. Escape clears the search. Editing a filtered multi-select retains selections outside the result list.

The direct PHP renderer and React controls keep valid extension-provided `input_css_classes` and add `sow-select2` once when enabled. The bundle does not load jQuery Select2. Extensions needing that library’s own methods or events should own those dependencies and use their own field renderer.
## Removing private widget parameters from copies

Call `SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( $text )` on read-only or portable text where shortcodes must not run. It removes parameterized `siteorigin_widget_vc` tags with a `so_widget_data` field, including encoded brackets, and preserves surrounding words and material between paired tags. It does not render the widget, modify the saved document or process other shortcodes. Continue escaping the result for its final output context.
