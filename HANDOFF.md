# Handoff — Yet Another Shopping List (Nextcloud app)

Last updated: 2026-12-08 (session end). Repo: `/home/user/git/yet_another_shopping_list`, branch `main`.

## TL;DR

The app **works end-to-end in the dev container**: page loads, Vue UI renders, API works,
groups/lists/export/import logic is implemented and unit-tested. **One open bug remains:
the frontend (Vue) UI stays English even when the instance language is German** (backend l10n
works). The root cause is identified; the fix is the next task. See "OPEN ISSUE" below.

---

## What works (verified in the browser this session)

- App page loads: `http://localhost:8080/apps/yet_another_shopping_list/page/main` → HTTP 200.
- Vue app mounts at `#yet-another-shopping-list`; tabs **Lists / Groups / Settings**, "Add list"
  button, empty-state text render correctly.
- API works: `GET /api/groups` → `{"groups":[]}`, `GET /api/lists` → `{"lists":[]}` (200).
- Data folder `/Einkaufsliste` (+ `lists/` subfolder) is created on first use.
- Backend l10n works: page title renders **"Einkaufsliste"** when language=de.
- PHPUnit: **43 tests / 268 assertions green** (`make test`).
- Notes 6.1.1 + Cookbook 0.11.12 installed in the dev container **with built JS assets**.

Not yet browser-verified (implemented, but not clicked through): dragging a group onto a list,
inline item edit, check/reorder, "clear checked", export-to-Notes, checkbox round-trip sync,
Cookbook import, re-add. These are covered by unit/E2E logic but need a manual UI pass.

---

## Bugs found & fixed this session (all committed)

1. **`l10n/de.json` wrong format** (`d3650f7`) — was a flat map; Nextcloud's L10N loader requires
   `{"translations": {...}, "pluralForm": ...}`. The flat map crashed navigation init
   (`array_merge(null)`) → "Interner Serverfehler" on every login. Rewrapped + regression test
   (`tests/php/L10nFormatTest.php`).
2. **Route attribute class/signature** (`604c9b8`) — controllers imported the non-existent
   `OCP\AppFramework\Route`; NC 33–35 use `OCP\AppFramework\Http\Attribute\Route` with constructor
   `(string $type, string $verb, string $url, ...)`. Wrong import ⇒ **no routes registered ⇒ 404**.
   Fixed both controllers to `#[Route(Route::TYPE_FRONTPAGE, 'GET'|'POST'|..., '/path')]`.
   Verified all 22 routes register (`yet_another_shopping_list.page.index` + 21 `api.*`).
