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
$t( 'no draw while unlocked', '' !== $draw->generate( $eid, 8 ) );
$es->set_lock( $ed, $eid, true );
$es->set_lock( $ed, $relay, true );
$t( 'draw', '' === ( $x = $draw->generate( $eid, 8 ) ), $x );
$t( 'relay draw', '' === ( $x = $draw->generate( $relay, 8 ) ), $x );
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
$t( 'draw frozen after results', '' !== $draw->generate( $eid, 8 ) );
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
// ---- Heats into a final, field attempts, relay changes, awards.
wp_set_current_user( $admin );
$jump  = $insert( Tables::lookup( 'event_types' ), array( 'edition_id' => $ed, 'name' => 'Long Jump', 'measure' => 'distance', 'rank_order' => 'highest_wins' ) );
$long  = $insert( Tables::events(), array( 'edition_id' => $ed, 'code' => 'LJ', 'name' => 'Long Jump', 'event_type_id' => $jump, 'age_group_id' => $event['age_group_id'], 'division_id' => $event['division_id'], 'status' => 'active' ) );
$mk    = fn( $name, $kind, $seq ) => $insert( Tables::rounds(), array( 'event_id' => $long, 'name' => $name, 'kind' => $kind, 'sequence' => $seq, 'counts_for_scoring' => 'final' === $kind ? 1 : 0 ) );
$h1    = $mk( 'Heat 1', 'heat', 1 );
$h2    = $mk( 'Heat 2', 'heat', 2 );
$final = $mk( 'Final', 'final', 3 );
foreach ( $houses as $i => $h ) {
	foreach ( array( 'a', 'b' ) as $x ) {
		$es->add( $ed, $h, $long, array( 'school_ref' => "J$i$x", 'name' => "Test Jumper $i $x", 'dob' => '2015-05-05', 'division_id' => $event['division_id'] ) );
	}
	$es->transition( 'ssm_captain', $ed, $h, 'submit' );
	$es->transition( 'ssm_house_teacher', $ed, $h, 'approve' );
}
$es->set_lock( $ed, $long, true );
$t( 'heats drawn', '' === ( $x = $draw->generate( $long, 8 ) ), $x );
$lists = new StartListRepository();
$t( 'two in each heat', 2 === count( $lists->for_round( $h1 ) ) && 2 === count( $lists->for_round( $h2 ) ) );
$t( 'no qualifiers before approval', '' !== $draw->advance( $long, 'heat', 1, 0, 8 ) );
$js->assign( $judge, array( $long ) );
foreach ( array( $h1, $h2 ) as $heat ) {
	$rows = array();
	foreach ( $lists->for_round( $heat ) as $i => $c ) {
		// Same best mark; the first has the better second mark and must win on countback.
		$rows[] = array( 'competitor' => $c['competitor_id'], 'position' => '', 'outcome' => 'finished', 'attempts' => array( '4.50', 'x', $i ? '4.00' : '4.20' ) );
	}
	wp_set_current_user( $judge );
	$t( 'bad attempt refused', '' !== $js->record( $heat, array( array( 'attempts' => array( 'far' ) ) + $rows[0] ), 0, false ) );
	$t( 'attempts saved', '' === ( $x = $js->record( $heat, $rows, 0, false ) ), $x );
	$set = ( new ResultSetRepository() )->open_for_round( $heat );
	$got = array_column( ( new ResultRepository() )->for_set( (int) $set['id'] ), null, 'participant_id' );
	$t( 'countback places', 1 === (int) $got[ $rows[0]['competitor'] ]['position'] && 2 === (int) $got[ $rows[1]['competitor'] ]['position'] );
	$t( 'attempts shown again', str_contains( SchoolSportsMeet\PublicPages\JudgeScreen::render(), 'value="4.20"' ) );
	$js->record( $heat, $rows, (int) $set['row_version'], true );
	wp_set_current_user( $admin );
	$t( 'heat approved', JudgeService::results()->approve( (int) $set['id'] )->ok );
}
$t( 'qualifiers moved', '' === ( $x = $draw->advance( $long, 'heat', 1, 0, 8 ) ), $x );
$t( 'two in the final', 2 === count( $lists->for_round( $final ) ) );

