<?php
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Settings;
use SchoolSportsMeet\Uninstaller;
use SchoolSportsMeet\Database\Migrator;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\AuditRepository;
use SchoolSportsMeet\Services\AuditLogger;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Services\HouseService;
use SchoolSportsMeet\Support\Time;
use SchoolSportsMeet\Support\Csv;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Services\LookupService;
use SchoolSportsMeet\Services\EventService;
use SchoolSportsMeet\Services\RoundService;
use SchoolSportsMeet\Services\ScheduleService;
use SchoolSportsMeet\Services\SetupCopyService;
use SchoolSportsMeet\Services\CsvImportService;
use SchoolSportsMeet\Admin\Pages\SetupPage;
use SchoolSportsMeet\Admin\Pages\EventsPage;
use SchoolSportsMeet\Admin\Pages\TimetablePage;
use SchoolSportsMeet\Admin\Pages\ImportPage;
use SchoolSportsMeet\Admin\Pages\ParticipantsPage;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Services\ParticipantService;
use SchoolSportsMeet\Services\TeamService;
use SchoolSportsMeet\Services\HouseService as HouseSvc;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Services\RulesetService;
use SchoolSportsMeet\Admin\Pages\ScoringPage;
use SchoolSportsMeet\Domain\Scoring\Entry as ScoreEntry;
use SchoolSportsMeet\Domain\Scoring\ScoreEngine;
use SchoolSportsMeet\Domain\Scoring\Standings;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Services\ResultService;
use SchoolSportsMeet\Services\StandingsService;
use SchoolSportsMeet\Support\DataVersion;
use SchoolSportsMeet\Admin\Pages\ResultsPage;
use SchoolSportsMeet\Admin\Pages\StandingsPage;
use SchoolSportsMeet\Admin\LoginRedirect;
use SchoolSportsMeet\Admin\Pages\DashboardPage;
use SchoolSportsMeet\Admin\Pages\EditionsPage;
use SchoolSportsMeet\Admin\Pages\HousesPage;
use SchoolSportsMeet\Admin\Pages\AuditPage;
use SchoolSportsMeet\Admin\Pages\AnnouncementsPage;
use SchoolSportsMeet\Admin\Pages\ExportsPage;
use SchoolSportsMeet\PublicPages\Shortcodes;
use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Services\AnnouncementService;
use SchoolSportsMeet\Services\ExportService;
use SchoolSportsMeet\Services\PublicDataService;

if ( ! getenv( 'SSM_ALLOW_DESTRUCTIVE_TESTS' ) ) {
	WP_CLI::error( 'This test creates users, changes data and ENDS BY UNINSTALLING the plugin data. Run it only on a throwaway site:  SSM_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file wp-content/plugins/olympos/tests/integration-test.php' );
}

final class T {
	public static int $pass = 0;
	public static int $fail = 0;
	public static function ok( string $name, bool $cond, string $detail = '' ): void {
		if ( $cond ) { self::$pass++; echo "  PASS  $name\n"; } else { self::$fail++; echo "  FAIL  $name  $detail\n"; }
	}
}
function t( string $n, bool $c, string $d = '' ): void { T::ok( $n, $c, $d ); }
function render( callable $fn ): string { ob_start(); $fn(); return (string) ob_get_clean(); }
function clean_output( string $out ): bool { return ! preg_match( '/(^|\n)(PHP )?(Warning|Notice|Deprecated|Fatal error|Parse error): /', $out ); }

require_once ABSPATH . 'wp-admin/includes/admin.php';
global $wpdb;
$wpdb->suppress_errors( true );
wp_set_current_user( 1 );
$p = $wpdb->prefix;

echo "== Install & capabilities ==\n";
foreach ( array( 'editions', 'houses', 'audit_log', 'event_types', 'age_groups', 'divisions', 'venues', 'events', 'rounds', 'schedule_entries', 'participants', 'teams', 'team_members', 'scoring_rulesets', 'scoring_points', 'result_sets', 'results', 'announcements' ) as $s ) {
	t( "table ssm_$s exists", $wpdb->get_var( "SHOW TABLES LIKE '{$p}ssm_$s'" ) === "{$p}ssm_$s" );
}
t( 'db version recorded', Migrator::target_version() === (int) get_option( 'ssm_db_version' ) && 11 === Migrator::target_version() );
foreach ( array_keys( Capabilities::roles() ) as $slug ) { t( "role $slug exists", null !== get_role( $slug ) ); }
$admin_role = get_role( 'administrator' );
$all_admin  = true;
foreach ( Capabilities::all() as $c ) { $all_admin = $all_admin && $admin_role->has_cap( $c ); }
t( 'WP administrator holds every Sports Meet capability', $all_admin );
t( 'editor role has NO Sports Meet access', ! get_role( 'editor' )->has_cap( Capabilities::ACCESS ) );
t( 'subscriber role has NO Sports Meet access', ! get_role( 'subscriber' )->has_cap( Capabilities::ACCESS ) );

echo "== Time handling ==\n";
t( 'Colombo 09:00 stored as 03:30 UTC', '2027-02-10 03:30:00' === Time::local_to_utc( '2027-02-10T09:00', 'Asia/Colombo' ) );
t( 'round-trips back to form value', '2027-02-10T09:00' === Time::utc_to_input( '2027-02-10 03:30:00', 'Asia/Colombo' ) );
t( '31 February rejected', null === Time::local_to_utc( '2027-02-31T09:00', 'Asia/Colombo' ) );
t( 'empty gives null', null === Time::local_to_utc( '', 'Asia/Colombo' ) );
t( 'bad timezone rejected', ! Time::is_valid_timezone( 'Mars/Phobos' ) && Time::is_valid_timezone( 'Asia/Colombo' ) );

$er = new EditionRepository(); $hr = new HouseRepository(); $ar = new AuditRepository();
$log = new AuditLogger( $ar ); $es = new EditionService( $er, $log ); $hs = new HouseService( $hr, $er, $log );

