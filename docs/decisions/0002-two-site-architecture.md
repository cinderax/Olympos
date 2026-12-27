# ADR 0002: Two-Site Architecture (Main School Site vs. Meet Subdomain)

- **Status**: Accepted
- **Date**: 2026-12-27

## Context

The main school website (`cwwkcc.lk`) serves general school content and shares hosting/security constraints. Running student records, staff logins, live scoring, and meet workflows directly inside the main site increases risk, database clutter, and operational blast radius during event season.

## Decision

Split the deployment across two separate WordPress installations:

| Site                                  | Purpose                                                                                                                                       |
| ------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `cwwkcc.lk` (main school site)        | Displays **only** a countdown timer and a link/button to the meet site (target time set manually). No scoreboard, no plugin, no student data. |
| `olympos.cwwkcc.lk` (fresh WordPress) | Separate database, HTTPS, `olympos` plugin, `olympos-theme`, meet pages, logins, athletes, entries, results, backups, and security rules.     |

## Consequences

- **Positive**: Isolates student data and event-day traffic from the main school site.
- **Positive**: The meet site can be backed up, archived, tested, or reset independently each season.
- **Positive**: Keeps the main site minimal and immune to meet-day configuration changes.
- **Confirmed subdomain**: `olympos.cwwkcc.lk`.
