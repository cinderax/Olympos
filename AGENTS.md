# Instructions for AI coding assistants (and humans)

This repository manages **both** custom WordPress components for the Olympos Sports Meet website:

- `app/plugin/olympos/` — Application layer (competition management plugin).
- `app/theme/olympos-theme/` — Website layer (custom hybrid WordPress theme).

## Scope & boundaries

1. **Before modifying `app/plugin/olympos/`**, read and follow [app/plugin/olympos/AGENTS.md](app/plugin/olympos/AGENTS.md), `app/plugin/olympos/docs/ARCHITECTURE.md`, and `app/plugin/olympos/docs/SCHEMA.md` strictly (including privacy rules, audit logging, pure scoring arithmetic, migrations, and optimistic locking).
2. **Before modifying `app/theme/olympos-theme/`**:
   - Keep presentation strictly separate from business logic: **no SQL**, no direct access to `$wpdb`, no scoring arithmetic, and no reading custom plugin tables directly.
   - Always render plugin shortcodes defensively (via `olympos_theme_render_shortcode()` / `shortcode_exists()`) so the site keeps working cleanly if the plugin is deactivated or fails.
   - Keep zero build step and target PHP 8.1+ / WordPress 6.0+ (matching shared cPanel hosting constraints).
   - Escape all output (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`).
   - Keep fonts and assets self-hosted inside the theme (no external CDNs) so the theme works independently of the plugin.
3. **Never commit** WordPress core, `wp-config.php`, `wp-content/uploads/`, database dumps, secrets, or real student data.
4. **Update documentation** (`docs/` and `CHANGELOG.md`) when making architectural or schema changes.
