# Changelog

All notable changes to `mmoollllee/filament-media-library-extensions` will be documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.5] — MediaPicker grid on explore 1.1.9

### Fixed

- **The MediaPicker shows its file grid and drag-reordering again on explore
  1.1.9.** Explore 1.1.9 no longer builds the grid and its sortable in PHP:
  its own field view renders them. The package view, a copy of the 1.1.8 view,
  rendered the bare file tiles instead, one per row and as wide as the field,
  without drag-reordering. A single-file picker lost its thumbnail size the
  same way. The view now renders the grid like explore 1.1.9 does.

### Changed

- **The MediaPicker view is a copy of explore v1.1.9.** It still renders the
  grid that explore up to v1.1.8 builds in PHP, so the package does not
  require explore 1.1.9. Drag-reordering on Filament 5.11 and later needs
  explore 1.1.9 (`ralphjsmit/laravel-filament-media-library` 4.1.9), though:
  up to 1.1.8, Filament's `.fi-sc-liberated` wrapper (`display: contents`)
  sits between the sortable list and its tiles, and Sortable.js only moves
  the list's direct children.

## [0.2.4] — Upload ghosts on Filament 5.11 and later

### Fixed

- **An inline upload's ghost tile keeps its own cell on Filament 5.11 and
  later.** The ghost clones the classes of the grid cell the anchor tile sits
  in. Since 5.11 Filament wraps schema components in `.fi-sc-liberated`, a
  `display: contents` element without a box of its own, so the ghost took that
  class and lost its box: no cell size and no pulse of its own. The ghost now
  clones the grid item inside such wrappers.

## [0.2.3] — Without the dropdown observer guard

### Removed

- **Dropdown observer guard** — the `MutationObserver.prototype.observe` patch
  kept one aria-sync observer per `.fi-dropdown` element while Filament's
  dropdowns leaked them across Livewire morphs. Filament fixed the leak in
  5.8.3: a dropdown's `destroy()` disconnects its observer. The package now
  requires `filament/filament` ^5.8.3 and no longer patches the browser's
  `MutationObserver`.

### Changed

- **The MediaPicker view is a copy of explore v1.1.8** — re-diffed; the picker
  view of `ralphjsmit/laravel-filament-explore` is unchanged up to v1.1.8 apart
  from what the package adds.

## [0.2.2] — Preview browsing in place, no leftover upload buckets

### Fixed

- **Browsing the preview no longer piles up modals** — "Previous" / "Next" (and
  the arrow keys) mounted the next file's preview on top of the last one, so
  closing it after browsing took one click per file seen. The preview is now
  swapped in place: the modal stays open, only its content changes, and one
  click closes it — also for a picker in an action's form, whose modal and
  input stay as they were.
- **A consumed upload bucket leaves nothing behind** — processing the inline
  uploads used to leave an empty list under the field's name in the page's state
  (`data.mle_pending_uploads.<field> = []`), also for a file that was refused and
  selected nothing. A form that compares its data with what it started with —
  Filament's unsaved-changes alert — read it as an edit and warned on leaving.
  The emptied bucket, and `mle_pending_uploads` once no other picker's bucket is
  left in it, are now forgotten (`PickerUploads::forgetPendingUploads()`).

## [0.2.1] — Actions above the chosen files

### Changed

- **Actions above the chosen files** — the field's "Choose files", "Upload
  files" and "Clear" now sit right under the label, with the chosen files (or
  the empty-state line) below them, so pickers side by side keep their buttons
  in one line whether or not they hold files. A narrow column wraps the row.
- **"Clear" is labelled** — the explore package leaves the action unlabelled,
  so it read "Clear" in every language; it now takes
  `actions.media_picker_clear.label` (de: "Auswahl entfernen"). A field's own
  `modifyClearActionUsing()` still wins.

## [0.2.0] — Thumbnail-sized previews

### Added

- **Thumbnail-sized previews** — every `MediaPicker` gets a container-breakpoint
  column ladder for its file grid, so the square tiles stay at roughly 6–9rem
  instead of stretching to the full field width (a single-file image field used
  to render its preview as tall as the field is wide). No config flag: apps
  override it with their own `MediaPicker::configureUsing()` (`gridColumns(null)`
  restores the vendor default) or per field via `->gridColumns(...)`.

## [0.1.0] — Initial release

### Added

- **Inline uploads without FilePond** (`inline_upload`, default on) — the field's
  "Upload files" button and the selection modal's topbar button open the native
  file dialog; dropped or picked files upload through Livewire's JS upload API
  with ghost progress tiles rendered directly inside the file grid/list. The
  modal-less `ProcessInlineUploadsAction` authorizes, validates, stores
  (`Driver::createFile()`) and selects them. FilePond stays as the no-JS
  fallback and on the media library page.
- **Drag-and-drop upload zones** (`dropzone`) — the `MediaPicker` field, the
  selection modal and the upload modal accept dropped files; folder tiles inside
  the selection modal are drop targets for subfolder uploads. Drags that start
  inside the page (tile drags, reordering) never activate a zone.
- **Auto-selection of fresh uploads** (`auto_select_uploads`) — files uploaded
  through the selection modal join the modal's (bulk) selection, files uploaded
  through the field are merged into the field state, respecting `maxFiles`.
- **Extended preview action** (`media_picker_preview`) — PDF iframe preview,
  previous/next navigation (buttons + arrow keys) across the picker's files, and
  file URLs resolved through the Spatie URL generator so private disks with a
  policy-guarded serve route keep working. Used on field tiles and — for drivers
  using `HasMediaLibraryExtensions` — on modal tiles and in the file info sidebar.
- **Slim tile actions** (`slim_tile_actions`, default off) — optional UI
  simplification replacing the vendor tile action set with plain preview/move/
  delete buttons; download and duplicate move into the file info sidebar.
- **Content-hashed asset versions** — `ContentVersionedJs`/`ContentVersionedCss`
  version asset URLs by the hash of the published file instead of the composer
  package version, which never changes for path/dev installs.
- **Dropdown observer guard** — a narrow `MutationObserver.prototype.observe`
  patch keeping one active attribute-sync observer per `.fi-dropdown` element.
  Works around a leak in filament/support v5.7.x where dropdowns re-initialized
  across Livewire morphs leave stale aria-sync observers behind, which escalate
  into a page-freezing loop on list-heavy pages. Remove once fixed upstream.
