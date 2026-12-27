# System Design (Phase 1.5)

This document consolidates the target data model and engineering rules, reconciled against `app/plugin/olympos/` (`v1.5.0`).

For exact column definitions of implemented tables, see [app/plugin/olympos/docs/SCHEMA.md](../../app/plugin/olympos/docs/SCHEMA.md).

## Records & connections

| Record                                                 | Connects to                                     | State in codebase (`v1.5.0`)                                                                                    |
| ------------------------------------------------------ | ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| Meet edition (`ssm_editions`)                          | Holds everything below                          | Exists                                                                                                          |
| House, age group, division (`ssm_houses`, lookups)     | One edition                                     | Exists                                                                                                          |
| Event (`ssm_events`)                                   | Edition, event type, age group, division        | Exists (needs entry limits/judge meta)                                                                          |
| Round or heat (`ssm_rounds`)                           | One event                                       | Exists (needs lanes & qualifier rules)                                                                          |
| Athlete (`ssm_participants`)                           | Edition & house (+ staff-only `date_of_birth`)  | Exists (`Migration0008`)                                                                                        |
| Relay team (`ssm_teams`, `ssm_team_members`)           | Event & house                                   | Exists (needs captain/teacher entry workflow)                                                                   |
| Entry (`ssm_entries`)                                  | One athlete (or team), one event                | Partial (`Migration0008` + `0009`: athlete entries + `draft`/`submitted`/`approved`/`returned` + `return_note`) |
| Start list place                                       | One entry, one heat, one lane                   | New (Phase 4)                                                                                                   |
| Result set & result (`ssm_result_sets`, `ssm_results`) | One round/heat, one athlete or team (versioned) | Exists                                                                                                          |
| Attempt                                                | One field result                                | New (Phase 5)                                                                                                   |
| Judge assignment                                       | One judge, one event                            | New (Phase 6)                                                                                                   |
| Change request                                         | One locked entry                                | New (Phase 3/6)                                                                                                 |
| House award                                            | One house, points & reason                      | New (Phase 6)                                                                                                   |

## Architectural rules for every phase

1. **Two-site separation**: Keep the plugin, accounts, and student data strictly on `olympos.cwwkcc.lk` — never on `cwwkcc.lk` (see [ADR 0002](../decisions/0002-two-site-architecture.md)).
2. **WordPress auth, no REST dependency**: Use standard WordPress users/roles/capabilities. Do **not** depend on the REST API for public pages (restricted on school hosting); use server-rendered shortcodes and `admin-ajax.php`.
3. **Layering**: Screens → `Services\*` (permissions + business rules + audit) → `Repository\*` (SQL only via `$wpdb->prepare`) → `Database\*`.
4. **Theme decoupling**: `olympos-theme` renders site layout and calls `[ssm_*]` shortcodes defensively; no SQL or business logic in the theme.
5. **Test locally first**: Always run tests on LocalWP (and destructive integration tests on a throwaway site only). Add tests for every new feature and test full end-to-end journeys (e.g. entry → lock → draw → judge → approve → public result).
6. **Back up before schema changes**: Add new `MigrationNNNN` classes only; never edit a released migration.
