# Handoff — Yet Another Shopping List (Nextcloud app)

Last updated: 2026-12-10 (UI redesign session). Repo: `/home/user/git/yet_another_shopping_list`, branch `main`.

## TL;DR

The app is **feature-complete and verified end-to-end**: every UI flow has been clicked through in
the browser (German), and a new stdlib-only HTTP E2E script (`tools/httpe2e.py`, `make testhttp`)
exercises all 22 API endpoints against the running container — **all checks pass**. Unit suite:
**47 tests / 417 assertions green** (`make test`). **Min-version smoke test passed:** a fresh
`nextcloud:33` container (`make dev-up-nc33`, port 8081) runs the same E2E suite green, page +
German l10n verified. Five bugs were found and fixed this session (see below). Remaining work:
optional polish only.

---

## 2026-12-11 — Automatic Notes round-trip (no manual export/sync)

The app now **writes each list's markdown file directly into the Notes app** and keeps it in sync
automatically, so the three manual buttons (**In Notes exportieren**, **Ankreuzungen syncen**,
**Erledigte entfernen**) were removed from the UI and their API endpoints deleted.

- **Category folder:** list files live in a subfolder inside the Notes folder — default
  `/Notizen/Einkaufsliste` (`FolderResolutionService::getNotesExportFolder()` +
  `getNotesCategory()`), configurable via the new **Notes category** setting
  (`notesCategory` app value; empty = localized `t('Shopping list')`). Files keep the Notes
  file suffix, so they appear natively in Notes as their own folder.
- **Auto-export:** every list mutation goes through `ListService::persist()`, which saves the JSON
  and writes/overwrites the markdown file (`ExportService::write()`, skips the write when the
  content is unchanged). Export failures (e.g. the note is open and locked in the Notes editor)
  are swallowed so list editing never breaks.
- **Auto-sync:** `ListService::getAll()` folds checkbox changes made in the file back into each
  list on load (`SyncService::sync()`), so ticking in Notes is reflected the next time the app is
  loaded. `SyncService` only saves when the merged list actually differs.
- **Stale-file guard:** if the list JSON is newer than the markdown file (the last export failed),
  the file is re-written instead of folded back, so a stale file never undoes recent app changes
  (`SyncService::sync()` compares `getMtime()`; `JsonStorage::listFileOrNull()`).
- **Legacy migration:** files exported by older versions straight into the Notes root are moved
  into the category folder once on load (`SyncService::migrateLegacyFile()`), preserving checkbox
  history.
- **List delete** removes the list's markdown file (`ExportService::deleteFile()`).
- **Settings:** added a **Notes category** field; the resolved folder now shows the category folder.

**Verified:** `make test` **51 tests / 427 assertions green** (new `NotesFileTest` covers
auto-export, auto-sync fold-back, legacy migration and delete-removes-file; the old
`clearChecked` unit test was removed). `make testhttp` **all checks pass** — the E2E now asserts the
markdown file exists in the category folder, that file edits fold back into the list on load, and
that deleting the list removes the file. Browser-checked on :8080 (lang=de): the three buttons are
gone, the settings modal shows the Notes-category field, and a pre-existing `/Notizen/Shopping -
Backenderei.md` was migrated into `/Notizen/Einkaufsliste/` on load.

---

## What works (verified this session)

**Browser (admin lang=de, container `yasl-nc`):**
- **Notes-style three-column layout** (redesigned 2026-12-10, see section below): list sidebar
  (300px, translucent, active row with primary left-accent + count badges + bottom settings row),
  groups column (250px, resizable via a 7px splitter, sticky primary toolbar), list detail (flex).
  Independent scroll per column; stacks under 720px. Settings open as a modal so the columns stay
  intact. (The old two-pane Listen/Einstellungen layout is gone.)
- Group create with items; group edit (inline name/qty); group delete; plural translations work
  ("2 Artikel").
- List create; list select/switch; delete.
- **Drag group → list** ("Gruppe zur Liste hinzugefügt", 📋 badges, "Basierend auf" history with
  "Erneut hinzufügen"); **touch fallback** "Zur Liste hinzufügen" button works too.
