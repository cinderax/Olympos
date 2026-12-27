# Development & Deployment Workflow

## Local development

Olympos is developed as a **complete WordPress site** inside LocalWP (`Olympos Development`), with the custom theme and plugin symlinked from this repository so Git tracks all custom code directly:

- `wp-content/plugins/olympos` -> `Olympos/app/plugin/olympos`
- `wp-content/themes/olympos-theme` -> `Olympos/app/theme/olympos-theme`

Git tracks **source code only** (never WordPress core, `wp-config.php`, uploads, or database dumps).

## Moving to production hosting

### Option A — Full site migration (recommended for initial launch)

When the complete site is ready in LocalWP:

1. Back up the target hosting environment (if anything already exists).
2. Migrate the database, themes, plugins, uploads/media, and WordPress settings/menus using a migration tool such as **Duplicator** or **All-in-One WP Migration**.
   - Make sure symlinks are dereferenced/included as real folders in the migration archive (both tools handle standard WP paths; verify `olympos` and `olympos-theme` files exist inside the archive).
3. After migration, verify:
   - Production domain URLs (search-and-replace if needed)
   - PHP 8.1+ and hosting compatibility
   - Database credentials and `WP_DEBUG_DISPLAY = false`
   - SSL certificate and forced HTTPS
   - Everything in [app/plugin/olympos/docs/DEPLOYMENT.md](../../app/plugin/olympos/docs/DEPLOYMENT.md)

### Option B — Ongoing code updates via Git

After initial launch, deploy **code-only** updates to `app/plugin/olympos/` and `app/theme/olympos-theme/` from Git (or packaged zip uploads) without overwriting live competition data, pages, media, or settings.

Always take a database + `wp-content/` backup before deploying plugin updates that include new migrations.
