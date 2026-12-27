# Olympos Documentation

Central source of truth for **C.W.W. Kannangara Central College · Mathugama** inter-house Sports Meet website and management system.

## Start here

- [Roadmap & Current Progress](workflows/roadmap.md) — Master build plan reconciled against the `v1.5.0` codebase, open decisions, papers to collect, and out-of-scope list.
- [Meet Operations & Roles](workflows/meet-operations.md) — 10-step meet lifecycle, roles/permissions matrix, event formats, entry/result lifecycles, and safeguards.
- [System Design (Phase 1.5)](architecture/system-design.md) — Domain records, data model status, and engineering rules for every phase.

## Architecture & workflows

- [Architecture Overview](architecture/overview.md) — Website layer (`olympos-theme`) vs. application layer (`olympos` plugin).
- [Database Overview](database/README.md) — Ownership, migration policy, and pointer to the schema reference.
- [Development & Deployment Workflow](workflows/development-and-deployment.md) — LocalWP setup, Git workflow, and migration/deployment options.
- [Website Design & Preview](design/README.md) — Visual direction, theme implementation, plugin/data boundaries, and LocalWP preview checklist.

## Architecture Decision Records (ADRs)

- [0001: Separate Custom Theme and Plugin](decisions/0001-separate-theme-and-plugin.md) — Why `olympos-theme` (instead of Elementor) is decoupled from the plugin.
- [0002: Two-Site Architecture](decisions/0002-two-site-architecture.md) — Keeping the plugin and student data off the main school site (`cwwkcc.lk`).

## Plugin-level technical docs (authoritative)

The plugin stays self-contained with its own reference documentation:

- [app/plugin/olympos/docs/ARCHITECTURE.md](../app/plugin/olympos/docs/ARCHITECTURE.md)
- [app/plugin/olympos/docs/SCHEMA.md](../app/plugin/olympos/docs/SCHEMA.md)
- [app/plugin/olympos/docs/DEPLOYMENT.md](../app/plugin/olympos/docs/DEPLOYMENT.md)
