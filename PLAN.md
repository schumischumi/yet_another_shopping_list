# PLAN — "yet another shopping list" (Nextcloud app)

Status: **finalized plan, ready for implementation**
Created: 2026-12-08
Working directory: `/home/user/git/yet_another_shopping_list` (greenfield, empty)

> **First implementation step:** copy this file to `/home/user/git/yet_another_shopping_list/PLAN.md`
> (it is kept in the plan store during Plan mode, which only allows writes to `/home/user/.opencode/plan`).
> All subsequent work references the project-root copy.

---

## 1. Requirements (from the user)

1. A shopping list app.
2. Language not important; originally: hostable on Docker and runnable locally without Docker on Linux.
3. Ability to create **groups** of items (e.g. the ingredient list for an apple pie).
4. **Drag a group onto a shopping list**, then modify the items for that list.
5. Export format must be readable on an **iPhone via Nextcloud** (markdown for Nextcloud Notes suggested; I decide and give suggestions).
6. If possible: **import ingredient lists from Nextcloud Recipes (Cookbook)**.
7. Ideally build it as a **Nextcloud app** — then no local execution or Docker is needed at all; the user installs it into their Nextcloud. *(This supersedes requirement 2: Docker is only needed for development.)*
8. The app must **use the default folders created by the other apps** — e.g. Cookbook creates `/Rezepte` for a German user; never hardcode English paths like `/Recipes` or `/Notes`.
9. The shopping list must **remember old item groups** (like recipes) — decided: provenance **plus** a per-list group history.

## 2. Decisions (resolved questions)

| # | Question | Decision |
|---|---|---|
| D1 | Architecture | **Nextcloud app** (PHP 8.3 backend + Vue 3/Vite frontend). No standalone service, no Docker in production. |
| D2 | Target Nextcloud version | **Latest stable (33–35)**; `info.xml` `min-version="33"`, daily dev on `nextcloud:34`, smoke-test on 33 before release. |
| D3 | Export format | **Markdown with `- [ ]` checkboxes + round-trip**: app re-reads the exported file so ticks made on the phone sync back into the app. |
| D4 | Users | **Single user** (v1). Data stored in a normal folder, so Nextcloud folder sharing can still be used later. |
| D5 | Group memory | **Provenance (`fromGroup` per item) + per-list group history** (timestamped log with one-click re-add). Snapshot semantics — never live-linked. |
| D6 | Dev environment | **Minimal `compose.yaml` in the app repo**: official `nextcloud:34` image, SQLite, repo bind-mounted into `custom_apps/`. |
| D7 | Folder handling | **Discover the other apps' folders at runtime** from their config (localized defaults), per Section 5. |

## 3. Architecture overview

A standard Nextcloud app running inside the user's Nextcloud:

- **Backend:** PHP 8.3, attribute routes (`#[NoAdminRequired]`), Controller → Service → Storage layering, dependency injection via constructor type-hints.
- **Frontend:** Vue 3 (Composition API) + `@nextcloud/vue`, built with Vite (`npm run watch` / `npm run build`), mounted via `templates/index.php`.
- **Storage:** JSON files in a normal Nextcloud folder (file-first, like Cookbook) — free backup, sync, visibility, shareability.
- **Interop:** reads Cookbook's recipe folder config, reads/writes Notes' folder config, writes a `.md` file with checkboxes, parses it back.

## 4. Data model & storage

Default data folder: **auto-created localized default** (German: `/Einkaufsliste`), same pattern Cookbook/Notes use; overridable in settings.

```
/<data folder>/
├── groups.json              # reusable ingredient-group templates
└── lists/
    ├── weekly.json          # one file per shopping list
    └── party.json
```

Every file carries a `version` field for future schema migrations.

**Group** (template — never mutated by shopping):

```json
{
  "version": 1,
  "id": "apple-pie",
  "name": "Apfelkuchen",
  "source": { "type": "cookbook", "path": "/Rezepte/Apfelkuchen" },
  "items": [
    { "id": "…", "name": "Mehl", "qty": "200 g", "note": "", "order": 0 }
  ]
}
```

**Shopping list** (snapshot copies of group items, editable):

```json
{
  "version": 1,
  "id": "weekly",
  "name": "weekly",
  "groupHistory": [
    {
      "entryId": "…",
      "groupId": "apple-pie",
      "groupNameAtAdd": "Apfelkuchen",
      "addedAt": "2026-12-08T10:00:00Z",
      "itemIds": ["…", "…"]
    }
  ],
  "items": [
    {
      "id": "…", "name": "Mehl", "qty": "200 g", "note": "",
      "checked": false, "fromGroup": "apple-pie", "fromGroupItem": "…", "order": 0
    }
  ]
}
```

**Group memory semantics (D5):**

