# Architecture

## 1. Constraints this design answers

These come from the real school site, not from theory:

| Fact about the live site                                             | Consequence                                                                                                                                                                                        |
| -------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Shared cPanel hosting, PHP time limit 30 s, 128 MB memory            | CSV import and recalculation run in small batches, never one long request                                                                                                                          |
| Upload limit 2 MB                                                    | Plugin zip and CSV files stay small; emblems are small images                                                                                                                                      |
| No page-cache plugin; PHP opcache nearly full                        | Public data is cached **by the plugin** (see section 6). Ask the host to raise opcache limits before launch                                                                                        |
| Security plugin set to restrict the REST API for logged-out visitors | Public pages must **not depend on the REST API** (section 6)                                                                                                                                       |
| Security plugin locks out an IP after a few failed logins            | Teachers share one school IP: allowlist it before event day                                                                                                                                        |
| Login URL is hidden by a login-URL plugin                            | Give teachers the custom login address; the plugin redirects them to Sports Meet after login                                                                                                       |
| Editors, teachers and students exist as WordPress users              | Use WordPress users, roles and capabilities. **No separate login system**                                                                                                                          |
| Content is English only                                              | No translation tables. (UI strings are plain English; wrap them in `__()` later only if ever needed)                                                                                               |
| Students are minors (PDPA)                                           | Only name, house, age group, division and an optional private admission number are stored. Per-edition setting for full names / initials / hidden. Names never enter the audit log. See section 6b |

## 2. Layers

```
 WordPress admin screens                 (later) public shortcodes + small AJAX/REST
        |                                        |
   Admin\Pages\*  --------------------->  Services\*      <- business rules, audit
   (HTML, forms, nonces, capability)             |
                                          Repository\*    <- SQL only ($wpdb->prepare)
                                                 |
                                          Database\*      <- table names, migrations
```

Rules that keep it maintainable:

1. **Pages never touch SQL; repositories never contain business rules.** Anything a rule (status changes, "only one current edition", "no deleting after Setup") lives in a **Service**, so the admin screens and any future REST/CSV import all obey the same rules.
2. **Services return `Result`** (`ok` + data, or errors), never echo or redirect.
3. **Every write is audited** by the service after it succeeds.
4. **All scoring arithmetic lives in `Domain/Scoring`**: pure classes with no WordPress calls, no database and no clock, working in whole hundredths of a point. They are tested with plain PHP (`php tests/unit/run.php`). Services load the stored rules into a `Domain\Scoring\Ruleset` and hand it to the engine; nothing else may calculate points.

## 3. Folder structure

```
olympos/
├── olympos.php   Plugin header, constants, autoload, hooks
├── uninstall.php                    Keeps data unless the school opts in to deletion
├── includes/
│   ├── autoload.php                 PSR-4 style: SchoolSportsMeet\X\Y -> includes/X/Y.php
│   ├── Plugin.php                   Boot: migrate, sync roles, login redirect, admin
│   ├── Activator.php  Uninstaller.php  Settings.php
│   ├── Capabilities.php             Capability list + role bundles
│   ├── Domain/Scoring/              PURE scoring engine, no WordPress calls:
│   │                                Ruleset  Entry  ScoredEntry  ScoreEngine  Standings  PlaceAssigner
│   ├── Database/    Tables  Migrator  Migrations/Migration0001 ... 0006
│   ├── Repository/  BaseRepository  LookupRepository (4 setup lists)  Edition  House
│   │                Event  Round  Schedule  Participant  Team  Scoring  ResultSet  Result  Announcement  Audit
│   ├── Services/    EditionService  HouseService  LookupService  EventService
│   │                RoundService  ScheduleService  SetupCopyService  ParticipantService
│   │                TeamService  RulesetService  ResultService  StandingsService
│   │                AnnouncementService  ExportService  PublicDataService  CsvImportService  EditionGuard  AuditLogger
│   ├── PublicPages/ Shortcodes (countdown, standings, timetable, results, announcements + admin-ajax polling)
│   ├── Support/     Result  Time  Diff  Csv  NameFormatter  Performance  DataVersion
│   └── Admin/       Admin  Flash  LoginRedirect  Pages/*
│                    (Dashboard Editions Houses Setup Events Timetable Results Standings Announcements Scoring Athletes Import Exports Audit Settings)
├── assets/          admin.css  admin.js  public.css  public.js
├── tests/           integration-test.php (throwaway site only)   unit/run.php (pure engine, any PHP)
├── docs/            ARCHITECTURE.md  SCHEMA.md  DEPLOYMENT.md
└── AGENTS.md  README.md
```

Not used on purpose: Composer, a DI container, a build step, external libraries. Fewer moving parts on a shared host.

