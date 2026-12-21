# Compatibility decisions from the 1.x history

This review used the local develop branch through the 1.77.1 release. The references below identify earlier fixes and explain which observable outcomes the rewrite needs to keep. They are short Git object IDs from this repository. Run git show with an ID for its complete context.

## Data and rendering

| Earlier changes | Why the behavior matters | Version 2 and its checks |
| --- | --- | --- |
| 7ff77f16, 444afbd5, c1c37c39 | A save could discard settings that had moved into a group. Older records also contain empty or JSON-encoded groups. | Legacy settings are interpreted before cleaning known fields. The history suite covers flat buttons, JSON groups, hero defaults and the older recent-post date key. |
| 64f70255, af4d485d, 9846b7f1, d7d3240d | Previews, copies and older page revisions can share a stylesheet. Removing it during preview breaks the live page. | Rendering uses shared static CSS and validated per-instance properties. It does not delete files. The WordPress suite exercises read, clean, render and repeat-save paths for all 28 widgets. |
| db6ecf90, ff1c7f5a | Extension template paths need to resolve inside their declared template directory, including platform-specific path handling. | The extension bridge compares canonical paths using the platform directory separator before the template-file filter. Built-in widgets render without PHP templates. |
| 3639df00 | Running a shortcode while generating a page mirror could persist an expiring form or duplicate an embed. | The editor leaves shortcodes unevaluated for mirrors, cache renders, previews and portable output. The history suite counts executions during those contexts and one front-end render. |
| 0d1e5d7f, fe5701a1 | A query can contain nested AND or OR groups and meaningful blank or zero meta values. | The query adapter handles nested groups and preserves both values. The history suite checks the resulting arrays. |
| 03fb4974, 7ec35dc6, 74ac8e81 | A zero numeric bound, a select default of 0 and a negative length are all valid. | Field updates and public schema descriptions share these distinctions. Both PHP suites exercise them. |
| 2206c8e1, 7cb41fa9 | Site tools need an active widget catalogue and a way to address nested widget blocks. | The catalogue, schema and post reader preserve stable identifiers. The WordPress suite checks discovery, post permissions, ambiguity, partial updates and native ability execution. |

## Gutenberg and editor state

| Earlier changes | Why the behavior matters | Version 2 and its checks |
| --- | --- | --- |
| 5b6e4dab, 291607c3, 06d5f089 | More than one space can open a valid block. One incomplete record should not prevent a neighboring block from being saved. | WordPress token offsets identify complete leaf widgets. The history suite covers mixed whitespace, an incomplete class and a non-object instance in the same document. |
| 42b623dc, 67612c59, 44beda33, 32b86e07 | Per-block anchors, classes and render flags must not leak into later blocks. | Local wrapper arguments and a finally block restore context. The history suite verifies a unique anchor and custom classes. |
| 150e18ca, de1e07ee, 991a9839, f69c06e6, a25d89fe | A delayed form snapshot or an unrelated preview can overwrite edits, move widgets or dirty a post when opened. | Controlled React values update block attributes on each edit. Preview responses never set widget attributes. The WordPress suite checks stable repeat saves and byte-preserving parent blocks. Browser checks reopen the saved post and compare the public text. |
| 1c445694, 7bc99544 | One widget’s font queue must not change another widget’s saved settings. | Version 2 resolves registered icon references while rendering and ships local font assets. The former block cache fields remain empty so older versions can rebuild them. The WordPress suite checks known and missing font families. |

## Widget-specific behavior

