<?php
// Run with: wp eval-file tests/entry-test.php  (after seeding a throwaway site)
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
update_option( 'ssm_entry_rules_' . $ed, array( 'open' => 0 ) + $rules );
$t( 'closed', 'Entries are closed.' === $add( 'T5', 1 ) );
echo "ENTRY RESULT: $ok passed, $bad failed\n";
