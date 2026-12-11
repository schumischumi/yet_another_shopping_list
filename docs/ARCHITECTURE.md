# Architecture & Internal Documentation

**App:** Yet Another Shopping List (`yet_another_shopping_list`)
**Type:** Nextcloud app — PHP backend + Vue 3 frontend, no external services.
**Runtime targets:** Nextcloud 33–36, PHP ≥ 8.1.
**Licence:** AGPL-3.0-or-later.

This document explains how the app works internally: its layering, data model,
dependencies, and — most importantly — how it interacts with the Nextcloud
filesystem and with the **Notes** and **Cookbook** apps.

---

## 1. High-level design

The app is a standard Nextcloud app with three layers:

```
Vue 3 frontend (src/)          PHP backend (lib/)
─────────────────────          ─────────────────────────────────────────
api.js  (axios)   ── HTTP ──▶  ApiController      (REST, JSON)
   │                             │
   ▼                             ▼
App.vue           ◀──────────  Services           (business logic)
components/*.vue               │
                               ▼
templates/index.php            JsonStorage        (Nextcloud Files API)
```

Core design decisions (see also `PLAN.md`):

- **File-first storage.** All app data is plain JSON in a normal Nextcloud
  folder — no database tables, no private data store. Data is synced, backed
  up and shareable like any other Nextcloud file.
- **Snapshot semantics for groups.** Groups are permanent templates. Dragging a
  group onto a list *copies* its items; editing a group never touches existing
  lists, and lists never mutate the group.
- **Markdown round-trip with Notes.** Every list is automatically written as a
  `- [ ]` checkbox markdown file inside the Notes app's folder, and checkbox
  changes made in Notes are folded back into the app automatically on load.