3. **Missing `#[NoCSRFRequired]` on `PageController::index`** (`604c9b8`) — a plain page GET carries
   no request token, so SecurityMiddleware rejected it with **412 "CSRF check failed"**. Added the
   attribute (same pattern as the files app's page controllers). API endpoints keep CSRF protection
   because `@nextcloud/axios` sends the `requesttoken` header automatically.
4. **Lock race on parallel folder creation** (`604c9b8`) — the frontend fires `/api/groups` and
   `/api/lists` simultaneously on mount; both try to create `/Einkaufsliste`, the loser got
   `LockedException` → **500**. `FolderResolutionService::ensureFolder()` now catches
   `OCP\Lock\LockedException`, waits, and returns the folder once the winner created it.
   `JsonStorage::listsFolder()` routed through it. Verified: two parallel authenticated requests
   both return 200 and the folder is created.

---

## OPEN ISSUE — frontend l10n stays English (NEXT TASK)

**Symptom:** with instance/user language = `de`, the page title is German ("Einkaufsliste") but the
Vue UI strings are English ("Lists", "Groups", "Settings"). `document.documentElement.lang === "de"`.

**Root cause (established):**
- `@nextcloud/l10n`'s `loadTranslations(app)` fetches `generateFilePath(app,'l10n', lang+'.json')`
  → `/custom_apps/yet_another_shopping_list/l10n/de.json`.
- The server `.htaccess` rewrite sends any request whose file does **not** end in an allowed static
  extension (`css|js|mjs|svg|gif|ico|jpg|jpeg|png|webp|html|otf|ttf|woff2?|map|webm|mp4|mp3|ogg|wav|flac|wasm|tflite`)
  to `index.php`. **`.json` is not in that list** ⇒ the l10n JSON is routed to Nextcloud and 404s.
  Confirmed: `curl /custom_apps/{app}/l10n/de.json` → 404 (Nextcloud HTML 404), while `.../js/main.js` → 200.
- The mechanism that actually works: Nextcloud loads **`l10n/{lang}.js`** (`.js` is allowed, served
  directly). Those files call `OC.L10N.register("<appId>", {...}, pluralForm)`. Core apps ship BOTH
  `de.json` (source) and `de.js` (generated wrapper). Example: `/var/www/html/apps/files/l10n/de.js`
  exists and starts with `OC.L10N.register("files", {...})`.
- Frontend globals present: `_oc_l10n_registry_translations`, `_oc_l10n_registry_plural_functions`,
  `_nc_l10n_language`, `_nc_l10n_locale`.
- Verified our app (and Notes) `de.json` both 404 on direct fetch ⇒ our translations never load.

**To do tomorrow:**
1. Determine how an app's `l10n/{lang}.js` gets referenced/loaded on its page. Investigation
   pointers already found:
   - `lib/private/Template/JSResourceLocator.php:52` — special-cases resources containing `/l10n/`.
   - `lib/private/L10N/Factory.php` (lines ~577–616) — resolves `l10n/` dirs per app/core.
   - Check whether the `.js` is auto-included for the active app, or whether apps must register it
     (e.g. via `script()`/initial state), or whether it's produced by a build step.
2. Generate `l10n/de.js` from `l10n/de.json` in the `OC.L10N.register("yet_another_shopping_list",
   {...}, pluralForm)` format. Decide where the generation lives (a small node script in `scripts/`,
   run by `npm run build`, is the likely home — keep `de.json` as source of truth).
3. Re-deploy (`make deploy`), reload, confirm the Vue UI shows German ("Listen", "Gruppen", …).
4. Alternative hypothesis to rule out: maybe the `.json` fetch is *supposed* to work and the 404 is
   specific to pretty-urls/`custom_apps`; but evidence (both apps 404, `.js` mechanism present) points
   to the `.js` route being correct.

**Useful diagnostics already run:**
- `podman exec yasl-nc curl -s -o /dev/null -w "%{http_code}" http://localhost/custom_apps/<app>/l10n/de.json`
- Browser: `performance.getEntriesByType('resource')` filtered for `.json`/`l10n` (showed the `.js` l10n loads).

---

## Dev environment (podman; no sudo, no host PHP)

- Container **`yasl-nc`**, image `nextcloud:34`, SQLite, **admin/admin**, port **8080**.
- **No bind mount** (removed to avoid SELinux relabel friction). The app is copied into the
  container; data persists in named volume **`yasl-data`**. Notes + Cookbook live in `custom_apps`
  with built assets.
- Admin language currently set to `de` (`occ user:setting admin core lang de`).

**Commands:**
```bash
make dev-up    # (re)create the dev container: fresh Nextcloud + enable app + install notes/cookbook
make deploy    # tar-sync the repo into the running container + reload Apache (clears opcache)
make test      # PHPUnit 11 via php:8.3-cli container
make build     # npm ci + npm run build (frontend -> js/main.js; postbuild moves css to css/main.css)
make appstore  # package build/yet_another_shopping_list.tar.gz
```
- Login is JS-only; `curl` login does not work — use a real browser at `http://localhost:8080`.
- `tools/e2e.php` is **excluded from the deploy tar**, so it is not inside the container; to run E2E,
  copy `tools/` in separately or adapt the path.
- After host-side file edits, if the container can't read them (only relevant if a bind mount is
  re-added), run `make selinux`.

---

## Git state

Branch `main`, recent commits:
```
604c9b8 Fix routing/CSRF/lock-race; copy-based dev deploy
46c7895 README: document source-install fallback for Notes/Cookbook (built assets required)
d3650f7 Fix l10n/de.json format: wrap translations in the required envelope
43491ff Implement Yet Another Shopping List Nextcloud app (M1-M6)
5a99850 first commit
```
Working tree is clean at the time of writing (this HANDOFF.md is the only new/uncommitted file).
Nothing has been pushed to `origin` yet.

---

## Broader remaining TODO (from PLAN.md, beyond the l10n bug)

- Manual UI pass: drag group → list, inline edit, check/reorder, clear-checked, export, round-trip
  sync, Cookbook import, re-add (touch fallback too).
- Min-version smoke test on `nextcloud:33` before release (flip compose image / dev container).
- Decide production packaging: `make appstore` tarball; ensure `l10n/*.js` generation is part of the
  build so the shipped tarball includes it.
- Optional polish per PLAN.md (psalm/php-cs-fixer/ESLint light passes).