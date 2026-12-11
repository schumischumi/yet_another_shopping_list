# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Version lines use the `## <version> – <date>` form so the Nextcloud App Store
can parse them (its matcher is `^## (\d+\.\d+\.\d+)`, plus `## [Unreleased]` for
pre-releases).

## [Unreleased]

## 1.0.0 – 2026-12-11

### Added
- Shopping lists built from reusable ingredient groups. Drag a group onto a list
  to add it as a snapshot copy (with a tap fallback for touch devices).
- Lists are written directly into the Nextcloud **Notes** app as markdown, into a
  configurable category folder, and kept in sync both ways automatically — no
  manual export or sync step.
- Checkbox state round-trips between the app and the markdown file, so ticking an
  item in Notes updates the app (and vice versa).
- Import ingredients from cookbook recipes: pick a recipe and add its ingredients
  to a list.
- "Built from" history per list with one-click re-add of a group.
- German user interface and translations.
- All data stored as JSON in a regular Nextcloud folder; the markdown lives in
  Notes, so the app never keeps a private data store.