- **No hardcoded paths.** The folders owned by other apps (Cookbook recipes,
  Notes notes, and the app's own data folder) are resolved at runtime from
  their own configs with localized defaults — e.g. a German user gets
  `/Rezepte`, `/Notizen`, `/Einkaufsliste`, not `/Recipes`, `/Notes`,
  `/Shopping list`.
- **Single user (v1).** The markdown file is the source of truth for checkbox
  state, last-write-wins.

---

## 2. Backend (PHP)

Namespace: `OCA\YetAnotherShoppingList\` (PSR-4, mapped in `composer.json`).

### 2.1 Layering

| Layer | Files | Responsibility |
|---|---|---|
| App bootstrap | `lib/AppInfo/Application.php` | Registers the app; `boot()` intentionally empty (no event listeners). |
| Controllers | `lib/Controller/PageController.php`, `ApiController.php` | HTTP entry points; route attributes, JSON responses, error guarding. |
| Services | `lib/Service/*.php` | All business logic; dependency-injected via constructor type-hints (Nextcloud DI container). |
| Storage | `lib/Storage/JsonStorage.php` | All filesystem I/O via the public `OCP\Files` API. |

`ServiceException` is the app's only exception type; `ApiController::guard()`
maps it to HTTP 400 with an `{"error": "..."}` body.

### 2.2 Controllers & routes

Routes are declared as PHP attributes (`OCP\AppFramework\Http\Attribute\Route`)
and discovered automatically by the server (Nextcloud 29+); `appinfo/routes.php`
is intentionally empty. `appinfo/info.xml` registers the app's navigation entry
(route `yet_another_shopping_list.page.index`, icon `img/app.svg`).

- **PageController** — `GET /page/{script}` (FRONTPAGE) renders
  `templates/index.php`, which mounts the Vue app (`script()`/`style()` of
  `js/main.js` / `css/main.css`, plus `translation()` for frontend l10n).
- **ApiController** — all endpoints are `FRONTPAGE` type, `NoAdminRequired`:

| Method | Route | Purpose |
|---|---|---|
| GET | `/api/groups` | List all groups |
| POST | `/api/groups` | Create group (`name`, `items`, `source`) |
| PUT | `/api/groups/{id}` | Update group name/items |
| DELETE | `/api/groups/{id}` | Delete group |
| POST | `/api/groups/reorder` | Reorder groups (`ids`) |
| GET | `/api/lists` | List all lists (runs round-trip sync on load) |
| POST | `/api/lists` | Create list (`name`) |
| DELETE | `/api/lists/{id}` | Delete list (+ its markdown file) |
| PUT | `/api/lists/{id}/items` | Full replacement of item set |
| POST | `/api/lists/{id}/items` | Add ad-hoc item (`name`, `qty`, `note`) |
| DELETE | `/api/lists/{id}/items/{itemId}` | Delete one item |
| POST | `/api/lists/{id}/reorder` | Reorder list items |
| POST | `/api/lists/{id}/add-group` | Snapshot-copy a group onto the list |
| POST | `/api/lists/{id}/re-add` | Re-add from "Built from" history |
| GET | `/api/cookbook/recipes` | List recipes in the Cookbook folder |
| POST | `/api/cookbook/import` | Import a recipe into a new group |
| GET/PUT | `/api/settings` | Read/write app config |

> Note on body binding: Nextcloud's controller dispatcher binds POST body keys
> to parameter **names** by convention, so endpoints take `string $name,
> array $items` rather than `array $item` — otherwise the parameter binds to
> `null` and the framework returns a bare 400. (Covered by the HTTP E2E test.)

### 2.3 Services

**GroupService** — CRUD for reusable ingredient-group templates. Items are
normalized to `{id, name, qty, note, order}`; IDs are 16 hex chars
(`bin2hex(random_bytes(8))`). Groups are never mutated by list operations.

**ListService** — CRUD for shopping lists, plus the group-snapshot logic:

- `getAll()` runs `SyncService::sync()` for every list on load, so checkbox
  ticks made in Notes are folded in automatically (no sync button).
- `addGroup()` / `reAdd()` both go through the pure static
  `applyGroupToList()`: each group item is copied with fresh IDs, `checked:
  false`, and provenance `fromGroup` / `fromGroupItem`; a timestamped history
  entry (`entryId`, `groupId`, `groupNameAtAdd` snapshot, `addedAt`, `itemIds`)
  is appended to the list's `groupHistory`. Re-add appends the group's
  *current* items — the history entry preserves what the group was called when
  first added.
- `persist()` saves the list JSON and then re-writes its markdown export.
  Export failures (e.g. the note file is locked by an open Notes editor) are
  deliberately swallowed — the stale-file guard in `SyncService` re-writes the
  file on the next load, so list editing never breaks because of Notes.
- `addItem()` keeps existing items verbatim (it must not run them through
  group-template normalization, which would drop `checked` and provenance).

**CookbookService** — imports from the Nextcloud Cookbook app:

- Detects the app via `OCP\App\IAppManager::isEnabledForAnyone('cookbook')`
  and reports a graceful error if it's absent.
- Resolves the recipe folder through `FolderResolutionService` (see §4).
- Reads each recipe folder's `recipe.json` (schema.org `Recipe` format),
  parses `name`, `recipeYield` (→ note) and `recipeIngredient`, and
  heuristically splits a leading quantity off each ingredient line
  (`"200 g Mehl"` → qty `200 g`, name `Mehl`).
- Import creates a **new group template** (with `source: {type: 'cookbook',
  path, note}`), never a list directly. Parsing is pure/static → unit-testable.
- Recipe paths are reported relative to the user root (storage-absolute paths
  from `Node::getPath()` are trimmed) so the import endpoint can resolve them.

**ExportService** — generates the markdown file for a list (see §4.3):

- Filename: `Shopping - <list name><notes suffix>` (suffix comes from the
  Notes app's own setting, default `.md`).
- Structure: `# Shopping — <list name>`, then `## <group name>` sections
  (titles derived from the `groupNameAtAdd` history snapshot, so group renames
  don't scramble old exports) and an `## Other` section (localized) for ad-hoc
  items. Lines: `- [ ] <qty> <name> (<note>)`.
- Optional settings: `exportGroupHeadings` (default on), `exportUncheckedOnly`
  (default off).
- `generateMarkdown`, `formatItemText` and `parseMarkdown` are pure functions —
  the same `formatItemText` is used for generation and round-trip matching.
- Writes are skipped when the file already has identical content (avoids
  needless writes / sync churn).

**SyncService** — the round-trip, run automatically on every list load:

1. Resolve the export folder + filename; migrate a legacy file (older versions
   exported straight into the Notes folder root) into the category folder once.
2. **Stale-file guard:** if the list's JSON file is newer than the markdown
   file (last app-side change never made it into the file, e.g. behind a Notes
   editor lock), the file is re-written instead of folded back in — so recent
   app changes are never undone by stale file content.
3. Parse the markdown and apply it (pure `applySync`):
   - `- [x]` lines set `checked` on the matching item — items are matched by
     their canonical line text (`formatItemText`), first occurrence wins;
   - lines that exist in the file but not in the list are appended as unchecked
     ad-hoc items (phone-added items sync into the app);
   - the file is the source of truth for `checked` (last-write-wins, single user).
4. Save the list JSON only if it actually changed.

**FolderResolutionService** — resolves folders owned by *other* apps at
runtime (see §4.2 for the resolution chains). Also contains `ensureFolder()`,
which is **race-safe**: the frontend fires several API requests concurrently on
mount, so concurrent folder creation would livelock on Nextcloud's lock
transition; creation is serialized with a local `flock` mutex per
user+path, with a short retry loop if a stale lock row blocks the transition.

**JsonStorage** — all filesystem I/O:

- Uses only public `OCP\Files` APIs (`IRootFolder::getUserFolder`,
  `Folder::get/nodeExists/newFile/getOrCreateFolder/getDirectoryListing`,
  `File::getContent/putContent/getMtime/delete`) — available since NC 33.
- JSON is written pretty-printed with unescaped slashes/unicode.
- List files are named by `slugify(listId)`: lowercase, unicode letters/digits
  kept, everything else collapsed to `-`; empty result → random hex.

### 2.4 App configuration (`oc_appconfig`)

Stored via `OCP\IConfig` under app key `yet_another_shopping_list`:

| Key | Default | Meaning |
|---|---|---|
| `dataFolder` | `''` | Manual override of the app's own data folder; empty → localized `t('Shopping list')` |
| `cookbookFolder` | `''` | Manual override of the Cookbook recipe folder |
| `notesFolder` | `''` | Manual override of the Notes folder |
| `notesCategory` | `''` | Subfolder inside Notes for exports; empty → localized `t('Shopping list')` |
| `exportGroupHeadings` | `'1'` | Write `## <group>` section headings |
| `exportUncheckedOnly` | `'0'` | Omit checked items from the markdown |

`GET /api/settings` additionally returns a `resolved` block showing the
folders actually in use (and whether Cookbook is installed), which the
Settings UI displays.

---

## 3. Frontend (Vue 3)

Built with **Vite** into a single IIFE bundle (`js/main.js`) — a classic
`<script>` tag, all assets inlined (`assetsInlineLimit` huge, dynamic imports
inlined). `scripts/postbuild.mjs` copies `js/main.css` → `css/main.css`
because `style()` in the template expects the latter. `scripts/build-l10n.mjs`
generates `l10n/{lang}.js` wrappers from `l10n/{lang}.json` — Nextcloud's
`.htaccess` does not serve `.json`, so the JSON source files can never be
fetched by the browser; the `.js` registers via `OC.L10N.register` and is
loaded by `translation()` before `main.js` runs.

### 3.1 Components

| Component | Role |
|---|---|
| `App.vue` | Three-column layout (lists sidebar / groups library / detail pane) with a draggable splitter; loads groups + lists on mount; settings modal; hosts the group→list drag-and-drop. |
| `ListSidebar.vue` | List selection, creation, deletion, settings entry. |
| `GroupLibrary.vue` | Group cards (drag source + "+ Add to list" tap fallback for touch devices), group CRUD, reordering. |
| `GroupEditor.vue` | Edit a group's items. |
| `ListPane.vue` | The selected list: inline item editing, checkboxes, ad-hoc add, reorder. |
| `BuiltFrom.vue` | "Built from" panel: history entries with name snapshot + timestamp + one-click re-add. |
| `RecipePicker.vue` | Lists Cookbook recipes, imports one into a group. |
| `SettingsPane.vue` | Folder overrides + export options (shows resolved folders). |

`src/api.js` is the single HTTP layer: an axios instance with
`generateUrl('/apps/yet_another_shopping_list/api')` as base URL; every
controller endpoint has one thin exported function.

Drag & drop uses HTML5 DnD (groups are draggable, list panes are drop
targets); because touch browsers handle HTML5 DnD unreliably, group cards also
carry an explicit "+ Add to list" button that POSTs
`/api/lists/{id}/add-group`.

---

## 4. Filesystem & inter-app interaction

Everything the app touches lives in the **user's Nextcloud file tree** — the
app itself never writes outside it (except one local temp lock file, §2.3).

### 4.1 Storage layout (owned by the app)

Default data folder: manual override, else the **localized** default
`t('Shopping list')` — German: `/Einkaufsliste`. Created on first access.

```
/<data folder>/                     e.g. /Einkaufsliste/
├── groups.json                     all group templates, one file
└── lists/
    ├── weekly.json                 one file per list (slugified name)
    └── party.json
```

**Group JSON** (`groups.json`):

```json
{
  "version": 1,
  "groups": [
    {
      "id": "9f2c…",
      "name": "Apfelkuchen",
      "source": { "type": "cookbook", "path": "Rezepte/Apfelkuchen", "note": "…" },
      "items": [ { "id": "…", "name": "Mehl", "qty": "200 g", "note": "", "order": 0 } ]
    }
  ]
}
```

**List JSON** (`lists/<slug>.json`):

```json
{
  "version": 1,
  "id": "weekly",
  "name": "Weekly",
  "items": [
    { "id": "…", "name": "Mehl", "qty": "200 g", "note": "", "checked": false,
      "fromGroup": "9f2c…", "fromGroupItem": "…", "order": 0 }
  ],
  "groupHistory": [
    { "entryId": "…", "groupId": "9f2c…", "groupNameAtAdd": "Apfelkuchen",
      "addedAt": "2026-12-11T10:00:00Z", "itemIds": ["…"] }
  ]
}
```

Every file carries `version` (currently 1) for future schema migrations.

### 4.2 Folder resolution chains (other apps' folders)

`FolderResolutionService` replicates each app's own resolution logic instead
of hardcoding English paths:

**Cookbook recipe folder** (read-only for us):
1. Manual override in our settings (`cookbookFolder`)
2. Cookbook's **per-user** config: `oc_preferences`, app `cookbook`, key `folder`
3. Cookbook's global app config: app `cookbook`, key `folder`
4. Localized default `/` + `t('Recipes')` (German `/Rezepte`) — if it exists
5. Fallback scan: folder in the user root containing `recipe.json`
→ `null` if nothing resolves (UI asks the user to set one)

**Notes folder** (read/write for us):
1. Manual override in our settings (`notesFolder`)
2. Notes' per-user settings JSON (`oc_preferences`, app `notes`, key `settings` → `notesPath`)
3. Notes' admin default: app `notes`, key `defaultFolder` — if it exists
4. Localized `t('Notes')` (German `/Notizen`) — created if missing (Notes does the same on first note)

**Notes file suffix:** replicates Notes' own logic —
`settings.customSuffix` (if `noteMode == 'custom'`), else `settings.fileSuffix`,
else `.md`. This makes exported files appear natively in Notes.

**Notes category subfolder:** our own `notesCategory` (default localized
`t('Shopping list')`, German `/Notizen/Einkaufsliste`) — so shopping lists
appear as their own folder in the Notes app.

### 4.3 Markdown export (Notes integration, write path)

Every list change triggers `ExportService::write()` (from `ListService::persist`):

```
/<Notes folder>/<category>/Shopping - <list name><suffix>
# e.g. /Notizen/Einkaufsliste/Shopping - Weekly.md
```

```markdown
# Shopping — Weekly

## Apfelkuchen
- [ ] 200 g Mehl
- [x] 1 TL Salz (evtl. grob)

## Other
- [ ] Coffee
```

- Written on **every** list mutation (create, item edit, check, reorder,
  group add, delete-list removes the file); skipped when content is identical.
- Section headings use the `groupNameAtAdd` snapshot from the list history, so
  renaming a group later doesn't scramble the file's section titles.
- Export failures are swallowed on purpose (Notes editor locks); the
  stale-file guard in `SyncService` re-writes the file on the next load.

### 4.4 Round-trip sync (Notes integration, read path)

Runs automatically inside `GET /api/lists` (via `ListService::getAll`):

```
phone ticks checkbox in Notes ──▶ markdown file newer than list JSON
                                  ──▶ parse & fold: checked states applied by line text,
                                      unknown lines appended as ad-hoc items
app edits list in web UI ────────▶ list JSON newer than markdown file
                                  ──▶ stale-file guard: file re-written, nothing folded back
```

There is no manual export/sync button anywhere in the UI.

### 4.5 Cookbook integration (read path)

- Detection: `IAppManager::isEnabledForAnyone('cookbook')` — if absent, the
  recipe picker shows a graceful message; everything else in the app works.
- Reading: only `recipe.json` files inside recipe folders
  (schema.org Recipe: `name`, `recipeYield`, `recipeIngredient[]`).
- Import direction is always **recipe → new group template** (with provenance
  `source.type = "cookbook"`); the user then drags the group onto a list. The
  app never writes into Cookbook's folder.

### 4.6 Other filesystem touches

- **Local temp mutex** for race-safe folder creation:
  `sys_get_temp_dir()/yasl-folder-<md5(user|path)>.lock` with `flock(LOCK_EX)`
  — single-node installs only; released automatically if the process dies.
- Nothing else outside the user's file tree; no database, no HTTP calls to
  external services, no cron jobs.

---

## 5. Dependencies

### 5.1 Runtime (declared in `appinfo/info.xml`)

| Dependency | Version | Notes |
|---|---|---|
| PHP | ≥ 8.1 | typed properties, enums-free attribute routes |
| Nextcloud server | 33–36 | attribute route discovery (29+), `OCP\Files` APIs used |
| Notes app | optional | markdown export/sync target; graceful without it |
| Cookbook app | optional | recipe import source; graceful without it |

### 5.2 OCP (server) APIs used

`OCP\AppFramework` (App, Controller, Route/NoAdminRequired/NoCSRFRequired
attributes, JSONResponse, TemplateResponse), `OCP\Files` (`IRootFolder`,
`Folder`, `File`, `Node`, `NotFoundException`), `OCP\IConfig`, `OCP\IL10N`,
`OCP\IUserSession`, `OCP\IUser`, `OCP\App\IAppManager`, `OCP\Lock\LockedException`.
All public, stable APIs — no internal/undocumented server classes.

### 5.3 Frontend (npm, `package.json`)

| Package | Use |
|---|---|
| `vue` ^3.5 | UI framework (Options API components) |
| `@nextcloud/vue` ^9.15 | Nextcloud design components |
| `@nextcloud/axios`, `@nextcloud/router` | HTTP client + URL generation (CSRF/session handling) |
| `@nextcloud/l10n` | frontend translations (`t()`) |
| `sortablejs` | drag reordering of groups/items |
| dev: `vite` ^6, `@vitejs/plugin-vue` | bundling |

There is **no server-side Composer dependency** beyond PHP itself (`composer.json`
requires only `php: ^8.1`; phpunit ^11 is a dev dependency, and tests actually
run via `tools/phpunit.phar` without any vendor directory).

### 5.4 Dev tooling

- `compose.yaml` — dev-only `nextcloud:34` container (SQLite), repo bind-mounted
  into `custom_apps/`; never used in production.
- `Makefile` — `dev-up` (podman, copies the app in, no bind mount → no SELinux
  friction), `dev-up-nc33` (min-version smoke container on :8081), `deploy`,
  `build`/`watch`, `l10n`, `test` (PHPUnit, falls back to a PHP container),
  `testhttp` (Python E2E against the running container), `appstore` (tarball),
  `selinux` (relabel for bind mounts).
- `tools/httpe2e.py` / `tools/e2e.php` — HTTP-level E2E exercising the real API
  wiring (body-key ↔ parameter-name binding) that unit tests can't reach.

---

## 6. Key data flows

### 6.1 Dragging a group onto a list
1. UI: drop (or tap "+ Add to list") → `POST /api/lists/{id}/add-group {groupId}`
2. `ListService::addGroup` → `GroupService::get` (throws if unknown)
3. `applyGroupToList`: fresh copies of the group's items with `fromGroup`/
   `fromGroupItem` provenance + history entry with name snapshot
4. `persist`: save list JSON → write markdown export (errors swallowed)

### 6.2 Loading lists (automatic sync)
1. `GET /api/lists` → `ListService::getAll`
2. Per list: `SyncService::sync` → legacy-file migration → stale-file guard →
   parse markdown → fold `checked` states + phone-added lines → save if changed
3. Frontend renders the synced lists

### 6.3 Ticking a checkbox on the phone
1. User edits the markdown file in Notes (web UI) → file mtime advances
2. Next app load: file is newer than the list JSON → matched items get `checked`
3. Next export writes the updated state back — consistent both directions

### 6.4 Importing a Cookbook recipe
1. `GET /api/cookbook/recipes` → resolve folder → list `recipe.json` folders
2. User picks one → `POST /api/cookbook/import {recipePath}`
3. Parse schema.org Recipe, split quantities → **new group** with `source.type=cookbook`
4. User drags the group onto a list as usual

---

## 7. Testing strategy

- **Unit tests** (`tests/php/`, run by `make test`): markdown generation &
  round-trip parsing, Cookbook parsing/quantity splitting, folder resolution
  chains, group history semantics, list item add semantics, l10n envelope
  format. They run against lightweight **in-memory OCP stubs**
  (`tests/stubs/OCP/…`: `IConfig`, `IL10N`, `IRootFolder`, `Folder`, `File`,
  user/session/app-manager doubles) — no Nextcloud server needed.
- **HTTP E2E** (`tools/httpe2e.py`, `make testhttp`): drives the real API
  through a running dev container; catches body-binding and routing issues.

## 8. Known limitations (v1)

- Single user only; concurrent editing is last-write-wins on the markdown file.
- Single-node: the folder-creation mutex is a local `flock` (not shared across servers).
- iOS Notes apps render but don't reliably toggle checkboxes (upstream issues);
  the web UI and any WebDAV-syncing markdown app work (see README).
- Out of scope: Tasks (VTODO) export, CSV export, live-linked groups,
  multi-user, App Store publishing (see `PLAN.md`, `go_live.md`).