// Relay reserve and change request.
$rules = EntryService::rules( $ed );
update_option( 'ssm_entry_rules_' . $ed, array( 'relay_reserves' => 1 ) + $rules );
$legs5 = array_map( fn( $n ) => array( 'school_ref' => "Q$n", 'name' => "Test Q $n", 'dob' => '2015-05-05', 'division_id' => $event['division_id'] ), range( 1, 5 ) );
$t( 'team with reserve', '' === ( $x = $rs->add( $ed, $houses[1], $relay, $legs5 ) ), $x );
$teams = new TeamRepository();
$tid   = (int) $teams->for_house( $houses[1] )[0]['id'];
$rs->act( 'ssm_house_teacher', $ed, $houses[1], $tid, 'approve' );
$es->set_lock( $ed, $relay, true );
$draw->generate( $relay, 8 );
$before = $teams->member_ids( $tid );
$in     = array( 'reason' => 'Injured', 'leg_no' => 2, 'school_ref' => 'Q5' );
$t( 'relay change asked', '' === ( $x = $es->request_team_change( $ed, $houses[1], $tid, 'replace', $in ) ), $x );
$last = fn() => (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Tables::change_requests() );
$t( 'relay change approved', '' === ( $x = $es->decide_change( $last(), true ) ), $x );
$after = $teams->member_ids( $tid );
$t( 'reserve moved up', 4 === count( $after ) && $after[1] === $before[4] );
$es->request_team_change( $ed, $houses[1], $tid, 'withdraw', $in );
$t( 'team withdrawn', '' === $es->decide_change( $last(), true ) && ! $teams->find( $tid ) );
$t( 'withdrawn team off the start list', ! in_array( $tid, array_map( 'intval', array_column( $lists->for_round( $rround ), 'competitor_id' ) ), true ) );

// Awards and hiding.
$awards = new SchoolSportsMeet\Services\AwardService();
$stand  = new SchoolSportsMeet\Services\StandingsService( new ResultRepository(), new HouseRepository(), new EditionRepository(), new SchoolSportsMeet\Repository\ScoringRepository() );
$points = fn() => array_column( $stand->for_edition( $ed )['standings'], 'points', 'house_id' )[ $houses[0] ];
$was    = $points();
$t( 'award given', '' === $awards->give( $ed, $houses[0], '2.5', 'March past' ) && $points() === $was + 250 );
$t( 'champion bonus once', '' === $awards->give( $ed, $houses[0], '3', 'Champion bonus', 'champion:x:1' ) && '' !== $awards->give( $ed, $houses[0], '3', 'Champion bonus', 'champion:x:1' ) );
$wpdb->update( Tables::editions(), array( 'public_visible' => 1 ), array( 'id' => $ed ) );
$t( 'standings visible to public', str_contains( do_shortcode( '[ssm_standings]' ), '<table' ) );
$awards->set_hidden( $ed, true );
$html = do_shortcode( '[ssm_standings]' );
$t( 'standings hidden', str_contains( $html, 'hidden for now' ) && ! str_contains( $html, '<table' ) );
wp_set_current_user( 0 );
$t( 'visitor cannot give points', '' !== $awards->give( $ed, $houses[0], '9', 'x' ) );
wp_set_current_user( $admin );
foreach ( array( 'Awards' => 'March past', 'Champions' => 'Bonus to house', 'StartLists' => 'Heat 2' ) as $screen => $needle ) {
	$class = "SchoolSportsMeet\\Admin\\{$screen}Screen";
	ob_start();
	( new $class() )->render();
	$t( "$screen screen", str_contains( ob_get_clean(), $needle ) );
}
echo "MEET RESULT: $ok passed, $bad failed\n";