## 4. Anatomy of a write (the pattern every future screen follows)

1. Browser posts a form to `admin-post.php` with a hidden `action`.
2. Handler calls `require_cap(...)` **first**, then `check_admin_referer(...)` (nonce).
3. Handler reads and sanitises input (`sanitize_text_field` and friends) into a plain array.
4. A **Service** validates, applies the rules, writes through a repository (always `$wpdb->prepare` / `$wpdb->insert|update`), then records the audit entry.
5. Failure: errors and the typed input are flashed and the user is redirected back to the form. Success: a flash message and a redirect (so refresh never re-submits).
6. Output is escaped at the point of printing (`esc_html`, `esc_attr`, `esc_url`).

## 5. Security and permissions

- The **capabilities** are the permission model; roles are bundles and can change without touching code. Menu items are hidden by capability, but each screen and each form handler **re-checks on the server**.
- WordPress administrators automatically hold every Sports Meet capability. Editors and subscribers hold none.
- Role bundles:

| Role                      | Can                                                                                                                       |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Sports Meet Administrator | everything below, and **the only role that can change the scoring rules**                                                 |
| Event Manager             | event setup lists, events, rounds, timetable, CSV import, quick status changes on event day (scoring rules are read-only) |
| Results Manager           | add/edit athletes and relay teams, import athlete CSVs, enter results (read-only access to events and timetable)          |
| Results Approver          | approve / reject / return results, view audit history, see the athlete list (read-only)                                   |
| Announcement Manager      | announcements                                                                                                             |

- Viewing editions, houses, events and the timetable needs only `ssm_access` (read-only); changing them needs the specific capability. **Seeing athletes' names is a separate capability** (`ssm_view_participants`), held only by the Results Manager, Results Approver and administrators: event managers and announcement managers cannot see student names anywhere, on the results screens they see names only the way the public would, following the edition's student-names setting (full, initials or hidden).
- **Separation of duties** (enforced by the server, not just hidden in the screen): the person who submitted a result set cannot approve it. An administrator may approve their own submission, and that is recorded in the audit history.
- Users who hold only Sports Meet roles are sent to the Sports Meet dashboard after login (`LoginRedirect`), so teachers never see unrelated WordPress screens.
- Giving one person **two** Sports Meet roles: WordPress' Users screen shows a single role dropdown. Use WP-CLI (`wp user add-role <user> <role>`) for now; a dedicated Access screen is planned. Do not re-save such a user from the Users screen, as the dropdown can replace their roles.

## 6. Data integrity

- **Optimistic locking** via `row_version`: a stale edit is refused with a clear message instead of silently overwriting.
- **One current edition** is enforced by a unique key on a nullable column (`is_current`: 1 or NULL).
- **Migrations** run under a MySQL `GET_LOCK`, record `ssm_db_version`, are re-runnable, and a failure is caught and shown as an admin notice with a 5-minute retry cooldown. A migration problem can never white-screen the public site.
- **Archived editions are read-only**; reopening one is possible but always audited.
- **Uninstall keeps all data** by default. The school's sports history is an archive.

## 6a. Events, rounds and imports (milestone 2)

