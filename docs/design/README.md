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

## Local preview checklist

- [x] Start the Olympos LocalWP site and confirm `olympos-theme` is active.
- [x] Review the static front page, primary navigation, countdown, and shortcode-backed sections.
- [ ] Review the warrior design in LocalWP at desktop and phone widths (so far checked only in a static preview with sample markup).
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

### 2026-12-28: Neon track redesign

- Replaced the dark charcoal / lime direction with the neon track direction above, at the user's request for a futuristic look with bold colour.
- Rewrote `theme.css` as one layer instead of three overlapping ones.
- Moved live meet information above the photo strip.
- Pages whose content holds plugin shortcodes are no longer wrapped in a second card.
- Checked in a static preview that renders the theme templates with stubbed WordPress functions and sample plugin markup: no horizontal overflow from 320 to 1920 pixels, mobile menu opens and closes, and plugin-off fallbacks render. Not yet checked in WordPress.

### 2026-12-28: Ten Giant Warriors theme

- At the user's direction, replaced the neon track colours and hero with black, white and shiny green and a warrior hero; added the Ten Giant Warriors section. The user reports having permission to use the warrior artwork; record the artist in `assets/images/README.md` when the files are added.
- Checked in the static preview with sample markup: no horizontal overflow from 320 to 1920 pixels, and the artwork file slots are picked up. Not yet checked in WordPress.

### 2026-12-29: AI Studio design ported

- Rebuilt the owner's AI Studio design in the theme with the ten supplied artworks, green used for text only, and a `warriors` page template.
- Left out what needs data the plugin does not expose publicly in that form: the leading-house summary cards, points by discipline, announcement filter tabs and warrior names inside timetable rows.
- Checked in the static preview with sample markup: no horizontal overflow from 320 to 1920 pixels; the menu and profile pop-up work; without JavaScript the warrior links open the warriors page. Not yet checked in WordPress.
