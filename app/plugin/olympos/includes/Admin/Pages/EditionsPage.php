<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

final class EditionsPage extends AbstractPage {

	private const PAGE = 'ssm-editions';

	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private EditionService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_edition', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_set_current_edition', array( $this, 'handle_set_current' ) );
		add_action( 'admin_post_ssm_edition_status', array( $this, 'handle_status' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::ACCESS );

		$view = $this->get_key( 'view', 'list' );
		echo '<div class="wrap ssm-wrap">';
		Flash::render();
		if ( in_array( $view, array( 'new', 'edit' ), true ) && current_user_can( Capabilities::MANAGE_EDITIONS ) ) {
			$this->render_form( 'edit' === $view ? $this->get_int( 'id' ) : 0 );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	private function render_list(): void {
		$editions = $this->editions->all();
		$counts   = $this->houses->counts_by_edition();
		$can      = current_user_can( Capabilities::MANAGE_EDITIONS );

		echo '<h1 class="wp-heading-inline">Editions</h1>';
		if ( $can ) {
			echo ' <a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'new' ) ) ) . '" class="page-title-action">Add edition</a>';
		}
		echo '<hr class="wp-header-end">';

		if ( ! $editions ) {
			echo '<p>No editions yet.</p>';
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr><th>Title</th><th>Year</th><th>Status</th><th>Starts</th><th>Houses</th><th>Flags</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $editions as $edition ) {
			$id       = (int) $edition['id'];
			$timezone = (string) $edition['timezone'];
			$flags    = array();
			if ( 1 === (int) $edition['is_current'] ) {
				$flags[] = 'Current';
			}
			if ( (int) $edition['public_visible'] ) {
				$flags[] = 'Public';
			}

			echo '<tr><td><strong>' . esc_html( (string) $edition['title'] ) . '</strong></td>';
			echo '<td>' . esc_html( (string) $edition['edition_year'] ) . '</td>';
			echo '<td>' . esc_html( EditionService::STATUSES[ $edition['status'] ] ?? (string) $edition['status'] ) . '</td>';
			echo '<td>' . esc_html( Time::format_utc( $edition['starts_at'], $timezone ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $counts[ $id ] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( $flags ? implode( ', ', $flags ) : '—' ) . '</td><td class="ssm-actions">';

			if ( $can ) {
				if ( 'archived' !== $edition['status'] ) {
					echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'view' => 'edit', 'id' => $id ) ) ) . '">Edit</a>';
					if ( 1 !== (int) $edition['is_current'] ) {
						$this->action_button( 'ssm_set_current_edition', 'ssm_set_current_edition', array( 'id' => $id ), 'Make current' );
					}
				}
				foreach ( EditionService::allowed_transitions( (string) $edition['status'] ) as $next ) {
					$confirm = 'archived' === $next ? 'Archive this edition? It becomes read-only.' : '';
					$this->action_button( 'ssm_edition_status', 'ssm_edition_status', array( 'id' => $id, 'status' => $next ), 'Mark ' . strtolower( EditionService::STATUSES[ $next ] ), 'button-link', $confirm );
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function render_form( int $id ): void {
		$edition = $id ? $this->editions->find( $id ) : null;
		if ( $id && null === $edition ) {
			echo '<h1>Editions</h1><div class="notice notice-error"><p>That edition does not exist.</p></div>';
			return;
		}
		if ( $edition && 'archived' === $edition['status'] ) {
			echo '<h1>Editions</h1><div class="notice notice-warning"><p>Archived editions are read-only.</p></div>';
			return;
		}

		$values = Flash::pull_input( 'edition' ) ?? $this->values_from_row( $edition );
		$tz     = (string) $values['timezone'];

		echo '<h1>' . esc_html( $edition ? 'Edit edition' : 'Add edition' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form">';
		echo '<input type="hidden" name="action" value="ssm_save_edition">';
		wp_nonce_field( 'ssm_save_edition' );
		echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
		echo '<input type="hidden" name="row_version" value="' . esc_attr( (string) ( $edition['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th><label for="ssm-title">Title</label></th><td><input type="text" id="ssm-title" name="title" class="regular-text" maxlength="190" required value="' . esc_attr( (string) $values['title'] ) . '"><p class="description">For example: Inter-House Sports Meet.</p></td></tr>';
		echo '<tr><th><label for="ssm-year">Year</label></th><td><input type="number" id="ssm-year" name="edition_year" min="2000" max="2100" required value="' . esc_attr( (string) $values['edition_year'] ) . '"></td></tr>';

		echo '<tr><th><label for="ssm-tz">Timezone</label></th><td><select id="ssm-tz" name="timezone">';
		foreach ( timezone_identifiers_list() as $zone ) {
			echo '<option value="' . esc_attr( $zone ) . '"' . selected( $tz, $zone, false ) . '>' . esc_html( $zone ) . '</option>';
		}
		echo '</select><p class="description">The start, end and countdown below are entered in this timezone.</p></td></tr>';

		foreach ( array(
			'starts_at'    => array( 'Start', 'When the Sports Meet begins.' ),
			'ends_at'      => array( 'End', 'Expected end. Leave empty if not known yet.' ),
			'countdown_at' => array( 'Countdown target', 'Leave empty to count down to the start.' ),
		) as $field => $meta ) {
			echo '<tr><th><label for="ssm-' . esc_attr( $field ) . '">' . esc_html( $meta[0] ) . '</label></th><td><input type="datetime-local" id="ssm-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( (string) $values[ $field ] ) . '"><p class="description">' . esc_html( $meta[1] ) . '</p></td></tr>';
		}

		echo '<tr><th>Public visibility</th><td><label><input type="checkbox" name="public_visible" value="1"' . checked( (bool) $values['public_visible'], true, false ) . '> Show this edition on the public Sports Meet pages</label></td></tr>';

		echo '<tr><th><label for="ssm-names">Student names</label></th><td><select id="ssm-names" name="name_display">';
		foreach ( EditionService::NAME_DISPLAY as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( (string) $values['name_display'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">How student names appear publicly. Confirm with the school before using full names.</p></td></tr>';

		echo '<tr><th><label for="ssm-desc">Description</label></th><td><textarea id="ssm-desc" name="description" rows="4" class="large-text">' . esc_textarea( (string) $values['description'] ) . '</textarea></td></tr>';
		echo '</table>';

		submit_button( $edition ? 'Save changes' : 'Create edition' );
		echo '<a href="' . esc_url( $this->url( self::PAGE ) ) . '">Cancel</a></form>';
	}

	/**
	 * @param array<string, mixed>|null $edition
	 * @return array<string, mixed>
	 */
	private function values_from_row( ?array $edition ): array {
		if ( null === $edition ) {
			return array(
				'title'          => '',
				'edition_year'   => (int) gmdate( 'Y' ),
				'timezone'       => Time::is_valid_timezone( wp_timezone_string() ) ? wp_timezone_string() : 'Asia/Colombo',
				'starts_at'      => '',
				'ends_at'        => '',
				'countdown_at'   => '',
				'public_visible' => 0,
				'name_display'   => 'full',
				'description'    => '',
			);
		}
		$tz = (string) $edition['timezone'];
		return array(
			'title'          => $edition['title'],
			'edition_year'   => $edition['edition_year'],
			'timezone'       => $tz,
			'starts_at'      => Time::utc_to_input( $edition['starts_at'], $tz ),
			'ends_at'        => Time::utc_to_input( $edition['ends_at'], $tz ),
			'countdown_at'   => Time::utc_to_input( $edition['countdown_at'], $tz ),
			'public_visible' => (int) $edition['public_visible'],
			'name_display'   => $edition['name_display'],
			'description'    => $edition['description'],
		);
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_EDITIONS );
		check_admin_referer( 'ssm_save_edition' );

		$id    = $this->post_int( 'id' );
		$input = array(
			'title'          => $this->post( 'title' ),
			'edition_year'   => $this->post_int( 'edition_year' ),
			'timezone'       => $this->post( 'timezone' ),
			'starts_at'      => $this->post( 'starts_at' ),
			'ends_at'        => $this->post( 'ends_at' ),
			'countdown_at'   => $this->post( 'countdown_at' ),
			'public_visible' => $this->post_bool( 'public_visible' ) ? 1 : 0,
			'name_display'   => $this->post( 'name_display', 'full' ),
			'description'    => $this->post_textarea( 'description' ),
		);

		$result = $id ? $this->service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->service->create( $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'edition', $input );
			$this->redirect( $this->url( self::PAGE, $id ? array( 'view' => 'edit', 'id' => $id ) : array( 'view' => 'new' ) ) );
		}
		Flash::add( 'success', $id ? 'Edition updated.' : 'Edition created.' );
		$this->redirect( $this->url( self::PAGE ) );
	}

	public function handle_set_current(): void {
		$this->require_cap( Capabilities::MANAGE_EDITIONS );
		check_admin_referer( 'ssm_set_current_edition' );

		$result = $this->service->set_current( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Current edition changed.' : $result->errors );
		$this->redirect( $this->url( self::PAGE ) );
	}

	public function handle_status(): void {
		$this->require_cap( Capabilities::MANAGE_EDITIONS );
		check_admin_referer( 'ssm_edition_status' );

		$result = $this->service->change_status( $this->post_int( 'id' ), $this->post( 'status' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Status updated.' : $result->errors );
		$this->redirect( $this->url( self::PAGE ) );
	}
}
