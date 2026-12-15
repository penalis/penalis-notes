# AGENTS.md — Penalis Notes

Orientation for AI agents working on **Penalis Notes** (`penalis-notes`). Read this file before editing anything in this repository. Workspace-level rules (local/production environments, Git and release gates) live in the workspace root `AGENTS.md` and still apply.

---

## 1. Overview & Language Convention

Penalis Notes is an internal WordPress plugin built for the Penalis team: **Senator Penalis** (Administrators and Editors, i.e. users with `edit_others_posts`). It lets staff place contextual sticky notes on any `wp-admin` screen to coordinate editorial reviews (`penalis-platform`), community events (`penalis-event`), and day-to-day site operations.

Guiding principles:

1. **Sticky notes only.** One note format: a draggable card pinned to a `wp-admin` URL. Do not add element-anchored notes, inline banners, threaded replies, `@mentions`, email notifications, or rich-text editors unless Erland explicitly asks.
2. **Team-first collaboration.** Public notes belong to the whole team: any Senator may edit, move, change privacy, or delete them. Private notes belong only to their author.
3. **Stay out of the writing canvas.** Never load sticky note UI on Block Editor (Gutenberg) screens.
4. **Boring, legible technology.** PHP 8.2+ with `declare(strict_types=1)`, WordPress core APIs, Profile A WordPress coding standards (`phpcs.xml.dist`), vanilla JS (ES5-style IIFEs, no modules), and plain CSS. No frontend build step, npm, or external runtime dependencies (Composer is used for dev-only WPCS checks).
5. **Non-destructive by default.** Activation and upgrades never delete data. Uninstall removes data only when explicitly opted in.

### Language Convention

Because this plugin runs only inside `wp-admin` for internal staff, **everything is English**: code, comments, documentation, commit messages, and all user-facing copy (sticky cards, Admin Bar, FAB, toasts, modals, management screen, settings, dashboard widget, REST error messages). This intentionally differs from the Indonesian UI convention used by public-facing Penalis plugins. Do not introduce Indonesian UI strings here.

---

## 2. Architecture & File Map

```text
penalis-notes/
├── penalis-notes.php                            # Plugin header, constants, Penalis_Notes_* autoloader, hook wiring
├── uninstall.php                                # Opt-in data removal (delete_on_uninstall)
├── license.txt                                  # GPL-2.0-or-later
├── readme.txt                                   # WordPress readme (Stable tag + Changelog)
├── README.md                                    # Human-facing overview (mirrors other Penalis repos)
├── CLAUDE.md                                    # Symlink -> AGENTS.md
├── composer.json                                # Dev-only WPCS / test script runner
├── phpcs.xml.dist                               # Profile A WPCS configuration
├── includes/
│   ├── class-penalis-notes-activator.php        # Table creation, default settings, DB_VERSION upgrades
│   ├── class-penalis-notes-settings.php         # Settings defaults/sanitization + note type registry
│   ├── class-penalis-notes-permissions.php      # Capability & note visibility/modification policy
│   ├── class-penalis-notes-repository.php       # All SQL, content sanitization, admin path normalization
│   ├── class-penalis-notes-rest.php             # REST controller (penalis-notes/v1)
│   ├── class-penalis-notes-loader.php           # Asset enqueueing, localized data, Admin Bar nodes
│   ├── class-penalis-notes-admin.php            # Tools/Settings submenu pages + plugin action links
│   └── class-penalis-notes-dashboard-widget.php # WP Dashboard widget + scoped inline CSS
├── assets/
│   ├── css/notes.css                            # Sticky cards, palettes, FAB, Admin Bar badge, modal, toast
│   ├── css/admin-page.css                       # All Notes table + Settings form
│   ├── js/notes.js                              # Sticky note runtime (render, drag, create/edit, visibility)
│   └── js/admin-page.js                         # All Notes console + Settings form (REST-driven)
├── tests/run-tests.php                          # Plain-PHP unit tests with minimal WP stubs
├── scripts/deploy-release.sh                    # Atomic VPS release deployment script
├── .github/workflows/ci.yml                     # PR/push PHP 8.2 syntax, WPCS, JS lint, unit tests
└── .github/workflows/release.yml                # Tag-triggered verify → ZIP → GitHub Releases → atomic VPS deploy
```

