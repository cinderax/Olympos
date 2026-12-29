# Instructions for AI coding assistants (and humans)

Read `docs/ARCHITECTURE.md` and `docs/SCHEMA.md` before changing anything. Propose a plan and wait for approval before large changes.

## Hard rules

1. Work only inside this plugin folder. Never edit WordPress core, the theme, or other plugins.
2. Use WordPress users, roles and capabilities. Never build a separate login system.
3. Every admin form handler: `require_cap()` first, then `check_admin_referer()`, then sanitise, then call a **Service**.
4. All SQL goes through `$wpdb->prepare()` / `$wpdb->insert|update|delete`, and only inside `Repository\*`. Build table names from `Database\Tables`.
5. Escape on output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`). Never echo raw input.
6. Business rules belong in `Services\*` and return `Support\Result`. Pages never contain rules; repositories never contain rules.
7. Every change to important data is recorded with `AuditLogger`. The audit log is append-only: never add update/delete for it.
8. Store times in UTC; convert with `Support\Time` and the edition's timezone. Store measurements as integers (milliseconds, millimetres).
9. Schema changes only through a **new** `MigrationNNNN` class registered in `Migrator`. Never edit a released migration. Follow `dbDelta` formatting rules.
10. Editable rows carry `row_version`; updates must use optimistic locking.
11. Do not store personal data beyond what `docs/SCHEMA.md` lists (no date of birth, address, contact details, photos, parent details, national IDs). Never put real student data in code, fixtures, tests or prompts. **Never write a student's name or admission number into the audit log, an error message, a flash message or a CSV problem list**; use IDs, row numbers and "Leg 2". Public pages must show names only through `Support\NameFormatter`.
12. No new dependencies (Composer packages, npm, CDNs) without approval. Target PHP 8.1+ and avoid anything deprecated in PHP 8.5.
13. The public website must not break if this plugin fails: catch errors at boundaries, never run heavy work on every request, never rely on the REST API for public pages (it is restricted on this site).
14. Public data must be cached by the plugin and invalidated by the edition `data_version` counter.
15. Keep UI text plain English.
16. Imports are always two steps: `stage()` (validate everything, write nothing) then `commit()` (time-boxed batches, resumable, skips rows that already exist). Reuse `Support\Csv` and `CsvImportService`; validate with the same service methods that saving uses (`check()`), never a second copy of the rules.
17. New setup-style lists reuse `LookupRepository`. Results will belong to a **round**, never directly to an event.

## Before you finish a change

- `php -l` every file you touched.
- Run the integration test on a throwaway site (see README) and add checks for new behaviour.
- Update `docs/` if you changed the schema or architecture.

18. Seeing athletes' names needs `ssm_view_participants`; changing them needs `ssm_manage_participants`. Check the capability that matches the data, on the screen and in every handler, including import types (`CsvImportService::capability()`).
19. All scoring arithmetic lives in `includes/Domain/Scoring` (pure PHP, no WordPress, whole hundredths of a point). Never calculate points, medals or rankings anywhere else, and never use floats for points. Any change to a scoring rule needs a new case in `tests/unit/run.php` with the expected numbers worked out by hand. Run `php tests/unit/run.php` before and after.
20. Scoring rules are versioned data. Never edit a ruleset that has `locked_at` set; create a new version. Only `ssm_manage_scoring` may change rules.
21. Nothing is public or counted until a result set is APPROVED. Only `ResultService` changes a result set's status, always through `ResultSetRepository::transition()` / `approve_atomic()` (guarded, atomic). Never update `status` or `published_flag` with a plain update.
22. Never recalculate or overwrite the points of an approved set. A correction is a new version. Points, medals and the ruleset used are stored at approval.
23. Anything shown to a person who lacks `ssm_view_participants` must go through `Support\NameFormatter` with the edition's `name_display` setting. Never put names, reasons or times into the audit log or into error messages: use row numbers.
24. Anything with results attached (athletes, teams, rounds, events, houses, event types) must refuse deletion and identity-changing edits. Add the check in the service and a test.
