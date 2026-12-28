# Database schema

All tables use the WordPress table prefix plus `ssm_` (for example `wp_ssm_editions`). Created and changed **only** through versioned migrations in `includes/Database/Migrations/`; never edit a released migration, add a new one.

Conventions:

- **Times are stored in UTC** (`datetime`, `Y-m-d H:i:s`) and shown in the edition's timezone (default `Asia/Colombo`).
- **No foreign-key constraints** (WordPress' `dbDelta` does not manage them reliably); integrity is enforced by services and by unique keys.
- **`row_version`** on every editable table: updates use `WHERE id = ? AND row_version = ?` so two people cannot silently overwrite each other (important on event day).
- **Measurements are integers**: times in milliseconds, distances and heights in millimetres. Never floats.
- **Minimum student data**: no address or contact details. Date of birth is the one exception (see the entries migration below).
- **Nothing is deleted once it matters**: after an edition leaves Setup, rows are deactivated or superseded, not removed.

## Implemented: migration 0001 (foundation)

### `ssm_editions`

One row per annual Sports Meet.

| Column                                          | Type                     | Notes                                                                                                                   |
| ----------------------------------------------- | ------------------------ | ----------------------------------------------------------------------------------------------------------------------- |
| id                                              | bigint unsigned PK       |                                                                                                                         |
| title                                           | varchar(190)             |                                                                                                                         |
| slug                                            | varchar(190) **UNIQUE**  | stable, generated once                                                                                                  |
| edition_year                                    | smallint unsigned        |                                                                                                                         |
| status                                          | varchar(20)              | `setup` → `active` → `completed` → `archived` (see transitions in `EditionService`)                                     |
| timezone                                        | varchar(64)              | default `Asia/Colombo`                                                                                                  |
| starts_at, ends_at, countdown_at                | datetime NULL            | UTC. Countdown falls back to `starts_at`                                                                                |
| is_current                                      | tinyint NULL, **UNIQUE** | `1` for the one current edition, `NULL` otherwise. The unique key makes "only one current edition" a database guarantee |
| public_visible                                  | tinyint                  | public pages show this edition only when 1                                                                              |
| name_display                                    | varchar(10)              | `full` / `initials` / `hidden`: how student names appear publicly                                                       |
| description                                     | text NULL                |                                                                                                                         |
| row_version, created_by, created_at, updated_at |                          |                                                                                                                         |

### `ssm_houses`

Houses belong to one edition so names, colours and captains can change each year.

| Column                              | Type              | Notes                                                       |
| ----------------------------------- | ----------------- | ----------------------------------------------------------- |
| id, edition_id                      | bigint            |                                                             |
| name                                | varchar(100)      | UNIQUE with edition_id                                      |
| short_code                          | varchar(10)       | UNIQUE with edition_id, stored upper-case                   |
| colour                              | varchar(7)        | `#rrggbb`                                                   |
| emblem_id                           | bigint NULL       | media-library attachment id                                 |
| motto, description                  |                   |                                                             |
| captain_name, vice_captain_name     | varchar(120) NULL | not copied between editions                                 |
| sort_order                          | smallint          | display order                                               |
| is_active                           | tinyint           | deactivate instead of delete once the edition is past Setup |
| row_version, created_at, updated_at |                   |                                                             |

### `ssm_audit_log`

Append-only history. The repository has no update or delete method.

| Column                       | Notes                                                       |
| ---------------------------- | ----------------------------------------------------------- |
| id, edition_id NULL, user_id | who and in which edition                                    |
| action                       | e.g. `edition.created`, `house.updated`, `results.approved` |
| object_type, object_id       | the record affected                                         |
| old_values, new_values       | JSON of changed fields only                                 |
| note, created_at             |                                                             |

## Implemented: migration 0002 (events and timetable)

### Setup lists: `ssm_event_types`, `ssm_age_groups`, `ssm_divisions`, `ssm_venues`

Four tables with one shape (one `LookupRepository` class serves all four). Per edition, so names can change each year.

| Column                              | Notes                                     |
| ----------------------------------- | ----------------------------------------- |
| id, edition_id                      |                                           |
| name varchar(100)                   | UNIQUE with edition_id (case-insensitive) |
| sort_order, is_active               | deactivate instead of delete once used    |
| row_version, created_at, updated_at |                                           |

`ssm_event_types` adds: `measure` (`time` / `distance` / `height` / `points` / `none`), `rank_order` (derived: `lowest_wins` for time, otherwise `highest_wins`) and `is_relay`.

Items can be deleted only while nothing uses them (events for types, age groups and divisions; timetable entries for venues).

### `ssm_events`

| Column                                                 | Notes                                                                                                                  |
| ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| id, edition_id                                         |                                                                                                                        |
| code varchar(20)                                       | UNIQUE with edition_id, stored upper-case, letters/numbers/hyphen (for example `100M-U13B`); the key used in CSV files |
| name varchar(190)                                      | built from age group + division + type when left empty                                                                 |
| event_type_id                                          | required                                                                                                               |
| age_group_id, division_id                              | optional (NULL)                                                                                                        |
| status                                                 | `active` / `cancelled` (cancelled events cannot be scheduled and are not copied to next year)                          |
| sort_order, notes, row_version, created_at, updated_at |                                                                                                                        |

Events can be deleted only while the edition is in Setup (rounds and timetable entries go with them, all or nothing); afterwards they are cancelled.

### `ssm_rounds`

Results will belong to a round, so heats and finals are handled properly.

| Column             | Notes                                                                    |
| ------------------ | ------------------------------------------------------------------------ |
| id, event_id       |                                                                          |
| kind               | `single` / `heat` / `semi` / `final`                                     |
| name varchar(100)  | unique within the event; defaults to Final, Heat 1, Heat 2, Semi-final 1 |
| sequence           | order within the event                                                   |
| counts_for_scoring | defaults to 1 for single/final, 0 for heats and semi-finals              |

Rules enforced by `RoundService`: a `single` round is always alone; otherwise any number of heats and semi-finals and at most one final; an event always keeps at least one round; a round with timetable entries cannot be deleted. Creating an event creates a `single` round called "Final".

### `ssm_schedule_entries`

| Column                                        | Notes                                                                             |
| --------------------------------------------- | --------------------------------------------------------------------------------- |
| id, round_id                                  | a round may have several entries (for example a rescheduled start)                |
| venue_id                                      | optional                                                                          |
| starts_at (required), ends_at                 | UTC; typed and shown in the edition's timezone                                    |
| status                                        | `scheduled` / `delayed` / `in_progress` / `completed` / `postponed` / `cancelled` |
| public_note varchar(255)                      | shown publicly with the entry                                                     |
| sequence, row_version, created_at, updated_at |                                                                                   |

The same round cannot have two entries starting at the same moment.

## Implemented: migration 0003 (athletes and relay teams)

**Privacy by design.** An athlete is a child. The schema stores the minimum and nothing more (date of birth only for age groups): no address, phone, email, photo, parent details or national ID. Athletes belong to one edition and are **never copied** to the next one.

### `ssm_participants`

| Column                              | Notes                                                                                                         |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| id, edition_id                      |                                                                                                               |
| house_id                            | required; must be an active house of the same edition                                                         |
| display_name varchar(120)           | tidied spacing; must contain a letter                                                                         |
| school_ref varchar(40) NULL         | optional **private** admission number, UNIQUE with edition_id (NULL allowed many times); never shown publicly |
| age_group_id, division_id           | optional (NULL)                                                                                               |
| is_active                           | deactivate instead of delete when an athlete is still wanted in records                                       |
| row_version, created_at, updated_at |                                                                                                               |

An athlete can be deleted (for a mistaken entry, or an erasure request) unless they are in a relay team. Once results exist (milestone 5) deletion will be refused in favour of deactivation.

**The audit log never contains a name or admission number.** Athlete audit entries record only non-identifying values (house, age group, division) and a note such as "Edited: name". The same rule will apply to results.

### `ssm_teams` and `ssm_team_members` (relay teams)

| Table              | Columns                                                                                             |
| ------------------ | --------------------------------------------------------------------------------------------------- |
| `ssm_teams`        | id, edition_id, event_id, house_id, name (UNIQUE with event_id), row_version, timestamps            |
| `ssm_team_members` | id, team_id, participant_id, leg_order (UNIQUE with team_id; also UNIQUE (team_id, participant_id)) |

Rules enforced by `TeamService`: the event must be an active **relay** event (its event type is marked relay); all runners are active athletes of the team's house; a runner may be in only one team per event; where both the event and the athlete have an age group (or division) set they must match; 1 to 10 runners, in running order. Error messages say "Leg 2", never a student's name. A team's default name is its house name ("Red House", then "Red House 2"). An event type's relay setting cannot be changed once events use it.

## Implemented: migration 0004 (scoring rules)

### `ssm_scoring_rulesets`

| Column                              | Notes                                                                                                                                                              |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| id, edition_id                      |                                                                                                                                                                    |
| name varchar(100), version          | a new version copies the rules; versions never overwrite each other                                                                                                |
| basis                               | how the championship is decided: `points`, `points_then_medals`, `medals`, `medals_then_points`                                                                    |
| tie_policy                          | `share_full` (tied athletes each get the full points for the place) or `split_average` (they share the points of the places they occupy, rounded to the hundredth) |
| entrant_cap                         | NULL = no limit, otherwise 1 to 20: the most entrants of one house that can score in one event                                                                     |
| locked_at                           | set when the first result is scored with these rules; a locked ruleset can never be edited or deleted                                                              |
| row_version, created_at, updated_at |                                                                                                                                                                    |

### `ssm_scoring_points`

| Column              | Notes                                                                         |
| ------------------- | ----------------------------------------------------------------------------- |
| ruleset_id          |                                                                               |
| scope               | `individual` or `relay`                                                       |
| age_group_id        | `0` = the "All age groups" column; otherwise an age group with its own column |
| position            | 1 to 8                                                                        |
| points decimal(6,2) |                                                                               |

UNIQUE (ruleset_id, scope, age_group_id, position). An age group with **any** row of its own uses only its own column; every other age group uses column `0`. A place with no row earns 0 points. The points are converted to whole **hundredths** before the engine uses them, so no floating-point error can reach a total.

### `ssm_editions.scoring_ruleset_id`

New nullable column: the ruleset that applies to the edition. The first ruleset created becomes active automatically; after that, activating another is an explicit, audited action. Copying last year's setup copies the active ruleset as version 1 (unlocked), with age-group columns remapped to the copied age groups.

Medals are not stored in the rules: places 1, 2 and 3 earn gold, silver and bronze. Relay results are recorded per team (one row per team), so a relay medal always counts once for the house.

## Implemented: migration 0006 (announcements)

### `ssm_announcements`

Official notices per edition with priority and optional publish/expiry windows.

| Column                                          | Notes                                                                               |
| ----------------------------------------------- | ----------------------------------------------------------------------------------- |
| id, edition_id                                  |                                                                                     |
| title varchar(190), body text                   |                                                                                     |
| priority                                        | `normal`, `important`, `urgent`                                                     |
| status                                          | `draft`, `published`, `archived`                                                    |
| publish_at, expires_at                          | UTC; NULL publish_at starts immediately on publish; NULL expires_at does not expire |
| link_url varchar(500) NULL                      | validated `http://` or `https://` URL                                               |
| created_by, row_version, created_at, updated_at |                                                                                     |

## Implemented: migration 0005 (results)

### `ssm_result_sets`

One **version** of the results of one round. A round can accumulate many versions (corrections), but at most **one is published** at a time.

| Column                                | Notes                                                                                                                                            |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| id, round_id                          |                                                                                                                                                  |
| version                               | 1, 2, 3...; UNIQUE with round_id                                                                                                                 |
| status                                | `draft`, `submitted`, `returned`, `approved`, `rejected`, `superseded`                                                                           |
| created_by                            | the user who started it                                                                                                                          |
| submitted_by, submitted_at            | set on submit; cleared if withdrawn                                                                                                              |
| reviewed_by, reviewed_at, review_note | set when approved, returned or rejected; the reason (max 500 characters) lives here, **not** in the audit log                                    |
| published_flag                        | `1` for the approved set that counts, `NULL` for every other set. UNIQUE with round_id, so "one published set per round" is a database guarantee |
| ruleset_id                            | the scoring rules used when it was approved                                                                                                      |
| row_version, created_at, updated_at   |                                                                                                                                                  |

Status changes use a guarded `UPDATE ... WHERE status IN (...)`, so two people clicking at once cannot both succeed. Approval is atomic: scores are written to every row, the previously published set becomes `superseded`, and the new set is published, all in one transaction.

### `ssm_results`

| Column                                                     | Notes                                                                                                                                                                |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| id, result_set_id                                          |                                                                                                                                                                      |
| participant_id **or** team_id                              | exactly one: athletes for individual events, teams for relays                                                                                                        |
| house_id                                                   | taken from the athlete or team when entered                                                                                                                          |
| position                                                   | the place given by the officials; equal places mean a tie; NULL for non-finishers                                                                                    |
| outcome                                                    | `finished`, `dns`, `dnf`, `dq`, `nr`                                                                                                                                 |
| performance_value                                          | times in **milliseconds**, distances and heights in **millimetres**, points as they are; NULL if not recorded                                                        |
| rank_value, awarded_points decimal(6,2), medal, score_note | filled in **at approval**: the place that counted (after any per-house limit), points, medal, and why a row earned nothing (`cap`, `unplaced`, `no_score` for heats) |
| sort_order                                                 | entry order                                                                                                                                                          |

Places can be left empty when every finisher has a measured result: the system then ranks them (lowest time or greatest distance first, equal results tied). Points and medals are **stored**, so later changes to the rules or to an athlete's record can never rewrite an approved result. Athletes, teams, rounds, events, houses and event types that have results cannot be deleted, and an athlete's house and an event type's measure cannot change once results exist.

## Standings (derived, not stored)

House points and the medal table are summed in SQL from the **stored** `awarded_points` and `medal` of rows in **published** result sets of rounds that count for scoring:

```
SELECT house_id, SUM(awarded_points), medals ... FROM ssm_results r
JOIN ssm_result_sets s ON s.id = r.result_set_id AND s.published_flag = 1
JOIN ssm_rounds ro ON ro.id = s.round_id AND ro.counts_for_scoring = 1
GROUP BY house_id
```

Draft, submitted, returned, rejected and superseded sets never reach this query. Houses are then ranked by the championship basis of the active scoring rules (`Domain\Scoring\Standings::rank`). Public pages will cache the output keyed on `Support\DataVersion`, which goes up whenever a result set is approved.

## Entity overview

```mermaid
erDiagram
  EDITIONS ||--o{ HOUSES : has
  EDITIONS ||--o{ EVENTS : has
  EDITIONS ||--o{ PARTICIPANTS : has
  EDITIONS ||--o{ SCORING_RULESETS : has
  EDITIONS ||--o{ ANNOUNCEMENTS : has
  EVENTS ||--o{ ROUNDS : has
  ROUNDS ||--o{ SCHEDULE_ENTRIES : scheduled_as
  ROUNDS ||--o{ RESULT_SETS : versions
  RESULT_SETS ||--o{ RESULTS : contains
  HOUSES ||--o{ PARTICIPANTS : includes
  PARTICIPANTS ||--o{ RESULTS : achieves
  HOUSES ||--o{ RESULTS : earns
  SCORING_RULESETS ||--o{ SCORING_POINTS : defines
```

## Options added without a migration

`ssm_champions_{edition}`: champion categories. `ssm_bars_{round}`: high jump bar heights in mm. High jump marks are stored in `ssm_attempts.marks` as `height=mark`.

## Migration 0013 (attempts, awards, relay changes)

`ssm_attempts`: a judge's attempts per result set and competitor. `ssm_house_awards`: bonus points in hundredths, counted in standings but not medals; `award_key` stops a champion bonus being given twice. `ssm_change_requests` gains `team_id` and `leg`. Hiding public standings is option `ssm_hide_standings_{edition}`.

## Migration 0012 (relay approval, start lists)

`ssm_teams.status` (submitted or approved; teams made in WP Admin are approved). `ssm_start_list`: competitor (athlete ID, or team ID for relays), house, heat and lane for a round. No names. Judge assignments are user meta `ssm_events`.

## Migration 0011 (change requests)

`ssm_change_requests`: one request to withdraw or replace one approved entry in a locked event. Holds athlete IDs and a staff-only reason (never audited). `new_participant_id` 0 means withdraw. Status: pending, approved, rejected.

## Migration 0010 (entry locks)

`ssm_events.entries_locked_at` (UTC, NULL while open). Set and cleared only through `EntryService::set_lock()`; both are audited. While set, the event's entries cannot be added, removed or change status.

## Migration 0008 (entries)

The school decided to store `date_of_birth` on athletes to work out age groups. It is staff-only: never public, exported or written to the audit log. `ssm_entries` holds one row per athlete per event (unique).
