# Olympos Theme

Custom hybrid WordPress theme (`olympos-theme`) for the Olympos inter-house Sports Meet website.

## Design principles

- **Zero build step**: Plain PHP 8.1+, CSS custom properties, minimal vanilla JS, and `theme.json` design tokens for WordPress 6.0+.
- **Plugin-independent**: Self-hosted fonts (`assets/fonts/`) and defensive `olympos_theme_render_shortcode()` wrappers keep the website intact even if the `olympos` plugin is deactivated.
- **No business logic**: No SQL queries, no scoring arithmetic, no competition rules inside the theme.
- **Photo-led sports identity**: Dark charcoal, bold white type, and lime accents based on the user's attached visual references. The [design notes](../../../docs/design/README.md) document the direction and photo workflow.

## Setup in WP Admin

1. Activate **Olympos** in **Appearance > Themes**.
2. Assign menus to **Primary Navigation** and **Footer Navigation** in **Appearance > Menus** (a clean default menu renders automatically until assigned).
3. Optional: create a static front page in **Settings > Reading**. By default, [front-page.php](front-page.php) renders the landing hero, countdown, photo strip, announcements, standings, timetable, and approved results automatically. Set a featured image to use a real hero photo, or add a native Gallery block to replace the temporary photo strip.
4. To edit the homepage body with Elementor, install and activate Elementor, then open the selected front page with **Edit with Elementor**. The theme keeps its header and footer and renders the Elementor-built body instead of its automatic sections. This is optional; without Elementor, the normal theme homepage still works. For plugin data, add a Shortcode widget containing `[olympos_component name="ssm_standings"]` (supported names: `ssm_countdown`, `ssm_standings`, `ssm_timetable`, `ssm_results`, `ssm_announcements`). These wrappers show a safe fallback if Olympos is inactive.
5. Optional: create dedicated pages for `/standings/`, `/timetable/`, `/results/`, and `/announcements/` with their matching `[ssm_*]` shortcodes.

For design boundaries and the LocalWP preview checklist, see [docs/design/README.md](../../../docs/design/README.md).
