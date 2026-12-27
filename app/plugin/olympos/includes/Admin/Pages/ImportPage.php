<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Services\CsvImportService;

defined( 'ABSPATH' ) || exit;

/** Upload, check and import events or a timetable from a CSV file. */
final class ImportPage extends AbstractPage {

	private const PAGE         = 'ssm-import';
	private const MAX_FILE_BYTES = 2097152;

	public function __construct( private EditionRepository $editions, private CsvImportService $importer ) {}

	public function register(): void {
		add_action( 'admin_post_ssm_import_stage', array( $this, 'handle_stage' ) );
		add_action( 'admin_post_ssm_import_commit', array( $this, 'handle_commit' ) );
		add_action( 'admin_post_ssm_import_discard', array( $this, 'handle_discard' ) );
		add_action( 'admin_post_ssm_import_template', array( $this, 'handle_template' ) );
	}

	private function token_from( string $source ): string {
		// phpcs:ignore WordPress.Security.NonceVerification
		$raw = 'POST' === $source ? ( $_POST['token'] ?? '' ) : ( $_GET['token'] ?? '' );
		return is_scalar( $raw ) ? (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw ) : '';
	}

	/** @return array<string, string> the import types the current user may use */
	private function allowed_types(): array {
		$allowed = array();
		foreach ( CsvImportService::TYPES as $key => $label ) {
			if ( current_user_can( CsvImportService::capability( $key ) ) ) {
				$allowed[ $key ] = $label;
			}
		}
		return $allowed;
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );
		$allowed = $this->allowed_types();
		if ( ! $allowed ) {
			wp_die( esc_html( 'You do not have permission to do that.' ), '', array( 'response' => 403 ) );
		}

		echo '<div class="wrap ssm-wrap"><h1>Import from CSV</h1>';
		Flash::render();

		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$type       = $this->get_key( 'type', (string) array_key_first( $allowed ) );
		if ( ! isset( $allowed[ $type ] ) ) {
			$type = (string) array_key_first( $allowed );
		}
		if ( 'archived' === $edition['status'] ) {
			echo '<div class="notice notice-info inline"><p>This edition is archived and read-only.</p></div></div>';
			return;
		}

		$this->render_edition_picker( self::PAGE, $all, $edition_id, array( 'type' => $type ) );
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( $allowed as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $type ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'type' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';

		$token = $this->token_from( 'GET' );
		if ( '' !== $token ) {
			$staged = $this->importer->peek( $token );
			if ( null === $staged || ! isset( $allowed[ (string) $staged['type'] ] ) ) {
				echo '<div class="notice notice-warning inline"><p>This import has expired. Please upload the file again.</p></div>';
				$this->render_upload( $edition_id, $type );
			} else {
				$this->render_preview( $token, $this->importer->summary( $staged ), (string) $edition['title'] );
			}
		} else {
			$this->render_upload( $edition_id, $type );
		}
		echo '</div>';
	}

