# Olympos Theme

Custom hybrid WordPress theme (`olympos-theme`) for the Olympos inter-house Sports Meet website.

## Design principles

- **Zero build step**: Plain PHP 8.1+, CSS custom properties, minimal vanilla JS, and `theme.json` design tokens for WordPress 6.0+.
- **Plugin-independent**: Self-hosted fonts (`assets/fonts/`) and defensive `olympos_theme_render_shortcode()` wrappers keep the website intact even if the `olympos` plugin is deactivated.
- **No business logic**: No SQL queries, no scoring arithmetic, no competition rules inside the theme.

## Setup in WP Admin

1. Activate **Olympos** in **Appearance > Themes**.
2. Assign menus to **Primary Navigation** and **Footer Navigation** in **Appearance > Menus** (a clean default menu renders automatically until assigned).
3. Optional: create a static front page in **Settings > Reading**; [front-page.php](front-page.php) renders the landing hero and live meet sections automatically (or renders your editor content directly if it already contains `[ssm_*]` shortcodes).
4. Optional: create dedicated pages for `/standings/`, `/timetable/`, `/results/`, and `/announcements/` with their matching `[ssm_*]` shortcodes.
