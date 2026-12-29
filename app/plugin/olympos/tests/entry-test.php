<?php
// Run with: wp eval-file tests/entry-test.php  (after seeding a throwaway site)
defined( 'WP_CLI' ) || exit; // Never runs from a web address.
use SchoolSportsMeet\Services\EntryService;
use SchoolSportsMeet\Repository\{EditionRepository, EventRepository, HouseRepository, LookupRepository};
$ok = $bad = 0;
$t  = function ( $name, $pass, $got = '' ) use ( &$ok, &$bad ) { $pass ? $ok++ : $bad++; if ( ! $pass ) echo "FAIL $name $got\n"; };
$ed     = (int) ( new EditionRepository() )->current()['id'];
$houses = ( new HouseRepository() )->for_edition( $ed, false );
foreach ( ( new EventRepository() )->for_edition( $ed ) as $e ) {
	$type = ( new LookupRepository( 'event_types' ) )->find( (int) $e['event_type_id'] );
	if ( ! $type['is_relay'] && $e['age_group_id'] ) { $event = $e; break; }
}
$rules = array( 'open' => 1, 'cutoff' => '2027-01-31', 'max_age' => array( $event['age_group_id'] => 12 ), 'per_house' => 2 );
update_option( 'ssm_entry_rules_' . $ed, $rules );
$s   = new EntryService();
$add = fn( $ref, $house = 0, $dob = '2015-05-05' ) => $s->add( $ed, (int) $houses[ $house ]['id'], (int) $event['id'], array( 'school_ref' => $ref, 'name' => 'Test Athlete', 'dob' => $dob, 'division_id' => (int) $event['division_id'] ) );
$t( 'saved', '' === ( $r = $add( 'T1' ) ), $r );
$t( 'duplicate refused', '' !== $add( 'T1' ) );
$t( 'too old refused', '' !== $add( 'T2', 0, '2000-01-01' ) );
$t( 'second place', '' === ( $r = $add( 'T3' ) ), $r );
$t( 'house full', str_contains( $add( 'T4' ), 'filled' ) );
$t( 'other house cannot use number', str_contains( $add( 'T1', 1 ), 'cannot be used' ) );
$t( 'age on birthday', 0 === EntryService::age_group( $rules, '2014-01-31' ) && 0 !== EntryService::age_group( $rules, '2014-02-01' ) );
$h    = (int) $houses[0]['id'];
$move = fn( $role, $do, $house = null, $id = 0, $note = '' ) => $s->transition( $role, $ed, $house ?? $h, $do, $id, $note );
$repo = new SchoolSportsMeet\Repository\EntryRepository();
$t( 'teacher cannot approve a draft', '' !== $move( 'ssm_house_teacher', 'approve' ) );
$t( 'captain submits', '' === $move( 'ssm_captain', 'submit' ) );
$t( 'captain cannot approve', '' !== $move( 'ssm_captain', 'approve' ) );
$first = (int) $repo->for_house( $ed, $h )[0]['id'];
$t( 'other house cannot approve', '' !== $move( 'ssm_house_teacher', 'approve', (int) $houses[1]['id'], $first ) );
$t( 'return needs reason', '' !== $move( 'ssm_house_teacher', 'return', null, $first ) );
$t( 'returned', '' === $move( 'ssm_house_teacher', 'return', null, $first, 'Check the number' ) );
$t( 'resubmit', '' === $move( 'ssm_captain', 'submit' ) );
$t( 'approve all', '' === $move( 'ssm_house_teacher', 'approve' ) );
$t( 'approved cannot be removed', ! $repo->delete_editable( $first, $h ) );
// Event lock. Run as an administrator: wp eval-file tests/entry-test.php --user=<admin>
$eid = (int) $event['id'];
$t( 'second house saves', '' === ( $r = $add( 'L1', 1 ) ), $r );
$other = (int) $houses[1]['id'];
$draft = (int) $repo->for_house( $ed, $other )[0]['id'];
$t( 'lock', '' === ( $r = $s->set_lock( $ed, $eid, true ) ), $r );
$t( 'lock twice refused', '' !== $s->set_lock( $ed, $eid, true ) );
$t( 'no add when locked', str_contains( $add( 'L2', 1 ), 'locked' ) );
$t( 'no submit when locked', '' !== $move( 'ssm_captain', 'submit', $other ) );
$t( 'no remove when locked', ! $repo->delete_editable( $draft, $other ) );
$me = get_current_user_id();
wp_set_current_user( 0 );
$t( 'visitor cannot unlock', '' !== $s->set_lock( $ed, $eid, false ) );
wp_set_current_user( $me );
$t( 'unlock', '' === $s->set_lock( $ed, $eid, false ) );
$t( 'remove after unlock', $repo->delete_editable( $draft, $other ) );
$t( 'athlete with entries kept', 0 < $repo->count_for( 'event_id', $eid ) );
// Change requests. Entry $first is approved for the first house.
$in  = array( 'reason' => 'Injured' );
$ask = fn( $kind, $extra = array(), $house = null ) => $s->request_change( $ed, $house ?? $h, $first, $kind, $extra + $in );
$pid = fn() => (int) ( $repo->find( $first )['participant_id'] ?? 0 );
global $wpdb;
$last = fn() => (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . SchoolSportsMeet\Database\Tables::change_requests() );
$t( 'no request while unlocked', '' !== $ask( 'withdraw' ) );
$s->set_lock( $ed, $eid, true );
$t( 'other house cannot ask', '' !== $ask( 'withdraw', array(), (int) $houses[1]['id'] ) );
$t( 'reason required', '' !== $ask( 'withdraw', array( 'reason' => '' ) ) );
$new = array( 'school_ref' => 'R1', 'name' => 'Test Reserve', 'dob' => '2015-05-05', 'division_id' => (int) $event['division_id'] );
$t( 'ineligible replacement refused', '' !== $ask( 'replace', array( 'school_ref' => 'R0', 'dob' => '2000-01-01' ) + $new ) );
$old = $pid();
$t( 'replace asked', '' === ( $r = $ask( 'replace', $new ) ), $r );
$t( 'one pending per entry', '' !== $ask( 'withdraw' ) );
$t( 'entry unchanged until approved', $pid() === $old );
wp_set_current_user( 0 );
$t( 'visitor cannot decide', '' !== $s->decide_change( $last(), true ) );
wp_set_current_user( $me );
$t( 'replace approved', '' === ( $r = $s->decide_change( $last(), true ) ), $r );
$t( 'athlete swapped', $pid() !== $old && 'approved' === $repo->find( $first )['status'] );
$t( 'cannot decide twice', '' !== $s->decide_change( $last(), true ) );
$t( 'withdraw asked', '' === ( $r = $ask( 'withdraw' ) ), $r );
$t( 'reject keeps entry', '' === $s->decide_change( $last(), false ) && $pid() > 0 );
$t( 'withdraw asked again', '' === $ask( 'withdraw' ) );
$t( 'withdraw approved', '' === $s->decide_change( $last(), true ) && null === $repo->find( $first ) );
update_option( 'ssm_entry_rules_' . $ed, array( 'open' => 0 ) + $rules );
$t( 'closed', 'Entries are closed.' === $add( 'T5', 1 ) );
echo "ENTRY RESULT: $ok passed, $bad failed\n";
