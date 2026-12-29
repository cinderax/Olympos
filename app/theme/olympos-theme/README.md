# Olympos Theme

Custom hybrid WordPress theme (`olympos-theme`) for the Olympos inter-house Sports Meet website.

## Design principles

- **Zero build step**: Plain PHP 8.1+, CSS custom properties, minimal vanilla JS, and `theme.json` design tokens for WordPress 6.0+.
- **Plugin-independent**: Self-hosted fonts (`assets/fonts/`) and defensive `olympos_theme_render_shortcode()` wrappers keep the website intact even if the `olympos` plugin is deactivated.
- **No business logic**: No SQL queries, no scoring arithmetic, no competition rules inside the theme.
- **Ten Giant Warriors identity**: black, white and grey surfaces, shiny green for text only; Unbounded headings and Plus Jakarta Sans text; the artwork of Ishan Vidyarathna throughout. The [design notes](../../../docs/design/README.md) document the tokens, and [assets/images](assets/images/README.md) describes the artwork files.
- **Warrior data** lives in [inc/warriors.php](inc/warriors.php): names, short stories and the event paired with each warrior. Edit it to match the meet programme.

## Setup in WP Admin

1. Activate **Olympos** in **Appearance > Themes**.
2. Assign menus to **Primary Navigation** and **Footer Navigation** in **Appearance > Menus** (a clean default menu renders automatically until assigned).
3. Optional: create a static front page in **Settings > Reading**. By default, [front-page.php](front-page.php) renders the hero, countdown, warriors, announcements, standings, timetable, approved results and disciplines automatically. A featured image on the front page replaces the hero warrior, and a native Gallery block replaces the "Moments from the meet" artwork cards.
4. To edit the homepage body with Elementor, install and activate Elementor, then open the selected front page with **Edit with Elementor**. The theme keeps its header and footer and renders the Elementor-built body instead of its automatic sections. This is optional; without Elementor, the normal theme homepage still works. For plugin data, add a Shortcode widget containing `[olympos_component name="ssm_standings"]` (supported names: `ssm_countdown`, `ssm_standings`, `ssm_timetable`, `ssm_results`, `ssm_announcements`). These wrappers show a safe fallback if Olympos is inactive.
5. Create pages with the slugs `standings`, `timetable`, `results` and `announcements`, which the menu links to. Leave them empty and the theme shows the matching plugin widget, or write your own content with the `[ssm_*]` shortcodes.
6. Create a page titled **Warriors** with the slug `warriors`. [page-warriors.php](page-warriors.php) fills it automatically. Until it exists, the "Ten Warriors" button jumps to the warriors on the home page.

For design boundaries and the LocalWP preview checklist, see [docs/design/README.md](../../../docs/design/README.md).
