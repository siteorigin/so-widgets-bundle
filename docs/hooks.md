# Extension hooks when moving from 1.x

This guide covers 50 names that appeared directly in the 1.x source and needed a separate check in 2.0. Most still run through shared PHP helpers, a dynamically chosen name or a registered listener. For the broader API, see [public PHP contracts](compatibility.md#public-php-contracts). Tests use the real WordPress action and filter registry.

## Forms, widgets and assets

| Hook | What an extension receives |
| --- | --- |
| `siteorigin_widgets_form_options` | Field definitions and the widget. Return the amended fields. |
| `siteorigin_widgets_settings_form` | The separate global settings form and the widget. Return the amended settings fields. |
| `siteorigin_widgets_instance` | The instance and the widget before live output. Return the instance. |
| `siteorigin_widgets_widget_banner` | The detected banner URL or an empty string, then the catalogue entry. Return an image URL using HTTP or HTTPS. The dashboard falls back to its icon. |
| `siteorigin_widgets_icons_fontawesome` | The starting icon map. A named provider at priority 10 supplies the packaged definitions. The picker, direct callers and live output use the same family. |

For the first three filters the generic result feeds the widget-specific filter, such as `siteorigin_widgets_instance_sow-button`. Use the second argument to identify the widget in the generic callback. A form customization alone does not grant permission to submit or publish its data.

The other bundled families also have direct providers at `siteorigin_widgets_icons_{family}`. Genericons retains an earlier definition on a key collision. The other families supply their own canonical definitions at priority 10. Use a later priority for replacements. See [public hook fixtures](../tests/fixtures/public-hooks.php) and [site switching](../tests/registration-network.php).

## Editor integrations

| Hook | Scope |
| --- | --- |
| `mce_buttons`, `mce_buttons_2`, `mce_buttons_3`, `mce_buttons_4` | Filter each toolbar's button names and receive the editor ID. |
| `mce_css` | Filter the comma-separated TinyMCE stylesheet URLs. |
| `media_buttons` | Receives the editor ID when media controls are enabled in an admin form and the user may upload files. Additional links and buttons are filtered for safe markup. Use enqueued scripts for interactivity. |
| `the_editor_content` | Filters the initial display text and receives the selected editor mode in a PHP TinyMCE field. An unchanged form retains the original value. |
| `attribute_escape` | `sow_esc_attr()` passes the escaped result and original source for both the normal and the named quote modes. |

See [rich editor extensions](compatibility.md#rich-editor-extensions), the [admin fixture](../tests/fixtures/rich-tools.php) and its [browser checks](../tests/rich-tools.mjs).

## Template filters

| Hook | First value and additional arguments |
| --- | --- |
| `siteorigin_widgets_accordion_render_panel_content`, `siteorigin_widgets_tabs_render_panel_content` | The rendered panel body, current panel and complete instance. Return the panel body. |
| `siteorigin_widgets_anything_carousel_render_item_content` | The rendered item body, current item and complete instance. Each item is processed separately in display order. |
| `siteorigin_widgets_accordion_scrollto_offset`, `siteorigin_widgets_tabs_scrollto_offset` | The initial scrolling offset of 90 pixels. Return a numeric offset. |
| `siteorigin_widgets_slider_wrapper_attributes`, `siteorigin_widgets_slider_overlay_attributes` | Attribute map, frame and resolved background. The `class` and `style` entries start as lists. Add individual class names and safe CSS declarations. The resolved background's opacity is a fraction. |

For layout content in a saved public copy use `siteorigin_widgets_accordion_portable_panel_content`, `siteorigin_widgets_tabs_portable_panel_content` or `siteorigin_widgets_anything_carousel_portable_item_content`. Each receives an empty initial string followed by the row and instance. A missing provider leaves the layout body empty. The hidden text field and live layout renderer stay unused.

## Template actions

These actions place the HTML printed by the callback into the template. For a single-argument action, the argument is the prepared widget instance unless specified below.

| Hooks | Position and arguments |
| --- | --- |
| `siteorigin_widgets_cta_before_wrapper`, `siteorigin_widgets_cta_after_wrapper` | On opposite sides of the complete Call To Action text and button wrapper. |
| `siteorigin_widgets_sow-video_before_video`, `siteorigin_widgets_sow-video_after_video` | Around the live video. Public saved copies omit these actions. |
| `siteorigin_widgets_contact_before_submit`, `siteorigin_widgets_contact_after_submit` | Around the submit control. The second argument is false initially or a feedback array with status and validation errors after submission. It excludes the submitted answers. |
| `siteorigin_widgets_author_box_before`, `siteorigin_widgets_author_box_after` | Outer author content. |
| `siteorigin_widgets_author_box_avatar_above`, `siteorigin_widgets_author_box_avatar_below` | Around the displayed avatar. |
| `siteorigin_widgets_author_box_description_above`, `siteorigin_widgets_author_box_description_inline`, `siteorigin_widgets_author_box_description_below` | Above the description, beside the name or below the description. |
| `siteorigin_widgets_author_box_description_bio_before`, `siteorigin_widgets_author_box_description_bio_after` | Around the biography. |
| `siteorigin_widgets_blog_output_before`, `siteorigin_widgets_blog_output_after` | Around the live Blog output. The argument is the widget's **settings** array. |
| `siteorigin_widgets_recent_posts_title_before`, `siteorigin_widgets_recent_posts_loop_before`, `siteorigin_widgets_recent_posts_loop_after` | Before the title, then on opposite sides of the live list. |
| `siteorigin_widgets_recent_posts_item_start`, `siteorigin_widgets_recent_posts_item_end` | Inside each list item, with WordPress's current post set to that item. |

Classic mode suppresses an empty first page after query filters have run. A request past the final page may still expose navigation back to available posts. The [listing tests](../tests/fixtures/listing-hooks.php) check both paths. [History tests](../tests/history.php) cover the surrounding actions and the current post.

## Cache notifications

* `siteorigin_widgets_stylesheet_added` and `siteorigin_widgets_stylesheet_deleted` remain inputs for external stylesheet generators. Pass the stylesheet name. The added action also accepts the instance and a third boolean indicating a completed write. Core widgets render with packaged styles and per-instance properties, so their ordinary rendering emits no synthetic file events.
* The cache adapter calls `litespeed_purge_post` with the post ID for targeted changes and `litespeed_purge_all` without arguments for site-wide invalidation when LiteSpeed is detected. A blank filename never requests a full purge. See [cache service tests](../tests/cache-services.php).

## Retired calls

* `siteorigin_widgets_field_allow_unfiltered_html` previously let an extension skip recursive field sanitization when the user lacked the `unfiltered_html` capability. Current save and render rules still apply when an older extension returns true. Register structured controls or use the supported media fields. See [editor embed checks](../tests/fixtures/editor-embeds.php).
* `siteorigin_widgets_onclick_allowlist` and `siteorigin_widgets_onclick_disallowlist` inspected inline script strings. Version 2 recognizes a small set of declarative tracking actions. `siteorigin_widgets_onclick_allowlist_functions` can narrow those providers. Unknown expressions remain editable and inert. See [click action checks](../tests/fixtures/click-actions.php).
* `wpml_object_id` was a probe for bypassing reused block HTML on translated pages. Blocks now render in their current language without that HTML cache. The scoped WPML adapter uses `wpml_switch_language` and restores the previous context after rendering. The [extension suite](../tests/extensions.php) exercises this integration with a simulated provider. Run a translated site on the installed WPML version before rollout.
