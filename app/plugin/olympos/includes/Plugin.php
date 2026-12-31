<?php
namespace SchoolSportsMeet;

use SchoolSportsMeet\Admin\Admin;
use SchoolSportsMeet\Admin\LoginRedirect;
use SchoolSportsMeet\Admin\PeopleScreen;
use SchoolSportsMeet\Database\Migrator;
use SchoolSportsMeet\PublicPages\Shortcodes;
use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Services\PublicDataService;
use SchoolSportsMeet\Services\StandingsService;

defined( 'ABSPATH' ) || exit;

/**
 * Bootstraps the plugin. Kept deliberately small: no service container,
 * each layer builds what it needs.
 */
final class Plugin {

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_filter(
			'olympos_meet_title',
			static function ( $fallback ) {
				$edition = ( new Repository\EditionRepository() )->current();
				return ! empty( $edition['title'] ) ? (string) $edition['title'] : $fallback;
			}
		);

		( new Migrator() )->maybe_upgrade();
		Capabilities::maybe_sync();
		( new LoginRedirect() )->register();
		( new Staff() )->register();
		( new PublicPages\EntryForm() )->register();
		( new PublicPages\JudgeScreen() )->register();
		( new PublicPages\CountdownEmbed() )->register();
		( new Shortcodes( self::public_data() ) )->register();

		if ( is_admin() ) {
			( new Admin() )->register();
			( new PeopleScreen() )->register();
			( new \SchoolSportsMeet\Admin\EntryRulesScreen() )->register();
			( new \SchoolSportsMeet\Admin\EntryLocksScreen() )->register();
			( new \SchoolSportsMeet\Admin\ChangeRequestsScreen() )->register();
			( new \SchoolSportsMeet\Admin\StartListsScreen() )->register();
			( new \SchoolSportsMeet\Admin\JudgesScreen() )->register();
			( new \SchoolSportsMeet\Admin\ChampionsScreen() )->register();
			( new \SchoolSportsMeet\Admin\AwardsScreen() )->register();
			( new \SchoolSportsMeet\Admin\MeetDeskScreen() )->register();
			( new \SchoolSportsMeet\Admin\QuickStartScreen() )->register();
			( new \SchoolSportsMeet\Admin\MenuOrder() )->register();
		}
	}

	private static function public_data(): PublicDataService {
		$editions   = new EditionRepository();
		$houses     = new HouseRepository();
		$results    = new ResultRepository();
		$scoring    = new ScoringRepository();
		$standings  = new StandingsService( $results, $houses, $editions, $scoring );
		return new PublicDataService(
			$editions,
			$houses,
			$standings,
			$results,
			new ResultSetRepository(),
			new ScheduleRepository(),
			new LookupRepository( 'event_types' ),
			new LookupRepository( 'age_groups' ),
			new LookupRepository( 'divisions' ),
			new AnnouncementRepository()
		);
	}
}