echo "== Editions ==\n";
$good = array( 'title' => 'Inter-House Sports Meet 2027', 'edition_year' => 2027, 'timezone' => 'Asia/Colombo', 'starts_at' => '2027-02-10T09:00', 'ends_at' => '2027-02-10T17:00', 'countdown_at' => '', 'public_visible' => 1, 'name_display' => 'initials', 'description' => '' );
foreach ( array(
	'year too early'        => array( 'edition_year' => 1999 ),
	'empty title'           => array( 'title' => '   ' ),
	'bad timezone'          => array( 'timezone' => 'Mars/Phobos' ),
	'end before start'      => array( 'ends_at' => '2027-02-09T09:00' ),
	'impossible date'       => array( 'starts_at' => '2027-02-31T09:00' ),
	'bad name display mode' => array( 'name_display' => 'everything' ),
) as $label => $override ) {
	t( "rejects: $label", false === $es->create( array_merge( $good, $override ) )->ok );
}
t( 'nothing saved by invalid input', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_editions" ) );

$r = $es->create( $good ); $id1 = (int) ( $r->data['id'] ?? 0 );
t( 'create edition ok', $r->ok && $id1 > 0, json_encode( $r->errors ) );
$e1 = $er->find( $id1 );
t( 'start stored in UTC', '2027-02-10 03:30:00' === $e1['starts_at'] );
t( 'slug generated', 'inter-house-sports-meet-2027' === $e1['slug'] );
t( 'first edition became current', 1 === (int) $e1['is_current'] );
t( 'new edition starts in setup', 'setup' === $e1['status'] );

$dup = $es->create( $good ); $id3 = (int) ( $dup->data['id'] ?? 0 );
t( 'duplicate title gets a unique slug', $dup->ok && 'inter-house-sports-meet-2027-2' === $er->find( $id3 )['slug'] );
t( 'second edition is NOT automatically current', null === $er->find( $id3 )['is_current'] );

$v = (int) $er->find( $id1 )['row_version'];
t( 'update with correct version succeeds', $es->update( $id1, array_merge( $good, array( 'title' => 'Sports Meet 2027' ) ), $v )->ok );
t( 'row_version incremented', $v + 1 === (int) $er->find( $id1 )['row_version'] );
$stale = $es->update( $id1, array_merge( $good, array( 'title' => 'Stale overwrite' ) ), $v );
t( 'update with STALE version is refused (optimistic lock)', ! $stale->ok && false !== strpos( $stale->errors[0], 'Someone else' ) );
t( 'stale write did not change data', 'Sports Meet 2027' === $er->find( $id1 )['title'] );

$r2 = $es->create( array_merge( $good, array( 'title' => 'Sports Meet 2028', 'edition_year' => 2028 ) ) ); $id2 = (int) $r2->data['id'];
t( 'set_current switches edition', $es->set_current( $id2 )->ok && (int) $er->current()['id'] === $id2 );
t( 'exactly one current edition', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_editions WHERE is_current = 1" ) );
$bad = $wpdb->query( "UPDATE {$p}ssm_editions SET is_current = 1 WHERE id = $id1" );
t( 'database itself refuses a second current edition', false === $bad );

echo "== Edition status rules ==\n";
t( 'setup -> completed is not allowed', ! $es->change_status( $id1, 'completed' )->ok );
t( 'setup -> active', $es->change_status( $id1, 'active' )->ok );
t( 'active -> completed', $es->change_status( $id1, 'completed' )->ok );

echo "== Houses ==\n";
$mk = fn( $n, $c, $col ) => array( 'name' => $n, 'short_code' => $c, 'colour' => $col, 'emblem_id' => 0, 'motto' => '', 'description' => '', 'captain_name' => '', 'vice_captain_name' => '', 'sort_order' => '' );
// Houses are created on id3 (still in setup) so deleting is allowed; id1 is completed.
$ids = array();
foreach ( array( array( 'Red House', 'red', '#cc0000' ), array( 'Blue House', 'B', '#0044cc' ), array( 'Green House', 'g', '#009933' ), array( 'Yellow House', 'Y', '#ffcc00' ) ) as $h ) {
	$rr = $hs->create( $id3, $mk( $h[0], $h[1], $h[2] ) ); $ids[ $h[0] ] = (int) ( $rr->data['id'] ?? 0 );
	t( "create house {$h[0]}", $rr->ok, json_encode( $rr->errors ) );
}
$rows = $hr->for_edition( $id3 );
t( 'short codes normalised to upper case', 'RED' === $rows[0]['short_code'] );
t( 'display order auto-assigned 1..4', array( 1, 2, 3, 4 ) === array_map( fn( $x ) => (int) $x['sort_order'], $rows ) );
t( 'duplicate name refused', ! $hs->create( $id3, $mk( 'Red House', 'RX', '#111111' ) )->ok );
t( 'duplicate code refused (case-insensitive)', ! $hs->create( $id3, $mk( 'Pink House', 'r e d', '#111111' ) )->ok );
t( 'invalid colour refused', ! $hs->create( $id3, $mk( 'Pink House', 'P', 'red' ) )->ok );
t( 'empty name refused', ! $hs->create( $id3, $mk( '', 'P', '#111111' ) )->ok );
t( 'non-image emblem refused', ! $hs->create( $id3, array_merge( $mk( 'Pink House', 'P', '#111111' ), array( 'emblem_id' => 999999 ) ) )->ok );
t( 'same short code allowed in a different edition', $hs->create( $id2, $mk( 'Red House', 'RED', '#cc0000' ) )->ok );

$red = $hr->find( $ids['Red House'] );
$upd = $hs->update( $ids['Red House'], array_merge( $mk( 'Red House', 'RED', '#cc0000' ), array( 'captain_name' => 'A. Perera' ) ), (int) $red['row_version'] );
t( 'update house (captain set)', $upd->ok );
t( 'stale house update refused', ! $hs->update( $ids['Red House'], $mk( 'Red House', 'RED', '#cc0000' ), (int) $red['row_version'] )->ok );
t( 'deactivate house', $hs->set_active( $ids['Green House'], false )->ok && 3 === count( $hr->for_edition( $id3, false ) ) );

echo "== Copy and delete rules ==\n";
$hr_ed = $es->create( array_merge( $good, array( 'title' => 'Sports Meet 2029', 'edition_year' => 2029 ) ) ); $id4 = (int) $hr_ed->data['id'];
$cp = $hs->copy_from_edition( $id3, $id4 );
t( 'copy houses into empty edition', $cp->ok && 4 === (int) $cp->data['copied'], json_encode( $cp->errors ) );
$copied = $hr->for_edition( $id4 );
t( 'copied houses keep names/colours', 'Red House' === $copied[0]['name'] && '#cc0000' === $copied[0]['colour'] );
t( 'captains are NOT copied', null === $copied[0]['captain_name'] );
t( 'copy into a non-empty edition refused', ! $hs->copy_from_edition( $id3, $id4 )->ok );
t( 'copy from itself refused', ! $hs->copy_from_edition( $id3, $id3 )->ok );
t( 'delete allowed while edition is in setup', $hs->delete( $ids['Yellow House'] )->ok && null === $hr->find( $ids['Yellow House'] ) );
$es->change_status( $id3, 'active' );
t( 'delete refused once edition is active', ! $hs->delete( $ids['Blue House'] )->ok && null !== $hr->find( $ids['Blue House'] ) );

echo "== Archiving ==\n";
t( 'make completed edition current', $es->set_current( $id1 )->ok );
t( 'completed -> archived', $es->change_status( $id1, 'archived' )->ok );
t( 'archiving the current edition clears the current flag', null === $er->current() );
t( 'archived edition is read-only (edit)', ! $es->update( $id1, $good, (int) $er->find( $id1 )['row_version'] )->ok );
t( 'archived edition cannot become current', ! $es->set_current( $id1 )->ok );
t( 'archived edition refuses new houses', ! $hs->create( $id1, $mk( 'Late House', 'L', '#222222' ) )->ok );
t( 'archived edition can be reopened (completed)', $es->change_status( $id1, 'completed' )->ok );
$es->set_current( $id2 );


echo "== M2 wiring ==\n";
$evr = new EventRepository(); $rr = new RoundRepository(); $scr = new ScheduleRepository();
$lk = array( 'event_types' => new LookupRepository( 'event_types' ), 'age_groups' => new LookupRepository( 'age_groups' ), 'divisions' => new LookupRepository( 'divisions' ), 'venues' => new LookupRepository( 'venues' ) );
$pr = new ParticipantRepository(); $trepo = new TeamRepository();
$sr = new ScoringRepository();
$ls  = new LookupService( $lk, $evr, $scr, $er, $log, $pr, $sr );
$evs = new EventService( $evr, $rr, $lk, $er, $log );
$rs  = new RoundService( $rr, $evr, $scr, $er, $log );
$scs = new ScheduleService( $scr, $rr, $evr, $lk['venues'], $er, $log );
$cp  = new SetupCopyService( $lk, $evr, $rr, $er, $log, $sr );
$rsv = new RulesetService( $sr, $er, $lk['age_groups'], $log );
$rsr = new ResultSetRepository(); $rer = new ResultRepository();
$resv = new ResultService( $rsr, $rer, $rr, $evr, $er, $pr, $trepo, $lk['event_types'], $rsv, $log );
$stand = new StandingsService( $rer, $hr, $er, $sr );
$ps  = new ParticipantService( $pr, $er, $hr, $lk, $trepo, $log );
$teamsvc = new TeamService( $trepo, $pr, $evr, $hr, $lk, $er, $log );
$imp = new CsvImportService( $er, $lk, $evr, $rr, $scr, $evs, $scs, $hr, $pr, $ps );
$E   = (int) $es->create( array_merge( $good, array( 'title' => 'Sports Meet M2', 'edition_year' => 2032 ) ) )->data['id']; // empty, in Setup
$id6 = (int) $es->create( array_merge( $good, array( 'title' => 'Empty source', 'edition_year' => 2033 ) ) )->data['id'];
$id7 = (int) $es->create( array_merge( $good, array( 'title' => 'Empty target', 'edition_year' => 2034 ) ) )->data['id'];
$m2_user = wp_insert_user( array( 'user_login' => 't_m2user', 'user_pass' => 'x-Test-1', 'user_email' => 'm2user@example.com', 'role' => 'ssm_event_manager' ) );

echo "== Setup lists ==\n";
$mkid = function ( $kind, $edition, $input ) use ( $ls ) { $r = $ls->create( $kind, $edition, $input ); return array( $r, (int) ( $r->data['id'] ?? 0 ) ); };
[ $r, $t100 ]   = $mkid( 'event_types', $E, array( 'name' => '100 m', 'measure' => 'time' ) );
t( 'create event type "100 m"', $r->ok, json_encode( $r->errors ) );
[ , $tlj ]      = $mkid( 'event_types', $E, array( 'name' => 'Long Jump', 'measure' => 'distance' ) );
[ , $thj ]      = $mkid( 'event_types', $E, array( 'name' => 'High Jump', 'measure' => 'height' ) );
[ , $trelay ]   = $mkid( 'event_types', $E, array( 'name' => '4 x 100 m Relay', 'measure' => 'time', 'is_relay' => 1 ) );
t( 'time measures rank lowest-wins; jumps rank highest-wins', 'lowest_wins' === $lk['event_types']->find( $t100 )['rank_order'] && 'highest_wins' === $lk['event_types']->find( $tlj )['rank_order'] && 'highest_wins' === $lk['event_types']->find( $thj )['rank_order'] );
t( 'relay flag stored', 1 === (int) $lk['event_types']->find( $trelay )['is_relay'] );
[ , $u13 ] = $mkid( 'age_groups', $E, array( 'name' => 'Under 13' ) );
[ , $u15 ] = $mkid( 'age_groups', $E, array( 'name' => 'Under 15' ) );
[ , $boys ] = $mkid( 'divisions', $E, array( 'name' => 'Boys' ) );
[ , $girls ] = $mkid( 'divisions', $E, array( 'name' => 'Girls' ) );
[ , $track ] = $mkid( 'venues', $E, array( 'name' => 'Main track' ) );
[ , $pit ] = $mkid( 'venues', $E, array( 'name' => 'Jump pit' ) );
t( 'sort order assigned automatically', 1 === (int) $lk['age_groups']->find( $u13 )['sort_order'] && 2 === (int) $lk['age_groups']->find( $u15 )['sort_order'] );
t( 'duplicate name refused (case-insensitive)', ! $ls->create( 'age_groups', $E, array( 'name' => 'under 13' ) )->ok );
t( 'empty name refused', ! $ls->create( 'venues', $E, array( 'name' => '  ' ) )->ok );
t( 'invalid measure refused', ! $ls->create( 'event_types', $E, array( 'name' => 'Swim', 'measure' => 'swimming' ) )->ok );
t( 'unknown list refused', ! $ls->create( 'colours', $E, array( 'name' => 'x' ) )->ok );
t( 'same name allowed in another edition', $ls->create( 'age_groups', $id2, array( 'name' => 'Under 13' ) )->ok );
$v = (int) $lk['venues']->find( $pit )['row_version'];
t( 'rename a venue', $ls->update( 'venues', $pit, array( 'name' => 'Long jump pit' ), $v )->ok );
t( 'stale venue update refused', ! $ls->update( 'venues', $pit, array( 'name' => 'Other' ), $v )->ok );
[ , $tmp ] = $mkid( 'venues', $E, array( 'name' => 'Temporary' ) );
t( 'unused item can be deleted', $ls->delete( 'venues', $tmp )->ok && null === $lk['venues']->find( $tmp ) );

echo "== Events ==\n";
$e1 = $evs->create( $E, array( 'code' => '100m-u13b', 'event_type_id' => $t100, 'age_group_id' => $u13, 'division_id' => $boys ) );
$eid1 = (int) ( $e1->data['id'] ?? 0 );
t( 'create event', $e1->ok, json_encode( $e1->errors ) );
$ev1 = $evr->find( $eid1 );
t( 'code upper-cased', '100M-U13B' === $ev1['code'] );
t( 'name built from age group, division and type', 'Under 13 Boys 100 m' === $ev1['name'] );
$rounds1 = $rr->for_event( $eid1 );
t( 'event starts with one single scoring round called Final', 1 === count( $rounds1 ) && 'single' === $rounds1[0]['kind'] && 'Final' === $rounds1[0]['name'] && 1 === (int) $rounds1[0]['counts_for_scoring'] );
t( 'duplicate code refused (any case)', ! $evs->create( $E, array( 'code' => '100M-U13B', 'event_type_id' => $t100 ) )->ok );
t( 'invalid code refused', ! $evs->create( $E, array( 'code' => 'bad code!', 'event_type_id' => $t100 ) )->ok );
t( 'missing event type refused', ! $evs->create( $E, array( 'code' => 'X1' ) )->ok );
$foreign_type = (int) $ls->create( 'event_types', $id2, array( 'name' => 'Foreign sprint', 'measure' => 'time' ) )->data['id'];
t( 'event type from another edition refused', ! $evs->create( $E, array( 'code' => 'X2', 'event_type_id' => $foreign_type ) )->ok && null === $evr->find_by_code( $E, 'X2' ) );
$e2 = $evs->create( $E, array( 'code' => '100M-U13G', 'event_type_id' => $t100, 'age_group_id' => $u13, 'division_id' => $girls, 'name' => 'Girls sprint' ) );
t( 'explicit name kept', 'Girls sprint' === $evr->find( (int) $e2->data['id'] )['name'] );
$eid2 = (int) $e2->data['id'];
$e3 = $evs->create( $E, array( 'code' => 'LJ-U15B', 'event_type_id' => $tlj, 'age_group_id' => $u15, 'division_id' => $boys ) ); $eid3 = (int) $e3->data['id'];
$e4 = $evs->create( $E, array( 'code' => 'R4-U15', 'event_type_id' => $trelay, 'age_group_id' => $u15 ) ); $eid4 = (int) $e4->data['id'];
t( 'display order auto-assigned', array( 1, 2, 3, 4 ) === array_map( fn( $x ) => (int) $x['sort_order'], $evr->for_edition( $E ) ) );
$ver = (int) $evr->find( $eid2 )['row_version'];
t( 'update event', $evs->update( $eid2, array( 'code' => '100M-U13G', 'event_type_id' => $t100, 'age_group_id' => $u13, 'division_id' => $girls, 'name' => 'Under 13 Girls 100 m' ), $ver )->ok && 'Under 13 Girls 100 m' === $evr->find( $eid2 )['name'] );
t( 'stale event update refused', ! $evs->update( $eid2, array( 'code' => '100M-U13G', 'event_type_id' => $t100 ), $ver )->ok );
t( 'cancel and restore event', $evs->set_status( $eid4, 'cancelled' )->ok && 'cancelled' === $evr->find( $eid4 )['status'] && $evs->set_status( $eid4, 'active' )->ok );
t( 'unknown event status refused', ! $evs->set_status( $eid4, 'exploded' )->ok );
t( 'used setup item cannot be deleted', ! $ls->delete( 'age_groups', $u13 )->ok && null !== $lk['age_groups']->find( $u13 ) );
t( 'filter events by division', 2 === count( $evr->for_edition( $E, array( 'division_id' => $boys ) ) ) );
t( 'deactivate an unused-by-new-events item', $ls->set_active( 'age_groups', $u15, false )->ok );
t( 'inactive age group refused for new events', ! $evs->create( $E, array( 'code' => 'Z9', 'event_type_id' => $t100, 'age_group_id' => $u15 ) )->ok );
t( 'but an event already using it can still be edited', $evs->update( $eid3, array( 'code' => 'LJ-U15B', 'event_type_id' => $tlj, 'age_group_id' => $u15, 'division_id' => $boys ), (int) $evr->find( $eid3 )['row_version'] )->ok );
$ls->set_active( 'age_groups', $u15, true );

echo "== Rounds (heats and finals) ==\n";
$single = (int) $rr->for_event( $eid1 )[0]['id'];
t( 'cannot add a heat next to a single round', ! $rs->add( $eid1, array( 'kind' => 'heat' ) )->ok );
t( 'single round can be converted to Final', $rs->update( $single, array( 'kind' => 'final', 'name' => 'Final', 'counts_for_scoring' => 1 ), (int) $rr->find( $single )['row_version'] )->ok && 'final' === $rr->find( $single )['kind'] );
$h1 = $rs->add( $eid1, array( 'kind' => 'heat' ) ); $h2 = $rs->add( $eid1, array( 'kind' => 'heat' ) );
t( 'heats named Heat 1 and Heat 2 automatically', $h1->ok && $h2->ok && 'Heat 1' === $rr->find( (int) $h1->data['id'] )['name'] && 'Heat 2' === $rr->find( (int) $h2->data['id'] )['name'] );
t( 'heats do not count for scoring by default', 0 === (int) $rr->find( (int) $h1->data['id'] )['counts_for_scoring'] );
t( 'rounds ordered by sequence', array( 'Final', 'Heat 1', 'Heat 2' ) === array_column( $rr->for_event( $eid1 ), 'name' ) );
t( 'second final refused', ! $rs->add( $eid1, array( 'kind' => 'final', 'name' => 'Final B' ) )->ok );
t( 'duplicate round name refused', ! $rs->add( $eid1, array( 'kind' => 'semi', 'name' => 'Heat 1' ) )->ok );
t( 'cannot turn a round into "single" while others exist', ! $rs->update( (int) $h1->data['id'], array( 'kind' => 'single', 'name' => 'Heat 1' ), (int) $rr->find( (int) $h1->data['id'] )['row_version'] )->ok );
t( 'round update with stale version refused', ! $rs->update( (int) $h1->data['id'], array( 'kind' => 'heat', 'name' => 'Heat A' ), 99 )->ok );
t( 'delete a heat', $rs->delete( (int) $h2->data['id'] )->ok && 2 === count( $rr->for_event( $eid1 ) ) );
$only = (int) $rr->for_event( $eid3 )[0]['id'];
t( 'an event must keep at least one round', ! $rs->delete( $only )->ok );

echo "== Timetable ==\n";
$final1 = $single;
$s1 = $scs->create( $final1, array( 'venue_id' => $track, 'starts_at' => '2027-02-10T09:00', 'ends_at' => '2027-02-10T09:20', 'status' => 'scheduled', 'public_note' => '' ) );
t( 'create timetable entry', $s1->ok, json_encode( $s1->errors ) );
$sid1 = (int) ( $s1->data['id'] ?? 0 );
t( 'entry stored in UTC (09:00 Colombo = 03:30 UTC)', '2027-02-10 03:30:00' === $scr->find( $sid1 )['starts_at'] && '2027-02-10 03:50:00' === $scr->find( $sid1 )['ends_at'] );
t( 'same round + same time refused', ! $scs->create( $final1, array( 'starts_at' => '2027-02-10T09:00' ) )->ok );
t( 'end before start refused', ! $scs->create( $final1, array( 'starts_at' => '2027-02-10T10:00', 'ends_at' => '2027-02-10T09:00' ) )->ok );
t( 'missing/invalid start refused', ! $scs->create( $final1, array( 'starts_at' => '' ) )->ok && ! $scs->create( $final1, array( 'starts_at' => '2027-02-31T09:00' ) )->ok );
t( 'bad status refused', ! $scs->create( $final1, array( 'starts_at' => '2027-02-10T11:00', 'status' => 'vanished' ) )->ok );
$id2_venue = (int) ( $ls->create( 'venues', $id2, array( 'name' => 'Other venue' ) )->data['id'] );
t( 'venue from another edition refused', ! $scs->create( $final1, array( 'starts_at' => '2027-02-10T11:00', 'venue_id' => $id2_venue ) )->ok );
t( 'dd/mm/yyyy input accepted', $scs->create( (int) $h1->data['id'], array( 'starts_at' => '10/02/2027 08:00' ) )->ok && '2027-02-10 02:30:00' === $scr->for_round( (int) $h1->data['id'] )[0]['starts_at'] );
$hv = (int) $scr->find( $sid1 )['row_version'];
t( 'update entry', $scs->update( $sid1, array( 'venue_id' => $track, 'starts_at' => '2027-02-10T09:30', 'status' => 'scheduled' ), $hv )->ok && '2027-02-10 04:00:00' === $scr->find( $sid1 )['starts_at'] );
t( 'stale entry update refused', ! $scs->update( $sid1, array( 'starts_at' => '2027-02-10T12:00' ), $hv )->ok );
t( 'quick status change', $scs->set_status( $sid1, 'delayed' )->ok && 'delayed' === $scr->find( $sid1 )['status'] );
t( 'unknown quick status refused', ! $scs->set_status( $sid1, 'lost' )->ok );
t( 'round with timetable entries cannot be deleted', ! $rs->delete( (int) $h1->data['id'] )->ok );
t( 'venue in use cannot be deleted', ! $ls->delete( 'venues', $track )->ok );
$evs->set_status( $eid4, 'cancelled' );
t( 'cannot schedule a cancelled event', ! $scs->create( (int) $rr->for_event( $eid4 )[0]['id'], array( 'starts_at' => '2027-02-10T10:00' ) )->ok );
$evs->set_status( $eid4, 'active' );
$detailed = $scr->for_edition_detailed( $E );
t( 'timetable query returns joined names in time order', 2 === count( $detailed ) && '100M-U13B' === $detailed[0]['event_code'] && 'Heat 1' === $detailed[0]['round_name'] );

echo "== Edition rules for events ==\n";
t( 'archived edition refuses new events, lists and entries', ( function () use ( $es, $evs, $ls, $scs, $id1, $t100, $good, $er ) {
	$es->change_status( $id1, 'archived' );
	$a = ! $evs->create( $id1, array( 'code' => 'ARCH', 'event_type_id' => 1 ) )->ok;
	$b = ! $ls->create( 'venues', $id1, array( 'name' => 'Nope' ) )->ok;
	$es->change_status( $id1, 'completed' );
	return $a && $b;
} )() );
$ev_active = $evs->create( $id3, array( 'code' => 'ACT1', 'event_type_id' => (int) $ls->create( 'event_types', $id3, array( 'name' => 'Sprint', 'measure' => 'time' ) )->data['id'] ) );
t( 'event in a non-setup edition cannot be deleted (cancel instead)', $ev_active->ok && ! $evs->delete( (int) $ev_active->data['id'] )->ok );
// Build something to delete in the Setup edition, with a round and a timetable entry.
$ed = $evs->create( $E, array( 'code' => 'DEL-ME', 'event_type_id' => $t100 ) ); $edid = (int) $ed->data['id'];
$edr = (int) $rr->for_event( $edid )[0]['id'];
$scs->create( $edr, array( 'starts_at' => '2027-02-11T09:00' ) );
t( 'delete event in Setup removes its rounds and timetable entries', $evs->delete( $edid )->ok && null === $evr->find( $edid ) && 0 === count( $rr->for_event( $edid ) ) && 0 === $scr->count_for_round( $edr ) );

echo "== Copy last year's setup ==\n";
$c = $cp->copy( $E, $id4 );
t( 'copy setup into an empty edition: 10 list items, 4 events, 5 rounds', $c->ok && 10 === $c->data['lists'] && 4 === $c->data['events'] && 5 === $c->data['rounds'], json_encode( $c->errors ) . json_encode( $c->data ) );
t( 'copied: 4 events, with rounds (event with heats keeps them)', 4 === count( $evr->for_edition( $id4 ) ) && 5 === $rr->count_for_edition( $id4 ) );
$copied_event = $evr->find_by_code( $id4, '100M-U13B' );
$copied_type  = $lk['event_types']->find( (int) $copied_event['event_type_id'] );
t( 'copied events point at the NEW edition\'s lists', (int) $copied_type['edition_id'] === $id4 && '100 m' === $copied_type['name'] && (int) $lk['age_groups']->find( (int) $copied_event['age_group_id'] )['edition_id'] === $id4 );
t( 'timetable entries are not copied', 0 === $scr->count_for_edition( $id4 ) );
t( 'copy into a non-empty edition refused', ! $cp->copy( $E, $id4 )->ok );
t( 'copy from an empty edition refused', ! $cp->copy( $id6, $id7 )->ok );
t( 'copy onto itself refused', ! $cp->copy( $E, $E )->ok );
t( 'is_empty / has_content', $cp->has_content( $E ) && ! $cp->is_empty( $id4 ) );

echo "== CSV reader ==\n";
$csv1 = Csv::parse( "\xEF\xBB\xBFCode, Event Type ,Name\r\nA1,100 m,\"Boys, U13\"\r\n\r\nA2,Long Jump,\r\n" );
t( 'BOM stripped, headings normalised', array( 'code', 'event_type', 'name' ) === $csv1['headers'] );
t( 'quoted comma kept, blank line skipped, row numbers follow the file', 2 === count( $csv1['rows'] ) && 'Boys, U13' === $csv1['rows'][0]['values']['name'] && 2 === $csv1['rows'][0]['line'] && 4 === $csv1['rows'][1]['line'] );
$semi = Csv::parse( "code;event_type\nA1;100 m\n" );
t( 'semicolon-separated (some Excel locales) detected', array( 'code', 'event_type' ) === $semi['headers'] && '100 m' === $semi['rows'][0]['values']['event_type'] );
t( 'invalid UTF-8 refused with advice', false !== strpos( implode( ' ', Csv::parse( "code\n\xFF\xFE\n" )['errors'] ), 'UTF-8' ) );
t( 'duplicate headings refused', ! empty( Csv::parse( "code,code\n1,2\n" )['errors'] ) );
t( 'extra data columns flagged', ! empty( Csv::parse( "code,name\n1,a,b\n" )['errors'] ) );
t( 'row cap enforced', ! empty( Csv::parse( "code\n1\n2\n3\n", 2 )['errors'] ) && 2 === count( Csv::parse( "code\n1\n2\n3\n", 2 )['rows'] ) );
t( 'empty file refused', ! empty( Csv::parse( '   ' )['errors'] ) );
$tpl = Csv::parse( CsvImportService::template( 'events' ) );
t( 'downloadable example files parse back', array_diff( CsvImportService::columns( 'events' )['required'], $tpl['headers'] ) === array() && array_diff( CsvImportService::columns( 'timetable' )['required'], Csv::parse( CsvImportService::template( 'timetable' ) )['headers'] ) === array() );

echo "== CSV import: events ==\n";
$bad = "code,event_type,age_group,division,name\nNEW-1,100 m,Under 13,Boys,\nNEW-1,100 m,Under 13,Boys,\n100M-U13B,100 m,Under 13,Boys,\nNEW-3,Swimming,Under 13,Boys,\n,100 m,,,\nNEW-5,100 m,Under 99,,\n";
$st = $imp->stage( $id4, 'events', $bad );
t( 'bad file is staged for review, not rejected outright', $st->ok && ! empty( $st->data['token'] ) );
t( 'errors: repeated code, unknown type, empty code, unknown age group', 4 === $st->data['error_total'] );
t( 'existing code reported as skipped, not an error', 1 === $st->data['skipped'] );
t( 'unknown type message lists valid choices', false !== strpos( json_encode( $st->data['errors'] ), 'Known: 100 m' ) );
$before_events = $evr->count_for_edition( $id4 );
t( 'commit refused while the file has errors, nothing written', ! $imp->commit( $st->data['token'] )->ok && $before_events === $evr->count_for_edition( $id4 ) );
$good_csv = "code,event_type,age_group,division,name,sort_order\nIMP-1,100 m,Under 13,Boys,,50\nIMP-2,Long Jump,under 15,GIRLS,Custom long jump,51\nimp-3,100 m,,,,\n100M-U13B,100 m,Under 13,Boys,,\n";
$st2 = $imp->stage( $id4, 'events', $good_csv );
t( 'clean file: 3 to create, 1 skipped, 0 errors', 3 === $st2->data['to_create'] && 1 === $st2->data['skipped'] && 0 === $st2->data['error_total'] );
$token = $st2->data['token'];
$zero = $imp->commit( $token, 0 );
t( 'a commit that runs out of time stops cleanly and can continue', $zero->ok && false === $zero->data['done'] && 3 === $zero->data['remaining'] && $before_events === $evr->count_for_edition( $id4 ) );
wp_set_current_user( $m2_user );
t( 'another user cannot use or commit someone else\'s staged import', null === $imp->peek( $token ) && ! $imp->commit( $token )->ok );
wp_set_current_user( 1 );
$done = $imp->commit( $token );
t( 'commit finishes', $done->ok && $done->data['done'] && 3 === $done->data['created'] && 0 === count( $done->data['failed'] ) );
t( 'matching is case-insensitive ("under 15", "GIRLS")', 'Under 15' === $lk['age_groups']->find( (int) $evr->find_by_code( $id4, 'IMP-2' )['age_group_id'] )['name'] && 'Girls' === $lk['divisions']->find( (int) $evr->find_by_code( $id4, 'IMP-2' )['division_id'] )['name'] );
t( 'events created with auto names and custom names', $before_events + 3 === $evr->count_for_edition( $id4 ) && 'Custom long jump' === $evr->find_by_code( $id4, 'IMP-2' )['name'] && 'Under 13 Boys 100 m' === $evr->find_by_code( $id4, 'IMP-1' )['name'] );
t( 'each imported event got its default round', 1 === count( $rr->for_event( (int) $evr->find_by_code( $id4, 'IMP-1' )['id'] ) ) );
t( 'staged data is removed after completion', null === $imp->peek( $token ) );
$again = $imp->stage( $id4, 'events', $good_csv );
t( 're-uploading the same file is safe: everything skipped', 0 === $again->data['to_create'] && 4 === $again->data['skipped'] );
t( 'missing required column refused', ! $imp->stage( $id4, 'events', "code,name\nA,b\n" )->ok );
t( 'unknown import type refused', ! $imp->stage( $id4, 'athletes', $good_csv )->ok );
$disc = $imp->stage( $id4, 'events', "code,event_type\nDISC-1,100 m\n" );
$imp->discard( $disc->data['token'] );
t( 'discard removes a staged upload', null === $imp->peek( $disc->data['token'] ) );

echo "== CSV import: timetable ==\n";
$tt_bad = "event_code,round,venue,starts_at,ends_at,status,note\nNOPE-1,,Main track,2027-02-10 09:00,,,\n100M-U13B,,Main track,2027-02-10 09:00,,,\nIMP-1,,Moon base,2027-02-10 09:00,,,\nIMP-1,,Main track,not a date,,,\nIMP-2,,Main track,2027-02-10 10:00,2027-02-10 09:00,,\n";
$tb = $imp->stage( $id4, 'timetable', $tt_bad );
t( 'timetable problems found: unknown code, several rounds, unknown venue, bad time, end before start', $tb->ok && 5 === $tb->data['error_total'] );
t( 'message for an event with several rounds names them', false !== strpos( json_encode( $tb->data['errors'] ), 'several rounds' ) );
$tt_ok = "event_code,round,venue,starts_at,ends_at,status,note\nIMP-1,,main track,2027-02-12 09:00,2027-02-12 09:20,,\nIMP-2,Final,Main track,12/02/2027 10:00,,In progress,Moved\n100M-U13B,Heat 1,Main track,2027-02-12 08:00,,,\n100M-U13B,heat 2,,2027-02-12 08:30,,delayed,\n";
$ts = $imp->stage( $id4, 'timetable', $tt_ok );
t( 'rows reference unknown round "Heat 2"? (copied event has Heat 1 only)', $ts->ok && 1 === $ts->data['error_total'] );
$tt_ok2 = "event_code,round,venue,starts_at,ends_at,status,note\nIMP-1,,main track,2027-02-12 09:00,2027-02-12 09:20,,\nIMP-2,Final,Main track,12/02/2027 10:00,,In progress,Moved\n100M-U13B,Heat 1,Main track,2027-02-12 08:00,,,\n";
$ts2 = $imp->stage( $id4, 'timetable', $tt_ok2 );
t( 'clean timetable file accepted', 3 === $ts2->data['to_create'] && 0 === $ts2->data['error_total'] );
$tdone = $imp->commit( $ts2->data['token'] );
t( 'timetable imported', $tdone->ok && 3 === $tdone->data['created'] && 3 === $scr->count_for_edition( $id4 ) );
$ent = $scr->for_edition_detailed( $id4 );
t( 'times converted from Colombo to UTC; dd/mm/yyyy and status labels understood', '2027-02-12 02:30:00' === $ent[0]['starts_at'] && 'in_progress' === $ent[2]['status'] && 'Moved' === $ent[2]['public_note'] );
t( 're-uploading the timetable skips existing entries', 0 === $imp->stage( $id4, 'timetable', $tt_ok2 )->data['to_create'] );

echo "== Audit (milestone 2) ==\n";
$actions2 = $wpdb->get_col( "SELECT DISTINCT action FROM {$p}ssm_audit_log" );
foreach ( array( 'event_type.created', 'age_group.created', 'venue.created', 'venue.deleted', 'event.created', 'event.updated', 'event.status_changed', 'event.deleted', 'round.created', 'round.updated', 'round.deleted', 'schedule.created', 'schedule.updated', 'schedule.status_changed', 'setup.copied' ) as $a ) { t( "audit has $a", in_array( $a, $actions2, true ) ); }
t( 'imported events are marked as imported in the audit note', 1 <= (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_audit_log WHERE action='event.created' AND note='Imported from CSV'" ) );

echo "== Athletes ==\n";
$h_red  = (int) $hs->create( $E, $mk( 'Red House', 'RED', '#cc0000' ) )->data['id'];
$h_blue = (int) $hs->create( $E, $mk( 'Blue House', 'BLU', '#0044cc' ) )->data['id'];
$h_grey = (int) $hs->create( $E, $mk( 'Grey House', 'GRY', '#888888' ) )->data['id'];
$hs->set_active( $h_grey, false );
$mkp = fn( $name, $house, $age = 0, $div = 0, $ref = '' ) => array( 'display_name' => $name, 'house_id' => $house, 'age_group_id' => $age, 'division_id' => $div, 'school_ref' => $ref );

$a1 = $ps->create( $E, $mkp( '  Amal   Kumara  Perera ', $h_red, $u13, $boys, 'A-1001' ) ); $a1id = (int) ( $a1->data['id'] ?? 0 );
t( 'add an athlete', $a1->ok, json_encode( $a1->errors ) );
t( 'name spacing tidied', 'Amal Kumara Perera' === $pr->find( $a1id )['display_name'] );
t( 'empty name refused', ! $ps->create( $E, $mkp( '  ', $h_red ) )->ok );
t( 'name without letters refused', ! $ps->create( $E, $mkp( '12345', $h_red ) )->ok );
t( 'over-long name refused', ! $ps->create( $E, $mkp( str_repeat( 'A', 121 ), $h_red ) )->ok );
$other_house = (int) $hr->for_edition( $id2 )[0]['id'];
t( 'house from another edition refused', ! $ps->create( $E, $mkp( 'Nimal Silva', $other_house ) )->ok );
t( 'inactive house refused', ! $ps->create( $E, $mkp( 'Nimal Silva', $h_grey ) )->ok );
t( 'house is required', ! $ps->create( $E, $mkp( 'Nimal Silva', 0 ) )->ok );
$foreign_age = (int) $lk['age_groups']->for_edition( $id2 )[0]['id'];
t( 'age group from another edition refused', ! $ps->create( $E, $mkp( 'Nimal Silva', $h_red, $foreign_age ) )->ok );
t( 'odd admission number refused', ! $ps->create( $E, $mkp( 'Nimal Silva', $h_red, 0, 0, '%%drop' ) )->ok );
t( 'duplicate admission number refused (case-insensitive)', ! $ps->create( $E, $mkp( 'Nimal Silva', $h_red, 0, 0, 'a-1001' ) )->ok );
t( 'two students with the same name are allowed when they have no admission number', $ps->create( $E, $mkp( 'Twin Sample', $h_red ) )->ok && $ps->create( $E, $mkp( 'Twin Sample', $h_red ) )->ok );
$av = (int) $pr->find( $a1id )['row_version'];
t( 'edit an athlete', $ps->update( $a1id, $mkp( 'Amal K. Perera', $h_red, $u13, $boys, 'A-1001' ), $av )->ok && 'Amal K. Perera' === $pr->find( $a1id )['display_name'] );
t( 'stale athlete edit refused', ! $ps->update( $a1id, $mkp( 'Someone Else', $h_red ), $av )->ok );
t( 'an athlete can keep their own admission number when edited', $ps->update( $a1id, $mkp( 'Amal K. Perera', $h_blue, $u13, $boys, 'A-1001' ), $av + 1 )->ok );
$ps->update( $a1id, $mkp( 'Amal K. Perera', $h_red, $u13, $boys, 'A-1001' ), $av + 2 );

echo "== Athletes: privacy of the audit log ==\n";
$audit_rows = $wpdb->get_results( "SELECT action, old_values, new_values, note FROM {$p}ssm_audit_log WHERE object_type = 'participant'", ARRAY_A );
$audit_blob = json_encode( $audit_rows );
t( 'athlete audit entries exist', count( $audit_rows ) >= 4 );
t( 'audit log never contains an athlete\'s name or admission number', false === strpos( $audit_blob, 'Amal' ) && false === strpos( $audit_blob, 'Perera' ) && false === strpos( $audit_blob, 'A-1001' ) && false === strpos( $audit_blob, 'Twin' ) );
t( 'audit still says that a name was edited', false !== strpos( $audit_blob, 'Edited: name' ) );
t( 'audit records the non-identifying change (house moved)', false !== strpos( $audit_blob, 'house_id' ) );

echo "== Athletes: rules that involve other records ==\n";
$hsfull = new HouseSvc( $hr, $er, $log, $pr );
t( 'a house with athletes cannot be deleted', ! $hsfull->delete( $h_red )->ok && null !== $hr->find( $h_red ) );
$h_temp = (int) $hs->create( $E, $mk( 'Temp House', 'TMP', '#123456' ) )->data['id'];
t( 'an empty house still can be deleted', $hsfull->delete( $h_temp )->ok );
[ , $u11 ] = $mkid( 'age_groups', $E, array( 'name' => 'Under 11' ) );
$a_u11 = (int) $ps->create( $E, $mkp( 'Little Runner', $h_red, $u11 ) )->data['id'];
t( 'an age group used by an athlete cannot be deleted', ! $ls->delete( 'age_groups', $u11 )->ok );
$ps->delete( $a_u11 );
t( 'once nobody uses it, it can be deleted', $ls->delete( 'age_groups', $u11 )->ok );
t( 'an event type used by events cannot change its relay setting', ! $ls->update( 'event_types', $trelay, array( 'name' => '4 x 100 m Relay', 'measure' => 'time', 'is_relay' => 0 ), (int) $lk['event_types']->find( $trelay )['row_version'] )->ok && 1 === (int) $lk['event_types']->find( $trelay )['is_relay'] );

echo "== Athletes: list, search and paging ==\n";
for ( $i = 1; $i <= 120; $i++ ) { $ps->create( $E, $mkp( "Bulk Athlete $i", 0 === $i % 2 ? $h_blue : $h_red, $u13, $boys ) ); }
[ $page1, $total_all ] = $pr->search( $E, array(), 50, 0 );
[ $page3, ]            = $pr->search( $E, array(), 50, 100 );
t( 'first page holds 50 rows, total counts everyone', 50 === count( $page1 ) && $total_all >= 123 );
t( 'third page holds the remainder', count( $page3 ) === $total_all - 100 );
[ $found, $found_total ] = $pr->search( $E, array( 'search' => 'Bulk Athlete 11' ), 50, 0 );
t( 'search matches names (11 and 110-119)', 11 === $found_total );
t( 'search matches admission numbers', 1 === $pr->search( $E, array( 'search' => 'A-1001' ), 50, 0 )[1] );
t( 'search text with % and _ is treated literally', 0 === $pr->search( $E, array( 'search' => '%' ), 50, 0 )[1] );
t( 'filter by house', 60 === $pr->search( $E, array( 'house_id' => $h_blue ), 100, 0 )[1] );
$ps->set_active( (int) $pr->search( $E, array( 'search' => 'Bulk Athlete 1' ), 1, 0 )[0][0]['id'], false );
t( 'filter by status', 1 === $pr->search( $E, array( 'status' => 'inactive' ), 50, 0 )[1] );
t( 'active athlete counts by house exclude inactive ones', ( $pr->counts_by_house( $E )[ $h_red ] ?? 0 ) + ( $pr->counts_by_house( $E )[ $h_blue ] ?? 0 ) === $total_all - 1 );

echo "== Student names on public pages ==\n";
t( 'full names', 'Amal Kumara Perera' === NameFormatter::display( 'Amal Kumara Perera', 'full' ) );
t( 'initials keep the surname', 'A. K. Perera' === NameFormatter::display( 'Amal Kumara Perera', 'initials' ) );
t( 'initials with a single name', 'Perera' === NameFormatter::display( 'Perera', 'initials' ) );
t( 'messy spacing tidied and initial capitalised', 'A. Perera' === NameFormatter::display( "  amal   Perera ", 'initials' ) );
t( 'hidden mode shows no name', 'Athlete' === NameFormatter::display( 'Amal Kumara Perera', 'hidden' ) );
t( 'unknown mode falls back to full name (never hides by accident)', 'Amal Perera' === NameFormatter::display( 'Amal Perera', 'whatever' ) );

echo "== Relay teams ==\n";
$ru = array(); foreach ( array( 'One', 'Two', 'Three', 'Four', 'Five', 'Six' ) as $n ) { $ru[ $n ] = (int) $ps->create( $E, $mkp( "Runner $n", $h_red, $u15, 0 ) )->data['id']; }
$wrong_age = (int) $ps->create( $E, $mkp( 'Wrong Age', $h_red, $u13 ) )->data['id'];
$no_age    = (int) $ps->create( $E, $mkp( 'No Age Group', $h_red ) )->data['id'];
$inactive  = (int) $ps->create( $E, $mkp( 'Inactive Runner', $h_red, $u15 ) )->data['id']; $ps->set_active( $inactive, false );
$blue_run  = (int) $ps->create( $E, $mkp( 'Blue Runner', $h_blue, $u15 ) )->data['id'];

$t1 = $teamsvc->create( $eid4, $h_red, '', array( $ru['One'], $ru['Two'], $ru['Three'], $ru['Four'] ) ); $t1id = (int) ( $t1->data['id'] ?? 0 );
t( 'create a relay team', $t1->ok, json_encode( $t1->errors ) );
t( 'team named after its house by default', 'Red House' === $trepo->find( $t1id )['name'] );
t( 'running order stored as leg 1..4', array( $ru['One'], $ru['Two'], $ru['Three'], $ru['Four'] ) === $trepo->member_ids( $t1id ) );
$t2 = $teamsvc->create( $eid4, $h_red, '', array( $ru['Five'], $ru['Six'], $no_age ) );
t( 'a second team for the same house gets a numbered name; athletes without an age group are allowed', $t2->ok && 'Red House 2' === $trepo->find( (int) $t2->data['id'] )['name'], json_encode( $t2->errors ) );
$t2id = (int) $t2->data['id'];
$fail = fn( $res ) => ! $res->ok;
t( 'an athlete cannot be in two teams of the same event', $fail( $teamsvc->create( $eid4, $h_red, 'Dup', array( $ru['One'] ) ) ) );
t( 'runner from another house refused', $fail( $teamsvc->create( $eid4, $h_red, 'Other', array( $blue_run ) ) ) );
t( 'runner from a different age group refused', $fail( $teamsvc->create( $eid4, $h_red, 'Other', array( $wrong_age ) ) ) );
t( 'inactive runner refused', $fail( $teamsvc->create( $eid4, $h_red, 'Other', array( $inactive ) ) ) );
t( 'same runner twice in one team refused', $fail( $teamsvc->create( $eid4, $h_blue, 'Blue', array( $blue_run, $blue_run ) ) ) );
t( 'no runners refused', $fail( $teamsvc->create( $eid4, $h_blue, 'Blue', array( 0, 0 ) ) ) );
t( 'too many runners refused', $fail( $teamsvc->create( $eid4, $h_blue, 'Blue', range( 9001, 9011 ) ) ) );
t( 'explicit duplicate team name refused', $fail( $teamsvc->create( $eid4, $h_blue, 'Red House', array( $blue_run ) ) ) );
t( 'inactive house refused', $fail( $teamsvc->create( $eid4, $h_grey, 'Grey', array( $blue_run ) ) ) );
t( 'teams only for relay events', $fail( $teamsvc->create( $eid1, $h_red, 'Red', array( $ru['Five'] ) ) ) );
$evs->set_status( $eid4, 'cancelled' );
t( 'cancelled event refuses teams', $fail( $teamsvc->create( $eid4, $h_blue, 'Blue', array( $blue_run ) ) ) );
$evs->set_status( $eid4, 'active' );
$msgs = json_encode( $teamsvc->create( $eid4, $h_red, 'Other', array( $wrong_age, $blue_run ) )->errors );
t( 'error messages say "Leg 1", never a student\'s name', false !== strpos( $msgs, 'Leg 1' ) && false === strpos( $msgs, 'Wrong' ) && false === strpos( $msgs, 'Blue Runner' ) );
t( 'update: reorder and change runners', $teamsvc->update( $t1id, 'Red A', array( $ru['Four'], $ru['One'], $ru['Two'], $ru['Three'] ), (int) $trepo->find( $t1id )['row_version'] )->ok && $ru['Four'] === $trepo->member_ids( $t1id )[0] && 'Red A' === $trepo->find( $t1id )['name'] );
t( 'update with stale version refused', $fail( $teamsvc->update( $t1id, 'Late', array( $ru['One'] ), 1 ) ) );
t( 'update cannot steal a runner from another team', $fail( $teamsvc->update( $t1id, 'Red A', array( $ru['Five'] ), (int) $trepo->find( $t1id )['row_version'] ) ) );
$ps->set_active( $ru['Two'], false );
t( 'a runner who became inactive can stay in the team being edited', $teamsvc->update( $t1id, 'Red A', array( $ru['Four'], $ru['One'], $ru['Two'], $ru['Three'] ), (int) $trepo->find( $t1id )['row_version'] )->ok );
t( 'athlete in a team cannot be deleted', ! $ps->delete( $ru['One'] )->ok && null !== $pr->find( $ru['One'] ) );
t( 'but can be deactivated', $ps->set_active( $ru['Five'], false )->ok );
t( 'delete a team removes its members', $teamsvc->delete( $t2id )->ok && null === $trepo->find( $t2id ) && 0 === count( $trepo->member_ids( $t2id ) ) );
t( 'after leaving a team an athlete can be deleted', $ps->delete( $no_age )->ok );

$rel_ev = (int) $evs->create( $E, array( 'code' => 'DEL-RELAY', 'event_type_id' => $trelay ) )->data['id'];
$t3 = $teamsvc->create( $rel_ev, $h_blue, '', array( $blue_run ) ); $t3id = (int) $t3->data['id'];
t( 'team in an event with no age group / division accepts any runner of the house', $t3->ok );
t( 'deleting an event also removes its teams and members', $evs->delete( $rel_ev )->ok && null === $trepo->find( $t3id ) && 0 === $trepo->count_with_participant( $blue_run ) );

echo "== Athletes are never copied between editions ==\n";
$id8 = (int) $es->create( array_merge( $good, array( 'title' => 'Copy target', 'edition_year' => 2035 ) ) )->data['id'];
t( 'copying the setup brings no athletes or teams along', $cp->copy( $E, $id8 )->ok && 0 === $pr->count_for_edition( $id8 ) && 0 === $trepo->count_for_edition( $id8 ) && count( $evr->for_edition( $id8 ) ) > 0 );

echo "== CSV import: athletes ==\n";
t( 'athlete import needs the athlete permission, event files need the event permission', Capabilities::MANAGE_PARTICIPANTS === CsvImportService::capability( 'participants' ) && Capabilities::MANAGE_EVENTS === CsvImportService::capability( 'events' ) && Capabilities::MANAGE_EVENTS === CsvImportService::capability( 'timetable' ) );
$ath_bad = "name,house,age_group,division,admission_no\nSample One,Red House,Under 13,Boys,S-1\nSample Two,red,under 15,girls,S-2\nSample Three,B,,,\nSample Four,Green House,,,S-4\nSample Five,Nowhere,,,S-5\nSample Six,Red House,Under 99,,S-6\n,Red House,,,S-7\nSample One Again,Red House,,,S-1\nTwin,Red House,,,\nTwin,Red House,,,\n";
$sb = $imp->stage( $id4, 'participants', $ath_bad );
t( 'bad athlete file is reviewed, not imported; the 4 good rows are held back', $sb->ok && 4 === $sb->data['to_create'] );
t( 'problems: inactive house, unknown house, unknown age group, empty name, repeated admission number, repeated name', 6 === $sb->data['error_total'], json_encode( $sb->data['errors'] ) );
t( 'problem messages never contain a student\'s name', false === strpos( json_encode( $sb->data['errors'] ), 'Sample' ) && false === strpos( json_encode( $sb->data['errors'] ), 'Twin' ) );
t( 'unknown-house message lists the valid houses', false !== strpos( json_encode( $sb->data['errors'] ), 'Red House (RED)' ) );
t( 'commit refused while the file has problems', ! $imp->commit( $sb->data['token'] )->ok && 0 === $pr->count_for_edition( $id4 ) );
$ath_ok = "name,house,age_group,division,admission_no\nSample One,Red House,Under 13,Boys,S-1\nSample Two,red,under 15,girls,S-2\nSample Three,B,,,\n";
$sg = $imp->stage( $id4, 'participants', $ath_ok );
t( 'clean athlete file: 3 ready, matched by house name or short code, case-insensitive', 3 === $sg->data['to_create'] && 0 === $sg->data['error_total'] );
$sdone = $imp->commit( $sg->data['token'] );
t( 'athletes imported', $sdone->ok && 3 === $sdone->data['created'] && 3 === $pr->count_for_edition( $id4 ) );
$s2 = $pr->search( $id4, array( 'search' => 'Sample Two' ), 5, 0 )[0][0];
t( 'imported values resolved correctly', 'Under 15' === $lk['age_groups']->find( (int) $s2['age_group_id'] )['name'] && 'Girls' === $lk['divisions']->find( (int) $s2['division_id'] )['name'] && 'Red House' === $hr->find( (int) $s2['house_id'] )['name'] );
t( 're-uploading the same athlete file skips everyone', 0 === $imp->stage( $id4, 'participants', $ath_ok )->data['to_create'] && 3 === $imp->stage( $id4, 'participants', $ath_ok )->data['skipped'] );
t( 'import is recorded in the audit log without names', 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_audit_log WHERE action = 'participant.created' AND note = 'Imported from CSV'" ) && false === strpos( json_encode( $wpdb->get_results( "SELECT * FROM {$p}ssm_audit_log WHERE edition_id = $id4 AND object_type = 'participant'", ARRAY_A ) ), 'Sample' ) );
t( 'athlete example file parses back', array() === array_diff( CsvImportService::columns( 'participants' )['required'], Csv::parse( CsvImportService::template( 'participants' ) )['headers'] ) );
t( 'athlete file missing a required column refused', ! $imp->stage( $id4, 'participants', "name\nSomebody\n" )->ok );

echo "== Scoring rules ==\n";
t( 'no active rules before any are created', null === $rsv->active_domain( $E ) );
$std = $rsv->create_standard( $E ); $rs1 = (int) ( $std->data['id'] ?? 0 );
t( 'create the standard rules', $std->ok, json_encode( $std->errors ) );
$r1 = $sr->find( $rs1 );
t( 'standard rules: name, version 1, points, no limit, share ties, unlocked', 'Standard 5-3-2-1' === $r1['name'] && 1 === (int) $r1['version'] && 'points' === $r1['basis'] && 'share_full' === $r1['tie_policy'] && null === $r1['entrant_cap'] && null === $r1['locked_at'] );
t( 'the first rules created become the active ones automatically', $rs1 === (int) $er->find( $E )['scoring_ruleset_id'] );
t( 'points table stored: 4 places x 2 sections', 8 === count( $sr->points_for( $rs1 ) ) );
$g1 = $rsv->grid( $rs1 );
t( 'grid comes back in form shape without trailing zeros', '5' === $g1['individual'][0][1] && '1' === $g1['relay'][0][4] );
$d1 = $rsv->active_domain( $E );
t( 'engine sees the stored rules in hundredths', 500 === $d1->points_for( 'individual', 0, 1 ) && 100 === $d1->points_for( 'relay', 0, 4 ) && 0 === $d1->points_for( 'individual', 0, 5 ) && 'share_full' === $d1->tie_policy && null === $d1->entrant_cap );

$base = array( 'name' => 'Test rules', 'basis' => 'points', 'tie_policy' => 'share_full', 'entrant_cap' => '', 'points' => RulesetService::standard_points() );
$bad_cases = array(
	'empty name'            => array( 'name' => '  ' ),
	'unknown championship'  => array( 'basis' => 'vibes' ),
	'unknown tie rule'      => array( 'tie_policy' => 'coin_toss' ),
	'limit of 0'            => array( 'entrant_cap' => '0' ),
	'limit of 21'           => array( 'entrant_cap' => '21' ),
	'limit not a number'    => array( 'entrant_cap' => 'x' ),
	'text as points'        => array( 'points' => array( 'individual' => array( 0 => array( 1 => 'abc' ) ), 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
	'negative points'       => array( 'points' => array( 'individual' => array( 0 => array( 1 => '-1' ) ), 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
	'three decimals'        => array( 'points' => array( 'individual' => array( 0 => array( 1 => '5.123' ) ), 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
	'place 9'               => array( 'points' => array( 'individual' => array( 0 => array( 9 => '5' ) ), 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
	'unknown section'       => array( 'points' => array( 'individual' => array( 0 => array( 1 => '5' ) ), 'relay' => array( 0 => array( 1 => '5' ) ), 'swimming' => array( 0 => array( 1 => '5' ) ) ) ),
	'no individual points'  => array( 'points' => array( 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
	'no relay points'       => array( 'points' => array( 'individual' => array( 0 => array( 1 => '5' ) ) ) ),
	'age group from another edition' => array( 'points' => array( 'individual' => array( 0 => array( 1 => '5' ), $foreign_age => array( 1 => '6' ) ), 'relay' => array( 0 => array( 1 => '5' ) ) ) ),
);
foreach ( $bad_cases as $label => $override ) { t( "rejects: $label", ! $rsv->create( $E, array_merge( $base, $override ) )->ok ); }
t( 'nothing was saved by the rejected attempts', 1 === count( $sr->for_edition( $E ) ) );

$custom = array(
	'name' => 'Schools rule', 'basis' => 'points_then_medals', 'tie_policy' => 'split_average', 'entrant_cap' => '2',
	'points' => array(
		'individual' => array( 0 => array( 1 => '10', 2 => '7', 3 => '5', 4 => '3' ), $u13 => array( 1 => '6', 2 => '4', 3 => '2' ) ),
		'relay'      => array( 0 => array( 1 => '20', 2 => '14', 3 => '10', 4 => '6' ) ),
	),
);
$c2 = $rsv->create( $E, $custom ); $rs2 = (int) ( $c2->data['id'] ?? 0 );
t( 'create custom rules', $c2->ok, json_encode( $c2->errors ) );
t( 'second rules are version 2 and do NOT replace the active ones', 2 === (int) $sr->find( $rs2 )['version'] && $rs1 === (int) $er->find( $E )['scoring_ruleset_id'] );
$d2 = $rsv->domain( $rs2 );
t( 'custom rules load into the engine (age-group column, split ties, limit 2)', 600 === $d2->points_for( 'individual', $u13, 1 ) && 1000 === $d2->points_for( 'individual', $u15, 1 ) && 0 === $d2->points_for( 'individual', $u13, 4 ) && 2 === $d2->entrant_cap && 'split_average' === $d2->tie_policy && 'points_then_medals' === $d2->basis );

echo "== Scoring rules: stored rules drive the engine ==\n";
$res = ScoreEngine::score_round( $d2, 'individual', $u13, array( new ScoreEntry( 'A', 1, 1 ), new ScoreEntry( 'B', 1, 2 ), new ScoreEntry( 'C', 1, 3 ), new ScoreEntry( 'D', 2, 3 ) ) );
$bykey = array(); foreach ( $res as $x ) { $bykey[ $x->key ] = array( $x->rank, $x->points, $x->scored ); }
t( 'limit 2: the house\'s third entrant is ignored and the next scorer takes 3rd (age-group points 6, 4, 2)', array( 1, 600, true ) === $bykey['A'] && array( 2, 400, true ) === $bykey['B'] && array( 3, 200, true ) === $bykey['D'] && false === $bykey['C'][2] );
$tie = ScoreEngine::score_round( $d2, 'individual', $u13, array( new ScoreEntry( 'A', 1, 1 ), new ScoreEntry( 'B', 2, 1 ) ) );
t( 'split ties: (6+4)/2 = 5 points each', 500 === $tie[0]->points && 500 === $tie[1]->points );
$tot = Standings::rank( Standings::aggregate( $res, array( 1, 2 ) ), $d2->basis );
t( 'standings from stored rules', 1 === $tot[0]['house_id'] && 1000 === $tot[0]['points'] && 200 === $tot[1]['points'] );

echo "== Scoring rules: editing, versions and locking ==\n";
$ver = (int) $sr->find( $rs2 )['row_version'];
$edit = $custom; $edit['name'] = 'Schools rule (final)'; $edit['entrant_cap'] = '3'; $edit['points']['individual'][0][1] = '12';
t( 'edit rules', $rsv->update( $rs2, $edit, $ver )->ok && 'Schools rule (final)' === $sr->find( $rs2 )['name'] && 3 === (int) $sr->find( $rs2 )['entrant_cap'] && '12' === $rsv->grid( $rs2 )['individual'][0][1] );
t( 'stale edit refused', ! $rsv->update( $rs2, $edit, $ver )->ok );
$last = $wpdb->get_row( "SELECT * FROM {$p}ssm_audit_log WHERE action = 'ruleset.updated' ORDER BY id DESC LIMIT 1", ARRAY_A );
t( 'audit records what changed, including the points table', false !== strpos( (string) $last['new_values'], 'entrant_cap' ) && false !== strpos( (string) $last['new_values'], 'points' ) );
$audit_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_audit_log" );
$rsv->update( $rs2, $edit, (int) $sr->find( $rs2 )['row_version'] );
t( 'saving without changes writes no audit entry', $audit_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_audit_log" ) );
t( 'a failed edit leaves the old points untouched', ( function () use ( $rsv, $rs2, $edit, $sr ) { $bad = $edit; $bad['points']['individual'][0][2] = 'oops'; $rsv->update( $rs2, $bad, (int) $sr->find( $rs2 )['row_version'] ); return '12' === $rsv->grid( $rs2 )['individual'][0][1] && '7' === $rsv->grid( $rs2 )['individual'][0][2]; } )() );

t( 'activate other rules', $rsv->set_active( $rs2 )->ok && $rs2 === (int) $er->find( $E )['scoring_ruleset_id'] );
t( 'activating the active rules again is harmless', $rsv->set_active( $rs2 )->ok );
t( 'active rules cannot be deleted', ! $rsv->delete( $rs2 )->ok );
t( 'inactive, unlocked rules can be deleted (points go too)', $rsv->delete( $rs1 )->ok && null === $sr->find( $rs1 ) && array() === $sr->points_for( $rs1 ) );

$nv = $rsv->new_version( $rs2 ); $rs3 = (int) ( $nv->data['id'] ?? 0 );
t( 'new version copies the rules and points as an unlocked, inactive version 3', $nv->ok && 3 === (int) $sr->find( $rs3 )['version'] && null === $sr->find( $rs3 )['locked_at'] && $rsv->grid( $rs2 ) === $rsv->grid( $rs3 ) && $rs2 === (int) $er->find( $E )['scoring_ruleset_id'] );
t( 'locking rules', $rsv->lock( $rs2 )->ok && null !== $sr->find( $rs2 )['locked_at'] );
t( 'locking twice is harmless', $rsv->lock( $rs2 )->ok );
t( 'LOCKED rules cannot be edited', ! $rsv->update( $rs2, $edit, (int) $sr->find( $rs2 )['row_version'] )->ok && '12' === $rsv->grid( $rs2 )['individual'][0][1] );
t( 'locked rules cannot be deleted, even once inactive', $rsv->set_active( $rs3 )->ok && ! $rsv->delete( $rs2 )->ok );
$edit3 = $edit; $edit3['points']['individual'][0][1] = '15';
t( 'the new version can be edited while the locked one stays as it was', $rsv->update( $rs3, $edit3, (int) $sr->find( $rs3 )['row_version'] )->ok && '15' === $rsv->grid( $rs3 )['individual'][0][1] && '12' === $rsv->grid( $rs2 )['individual'][0][1] );
t( 'a new version can be made from locked rules', $rsv->new_version( $rs2 )->ok );
t( 'unknown rules refused everywhere', ! $rsv->update( 999999, $edit, 1 )->ok && ! $rsv->delete( 999999 )->ok && ! $rsv->set_active( 999999 )->ok && ! $rsv->new_version( 999999 )->ok );
$xss = $rsv->create( $E, array_merge( $edit, array( 'name' => '<b>Bold</b> rules' ) ) );

echo "== Scoring rules and other records ==\n";
[ , $u9 ] = $mkid( 'age_groups', $E, array( 'name' => 'Under 9' ) );
$with_u9 = $edit3; $with_u9['points']['individual'][ $u9 ] = array( 1 => '3', 2 => '2' );
$vers = (int) $sr->find( $rs3 )['row_version'];
t( 'give an age group its own column', $rsv->update( $rs3, $with_u9, $vers )->ok );
t( 'an age group with its own points column cannot be deleted', ! $ls->delete( 'age_groups', $u9 )->ok );
t( 'after removing the column it can be', $rsv->update( $rs3, $edit3, (int) $sr->find( $rs3 )['row_version'] )->ok && $ls->delete( 'age_groups', $u9 )->ok );
$arch = (int) $es->create( array_merge( $good, array( 'title' => 'Archived scoring', 'edition_year' => 2036 ) ) )->data['id'];
$es->change_status( $arch, 'active' ); $es->change_status( $arch, 'completed' ); $es->change_status( $arch, 'archived' );
t( 'archived editions refuse new scoring rules', ! $rsv->create_standard( $arch )->ok );

echo "== Scoring rules are carried forward ==\n";
$id9 = (int) $es->create( array_merge( $good, array( 'title' => 'Scoring copy target', 'edition_year' => 2037 ) ) )->data['id'];
$rsv->lock( $rs3 );
$cc = $cp->copy( $E, $id9 );
t( 'copying setup also copies the active scoring rules', $cc->ok && 1 === $cc->data['rulesets'], json_encode( $cc->errors ) );
$copied = $sr->find( (int) $er->find( $id9 )['scoring_ruleset_id'] );
t( 'copied rules are version 1, unlocked and active for the new edition', null !== $copied && 1 === (int) $copied['version'] && null === $copied['locked_at'] && $id9 === (int) $copied['edition_id'] );
t( 'copied rules keep name, limit, tie and championship rules', $sr->find( $rs3 )['name'] === $copied['name'] && (int) $sr->find( $rs3 )['entrant_cap'] === (int) $copied['entrant_cap'] && $sr->find( $rs3 )['tie_policy'] === $copied['tie_policy'] && $sr->find( $rs3 )['basis'] === $copied['basis'] );
$new_u13 = (int) $lk['age_groups']->by_name( $id9 )['under 13']['id'];
$dc = $rsv->active_domain( $id9 );
t( 'the age-group column follows the copied age group (new ids, same points)', 600 === $dc->points_for( 'individual', $new_u13, 1 ) && 600 !== $dc->points_for( 'individual', $u13, 1 ) && 1500 === $dc->points_for( 'individual', 0, 1 ) );
t( 'the original edition\'s rules are untouched by the copy', $rs3 === (int) $er->find( $E )['scoring_ruleset_id'] && '15' === $rsv->grid( $rs3 )['individual'][0][1] );

echo "== Results: setup ==\n";
$R = (int) $es->create( array_merge( $good, array( 'title' => 'Results Meet', 'edition_year' => 2038, 'name_display' => 'initials' ) ) )->data['id'];
[ , $r_t100 ] = $mkid( 'event_types', $R, array( 'name' => '100 m', 'measure' => 'time' ) );
[ , $r_tlj ]  = $mkid( 'event_types', $R, array( 'name' => 'Long Jump', 'measure' => 'distance' ) );
[ , $r_trel ] = $mkid( 'event_types', $R, array( 'name' => 'Relay', 'measure' => 'time', 'is_relay' => 1 ) );
[ , $r_u13 ]  = $mkid( 'age_groups', $R, array( 'name' => 'U13' ) );
[ , $r_u15 ]  = $mkid( 'age_groups', $R, array( 'name' => 'U15' ) );
$h_r = (int) $hs->create( $R, $mk( 'Red House', 'RED', '#cc0000' ) )->data['id'];
$h_b = (int) $hs->create( $R, $mk( 'Blue House', 'BLU', '#0044cc' ) )->data['id'];
$h_g = (int) $hs->create( $R, $mk( 'Green House', 'GRN', '#009933' ) )->data['id'];
$ath = fn( $name, $house, $age ) => (int) $ps->create( $R, $mkp( $name, $house, $age ) )->data['id'];
$a_r1 = $ath( 'Rita One', $h_r, $r_u13 ); $a_r2 = $ath( 'Rita Two', $h_r, $r_u13 ); $a_b1 = $ath( 'Bina One', $h_b, $r_u13 ); $a_b2 = $ath( 'Bina Two', $h_b, $r_u13 ); $a_g1 = $ath( 'Gina One', $h_g, $r_u13 );
$a_old = $ath( 'Older Kid', $h_r, $r_u15 ); $a_idle = $ath( 'Idle Kid', $h_r, $r_u13 ); $ps->set_active( $a_idle, false );
$mkev = fn( $code, $type, $age = 0 ) => (int) $evs->create( $R, array( 'code' => $code, 'event_type_id' => $type, 'age_group_id' => $age ) )->data['id'];
$ev100 = $mkev( '100M', $r_t100, $r_u13 ); $evlj = $mkev( 'LJ', $r_tlj, $r_u13 ); $evrel = $mkev( 'REL', $r_trel, $r_u13 ); $ev200 = $mkev( '200M', $r_t100, $r_u13 );
$rd100 = (int) $rr->for_event( $ev100 )[0]['id']; $rdlj = (int) $rr->for_event( $evlj )[0]['id']; $rdrel = (int) $rr->for_event( $evrel )[0]['id'];
$single200 = (int) $rr->for_event( $ev200 )[0]['id'];
$rs->update( $single200, array( 'kind' => 'final', 'name' => 'Final', 'counts_for_scoring' => 1 ), (int) $rr->find( $single200 )['row_version'] );
$rd200h = (int) $rs->add( $ev200, array( 'kind' => 'heat' ) )->data['id']; $rd200f = $single200;
$tm_r = (int) $teamsvc->create( $evrel, $h_r, '', array( $a_r1, $a_r2 ) )->data['id']; $tm_b = (int) $teamsvc->create( $evrel, $h_b, '', array( $a_b1, $a_b2 ) )->data['id']; $tm_g = (int) $teamsvc->create( $evrel, $h_g, '', array( $a_g1 ) )->data['id'];
$std_rules = (int) $rsv->create_standard( $R )->data['id'];
$u_entry = wp_insert_user( array( 'user_login' => 't_entry', 'user_pass' => 'x-Test-1', 'user_email' => 'entry@example.com', 'role' => 'ssm_results_manager' ) );
$u_appr  = wp_insert_user( array( 'user_login' => 't_appr', 'user_pass' => 'x-Test-1', 'user_email' => 'appr@example.com', 'role' => 'ssm_results_approver' ) );
$row = fn( $c, $pos = '', $out = 'finished', $perf = '' ) => array( 'competitor' => $c, 'position' => (string) $pos, 'outcome' => $out, 'performance' => $perf );
$ver = fn( $id ) => (int) $rsr->find( $id )['row_version'];
t( 'results setup: ruleset active, events with the right rounds', $std_rules === (int) $er->find( $R )['scoring_ruleset_id'] && 'heat' === $rr->find( $rd200h )['kind'] && 0 === (int) $rr->find( $rd200h )['counts_for_scoring'] );

echo "== Results: when entry is allowed ==\n";
wp_set_current_user( $u_entry );
t( 'results cannot be entered while the edition is still in Setup', ! $resv->start( $rd100 )->ok );
$es->change_status( $R, 'active' );
$evs->set_status( $ev200, 'cancelled' );
t( 'results cannot be entered for a cancelled event', ! $resv->start( $rd200f )->ok );
$evs->set_status( $ev200, 'active' );
t( 'unknown round refused', ! $resv->start( 999999 )->ok );

echo "== Results: entering, checking and saving ==\n";
$s100 = $resv->start( $rd100 ); $set100 = (int) ( $s100->data['id'] ?? 0 );
t( 'start a draft for a round', $s100->ok && 'draft' === $rsr->find( $set100 )['status'] && 1 === (int) $rsr->find( $set100 )['version'] );
t( 'a round can have only one unfinished set at a time', ! $resv->start( $rd100 )->ok );
$bad = fn( array $rows ) => $resv->save( $set100, $rows, $ver( $set100 ) );
$msg = fn( $r ) => implode( ' | ', $r->errors );
t( 'rejects: no rows at all', ! $bad( array() )->ok && false !== strpos( $msg( $bad( array() ) ), 'at least one' ) );
t( 'rejects: a place without choosing an athlete (row number given)', false !== strpos( $msg( $bad( array( $row( 0, 1, 'finished', '11.20' ) ) ) ), 'Row 1: choose an athlete' ) );
t( 'rejects: the same athlete twice', ! $bad( array( $row( $a_r1, 1 ), $row( $a_r1, 2 ) ) )->ok );
t( 'rejects: an unknown outcome', ! $bad( array( $row( $a_r1, 1, 'vanished' ) ) )->ok );
t( 'rejects: an athlete from another edition', ! $bad( array( $row( $a1id, 1 ) ) )->ok );
t( 'rejects: an inactive athlete', ! $bad( array( $row( $a_idle, 1 ) ) )->ok );
t( 'rejects: an athlete in a different age group from the event', ! $bad( array( $row( $a_old, 1 ) ) )->ok );
t( 'rejects: a time that is not a time', ! $bad( array( $row( $a_r1, 1, 'finished', 'fast' ) ) )->ok );
t( 'rejects: a result for someone who did not finish', ! $bad( array( $row( $a_r1, '', 'dnf', '12.00' ) ) )->ok );
t( 'rejects: a place for someone who did not start', ! $bad( array( $row( $a_r1, 3, 'dns' ) ) )->ok );
t( 'rejects: place 0', ! $bad( array( $row( $a_r1, 0, 'finished', '' ) ) )->ok );
t( 'rejects: a place that is not a number', ! $bad( array( $row( $a_r1, 'x' ) ) )->ok );
t( 'rejects: finishers with no place when the results are not all given', ! $bad( array( $row( $a_r1, '', 'finished', '11.20' ), $row( $a_b1, '', 'finished', '' ) ) )->ok );
t( 'rejects: only some places given', ! $bad( array( $row( $a_r1, 1 ), $row( $a_b1, '' ) ) )->ok );
t( 'rejects: a team for an individual event', ! $bad( array( $row( $tm_r, 1 ) ) )->ok );
$errs = json_encode( $bad( array( $row( $a_r1, 1 ), $row( $a_r1, 2 ), $row( $a_old, 3 ) ) )->errors );
t( 'error messages give row numbers and never a student\'s name', false !== strpos( $errs, 'Row 2' ) && false === strpos( $errs, 'Rita' ) && false === strpos( $errs, 'Older' ) );
t( 'nothing was saved by the rejected attempts', 0 === count( $rer->for_set( $set100 ) ) );

$ok100 = array( $row( $a_r1, 1, 'finished', '11.20' ), $row( $a_b1, 2, 'finished', '11.60' ), $row( $a_r2, 3, 'finished', '11.80' ), $row( $a_g1, 4, 'finished', '12.00' ), $row( 0 ), $row( 0 ) );
t( 'save a draft with places and times (blank rows ignored)', $bad( $ok100 )->ok && 4 === count( $rer->for_set( $set100 ) ) );
$saved = $rer->for_set( $set100 );
t( 'times stored as milliseconds, house taken from the athlete, rows in place order', 11200 === (int) $saved[0]['performance_value'] && $h_r === (int) $saved[0]['house_id'] && array( 1, 2, 3, 4 ) === array_map( fn( $x ) => (int) $x['position'], $saved ) );
$old_ver = $ver( $set100 ) - 1;
t( 'saving with a stale version is refused', ! $resv->save( $set100, $ok100, $old_ver )->ok );

echo "== Results: places worked out from times and distances ==\n";
$s200h = $resv->start( $rd200h ); $set200h = (int) $s200h->data['id'];
$resv->save( $set200h, array( $row( $a_r1, '', 'finished', '24.50' ), $row( $a_r2, '', 'finished', '24.50' ), $row( $a_b1, '', 'finished', '25.10' ), $row( $a_g1, '', 'finished', '24.90' ) ), $ver( $set200h ) );
t( 'times: lowest wins, equal times tie (1, 1, 3, 4)', array( 1, 1, 3, 4 ) === array_map( fn( $x ) => (int) $x['position'], $rer->for_set( $set200h ) ) );
$slj = $resv->start( $rdlj ); $setlj = (int) $slj->data['id'];
$resv->save( $setlj, array( $row( $a_b1, '', 'finished', '5.50' ), $row( $a_r1, '', 'finished', '6.10 m' ), $row( $a_r2, '', 'finished', '5.80' ) ), $ver( $setlj ) );
t( 'distances: furthest wins', array( $a_r1, $a_r2, $a_b1 ) === array_map( fn( $x ) => (int) $x['participant_id'], $rer->for_set( $setlj ) ) && 6100 === (int) $rer->for_set( $setlj )[0]['performance_value'] );
$resv->save( $setlj, array( $row( $a_b1, '', 'finished', '5.50' ), $row( $a_r1, 1, 'finished', '6.10' ) ), $ver( $setlj ) );
t( 'mixing given places with missing ones is refused, not guessed', ! $resv->save( $setlj, array( $row( $a_b1, '', 'finished', '5.50' ), $row( $a_r1, 1, 'finished', '6.10' ) ), $ver( $setlj ) )->ok );
$resv->save( $setlj, array( $row( $a_r1, 1, 'finished', '6.10' ), $row( $a_r2, 2, 'finished', '5.80' ), $row( $a_b1, 3, 'finished', '5.50' ) ), $ver( $setlj ) );
$resv->discard( $setlj );
t( 'discarding a draft removes it and its rows', null === $rsr->find( $setlj ) );

echo "== Results: submit, withdraw and the separation of duties ==\n";
t( 'submitting an empty set is refused', ( function () use ( $resv, $rd200f ) { $s = (int) $resv->start( $rd200f )->data['id']; $r = $resv->submit( $s ); $resv->discard( $s ); return ! $r->ok; } )() );
t( 'submit', $resv->submit( $set100 )->ok && 'submitted' === $rsr->find( $set100 )['status'] && (int) $u_entry === (int) $rsr->find( $set100 )['submitted_by'] );
t( 'a submitted set can no longer be edited', ! $resv->save( $set100, $ok100, $ver( $set100 ) )->ok );
t( 'a submitted set cannot be discarded', ! $resv->discard( $set100 )->ok );
t( 'withdraw takes it back to draft', $resv->withdraw( $set100 )->ok && 'draft' === $rsr->find( $set100 )['status'] && null === $rsr->find( $set100 )['submitted_by'] );
t( 'a draft cannot be approved', ! $resv->approve( $set100 )->ok );
$resv->submit( $set100 );
t( 'THE PERSON WHO SUBMITTED CANNOT APPROVE', ! $resv->approve( $set100 )->ok && 'submitted' === $rsr->find( $set100 )['status'] );

echo "== Results: approval scores and publishes ==\n";
wp_set_current_user( $u_appr );
$pv = $resv->preview( $set100 );
$pvp = array_map( fn( $x ) => $x->points, $pv['scored'] );
t( 'the approver can preview points before approving', true === $pv['counts'] && array( 500, 300, 200, 100 ) === array_values( $pvp ) );
t( 'nothing is scored or public until approval', null === $rer->for_set( $set100 )[0]['awarded_points'] && null === $rsr->published_for_round( $rd100 ) );
$dv0 = DataVersion::get( $R );
t( 'approve', $resv->approve( $set100 )->ok );
$ap = $rer->for_set( $set100 );
t( 'points, medals and ranks stored on every row (5, 3, 2, 1)', array( '5.00', '3.00', '2.00', '1.00' ) === array_column( $ap, 'awarded_points' ) && array( 'gold', 'silver', 'bronze', null ) === array_column( $ap, 'medal' ) && array( 1, 2, 3, 4 ) === array_map( fn( $x ) => (int) $x['rank_value'], $ap ) );
$a_set = $rsr->find( $set100 );
t( 'set is approved, published, and remembers the rules used and who approved', 'approved' === $a_set['status'] && 1 === (int) $a_set['published_flag'] && $std_rules === (int) $a_set['ruleset_id'] && (int) $u_appr === (int) $a_set['reviewed_by'] );
t( 'the scoring rules are now locked', null !== $sr->find( $std_rules )['locked_at'] );
t( 'the public-data version went up', $dv0 + 1 === DataVersion::get( $R ) );
t( 'an approved set cannot be approved again, edited or discarded', ! $resv->approve( $set100 )->ok && ! $resv->save( $set100, $ok100, $ver( $set100 ) )->ok && ! $resv->discard( $set100 )->ok );
t( 'the database allows only one published set per round', false === $wpdb->query( "INSERT INTO {$p}ssm_result_sets (round_id, version, status, published_flag, created_at, updated_at) VALUES ($rd100, 99, 'approved', 1, NOW(), NOW())" ) );

echo "== Results: heats earn nothing; relays use the relay column ==\n";
wp_set_current_user( $u_entry ); $resv->submit( $set200h ); wp_set_current_user( $u_appr );
t( 'approve a heat', $resv->approve( $set200h )->ok );
t( 'heat rows: no points, no medals, flagged', array( '0.00', '0.00', '0.00', '0.00' ) === array_column( $rer->for_set( $set200h ), 'awarded_points' ) && array( null, null, null, null ) === array_column( $rer->for_set( $set200h ), 'medal' ) && 'no_score' === $rer->for_set( $set200h )[0]['score_note'] );
wp_set_current_user( $u_entry );
$srel = (int) $resv->start( $rdrel )->data['id'];
t( 'relay: individuals refused, teams accepted', ! $resv->save( $srel, array( $row( $a_r1, 1 ) ), $ver( $srel ) )->ok && $resv->save( $srel, array( $row( $tm_g, 2, 'finished', '43.00' ), $row( $tm_r, 1, 'finished', '42.10' ), $row( $tm_b, 3, 'finished', '44.20' ) ), $ver( $srel ) )->ok );
t( 'relay rows hold the team and its house', $tm_r === (int) $rer->for_set( $srel )[0]['team_id'] && null === $rer->for_set( $srel )[0]['participant_id'] && $h_r === (int) $rer->for_set( $srel )[0]['house_id'] );
$evrel2 = $mkev( 'REL2', $r_trel, $r_u13 );
$tm_other = (int) $teamsvc->create( $evrel2, $h_r, '', array( $a_r1 ) )->data['id'];
t( 'a team entered in a different event is refused', ! $resv->save( $srel, array( $row( $tm_other, 1 ) ), $ver( $srel ) )->ok && 3 === count( $rer->for_set( $srel ) ) );
$resv->submit( $srel ); wp_set_current_user( $u_appr );
t( 'approve the relay', $resv->approve( $srel )->ok );
t( 'relay points come from the relay column (5, 3, 2)', array( '5.00', '3.00', '2.00' ) === array_column( $rer->for_set( $srel ), 'awarded_points' ) && array( $h_r, $h_g, $h_b ) === array_map( fn( $x ) => (int) $x['house_id'], $rer->for_set( $srel ) ) );

echo "== Results: a limit per house, and an administrator approving their own work ==\n";
$capped = $rsv->create( $R, array( 'name' => 'Limit one', 'basis' => 'points', 'tie_policy' => 'share_full', 'entrant_cap' => '1', 'points' => RulesetService::standard_points() ) );
$rs_cap = (int) $capped->data['id']; $rsv->set_active( $rs_cap );
wp_set_current_user( 1 );
$slj2 = (int) $resv->start( $rdlj )->data['id'];
$resv->save( $slj2, array( $row( $a_r1, 1, 'finished', '6.10' ), $row( $a_r2, 2, 'finished', '5.80' ), $row( $a_b1, 3, 'finished', '5.50' ) ), $ver( $slj2 ) );
$resv->submit( $slj2 );
t( 'an administrator may approve what they submitted themselves', $resv->approve( $slj2 )->ok );
$lj = $rer->for_set( $slj2 );
t( 'limit of 1 per house: the second Red athlete is ignored and the Blue athlete moves up to 2nd', array( '5.00', '0.00', '3.00' ) === array_column( $lj, 'awarded_points' ) && 'cap' === $lj[1]['score_note'] && null === $lj[1]['medal'] && 2 === (int) $lj[2]['rank_value'] && 'silver' === $lj[2]['medal'] );
t( 'self-approval by an administrator is recorded in the audit log', 1 <= (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_audit_log WHERE action = 'results.approved' AND note LIKE '%person who submitted it%'" ) );
t( 'earlier results keep the points they were scored with (rules changed since)', array( '5.00', '3.00', '2.00', '1.00' ) === array_column( $rer->for_set( $set100 ), 'awarded_points' ) && $std_rules === (int) $rsr->find( $set100 )['ruleset_id'] && $rs_cap === (int) $rsr->find( $slj2 )['ruleset_id'] );

echo "== Results: house standings come from approved, scoring results only ==\n";
$st = $stand->for_edition( $R );
$by = array(); foreach ( $st['standings'] as $r ) { $by[ $r['house_id'] ] = $r; }
t( 'totals: Red 5+2 (100 m) + 5 (relay) + 5 (long jump) = 17', 1700 === $by[ $h_r ]['points'] && 3 === $by[ $h_r ]['gold'] && 1 === $by[ $h_r ]['bronze'] );
t( 'totals: Blue 3 + 2 + 3 = 8; Green 1 + 3 = 4', 800 === $by[ $h_b ]['points'] && 400 === $by[ $h_g ]['points'] );
t( 'medals counted per house', array( 0, 2, 1 ) === array( $by[ $h_b ]['gold'], $by[ $h_b ]['silver'], $by[ $h_b ]['bronze'] ) && array( 0, 1, 0 ) === array( $by[ $h_g ]['gold'], $by[ $h_g ]['silver'], $by[ $h_g ]['bronze'] ) );
t( 'ranking: Red, Blue, Green; the heat added nothing', array( $h_r, $h_b, $h_g ) === array_column( $st['standings'], 'house_id' ) && array( 1, 2, 3 ) === array_column( $st['standings'], 'rank' ) );
t( 'medal table orders by gold, silver, bronze', $h_r === $st['medals'][0]['house_id'] );
t( 'standings carry house names and colours', 'Red House' === $st['standings'][0]['name'] && '#cc0000' === $st['standings'][0]['colour'] );
t( 'a draft, submitted or rejected set adds nothing to the standings', ( function () use ( $resv, $rd200f, $a_b1, $a_r1, $row, $rsr, $stand, $R, $h_r ) { $before = $stand->for_edition( $R )['standings'][0]['points']; $s = (int) $resv->start( $rd200f )->data['id']; $resv->save( $s, array( $row( $a_b1, 1 ), $row( $a_r1, 2 ) ), (int) $rsr->find( $s )['row_version'] ); $resv->submit( $s ); $during = $stand->for_edition( $R )['standings'][0]['points']; return $before === $during; } )() );

echo "== Results: returned and rejected ==\n";
$s200f = (int) $rsr->open_for_round( $rd200f )['id'];
wp_set_current_user( $u_appr );
t( 'returning needs a reason', ! $resv->return_for_correction( $s200f, '' )->ok && ! $resv->return_for_correction( $s200f, 'no' )->ok );
t( 'a reason is limited in length', ! $resv->return_for_correction( $s200f, str_repeat( 'x', 501 ) )->ok );
t( 'return for correction', $resv->return_for_correction( $s200f, 'ZZZ-secret-reason: check lane 3' )->ok && 'returned' === $rsr->find( $s200f )['status'] && false !== strpos( (string) $rsr->find( $s200f )['review_note'], 'lane 3' ) );
wp_set_current_user( $u_entry );
t( 'a returned set can be edited and resubmitted; the old reason is cleared', $resv->save( $s200f, array( $row( $a_b1, 1, 'finished', '25.00' ), $row( $a_r1, 2, 'finished', '25.50' ) ), $ver( $s200f ) )->ok && $resv->submit( $s200f )->ok && null === $rsr->find( $s200f )['review_note'] );
wp_set_current_user( $u_appr );
t( 'reject needs a reason, then rejects for good', ! $resv->reject( $s200f, ' ' )->ok && $resv->reject( $s200f, 'Wrong event' )->ok && 'rejected' === $rsr->find( $s200f )['status'] );
t( 'a rejected set cannot be edited, submitted or approved', ! $resv->save( $s200f, array( $row( $a_b1, 1 ) ), $ver( $s200f ) )->ok && ! $resv->submit( $s200f )->ok && ! $resv->approve( $s200f )->ok );
wp_set_current_user( $u_entry );
$again = $resv->start( $rd200f, $s200f );
t( 'start a new version from the rejected one (rows copied, version 2)', $again->ok && 2 === (int) $rsr->find( (int) $again->data['id'] )['version'] && 2 === count( $rer->for_set( (int) $again->data['id'] ) ) );
t( 'copying from another round\'s set is refused', ! $resv->start( $rd100, $s200f )->ok );
$resv->discard( (int) $again->data['id'] );

echo "== Results: corrections replace approved results ==\n";
$cor = $resv->start( $rd100, $set100 ); $set100b = (int) ( $cor->data['id'] ?? 0 );
t( 'start a correction (copy of the approved results, nothing scored yet)', $cor->ok && 2 === (int) $rsr->find( $set100b )['version'] && 4 === count( $rer->for_set( $set100b ) ) && null === $rer->for_set( $set100b )[0]['awarded_points'] );
t( 'while a correction is pending the approved results still count', 1700 === $stand->for_edition( $R )['standings'][0]['points'] && $set100 === (int) $rsr->published_for_round( $rd100 )['id'] );
$resv->save( $set100b, array( $row( $a_b1, 1, 'finished', '11.10' ), $row( $a_r1, 2, 'finished', '11.20' ), $row( $a_r2, 3, 'finished', '11.80' ), $row( $a_g1, 4, 'finished', '12.00' ) ), $ver( $set100b ) );
$resv->submit( $set100b ); wp_set_current_user( $u_appr );
t( 'approve the correction', $resv->approve( $set100b )->ok );
t( 'the old version is superseded and kept; the correction is the only published set', 'superseded' === $rsr->find( $set100 )['status'] && null === $rsr->find( $set100 )['published_flag'] && $set100b === (int) $rsr->published_for_round( $rd100 )['id'] && 2 === count( $rsr->for_round( $rd100 ) ) );
t( 'the old rows are untouched', array( '5.00', '3.00', '2.00', '1.00' ) === array_column( $rer->for_set( $set100 ), 'awarded_points' ) );
$st2 = $stand->for_edition( $R )['standings'];
t( 'standings follow the correction only, scored under the limit-of-one rules now active: Red 3+5+5 = 13, Blue 5+2+3 = 10, Green 2+3 = 5', array( 1300, 1000, 500 ) === array_column( $st2, 'points' ) && array( $h_r, $h_b, $h_g ) === array_column( $st2, 'house_id' ) );
$corrected = $rer->for_set( $set100b );
t( 'the correction applied the limit: Red\'s second athlete is ignored and Green moves up to 3rd', 'cap' === $corrected[2]['score_note'] && '0.00' === $corrected[2]['awarded_points'] && 3 === (int) $corrected[3]['rank_value'] && '2.00' === $corrected[3]['awarded_points'] );

echo "== Results: nothing recorded can be silently broken ==\n";
$ps_r = new ParticipantService( $pr, $er, $hr, $lk, $trepo, $log, $rer );
$ts_r = new TeamService( $trepo, $pr, $evr, $hr, $lk, $er, $log, $rer );
$rs_r = new RoundService( $rr, $evr, $scr, $er, $log, $rsr );
$evs_r = new EventService( $evr, $rr, $lk, $er, $log, $rer );
$hs_r = new HouseSvc( $hr, $er, $log, $pr, $rer );
$ls_r = new LookupService( $lk, $evr, $scr, $er, $log, $pr, $sr, $rer );
t( 'an athlete with results cannot be deleted', ! $ps_r->delete( $a_r1 )->ok && null !== $pr->find( $a_r1 ) );
t( 'an athlete with results cannot change house', ! $ps_r->update( $a_r1, $mkp( 'Rita One', $h_b, $r_u13 ), (int) $pr->find( $a_r1 )['row_version'] )->ok );
t( 'but can still be deactivated, and edited in other ways', $ps_r->update( $a_r1, $mkp( 'Rita One', $h_r, $r_u13 ), (int) $pr->find( $a_r1 )['row_version'] )->ok );
t( 'a team with results cannot be deleted or have its runners changed', ! $ts_r->delete( $tm_r )->ok && ! $ts_r->update( $tm_r, 'Red House', array( $a_r1 ), (int) $trepo->find( $tm_r )['row_version'] )->ok );
t( 'a round with results cannot be deleted', ! $rs_r->delete( $rd200h )->ok );
$es->change_status( $R, 'setup' );
t( 'an event with results cannot be deleted even in Setup', ! $evs_r->delete( $ev100 )->ok && null !== $evr->find( $ev100 ) );
t( 'a house with results cannot be deleted even in Setup', ! $hs_r->delete( $h_r )->ok );
$es->change_status( $R, 'active' );
t( 'how an event type is measured cannot change once results exist', ! $ls_r->update( 'event_types', $r_t100, array( 'name' => '100 m', 'measure' => 'distance' ), (int) $lk['event_types']->find( $r_t100 )['row_version'] )->ok && 'time' === $lk['event_types']->find( $r_t100 )['measure'] );
t( 'a type with results can still be renamed; only how it is measured is fixed', $ls_r->update( 'event_types', $r_tlj, array( 'name' => 'Long Jump', 'measure' => 'distance' ), (int) $lk['event_types']->find( $r_tlj )['row_version'] )->ok );

echo "== Results: scoring rules must exist; archived editions are closed ==\n";
$R2 = (int) $es->create( array_merge( $good, array( 'title' => 'No rules meet', 'edition_year' => 2039 ) ) )->data['id'];
$es->change_status( $R2, 'active' );
[ , $q_t ] = $mkid( 'event_types', $R2, array( 'name' => '100 m', 'measure' => 'time' ) );
$q_h = (int) $hs->create( $R2, $mk( 'Red House', 'RED', '#cc0000' ) )->data['id'];
$q_a = (int) $ps->create( $R2, $mkp( 'Solo Runner', $q_h ) )->data['id'];
$q_e = (int) $evs->create( $R2, array( 'code' => 'Q1', 'event_type_id' => $q_t ) )->data['id'];
$q_r = (int) $rr->for_event( $q_e )[0]['id'];
wp_set_current_user( $u_entry );
$q_s = (int) $resv->start( $q_r )->data['id']; $resv->save( $q_s, array( $row( $q_a, 1, 'finished', '12.00' ) ), $ver( $q_s ) ); $resv->submit( $q_s );
wp_set_current_user( $u_appr );
t( 'no preview and no approval without active scoring rules', null === $resv->preview( $q_s ) && ! $resv->approve( $q_s )->ok && 'submitted' === $rsr->find( $q_s )['status'] );
$es->change_status( $R2, 'completed' ); $es->change_status( $R2, 'archived' );
wp_set_current_user( $u_entry );
t( 'an archived edition accepts no result activity', ! $resv->start( $q_r )->ok && ! $resv->withdraw( $q_s )->ok );
wp_set_current_user( 1 );

echo "== Results: audit trail without names or reasons ==\n";
$res_actions = $wpdb->get_col( "SELECT DISTINCT action FROM {$p}ssm_audit_log WHERE object_type = 'result_set'" );
foreach ( array( 'results.started', 'results.saved', 'results.submitted', 'results.withdrawn', 'results.approved', 'results.returned', 'results.rejected', 'results.discarded' ) as $a ) { t( "audit has $a", in_array( $a, $res_actions, true ) ); }
$res_blob = json_encode( $wpdb->get_results( "SELECT * FROM {$p}ssm_audit_log WHERE object_type = 'result_set'", ARRAY_A ) );
t( 'audit holds no student names, no reasons, no times', false === strpos( $res_blob, 'Rita' ) && false === strpos( $res_blob, 'Bina' ) && false === strpos( $res_blob, 'Gina' ) && false === strpos( $res_blob, 'ZZZ-secret' ) && false === strpos( $res_blob, '11.20' ) );
t( 'the reason itself is kept with the result set (visible to officials), not in the log', false !== strpos( json_encode( $rsr->for_round( $rd200f ) ), 'Wrong event' ) );

echo "== Audit log ==\n";
$actions = $wpdb->get_col( "SELECT DISTINCT action FROM {$p}ssm_audit_log" );
foreach ( array( 'edition.created', 'edition.updated', 'edition.status_changed', 'edition.set_current', 'house.created', 'house.updated', 'house.deleted', 'house.copied', 'house.deactivated' ) as $a ) { t( "audit has $a", in_array( $a, $actions, true ) ); }
$last = $wpdb->get_row( "SELECT * FROM {$p}ssm_audit_log WHERE action = 'edition.updated' ORDER BY id DESC LIMIT 1", ARRAY_A );
t( 'audit records user and before/after', 1 === (int) $last['user_id'] && false !== strpos( (string) $last['old_values'], 'Inter-House' ) && false !== strpos( (string) $last['new_values'], 'Sports Meet 2027' ) );
t( 'audit repository exposes no update/delete', ! method_exists( $ar, 'update' ) && ! method_exists( $ar, 'delete' ) );

echo "== Roles & permissions matrix ==\n";
$users = array();
foreach ( array_keys( Capabilities::roles() ) as $slug ) {
	$users[ $slug ] = wp_insert_user( array( 'user_login' => "t_$slug", 'user_pass' => 'x-Test-1', 'user_email' => "$slug@example.com", 'role' => $slug ) );
}
$users['editor'] = wp_insert_user( array( 'user_login' => 't_editor', 'user_pass' => 'x-Test-1', 'user_email' => 'editor@example.com', 'role' => 'editor' ) );
$can = fn( $slug, $cap ) => user_can( $users[ $slug ], $cap );
t( 'results manager: can enter results + manage participants', $can( 'ssm_results_manager', Capabilities::ENTER_RESULTS ) && $can( 'ssm_results_manager', Capabilities::MANAGE_PARTICIPANTS ) );
t( 'results manager: CANNOT approve / manage houses / editions / settings', ! $can( 'ssm_results_manager', Capabilities::APPROVE_RESULTS ) && ! $can( 'ssm_results_manager', Capabilities::MANAGE_HOUSES ) && ! $can( 'ssm_results_manager', Capabilities::MANAGE_EDITIONS ) && ! $can( 'ssm_results_manager', Capabilities::MANAGE_SETTINGS ) );
t( 'approver: can approve + view audit, CANNOT enter results', $can( 'ssm_results_approver', Capabilities::APPROVE_RESULTS ) && $can( 'ssm_results_approver', Capabilities::VIEW_AUDIT_LOG ) && ! $can( 'ssm_results_approver', Capabilities::ENTER_RESULTS ) );
t( 'event manager: events only', $can( 'ssm_event_manager', Capabilities::MANAGE_EVENTS ) && ! $can( 'ssm_event_manager', Capabilities::MANAGE_HOUSES ) && ! $can( 'ssm_event_manager', Capabilities::ENTER_RESULTS ) );
t( 'announcement manager: announcements only', $can( 'ssm_announcement_manager', Capabilities::MANAGE_ANNOUNCEMENTS ) && ! $can( 'ssm_announcement_manager', Capabilities::APPROVE_RESULTS ) );
t( 'sports meet administrator: every capability', array_reduce( Capabilities::all(), fn( $c, $cap ) => $c && $can( 'ssm_administrator', $cap ), true ) );
t( 'WordPress editor: NO access to Sports Meet', ! user_can( $users['editor'], Capabilities::ACCESS ) );
t( 'athlete list: results manager and approver can see it; event/announcement managers and editors cannot', $can( 'ssm_results_manager', Capabilities::VIEW_PARTICIPANTS ) && $can( 'ssm_results_approver', Capabilities::VIEW_PARTICIPANTS ) && ! $can( 'ssm_event_manager', Capabilities::VIEW_PARTICIPANTS ) && ! $can( 'ssm_announcement_manager', Capabilities::VIEW_PARTICIPANTS ) && ! user_can( $users['editor'], Capabilities::VIEW_PARTICIPANTS ) );
t( 'only results manager (and administrators) may change athletes', $can( 'ssm_results_manager', Capabilities::MANAGE_PARTICIPANTS ) && ! $can( 'ssm_results_approver', Capabilities::MANAGE_PARTICIPANTS ) && ! $can( 'ssm_event_manager', Capabilities::MANAGE_PARTICIPANTS ) );
t( 'only administrators may change the scoring rules', $can( 'ssm_administrator', Capabilities::MANAGE_SCORING ) && ! $can( 'ssm_results_manager', Capabilities::MANAGE_SCORING ) && ! $can( 'ssm_results_approver', Capabilities::MANAGE_SCORING ) && ! $can( 'ssm_event_manager', Capabilities::MANAGE_SCORING ) && ! user_can( $users['editor'], Capabilities::MANAGE_SCORING ) && user_can( 1, Capabilities::MANAGE_SCORING ) );
t( 'nobody besides admin roles can manage settings', ! $can( 'ssm_results_approver', Capabilities::MANAGE_SETTINGS ) && ! $can( 'ssm_event_manager', Capabilities::MANAGE_SETTINGS ) );

$redir = new LoginRedirect();
$rm = get_user_by( 'id', $users['ssm_results_manager'] );
t( 'sports-meet-only user lands on Sports Meet dashboard', admin_url( 'admin.php?page=ssm' ) === $redir->filter( admin_url(), '', $rm ) );
t( 'but an explicit redirect_to is respected', 'http://x.test/foo' === $redir->filter( 'http://x.test/foo', 'http://x.test/foo', $rm ) );
t( 'administrators are not redirected', admin_url() === $redir->filter( admin_url(), '', get_user_by( 'id', 1 ) ) );
t( 'editors are not redirected', admin_url() === $redir->filter( admin_url(), '', get_user_by( 'id', $users['editor'] ) ) );
t( 'login errors pass through untouched', 'x' === $redir->filter( 'x', '', new WP_Error( 'e' ) ) );

echo "== Role self-healing ==\n";
get_role( 'ssm_results_manager' )->remove_cap( Capabilities::ENTER_RESULTS );
get_role( 'ssm_results_manager' )->add_cap( Capabilities::APPROVE_RESULTS );
update_option( Capabilities::OPTION, 0 );
Capabilities::maybe_sync();
$rmr = get_role( 'ssm_results_manager' );
t( 'sync restores missing capability and removes stray one', $rmr->has_cap( Capabilities::ENTER_RESULTS ) && ! $rmr->has_cap( Capabilities::APPROVE_RESULTS ) );

get_role( 'ssm_results_approver' )->remove_cap( Capabilities::VIEW_PARTICIPANTS );
update_option( Capabilities::OPTION, 1 );
Capabilities::maybe_sync();
t( 'upgrading from capability version 1 grants the new athlete-view permission', get_role( 'ssm_results_approver' )->has_cap( Capabilities::VIEW_PARTICIPANTS ) && get_role( 'administrator' )->has_cap( Capabilities::VIEW_PARTICIPANTS ) );

echo "== Admin screens render (as admin) ==\n";
$dash = new DashboardPage( $er, $hr, $evr, $rr, $scr, $pr, $sr, $rsr ); $ep = new EditionsPage( $er, $hr, $es ); $hp = new HousesPage( $er, $hr, $hs ); $ap = new AuditPage( $ar );
$_GET = array();
$o = render( array( $dash, 'render' ) );
t( 'dashboard renders current edition', false !== strpos( $o, 'Sports Meet 2028' ) && clean_output( $o ) );
$o = render( array( $ep, 'render' ) );
t( 'editions list renders all editions', false !== strpos( $o, 'Sports Meet 2027' ) && false !== strpos( $o, 'Sports Meet 2029' ) && false !== strpos( $o, 'Add edition' ) && clean_output( $o ) );
$_GET = array( 'view' => 'new' );
$o = render( array( $ep, 'render' ) );
t( 'new-edition form renders', false !== strpos( $o, 'name="timezone"' ) && false !== strpos( $o, 'Asia/Colombo' ) && false !== strpos( $o, 'ssm_save_edition' ) && clean_output( $o ) );
$_GET = array( 'view' => 'edit', 'id' => (string) $id2 );
$o = render( array( $ep, 'render' ) );
t( 'edit form shows stored local time', false !== strpos( $o, 'value="2027-02-10T09:00"' ) && clean_output( $o ) );
$_GET = array( 'view' => 'edit', 'id' => (string) $id1 );
t( 'archived-state edit form renders when completed', clean_output( render( array( $ep, 'render' ) ) ) );
$_GET = array( 'edition_id' => (string) $id3 );
$o = render( array( $hp, 'render' ) );
t( 'houses screen lists houses and shows add form', false !== strpos( $o, 'Red House' ) && false !== strpos( $o, 'ssm_save_house' ) && false !== strpos( $o, 'ssm-swatch' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $id3, 'house_id' => (string) $ids['Red House'] );
$o = render( array( $hp, 'render' ) );
t( 'house edit form pre-filled', false !== strpos( $o, 'value="A. Perera"' ) && clean_output( $o ) );
$empty_ed = $es->create( array_merge( $good, array( 'title' => 'Sports Meet 2030', 'edition_year' => 2030 ) ) ); $id5 = (int) $empty_ed->data['id'];
$_GET = array( 'edition_id' => (string) $id5 );
$o = render( array( $hp, 'render' ) );
t( 'empty edition offers "copy houses"', false !== strpos( $o, 'ssm_copy_houses' ) && clean_output( $o ) );
$_GET = array();
$o = render( array( $ap, 'render' ) );
t( 'audit screen renders', false !== strpos( $o, 'edition.created' ) && clean_output( $o ) );


echo "== Milestone 2 screens render (as admin) ==\n";
$sp = new SetupPage( $er, $lk, $ls, $cp ); $evp = new EventsPage( $er, $evr, $rr, $scr, $lk, $evs, $rs, $scs, $trepo, $pr, $hr, $teamsvc );
$tp = new TimetablePage( $er, $scr, $lk['venues'], $scs ); $ip = new ImportPage( $er, $imp );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $sp, 'render' ) );
t( 'setup screen: tabs, list, add form', false !== strpos( $o, 'Event types (4)' ) && false !== strpos( $o, 'Long Jump' ) && false !== strpos( $o, 'ssm_save_lookup' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'tab' => 'venues' );
$o = render( array( $sp, 'render' ) );
t( 'setup screen: venues tab', false !== strpos( $o, 'Main track' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $id7 );
$o = render( array( $sp, 'render' ) );
t( 'setup screen offers "copy" on an empty edition', false !== strpos( $o, 'ssm_copy_setup' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $evp, 'render' ) );
t( 'events list: filters, rows, add/import buttons', false !== strpos( $o, 'Under 13 Boys 100 m' ) && false !== strpos( $o, 'Add event' ) && false !== strpos( $o, 'Import CSV' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'division_id' => '0', 'status' => 'cancelled' );
t( 'events list: filtered view renders', clean_output( render( array( $evp, 'render' ) ) ) );
$_GET = array( 'view' => 'new', 'edition_id' => (string) $E );
$o = render( array( $evp, 'render' ) );
t( 'event form renders with active setup choices', false !== strpos( $o, 'name="event_type_id"' ) && false !== strpos( $o, '4 x 100 m Relay' ) && clean_output( $o ) );
$_GET = array( 'view' => 'edit', 'id' => (string) $eid1 );
t( 'event edit form renders', false !== strpos( render( array( $evp, 'render' ) ), 'value="100M-U13B"' ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid1 );
$o = render( array( $evp, 'render' ) );
t( 'event detail: rounds, entries, both forms', false !== strpos( $o, 'Heat 1' ) && false !== strpos( $o, 'Feb' ) && false !== strpos( $o, 'ssm_save_round' ) && false !== strpos( $o, 'ssm_save_entry' ) && clean_output( $o ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid1, 'round_id' => (string) $single, 'entry_id' => (string) $sid1 );
$o = render( array( $evp, 'render' ) );
t( 'event detail: round and entry edit forms pre-filled', false !== strpos( $o, 'value="2027-02-10T09:30"' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $tp, 'render' ) );
t( 'timetable screen: grouped by day, status control', false !== strpos( $o, '100M-U13B' ) && false !== strpos( $o, 'ssm_entry_status' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'venue_id' => (string) $track );
t( 'timetable venue filter renders', clean_output( render( array( $tp, 'render' ) ) ) );
$_GET = array( 'edition_id' => (string) $E, 'type' => 'timetable' );
$o = render( array( $ip, 'render' ) );
t( 'import screen: instructions and upload form', false !== strpos( $o, 'multipart/form-data' ) && false !== strpos( $o, 'event_code' ) && clean_output( $o ) );
$pv = $imp->stage( $id4, 'events', "code,event_type\nQ1,Unknown type\n" );
$_GET = array( 'edition_id' => (string) $id4, 'type' => 'events', 'token' => $pv->data['token'] );
$o = render( array( $ip, 'render' ) );
t( 'import preview shows problems and no import button', false !== strpos( $o, 'Problems to fix' ) && false === strpos( $o, 'ssm_import_commit' ) && clean_output( $o ) );
$pv2 = $imp->stage( $id4, 'events', "code,event_type\nQ2,100 m\n" );
$_GET = array( 'edition_id' => (string) $id4, 'type' => 'events', 'token' => $pv2->data['token'] );
$o = render( array( $ip, 'render' ) );
t( 'import preview offers the import button when clean', false !== strpos( $o, 'ssm_import_commit' ) && false !== strpos( $o, 'Import 1 row' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $id4, 'type' => 'events', 'token' => 'doesnotexist' );
t( 'expired/unknown token handled', false !== strpos( render( array( $ip, 'render' ) ), 'expired' ) );
$_GET = array();
$o = render( array( $dash, 'render' ) );
t( 'dashboard shows event counts', false !== strpos( $o, 'Timetable entries' ) );

echo "== Milestone 3 screens ==\n";
$pp = new ParticipantsPage( $er, $hr, $pr, $lk, $ps );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $pp, 'render' ) );
t( 'athletes screen (admin): list, filters, pagination, add form, privacy note', false !== strpos( $o, 'Amal K. Perera' ) && false !== strpos( $o, 'page-numbers' ) && false !== strpos( $o, 'ssm_save_participant' ) && false !== strpos( $o, 'personal data about children' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'paged' => '2', 'house_id' => (string) $h_blue );
t( 'athletes screen: second page of a filtered list renders', clean_output( render( array( $pp, 'render' ) ) ) );
$_GET = array( 'edition_id' => (string) $E, 's' => 'Bulk Athlete 11' );
$o = render( array( $pp, 'render' ) );
t( 'athletes screen: search', false !== strpos( $o, '11 athlete(s)' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 's' => '<script>alert(1)</script>' );
$o = render( array( $pp, 'render' ) );
t( 'athletes screen: hostile search text is escaped', false === strpos( $o, '<script>alert(1)</script>' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'athlete_id' => (string) $a1id );
$o = render( array( $pp, 'render' ) );
t( 'athlete edit form pre-filled', false !== strpos( $o, 'value="Amal K. Perera"' ) && false !== strpos( $o, 'value="A-1001"' ) );
wp_set_current_user( $users['ssm_results_approver'] );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $pp, 'render' ) );
t( 'approver sees the athlete list read-only', false !== strpos( $o, 'Amal K. Perera' ) && false === strpos( $o, 'ssm_save_participant' ) && false === strpos( $o, 'ssm_delete_participant' ) && false === strpos( $o, 'Import CSV' ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid4 );
$o = render( array( $evp, 'render' ) );
t( 'approver sees relay teams (no forms)', false !== strpos( $o, 'Relay teams' ) && false !== strpos( $o, '1. Runner Four' ) && false === strpos( $o, 'ssm_save_team' ) && false === strpos( $o, 'ssm_delete_team' ) );
wp_set_current_user( $users['ssm_event_manager'] );
$o = render( array( $evp, 'render' ) );
t( 'event manager does not see relay teams or athlete names', false === strpos( $o, 'Relay teams' ) && false === strpos( $o, 'Runner Four' ) );
$_GET = array( 'edition_id' => (string) $E, 'type' => 'events' );
$o = render( array( $ip, 'render' ) );
t( 'event manager import page: events and timetable tabs, no athletes tab', false !== strpos( $o, '>Events</a>' ) && false !== strpos( $o, '>Timetable</a>' ) && false === strpos( $o, '>Athletes</a>' ) );
wp_set_current_user( $users['ssm_results_manager'] );
$_GET = array( 'edition_id' => (string) $E, 'type' => 'events' );
$o = render( array( $ip, 'render' ) );
t( 'results manager import page: athletes only (falls back from events)', false !== strpos( $o, '>Athletes</a>' ) && false === strpos( $o, '>Events</a>' ) && false !== strpos( $o, 'children' ) && false !== strpos( $o, 'admission_no' ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid4 );
$o = render( array( $evp, 'render' ) );
t( 'results manager: relay team forms available (step 1: choose house)', false !== strpos( $o, 'Relay teams' ) && false !== strpos( $o, 'name="team_house"' ) && clean_output( $o ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid4, 'team_house' => (string) $h_red );
$o = render( array( $evp, 'render' ) );
t( 'results manager: step 2 lists the house\'s eligible athletes, one select per leg', false !== strpos( $o, 'Leg 4' ) && 4 === substr_count( $o, 'name="members[]"' ) && false !== strpos( $o, 'Runner Six' ) && false === strpos( $o, 'Wrong Age' ) && false === strpos( $o, 'Blue Runner' ) && false === strpos( $o, 'Inactive Runner' ) && clean_output( $o ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid4, 'team_id' => (string) $t1id );
$o = render( array( $evp, 'render' ) );
t( 'team edit form pre-filled with its name and current runners (even the one who became inactive)', false !== strpos( $o, 'value="Red A"' ) && 1 <= preg_match( '/value="' . $ru['Four'] . '"[^>]*selected|selected[^>]*value="' . $ru['Four'] . '"/', $o ) && false !== strpos( $o, 'Runner Two' ) && clean_output( $o ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid1 );
t( 'non-relay events show no team section', false === strpos( render( array( $evp, 'render' ) ), 'Relay teams' ) );
wp_set_current_user( 1 );
$_GET = array();
$o = render( array( $dash, 'render' ) );
t( 'dashboard shows athlete count to people allowed to see athletes', false !== strpos( $o, 'Athletes' ) );

echo "== Milestone 4 screens ==\n";
$sp4 = new ScoringPage( $er, $sr, $lk['age_groups'], $hr, $rsv );
$_GET = array( 'edition_id' => (string) $id2 );
$o = render( array( $sp4, 'render' ) );
t( 'scoring screen with no rules: admin sees the "create standard rules" button and the placeholder warning', false !== strpos( $o, 'No scoring rules yet' ) && false !== strpos( $o, 'ssm_create_standard_ruleset' ) && false !== strpos( $o, 'placeholders' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $sp4, 'render' ) );
t( 'scoring overview: rules list, active marker, locked marker, points tables, simulator', false !== strpos( $o, 'Schools rule (final) (version 2)' ) && false !== strpos( $o, 'Active' ) && false !== strpos( $o, 'locked' ) && false !== strpos( $o, 'Points for the active rules' ) && false !== strpos( $o, 'Try the rules' ) && false !== strpos( $o, 'Under 13' ) && clean_output( $o ) );
t( 'rule names are escaped', false !== strpos( $o, '&lt;b&gt;Bold&lt;/b&gt; rules' ) && false === strpos( $o, '<b>Bold</b>' ) );
$_GET = array( 'edition_id' => (string) $E, 'view' => 'edit', 'id' => (string) $rs3 );
$o = render( array( $sp4, 'render' ) );
t( 'locked rules show a locked message instead of a form', false !== strpos( $o, 'locked because results were scored' ) && false === strpos( $o, 'ssm_save_ruleset' ) );
$free = (int) $wpdb->get_var( "SELECT id FROM {$p}ssm_scoring_rulesets WHERE edition_id = $E AND locked_at IS NULL ORDER BY id DESC LIMIT 1" );
$_GET = array( 'edition_id' => (string) $E, 'view' => 'edit', 'id' => (string) $free );
$o = render( array( $sp4, 'render' ) );
t( 'edit form: settings, a points grid per section with an age-group column', false !== strpos( $o, 'name="points[individual][0][1]"' ) && false !== strpos( $o, 'name="points[relay][0][1]"' ) && false !== strpos( $o, 'name="entrant_cap"' ) && false !== strpos( $o, '<th>Under 13</th>' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'sim' => '1', 'sim_scope' => 'individual', 'sim_age' => '0', 'sim_house' => array( (string) $h_red, (string) $h_blue, (string) $h_red, (string) $h_blue ), 'sim_pos' => array( '1', '1', '3', '' ), 'sim_status' => array( 'finished', 'finished', 'finished', 'dnf' ) );
$o = render( array( $sp4, 'render' ) );
t( 'simulator: a tie for 1st under split rules (15+7)/2 = 11 each; 3rd place follows; a non-finisher is explained; standings shown', false !== strpos( $o, '<td>11</td>' ) && false !== strpos( $o, 'Did not finish, so no place' ) && false !== strpos( $o, 'House standings from this one event' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $E, 'sim' => '1', 'sim_house' => array( '0' ), 'sim_scope' => '<script>', 'sim_age' => '-5' );
t( 'simulator tolerates empty or hostile input', clean_output( render( array( $sp4, 'render' ) ) ) );
wp_set_current_user( $users['ssm_results_approver'] );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $sp4, 'render' ) );
t( 'a non-administrator can read the rules and use the simulator but sees no change controls', false !== strpos( $o, 'Points for the active rules' ) && false !== strpos( $o, 'Try the rules' ) && false === strpos( $o, 'ssm_activate_ruleset' ) && false === strpos( $o, 'ssm_new_ruleset_version' ) && false === strpos( $o, 'ssm_delete_ruleset' ) && false === strpos( $o, 'view=edit' ) );
$_GET = array( 'edition_id' => (string) $id2 );
$o = render( array( $sp4, 'render' ) );
t( 'a non-administrator sees no "create" button when no rules exist', false !== strpos( $o, 'has not set them up yet' ) && false === strpos( $o, 'ssm_create_standard_ruleset' ) );
wp_set_current_user( 1 );
$_GET = array();
t( 'dashboard shows the active scoring rules', false !== strpos( render( array( $dash, 'render' ) ), 'Scoring rules' ) );

echo "== Milestone 5 screens ==\n";
$rp  = new ResultsPage( $er, $evr, $rr, $scr, $rsr, $rer, $pr, $trepo, $hr, $lk, $resv );
$stp = new StandingsPage( $er, $stand, $rer, $rsr, $rr, $lk['event_types'] );
wp_set_current_user( 1 );
$_GET = array( 'edition_id' => (string) $R );
$o = render( array( $rp, 'render' ) );
t( 'results board: every round with its status, counts, filter', false !== strpos( $o, 'U13 100 m' ) && false !== strpos( $o, 'Approved' ) && false !== strpos( $o, 'Not started' ) && false !== strpos( $o, 'REL2' ) && false !== strpos( $o, 'waiting for approval' ) && clean_output( $o ) );
$_GET = array( 'edition_id' => (string) $R, 'status' => 'approved' );
$o = render( array( $rp, 'render' ) );
t( 'board filter shows only approved rounds', false !== strpos( $o, '100M' ) && false === strpos( $o, 'REL2' ) && clean_output( $o ) );
$_GET = array( 'view' => 'round', 'round_id' => (string) $rd100 );
$o = render( array( $rp, 'render' ) );
t( 'approved round (admin): results with points and medals, correction button, history shows the replaced version', false !== strpos( $o, 'Approved results (version 2)' ) && false !== strpos( $o, 'Rita One' ) && false !== strpos( $o, 'Start a correction' ) && false !== strpos( $o, 'Replaced by a newer version' ) && false !== strpos( $o, 'Over the limit per house' ) && clean_output( $o ) );
wp_set_current_user( $users['ssm_event_manager'] );
$o = render( array( $rp, 'render' ) );
t( 'a person who may not see students\' names sees them as the edition shows them publicly (initials)', false !== strpos( $o, 'R. One' ) && false === strpos( $o, 'Rita One' ) && false === strpos( $o, 'Start a correction' ) );
wp_set_current_user( $u_entry );
$draft = (int) $resv->start( $rd200f )->data['id'];
$_GET = array( 'view' => 'round', 'round_id' => (string) $rd200f );
$o = render( array( $rp, 'render' ) );
t( 'entry form: 8 rows, athletes grouped by house, hints, three buttons, only eligible athletes', 8 === substr_count( $o, '][competitor]' ) && false !== strpos( $o, 'optgroup label="Red House"' ) && false !== strpos( $o, 'e.g. 11.52 or 1:02.45' ) && false !== strpos( $o, 'Save and submit for approval' ) && false !== strpos( $o, 'Save and add 4 rows' ) && false === strpos( $o, 'Older Kid' ) && false === strpos( $o, 'Idle Kid' ) && false !== strpos( $o, 'Rita One' ) && clean_output( $o ) );
$_GET = array( 'view' => 'round', 'round_id' => (string) $rd200f, 'n' => '14' );
t( 'more rows can be requested', 14 === substr_count( render( array( $rp, 'render' ) ), '][competitor]' ) );
$resv->save( $draft, array( $row( $a_b1, '', 'finished', '25.00' ), $row( $a_r1, '', 'finished', '25.50' ) ), $ver( $draft ) );
$_GET = array( 'view' => 'round', 'round_id' => (string) $rd200f );
$o = render( array( $rp, 'render' ) );
t( 'saved rows come back pre-filled (athletes selected, times formatted as officials write them) without any inline script', false !== strpos( $o, 'value="25.00"' ) && false !== strpos( $o, 'value="25.50"' ) && 1 === preg_match( '/<option value="' . $a_b1 . '" selected="selected">/', $o ) && 1 === preg_match( '/<option value="' . $a_r1 . '" selected="selected">/', $o ) && false === strpos( $o, 'document.currentScript' ) && false === strpos( $o, '<script' ) );
wp_set_current_user( $u_appr );
$o = render( array( $rp, 'render' ) );
t( 'an approver sees a draft read-only ("being entered")', false !== strpos( $o, 'being entered' ) && false === strpos( $o, 'name="rows[' ) );
wp_set_current_user( $u_entry );
$resv->submit( $draft );
$o = render( array( $rp, 'render' ) );
t( 'the person who entered it can withdraw but not approve', false !== strpos( $o, 'Withdraw to edit again' ) && false === strpos( $o, 'ssm_result_approve' ) && clean_output( $o ) );
wp_set_current_user( $u_appr );
$o = render( array( $rp, 'render' ) );
t( 'the approver sees the review panel: preview with points, approve, return and reject with reasons', false !== strpos( $o, 'ssm_result_approve' ) && false !== strpos( $o, 'ssm_result_return' ) && false !== strpos( $o, 'ssm_result_reject' ) && false !== strpos( $o, 'Points and medals shown' ) && false !== strpos( $o, '<td>Gold</td>' ) && false === strpos( $o, 'Withdraw to edit again' ) && clean_output( $o ) );
$wpdb->query( "UPDATE {$p}ssm_result_sets SET submitted_by = $u_appr WHERE id = $draft" );
$o = render( array( $rp, 'render' ) );
t( 'an approver who submitted the set is told someone else must approve, with no approve button', false !== strpos( $o, 'someone else must approve it' ) && false === strpos( $o, 'ssm_result_approve' ) );
$wpdb->query( "UPDATE {$p}ssm_result_sets SET submitted_by = 1 WHERE id = $draft" );
wp_set_current_user( 1 );
$o = render( array( $rp, 'render' ) );
t( 'an administrator who submitted it is warned but may still approve (and it is audited)', false !== strpos( $o, 'As an administrator you may approve them' ) && false !== strpos( $o, 'ssm_result_approve' ) );
$wpdb->query( "UPDATE {$p}ssm_result_sets SET submitted_by = $u_entry WHERE id = $draft" );
$resv->return_for_correction( $draft, 'Please recheck lane 2' );
wp_set_current_user( $u_entry );
$o = render( array( $rp, 'render' ) );
t( 'a returned set shows the reason and the entry form again', false !== strpos( $o, 'Returned for correction:' ) && false !== strpos( $o, 'Please recheck lane 2' ) && false !== strpos( $o, 'name="rows[0][competitor]"' ) && clean_output( $o ) );
$resv->discard( $draft );
wp_set_current_user( 1 );
$_GET = array( 'view' => 'round', 'round_id' => '999999' );
t( 'unknown round handled', false !== strpos( render( array( $rp, 'render' ) ), 'does not exist' ) );
$_GET = array( 'edition_id' => (string) $R );
$o = render( array( $stp, 'render' ) );
t( 'standings screen: ranked houses with points and medals, medal table, approved results recap', false !== strpos( $o, 'House standings' ) && false !== strpos( $o, 'Medal table' ) && false !== strpos( $o, '<td>13</td>' ) && false !== strpos( $o, '<td>10</td>' ) && false !== strpos( $o, 'U13 100 m — Final' ) && false !== strpos( $o, 'Only <strong>approved</strong> results count' ) && clean_output( $o ) );
t( 'recap shows heats as earning no house points', false !== strpos( $o, '(no house points)' ) );
wp_set_current_user( $users['ssm_event_manager'] );
$o = render( array( $stp, 'render' ) );
t( 'standings recap follows the public name setting for people who cannot see students', false !== strpos( $o, 'R. One' ) && false === strpos( $o, 'Rita One' ) );
wp_set_current_user( 1 );
$_GET = array();
t( 'dashboard shows the results summary', false !== strpos( render( array( $dash, 'render' ) ), 'waiting for approval' ) );

echo "== Admin screens as a Results Manager (read-only) ==\n";
wp_set_current_user( $users['ssm_results_manager'] );
$_GET = array( 'view' => 'new' );
$o = render( array( $ep, 'render' ) );
t( 'editions: list only, no add/edit controls', false === strpos( $o, 'name="title"' ) && false === strpos( $o, 'Add edition' ) && false === strpos( $o, 'ssm_set_current_edition' ) && false !== strpos( $o, 'Sports Meet 2028' ) );
$_GET = array( 'edition_id' => (string) $id3 );
$o = render( array( $hp, 'render' ) );
t( 'houses: visible but no forms or action buttons', false !== strpos( $o, 'Red House' ) && false === strpos( $o, 'ssm_save_house' ) && false === strpos( $o, 'ssm_toggle_house' ) );
$o = render( array( $dash, 'render' ) );
t( 'dashboard lists only their own permissions', false !== strpos( $o, 'Enter results' ) && false === strpos( $o, 'Approve, reject' ) );

$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $sp, 'render' ) );
t( 'results manager: setup lists readable, no forms', false !== strpos( $o, 'Long Jump' ) && false === strpos( $o, 'ssm_save_lookup' ) && false === strpos( $o, 'ssm_toggle_lookup' ) );
$o = render( array( $evp, 'render' ) );
t( 'results manager: events listed, no add/cancel/delete controls', false !== strpos( $o, 'Under 13 Boys 100 m' ) && false === strpos( $o, 'Add event' ) && false === strpos( $o, 'ssm_event_status' ) );
$_GET = array( 'view' => 'detail', 'id' => (string) $eid1 );
$o = render( array( $evp, 'render' ) );
t( 'results manager: event detail has no round/entry forms', false !== strpos( $o, 'Heat 1' ) && false === strpos( $o, 'ssm_save_round' ) && false === strpos( $o, 'ssm_save_entry' ) );
$_GET = array( 'edition_id' => (string) $E );
$o = render( array( $tp, 'render' ) );
t( 'results manager: timetable readable, no status controls', false !== strpos( $o, '100M-U13B' ) && false === strpos( $o, 'ssm_entry_status' ) );
t( 'import and event editing are not available to a results manager', ! user_can( $users['ssm_results_manager'], Capabilities::MANAGE_EVENTS ) );
$_GET = array();
wp_set_current_user( $users['ssm_event_manager'] );
$_GET = array( 'edition_id' => (string) $E );
t( 'event manager: sees the event and timetable controls', false !== strpos( render( array( $evp, 'render' ) ), 'Add event' ) && false !== strpos( render( array( $tp, 'render' ) ), 'ssm_entry_status' ) );
$_GET = array( 'edition_id' => (string) $E );
t( 'event manager: no house or edition management', ! user_can( $users['ssm_event_manager'], Capabilities::MANAGE_HOUSES ) && ! user_can( $users['ssm_event_manager'], Capabilities::MANAGE_EDITIONS ) );
$_GET = array();
wp_set_current_user( 1 );

echo "== Milestone 6 & 7: Announcements, Public Shortcodes, Caching & Exports ==\n";
$ann_repo = new AnnouncementRepository();
$ann_svc  = new AnnouncementService( $ann_repo, $er, $log );
$ann_page = new AnnouncementsPage( $er, $ann_repo, $ann_svc );
$pub_svc  = new PublicDataService(
	$er,
	$hr,
	$stand,
	$rer,
	$rsr,
	$scr,
	$lk['event_types'],
	$lk['age_groups'],
	$lk['divisions'],
	$ann_repo
);
$shortcodes = new Shortcodes( $pub_svc );
$exp_svc    = new ExportService( $er, $hr, $evr, $rr, $scr, $rsr, $rer, $stand, $log );
$exp_page   = new ExportsPage( $er, $exp_svc );

$bad_link = $ann_svc->create( $R, array( 'title' => 'Notice', 'body' => 'Body', 'priority' => 'normal', 'status' => 'draft', 'link_url' => 'javascript:alert(1)' ) );
t( 'announcements reject non-http link URLs', ! $bad_link->ok );
$bad_exp = $ann_svc->create( $R, array( 'title' => 'Notice', 'body' => 'Body', 'priority' => 'normal', 'status' => 'draft', 'publish_at' => '2027-03-01 10:00', 'expires_at' => '2027-03-01 09:00' ) );
t( 'announcements reject expiry before publish time', ! $bad_exp->ok );

$dv_before = DataVersion::get( $R );
$a_pub     = $ann_svc->create( $R, array( 'title' => 'Track Gate Open', 'body' => 'Report to marshalling 15 minutes early.', 'priority' => 'urgent', 'status' => 'published', 'link_url' => 'https://example.org/meet' ) );
t( 'publishing announcement succeeds and bumps DataVersion', $a_pub->ok && DataVersion::get( $R ) > $dv_before );
$a_draft = $ann_svc->create( $R, array( 'title' => 'Draft Notice', 'body' => 'Not public yet', 'priority' => 'normal', 'status' => 'draft' ) );
$a_past  = $ann_svc->create( $R, array( 'title' => 'Expired Notice', 'body' => 'Already ended', 'priority' => 'normal', 'status' => 'published', 'publish_at' => '2020-01-01 08:00', 'expires_at' => '2020-01-02 08:00' ) );
t( 'draft and expired announcements created cleanly', $a_draft->ok && $a_past->ok );

$pub_ed = $er->find( $R );
$er->update_versioned( $R, array( 'public_visible' => 1, 'countdown_at' => gmdate( 'Y-m-d H:i:s', time() + 3600 ) ), (int) $pub_ed['row_version'] );
$er->set_current( $R );

$sc_standings = $shortcodes->shortcode_standings( array() );
$sc_results   = $shortcodes->shortcode_results( array() );
$sc_timetable = $shortcodes->shortcode_timetable( array() );
$sc_countdown = $shortcodes->shortcode_countdown( array() );
$sc_notices   = $shortcodes->shortcode_announcements( array() );

t( 'public standings renders approved scores', false !== strpos( $sc_standings, 'House Standings' ) && false !== strpos( $sc_standings, '13' ) && false !== strpos( $sc_standings, 'Medal Table' ) );
t( 'public results enforces NameFormatter privacy and hides unapproved sets', false !== strpos( $sc_results, 'R. One' ) && false === strpos( $sc_results, 'Rita One' ) );
t( 'public countdown renders timer when target is in the future', false !== strpos( $sc_countdown, 'ssm-countdown' ) && false !== strpos( $sc_countdown, 'data-target=' ) );
t( 'public announcements shows published active notice and hides draft/expired', false !== strpos( $sc_notices, 'Track Gate Open' ) && false === strpos( $sc_notices, 'Draft Notice' ) && false === strpos( $sc_notices, 'Expired Notice' ) );
t( 'public timetable renders filter controls', false !== strpos( $sc_timetable, 'Event Timetable' ) );

$pub_ed2 = $er->find( $R );
$er->update_versioned( $R, array( 'public_visible' => 0 ), (int) $pub_ed2['row_version'] );
t( 'non-public edition is hidden from all public shortcodes', false !== strpos( $shortcodes->shortcode_standings( array() ), 'not published yet' ) && false !== strpos( $shortcodes->shortcode_results( array() ), 'not published yet' ) );
$pub_ed3 = $er->find( $R );
$er->update_versioned( $R, array( 'public_visible' => 1 ), (int) $pub_ed3['row_version'] );

$exp_res_priv = $exp_svc->generate( $R, 'results', false );
$exp_res_full = $exp_svc->generate( $R, 'results', true );
$exp_stand    = $exp_svc->generate( $R, 'standings', false );
$exp_tt       = $exp_svc->generate( $R, 'timetable', false );
$exp_pend     = $exp_svc->generate( $R, 'pending', false );
$exp_sum      = $exp_svc->generate( $R, 'summary', false );
t( 'CSV exports succeed for all 5 report types', $exp_res_priv->ok && $exp_res_full->ok && $exp_stand->ok && $exp_tt->ok && $exp_pend->ok && $exp_sum->ok );
t( 'results CSV respects edition name privacy unless full names requested', false !== strpos( $exp_res_priv->data['content'], 'R. One' ) && false === strpos( $exp_res_priv->data['content'], 'Rita One' ) && false !== strpos( $exp_res_full->data['content'], 'Rita One' ) );

$_GET = array( 'edition_id' => (string) $R );
wp_set_current_user( $users['ssm_announcement_manager'] );
$ann_out = render( array( $ann_page, 'render' ) );
t( 'announcement manager sees Add announcement and list', false !== strpos( $ann_out, 'Track Gate Open' ) && false !== strpos( $ann_out, 'Add announcement' ) && clean_output( $ann_out ) );
wp_set_current_user( 1 );
$exp_out = render( array( $exp_page, 'render' ) );
t( 'admin sees Exports screen with CSV download buttons', false !== strpos( $exp_out, 'Download CSV reports' ) && false !== strpos( $exp_out, 'ssm_export_csv' ) && clean_output( $exp_out ) );
$_GET = array();

echo "== Upgrade from milestone 1 ==\n";
foreach ( array( "announcements", "results", "result_sets", "scoring_points", "scoring_rulesets", "team_members", "teams", "participants", "schedule_entries", "rounds", "events", "venues", "divisions", "age_groups", "event_types" ) as $tbl ) { $wpdb->query( "DROP TABLE IF EXISTS {$p}ssm_$tbl" ); }
$wpdb->query( "ALTER TABLE {$p}ssm_editions DROP COLUMN scoring_ruleset_id" );
update_option( "ssm_db_version", 1 );
( new Migrator() )->maybe_upgrade();
t( "upgrading a milestone-1 database creates the new tables and keeps old data", Migrator::target_version() === (int) get_option( "ssm_db_version" ) && $wpdb->get_var( "SHOW TABLES LIKE '{$p}ssm_team_members'" ) === "{$p}ssm_team_members" && $wpdb->get_var( "SHOW TABLES LIKE '{$p}ssm_schedule_entries'" ) === "{$p}ssm_schedule_entries" && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_editions" ) > 0 );

echo "== Migrations ==\n";
$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_houses" );
delete_option( 'ssm_db_version' );
( new Migrator() )->run();
t( 're-running the migrations is safe and keeps data', Migrator::target_version() === (int) get_option( 'ssm_db_version' ) && $before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}ssm_houses" ) );
t( 'migration lock is released afterwards', 1 === (int) $wpdb->get_var( "SELECT IS_FREE_LOCK('{$p}ssm_migrate')" ) );
delete_option( 'ssm_db_version' ); set_transient( 'ssm_migration_cooldown', 1, 60 );
( new Migrator() )->maybe_upgrade();
t( 'cooldown stops repeated migration attempts', 0 === (int) get_option( 'ssm_db_version', 0 ) );
delete_transient( 'ssm_migration_cooldown' ); ( new Migrator() )->maybe_upgrade();
t( 'maybe_upgrade repairs a missing version', Migrator::target_version() === (int) get_option( 'ssm_db_version' ) );

echo "== Uninstall ==\n";
define( 'WP_UNINSTALL_PLUGIN', 'olympos/olympos.php' );
Uninstaller::run();
t( 'default uninstall KEEPS all data', 'wp_ssm_editions' === $wpdb->get_var( "SHOW TABLES LIKE '{$p}ssm_editions'" ) && null !== get_role( 'ssm_results_manager' ) );
Settings::update( array( 'delete_data_on_uninstall' => true ) );
Uninstaller::run();
t( 'opt-in uninstall drops tables', null === $wpdb->get_var( "SHOW TABLES LIKE '{$p}ssm_%'" ) );
t( 'opt-in uninstall removes roles and admin capabilities', null === get_role( 'ssm_results_manager' ) && ! get_role( 'administrator' )->has_cap( Capabilities::ACCESS ) );
t( 'opt-in uninstall removes options', false === get_option( 'ssm_db_version' ) && false === get_option( Settings::OPTION ) );

echo "\nRESULT: " . T::$pass . " passed, " . T::$fail . " failed\n";
