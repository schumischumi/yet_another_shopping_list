# Handover — Notes-style 3-column redesign: DONE, verified in browser

Session of 2026-12-10. Full project context, env setup and gotchas live in **HANDOFF.md**.

## Status
The redesign described below is **implemented, deployed and browser-verified** on `yasl-nc` (:8080).
`make test`: 47 tests / 422 assertions green. `make testhttp` (:8080): 29 checks green.
NC33 container (`make dev-up-nc33`, :8081) was being recreated for the min-version smoke test —
re-run `python3 tools/httpe2e.py http://localhost:8081` if it finished; the change is frontend-only,
so the PHP side is unaffected.

## What was built (matches the confirmed design from `notes_app.png`)
- **NEW `src/components/ListSidebar.vue`** — left column ~300px: list rows (name + `{n} Artikel`
  badge, ✕ delete on hover/active), new-list input + primary ＋ button, and a bottom-pinned
  `⚙ Einkaufslisten-Einstellungen` row. Emits `update:selected-id`, `refresh`, `error`,
  `open-settings`. Owns `createNewList`/`removeList`/`newListName`.
- **`src/App.vue`** — rewritten: three full-height flex columns with independent scroll
  (lists 300px translucent / groups `--groups-width` 250px / detail flex), a **7px draggable
  splitter** between middle and right (mousedown-drag, clamped 180–480px), and a **settings modal**
  (backdrop + card rendering `SettingsPane`) so the columns stay intact. Tabs and the app header
  are gone. Script logic (`refresh`, `onAddToSelectedList`, state) kept.
- **`src/components/ListPane.vue`** — list toolbar/select/create/delete removed (moved to the
  sidebar); detail kept (`BuiltFrom`, actions, Sortable items, add-item, drop target).
- **`src/components/GroupLibrary.vue`** — middle column: full-height flex, **sticky** toolbar with
  full-width primary `Neue Gruppe` + `Aus Cookbook importieren`, scrollable `library-scroll` area;
  group cards wrap actions under the info for the narrow width.
- **`l10n/de.json`** — added `"Shopping list settings": "Einkaufslisten-Einstellungen"` (the
  L10nFormatTest guards every used string).

## Design decisions worth keeping
- Sidebar background: `color-mix(in srgb, var(--color-main-background-translucent) 82%, transparent)`
  — theme-aware; ~0.8 alpha white over the blue body in light mode (the Notes look), dark translucent
  pane in dark mode. The raw `rgba(255,255,255,0.8)` would glare in dark mode.
- Active list row: `color-mix(in srgb, var(--color-primary-element) 10%, transparent)` background +
  3px primary left-border accent (the Notes pattern).
- **Badge text must NOT use `--color-primary-element-text`** — that is `#ffffff` (for text on
  primary buttons) and was invisible on the light badge. Use `--color-primary-element` for text.
- `#content` is a flex-row; the mount div `#yet-another-shopping-list` is a flex item that
  shrink-to-fits its content. Unscoped rule in App.vue: `#yet-another-shopping-list { flex: 1 1 auto; min-width: 0; }`.

## Browser-verified this session (light theme, admin lang=de, :8080)
- Column widths/positions measured: lists 300px @x8, groups 250px @x308, splitter 7px, detail flex @x565,
  all full height (662px), app fills `#content` (1264px).
- List switch moves the active accent + detail pane; checked items render struck through; columns
  scroll independently (8-item list scrolls, 4th group card scrolls in the middle column).
- Settings modal opens from the bottom row, backdrop dims the columns, ✕/backdrop closes.
- Splitter drag resized middle 250→310px (synthetic MouseEvents work for our own listeners).
- New-list input + ＋ creates and selects the list ("Testliste").
- German strings everywhere; console clean.

## Gotchas learned (add to HANDOFF)
- **App page URL is `/apps/yet_another_shopping_list/page/main`** (route `Route::TYPE_FRONTPAGE`
  `/page/{script}`); `/apps/yet_another_shopping_list` alone is a 404.
- Fresh installs show the **first-run wizard** (and a Hub promo inside it). Dismiss permanently with
  `DELETE /apps/firstrunwizard/wizard` (authenticated, requesttoken) — or delete the
  `firstrunwizard` rows from `oc_preferences` (didn't stick on its own).
- Drag-reorder still needs a human with trusted gestures (SortableJS); wiring unchanged.

## Visual-parity pass (after first feedback)
Compared a **live light-theme Notes screenshot** (same 1280×720 viewport) against ours and fixed the
mismatches: bordered group cards → plain Notes-style rows; gray pill item rows → transparent rows
with bare muted ✕ (📋 emoji removed); saturated blue badges → muted neutral pills; heavy gray
buttons → ghost/outlined secondary; wrapped toolbar button → single line; dashed BuiltFrom box →
subtle solid border; splitter gained a centered handle.

Also: `make testhttp` failed once with 500 on export — the **Notes editor in a browser session locks
the open note** (`oc_files_lock`, ttl=0). Cleared with `DELETE FROM oc_files_lock`; suite green again.

## Remaining / optional
- Visual sign-off by the user (they are the judge) — expect one round of tweaks.
- Dark-theme screenshot not captured (headless resolves light; CSS is variable-only so it should hold).
- Optional polish outstanding: psalm / php-cs-fixer / ESLint.