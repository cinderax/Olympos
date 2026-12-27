<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\{ChangeRequestRepository, EditionRepository};
use SchoolSportsMeet\Services\EntryService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Change requests. Administrators only, because it shows names and changes locked entries. */
final class ChangeRequestsScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Change requests', 'Change requests', Capabilities::MANAGE_SETTINGS, 'ssm-changes', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_change', array( $this, 'save' ) );
	}

	private static function allowed(): bool {
		return current_user_can( Capabilities::MANAGE_SETTINGS ) && current_user_can( Capabilities::VIEW_PARTICIPANTS );
	}

	public function save(): void {
		if ( ! self::allowed() ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_change' );
		$error = ( new EntryService() )->decide_change( absint( $_POST['request_id'] ?? 0 ), 'approve' === ( $_POST['decision'] ?? '' ) );
		set_transient( 'ssm_change_msg_' . get_current_user_id(), $error ?: 'Saved.', MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-changes' ) );
		exit;
	}

	public function render(): void {
		if ( ! self::allowed() ) {
			return;
		}
		echo '<div class="wrap ssm-wrap"><h1>Change requests</h1>';
		$msg = get_transient( 'ssm_change_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'ssm_change_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( $msg ) . '</p></div>';
		}
		$edition = ( new EditionRepository() )->current();
		$rows    = $edition ? ( new ChangeRequestRepository() )->pending( (int) $edition['id'] ) : array();
		if ( ! $rows ) {
			echo '<p>Nothing is waiting.</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Event</th><th>House</th><th>Now entered</th><th>Change</th><th>Reason</th><th>Decision</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$change = (int) $r['new_participant_id'] ? 'Replace with ' . $r['new_name'] . ' (' . $r['new_ref'] . ')' : 'Withdraw';
			if ( (int) $r['team_id'] ) {
				$change = (int) $r['new_participant_id'] ? 'Runner ' . $r['leg'] . ': ' . $change : 'Withdraw the whole team';
				$r['old_name'] = $r['old_name'] ?? $r['team_name'];
			}
			echo '<tr><td>' . esc_html( $r['event_name'] ) . '</td><td>' . esc_html( $r['house_name'] ) . '</td><td>' . esc_html( $r['old_name'] . ( $r['old_ref'] ? ' (' . $r['old_ref'] . ')' : '' ) ) . '</td><td>' . esc_html( $change ) . '</td><td>' . esc_html( $r['reason'] ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_change"><input type="hidden" name="request_id" value="' . (int) $r['id'] . '">';
			wp_nonce_field( 'ssm_change' );
			echo '<button class="button button-primary" name="decision" value="approve">Approve</button> <button class="button" name="decision" value="reject">Reject</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
