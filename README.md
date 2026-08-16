=== Media Bridge for Etch ===
Contributors: stphnwlkr
Tags: etch, media, folders, wicked folders, happyfiles
Requires at least: 7.0
Tested up to: 7.0
Requires PHP: 8.3
Stable tag: 1.1.1
License: GPLv2 or later

Manage Etch Collections directly in WordPress, with optional Wicked Folders or HappyFiles synchronization.

== Description ==

Media Bridge for Etch adds a native Media > Etch Collections workspace for organizing the WordPress media library with Etch itself. Create and edit two-level collections, upload or select media, assign items to multiple collections, drag selected items into a collection, and use bulk assignment tools without installing another folder plugin.

Wicked Folders and HappyFiles remain supported as optional bridge providers. Choose one under Media > Media Bridge when you want bidirectional synchronization instead of the native-only mode.

To update the plugin settings, open Media > Media Bridge in the WordPress admin. The settings are located under the Media tab, not the Settings menu.

Optional providers:

* Wicked Folders
* HappyFiles

Native features include collection creation, rename, movement and deletion; alphabetical ordering in Etch; media uploads and permanent deletion from either the library or attachment modal; uniform edge-to-edge image previews; an adjustable 180–400 pixel card grid with a 240-pixel default; Auto, Light, and Dark appearance modes; search; automatic scroll loading; optional numbered pagination; multi-collection assignments; Ctrl/Command-click and Shift-click range selection; drag-and-drop assignment; and bulk add, remove, uncategorize, or delete actions.

Etch Collections loads additional media automatically as you scroll. Administrators who prefer page controls can enable numbered pagination under Media > Media Bridge.

Bridge features include folder creation, rename and movement synchronization; attachment assignment synchronization; provider-specific ordering; optional deletion synchronization; fixed or most-recent conflict authority; reconciliation; and a 200-entry sync history.

Etch supports two folder levels. Deeper folders in the selected client-side provider remain untouched. Media assigned below level two is represented in Etch by its nearest supported ancestor.

<img width="1223" height="1073" alt="image" src="https://github.com/user-attachments/assets/074aae87-24d0-4b9b-a246-d85f07040bdb" />


== Installation ==

1. Install and activate Etch.
2. Install and activate Media Bridge for Etch.
3. Open Media > Etch Collections to organize media without another folder plugin.
4. Optional: install Wicked Folders or HappyFiles, then select it under Media > Media Bridge.
5. If using a bridge provider, run reconciliation once before relying on automatic synchronization.

== Migrating from Wicked Folders or HappyFiles ==

Media Bridge stores synchronized copies as Etch Collections. After those collections and attachment assignments have been reconciled, they remain available in native mode even if Wicked Folders or HappyFiles is deactivated or removed.

Before migrating, make a current site backup. Do not deactivate or remove the folder plugin until the Etch copy has been verified.

Recommended migration procedure:

1. Keep Wicked Folders or HappyFiles active.
2. Open Media > Media Bridge and select the installed folder provider.
3. Disable Synchronize folder deletions during the migration unless copied deletions are specifically required.
4. Save the settings, then run reconciliation.
5. Open Media > Etch Collections and verify the collection names, hierarchy, item counts, and several individual media assignments.
6. Return to Media > Media Bridge, select Etch Collections — no third-party plugin, and save.
7. Deactivate the folder plugin, then verify Media > Etch Collections again.
8. Remove the folder plugin only after verification is complete.

Switching to native mode stops the bridge hooks. It does not delete Etch Collections, attachment assignments, or media files. The original provider data is separate and may remain in the database after deactivation; uninstall behavior depends on that provider.

Etch supports two collection levels. Top-level folders, second-level folders, and their media assignments are preserved. For folders deeper than two levels, the deeper provider folders remain untouched while the bridge is active, but Etch represents their media using the nearest supported two-level ancestor. The exact third-level-or-deeper hierarchy cannot be preserved in native Etch Collections.

For rollback, restore the site backup for a complete restoration of provider-specific data. Alternatively, reinstall or reactivate the provider, select it under Media > Media Bridge, and reconcile from Etch; this can rebuild the supported two-level folder structure and assignments, but it cannot reconstruct provider-only deeper hierarchy or settings that the provider removed during uninstall.

== Access and permissions ==

Media Bridge uses WordPress capabilities rather than maintaining a separate role system. Access to Media > Etch Collections and its media-selection tab requires the upload_files capability. Creating, renaming, moving, or deleting collections requires the Etch taxonomy's manage_terms capability, while assigning media requires its assign_terms capability. Editing attachment details requires edit access to that attachment, and permanent deletion requires delete access to that attachment. WordPress administrators and editors normally have all required capabilities; authors retain the limits configured by WordPress and any role-management plugin.

