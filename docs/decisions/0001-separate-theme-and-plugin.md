# ADR 0001: Separate Custom Theme (`olympos-theme`) and Plugin (`olympos`)

- **Status**: Accepted
- **Date**: 2026-12-27

## Context

Olympos began as a WordPress plugin (`plugin/olympos/`) managing inter-house sports meet data, scoring, workflows, and public shortcodes. As the project expands into a complete website developed in LocalWP, the visual landing page, navigation, typography, and site-wide layout also need to be version-controlled and maintainable.

## Decision

1. Keep **competition management functionality** exclusively inside `app/plugin/olympos/`.
2. Build a **custom hybrid WordPress theme** (`app/theme/olympos-theme/`) as the default presentation, using classic PHP templates paired with `theme.json` design tokens and self-hosted fonts — with zero build step. Optionally render Elementor content for the selected front page when Elementor is installed and the page is builder-authored; the theme still owns the site-wide header and footer.
3. Connect the theme to the plugin only through guarded public shortcodes (`shortcode_exists()`), never direct SQL or internal plugin class coupling. Elementor pages use the theme's allow-listed `[olympos_component]` wrapper.

## Consequences

- **Positive**: The landing page and visual design can be redesigned or replaced without risking athlete registrations, house management, event scheduling, judging, scoring, or standings data.
- **Positive**: Matches shared cPanel hosting constraints (PHP 8.1+, 128 MB RAM, no build toolchain required).
- **Trade-off**: Elementor is an optional runtime dependency for pages authored with it; the default theme layout remains available when it is absent.
- **Trade-off**: Self-hosted `.woff2` font files (~384 KB) are kept in both the theme and plugin so each remains independently deployable and functional.