	private function render_upload( int $edition_id, string $type ): void {
		$cols     = CsvImportService::columns( $type );
		$template = wp_nonce_url( admin_url( 'admin-post.php?action=ssm_import_template&type=' . $type ), 'ssm_import_template' );

		echo '<div class="ssm-card"><h2>Upload a ' . esc_html( strtolower( CsvImportService::TYPES[ $type ] ) ) . ' file</h2>';
		echo '<p>The whole file is checked first. <strong>Nothing is saved</strong> until it passes and you confirm. Rows that already exist are skipped, so uploading the same file again is safe.</p>';
		echo '<ul class="ssm-caps"><li>Required columns: <code>' . esc_html( implode( '</code>, <code>', $cols['required'] ) ) . '</code></li>';
		echo '<li>Optional columns: <code>' . esc_html( implode( '</code>, <code>', $cols['optional'] ) ) . '</code></li>';
		if ( 'participants' === $type ) {
			echo '<li>House can be the house name or its short code. Age group and division are optional but must match <a href="' . esc_url( $this->url( 'ssm-setup', array( 'edition_id' => $edition_id ) ) ) . '">Event Setup</a> exactly when given. <code>admission_no</code> is optional and private.</li>';
			echo '<li><strong>These are children\'s names.</strong> Only upload the columns listed here, from a list the school has approved for this use.</li>';
		} elseif ( 'events' === $type ) {
			echo '<li>Event type, age group and division must match the names in <a href="' . esc_url( $this->url( 'ssm-setup', array( 'edition_id' => $edition_id ) ) ) . '">Event Setup</a> exactly (capital letters do not matter).</li>';
		} else {
			echo '<li>Import the events first. <code>event_code</code> must match an event; <code>round</code> is needed only when an event has several rounds; <code>venue</code> must match a venue in Event Setup.</li>';
			echo '<li>Times like <code>2027-02-10 09:00</code> or <code>10/02/2027 09:00</code> (day/month/year), in the edition\'s timezone. Status can be scheduled, delayed, in progress, completed, postponed or cancelled.</li>';
		}
		echo '<li>Save from Excel or Google Sheets as <strong>CSV UTF-8</strong>. Up to ' . esc_html( (string) CsvImportService::MAX_ROWS ) . ' rows per file.</li></ul>';
		echo '<p><a href="' . esc_url( $template ) . '">Download an example file</a></p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ssm_import_stage">';
		wp_nonce_field( 'ssm_import_stage' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><input type="hidden" name="type" value="' . esc_attr( $type ) . '">';
		echo '<input type="file" name="csv" accept=".csv,.txt,text/csv" required> ';
		submit_button( 'Check file', 'primary', 'submit', false );
		echo '</form></div>';
	}

	/** @param array<string, mixed> $s */
	private function render_preview( string $token, array $s, string $edition_title ): void {
		$remaining = $s['to_create'] - $s['offset'];
		echo '<div class="ssm-card"><h2>Check result for ' . esc_html( $edition_title ) . '</h2><ul class="ssm-caps">';
		echo '<li><strong>' . esc_html( (string) $s['to_create'] ) . '</strong> row(s) ready to import</li>';
		echo '<li><strong>' . esc_html( (string) $s['skipped'] ) . '</strong> row(s) already exist and will be skipped</li>';
		echo '<li><strong>' . esc_html( (string) $s['error_total'] ) . '</strong> row(s) with problems</li>';
		if ( $s['offset'] > 0 ) {
			echo '<li>Imported so far: <strong>' . esc_html( (string) $s['created'] ) . '</strong> of ' . esc_html( (string) $s['to_create'] ) . '</li>';
		}
		echo '</ul>';
		if ( $s['unknown_cols'] ) {
			echo '<p class="description">Ignored columns: ' . esc_html( implode( ', ', $s['unknown_cols'] ) ) . '</p>';
		}

		if ( $s['error_total'] > 0 ) {
			echo '<h3>Problems to fix</h3><p>Fix these in your spreadsheet and upload it again. Nothing has been imported.</p>';
			$this->render_problem_table( $s['errors'] );
			if ( $s['error_total'] > count( $s['errors'] ) ) {
				echo '<p>…and ' . esc_html( (string) ( $s['error_total'] - count( $s['errors'] ) ) ) . ' more.</p>';
			}
		} elseif ( $remaining > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-inline-form"><input type="hidden" name="action" value="ssm_import_commit">';
			wp_nonce_field( 'ssm_import_commit' );
			echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
			submit_button( $s['offset'] > 0 ? sprintf( 'Continue importing (%d left)', $remaining ) : sprintf( 'Import %d row(s)', $remaining ), 'primary', 'submit', false );
			echo '</form> ';
		} else {
			echo '<p>Nothing to import: every row already exists.</p>';
		}
		if ( $s['failed'] ) {
			echo '<h3>Rows that could not be imported</h3>';
			$this->render_problem_table( $s['failed'] );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-inline-form"><input type="hidden" name="action" value="ssm_import_discard">';
		wp_nonce_field( 'ssm_import_discard' );
		echo '<input type="hidden" name="token" value="' . esc_attr( $token ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $s['edition_id'] ) . '"><input type="hidden" name="type" value="' . esc_attr( (string) $s['type'] ) . '">';
		submit_button( 'Start over', 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/** @param array<int, array{row: int, messages: string[]}> $problems */
	private function render_problem_table( array $problems ): void {
		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Row</th><th>Problem</th></tr></thead><tbody>';
		foreach ( $problems as $problem ) {
			echo '<tr><td>' . esc_html( $problem['row'] ? (string) $problem['row'] : '—' ) . '</td><td>' . esc_html( implode( ' ', $problem['messages'] ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function handle_stage(): void {
		$type = $this->post( 'type', 'events' );
		$this->require_cap( CsvImportService::capability( $type ) );
		check_admin_referer( 'ssm_import_stage' );

		$edition_id = $this->post_int( 'edition_id' );
		$back       = $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'type' => $type ) );

		$file = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( null === $file || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			Flash::add( 'error', 'The file could not be uploaded. Choose a CSV file (the server allows up to ' . size_format( wp_max_upload_size() ) . ').' );
			$this->redirect( $back );
		}
		$extension = strtolower( pathinfo( sanitize_file_name( (string) $file['name'] ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'csv', 'txt' ), true ) ) {
			Flash::add( 'error', 'Please upload a .csv file.' );
			$this->redirect( $back );
		}
		if ( (int) $file['size'] > self::MAX_FILE_BYTES ) {
			Flash::add( 'error', 'The file is larger than 2 MB. Split it into smaller files.' );
			$this->redirect( $back );
		}

		$content = (string) file_get_contents( (string) $file['tmp_name'] );
		$result  = $this->importer->stage( $edition_id, $type, $content );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			$this->redirect( $back );
		}
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'type' => $type, 'token' => $result->data['token'] ) ) );
	}

	public function handle_commit(): void {
		$token  = $this->token_from( 'POST' );
		$staged = $this->importer->peek( $token );
		$this->require_cap( null === $staged ? Capabilities::ACCESS : CsvImportService::capability( (string) $staged['type'] ) );
		check_admin_referer( 'ssm_import_commit' );

		$result = $this->importer->commit( $token );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			$this->redirect( $this->url( self::PAGE ) );
		}
		$d          = $result->data;
		$edition_id = (int) $d['edition_id'];

		if ( ! $d['done'] ) {
			Flash::add( 'info', sprintf( 'Imported %d of %d rows so far. Click Continue to import the rest.', $d['created'], $d['to_create'] ) );
			$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'type' => $d['type'], 'token' => $token ) ) );
		}

		Flash::add( $d['failed'] ? 'warning' : 'success', sprintf( 'Import finished: %d created, %d skipped, %d failed.', $d['created'], $d['skipped'], count( $d['failed'] ) ) );
		foreach ( array_slice( $d['failed'], 0, 10 ) as $failure ) {
			Flash::add( 'error', 'Row ' . $failure['row'] . ': ' . implode( ' ', $failure['messages'] ) );
		}
		unset( $staged );
		$destination = array( 'events' => 'ssm-events', 'timetable' => 'ssm-timetable', 'participants' => 'ssm-athletes' );
		$this->redirect( $this->url( $destination[ $d['type'] ] ?? 'ssm', array( 'edition_id' => $edition_id ) ) );
	}

	public function handle_discard(): void {
		$this->require_cap( CsvImportService::capability( $this->post( 'type', 'events' ) ) );
		check_admin_referer( 'ssm_import_discard' );

		$this->importer->discard( $this->token_from( 'POST' ) );
		Flash::add( 'info', 'The upload was discarded.' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $this->post_int( 'edition_id' ), 'type' => $this->post( 'type', 'events' ) ) ) );
	}

	public function handle_template(): void {
		$type = $this->get_key( 'type', 'events' );
		$this->require_cap( CsvImportService::capability( $type ) );
		check_admin_referer( 'ssm_import_template' );

		if ( ! isset( CsvImportService::TYPES[ $type ] ) ) {
			wp_die( esc_html( 'Unknown template.' ), '', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sports-meet-' . $type . '-template.csv"' );
		echo CsvImportService::template( $type ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
