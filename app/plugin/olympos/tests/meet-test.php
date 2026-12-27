<?php
// A small meet end to end. Throwaway site only, after tests/seed.php: wp eval-file tests/meet-test.php --user=<admin>
// Needs a current edition, two houses, an age group, a division and one individual event.
use SchoolSportsMeet\Database\Tables;
use SchoolSportsMeet\Repository\{EditionRepository, EventRepository, HouseRepository, ResultRepository, ResultSetRepository, StartListRepository, TeamRepository, EntryRepository};
use SchoolSportsMeet\Services\{DrawService, EntryService, JudgeService, RelayService, RulesetService};

global $wpdb;
$ok = $bad = 0;
$t  = function ( $name, $pass, $got = '' ) use ( &$ok, &$bad ) { $pass ? $ok++ : $bad++; if ( ! $pass ) echo "FAIL $name $got\n"; };
$admin  = get_current_user_id();
$ed     = (int) ( new EditionRepository() )->current()['id'];
$houses = array_map( 'intval', array_column( ( new HouseRepository() )->for_edition( $ed, false ), 'id' ) );
$event  = ( new EventRepository() )->for_edition( $ed )[0];
$eid    = (int) $event['id'];
$now    = gmdate( 'Y-m-d H:i:s' );
$wpdb->update( Tables::editions(), array( 'status' => 'active' ), array( 'id' => $ed ) );
$insert = function ( $table, $row ) use ( $wpdb, $now ) { $wpdb->insert( $table, $row + array( 'created_at' => $now, 'updated_at' => $now ) ); return (int) $wpdb->insert_id; };
$round  = $insert( Tables::rounds(), array( 'event_id' => $eid, 'name' => 'Final', 'kind' => 'single', 'sequence' => 1, 'counts_for_scoring' => 1 ) );
$type   = $insert( Tables::lookup( 'event_types' ), array( 'edition_id' => $ed, 'name' => 'Relay', 'is_relay' => 1 ) );
$relay  = $insert( Tables::events(), array( 'edition_id' => $ed, 'code' => 'R1', 'name' => 'Relay', 'event_type_id' => $type, 'age_group_id' => $event['age_group_id'], 'division_id' => $event['division_id'], 'status' => 'active' ) );
$rround = $insert( Tables::rounds(), array( 'event_id' => $relay, 'name' => 'Final', 'kind' => 'single', 'sequence' => 1, 'counts_for_scoring' => 1 ) );
$r = ( new RulesetService( new SchoolSportsMeet\Repository\ScoringRepository(), new EditionRepository(), new SchoolSportsMeet\Repository\LookupRepository( 'age_groups' ), new SchoolSportsMeet\Services\AuditLogger( new SchoolSportsMeet\Repository\AuditRepository() ) ) )->create_standard( $ed );
$t( 'scoring rules', $r->ok, wp_json_encode( $r->errors ) );
update_option( 'ssm_entry_rules_' . $ed, array( 'open' => 1, 'cutoff' => '2027-01-31', 'max_age' => array( $event['age_group_id'] => 12 ), 'per_house' => 2, 'relay_size' => 4 ) );

// Individual entries.
$es = new EntryService();
foreach ( $houses as $i => $h ) {
	$t( 'entry', '' === $es->add( $ed, $h, $eid, array( 'school_ref' => "I$i", 'name' => "Test Runner $i", 'dob' => '2015-05-05', 'division_id' => $event['division_id'] ) ) );
	$es->transition( 'ssm_captain', $ed, $h, 'submit' );
	$es->transition( 'ssm_house_teacher', $ed, $h, 'approve' );
}

// Relay.
$rs   = new RelayService();
$legs = array_map( fn( $n ) => array( 'school_ref' => "L$n", 'name' => "Test Leg $n", 'dob' => '2015-05-05', 'division_id' => $event['division_id'] ), range( 1, 4 ) );
$t( 'too few runners', '' !== $rs->add( $ed, $houses[0], $relay, array_slice( $legs, 0, 3 ) ) );
$t( 'team saved', '' === ( $x = $rs->add( $ed, $houses[0], $relay, $legs ) ), $x );
$t( 'one team per house', '' !== $rs->add( $ed, $houses[0], $relay, $legs ) );
$team = (int) ( new TeamRepository() )->for_house( $houses[0] )[0]['id'];
$t( 'captain cannot approve', '' !== $rs->act( 'ssm_captain', $ed, $houses[0], $team, 'approve' ) );
$t( 'other house cannot approve', '' !== $rs->act( 'ssm_house_teacher', $ed, $houses[1], $team, 'approve' ) );
$t( 'teacher approves', '' === $rs->act( 'ssm_house_teacher', $ed, $houses[0], $team, 'approve' ) );

