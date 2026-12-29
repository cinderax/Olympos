# Olympos Website Design & Preview

## Purpose

This folder contains the visual reference and implementation notes for the public Olympos site. The website is a custom WordPress theme, developed locally and kept separate from the competition-management plugin.

## Visual direction

The theme is the Ten Giant Warriors (Dasa Maha Yodhayo) of King Dutugemunu, using the artwork of Ishan Vidyarathna. The layout follows a design the site owner built in Google AI Studio, rebuilt here in PHP, CSS and vanilla JavaScript. The AI Studio app is reference only: its sample data and React code are not part of the theme. The [earlier prototype](./olympos-prototype.html) is also reference only.

| Token       | Value     |
| ----------- | --------- |
| Black       | `#0a0c0b` |
| Panel       | `#111412` |
| White       | `#f4f7f5` |
| Grey text   | `#9fa8a2` |
| Shiny green | `#19f57a` |

- **Green is for text only.** No green backgrounds, buttons, borders, outlines or glows. Green text goes on black, never on white.
- Headings and countdown numbers use Unbounded, everything else Plus Jakarta Sans, with Noto Sans Sinhala and Tamil as fallbacks.
- Warriors appear in the hero, countdown, quick links, their own grid and page, section edges, event and discipline tiles, page banners and the footer.
- Warrior stories follow [Mahavamsa chapter 23](https://mahavamsa.org/mahavamsa/original-version/23-levying-warriors/). The pairing of each warrior with a sport is the site's own idea, not history. Sinhala spellings need checking by a Sinhala reader.

The theme uses self-hosted fonts and artwork, CSS, PHP templates and a small script for the mobile menu and warrior profiles. There is no build step or external font/CDN dependency. Elementor is optional: when installed and used to build the selected front page, its body is rendered between the theme's header and footer.

## Live-data boundary

The prototype contains fictional sample houses, people, results, scores, dates, and client-side data. Those are reference-only and must not be copied into the live theme.

- The theme uses the plugin's guarded `[ssm_*]` public shortcodes for countdown, announcements, standings, timetable, and approved results.
- The theme must not query plugin tables, implement meet rules/scoring, or depend on the public REST API.
- Public results come only from plugin-approved data. Admission numbers and dates of birth must never appear in theme output.
- When the plugin shortcode is unavailable, the theme displays a plain fallback instead of failing.
- The main school site (`cwwkcc.lk`) remains separate: countdown and a link only, with no standings or student data.

See [System Design](../architecture/system-design.md), [Two-Site Architecture](../decisions/0002-two-site-architecture.md), and the theme's [README](../../app/theme/olympos-theme/README.md) for the integration contract.

## Current implementation

The custom theme homepage includes, in order:

1. A hero with the OLYMPOS wordmark and Velusumana.
2. A countdown, four quick links, and the Ten Giant Warriors with profile pop-ups.
3. Announcements, standings/medals, timetable, and approved results, all from guarded plugin shortcodes.
4. Three "Moments from the meet" artwork cards, replaced when a native Gallery block or `[gallery]` shortcode is added to the front-page content.
5. A discipline section and a short historical note.

If the selected static front page contains an `[ssm_*]` shortcode in its editor content, the theme preserves that custom content and suppresses its automatic shortcode sections. A Gallery block in that content also suppresses the artwork cards.

When the front page is built with Elementor, its content replaces the custom PHP homepage sections. Use the theme's `[olympos_component name="..."]` shortcode in Elementor's Shortcode widget for guarded plugin components; supported names are `ssm_countdown`, `ssm_standings`, `ssm_timetable`, `ssm_results`, and `ssm_announcements`.
