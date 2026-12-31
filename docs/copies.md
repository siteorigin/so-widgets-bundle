# Keeping older Widget blocks readable

Existing blocks can contain the widget settings alone. Their output disappears when Widgets Bundle is off. Version 2 normally includes a readable copy the next time someone saves the document. Administrators can also prepare missing copies on a staging site without opening each post in the editor.

If a widget extension is missing, a public copy can still be readable. The bundle withholds a previous copy when the widget contains recognized audience rules or a restricted nested layout. The original settings stay in the document. Reinstall the extension on a staging site to preview its current output. If all SiteOrigin plugins are off, WordPress can show older saved HTML without checking those rules. Review conditional pages before deactivation.

## Blog, Recent Posts and Post Carousel

The live widget follows the current selection and visibility of articles. When saving a copy, Widgets Bundle keeps the heading you wrote. An unfiltered list of posts can also point to your public posts page. A category, date range, custom query or restricted posts page can leave just the heading. Without a heading or suitable destination, the copy may be empty.

Individual article titles and links can go stale as posts change status. The new copies leave them out. Activation does not rewrite existing documents, and **Prepare saved copies** does not regenerate an existing list. If a page includes a previous list of article titles, check it on staging and save the containing document again with the widget enabled. For Page Builder layouts, review the saved layout copy separately.

## Review before writing

1. Back up the database, media and plugins. Test on a private staging clone with the expected theme and add-ons active.
2. Open **Tools → SiteOrigin Widgets saved copies**. Review the block widget areas and each document. **Eligible** counts known built-in blocks with settings and no body, plus blocks that need only gallery or Video URL encoding. The review reads block information without running widgets, executing shortcodes or generating previews.
3. Choose **Prepare saved copies** beside a document. Each choice covers that document alone. The block widget areas share one WordPress option, so they form a single target.
4. Compare the page with the plugin active and inactive. A readable copy can contain links, text and images. Live forms, queries and controls still need the plugin. Some widgets have no useful static output. Page Builder layouts require their own saved-copy workflow.
5. To undo, choose **Review snapshots** and then **Restore original**. When more than one tool touched a document, undo in reverse order. A later edit prevents restoration. Keep the backup for manual reconciliation.

A review does not expand a synced pattern into its host. Review the published pattern as its own document. The scan recognizes both the original generic Widget block and the named blocks. It preserves the text and destinations of an existing body, Page Builder markup, code examples, unknown widgets, incomplete block trees and conditional content. Password-protected pages, visibility schedules, roles and visibility shortcode ranges receive no new copies. Existing saved content can still include earlier markup. Check its audience separately.

## Check Gallery posts before turning off Widgets Bundle

Some themes read gallery shortcodes directly from saved text, including a widget’s settings. That can move a gallery out of a widget or show it even when the surrounding group is hidden. When you save the document, Widgets Bundle encodes the opening bracket in gallery shortcode names inside the block’s JSON. The Editor still receives the original text.

**Prepare saved copies** also offers this change for older named and generic widgets. The `gallery_settings` count identifies extra widgets where only the encoding changes. These include protected blocks and blocks with an existing body. Their saved HTML stays as it was. Check existing content separately, especially if you intend to disable the plugin. A review alone leaves the document unchanged.

## Check Video posts before turning off Widgets Bundle

Corp, North and Vantage can remove a link to a video that the theme has moved above the post. Unwind also looks inside the widget settings for the first URL. Saving a Video post with one of these themes active keeps those addresses inside the widget even when you later turn off Widgets Bundle.

Use **Prepare saved copies** to apply the same encoding to an older article. The `video_urls` count covers extra widgets where the URL encoding changes. The editor and browser recover the original address. A protected widget receives no new body. Only a saved copy whose fingerprint still matches gets the corresponding HTML encoding. Review any manually modified copies separately.

## Check WPBakery pages before turning off Widgets Bundle

Go to **Tools → SiteOrigin Widgets saved copies → Review WPBakery shortcodes**. The review lists the IDs of editable documents whose content or excerpt contains both the SiteOrigin widget shortcode and its settings parameter name. Choose **Review next documents** until you reach the end. A document containing sample code can also match. Review widget areas, custom fields and storage used by other plugins separately.

Widgets Bundle handles the shortcode even if WPBakery is inactive. Turning off Widgets Bundle itself can reveal raw settings in the original shortcode. Check matching documents before deactivation. Move old private form keys to [server-managed settings](contracts.md#contact-verification), remove the saved keys and convert remaining shortcode content to ordinary text and images where appropriate. Preparing block copies leaves original shortcode source intact.

Administrators can also run this read-only review through WP-CLI.

```sh
wp siteorigin-widgets copies --shortcodes --after=0 --limit=25 --format=json --user=admin
```

The `items` list contains document IDs only. Continue with `--after` set to the returned `next_after` until that value is null, even if one batch finds no matches. Each review stops after up to 1,000 source rows or after reaching the requested number of editable matches. It also yields between records if the operation exceeds half a second. The database reads at most 100 rows per query. A slow query or permission callback can take longer. The review stores no report, executes no shortcode and accepts no write or restore flags.

## Site and account changes

A review check belongs to the current site, account, operation and document or widget area. Generate a fresh review when any of those changes. Another authorized administrator may review an existing snapshot and restore it using their own check. Snapshots created by an earlier development build remain readable on their original site. Completed nested operations on a different site are kept separate, even when the posts use the same ID.

If an extension leaves WordPress on another site or switches user while preparing a write, the operation stops before replacing the source. A site switch is unwound only when the earlier site's context is still present on the stack. Widgets Bundle never changes the account back. Review the remaining documents as the intended administrator before continuing.

## Review changes to media access

A saved copy shows the media that were public when the copy was last generated. Making an attachment or its source private later does not rewrite existing pages. Review copies after changing an attachment or parent post’s visibility, password or Premium audience. **Restricted media in saved copies** flags recognized references inside existing widget content. In the command output, `restricted_media` is a subset of `present`. Preparing missing copies leaves those existing bodies in place.

When a warning appears, review the affected content in its editor and save it again with Widgets Bundle active. Visit the updated page as a guest and recheck the report before deactivation. A later restoration of an older snapshot can bring back media that are now private. Repeat the review after restoring.

During generation, WordPress attachment IDs take precedence over cached media URLs. The renderer omits a restricted attachment and its fallback without changing the stored widget settings or the active widget’s behavior. An imported ID with no record may still use its fallback. The check also recognizes WordPress image classes, local upload paths and sizes listed in attachment metadata. A matching filename suffix alone is insufficient. External URLs without an attachment ID, third-party embeds and custom storage locations may need manual review. This check does not change file access permissions or delete media.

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