| Earlier changes | Why the behavior matters | Version 2 and its checks |
| --- | --- | --- |
| 3f403050, 7a65c57d, 09f5c9e7, 740c1855 | Failed contact submissions need to redisplay the original text and identify each missing choice. A numeric answer of zero must reach the recipient. | Separate redisplay values and mail values, numbered field names and same-page form submission avoid interpolating request URLs. The history suite submits a contact form with omitted controls, brackets, repeated spaces and a zero count. Mail is intercepted locally. |
| 0241402d, 75a26747 | Premium adds icons around accordion and tab titles. Saved client values must not take ownership of those slots. | The renderer clears both title slots before applying template-variable filters. The history suite verifies the distinction for each widget. |
| 2fca7f51, 464d3d79, ae8b21dd, c4f42bd5 | A blank or zero mobile height should inherit the desktop height. A zero desktop height should allow natural sizing. | Responsive slider properties omit zero-height overrides. The history suite checks both sliders and hero alternative text. |
| 9b60b06d, bc362f87, fef12371 | Instant carousel transitions and bottom-right controls are deliberate choices. Pagination must stay with the local catalogue. | Navigation uses bounded settings and native scrolling. The history suite checks zero duration and alternate controls. Front-end post queries run against WordPress. |
| edd07944, 9d5a3c0e, a9a0a3f4, 676cef3a | An enabled shape may be blank, external images may specify only a width, and each grid alt text must be exact. | The image adapter supplies a circular default and saves optional dimensions independently. History checks cover all three cases. |
| 361a1296 | Mobile masonry should inherit the last configured gutter, with explicit zero taking precedence. | The renderer resolves the cascade in device order. Both cases are tested. |
| 4e42d5a1, 73481c50 | Older addresses contain encoded ampersands, quotation marks and line breaks. | Each text setting is decoded separately before encoding the complete map options. History checks cover those characters and equatorial coordinates. |
| 6bfcbfdb, df947326, 40ab6f6e | An ordinary price size should not scale the original and sale prices. Web fonts can alter row heights after paint. | Price parts have separate styles. CSS subgrid aligns corresponding rows after font or content changes in supporting browsers. The history suite checks independent relative sizes. |
| 25249b14, a376b0f8, 26a8d77a | A bottom-aligned More link needs spacing even when it is the only text. Nested quotes should keep their internal margins. | The feature list uses independent gaps and restricts edge resets to direct children and edge list items. Browser checks include multiple columns and an incomplete final row. |
| 118adecc, 75fe15a7, 96506bf4 | Justified buttons should fill their column without changing other buttons on the page. A CTA can wrap at narrow widths. | The button and grid use locally scoped styles. The CTA uses flex layout. The WordPress suite renders each separately and together. |
| 7a858285, d9e27810, 375946f6, 61eb0a95 | Existing author headings, linked testimonial colors, Skype links and video poster behavior have intentional defaults. | Author and quote styles remain local, Skype uses the Microsoft symbol, and the video end behavior remains opt-in through the existing filter. The history suite checks poster signaling. |

The automated suites exercise these contracts on test data. Visual equivalence across every theme, the full range of third-party add-ons and live external provider accounts still require release testing.
## Extensions and other editors

| Earlier changes | Why the behavior matters | Version 2 and its checks |
| --- | --- | --- |
| a4e95a23, 5854ec44, d7d3240d, 8ebb8ca3 | External editors need recoverable errors, non-saving previews and a separate migration permission check. | The v1 forms, previews and permission routes remain available. The extension suite covers editor and anonymous requests, malformed values, missing widgets, nested previews and exception recovery. |
| 2b409637 | A block editor conversion left old Page Builder metadata that could replace an author's new widget blocks. | Compatibility with Page Builder 2 bypasses the old content filter for WB-only documents. Page Builder 3 owns the explicit choice of editor for mixed documents. WB preserves layout metadata on REST saves. |
| 1e91630e, af5f23ed, 529c35e0 | A change in cleaning rules invalidates cached assumptions. Cache extensions need to purge the page that owns a particular legacy stylesheet. | The signal includes the new contract version. Legacy file events trigger per-post purges only after resolving a real post ID. |
| f9e7f05e, 80a434da | A WooCommerce shop page can include a widget nested inside a group. | The extension suite exercises nested block detection. The shop renderer keeps archive searches, subsequent pages and password-protected content untouched. |
| 52b1f37c, b46445ce, bc02f54c, a6e540d7, ab5a0076, 942b05fb | Classic previews and search have separate authorization concerns. Editors need suggestions for posts they can read. Extensions must see empty result sets too. | Classic AJAX actions retain their nonce names. Post results are filtered by read access, and terms by taxonomy assignment capability. The extension suite checks registration and empty response filters. |
| dd1f8fac, 702a888b, c3b100b5, 9f8d33b5 | Field sanitizers may depend on a stored value. Single-argument internals cannot always receive another argument and zero is meaningful. | Extension tests register a custom field and widget. They exercise old-value scoping, callbacks, zero, nesting, companion fields and PHP templates. |
| 60490fdb, 7ec35dc6 | The media fallback and editor selection belong to the local field in a nested widget. | The PHP field factory and schema cleaner preserve the local keys. Tests cover nested media and editor field names. |
| 4fb10923, b9d537c8 | Widget settings in a post meta box should save with drafts and avoid losing existing data when another editor is used. | A shared React mount sends a scoped update. Tests save a draft with settings from two post types and verify the fields stay separate. |
| 8c1c1e18, cbcb5c04 | Author add-ons contribute markup at specific positions. A malformed date format in a Blog instance previously caused the entire page to fail. | Tests check action order, customized dates, fallback to the site format, optional manual-excerpt trimming and a filtered suffix. |
| 1f259a75, 710a8c12, 8a42bafd, c7b07cf1 | Existing image shapes should keep working through an upgrade. Add-ons can supply their own masks. Filtered style values must affect the style identifier. | Nine SVG masks support size, position and repeat. A registered shape resolves to a local file or a custom extension. The extension suite checks all nine files and the browser confirms a selected hexagon reaches the computed mask. |
| 538383b4, 56decbc1, fef12371 | Post carousels must observe a total cap separately from page size and avoid sending requests off-site. | Tests cover counts, offsets, partial pages and WordPress post context. Chromium loads a pair of additional pages up to the cap. The frontend accepts only same-origin URLs for its carousel endpoint. |
