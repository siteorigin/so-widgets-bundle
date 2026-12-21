# Keeping older Widget blocks readable

Existing blocks can contain the widget settings alone. Their output disappears when Widgets Bundle is off. Version 2 normally includes a readable copy the next time someone saves the document. Administrators can also prepare missing copies on a staging site without opening each post in the editor.

## Review before writing

1. Back up the database, media and plugins. Test on a private staging clone with the expected theme and add-ons active.
2. Open **Tools → SiteOrigin Widgets saved copies**. Review the block widget areas and each document. **Eligible** counts known built-in blocks with settings and no body. The review reads block information without running widgets, executing shortcodes or generating previews.
3. Choose **Prepare saved copies** beside a document. Each choice covers that document alone. The block widget areas share one WordPress option, so they form a single target.
4. Compare the page with the plugin active and inactive. A readable copy can contain links, text and images. Live forms, queries and controls still need the plugin. Some widgets have no useful static output. Page Builder layouts require their own saved-copy workflow.
5. To undo, choose **Review snapshots** and then **Restore original**. When more than one tool touched a document, undo in reverse order. A later edit prevents restoration. Keep the backup for manual reconciliation.

A review does not expand a synced pattern into its host. Review the published pattern as its own document. The scan recognizes both the original generic Widget block and the named blocks. It preserves an existing body, Page Builder markup, code examples, unknown widgets, incomplete block trees and conditional content. Password-protected pages, visibility schedules, roles and visibility shortcode ranges receive no new copies. Existing saved content can still include earlier markup. Check its audience separately.

## Command line

Replace the account and post number with staging values. Commands without `--apply` are read-only. A batch review returns `items` and `next_after`. Pass that cursor as `--after` for the next batch.

```sh
wp siteorigin-widgets copies --user=admin --after=0 --limit=25 --format=json
wp siteorigin-widgets copies 42 --format=json --user=admin
wp siteorigin-widgets copies 42 --check="$review_check" --apply --user=admin
wp siteorigin-widgets copies --widgets --user=admin
wp siteorigin-widgets copies --widgets --apply --user=admin
wp siteorigin-widgets copies 42 --restore --user=admin
wp siteorigin-widgets copies 42 --restore --apply --user=admin
```

Set `review_check` to that record’s `check` value from the immediately preceding JSON review. A single document or the block widget areas can use `--check`. The dashboard sends this check automatically. Each application also checks the editing lock and the source bytes before writing. A changed target produces an error.

Explicit post IDs can be combined with `--widgets`. Use `--all` instead of IDs to select every matching editable document on this site. Each target has its own result. An error stops the affected write and gives the command a nonzero exit code. Earlier successful changes remain applied. Review counts describe eligibility before rendering. The `empty` count after a write reports eligible widgets with no static output.

## Persistence and tests

The original document is stored in protected post metadata `_sowb_saved_copy_source`. Block widget areas use the non-autoloaded option `_sowb_saved_copy_widgets`. The snapshot includes the prepared content digest. Restoration consumes a matching snapshot. Posts receive revisions where enabled. Writing uses a conditional database update to preserve unrelated bytes and bypass automatic reserialization. Clear any external page cache after changing copies. Changes to related media and plugin settings fall outside the snapshot.

`tests/copies.php` checks both database paths, including stale decisions, a concurrent edit during preparation, independent visibility changes, reactions to an editor lock, exact restoration, widget areas and the separate [downgrade snapshots](rollback.md). The Chromium suite checks the accessible review table, both dashboard operations, WP-CLI and public output through a real deactivation and reactivation.
