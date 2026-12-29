# ADR 0002: Two-Site Architecture (Main School Site and Meet Site)

- **Status**: Accepted

## Context

Running student records, staff logins and live scoring inside a school's main website adds risk and load during the meet.

## Decision

| Site                                | Purpose                                                                      |
| ----------------------------------- | ---------------------------------------------------------------------------- |
| Main school site (`school.example`) | Only a countdown and a link to the meet site. No plugin and no student data. |
| Meet site (`meet.school.example`)   | A separate WordPress install with the `olympos` plugin and `stadion` theme.  |

## Consequences

Student data stays isolated, and the meet site can be backed up, tested or reset on its own.
