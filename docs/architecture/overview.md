# Architecture Overview

Olympos is developed as a complete WordPress website in LocalWP, while keeping source code cleanly split into two independent components inside one Git repository.

```text
+--------------------------------------------------+
|                   WordPress                      |
|   Pages, Menus, Media, Auth, Roles, WP Options   |
+------------------------+-------------------------+
                         |
         +---------------+---------------+
         |                               |
+--------v----------+         +----------v---------+
|   Website Layer   |         |  Application Layer |
|   olympos-theme   |         |   olympos plugin   |
|                   |         |                    |
| - Landing page UI |         | - Custom DB tables |
| - Navigation      |         | - Business logic   |
| - Typography      |         | - Scoring engine   |
| - Responsive grid |         | - Approvals/roles  |
| - theme.json      |         | - [ssm_*] outputs  |
+-------------------+         +--------------------+
```

## Integration contract

1. **Theme -> Plugin**: Only through public WordPress shortcodes (`[ssm_countdown]`, `[ssm_standings]`, `[ssm_timetable]`, `[ssm_results]`, `[ssm_announcements]`, `[ssm_home]`, `[ssm_house]`, `[ssm_archive]`, `[ssm_records]`, `[ssm_share]`), guarded with `shortcode_exists()`.
2. **Plugin -> Theme**: Never assumes a specific theme; shortcodes remain compatible with any WordPress theme.
3. **Failure isolation**: If the plugin is deactivated or fails, `olympos-theme` continues rendering the site cleanly with fallback messages instead of fatal errors.
4. **Shared hosting constraints**: Zero build step, PHP 8.1+, WordPress 6.0+, self-hosted assets/fonts, no public REST API dependency (see [plugin ARCHITECTURE.md](../../app/plugin/olympos/docs/ARCHITECTURE.md)).
