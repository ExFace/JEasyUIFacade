# Slick Gallery in jEasyUI

[EuiImageGallery](../../Facades/Elements/EuiImageGallery.php) connects the gallery to jEasyUI panels and dialogs. See Core's [Slick Gallery guide](https://github.com/exface/core/blob/1.x-dev/Docs/developer_docs/Facades/Common_JS_libraries/SlickGallery.md) for gallery behavior and regression checks, and [File uploads](https://github.com/exface/core/blob/1.x-dev/Docs/developer_docs/Facades/Common_JS_libraries/File_uploads.md) for shared upload configuration and helpers.

## Upload integration

- Instant uploads use the configured action through jQuery AJAX. The request's XHR forwards upload progress to the gallery.
- Deferred uploads use the configured `upload_edit_popup` inside an anchored, nonmodal jEasyUI panel. The panel points to the pencil and opens above it when there is not enough room below. It prefills the selected row and provides Cancel and Save. Save validates and updates the pending row locally; the parent action still saves the attachment. Destroying the gallery also destroys the editor.

## Regression checks

Open the pending attachment editor and verify that the filename is prefilled. Cancel must discard changes; Save must update only the pending row. Close and reopen the parent dialog and confirm the next attachment editor uses the current row, not a stale popup.

Double-click a word in a ticket-table cell to open its edit dialog. The row action should clear the text selected by the double-click so it does not become the browser's paste target. Dragging to select and copy table text still works.