### Bootstrapping (`penalis-notes.php`)

- Constants: `PENALIS_NOTES_VERSION`, `PENALIS_NOTES_FILE`, `PENALIS_NOTES_DIR`, `PENALIS_NOTES_URL`, `PENALIS_NOTES_BASENAME`.
- Autoloader maps `Penalis_Notes_Foo_Bar` → `includes/class-penalis-notes-foo-bar.php`. New classes must follow this naming or they will not load.
- Hooks: `register_activation_hook` → `Activator::activate`; `admin_init` → `Activator::maybe_upgrade`; `rest_api_init` → `REST::register_routes`; `delete_user` → `Repository::preserve_author_name`; `plugins_loaded` → `Admin`, `Loader`, and `Dashboard_Widget` `register()`.

---

## 3. Data Model

### Table `{prefix}penalis_notes`

| Column | Type | Notes |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` AI PK | |
| `user_id` | `bigint(20) unsigned` | Author; indexed |
| `author_name` | `varchar(191)` | Display name snapshot, kept when the user is deleted |
| `page_url` | `varchar(512)` | Normalized relative `/wp-admin/...` path + query; indexed (`191`) |
| `page_title` | `varchar(255)` | Admin screen `<h1>` captured at creation |
| `pos_x` | `float` | Horizontal position as **percentage** of `document.body.clientWidth`, clamped `0–100` |
| `pos_y` | `float` | Vertical position in **pixels** from document top, clamped `>= 0` |
| `content` | `text` | Plain text via `sanitize_textarea_field`, max 4000 chars |
| `note_type` | `varchar(20)` | `note` \| `important` \| `info` \| `idea`; indexed |
| `is_private` | `tinyint(1)` | `0` public team note, `1` author-only |
| `created_at`, `updated_at` | `datetime` | `current_time( 'mysql' )`; lists sort by `updated_at DESC` |

Schema changes: bump `Penalis_Notes_Activator::DB_VERSION` (independent from the plugin version) and make `create_table()` idempotent (add guarded `ALTER TABLE` steps; never drop columns with data).

### Options & User Meta

| Key | Storage | Purpose |
| --- | --- | --- |
| `penalis_notes_settings` | option (array) | `control_mode` (`both`\|`fab`\|`admin_bar`), `notes_visible_default` (bool), `important_always_visible` (bool), `default_privacy` (`public`\|`private`), `delete_on_uninstall` (bool) |
| `penalis_notes_db_version` | option | Installed schema version |
| `penalis_notes_visible` | user meta (`'1'`/`'0'`) | Per-user Show/Hide preference; empty falls back to `notes_visible_default` |

Always read settings through `Penalis_Notes_Settings::get_all()` / `get()` and write through `Penalis_Notes_Settings::update()` (which sanitizes against allowed enums).

### Note Types

Defined once in PHP by `Penalis_Notes_Settings::get_note_types()`:

| Key | Label | Color | Accent |
| --- | --- | --- | --- |
| `note` | Note | Yellow | `#eab308` |
| `important` | Important | Red | `#dc2626` |
| `info` | Info | Purple | `#7c3aed` |
| `idea` | Idea | Green | `#0f766e` |

---

## 4. Capabilities & Permission Matrix

Implemented in `Penalis_Notes_Permissions`; every REST route and admin screen must go through it.

| Action | Requirement |
| --- | --- |
| See sticky UI, create notes, list notes, use All Notes, Dashboard widget | `can_use_notes()` → `edit_others_posts` |
| View a public note | Any Senator |
| View a private note | Author only (`user_id === current user`) |
| Edit / move / change privacy / delete a public note | Any Senator |
| Edit / move / change privacy / delete a private note | Author only |
| Read or save plugin settings | `can_manage_settings()` → `manage_options` |

