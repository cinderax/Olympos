<?php
namespace SchoolSportsMeet\Admin\Pages;

use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\AuditRepository;
use SchoolSportsMeet\Support\Time;

defined( 'ABSPATH' ) || exit;

/** Read-only view of the audit history. */
final class AuditPage extends AbstractPage {

	private const PER_PAGE = 50;

	public function __construct( private AuditRepository $audit ) {}

	public function render(): void {
		$this->require_cap( Capabilities::VIEW_AUDIT_LOG );

		$page  = max( 1, $this->get_int( 'paged' ) );
		$total = $this->audit->total();
		$rows  = $this->audit->recent( self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$zone  = wp_timezone_string();

		echo '<div class="wrap ssm-wrap"><h1>Audit History</h1>';
		echo '<p>A permanent record of important changes. Entries cannot be edited or deleted here.</p>';

		if ( ! $rows ) {
			echo '<p>No activity recorded yet.</p></div>';
			return;
		}

		echo '<table class="wp-list-table widefat striped"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row['user_id'] );
			echo '<tr><td>' . esc_html( Time::format_utc( $row['created_at'], $zone ) ) . '</td>';
			echo '<td>' . esc_html( $user ? $user->display_name : 'System' ) . '</td>';
			echo '<td><code>' . esc_html( (string) $row['action'] ) . '</code></td>';
			echo '<td>' . esc_html( $row['object_type'] . ( $row['object_id'] ? ' #' . $row['object_id'] : '' ) ) . '</td><td>';
			if ( $row['old_values'] || $row['new_values'] || $row['note'] ) {
				echo '<details><summary>View</summary>';
				foreach ( array( 'old_values' => 'Before', 'new_values' => 'After', 'note' => 'Note' ) as $field => $label ) {
					if ( $row[ $field ] ) {
						echo '<p><strong>' . esc_html( $label ) . ':</strong> <code class="ssm-json">' . esc_html( (string) $row[ $field ] ) . '</code></p>';
					}
				}
				echo '</details>';
			}
			echo '</td></tr>';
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
		echo '</div>';
	}
}