- Groups are permanent templates; dragging never consumes or modifies them.
- Every list item carries `fromGroup` (source badge, re-add, diffing).
- `groupHistory` is an ordered, timestamped log of groups added to this list with **name snapshots** — survives group rename/deletion; powers a "Built from" panel with **one-click re-add** (appends the group's *current* items as a fresh copy + a new history entry).
- **No live links:** editing a group never changes existing lists; ticking items never touches the template.

## 5. Folder discovery — use other apps' default folders (D7)

No hardcoded English paths. Resolve at runtime, replicating each app's own logic (verified against source, Dec 2026):

### 5.1 Recipe import source (Cookbook)

1. Per-user config: `IConfig::getAppValue($uid, 'cookbook', 'folder')` — this is where `/Rezepte` is stored for a German user (stored in `oc_preferences` under app id `cookbook`, key `folder`; code default `/Recipes`).
2. If unset (Cookbook never opened): `'/' . $l10n->t('Recipes')` → German `/Rezepte`.
3. Fallback scan: locate a folder in the user root containing `*/recipe.json`.
4. Manual override in app settings as last resort.

### 5.2 Export target (Notes)

1. Per-user settings JSON: `IConfig::getUserValue($uid, 'notes', 'settings')` → JSON object with `notesPath`, `fileSuffix`, `customSuffix`, `noteMode`, … (Notes stores settings as a single JSON blob under key `settings`; `notesPath` is only persisted when non-default).
2. If absent, replicate Notes' `getDefaultNotesNode()` logic:
   - admin override `IConfig::getAppValue('notes', 'defaultFolder', 'Notes')`,
   - try that path in the user folder,
   - else localized `$l10n->t('Notes')` → German `Notizen` (checking existence like Notes does).
3. Create the folder if missing (Notes does the same on first note).
4. Export filename uses Notes' `fileSuffix`/`customSuffix` (default `.md`) so the file appears natively in Notes.

### 5.3 Our own data folder

Auto-created localized default on first save (German: `/Einkaufsliste`, via our own `$l10n->t()`), overridable in settings — consistent with how the other apps behave.

## 6. Export format & round-trip (D3)

- **Stable filename per list**, e.g. `Shopping - weekly.md` (respecting Notes' file suffix), overwritten on each export → the phone always edits the same file.
- Format:

  ```markdown
  # Shopping — weekly

  ## Apfelkuchen
  - [ ] 200 g Mehl
  - [x] 4 Äpfel
  ```

  - `##` sections derived from `fromGroup` + `groupNameAtAdd` snapshot; ad-hoc items get their own section (e.g. "Sonstiges").
- **Round-trip sync:** on list open + manual "Sync" button, re-read the md file:
  - `- [x]` → set `checked` on the matching item (matched by line text),
  - lines newly added on the phone → appended as unchecked ad-hoc items,
  - the file is the source of truth for `checked`; last-write-wins (fine for single user).
- **iPhone caveat (documented in README):** native Nextcloud iOS / Notes iOS apps *render* md checkboxes but tapping them is unreliable (upstream: notes-ios #8, #212, ios #3877). The reliable path is **Nextcloud Notes in Safari** (tap toggles the checkbox in the md) or any md app syncing over WebDAV (e.g. Obsidian + Remotely Save). The file stays plain `- [ ]` markdown regardless.

**Suggested alternatives (not in v1, documented as future options):**

- Nextcloud Tasks (VTODO/CalDAV) — real task-app checkbox sync, significantly more complexity.
- CSV — trivial to add later.

## 7. Cookbook import

- Detect Cookbook app installed (graceful message if not).
- Resolve folder per Section 5.1 → list recipe folders → parse `recipe.json` (schema.org Recipe):
  - `recipeIngredient[]` → group items (raw strings; split leading quantity heuristically into `qty` + `name`),
  - `name` → group name, `recipeYield` → group note/source.
- Creates a new **group** (template) — never directly a list.

## 8. UI (Vue 3)

- **Left pane — Groups library:** create/edit/reorder/delete groups, "Import from Cookbook" button (recipe picker dialog).
- **Right pane — Shopping list:** list selector (multiple lists), items with checkbox, inline name/qty edit, drag-reorder (SortableJS), add custom item, delete, "clear checked".
- **"Built from" panel** on the list: history entries (name snapshot + timestamp) with one-click re-add.
- **Drag & drop:** HTML5 DnD desktop; "+ add to list" tap fallback for touch (HTML5 DnD is unreliable on touch).
- **Settings (in-page):** data folder, export options (group headings on/off, unchecked-only vs all), Cookbook folder override, resolved-folder display (show which paths were discovered).
- Dark mode via Nextcloud theming; i18n-ready strings from day one.

## 9. Dev environment (D6)

**`compose.yaml` committed in the app repo** (clearly marked dev-only):

```yaml
services:
  nextcloud:
    image: nextcloud:34            # daily dev target; flip to nextcloud:33 for min-version smoke test
    ports: ["8080:80"]
    environment:
      SQLITE_DATABASE: nextcloud
      NEXTCLOUD_ADMIN_USER: admin
      NEXTCLOUD_ADMIN_PASSWORD: admin
      NEXTCLOUD_TRUSTED_DOMAINS: localhost
    volumes:
      - .:/var/www/html/custom_apps/yet_another_shopping_list
```

**Workflow:**

1. `docker compose up -d` → http://localhost:8080 (admin/admin).
2. Once: `docker compose exec -u www-data nextcloud php occ app:install notes` and `… app:install cookbook` (real integration targets for folder discovery/export tests).
3. `npm ci && npm run watch` on the **host** (Node 20/22) → hard-reload browser (app assets carry far-future cache headers).
4. `composer install` **inside the container** so `vendor/` matches container PHP.
5. Run npm on the host (never in-container) so build artifacts aren't root/www-data-owned.
6. `occ` via `docker compose exec -u www-data nextcloud php occ …`; enable the app: `occ app:enable yet_another_shopping_list`.

**Production (Docker-free):** README documents install = extract appstore tarball (built with `make appstore`) into `apps/` + `occ app:enable yet_another_shopping_list` on the user's existing Nextcloud.

**Version strategy:** `info.xml` `min-version="33"`; dev on 34; one-off smoke test on 33 before release (optionally later: CI matrix).

## 10. Repository structure

```
appinfo/info.xml              # id, name, nav entry, min-version 33, licence AGPL-3.0-or-later
appinfo/routes.php            # or attribute routes on controllers (NC 29+)
lib/AppInfo/Application.php   # bootstrap, keep boot() empty
lib/Controller/               # PageController (Vue mount) + ApiController (OCS)
lib/Service/                  # GroupService, ListService, ExportService,
                              # CookbookService, FolderResolutionService, SyncService
lib/Storage/                  # JSON file storage (folder-scoped, per user)
src/                          # Vue 3 + @nextcloud/vue + Vite (main.js, App.vue, components/)
templates/index.php           # mounts the Vue app
tests/php/                    # PHPUnit: md generation, round-trip parser, cookbook parser,
                              # folder resolution, group history
compose.yaml                  # dev-only
vite.config.js, package.json, composer.json, .nextcloudignore
README.md                     # install (tarball), dev setup, iPhone/Notes usage notes
```

Tooling: PHPUnit 11, php-cs-fixer, Psalm (light), ESLint; `make appstore` for packaging.

## 11. Milestones (each independently verifiable)

| # | Milestone | Verification |
|---|---|---|
| M1 | **Scaffold + dev env:** app skeleton, `compose.yaml`, Vue build pipeline, `FolderResolutionService` with unit tests | `docker compose up` → app appears in Nextcloud nav, page renders; `npm run build` works; PHPUnit green |
| M2 | **Groups CRUD + storage:** `groups.json`, create/edit/reorder, data-folder auto-creation | Create group in UI → file appears in `/Einkaufsliste`; PHPUnit for storage |
| M3 | **Lists + drag & drop:** multiple lists, drag group → list (copy with `fromGroup`), inline edit, check, reorder, custom items, clear-checked | Browser walkthrough incl. touch fallback button |
| M4 | **Export + round-trip sync:** md writer (stable filename, Notes suffix), checkbox parser, sync-back | PHPUnit for writer/parser; manual test: export → tick in Notes web → Sync → app reflects |
| M5 | **Cookbook import + group history UI:** recipe picker → group; "Built from" panel + re-add; `groupHistory` schema | Test against real Cookbook folder (`/Rezepte`-style); PHPUnit for history append/re-add |
| M6 | **Polish + package:** i18n strings, empty states, README (install + iPhone caveats), `make appstore` tarball | Extract tarball into a clean instance's `apps/` and enable — the release proof |

## 12. Risks & mitigations

| Risk | Mitigation |
|---|---|
| Notes config key drift across versions | Read the `settings` JSON defensively; fall back to replicating `getDefaultNotesNode()` logic; manual folder override in settings |
| Cookbook config key drift | Same pattern: config → localized default → `recipe.json` scan → manual override |
| iPhone checkbox tapping unreliable in native apps | Document Safari/Notes-web path; md stays plain text so any client works |
| md edited externally mid-session | Round-trip = last-write-wins on `checked`; name/qty edits from phone are additive |
| npm/composer run in-container → root-owned files | npm on host, composer in container (documented in README) |
| App assets cached after rebuild | Document hard-reload; assets carry far-future cache headers |
| Min-version (33) vs dev (34) drift | Pre-release smoke test on `nextcloud:33` image |

## 13. Out of scope for v1 (recorded for later)

- Nextcloud Tasks / VTODO export
- CSV export
- Live-linked groups (auto-propagating group edits into lists)
- Multi-user concurrent editing beyond Nextcloud folder sharing
- Publishing to the Nextcloud App Store (sideloading/tarball is enough for v1)
