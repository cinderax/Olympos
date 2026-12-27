# Olympos

Olympos is the complete **Sports Meet Management Website** for Kannangara Central College, built on WordPress with a clean separation between presentation (`olympos-theme`) and application logic (`olympos` plugin).

## Repository layout

```text
Olympos/
├── app/
│   ├── plugin/
│   │   └── olympos/           # Competition management plugin (DB tables, roles, workflows, scoring, shortcodes)
│   └── theme/
│       └── olympos-theme/     # Custom hybrid WordPress theme (landing page, layout, design tokens)
├── docs/
│   ├── architecture/          # Site-wide architecture & boundaries
│   ├── database/              # Schema overview & migration rules
│   ├── workflows/             # LocalWP development, Git & deployment workflows
│   └── decisions/             # Architecture Decision Records (ADRs)
├── tests/                     # Test runner guide & future site-level / E2E tests
├── AGENTS.md                  # Repository-level instructions for AI coding assistants
├── CHANGELOG.md               # Notable changes
├── README.md                  # This file
├── package.json               # Prettier formatting scripts
└── pnpm-lock.yaml
```

## Architecture at a glance

| Layer             | Component                       | Responsibility                                                                                             |
| ----------------- | ------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| Foundation        | WordPress 6.0+ (PHP 8.1+)       | CMS, auth, menus, media, pages                                                                             |
| Website layer     | `app/theme/olympos-theme/`      | Landing page, visual design, layout, navigation                                                            |
| Application layer | `app/plugin/olympos/`           | Editions, houses, events, athletes, entries, scoring, results, standings, announcements, CSV import/export |
| Local runtime     | LocalWP (`Olympos Development`) | Full local site development and testing                                                                    |
| Version control   | GitHub                          | Source code for the custom theme, plugin, docs, and tests                                                  |

The theme never queries custom tables or runs business rules, and guards every `[ssm_*]` shortcode with `shortcode_exists()` so redesigning the theme or disabling the plugin never breaks the site.

## Local development (LocalWP)

1. Point LocalWP's plugin and theme folders at this repository with symlinks:

   ```bash
   ln -sfn "/Volumes/Samsung T7/Computer Science/Projects/Olympos/app/plugin/olympos" \
     "/Volumes/Samsung T7/Computer Science/Projects/Olympos Development/app/public/wp-content/plugins/olympos"

   ln -sfn "/Volumes/Samsung T7/Computer Science/Projects/Olympos/app/theme/olympos-theme" \
     "/Volumes/Samsung T7/Computer Science/Projects/Olympos Development/app/public/wp-content/themes/olympos-theme"
   ```

2. Activate **Olympos** plugin in **WP Admin > Plugins**.
3. Activate **Olympos** theme in **WP Admin > Appearance > Themes**.
4. Configure menus (**Primary** and **Footer**) and optionally create dedicated pages for `[ssm_timetable]`, `[ssm_standings]`, `[ssm_results]`, `[ssm_announcements]`, `[ssm_archive]`, and `[ssm_records]`.

## Formatting & tests

```bash
pnpm install
pnpm format
```

For plugin unit tests (no WordPress required) and integration tests, see [tests/README.md](tests/README.md).

## Documentation

- [docs/README.md](docs/README.md) — Documentation index
- [app/plugin/olympos/docs/ARCHITECTURE.md](app/plugin/olympos/docs/ARCHITECTURE.md) — Plugin architecture
- [app/plugin/olympos/docs/SCHEMA.md](app/plugin/olympos/docs/SCHEMA.md) — Database schema
- [app/plugin/olympos/docs/DEPLOYMENT.md](app/plugin/olympos/docs/DEPLOYMENT.md) — Live hosting checklist
