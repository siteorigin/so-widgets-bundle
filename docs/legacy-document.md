# Editing a page with Premium 1 and Widgets Bundle 2

Premium 1 uses a widget for its post settings. Earlier Widgets Bundle versions gave unnumbered forms a number (5a2b0181) and asked the widget for fields by form type (6fe069af). Premium 1 reads the first numbered group as individual controls and reconstructs an instance from its active schema. Its history explains two important cases. Missing values sometimes mean that an editor cleared a control (70c0994b in Premium). An unchecked nested toggle needs a persistent closed state (51803b58 in Premium).

The new editor submits one JSON document. Sending it in an unnumbered widget input caused the original Premium callback to skip it. Putting it in the first numbered group would make that callback interpret the entire document as one unrelated field.

## What happens on save

Only the original Premium metabox gets the `soprem-document` input. The newer Premium release understands that field directly. The original release still checks its own nonce and announces the save. Widgets Bundle listens for that event, checks the post, account, site and a second nonce scoped to the page, then validates the values against the active form. The original numbered form stays with its owner.

The server keeps inactive settings out of the form and merges changes into the stored record. Lists can shrink or be emptied. Nested sections keep their unedited children. An edit to `custom_body_class.body_classes` leaves the unrelated singular `body_class` alone. No background conversion runs on activation.

## Add Custom Layout

The original Premium importer has its own controls. It hides the content editor while the user chooses a source. On this screen only, the Bundle supplies the two localized buttons and the [autocomplete field](contracts.md#autocomplete-fields) before Premium attaches its callbacks. Selecting a page or manually entering a post ID leaves the source unchanged. **Import Layout** loads it into the current editor. **Skip Importing** opens a blank editor. Neither path writes a new document rule.

Use `SOWB_LEGACY_UI=1` with `npm run test:legacy-premium` on a disposable installation with the original Custom Layouts add-on active. The browser test searches for a private source as its author, imports two cells, checks the source and exercises Skip in a separate draft. Premium 1.74 requests the layout from Page Builder. Later versions use Premium's own endpoint.

## Repeating the checks

Use the disposable WordPress installation described in [the upgrade checks](compatibility.md#older-premium-with-the-new-widgets-bundle). The command `npm run test:legacy-premium` exercises the live metabox in an administrative WP-CLI request. It creates and deletes its own draft. Checks cover malformed JSON, a mismatched page, missing permissions, a late change of account, unrelated extension values, first saves, explicit clears and nested toggles.

For a browser check, save two classes in the **Advanced** section of **SiteOrigin Premium**. Reopen the page and clear them. Repeat in the block editor using **Meta Boxes**. Confirm that the classes were removed and that the existing visibility settings stayed intact. Refresh open editors after changing plugin versions so their controls match the installed server code.