- Inline item edit (name + qty), checkbox toggle, item delete, "Erledigte entfernen".
- **Export to Notes** → "Shopping - <list>.md" in the Notes folder (verified file on disk).
- **Checkbox round-trip sync**: exported file edited on disk (item ticked + new line added),
  "Ankreuzungen syncen" → item checked + new item added in the UI ("Ankreuzungen syncen aus …").
- **Cookbook import**: RecipePicker lists recipes from `/Rezepte` ("UI Testkuchen (2 Zutaten)"),
  import creates a group template with qty/name split ("200 g Mehl", "3 Eier").
- **Re-add** ("Gruppe erneut hinzugefügt") re-appends the group's current items and adds a history entry.
- German UI everywhere; English fallback clean; console clean.

**HTTP E2E (`make testhttp` → `python3 tools/httpe2e.py`):** 29 checks, all passing — login + CSRF,
groups CRUD + reorder, lists CRUD, add/update/reorder/delete items, add-group, re-add,
clear-checked, export, sync round-trip, cookbook list + import (with a WebDAV-created recipe
fixture), settings GET/PUT. This covers the **framework wiring** (body keys ↔ controller parameter
names) that unit tests with OCP stubs cannot reach.

**Unit tests:** 47 tests / 417 assertions (`make test`, PHPUnit in php:8.3-cli container).

---

## UI redesign — Notes-style three columns (2026-12-10 session)

The UI was rebuilt to mirror the Nextcloud **Notes app** layout (reference: `notes_app.png`):

- **`src/components/ListSidebar.vue` (new)** — left column ~300px: shopping-list rows with
  `{n} Artikel` count badges, ✕ delete on hover/active, new-list input + primary ＋ button, and a
  bottom-pinned `⚙ Einkaufslisten-Einstellungen` row that opens the settings modal. Owns
  `createNewList`/`removeList`.
- **`src/App.vue`** — three full-height flex columns with independent scroll; a **7px draggable
  splitter** between middle and right (clamped 180–480px); settings as a **modal** (backdrop + card
  around `SettingsPane`). Tabs/header dropped. Unscoped fix: `#yet-another-shopping-list`
  (`flex: 1 1 auto`) — `#content` is a flex-row and the mount div otherwise shrink-to-fits, leaving
  a gap on the right.
- **`src/components/ListPane.vue`** — list toolbar/select/create/delete removed (moved to sidebar).
- **`src/components/GroupLibrary.vue`** — full-height flex; sticky full-width primary toolbar
  (`Neue Gruppe`, `Aus Cookbook importieren`); scrollable group area; actions wrap under info.
- Sidebar background is `color-mix(in srgb, var(--color-main-background-translucent) 82%, transparent)`
  — theme-aware (~0.8 alpha white over the blue body in light mode, dark pane in dark mode).
- Active row accent: 3px `--color-primary-element` left border + 10% primary tint background.
- **Badge text uses `--color-primary-element`, NOT `--color-primary-element-text`** (the latter is
  white-on-primary and was invisible on the light badge).
- `l10n/de.json`: added `"Shopping list settings": "Einkaufslisten-Einstellungen"`.

Verified in the browser on :8080 (light, lang=de): measured column geometry, list switching,
independent scrolling, settings modal, splitter drag (250→310px), new-list creation, German strings.
`make test` 47/422 green; `make testhttp` 29 green. Drag-reorder still needs a human (trusted events).

Visual-parity pass (same session): compared a **live light-theme screenshot of the Notes app**
(same viewport) against ours and matched it: plain group rows (no bordered cards), transparent
item rows with a bare muted ✕ (the 📋 emoji is gone), muted neutral badges, ghost/outlined
secondary buttons, single-line toolbar buttons (`white-space: nowrap`), solid subtle
“Basierend auf” border, and a centered splitter handle.

**Gotchas:** the app page URL is `/apps/yet_another_shopping_list/page/main` (frontpage route);
`/apps/yet_another_shopping_list` alone 404s. Fresh installs show the first-run wizard — dismiss with
`DELETE /apps/firstrunwizard/wizard` (requesttoken header).
- **Cache-bust must run on the app page** — its `main.js`/`main.css` links only exist there;
  fetching them from another page silently reloads nothing and the screenshot shows the old bundle.
- **The Notes editor locks the note it has open** (`oc_files_lock`, `ttl=0` — no expiry). An open
  Notes editor in a browser session makes `POST /lists/{id}/export` fail with 500 ("…is locked").
  Clear with `DELETE FROM oc_files_lock` in `/var/www/html/data/nextcloud.db` (dev instance only).

