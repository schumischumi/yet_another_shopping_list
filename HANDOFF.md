# Handoff — Yet Another Shopping List (Nextcloud app)

Last updated: 2026-12-09 (session end). Repo: `/home/user/git/yet_another_shopping_list`, branch `main`.

## TL;DR

The app **works end-to-end in the dev container**: page loads, Vue UI renders in the user's
language (German verified in the browser), API works, groups/lists/export/import logic is
implemented and unit-tested. The frontend-l10n bug from the 2026-12-08 session is **fixed**
(see "FIXED" below). Remaining work is manual UI verification and the min-version test.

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

## FIXED — frontend l10n (2026-12-09 session)

**Bug:** with instance/user language = `de`, the page title was German but the Vue UI strings
stayed English ("Lists", "Groups", "Settings").

**Root cause (confirmed):**
- `.htaccess` serves only a fixed list of static extensions (`css|js|mjs|...`); **`.json` is not in
  it** ⇒ a frontend fetch of `l10n/de.json` is rewritten to `index.php` and 404s (verified: our app
  and Notes `de.json` both 404; `files/l10n/de.json` even 401s). So `@nextcloud/l10n`'s
  `loadTranslations()` JSON fetch can never work on this server config.
- The working mechanism: the page includes **`l10n/{lang}.js`** script tags (`.js` is served
  directly), which call `OC.L10N.register("<appId>", {...}, pluralForm)` and populate
  `globalThis._oc_l10n_registry_translations`. The template function `translation($app)`
  (`lib/private/Template/functions.php` → `Util::addTranslations()` → `JSResourceLocator`'s `/l10n/`
  special case) is what adds those tags — apps are **not** auto-included; the app must call
  `translation()` itself. The core/enabled apps' l10n tags on our page (core, notifications, …)
  come from the same mechanism.
- `@nextcloud/l10n` v3's `loadTranslations()` returns early when the app is already registered,
  so script-tag registration alone is sufficient — no `loadTranslations()` call needed in main.js.

**Fix (committed):**
- `scripts/build-l10n.mjs` — generates `l10n/{lang}.js` from each `l10n/{lang}.json` (de.json stays
  the source of truth), in the core format `OC.L10N.register("yet_another_shopping_list",
  {...}, "nplurals=2; plural=(n != 1);")`. Hooked into `npm run build` / `npm run watch`
  (`npm run l10n` standalone), into `make deploy` (new `l10n` target) and `make appstore` (via build).
- `templates/index.php` — calls `translation('yet_another_shopping_list')` **before** `script(...,
  'main')` so `de.js` executes before the Vue bundle mounts (script order within an app = template
  call order; verified in the DOM). `l10n/*.js` gitignored as a build artifact.
- Regression test `tests/php/L10nFormatTest.php::testGermanJsWrapperMatchesTheJsonSource`
  (skips when de.js isn't generated yet).

**Verified in the browser (admin lang=de):** UI renders "Einkaufsliste / Listen / Gruppen /
Einstellungen / Liste anlegen / Erledigte entfernen …"; `yet_another_shopping_list` appears in
`_oc_l10n_registry_translations`; the `de.js` script tag precedes `main.js`; console clean.
English fallback verified (lang=en → no en.js tag — JSResourceLocator silently skips missing
translation files — UI in English, no errors). App-store tarball contains `l10n/de.js`.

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
- Production packaging is settled: `make appstore` tarball; `l10n/*.js` generation is part of
  `npm run build`, so the shipped tarball includes it (verified).
- Optional polish per PLAN.md (psalm/php-cs-fixer/ESLint light passes).