== Screenshots ==

1. The native Etch Collections media workspace with collection filtering, adjustable thumbnail sizing, bulk selection tools, and dark appearance.
2. The in-place attachment details modal with previous and next navigation, alt-text editing, file metadata, and collection membership.
3. The Etch Collections tab inside the WordPress media selector for browsing organized media without leaving the editor.

== Changelog ==

= 1.1.1 =

* Improved bulk selection with reliable Shift-click checkbox ranges, clearer collection guidance, collection-aware actions, and a dedicated Clear selection action.

= 1.1 =
* Enforced the Etch dependency with activation and runtime checks, preventing the bridge from starting unless Etch is installed and active.
* Added a native Media > Etch Collections workspace that does not require a third-party folder plugin.
* Added two-level collection management, media uploads, search, drag-and-drop assignment, multi-selection, and bulk actions.
* Added an in-place attachment details modal with file metadata, editable alt text, dimensions, and collection membership so viewing media does not lose the current collection context.
* Kept attachment-specific confirmations and errors inside the attachment modal instead of displaying them in the main library window.
* Added previous and next attachment navigation with keyboard controls, position tracking, automatic page-boundary loading, and alt-text saving before navigation.
* Made numbered media-library pagination optional and disabled it by default, using automatic scroll loading instead.
* Added permanent media deletion from library cards, bulk selection tools, and the attachment modal.
* Added Ctrl/Command-click toggling and Shift-click range selection for bulk category actions.
* Refined the media cards with uniform edge-to-edge thumbnails, compact selection and deletion footers, alt-text status indicators, and accessible usage guidance.
* Added a persistent 180–400 pixel thumbnail-size control, centered in the library header and defaulting to 240 pixels.
* Consolidated library instructions and the alt-text indicator explanation into an accessible information popup beside the Etch Collections title.
* Kept thumbnail placement centered and consistent across the library and WordPress media dialogs.
* Matched Etch Collections cards inside WordPress media-selection dialogs, including filenames, collection badges, and alt-text status.
* Replaced the media-dialog Load more button with automatic scroll loading and tightened the collection sidebar.
* Expanded the native library to the available admin width and increased its minimum card width to 240 pixels.
* Kept the WordPress admin chrome fixed while giving the image results and an overflowing collection tree independent scroll areas.
* Prevented unusually long WordPress admin menus from increasing the Etch Collections page height by containing the menu in an independent desktop scroll area.
* Added thin, theme-aware scrollbars throughout the native library and media-selection interface.
* Contained long collection lists within the 240-pixel media-dialog sidebar so they no longer enlarge WordPress's outer modal.
* Added Auto, Light, and Dark appearance modes for the Etch Collections library and its WordPress media-selection tab.
* Audited light and dark interface colors for WCAG AA text contrast, visible focus, selection, status, and destructive-action states.
* Removed image-layout indicators from cards to keep the selection footer unambiguous.
* Documented the WordPress capability checks used for media, collection, assignment, editing, and deletion access.
* Replaced the redundant upload-or-select workflow with a focused uploader that opens directly to file upload while preserving automatic assignment to the active collection.
* Added an Etch Collections tab to WordPress media-selection dialogs with collection filtering, search, automatic scroll loading, and native single or multiple attachment selection.
* Hid synchronization history in Etch-only mode, where no external folder bridge is active.
* Added automatic alphabetical position normalization for collections created or edited in the native workspace.
* Kept Wicked Folders and HappyFiles available as optional synchronization modes.
* Documented the complete migration and rollback procedure for removing an external folder provider safely.

= 1.0.2 =
* Fixed Clear History immediately restoring entries from the legacy log option.
* Fixed new folder synchronization when a fixed conflict authority is selected, while continuing to enforce that authority for mapped folders.
* Preserved alphabetical placement for new folders that have no explicit source order, while continuing to synchronize custom ordering when available.

= 1.0.1 =
* Fixed synchronized folder deletions by preserving mapped counterpart details until WordPress confirms the source folder was deleted.
* Fixed stale counterpart mappings when a folder is deleted while deletion synchronization is disabled.
* Clarified that plugin settings are managed under Media > Media Bridge, not the WordPress Settings menu.

= 1.0.0 =
* First stable release.

= 0.1.1 =
* Hardened provider input validation and mapped-term verification.
* Replaced the reconciliation tax query with taxonomy-native object lookups.
* Improved admin table semantics, status announcements and translated notices.
* Added missing translator context.

= 0.1.0 =
* Initial development release.
* Added Etch, Wicked Folders and HappyFiles providers.
* Added bidirectional folders and attachment assignments.
* Added reconciliation, conflict policy, deletion safety and sync history.