## Bugs found & fixed this session (2026-12-09, second pass)

1. **4 missing German translations** ("Group name", "Qty", "Item name", "From group") → added to
   `l10n/de.json`. New regression test `L10nFormatTest::testEveryUsedUiStringHasGermanTranslation`
   scans `src/` for every `t('yet_another_shopping_list', '…')` key and diffs against de.json, so
   this class of bug cannot recur silently.
2. **Layout bug** — tabs "Listen"/"Gruppen" were mutually exclusive (`v-if`), so the group library
   was never visible while a list was open ⇒ drag-and-drop (the core interaction, PLAN.md §8) was
   impossible. `src/App.vue` rewritten: tabs Listen/Einstellungen, `.panes` flex container with
   `GroupLibrary.pane-groups` + `ListPane.pane-list`.
3. **HTTP 400 on add-item** — Nextcloud binds controller parameters **by name** from the JSON body;
   the frontend POSTs `{name, qty}` but `ApiController::addListItem` declared `array $item` ⇒
   `getParam('item')` = null ⇒ TypeError ⇒ Dispatcher returns a **bare empty 400**
   (`lib/private/AppFramework/Http/Dispatcher.php`). Audited all endpoints: this was the only
   mismatch. Signature fixed to `addListItem(string $id, string $name = '', string $qty = '',
   string $note = '')`. **Lesson: unit tests with stubs cannot catch this — the HTTP E2E script
   (`tools/httpe2e.py`) now guards it.**
4. **`ListService::addItem` data loss** — it ran the whole list through `GroupService::normalizeItems`
   (group-template semantics), silently dropping `checked`, `fromGroup`, `fromGroupItem` of all
   existing items. Fixed to append the new item verbatim. Regression test `tests/php/ListItemAddTest.php`.
5. **Sortable refresh race in `ListPane.onEnd`** — it emitted `refresh` *before* awaiting
   `reorderList`, so the GET could re-render the stale server order and snap the drag back. Now
   awaits the PUT first (matches GroupLibrary and all other actions).
6. **Long lists/groups were clipped with no scrollbar** (found when testing locally). Nextcloud's
   `#content` is `display:flex; position:fixed; height:var(--body-height); overflow:clip` (server.css),
   and our app is placed directly in it (no `#app-content` scroll wrapper), so anything taller than the
   viewport was clipped and unreachable. Fix in `App.vue`: `.app` is now `height:100%; box-sizing:border-box;
   display:flex; flex-direction:column`, with a new `.app-content` region (`flex:1 1 auto; min-height:0;
   overflow-y:auto`) wrapping the panes/settings so the header stays fixed and the content scrolls.
   Verified on NC 34 and NC 33 (15-item list scrolls to the last item).

---

## FIXED earlier this session — frontend l10n (kept for context)

**Bug:** UI strings stayed English with lang=de. **Root cause:** `.htaccess` serves only a fixed
static-extension list (`css|js|mjs|…`); `.json` is not in it, so `@nextcloud/l10n`'s fetch of
`l10n/de.json` is rewritten to `index.php` and 404s. The working mechanism is `l10n/{lang}.js`
calling `OC.L10N.register(appId, {…}, pluralForm)`, added by the template function `translation($app)`
→ `Util::addTranslations()` → `JSResourceLocator`'s `/l10n/` special case. Apps are **not**
auto-included — they must call `translation()`. `loadTranslations()` returns early when the app is
already registered, so no `loadTranslations()` call is needed in `main.js`.

**Fix (commit `9e17fee`):** `scripts/build-l10n.mjs` generates `l10n/{lang}.js` from
`l10n/{lang}.json` (de.json stays source of truth); hooked into `npm run build`/`watch`
(`npm run l10n` standalone), `make deploy` (new `l10n` target) and `make appstore`.
`templates/index.php` calls `translation('yet_another_shopping_list')` **before** `script(..., 'main')`.
`l10n/*.js` gitignored. Regression tests in `tests/php/L10nFormatTest.php`.

---

## Dev environment (podman; no sudo, no host PHP)

