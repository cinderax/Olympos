# Olympos

WordPress plugin for managing an annual inter-house athletics Sports Meet: editions, houses, events, timetable, results approval and house standings.

**Status: Version 1.0 (all 7 milestones complete).** Roles and capabilities, editions, houses, audit history, settings, **event setup lists, events, rounds (heats and finals), timetable, copy-from-last-year and CSV import**. **Athletes (with strong privacy rules) and relay teams** are in too. **Scoring rules** (versioned, lockable, with a simulator), **result entry and approval** (with corrections, standings and medal table), **public shortcodes with caching & live refresh**, **announcements**, and **CSV exports** are all included.

Requires WordPress 6.0+ and PHP 8.1+. Tested on WordPress with MariaDB 10.11.

## Install (LocalWP first, never straight onto the live site)

1. Copy the `olympos` folder to `wp-content/plugins/` of your Local site, or upload the zip in **Plugins > Add New > Upload**.
2. Activate it. Tables and roles are created automatically.
3. Open **Sports Meet** in the admin menu. Create an edition, then add houses.
4. **Event Setup**: add event types, age groups, divisions and venues (or copy them from last year's edition).
5. **Events**: add events one by one, or use **Import CSV** (download the example file first). Each event starts with a single round; add heats and a final on the event's page.
6. **Athletes** (Results Manager or administrator): add athletes one by one or with **Import CSV** (columns: `name`, `house`, optional `age_group`, `division`, `admission_no`). Relay teams are built on a relay event's page: choose the house, then a runner for each leg.
7. **Scoring** (administrators): create the standard rules, then change them to match the school. **These are placeholders until the school confirms them.** Use _Try the rules_ to test made-up finishing orders. Everyone can read the rules.
8. **Results** (Results Manager enters, Approver approves): open a round from the board, enter who finished and their times (places are worked out if you leave them empty), then _Save and submit_. An approver checks the preview and approves; the person who submitted cannot approve their own. **Nothing counts until it is approved.** Corrections are new versions. See **Standings** for the house table and medals.
9. **Timetable**: add entries on each event's page, or import a timetable CSV. On the day, use the Timetable screen to mark entries delayed, in progress or completed.
10. **Announcements & Exports**: publish official notices (with priority and optional publish/expiry times) on **Sports Meet > Announcements**, and download UTF-8 CSV reports from **Sports Meet > Exports**.

## Public shortcodes

Place these shortcodes in any WordPress page or Elementor Shortcode widget:

- `[ssm_countdown]` — Live countdown to the configured start date/time (`edition` and `title` optional).
- `[ssm_standings]` — House points table and medal table (`show_medals="0"` to hide medals, `live="0"` to disable polling).
- `[ssm_timetable]` — Searchable, filterable event schedule (`day="YYYY-MM-DD"`, `today="1"`, `live="0"` optional).
- `[ssm_results]` — Approved event results directory (`limit="N"` for latest N rounds, `live="0"` optional).
- `[ssm_announcements]` — Published, non-expired announcements (`limit="5"`, `live="0"` optional).
- `[ssm_home]` — Combined public landing-page overview with branding, countdown, standings, timetable, recent results and announcements.
- `[ssm_house house="Red House"]` — Public house profile with rank, points, medals and event victories.
- `[ssm_archive]` — Public edition history, About, committee and contact information.
- `[ssm_records]` — School records configured in Sports Meet Settings.
- `[ssm_share url="..."]` — Social sharing links and public-page QR code.

All shortcodes fall back cleanly when no public edition is active and refresh automatically via `admin-ajax.php` when the active edition's `DataVersion` changes. See `docs/DEPLOYMENT.md` before going live.

Student privacy: only name, house, age group, division and an optional private admission number are stored; names never appear in the audit history; only the Results Manager, Results Approver and administrators can see the athlete list.

CSV tips: save from Excel or Google Sheets as **CSV UTF-8**; names in the file must match Event Setup; dates like `2027-02-10 09:00` or `10/02/2027 09:00`. The whole file is checked first and nothing is saved until it passes. Uploading the same file twice is safe.

## Giving people access

WordPress Administrators can do everything. For teachers, create a normal user and choose one of the Sports Meet roles in **Users > Add New**:

`Sports Meet Administrator`, `Event Manager`, `Results Manager`, `Results Approver`, `Announcement Manager`.

For two roles on one person use WP-CLI: `wp user add-role <login> ssm_results_approver`. See `docs/ARCHITECTURE.md` section 5.

## Data safety

Deleting the plugin **keeps** all data unless _Delete all data on uninstall_ is ticked in **Sports Meet > Settings**.

## Tests

The scoring engine has its own tests that need no WordPress at all:

```
php tests/unit/run.php
```

The full integration test, on a throwaway site only (it ends by erasing the plugin's data):

```
SSM_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file wp-content/plugins/olympos/tests/integration-test.php
```

## Conventions

See `AGENTS.md` (also the briefing for AI coding assistants), `docs/ARCHITECTURE.md` and `docs/SCHEMA.md`.
