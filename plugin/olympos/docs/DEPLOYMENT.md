# Deployment Checklist

Use this checklist before deploying **Olympos** to the school's live WordPress site.

## 1. Hosting & Server Checks

- Confirm **PHP 8.1+** and **WordPress 6.0+**.
- Ask the host to ensure PHP OPcache has headroom so the new plugin classes do not evict cached scripts.
- Keep `WP_DEBUG_DISPLAY` set to `false` on production.

## 2. Security & Login Configuration

- **School IP Allowlist**: If the security plugin locks out an IP after failed logins, allowlist the school's shared IP address before event day so teachers do not get locked out.
- **Hidden Login URL**: Share the custom login URL with teachers; the plugin's `LoginRedirect` automatically routes Sports Meet-only accounts straight to **Sports Meet > Dashboard**.
- **Logged-Out Polling Test**: Public live refresh uses `admin-ajax.php` (`ssm_poll` / `ssm_render`). Verify in an incognito/logged-out browser window that `admin-ajax.php?action=ssm_poll&edition_id=...` returns HTTP 200 JSON (not blocked by a firewall/security rule).

## 3. Backup Before Install / Upgrade

1. Take a full backup of the database and `wp-content/`.
2. Confirm the backup archive can be restored on staging.
3. Upload/install the plugin and verify **Sports Meet > Dashboard** loads with no migration notice.

## 4. First Edition Configuration (With School Sign-Off)

1. **Edition**: Create the edition, set the school's confirmed opening date/time (`starts_at` / `countdown_at`), timezone (`Asia/Colombo`), and student privacy display mode (`full`, `initials`, or `hidden`). Mark it **Current** and enable **Public pages visible** only when ready.
2. **Houses**: Add all participating houses with official names, short codes, colours, and emblems.
3. **Event Setup & Events**: Add confirmed event types, age groups, divisions, venues, events, rounds (heats/finals), and timetable entries.
4. **Scoring Rules**: Create the standard ruleset (`5-3-2-1`), then edit/confirm points, relay points, tie policy, per-house entrant cap, and championship basis with the Sports Meet committee.
5. **Staff Accounts**: Create individual WordPress users for staff and assign their Sports Meet role (`Event Manager`, `Results Manager`, `Results Approver`, `Announcement Manager`, `Sports Meet Administrator`). Avoid shared accounts. For two roles on one person, run:
   ```bash
   wp user add-role <username> ssm_results_approver
   ```

## 5. Public Pages

Create or edit your public Sports Meet pages (e.g., `/sports-meet/`, `/sports-meet/timetable/`, `/sports-meet/results/`, `/sports-meet/standings/`, `/sports-meet/announcements/`) and add the shortcodes:

- `[ssm_countdown]`
- `[ssm_standings]`
- `[ssm_timetable]`
- `[ssm_results]`
- `[ssm_announcements]`

Test all pages on mobile and desktop while logged out, then run a complete practice result submission → approval → live public scoreboard refresh before event day.
