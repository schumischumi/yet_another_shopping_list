# Yet Another Shopping List (Nextcloud app)

Shopping lists with reusable ingredient groups, for [Nextcloud](https://nextcloud.com).

- Create reusable **groups** of items (e.g. the ingredient list for an apple pie).
- **Drag a group onto a shopping list** — items are copied as an editable snapshot; the group template is never modified. On touch devices use the **"+ Add to list"** button on a group card (HTML5 drag & drop is unreliable on touch).
- **Keeps a markdown file in sync with the Notes app** automatically: each list is written as `- [ ]`-checkbox markdown into a **Notes category folder** (default `/Notizen/Einkaufsliste`, configurable in Settings), and ticking checkboxes in Nextcloud Notes syncs back into the app on the next load (round-trip) — no manual export or sync step.
- **Import ingredient lists from Nextcloud Cookbook** (recipe picker). The app uses the Cookbook app's *own* configured recipe folder — e.g. `/Rezepte` for a German user. No hardcoded English paths anywhere: Cookbook, Notes and the app's own data folder are all discovered at runtime from their configs, with localized defaults (`/Einkaufsliste`, `/Rezepte`, `/Notizen`).
- Every list remembers the groups it was built from: a **"Built from"** panel with name snapshots, timestamps and one-click **re-add** (appends the group's current items as a fresh copy).

## Storage layout

Data lives in plain JSON files inside a normal Nextcloud folder (default `/Einkaufsliste`, overridable in Settings), so it is synced, backed up and shareable like any other data:

```
/Einkaufsliste/
├── groups.json          # reusable ingredient-group templates
└── lists/
    └── weekly.json      # one file per shopping list
```

## Using it on the iPhone via Nextcloud

Each list is plain markdown with `- [ ]` checkboxes, written automatically into a category folder inside the Notes app (default `/Notizen/Einkaufsliste`) with the Notes app's file suffix, so it appears natively in Notes as its own folder.

> **Caveat:** the native Nextcloud iOS app and the Notes iOS app *render* markdown checkboxes, but tapping them is unreliable (upstream issues: [notes-ios #8](https://github.com/nextcloud/notes-ios/issues/8), [notes-ios #212](https://github.com/nextcloud/notes-ios/issues/212), [ios #3877](https://github.com/nextcloud/ios/issues/3877)). The reliable ways to tick checkboxes:
>
> - **Nextcloud Notes in Safari** (web UI): tapping a checkbox toggles it in the markdown; the change is folded back into the app automatically the next time you load it.
> - Any markdown app that syncs over WebDAV (e.g. Obsidian + Remotely Save).
>
> The file stays plain `- [ ]` markdown regardless, so no client is locked out.

Round-trip rules: the file is the source of truth for `checked` (last-write-wins, fine for a single user); lines added on the phone are appended as unchecked ad-hoc items.

## Installation (no Docker needed)

1. Build the tarball (or take a release tarball): `make appstore` → `build/yet_another_shopping_list.tar.gz`.
2. Extract it into your Nextcloud's `apps/` directory:
   ```bash
   tar -xzf yet_another_shopping_list.tar.gz -C /path/to/nextcloud/apps/yet_another_shopping_list
   ```
3. Enable it:
   ```bash
   php occ app:enable yet_another_shopping_list
   ```

Requirements: Nextcloud 33–35, PHP 8.1+. Optional: the **Notes** and **Cookbook** apps for export/import.

## Development environment (Docker optional)

`compose.yaml` is **dev-only** (official `nextcloud:34` image, SQLite, repo bind-mounted into `custom_apps/`):

```bash
docker compose up -d                          # http://localhost:8080 (admin/admin)

# once: install the real integration targets
docker compose exec -u www-data nextcloud php occ app:install notes
docker compose exec -u www-data nextcloud php occ app:install cookbook
docker compose exec -u www-data nextcloud php occ app:enable yet_another_shopping_list

# frontend on the HOST (Node 20/22) — never run npm in the container,
# so build artifacts aren't root/www-data-owned
npm ci && npm run watch

# composer inside the container so vendor/ matches the container PHP
docker compose exec -u www-data nextcloud composer install
```

If `occ app:install` fails (e.g. "Cannot write into apps directory"), install Notes/Cookbook from source instead. **A source clone ships no built JS assets** (you'd get "Could not find resource notes/js/notes-dashboard.js" and a broken Notes UI), so build them first and copy the result into `apps/`:

```bash
git clone --depth 1 https://github.com/nextcloud/notes /tmp/notes
git clone --depth 1 https://github.com/nextcloud/cookbook /tmp/cookbook
(cd /tmp/notes && npm ci && npm run build)
(cd /tmp/cookbook && npm ci && npm run build)
# copy into the container (excluding node_modules/.git), then chown www-data
```

After rebuilding assets, **hard-reload** the browser (app assets carry far-future cache headers).

**SELinux hosts (Fedora/RHEL):** the compose mount uses the `:z` shared label. If the dev container suddenly cannot read files after host-side edits (labels get rewritten), run `make selinux` (or `chcon -R 'system_u:object_r:container_file_t:s0' .`) to relabel the tree.

Min-version strategy: develop on 34, flip the compose image to `nextcloud:33` for a one-off smoke test before releasing.

### Tests

```bash
make test        # uses local phpunit/php, or falls back to the php:8.3-cli container
```

Unit tests cover: markdown generation, round-trip parsing/sync, Cookbook parsing, folder resolution (Cookbook/Notes/own defaults) and group history semantics. They run against lightweight in-memory OCP stubs — no Nextcloud server needed.

## Out of scope for v1

Nextcloud Tasks (VTODO) export, CSV export, live-linked groups, multi-user concurrent editing, App Store publishing. See `PLAN.md`.

## Documentation

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — how the app works internally: layering, data model, all API endpoints, dependencies, and how it interacts with the Nextcloud filesystem and the Notes/Cookbook apps.
- `PLAN.md` — original design decisions (D1–D7); `CHANGELOG.md` — version history; `go_live.md` — App Store checklist.

## Licence

AGPL-3.0-or-later