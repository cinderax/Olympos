# Olympos Website Design & Preview

## Purpose

This folder contains the visual reference and implementation notes for the public Olympos site. The website is a custom WordPress theme, developed locally and kept separate from the competition-management plugin.

## Visual direction

The user's two attached sports-site screenshots are the visual reference: dark, photo-led layouts, bold white typography, and sharp lime accents. The [interactive prototype](./olympos-prototype.html) is not the requested design target; its forest-green/gold editorial direction must not be used as the theme's visual guide.

No past-meet photos have been supplied yet. Until they are, the homepage shows clearly labeled original illustration placeholders. The front-page featured image becomes the hero photo, and a native WordPress Gallery block replaces the temporary photo strip. Do not reuse the reference screenshots as site photography.

The theme uses self-hosted fonts, CSS, PHP templates, and lightweight navigation JavaScript. There is no build step or external font/CDN dependency. Elementor is optional: when installed and used to build the selected front page, its body is rendered between the theme's header and footer; the default homepage works without it.

## Live-data boundary

The prototype contains fictional sample houses, people, results, scores, dates, and client-side data. Those are reference-only and must not be copied into the live theme.

- The theme uses the plugin's guarded `[ssm_*]` public shortcodes for countdown, announcements, standings, timetable, and approved results.
- The theme must not query plugin tables, implement meet rules/scoring, or depend on the public REST API.
- Public results come only from plugin-approved data. Admission numbers and dates of birth must never appear in theme output.
- When the plugin shortcode is unavailable, the theme displays a plain fallback instead of failing.
- The main school site (`cwwkcc.lk`) remains separate: countdown and a link only, with no standings or student data.

See [System Design](../architecture/system-design.md), [Two-Site Architecture](../decisions/0002-two-site-architecture.md), and the theme's [README](../../app/theme/olympos-theme/README.md) for the integration contract.

## Current implementation

The custom theme homepage now includes:

1. A full-bleed photo-led hero with the OLYMPOS wordmark; it uses the front page's featured image or a labeled illustration placeholder.
2. A countdown, quick links, and official announcements, standings/medals, timetable, and approved results, all sourced from guarded plugin shortcodes.
3. A temporary three-card photo strip, replaced automatically when a native Gallery block or `[gallery]` shortcode is added to the front-page content.
4. A responsive layout and dark charcoal / lime visual system based on the attached screenshots.

If the selected static front page contains an `[ssm_*]` shortcode in its editor content, the theme preserves that custom content and suppresses its automatic shortcode sections. A Gallery block in that content also suppresses the temporary photo strip.

When the front page is built with Elementor, its content replaces the custom PHP homepage sections. Use the theme's `[olympos_component name="..."]` shortcode in Elementor's Shortcode widget for guarded plugin components; supported names are `ssm_countdown`, `ssm_standings`, `ssm_timetable`, `ssm_results`, and `ssm_announcements`.

## Local preview checklist

- [x] Start the Olympos LocalWP site and confirm `olympos-theme` is active.
- [x] Review the static front page, primary navigation, countdown, and shortcode-backed sections.
- [x] Review the revised screenshot-led design at desktop and phone widths; no horizontal overflow at 320, 390, 768, or 1280 pixels, and the mobile navigation opens.
- [ ] Assign/verify the footer menu and review keyboard focus states.
- [ ] Review the page with local, clearly identified sample competition data.
- [ ] Disable the plugin and confirm that the theme still renders cleanly with fallback messages.
- [ ] Add school-approved past-meet photos and review captions/usage with the ICT teacher before production.
- [ ] Keep any countdown/banner added to `cwwkcc.lk` limited to a countdown and link; do not add a scoreboard there.

The initial guess `http://olympos.local/` did not resolve. The configured LocalWP site is `http://olympos-development.local/`; its current WordPress site title is “Olympos Development” and was not changed as part of the theme work. No production site was accessed.

## Progress log

### 2026-12-27

- Preserved the supplied HTML prototype as a reference; did not treat its fictional sample data or standalone JavaScript data model as production behavior.
- Initial theme styling followed the HTML prototype. This was later rejected by the user and is no longer the visual direction.
- Added this document so design decisions, integration boundaries, and preview work remain tracked in the repository.
- PHP syntax checks passed with LocalWP's PHP 8.2 runtime; `theme.json` parsing and `git diff --check` passed for that initial version.

### 2026-12-27 — Screenshot-led redesign

- Replaced the rejected green/gold prototype styling with a dark, photo-led layout using bold white type and lime accents, based on the two user-attached screenshots.
- Added a featured-image hero and a native Gallery block workflow. The temporary artwork is labeled; no real meet photos have been added.
- Kept all meet data behind defensive plugin shortcodes.
- Reviewed the revised page in LocalWP at desktop and phone widths; no horizontal overflow appeared at 320, 390, 768, or 1280 pixels, and the mobile navigation opens.
- Confirmed the temporary hero label and three photo cards render; no real meet photos have been added.
