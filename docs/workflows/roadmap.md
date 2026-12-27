# Build Plan & Current Progress

**School:** C.W.W. Kannangara Central College · Mathugama
**Goal:** Run the entire inter-house sports meet — from entries to final standings — on its own dedicated WordPress site instead of on paper. Paper remains the backup on the ground.

> This roadmap supersedes the earlier v1.2/v1.3 planning doc and reflects the actual repository state as of **plugin v1.5.0** and **custom theme `olympos-theme` v0.1.0**.

## Current status

| Phase | Area                          | Status           | What exists / what remains                                                                                                                                                                                                                                                                                         |
| ----- | ----------------------------- | ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 0     | Foundation                    | Mostly done      | In Git (`app/plugin/olympos/`), symlinked in LocalWP, pure PHP unit tests pass (105/105). Still to do: verify integration test on a throwaway site and add reusable sample-data seeding.                                                                                                                           |
| 1     | Accounts & login              | Mostly done      | `Staff.php` (`ssm_captain`, `ssm_house_teacher`, `ssm_judge`, `ssm_meet_teacher`), `[ssm_login]`, per-account lockout (5 fails / 15 min), disable flag, readable passwords, `PeopleScreen.php` in WP Admin, non-admin roles blocked from `wp-admin`. Verify printable login slips & mobile flow.                   |
| 1.5   | Design check                  | Ready for review | Consolidated in [system-design.md](../architecture/system-design.md). Entry statuses (`draft`, `submitted`, `approved`, `returned`) are now in `Migration0009`. Needs formal sign-off with the ICT teacher in charge.                                                                                              |
| 2     | Entry rules & data            | In progress      | `Migration0008` (`date_of_birth`, `ssm_entries` with unique `(event_id, participant_id)`), `Migration0009` (`return_note`), `EntryService`, `EntryRulesScreen`. Missing: relay team captain submission/approval, team games & place-only entries, timetable clash checks, athlete duplicate/eligibility UX polish. |
| 3     | Entry dashboards              | In progress      | `PublicPages/EntryForm.php` handles captain individual entry add/submit/remove and house teacher approve/return-with-reason. Missing: relay team workflow, meet teacher review & **event-by-event lock**, **change requests** after lock.                                                                          |
| 4     | Start lists & draws           | Not started      | Heat/lane generation from approved entries, teacher overrides (audited), printable start lists & judge sheets with event codes, qualifier promotion to finals, track/swimming lane config.                                                                                                                         |
| 5     | Judge screen                  | Not started      | Mobile-first screen showing only assigned events, pre-filled start list, field attempts & best-mark selection, DNS/DNF/DQ, clear save state, double-submit block, offline-safe warning & safe retry.                                                                                                               |
| 6     | Meet teacher dashboard        | Not started      | Unified queue (pending entries, change requests, results), judge assignment, event-by-event locking, status updates, approve/reject/correct results, non-result house bonus awards (e.g. march past), admin switch to hide standings.                                                                              |
| 7     | Champions                     | Not started      | Individual & age-group champion calculation from approved results using confirmed rules, plus champion bonus house points.                                                                                                                                                                                         |
| 8     | Public side (`olympos-theme`) | Scaffolded       | Custom hybrid `olympos-theme` replaces Elementor on the meet subdomain (see [ADR 0001](../decisions/0001-separate-theme-and-plugin.md)). Remaining: refine landing page design, show winner state, verify mobile UX, and prepare the countdown-only snippet/link for `cwwkcc.lk`.                                  |
| 9     | Rehearsal & launch            | Not started      | Full mock meet with real captains, teachers, and judges (ties, DQ, postponement, correction, double tap, lost signal). Back up, follow plugin `DEPLOYMENT.md`, launch subdomain, link from main site.                                                                                                              |

## What stays vs. changes

- **Keep from plugin:** Editions, copy-last-year setup, houses, setup lists, events/heats, timetable, CSV import, pure scoring engine, standings & medal table, result versions/approval/corrections, audit log, announcements, exports, public shortcodes, QR code, and WP Admin result entry (kept as admin backup).
- **Retire / replace gradually:** Legacy `Event Manager`, `Results Manager`, and `Results Approver` roles are superseded by `House Captain`, `House Teacher in Charge`, `Judge`, and `Meet Teacher in Charge`.
- **Changed from old plan:**
  - Meet site uses the custom **`olympos-theme`** instead of Elementor for full control, speed on shared hosting, and zero page-builder lock-in.
  - Entries lock **event by event**, not once for the whole meet.
  - Before final day, the meet site shows **countdown and standings together**.

## Confirmed product decisions

| Topic                   | Decision                                                                                                                                                                 |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Setup                   | Houses, age groups, limits, lanes, heat rules, attempts, and points are all configurable in WordPress.                                                                   |
| Age groups              | Calculated from date of birth at a configured cut-off date.                                                                                                              |
| Divisions               | Mostly boys and girls, with open/mixed events such as chess.                                                                                                             |
| Sports                  | Track, field, relay, swimming, indoor, and others.                                                                                                                       |
| Season                  | Runs over more than a month, ending with one final day.                                                                                                                  |
| Athletes                | No pre-existing roster; each house's sports captain adds athletes while entering them.                                                                                   |
| Entry limit             | Usually 2 athletes per house per event, adjustable per event type.                                                                                                       |
| Older age group         | Not allowed (must match calculated age group).                                                                                                                           |
| Changes after lock      | Approved by an admin via change request.                                                                                                                                 |
| Judging                 | Judges use phones and settle protests.                                                                                                                                   |
| House points            | Results + champion bonuses + manual house awards (e.g. march past).                                                                                                      |
| Individual champion     | Earned via first places across configurable categories (e.g. Track, Field, Track + Field, Swimming, Indoor, etc.) — rules made configurable in WP instead of hard-coded. |
| Team champion           | Standard approach: configurable optional award based on highest approved team-event points (tie-break by medals/wins).                                                   |
| Meet subdomain          | `olympos.cwwkcc.lk`                                                                                                                                                      |
| Standings visibility    | Public until an admin/meet teacher turns them off (e.g. before prize giving).                                                                                            |
| Accounts                | One role per person; admins post announcements.                                                                                                                          |
| Public names            | **Approved** — full names in English (still never admission numbers or dates of birth).                                                                                  |
| Date of birth retention | Kept until explicitly deleted by an admin (no automatic purge; remains staff-only).                                                                                      |

## Open items (to refine before Phase 7)

- [ ] Exact per-category champion formula & tie-breaker (e.g. 3 first places vs. points-based per Track, Field, Track + Field, Swimming, Indoor — confirm against past meet programme / house score sheet).
- [ ] Confirm whether Team Champion is enabled for the upcoming edition (default: standard points-based calculation).

## Reference papers to collect (strip any student names first)

- [ ] Blank entry form
- [ ] Blank judge / result sheet
- [ ] House score sheet
- [ ] Past meet programme

## Out of scope (not building now)

Certificates, record alerts, big-screen scoreboard, Sinhala/Tamil UI labels, photo gallery, SMS notifications, electronic timing, separate verify-and-publish step, dispute module, forced password changes, and a full offline app.
