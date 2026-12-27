<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Services\ExportService;

defined( 'ABSPATH' ) || exit;

final class ExportsPage extends AbstractPage {

	private const PAGE = 'ssm-exports';

	public function __construct(
		private EditionRepository $editions,
		private ExportService $exports
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_export_csv', array( $this, 'handle_export' ) );
		add_action( 'admin_post_ssm_export_print', array( $this, 'handle_print' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::EXPORT_DATA );

		echo '<div class="wrap ssm-wrap"><h1>Reports &amp; Exports</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$this->render_edition_picker( self::PAGE, $all, $edition_id );

		$can_names = current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$descriptions = array(
			'timetable' => 'Full event schedule with dates, times, venues, statuses and public notes.',
			'results'   => 'All approved results with places, competitors, houses, performances, points and medals. Respects the edition\'s student-name privacy setting by default.',
			'standings' => 'Overall house points standings and medal table calculated from approved scoring rounds.',
			'pending'   => 'Submitted, returned and draft result sets awaiting approval.',
			'summary'   => 'Key totals and operational summary for this edition.',
		);

		echo '<div class="ssm-card"><h2>Download CSV reports</h2>';
		echo '<p class="description">Files are UTF-8 CSV with Excel formatting preserved. Admission numbers are never included in exports.</p>';
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Report</th><th>Contents</th><th>Download</th></tr></thead><tbody>';

		foreach ( ExportService::TYPES as $type => $label ) {
			echo '<tr><td><strong>' . esc_html( $label ) . '</strong></td>';
			echo '<td>' . esc_html( $descriptions[ $type ] ?? '' ) . '</td>';
			echo '<td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-inline-form">';
			wp_nonce_field( 'ssm_export_csv_' . $type );
			echo '<input type="hidden" name="action" value="ssm_export_csv">';
			echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
			echo '<input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
			if ( 'results' === $type && $can_names ) {
				echo '<label style="margin-right:8px;"><input type="checkbox" name="full_names" value="1"> Include full student names</label>';
			}
			echo '<button type="submit" class="button button-secondary">Download CSV</button>';
			echo ' <a class="button" href="' . esc_url( add_query_arg( array(
				'action' => 'ssm_export_print',
				'edition_id' => $edition_id,
				'type' => $type,
				'_wpnonce' => wp_create_nonce( 'ssm_export_print_' . $type ),
			), admin_url( 'admin-post.php' ) ) ) . '" target="_blank">Print / PDF</a>';
			echo '</form></td></tr>';
		}

		echo '</tbody></table></div></div>';
	}

	public function handle_print(): void {
		$this->require_cap( Capabilities::EXPORT_DATA );
		$type = $this->get_key( 'type', 'summary' );
		check_admin_referer( 'ssm_export_print_' . $type );
		$edition_id = $this->get_int( 'edition_id' );
		$full_names = current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$result = $this->exports->generate_print( $edition_id, $type, $full_names );
		if ( ! $result->ok ) {
			Flash::error( $result->errors );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
		}
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $result->data['content']; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	public function handle_export(): void {
		$this->require_cap( Capabilities::EXPORT_DATA );
		$type       = $this->post( 'type' );
		check_admin_referer( 'ssm_export_csv_' . $type );

		$edition_id = $this->post_int( 'edition_id' );
		$full_names = $this->post_bool( 'full_names' ) && current_user_can( Capabilities::VIEW_PARTICIPANTS );
		$result     = $this->exports->generate( $edition_id, $type, $full_names );

		if ( ! $result->ok ) {
			Flash::error( $result->errors );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
		}

		$filename = (string) $result->data['filename'];
		$content  = (string) $result->data['content'];

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
