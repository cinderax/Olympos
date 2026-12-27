# Database Overview

All custom application tables are owned and managed exclusively by the **Olympos plugin** (`app/plugin/olympos/`).

- Table prefix: WordPress `$wpdb->prefix` + `ssm_` (e.g., `wp_ssm_editions`).
- Schema changes happen **only** through new versioned `MigrationNNNN` classes registered in `Migrator`. Never edit a released migration.
- All timestamps are stored in UTC; all measurements are stored as integers (ms / mm).
- Editable rows use optimistic locking (`row_version`).
- `olympos-theme` never accesses custom database tables directly.

For the complete table-by-table schema, entity diagram, and privacy rules, see the authoritative reference:
[app/plugin/olympos/docs/SCHEMA.md](../../app/plugin/olympos/docs/SCHEMA.md).
