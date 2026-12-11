# Go-live checklist — Nextcloud App Store

Getting **Yet Another Shopping List** listed on [apps.nextcloud.com](https://apps.nextcloud.com).

Status: v1.0.0 prepared, repo public, tests green. This file lists what is done and
what still needs to happen before (and for) the App Store submission.

> **License decision:** Nextcloud's app-store rules require apps to be licensed under
> **AGPL-3.0-or-later or any compatible license** — it is *not* a free choice. We therefore
> keep **AGPL-3.0-or-later** (the safe, unambiguously-compliant option, same as Nextcloud
> itself). Switching to MIT would be a gamble at review time, because "compatible license"
> is a policy clause reviewers judge and they most likely mean copyleft-compatible.

---

## Done ✅

- [x] Public GitHub repo, pushed (`main` @ `78b5a01`).
- [x] Tests pass — 51 PHP tests (427 assertions) + HTTP E2E against a real instance.
- [x] German UI / translations complete (`l10n/de.json` + generated `de.js`).
- [x] `LICENSE` added — AGPL-3.0 (canonical text).
- [x] `CHANGELOG.md` added — App-Store-parseable version lines (`## 1.0.0 – 2026-12-11`).
- [x] `info.xml` licence updated to SPDX `AGPL-3.0-or-later` (was the deprecated `agpl`).
- [x] App ID `yet_another_shopping_list` is valid (lowercase + underscores, ≤ 32 chars).
- [x] `category` = `tools` (valid store category).
- [x] Dependencies declared (PHP ≥ 8.1; Nextcloud 33–35).

## To do — naming & metadata (repo)

- [ ] **Find a better name.** Change the `<name>` in `appinfo/info.xml` (the technical
      **app ID stays** `yet_another_shopping_list` — only the display name changes).
      Constraint from the store rules: the name **must not contain "Nextcloud"**.
      Current name "Yet Another Shopping List" is a placeholder — pick something
      clearer/branded (and check it isn't taken on the store).
- [ ] Update the `info.xml` `<description>` — it still describes the old manual
      "Export to Notes folder" flow. Reflect the new behaviour: automatic write into a
      Notes **category** folder + two-way checkbox sync, no manual buttons. This is the
      store's user-facing text, so keep it accurate and appealing.
- [ ] `max-version` — the rules require compatibility with the **latest Nextcloud release + 1**.
      NC 35 is the latest stable, 36 upcoming. Verify/bump `max-version` at release time.
- [ ] Confirm the copyright holder name + year to use in license/source headers
      (implied: Sebastian Schumacher, 2026).
- [ ] (optional, Nextcloud convention) add SPDX/copyright headers to the PHP/JS source files.

## To do — packaging (App Store archive)

- [ ] The store requires the release archive to contain **exactly one top-level folder**
      named after the app ID (`yet_another_shopping_list/`) with `appinfo/info.xml` inside.
      The current `make appstore` puts files at the archive **root** (`./js/...`), which
      would be rejected. Add/adjust a packaging target that wraps everything in a
      `yet_another_shopping_list/` folder.
- [ ] The archive must include the **built** assets (`js/main.js`, `css/main.css`,
      `l10n/de.js`) — the store does not build for you. (Already produced by `make build`.)

## To do — code signing & submission (you; needs your key + GitHub identity)

- [ ] Generate the signing key + CSR — the CN **must equal** the app ID:
      ```bash
      mkdir -p ~/.nextcloud/certificates && cd ~/.nextcloud/certificates
      openssl req -nodes -newkey rsa:4096 \
        -keyout yet_another_shopping_list.key \
        -out yet_another_shopping_list.csr \
        -subj "/CN=yet_another_shopping_list"
      ```
      **Keep the `.key` secret** — it signs every release.
- [ ] Submit the CSR for signing: via the web interface, or as a PR to
      `github.com/nextcloud/app-certificate-requests`. Your GitHub profile must show your
      email address. You receive the signed `yet_another_shopping_list.crt`.
- [ ] Submit the app for review at
      `https://apps.nextcloud.com/developer/apps/submit` (App ID, Repository URL, CSR).
- [ ] For each release, upload the `tar.gz` **plus its signature** at
      `https://apps.nextcloud.com/developer/apps/releases/new`:
      ```bash
      openssl dgst -sha512 \
        -sign ~/.nextcloud/certificates/yet_another_shopping_list.key \
        build/yet_another_shopping_list.tar.gz | openssl base64
      ```

## App-store rules to satisfy

- [ ] Use the **public Nextcloud API only**; don't break or slow down Nextcloud.
- [ ] Stay compatible with the latest Nextcloud release **+ 1**.
- [ ] Follow the Nextcloud **Code of Conduct**; no malicious intent (spying, back doors).
- [ ] App name must not contain "Nextcloud".
- [ ] (optional) Move the repo to the `github.com/nextcloud` organization — has extra
      requirements, but brings benefits.

## Known caveats (not blockers, already documented in README)

- iOS Notes apps don't reliably toggle markdown checkboxes (notes-ios #8 / #212,
  Nextcloud iOS #3877). Ticking works in the web UI and most desktop clients.