// Draw.
$draw = new DrawService();
$t( 'no draw while unlocked', '' !== $draw->generate( $round, 8 ) );
$es->set_lock( $ed, $eid, true );
$es->set_lock( $ed, $relay, true );
$t( 'draw', '' === ( $x = $draw->generate( $round, 8 ) ), $x );
$t( 'relay draw', '' === ( $x = $draw->generate( $rround, 8 ) ), $x );
$list = ( new StartListRepository() )->for_round( $round );
$t( 'everyone drawn', 2 === count( $list ) );

// Judge.
$judge = wp_insert_user( array( 'user_login' => 'judge1', 'user_pass' => 'mango-river-tiger-11', 'role' => 'ssm_judge' ) );
$js    = new JudgeService();
$rows  = array();
foreach ( $list as $i => $c ) {
	$rows[] = array( 'competitor' => $c['competitor_id'], 'performance' => (string) ( 13 + $i ), 'position' => '', 'outcome' => 'finished' );
}
wp_set_current_user( $judge );
$t( 'unassigned judge refused', '' !== $js->record( $round, $rows, 0, true ) );
$t( 'judge cannot assign', '' !== $js->assign( $judge, array( $eid ) ) );
wp_set_current_user( $admin );
$t( 'assigned', '' === $js->assign( $judge, array( $eid ) ) );
wp_set_current_user( $judge );
$t( 'outsider refused', '' !== $js->record( $round, array( array( 'competitor' => 999999, 'performance' => '1' ) ), 0, false ) );
$t( 'draft saved', '' === ( $x = $js->record( $round, $rows, 0, false ) ), $x );
$t( 'stale form refused', '' !== $js->record( $round, $rows, 0, true ) );
$set = ( new ResultSetRepository() )->open_for_round( $round );
$html = SchoolSportsMeet\PublicPages\JudgeScreen::render();
$t( 'judge screen lists the event', str_contains( $html, 'Sprint' ) && ! str_contains( $html, 'Relay' ) );
$t( 'submitted', '' === ( $x = $js->record( $round, $rows, (int) $set['row_version'], true ) ), $x );
$t( 'double submit refused', '' !== $js->record( $round, $rows, (int) $set['row_version'], true ) );

// Meet teacher approves.
wp_set_current_user( $admin );
$res = JudgeService::results()->approve( (int) $set['id'] );
$t( 'approved', $res->ok, wp_json_encode( $res->errors ) );
$t( 'draw frozen after results', '' !== $draw->generate( $round, 8 ) );
$medals = ( new ResultRepository() )->approved_medals( $ed );
$t( 'medals counted', 2 === count( $medals ) );

// Screens render without errors.
foreach ( array( 'StartLists' => 'Test Runner', 'Champions' => 'Test Runner', 'Judges' => 'judge1', 'EntryLocks' => 'Relay' ) as $screen => $needle ) {
	$class = "SchoolSportsMeet\\Admin\\{$screen}Screen";
	ob_start();
	( new $class() )->render();
	$t( "$screen screen", str_contains( ob_get_clean(), $needle ) );
}
$captain = wp_insert_user( array( 'user_login' => 'cap9', 'user_pass' => 'mango-river-tiger-12', 'role' => 'ssm_captain' ) );
update_user_meta( $captain, 'ssm_house', 'A' ); // Red has no relay team yet.
$es->set_lock( $ed, $relay, false );
wp_set_current_user( $captain );
$t( 'captain screen has relay form', str_contains( SchoolSportsMeet\PublicPages\EntryForm::render(), 'Runner 4' ) );
echo "MEET RESULT: $ok passed, $bad failed\n";
