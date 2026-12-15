# Penalis Notes

A lightweight WordPress plugin for creating, organizing, and sharing contextual sticky notes across `wp-admin` pages, built for internal collaboration among **Senator Penalis** (Administrators and Editors).

This plugin is developed for internal use at [Penalis](https://penalis.com). It complements **Penalis Platform** (editorial workflow) and **Penalis Event** (community events) by giving staff a shared, distraction-free scratchpad directly on the admin screens where daily operations happen.

## Why This Plugin Exists

Editorial and operational teams often coordinate across multiple WordPress admin screens—reviewing pending posts, managing events, or checking site settings. Penalis Notes provides a focused sticky-note layer right where the work happens:

- contextual notes tied directly to specific `wp-admin` URLs and query parameters
- free-form drag-and-drop placement with responsive horizontal positioning
- shared team collaboration alongside author-isolated private notes
- zero-build-step architecture with no external runtime dependencies

## Features

- **Draggable Sticky Notes** — Place `240×240px` sticky notes anywhere on `wp-admin` screens, drag them to new positions (`pos_x` stored as viewport percentage, `pos_y` in pixels), and expand overflowing text into a full-content reader modal
- **4 Color-Coded Note Types** — Categorize notes as **Note** (Yellow), **Important** (Red), **Info** (Purple), or **Idea** (Green), with an option to keep **Important** notes visible even when notes are hidden
- **Team Collaboration & Privacy** — Public notes can be viewed, edited, moved, toggled, and deleted by any Senator (`edit_others_posts`); private notes are visible and editable only by their author (`404` for everyone else)
- **Dual Controls (Configurable)** — Create notes and toggle per-user visibility from the **WP Admin Bar**, a bottom-right **Floating Action Button (FAB)**, or both
- **All Notes Management Console** — Search notes by content, page, or author, filter by type or visibility, bulk-delete obsolete notes, and jump straight to the target `wp-admin` page
- **WP Dashboard Widget** — Displays active counts (**Total Active**, **Important**, **My Private**) and the 5 most recent notes on `/wp-admin/index.php`
- **Block Editor Exclusion** — Automatically skips loading sticky note scripts and controls inside Gutenberg (`is_block_editor()`) so the writing canvas stays clean
- **Centralized Settings** — Configure control placement, default visibility, **Important** override, default privacy, and opt-in uninstall cleanup
- **Role-Based Access** — Restricted to Administrators and Editors (`edit_others_posts`), with plugin settings restricted to Administrators (`manage_options`)

## Requirements

- WordPress 6.4 or higher
- PHP 8.2 or higher (tested on PHP 8.4)
- No external runtime dependencies required (Composer is used for dev-only WPCS checks)

## Installation

1. Download the latest ZIP from the [Releases](../../releases) page (or symlink into `wp-content/plugins/penalis-notes` for local development)
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin**, upload the ZIP, and click **Activate**
3. Review default control placement and visibility preferences at **Settings → Penalis Notes** (`options-general.php?page=penalis-notes-settings`)
4. Open any `wp-admin` page and click **+ Add Note** in the Admin Bar or **Note** in the bottom-right floating toolbar

## Usage

### Creating & Managing Sticky Notes

From any `wp-admin` page (outside the Block Editor):

1. Click **Note** in the bottom-right floating toolbar or **Notes → + Add Note** in the WP Admin Bar
2. Write your note (plain text; `http://` and `https://` links are automatically made clickable)
3. Choose one of the four types (**Note**, **Important**, **Info**, **Idea**) and optionally check **Private note (only me)**
4. Click **Save** (or press `Ctrl/Cmd + Enter`)

Drag a note by its header to reposition it, or open its `...` menu to **Edit**, **Make Private / Make Public**, or **Delete**. Use the eye button in the floating toolbar (or **Notes → Hide Notes / Show Notes** in the Admin Bar) to toggle visibility per user.

### All Notes

Go to **Tools → Penalis Notes** (`tools.php?page=penalis-notes`) to view all active notes you have access to across `wp-admin`, search by keyword, filter by type or visibility, bulk-delete notes, or click **Open** to jump directly to the noted screen.

### WP Dashboard Widget

On `/wp-admin/index.php`, the **Penalis Notes — Active Notes** widget summarizes **Total Active**, **Important**, and **My Private** counts alongside the 5 most recently updated notes with direct links to each page.

### Settings

Go to **Settings → Penalis Notes** (`options-general.php?page=penalis-notes-settings`) to configure:

- **Note Controls Placement** — Show **Both** (Admin Bar & Floating Button), **Floating Action Button only**, or **WP Admin Bar only**
- **Sticky Notes Visibility** — Default visibility for users without a saved preference, and whether **Important** (Red) notes remain visible when hidden
- **Default Privacy for New Notes** — Default to **Public** (team-editable) or **Private** (author-only)
- **Data Management** — Opt-in deletion of `{prefix}penalis_notes`, options, and user preferences upon plugin uninstall (disabled by default to prevent accidental data loss)

## Known Limitations

- Designed strictly for `wp-admin` internal staff collaboration; frontend pages and the Gutenberg Block Editor are intentionally excluded
- Note bodies use plain text with automatic URL linking rather than rich HTML formatting
- Per-page matching relies on the normalized `wp-admin` path and query string, so notes placed on query-specific screens appear only on matching URLs

## Development & Quality Checks

```bash
# Install WPCS dev tooling (PHPCS)
composer install

# Run Profile A WPCS checks + PHP unit tests
composer check

# PHP syntax lint across shipped & test PHP files
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l

# Validate vanilla JS syntax & deploy script syntax
node --check assets/js/notes.js assets/js/admin-page.js
bash -n scripts/deploy-release.sh
```

## Documentation

- [Agent & Developer Orientation](./AGENTS.md) — architecture conventions, security invariants, and verification gates
- [Changelog](./readme.txt) — release history in WordPress `readme.txt` format
- [Release Workflow](./.github/workflows/release.yml) — pushing a `vX.Y.Z` tag validates versions, runs `php -l`, `node --check`, `php tests/run-tests.php`, and `bash -n scripts/deploy-release.sh`, builds `penalis-notes-X.Y.Z.zip` (+ `.sha256`), publishes a GitHub Release, and atomically deploys to production via `scripts/deploy-release.sh`

## License

GPL v2 or later. See [license.txt](./license.txt) for details.