Invariants:

- `can_modify_note()` intentionally equals `can_view_note()`; there is no ownership hierarchy for public notes. Do not add role-level checks unless asked.
- A private note owned by someone else must behave as **non-existent**: REST returns `404 penalis_notes_not_found` (never `403`), and list/summary queries filter with `(is_private = 0 OR user_id = %d)`.
- Bulk delete re-checks `can_modify_note()` per ID server-side; never trust client-selected IDs.

---

## 5. REST API (`penalis-notes/v1`)

All routes require a logged-in user with a valid `wp_rest` nonce (`X-WP-Nonce`). Every response under this namespace receives `Cache-Control: no-store, private, max-age=0` and `Pragma: no-cache` via `rest_post_dispatch`.

| Method & Route | Permission | Purpose |
| --- | --- | --- |
| `GET /notes?page_url=` | Senator | Notes visible to the current user on one admin path |
| `POST /notes` | Senator | Create (`page_url`, `page_title`, `pos_x`, `pos_y`, `content`, `note_type`, `is_private`); `201` on success, `400` on empty content |
| `PUT /notes/{id}` | Senator + can modify | Update any of `content`, `note_type`, `is_private`; `400` when nothing is sent |
| `PATCH /notes/{id}/position` | Senator + can modify | Save `pos_x` / `pos_y` after dragging |
| `DELETE /notes/{id}` | Senator + can modify | Delete one note |
| `POST /notes/bulk-delete` | Senator (per-note check) | Delete `ids[]`; returns `{ deleted: n }` |
| `GET /notes/all` | Senator | Paginated list (`page`, `per_page` ≤ 100, `search`, `note_type`, `visibility` = `all`\|`public`\|`private`) + `summary` |
| `POST /user/visibility` | Senator | Persist `visible` boolean to user meta |
| `GET` / `POST /settings` | Administrator | Read / save sanitized settings |

Response note objects are produced by `Repository::format_row()` and include `admin_url` (a safe absolute link built by `build_admin_url()`), boolean `is_private`, and float positions. Keep this shape stable because both JS files depend on it.

---

## 6. Admin UI Surfaces

| Surface | Location | Gate |
| --- | --- | --- |
| Sticky notes layer | Every `wp-admin` screen except Block Editor | `edit_others_posts` |
| Admin Bar node `Notes` (`+ Add Note`, `Hide/Show Notes`, `All Notes`, live count badge `#pn-ab-count`) | When `control_mode` is `both` or `admin_bar` | `edit_others_posts` |
| Floating Action Button (bottom-right) | When `control_mode` is `both` or `fab` | `edit_others_posts` |
| **Tools → Penalis Notes** (`tools.php?page=penalis-notes`) | All Notes console; `Settings` tab shown to admins | `edit_others_posts` |
| **Settings → Penalis Notes** (`options-general.php?page=penalis-notes-settings`) | Settings form | `manage_options` |
| WP Dashboard widget `penalis_notes_active_widget` | `/wp-admin/index.php` | `edit_others_posts` |

Both admin pages render a shell with `#penalis-notes-admin-app[data-tab]`; `admin-page.js` builds the content from REST. Management assets load only when the hook contains the page slug `penalis-notes`.

### Frontend runtime (`assets/js/notes.js`)

