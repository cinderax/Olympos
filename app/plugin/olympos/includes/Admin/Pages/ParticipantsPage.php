<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Admin\Flash;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Services\ParticipantService;

defined( 'ABSPATH' ) || exit;

/** The athlete list. Student names are personal data: only people who need them can open this screen. */
final class ParticipantsPage extends AbstractPage {

	private const PAGE     = 'ssm-athletes';
	private const PER_PAGE = 50;

	/** @param array<string, LookupRepository> $lookups */
	public function __construct(
		private EditionRepository $editions,
		private HouseRepository $houses,
		private ParticipantRepository $participants,
		private array $lookups,
		private ParticipantService $service
	) {}

	public function register(): void {
		add_action( 'admin_post_ssm_save_participant', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ssm_toggle_participant', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_ssm_delete_participant', array( $this, 'handle_delete' ) );
	}

	public function render(): void {
		$this->require_cap( Capabilities::VIEW_PARTICIPANTS );

		echo '<div class="wrap ssm-wrap"><h1 class="wp-heading-inline">Athletes</h1>';
		[ $edition, $all ] = $this->resolve_edition( $this->editions );
		if ( null === $edition ) {
			echo '<hr class="wp-header-end"><p>Create an edition first.</p></div>';
			return;
		}
		$edition_id = (int) $edition['id'];
		$can        = current_user_can( Capabilities::MANAGE_PARTICIPANTS ) && 'archived' !== $edition['status'];
		if ( $can ) {
			echo ' <a class="page-title-action" href="' . esc_url( $this->url( 'ssm-import', array( 'edition_id' => $edition_id, 'type' => 'participants' ) ) ) . '">Import CSV</a>';
		}
		echo '<hr class="wp-header-end">';
		Flash::render();

		$this->render_edition_picker( self::PAGE, $all, $edition_id );
		if ( 'archived' === $edition['status'] ) {
			echo '<div class="notice notice-info inline"><p>This edition is archived and read-only.</p></div>';
		}
		echo '<p class="description">Students\' names are personal data about children. Only add what is needed (name, house, age group, division and an optional admission number), and never share this list outside the school.</p>';

		$house_names = array();
		foreach ( $this->houses->for_edition( $edition_id ) as $house ) {
			$house_names[ (int) $house['id'] ] = (string) $house['name'];
		}
		$ages      = $this->names( 'age_groups', $edition_id );
		$divisions = $this->names( 'divisions', $edition_id );

		$filters = array(
			'house_id'     => $this->get_int( 'house_id' ),
			'age_group_id' => $this->get_int( 'age_id' ),
			'division_id'  => $this->get_int( 'div_id' ),
			'status'       => $this->get_key( 'status' ),
			'search'       => isset( $_GET['s'] ) && is_scalar( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
		);
		$page                 = max( 1, $this->get_int( 'paged' ) );
		[ $rows, $total ]     = $this->participants->search( $edition_id, $filters, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );

		$by_house = $this->participants->counts_by_house( $edition_id );
		if ( $by_house ) {
			$parts = array();
			foreach ( $house_names as $id => $name ) {
				$parts[] = $name . ': ' . ( $by_house[ $id ] ?? 0 );
			}
			echo '<p><strong>Active athletes by house:</strong> ' . esc_html( implode( ' · ', $parts ) ) . '</p>';
		}

		echo '<form method="get" class="ssm-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '">';
		echo '<select name="house_id"><option value="0">All houses</option>' . $this->options_html( $house_names, $filters['house_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="age_id"><option value="0">All age groups</option>' . $this->options_html( $ages, $filters['age_group_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="div_id"><option value="0">All divisions</option>' . $this->options_html( $divisions, $filters['division_id'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<select name="status"><option value="">Active and inactive</option>' . $this->options_html( array( 'active' => 'Active only', 'inactive' => 'Inactive only' ), $filters['status'] ) . '</select> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<input type="search" name="s" value="' . esc_attr( $filters['search'] ) . '" placeholder="Search name or admission no."> <button class="button">Filter</button></form>';

		if ( ! $rows ) {
			echo '<p>No athletes found.' . ( $can ? ' Add them below or import a CSV.' : '' ) . '</p>';
		} else {
			echo '<p>' . esc_html( (string) $total ) . ' athlete(s).</p>';
			echo '<table class="wp-list-table widefat striped"><thead><tr><th>Name</th><th>House</th><th>Age group</th><th>Division</th><th>Admission no.</th><th>Status</th>' . ( $can ? '<th>Actions</th>' : '' ) . '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				echo '<tr><td><strong>' . esc_html( (string) $row['display_name'] ) . '</strong></td>';
				echo '<td>' . esc_html( $house_names[ (int) $row['house_id'] ] ?? '—' ) . '</td>';
				echo '<td>' . esc_html( $ages[ (int) $row['age_group_id'] ] ?? '—' ) . '</td><td>' . esc_html( $divisions[ (int) $row['division_id'] ] ?? '—' ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['school_ref'] ?: '—' ) ) . '</td><td>' . esc_html( (int) $row['is_active'] ? 'Active' : 'Inactive' ) . '</td>';
				if ( $can ) {
					echo '<td class="ssm-actions"><a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id, 'athlete_id' => $id ) ) ) . '#ssm-athlete-form">Edit</a>';
					$this->action_button( 'ssm_toggle_participant', 'ssm_toggle_participant', array( 'id' => $id, 'active' => (int) $row['is_active'] ? 0 : 1, '_return' => $this->current_url() ), (int) $row['is_active'] ? 'Deactivate' : 'Activate' );
					$this->action_button( 'ssm_delete_participant', 'ssm_delete_participant', array( 'id' => $id, '_return' => $this->current_url() ), 'Delete', 'button-link button-link-delete', 'Permanently delete this athlete?' );
					echo '</td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
			$links = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => (int) ceil( $total / self::PER_PAGE ),
				)
			);
			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
		}

		if ( $can ) {
			$athlete = $this->get_int( 'athlete_id' ) ? $this->participants->find( $this->get_int( 'athlete_id' ) ) : null;
			if ( null !== $athlete && (int) $athlete['edition_id'] !== $edition_id ) {
				$athlete = null;
			}
			$this->render_form( $edition_id, $athlete, $house_names, $ages, $divisions );
		}
		echo '</div>';
	}

	/** @return array<int, string> */
	private function names( string $kind, int $edition_id ): array {
		$out = array();
		foreach ( $this->lookups[ $kind ]->for_edition( $edition_id ) as $row ) {
			$out[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}

	/**
	 * @param array<string, mixed>|null $athlete
	 * @param array<int, string>        $house_names
	 * @param array<int, string>        $ages
	 * @param array<int, string>        $divisions
	 */
	private function render_form( int $edition_id, ?array $athlete, array $house_names, array $ages, array $divisions ): void {
		$values = Flash::pull_input( 'participant' ) ?? array(
			'display_name' => $athlete['display_name'] ?? '',
			'house_id'     => $athlete['house_id'] ?? '',
			'age_group_id' => $athlete['age_group_id'] ?? 0,
			'division_id'  => $athlete['division_id'] ?? 0,
			'school_ref'   => $athlete['school_ref'] ?? '',
		);
		$active_houses = array();
		foreach ( $this->houses->for_edition( $edition_id, false ) as $house ) {
			$active_houses[ (int) $house['id'] ] = (string) $house['name'];
		}
		if ( $athlete && ! isset( $active_houses[ (int) $athlete['house_id'] ] ) && isset( $house_names[ (int) $athlete['house_id'] ] ) ) {
			$active_houses[ (int) $athlete['house_id'] ] = $house_names[ (int) $athlete['house_id'] ];
		}

		echo '<div class="ssm-card" id="ssm-athlete-form"><h2>' . esc_html( $athlete ? 'Edit athlete' : 'Add athlete' ) . '</h2>';
		if ( ! $active_houses ) {
			echo '<p>Add houses first.</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ssm-form"><input type="hidden" name="action" value="ssm_save_participant">';
		wp_nonce_field( 'ssm_save_participant' );
		echo '<input type="hidden" name="edition_id" value="' . esc_attr( (string) $edition_id ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) ( $athlete['id'] ?? 0 ) ) . '"><input type="hidden" name="row_version" value="' . esc_attr( (string) ( $athlete['row_version'] ?? 0 ) ) . '">';
		echo '<table class="form-table" role="presentation">';
		$this->row_text( 'display_name', 'Name', (string) $values['display_name'], 'required maxlength="120" autocomplete="off"', 'As it should appear in results.' );
		$this->row_select( 'house_id', 'House', array( '' => '— choose —' ) + $active_houses, (string) $values['house_id'] );
		$this->row_select( 'age_group_id', 'Age group', array( 0 => '— none —' ) + $ages, (string) $values['age_group_id'] );
		$this->row_select( 'division_id', 'Division', array( 0 => '— none —' ) + $divisions, (string) $values['division_id'] );
		$this->row_text( 'school_ref', 'Admission number', (string) $values['school_ref'], 'maxlength="40" autocomplete="off"', 'Optional and private: never shown publicly. Helps tell apart students with the same name.' );
		echo '</table>';
		submit_button( $athlete ? 'Save athlete' : 'Add athlete' );
		if ( $athlete ) {
			echo '<a href="' . esc_url( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) ) . '">Cancel</a>';
		}
		echo '</form></div>';
	}

	public function handle_save(): void {
		$this->require_cap( Capabilities::MANAGE_PARTICIPANTS );
		check_admin_referer( 'ssm_save_participant' );

		$edition_id = $this->post_int( 'edition_id' );
		$id         = $this->post_int( 'id' );
		$input      = array(
			'display_name' => $this->post( 'display_name' ),
			'house_id'     => $this->post_int( 'house_id' ),
			'age_group_id' => $this->post_int( 'age_group_id' ),
			'division_id'  => $this->post_int( 'division_id' ),
			'school_ref'   => $this->post( 'school_ref' ),
		);
		$result = $id ? $this->service->update( $id, $input, $this->post_int( 'row_version' ) ) : $this->service->create( $edition_id, $input );
		if ( ! $result->ok ) {
			Flash::add( 'error', $result->errors );
			Flash::store_input( 'participant', $input );
			$this->redirect( $this->url( self::PAGE, array_filter( array( 'edition_id' => $edition_id, 'athlete_id' => $id ) ) ) . '#ssm-athlete-form' );
		}
		Flash::add( 'success', $id ? 'Athlete updated.' : 'Athlete added.' );
		$this->redirect( $this->url( self::PAGE, array( 'edition_id' => $edition_id ) ) );
	}

	public function handle_toggle(): void {
		$this->require_cap( Capabilities::MANAGE_PARTICIPANTS );
		check_admin_referer( 'ssm_toggle_participant' );

		$result = $this->service->set_active( $this->post_int( 'id' ), (bool) $this->post_int( 'active' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Athlete updated.' : $result->errors );
		$this->return_to( $this->url( self::PAGE ) );
	}

	public function handle_delete(): void {
		$this->require_cap( Capabilities::MANAGE_PARTICIPANTS );
		check_admin_referer( 'ssm_delete_participant' );

		$result = $this->service->delete( $this->post_int( 'id' ) );
		Flash::add( $result->ok ? 'success' : 'error', $result->ok ? 'Athlete deleted.' : $result->errors );
		$this->return_to( $this->url( self::PAGE ) );
	}
}
