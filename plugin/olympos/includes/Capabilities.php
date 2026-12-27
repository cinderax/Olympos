<?php
namespace SchoolSportsMeet;

defined( 'ABSPATH' ) || defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Capability registry and role definitions.
 *
 * The CAPABILITIES are the real permission model: every admin action checks one.
 * ROLES are just convenient bundles of capabilities and can be changed later.
 */
final class Capabilities {

	/** Bump when capabilities or role bundles change; roles are re-synced on the next load. */
	public const VERSION = 3;
	public const OPTION  = 'ssm_caps_version';

	public const ACCESS               = 'ssm_access';
	public const MANAGE_SETTINGS      = 'ssm_manage_settings';
	public const MANAGE_EDITIONS      = 'ssm_manage_editions';
	public const MANAGE_SCORING       = 'ssm_manage_scoring';
	public const MANAGE_HOUSES        = 'ssm_manage_houses';
	public const MANAGE_EVENTS        = 'ssm_manage_events';
	public const VIEW_PARTICIPANTS    = 'ssm_view_participants';
	public const MANAGE_PARTICIPANTS  = 'ssm_manage_participants';
	public const ENTER_RESULTS        = 'ssm_enter_results';
	public const APPROVE_RESULTS      = 'ssm_approve_results';
	public const MANAGE_ANNOUNCEMENTS = 'ssm_manage_announcements';
	public const VIEW_AUDIT_LOG       = 'ssm_view_audit_log';
	public const EXPORT_DATA          = 'ssm_export_data';

	/** @return array<string, string> capability => plain-English description */
	public static function labels(): array {
		return array(
			self::ACCESS               => 'Open the Sports Meet menu and view read-only information',
			self::MANAGE_SETTINGS      => 'Change plugin settings',
			self::MANAGE_EDITIONS      => 'Create and edit Sports Meet editions',
			self::MANAGE_SCORING       => 'Change the scoring rules (points, ties, house limits)',
			self::MANAGE_HOUSES        => 'Create and edit houses',
			self::MANAGE_EVENTS        => 'Manage events, categories and the timetable',
			self::VIEW_PARTICIPANTS    => 'See the athlete list (students\' names)',
			self::MANAGE_PARTICIPANTS  => 'Add and edit athletes and relay teams',
			self::ENTER_RESULTS        => 'Enter results and submit them for approval',
			self::APPROVE_RESULTS      => 'Approve, reject or return submitted results',
			self::MANAGE_ANNOUNCEMENTS => 'Create and publish announcements',
			self::VIEW_AUDIT_LOG       => 'View the audit history',
			self::EXPORT_DATA          => 'Export data',
		);
	}

	/** @return string[] */
	public static function all(): array {
		return array_keys( self::labels() );
	}

	/** @return array<string, array{label: string, caps: string[]}> */
	public static function roles(): array {
		return array(
			'ssm_administrator'        => array(
				'label' => 'Sports Meet Administrator',
				'caps'  => self::all(),
			),
			'ssm_event_manager'        => array(
				'label' => 'Sports Meet Event Manager',
				'caps'  => array( self::ACCESS, self::MANAGE_EVENTS ),
			),
			'ssm_results_manager'      => array(
				'label' => 'Sports Meet Results Manager',
				'caps'  => array( self::ACCESS, self::ENTER_RESULTS, self::VIEW_PARTICIPANTS, self::MANAGE_PARTICIPANTS ),
			),
			'ssm_results_approver'     => array(
				'label' => 'Sports Meet Results Approver',
				'caps'  => array( self::ACCESS, self::APPROVE_RESULTS, self::VIEW_AUDIT_LOG, self::VIEW_PARTICIPANTS ),
			),
			'ssm_announcement_manager' => array(
				'label' => 'Sports Meet Announcement Manager',
				'caps'  => array( self::ACCESS, self::MANAGE_ANNOUNCEMENTS ),
			),
		);
	}

	/** Create or refresh the roles and grant every capability to WordPress administrators. */
	public static function install(): void {
		foreach ( self::roles() as $slug => $definition ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				$role = add_role( $slug, $definition['label'], array( 'read' => true ) );
			}
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$has  = ! empty( $role->capabilities[ $cap ] );
				$want = in_array( $cap, $definition['caps'], true );
				if ( $want && ! $has ) {
					$role->add_cap( $cap );
				} elseif ( ! $want && isset( $role->capabilities[ $cap ] ) ) {
					$role->remove_cap( $cap );
				}
			}
		}

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				if ( empty( $admin->capabilities[ $cap ] ) ) {
					$admin->add_cap( $cap );
				}
			}
		}

		update_option( self::OPTION, self::VERSION, true );
	}

	public static function maybe_sync(): void {
		if ( (int) get_option( self::OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/** Remove our roles and capabilities (only used when the school chooses to delete all data). */
	public static function uninstall(): void {
		foreach ( array_keys( self::roles() + Staff::ROLES ) as $slug ) {
			remove_role( $slug );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all() as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
		delete_option( self::OPTION );
	}
}
