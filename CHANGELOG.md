# Changelog

All notable changes to the Olympos website and plugin project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the plugin adheres to semantic versioning.

## [Unreleased]

### Security

- The staff login lockout now also applies when signing in with an email address.
- Staff accounts can no longer use application passwords.
- "Delete all data on uninstall" now removes meet settings and staff account details too.
- Requires WordPress 6.2 (already needed by the database queries). Plugin 1.6.0, theme 0.3.1.

### Fixed

- Page titles were invisible on the dark theme.

### Added

- Meet desk, champion categories and team champion set in WP Admin, team games with their own team sizes, hand editing of draws, high jump by bar with countback, timetable clash warnings, an offline warning on the judge screen, and a countdown page for the main school site.
- Heat to semi-final and final qualifiers, field attempts with countback, relay reserves and change requests, bonus house points, and a switch to hide public standings (`Migration0013`).
- Relay team entries with house teacher approval, first-round start lists, judge assignment and a judge result screen, and an individual medal report (`Migration0012`).
- Change requests: a house teacher asks to withdraw or replace a locked entry and an administrator decides (`Migration0011`). Events and athletes with entries can no longer be deleted.
- Event-by-event entry locking for the meet teacher (**Sports Meet > Entry locks**, `Migration0010`). Locked events refuse adding, removing and status changes; lock and unlock are audited.
- Custom hybrid WordPress theme scaffold at `app/theme/olympos-theme/` (classic PHP templates + `theme.json` design tokens, self-hosted fonts, accessible mobile nav, and defensive `[ssm_*]` shortcode integration).
- Top-level documentation structure under `docs/architecture/`, `docs/database/`, `docs/workflows/`, and `docs/decisions/` (including master build plan `roadmap.md`, `meet-operations.md`, `system-design.md`, and ADRs `0001-separate-theme-and-plugin.md` and `0002-two-site-architecture.md` with confirmed subdomain `olympos.cwwkcc.lk`, approved English full names, manual DoB retention, configurable multi-category champions, and standard points-based team champion).
- Repository-level `AGENTS.md`, `tests/README.md`, and expanded `.gitignore`.
- Theme design and preview documentation in `docs/design/`, recording the user's screenshot-led visual direction, image workflow, shortcode/data boundary, and LocalWP review checklist.

### Changed

- Reorganized repository to industry-standard layout: moved `plugin/olympos/` to `app/plugin/olympos/` (preserving Git history) and repointed LocalWP symlinks.
- Updated `Author` header in `app/plugin/olympos/olympos.php` to `Cinderax`.
- Reworked `olympos-theme` to follow the user's dark, photo-led screenshots with lime accents instead of the AI Studio HTML prototype; added a featured-image hero, labeled temporary photo artwork, and native Gallery block support. Meet data continues to come from guarded plugin shortcodes; bumped theme asset version to `0.3.0`.

## [1.5.0] - 2026-12-27

### Added

- Entry approval workflow (`Migration0009`), house teacher approvals, and captain draft submissions in the entry form.
- Entry approval workflow tests and success notice when saving entry rules.
