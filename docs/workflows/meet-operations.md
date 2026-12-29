# Meet Operations, Roles & Safeguards

## How a meet runs

| Step               | Who                       | What happens                                                             |
| ------------------ | ------------------------- | ------------------------------------------------------------------------ |
| 1. Setup           | Admin & Meet teachers     | Create the edition, houses, events, and scoring rules.                   |
| 2. Accounts        | Admin                     | Create staff accounts and distribute login slips.                        |
| 3. Athletes        | Captains                  | Add athletes as they enter them (duplicate-checked by admission number). |
| 4. Entries         | Captains → House teachers | Enter athletes/teams, submit, approve or return with a reason.           |
| 5. Lock            | Meet teachers             | Review approved entries and lock them **event by event**.                |
| 6. Draw            | Meet teachers             | Generate heats and lanes, set times, print start lists & judge sheets.   |
| 7. Events          | Judges → Meet teachers    | Enter results on phones, approve, and publish.                           |
| 8. During the meet | Public                    | Follow live standings, timetable, results, and announcements.            |
| 9. Finish          | Meet teachers             | Confirm champions, bonus points, and the winning house.                  |
| 10. Afterwards     | Admin                     | Export reports, archive the edition, and copy setup for next year.       |

## Workflows

- **Entries:** `draft` → `submitted` → `approved` (by house teacher) → `locked` (by meet teacher, per event). Can be `returned` (with a reason) or withdrawn before locking. Locked entries change only via an admin-approved **change request**.
- **Results:** `draft` → `submitted` → `approved` (public). Can be rejected/returned to the judge. Corrections create a **new version** and preserve the previous one. Nobody approves a result they submitted (admin override is allowed and audited).

## Roles & permissions matrix

| Action                                        | Captain   | House Teacher (4) | Judge           | Meet Teacher (2) | Admin |
| --------------------------------------------- | --------- | ----------------- | --------------- | ---------------- | ----- |
| Add athletes & entries                        | Own house | No                | No              | No               | Yes   |
| Approve / return entries                      | No        | Own house         | No              | No               | Yes   |
| Lock entries, draw heats/lanes, assign judges | No        | No                | No              | Yes              | Yes   |
| Enter results                                 | No        | No                | Assigned events | No               | Yes   |
| Approve results                               | No        | No                | No              | Yes              | Yes   |
| Accounts, settings & scoring rules            | No        | No                | No              | No               | Yes   |
| View dates of birth                           | No        | Own house         | No              | Yes              | Yes   |

> **Important:** Meet teachers must **never** hold `ssm_manage_settings` or admin-level override permissions, so they cannot approve their own results.

## Event formats

Each format gets its own input screen and validation; scoring stays decoupled in the pure PHP engine (`Domain\Scoring`).

| Format      | Examples                | Judge records                    | Ranked by      |
| ----------- | ----------------------- | -------------------------------- | -------------- |
| Timed       | Track, swimming         | Time (ms)                        | Fastest        |
| Measured    | Jumps, throws           | Attempts (mm)                    | Best mark      |
| Relay       | Track & swimming relays | Team time (ms)                   | Fastest        |
| Placed      | Chess, indoor games     | Places                           | Official place |
| Team game   | Cricket, volleyball     | Final team places only           | Official place |
| House award | March past, drill       | Points (by admin / meet teacher) | Points         |

## Student data privacy

- Collect only: **name**, **admission number**, **date of birth**, **division**, and **house**.
- Public pages show full English name (school-approved), house, and result — **never** admission number or date of birth.
- Dates of birth are retained until explicitly deleted by an admin (no automatic deletion job).
- Exports and the audit history **never** contain dates of birth (and never write student names/admission numbers into audit entries or error messages).

## Safeguards required in every phase

- Every action checks: login, nonce/form token, capability, and house/event ownership on the **server**.
- Database enforces unique entries (safe under concurrent requests). Relay teams follow their own constraints.
- Entry eligibility is verified **both** when saved and again when approved.
- Admin self-approval of results is permitted only as an explicitly **audited override**.
- Results entered from paper backups are flagged as paper-entry with who typed them.
- Lane and heat overrides record who changed them and why.
- Disabled accounts (`ssm_disabled`) lose access immediately.
- Failed login throttling is **per account** (5 failures / 15 min) so one mistake cannot lock out the shared school IP.
- Standings can be held back from public view before prize giving.
- Officials' places break ties that a single measured mark cannot.
- Times stored in milliseconds; distances/heights stored in millimetres; no floats for points; optimistic locking (`row_version`) prevents silent overwrites.
