# Preparing an editor downgrade

Widgets Bundle 2 saves a readable HTML copy inside each widget block. Widgets Bundle 1.77.1 can render the widget data but expects an empty block in Gutenberg. It can report a validation error when it sees that HTML. Use the preparation tool **before** installing the old plugin if the site has saved widget blocks with version 2.

For an ordinary upgrade, plugin deactivation, or moving a staging copy to another machine, leave the saved HTML in place. Removing it means the widget can disappear from the page while the plugin is inactive. Converting to native WordPress blocks is a separate editing decision. The preparation tool never converts native blocks into widgets.

## Staging procedure

1. Back up the database, plugin files and media. Retain both plugin ZIPs. Stop editing and close the editors on the staging site.
2. While version 2 is still active, open **Tools → SiteOrigin Widgets rollback** as an administrator. Review the document titles, change counts and skipped blocks. Check block widget areas separately.
3. Choose **Prepare for downgrade** on each selected document. The screen requests a fresh preview if the content changed. It skips an active editing lock held by another user. WordPress keeps a private snapshot for each prepared document and a separate snapshot for block widget areas.
4. If Page Builder also needs a downgrade, prepare Widgets Bundle first, followed by Page Builder. Both plugins may own sections of the same post or widget area. Do not edit the documents between the two steps.
5. Review skipped blocks and test the earlier plugin on this copy. Check both the public page and Gutenberg. Avoid saving a page while investigating a validation warning.
6. To return to the precise version 2 document, reactivate the newer plugins. Restore Page Builder first. Then open **Tools → SiteOrigin Widgets rollback → Review saved snapshots** and choose **Restore snapshot**. A successful restore consumes its snapshot. If someone has edited the document since preparation, the restore stops. Reconcile those edits on a separate copy using your independent backup.

## WP-CLI

Replace 42 and 51 with staging post IDs. Substitute an administrative user for admin. Each command is a preview unless it includes `--apply`.

```sh
wp siteorigin-widgets rollback 42 51 --widgets --user=admin
wp siteorigin-widgets rollback 42 51 --widgets --apply --user=admin
wp siteorigin-widgets rollback 42 51 --widgets --restore --user=admin
wp siteorigin-widgets rollback 42 51 --widgets --restore --apply --user=admin
```

Use `--all` in place of the IDs for a site-wide post scan in batches. Add `--widgets` to include the WordPress block widget option. Use `--widgets` alone to handle only that option. Use `--format=json` to record per-document results. A failed target produces a nonzero exit code. Earlier successes remain applied. The operation is conditional per document and does not provide a site-wide transaction.

## What changes

The tool recognizes complete leaf blocks in both the original `sowb/widget-block` namespace and the per-widget names. It checks the stored hash of the generated body. For early unmarked 2.0 development builds, it compares the default widget's regenerated portable HTML. It preserves widget data, the opening block attributes, parent blocks and neighboring text. It leaves incomplete, unknown, self-closing or manually edited bodies alone. Counts of skipped blocks cover recognized paired widgets.

The protected `_sowb_rollback_v2` post meta entry stores the original content plus a digest of the prepared document. WordPress also receives before and after revisions where enabled. The non-autoloaded option `_sowb_rollback_widget_block` covers the entire block widget area option. The database update checks that the original content is still present. Changes in page metadata, attachments or other plugin settings are outside this snapshot. Clear any full-page cache and verify public output after changing plugin versions.

## Regression coverage

`tests/rollback.php` runs on an isolated loopback install. It checks incomplete and edited documents, mixed content, implicit previews, permission checks, stale changes, revisions, block widget areas and exact recovery. `tests/browser.mjs` runs the WP-CLI preview and both dashboard actions after converting a widget into native blocks.

In a local upgrade and downgrade trial, 1.77.1 reported all six widget blocks invalid on an unprepared 2.0 page. With preparation, both trial pages opened in 1.77.1 and again in 2.0 after restoration. All twelve widget blocks and both adjacent paragraphs were valid, and neither editor opened with pending changes. The trial covered the original generic block, Button, Headline, Editor, Image and Accordion.