- Receives `penalisNotesData` (`restUrl`, `nonce`, `currentPage`, `currentUserId`, `currentUserName`, `visible`, `settings.{controlMode, importantAlwaysVisible, defaultPrivacy}`, `allNotesUrl`, `noteTypes`).
- Cards render into `#pn-sticky-container` on `document.body`, wrapped in `.pn-sticky-wrap` with a deterministic tilt derived from the note ID.
- Visibility rule: render a note when `state.visible` is true, or when it is `important` and `importantAlwaysVisible` is enabled.
- Drag uses the card header; on mouseup it sends `PATCH /notes/{id}/position`. Window resize recomputes `left` from the stored percentage.
- Creation/edit: textarea (max 4000), four type swatches, private checkbox, `Escape` cancels, `Ctrl/Cmd + Enter` saves. Creating a non-visible note while notes are hidden switches visibility on.
- **Rendering must stay XSS-safe:** note text is inserted via `textContent`/text nodes; URLs are turned into `<a target="_blank" rel="noopener noreferrer">` through DOM APIs (`renderSafeTextWithLinks`). Never assign note content to `innerHTML`.

---

## 7. Security Invariants

- **SQL:** All queries live in `Penalis_Notes_Repository` and use `$wpdb->prepare()` / `$wpdb->insert|update|delete` with explicit formats. The table name is always `$wpdb->prefix . 'penalis_notes'`.
- **Admin path normalization:** Every stored or returned `page_url` passes through `normalize_admin_path()`, which rejects external hosts, protocol-relative URLs, `@` credentials, and backslashes, falls back to `/wp-admin/index.php`, and normalizes `/wp-admin/` to `/wp-admin/index.php`. Links are generated only by `build_admin_url()` with a same-host check. Do not bypass these helpers.
- **Content:** Plain text only (`sanitize_textarea_field`, length-capped). Do not add HTML storage or a rich-text editor without a full sanitization design review.
- **Nonces & caching:** REST calls rely on the `wp_rest` nonce; keep the no-store headers on every route.
- **Escaping:** PHP templates use `esc_html`, `esc_attr`, `esc_url` for every dynamic value.
- **Uninstall:** `uninstall.php` exits early unless `delete_on_uninstall` is truthy; only then does it drop the table and delete `penalis_notes_settings`, `penalis_notes_db_version`, and `penalis_notes_visible` user meta.

---

## 8. Common Change Recipes

### Add or rename a note type

Update every location together:

1. `Penalis_Notes_Settings::get_note_types()` (source of truth; also used by REST sanitization and the dashboard widget).
2. `assets/js/notes.js` → `TYPE_META`.
3. `assets/css/notes.css` → `.pn-type-{key}` palette and `.pn-swatch-dot--{key}`.
4. `assets/css/admin-page.css` → `.pn-badge--{key}`.
5. `assets/js/admin-page.js` → type filter `<select>` options.
6. `class-penalis-notes-dashboard-widget.php` inline CSS → `.pn-dw-dot--{key}`.
7. `tests/run-tests.php` → note type count assertion.
8. `README.md` and `readme.txt` feature lists.

### Add a setting

1. Add a default in `Penalis_Notes_Settings::defaults()` and validation in `sanitize()`.
2. Expose it where needed (`Loader` localized `settings`, `admin-page.js` Settings form).
3. Add sanitization tests in `tests/run-tests.php` and document it in `README.md`.

### Add a REST route

Register it in `Penalis_Notes_REST::register_routes()` under `penalis-notes/v1` with a real `permission_callback` (never `__return_true`), sanitize every argument, delegate SQL to the repository, and update the table in Section 5.

---

## 9. Verification Gates & Release Checklist

### Verification (run before every commit or release)

```bash
composer check
find . -name '*.php' -not -path './vendor/*' -exec php -l {} +
node --check assets/js/notes.js assets/js/admin-page.js
bash -n scripts/deploy-release.sh
```

`tests/run-tests.php` stubs the minimal WordPress functions it needs and covers path normalization, content/type sanitization, settings sanitization, and the permission matrix. Add tests alongside any change to these areas.

### Version bump checklist

Keep these values identical (the release workflow fails on mismatch):

1. `Version:` in the `penalis-notes.php` header.
2. `PENALIS_NOTES_VERSION` constant in `penalis-notes.php`.
3. `Stable tag:` in `readme.txt`, plus a new `== Changelog ==` entry.
4. `Penalis_Notes_Activator::DB_VERSION` only when the schema or default settings change.