- Container **`yasl-nc`**, image `nextcloud:34`, SQLite, **admin/admin**, port **8080**.
- Container **`yasl-nc33`**, image `nextcloud:33` (min-version smoke test), port **8081**, volume
  `yasl-data33`; recreate with `make dev-up-nc33`.
- **No bind mount** (removed to avoid SELinux relabel friction). The app is copied into the
  container; data persists in named volumes. Notes 6.1.1 + Cookbook 0.11.12 in `custom_apps` with
  built assets. Admin language `de` (set by dev-up; **required** for the cookbook folder check —
  folder resolution uses `t('Recipes')`, which is `/Rezepte` only for a German user).
- Data lives at `/var/www/html/data/admin/files/` — lists in `Einkaufsliste/lists/`, exports in
  `Notes/`, cookbook recipes in `Rezepte/`.

**Commands:**
```bash
make dev-up       # (re)create the dev container (NC 34, :8080): app + notes/cookbook + lang de
make dev-up-nc33  # (re)create the min-version container (NC 33, :8081), same setup
make deploy       # tar-sync the repo into the running container + reload Apache (clears opcache)
make test         # PHPUnit 11 via php:8.3-cli container
make testhttp     # HTTP E2E against :8080 (stdlib python3, no deps)
python3 tools/httpe2e.py http://localhost:8081   # same E2E against the NC 33 container
make build        # npm ci + npm run build (frontend -> js/main.js; postbuild moves css to css/main.css)
make appstore     # package build/yet_another_shopping_list.tar.gz
```

**Gotchas:**
- **Browser cache:** all scripts share a server-wide `?v=` hash that does not change on deploy, so a
  redeploy can serve a stale `main.js`. Workaround: `fetch(url, {cache:'reload'})` for the app's
  script/css URLs, then reload (the browser tooling does this).
- **curl/HTTP auth recipe** (used by `tools/httpe2e.py`): GET `/login`, extract
  `data-requesttoken="…"`; POST `/login` with an `Origin: http://localhost:8080` header (**required**
  — without it: `LOGIN_MSG_INVALID_ORIGIN`) and fields `user/password/requesttoken/rememberme`;
  then GET `/apps/dashboard/` for a fresh requesttoken for API calls (missing token → 412).
- WebDAV (used for cookbook fixtures) needs the `requesttoken` header too; MKCOL on an existing
  folder returns 405; URLs must not contain spaces.
- `tools/e2e.php` is excluded from the deploy tar; `tools/httpe2e.py` runs on the host (python3).

---

## Git state

Branch `main`, recent commits (newest first):
```
<HEAD> Makefile: dev-up-nc33 target + fresh-container mkdir fix; HANDOFF
a48e529 Add HTTP E2E script (make testhttp) + HANDOFF update
50cc4cc UI: two-pane layout per PLAN.md sec.8; German strings; Sortable race fix
15a6953 Fix add-item: bind JSON body params by name; preserve item state
9e17fee Fix frontend l10n: generate l10n/{lang}.js wrappers, load via translation()
a3ab575 Add HANDOFF.md: session state, fixed bugs, open frontend-l10n issue, dev commands
604c9b8 Fix routing/CSRF/lock-race; copy-based dev deploy
46c7895 README: document source-install fallback for Notes/Cookbook (built assets required)
d3650f7 Fix l10n/de.json format: wrap translations in the required envelope
43491ff Implement Yet Another Shopping List Nextcloud app (M1-M6)
5a99850 first commit
```
Nothing has been pushed to `origin` yet.

---

## Remaining TODO

- **Visual drag-reorder** (SortableJS items & groups) could not be driven by synthetic events in the
  automated browser — the reorder APIs are covered by `make testhttp`, and the Sortable wiring is
  verified in code, but a human should do one real drag to be sure.
- Optional polish per PLAN.md (psalm / php-cs-fixer / ESLint light passes).
- Production packaging is settled: `make appstore` tarball; `l10n/*.js` generation is part of
  `npm run build`, so the shipped tarball includes it (verified).

**Done this session (was TODO before):** min-version smoke test on NC 33 — fresh container via
`make dev-up-nc33`, app enabled, all 29 HTTP E2E checks green, page renders with `l10n/de.js`
before `main.js` and correct German strings. Also fixed a latent `dev-up` bug: it never created
`custom_apps/<app>` before the tar deploy, so a truly fresh container failed the copy.