<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Services\DataResetService;
use SchoolSportsMeet\Services\DemoMeetService;
use SchoolSportsMeet\Services\PageSetupService;

defined( 'ABSPATH' ) || exit;

/** Sports Meet > Quick start: create the public pages, add or remove a demo meet. */
final class QuickStartScreen {

	public function register(): void {
		add_action( 'admin_menu', fn() => add_submenu_page( 'ssm', 'Quick start', 'Quick start', Capabilities::MANAGE_SETTINGS, 'ssm-quickstart', array( $this, 'render' ) ), 20 );
		add_action( 'admin_post_ssm_demo', array( $this, 'save' ) );
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( 'Not allowed.', '', 403 );
		}
		check_admin_referer( 'ssm_demo' );

		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( 'reset' === $do ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Not allowed.', '', 403 );
			}
			if ( 'DELETE' !== trim( sanitize_text_field( wp_unslash( $_POST['word'] ?? '' ) ) ) ) {
				Flash::add( 'error', 'Nothing was deleted. Type DELETE in capitals to confirm.' );
			} else {
				$error = ( new DataResetService() )->run( ! empty( $_POST['accounts'] ) );
				Flash::add( '' === $error ? 'success' : 'error', '' === $error ? 'All Sports Meet data was deleted.' : $error );
			}
		} elseif ( 'pages' === $do ) {
			// Creating pages also needs WordPress's own permission to publish them.
			if ( ! current_user_can( 'publish_pages' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Not allowed.', '', 403 );
			}
			$count = ( new PageSetupService() )->create();
			Flash::add( 'success', $count ? "Pages created: {$count}." : 'All the pages already exist.' );
		} else {
			if ( 'remove' === $do && empty( $_POST['confirm'] ) ) {
				$error = 'Tick the box to confirm that the demo meet should be removed.';
			} else {
				$service = new DemoMeetService();
				$error   = 'remove' === $do ? $service->remove() : $service->create();
				if ( '' === $error && 'remove' !== $do ) {
					( new PageSetupService() )->create();
					$lines = array( 'Demo logins. Copy them now, they are shown only once:' );
					foreach ( $service->logins as $login => $password ) {
						$lines[] = "{$login} / {$password}";
					}
					Flash::add( 'success', $lines );
				}
			}
			Flash::add( '' === $error ? 'success' : 'error', '' !== $error ? $error : ( 'remove' === $do ? 'Demo meet removed.' : 'Demo meet created. Open your site to see it.' ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=ssm-quickstart' ) );
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}
		$demo = DemoMeetService::current_demo();
		echo '<div class="wrap"><h1>Quick start</h1>';
		Flash::render();

		echo '<h2>Public pages</h2><p>Creates Home, Standings, Timetable, Results, Announcements, Warriors, Staff login and Share with their shortcodes. Existing pages are not changed.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_demo"><input type="hidden" name="do" value="pages">';
		wp_nonce_field( 'ssm_demo' );
		submit_button( 'Create pages', 'secondary' );
		echo '</form><h2>Demo meet</h2>';

		if ( null === $demo && ( new EditionRepository() )->all() ) {
			echo '<p>This site already has a meet, so a demo can’t be added.</p>';
			$this->reset_form();
			echo '</div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_demo">';
		wp_nonce_field( 'ssm_demo' );
		if ( null === $demo ) {
			echo '<p>Try the system with 4 houses, 64 made-up athletes, 10 events (9 with start lists, 1 open for entries), a timetable, results, announcements, march past points, public pages and 11 staff accounts. Use a test site, and remove the demo before going live.</p>';
			echo '<input type="hidden" name="do" value="create">';
			submit_button( 'Create demo meet' );
		} else {
			echo '<p>Removing the demo deletes the whole meet, including anything you added to it, and the demo staff accounts. Public pages stay.</p>';
			echo '<input type="hidden" name="do" value="remove"><p><label><input type="checkbox" name="confirm" value="1" required> Yes, delete the demo meet</label></p>';
			submit_button( 'Remove demo meet', 'delete' );
		}
		echo '</form>';
		$this->reset_form();
		echo '</div>';
	}

	private function reset_form(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<h2>Delete all data</h2><p><strong>This cannot be undone.</strong> It removes every meet, athlete, result, record, setting and the audit history. Public pages stay. Back up your site first.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_demo"><input type="hidden" name="do" value="reset">';
		wp_nonce_field( 'ssm_demo' );
		echo '<p><label><input type="checkbox" name="accounts" value="1"> Also delete Sports Meet staff accounts (captains, teachers and judges)</label></p>';
		echo '<p><label>Type DELETE to confirm: <input type="text" name="word" autocomplete="off" required></label></p>';
		submit_button( 'Delete all data', 'delete' );
		echo '</form>';
	}
}
