<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{EditionRepository, EntryRepository, EventRepository, LookupRepository, TeamRepository};
use SchoolSportsMeet\Services\EntryService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Entry locks. Shows counts only, never athletes. */
final class EntryLocksScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Entry locks', 'Entry locks', Capabilities::APPROVE_RESULTS, 'ssm-entry-locks', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_entry_lock', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::APPROVE_RESULTS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_entry_lock' );
		$edition = ( new EditionRepository() )->current();
		$error   = $edition ? ( new EntryService() )->set_lock( (int) $edition['id'], absint( $_POST['event_id'] ?? 0 ), ! empty( $_POST['lock'] ) ) : 'No current meet.';
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-entry-locks&done=' . ( $error ? '0' : '1' ) ) );
		exit;
	}

	public function render(): void {
		$edition = ( new EditionRepository() )->current();
		echo '<div class="wrap ssm-wrap"><h1>Entry locks</h1>';
		if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$ok = '1' === $_GET['done']; // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-' . ( $ok ? 'success"><p>Saved.' : 'error"><p>Nothing was changed. Reload and try again.' ) . '</p></div>';
		}
		if ( ! $edition ) {
			echo '<p>Make a meet current first.</p></div>';
			return;
		}
		$id     = (int) $edition['id'];
		$counts = ( new EntryRepository() )->counts_by_event( $id );
		$relay  = array();
		foreach ( ( new LookupRepository( 'event_types' ) )->for_edition( $id, false ) as $t ) {
			$relay[ (int) $t['id'] ] = (bool) $t['is_relay'];
		}
		echo '<p>Locking stops all adding, removing, submitting, approving and returning for that event. Anything not yet approved stays unapproved.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Event</th><th>Approved</th><th>Waiting for house teacher</th><th>Draft or returned</th><th>Entries</th></tr></thead><tbody>';
		foreach ( ( new EventRepository() )->for_edition( $id, array( 'status' => 'active' ) ) as $e ) {
			$c = $counts[ (int) $e['id'] ] ?? array();
			if ( ! empty( $relay[ (int) $e['event_type_id'] ] ) ) {
				$c = array_count_values( array_column( ( new TeamRepository() )->for_event( (int) $e['id'] ), 'status' ) );
			}
			$c     += array( 'draft' => 0, 'submitted' => 0, 'approved' => 0, 'returned' => 0 );
			$locked = (bool) $e['entries_locked_at'];
			echo '<tr><td>' . esc_html( $e['code'] . ' ' . $e['name'] ) . '</td><td>' . (int) $c['approved'] . '</td><td>' . (int) $c['submitted'] . '</td><td>' . (int) ( $c['draft'] + $c['returned'] ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_entry_lock"><input type="hidden" name="event_id" value="' . (int) $e['id'] . '">';
			wp_nonce_field( 'ssm_entry_lock' );
			echo $locked ? '<strong>Locked</strong> <button class="button">Unlock</button>' : '<button class="button button-primary" name="lock" value="1">Lock</button>';
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