- **Setup lists first.** Event types, age groups, divisions and venues are defined per edition. Events pick from them and CSV files must match their names (case does not matter), so a typo can never silently create a new age group.
- **Rounds.** Results will belong to a round, never directly to an event. An event starts with one `single` round; to add heats, change that round to Final first. Only rounds marked "counts for scoring" will earn house points.
- **Copy last year's setup.** `SetupCopyService` copies the four lists, active events and their rounds into an empty edition, all or nothing in one transaction. Timetable times are never copied.
- **CSV import is two steps, so a bad file cannot half-import.** `stage()` reads and validates every row exactly as the services would (a dry run, the same code path) and stores the checked rows temporarily, per user. `commit()` writes them in time-boxed batches (15 seconds, under the host's 30 second limit) and can be continued. Rows that already exist are skipped, so re-uploading a file is safe. A file with any error cannot be committed; the school fixes the spreadsheet and uploads again.
- **Event day.** The Timetable screen lists everything in time order with a one-tap status control (scheduled, delayed, in progress, completed, postponed, cancelled), protected by the same optimistic locking as every other edit.

## 6b. Athletes and student privacy (milestone 3)

- **Minimum data.** Name, house, optional age group and division, optional private admission number. Nothing else about the child exists in the database.
- **Names stay out of the audit log.** The log shows that "a name was edited", never the name. Error messages and CSV problem lists refer to rows and relay legs ("Leg 2"), never to a student.
- **Athletes are per edition and never copied forward.** Copying last year's setup brings events and lists, not children.
- **Erasure is possible.** An athlete can be deleted at any time unless they are in a relay team; the audit log does not need to be scrubbed because it never held the name.
- **Public pages must use `NameFormatter`.** It applies the edition's setting: full names, initials ("A. K. Perera") or hidden ("Athlete"). Printing `display_name` directly on a public page is a bug. Admission numbers are never public.
- **Imports are permissioned separately.** The athlete CSV needs the athlete-management capability; an event manager cannot import students, and a results manager cannot import events.
- **Relay teams** are composed in two steps on the event page: choose the house, then choose a runner for each leg from that house's active athletes who fit the event's age group and division. Messages and the audit entry contain athlete IDs and leg numbers, not names.

## 6c. Scoring (milestone 4)

**What exists:** the rules, the engine and a simulator, so the school can test its rules on made-up finishing orders on the Scoring screen. Real results are scored when approved (section 6d).

- **Engine** (`Domain\Scoring\ScoreEngine`): turns one round's finishing places into points and medals. Only entries that finished with a place can score; ties follow competition ranking (1, 1, 3); tied entries share a medal; an optional limit per house ignores the extra entrants so the next scorer moves up. Every rule is stated in the class comment and covered by `tests/unit/run.php`.
- **Standings** (`Domain\Scoring\Standings`): sums scored entries across rounds and orders houses by the championship basis; houses level on every criterion share a rank.
- **Rules are data, versioned and lockable.** `RulesetService` stores them; the edition points at its active ruleset. Locking happens when the first result is scored with a ruleset (milestone 5 calls `lock()`): from then on it cannot be edited or deleted, and changing the rules means creating a **new version**, so a past result can never change silently. Points are also stored on each result when it is approved (milestone 5), so even a mistaken rule edit could not rewrite history.
- **Only administrators change the rules** (`ssm_manage_scoring`). Everyone with Sports Meet access can read them and use the simulator, which keeps the scoring transparent.

### Placeholder rules the school must confirm

`Create the standard rules` gives a starting point, **not** the school's decision. Please confirm each line with the sports committee:

| Rule                                   | Placeholder                                                                                            | Alternatives built in                                                                                                                                              |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Points per place                       | 5, 3, 2, 1 for places 1 to 4, nothing after                                                            | any points for places 1 to 8; per age group; separate table for relays                                                                                             |
| Relay points                           | same as individual events                                                                              | many schools double them                                                                                                                                           |
| Ties                                   | each tied athlete gets the full points of the place                                                    | tied athletes share the points of the places they occupy                                                                                                           |
| Limit per house                        | none                                                                                                   | 1 to 20 entrants of a house can score per event; extra entrants earn nothing and the next scorer moves up (one common convention: confirm it matches the school's) |
| Medals                                 | gold, silver, bronze for places 1, 2, 3; tied entrants all get the medal and the next place is skipped | fixed                                                                                                                                                              |
| Did not start / finish, disqualified   | score nothing and take no place                                                                        | fixed                                                                                                                                                              |
| Championship                           | most points                                                                                            | most points then medals; most medals; most medals then points                                                                                                      |
| Houses level on the championship basis | share the rank                                                                                         | choose "points then medals" to break ties                                                                                                                          |

## 6d. Results (milestone 5)

```
 draft --submit--> submitted --approve--> approved  (published, scored, rules locked)
   ^                  |  |
   +---- withdraw ----+  +--return--> returned --(edit, submit)--> submitted
                         +--reject--> rejected   (final: start a new version)
```

- **Nothing counts until approved.** Standings, medals and (later) the public pages use only the published, approved set of each round.
- **Entry** is a mobile-first form per round. Officials choose the athlete (or team, for relays), say what happened (finished, did not start, did not finish, disqualified, no result), and give a place and/or a measured result. If every finisher has a measured result and no places are typed, the system works out the places. Only athletes who fit the event's age group and division can be chosen. Problems are reported by row number, never by name.
- **Approval** is done by someone with the approver permission who is **not the person who submitted it** (administrators excepted and audited). The approver sees a preview of the points and medals before approving. Returning or rejecting requires a reason, stored with the set (not in the audit log, because it may mention a student).
- **Scoring happens at approval**, by the pure engine, using the edition's active ruleset. Points, medals and the place that counted are stored on every row together with the ruleset used, and that ruleset is locked. Rounds that do not count for scoring (heats) store zero points and no medals.
- **Corrections are new versions.** "Start a correction" copies the approved results into a new draft. While it is pending, the approved results stay in force; when the correction is approved it replaces them (the old version becomes `superseded` and is kept) in one atomic step. The database allows only one published set per round.
- **Concurrency.** Saving uses optimistic locking, and every status change is a guarded update, so a double click or two officials cannot approve twice or overwrite each other. Replaying an approval changes nothing.
- **Recorded results are protected.** Athletes, teams, rounds, events, houses and event types that have results cannot be deleted; an athlete's house and an event type's measure cannot change once results exist.
- **The board.** Results lists every round in timetable order with its status (not started, draft, waiting for approval, returned, approved, rejected, correction in progress), so an organiser sees at a glance what is still outstanding. Standings shows the house table, medal table and the approved results of every round.

## 7. Public delivery (milestones 6 & 7)

Because the REST API is restricted for logged-out visitors on this site, and there is no page cache:

1. **Server-rendered shortcodes** (`[ssm_standings]`, `[ssm_timetable]`, `[ssm_results]`, `[ssm_countdown]`, `[ssm_announcements]`) implemented in `PublicPages\Shortcodes` and placed in WordPress/Elementor pages with the Shortcode widget. Content is in the HTML, works without JavaScript, and needs no REST call.
2. **Plugin-level caching:** each edition has a `data_version` counter (`Support\DataVersion`) bumped whenever public-facing data changes (results approved, timetable, events, rounds, houses, editions, lookups, rulesets, announcements, or athlete/team name edits). Rendered data is cached in transients keyed by `edition_id` and `data_version` via `Services\PublicDataService`.
3. **Live refresh:** `wp_ajax_ssm_poll` / `wp_ajax_nopriv_ssm_poll` checks `data_version` every 30 seconds while the tab is visible; when `data_version` changes, `wp_ajax_ssm_render` / `wp_ajax_nopriv_ssm_render` refreshes each shortcode block without losing active filter selections.
4. Assets (`assets/public.css`, `assets/public.js`) are enqueued **only on pages containing our shortcodes**, and polling config is passed with `wp_add_inline_script`.

## 8. Testing

- `tests/integration-test.php` drives the real services, repositories, roles and screens inside WordPress (550 checks at this milestone: everything from earlier milestones plus result entry validation (with row-numbered, name-free messages), places worked out from times and distances, submit / withdraw / return / reject / discard, separation of duties and the administrator exception, approval storing points and medals, locking the scoring rules, heats earning nothing, relays using the relay column, the per-house limit in a real approval, corrections superseding approved results with the standings following them, the one-published-set database rule, audit entries without names or reasons, every protection against deleting or changing records that have results, approval refused without scoring rules, archived editions closed, and the Results and Standings screens rendered as administrator, entry person, approver and event manager). **Run it only on a throwaway site**; it ends by uninstalling the plugin's data.
- It has also been run against real HTTP on WordPress with MariaDB 10.11: login, every form handler, multipart CSV upload, preview, commit, replaying a used import token, nonce failure, template download, creating a relay team through the two-step form, and Sports Meet-only users being refused (403) on every restricted screen and form post (an event manager cannot open or upload athletes; an approver can read but not change them). For results: the entry person starts, saves and submits through the real forms, an approver approves, a replayed approval changes nothing, returning needs a reason, the entry person sees the reason, and a person holding both roles who submitted a set is refused by the server when they force an approval request.
- `tests/unit/run.php` (98 checks) tests the pure scoring engine, the time and distance parser and the place assigner with plain PHP: no WordPress, database or Composer needed (`php tests/unit/run.php`). Every expected number was worked out by hand: ties under both policies, three-way ties, non-finishers, the per-house limit (including ties across the boundary), age-group columns, relays, rounding to hundredths, and house standings under all four championship bases.

## 9. Milestones

| #         | Scope                                                                                                                                       |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| M1 (done) | Roles and capabilities, editions, houses, audit log, migrations, settings                                                                   |
| M2 (done) | Event types, age groups, divisions, venues, events, rounds, timetable, copy from last year, CSV import (events and timetable)               |
| M3 (done) | Athletes, relay teams, athlete CSV import, separate permission for seeing student names                                                     |
| M4 (done) | Scoring rulesets (versioned, lockable), a pure unit-tested scoring engine, standings logic, scoring screen with simulator                   |
| M5 (done) | Result entry (mobile-first), submit / approve / return / reject, separation of duties, corrections as versions, standings and medal table   |
| M6 (done) | Public shortcodes (standings, timetable, results, countdown, announcements) with caching on `DataVersion` and `admin-ajax.php` live refresh |
| M7 (done) | Announcements CRUD, capability-gated CSV exports with formula protection, hardening, deployment checklist                                   |

## 10. Decisions to revisit

- Five roles are defined but only three are needed on day one; unused ones cost nothing.
- The scoring rules are placeholders until the school confirms them (see 6c).
- UI strings are not translatable (English only by decision).
- `WP_List_Table` is not used for lists, to avoid its internal-API warnings; plain tables are enough at this size.
