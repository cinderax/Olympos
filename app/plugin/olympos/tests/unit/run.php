<?php
/**
 * Unit tests for the pure scoring engine. No WordPress, no database, no Composer:
 *
 *     php tests/unit/run.php
 *
 * Every expected number below was worked out by hand from the rules in ScoreEngine's header comment.
 * Points are whole hundredths (500 = 5 points).
 */

define( 'SSM_UNIT_TEST', true );
$dir = dirname( __DIR__, 2 ) . '/includes/Domain/Scoring/';
foreach ( array( 'Ruleset', 'Entry', 'ScoredEntry', 'ScoreEngine', 'Standings', 'PlaceAssigner' ) as $file ) {
	require_once $dir . $file . '.php';
}
require_once dirname( __DIR__, 2 ) . '/includes/Support/Performance.php';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}
require_once dirname( __DIR__, 2 ) . '/includes/Support/Csv.php';
require_once dirname( __DIR__, 2 ) . '/includes/Support/NameFormatter.php';

use SchoolSportsMeet\Domain\Scoring\Entry;
use SchoolSportsMeet\Domain\Scoring\Ruleset;
use SchoolSportsMeet\Domain\Scoring\ScoreEngine;
use SchoolSportsMeet\Domain\Scoring\ScoredEntry;
use SchoolSportsMeet\Domain\Scoring\Standings;
use SchoolSportsMeet\Domain\Scoring\PlaceAssigner;
use SchoolSportsMeet\Support\Csv;
use SchoolSportsMeet\Support\NameFormatter;
use SchoolSportsMeet\Support\Performance;

$pass = 0;
$fail = 0;
function check( string $name, bool $ok, string $detail = '' ): void {
	global $pass, $fail;
	if ( $ok ) { ++$pass; echo "  PASS  $name\n"; } else { ++$fail; echo "  FAIL  $name  $detail\n"; }
}
function same( string $name, $expected, $actual ): void {
	check( $name, $expected === $actual, 'expected ' . json_encode( $expected ) . ' got ' . json_encode( $actual ) );
}

function std_points(): array {
	return array(
		'individual' => array( 0 => array( 1 => 500, 2 => 300, 3 => 200, 4 => 100 ) ),
		'relay'      => array( 0 => array( 1 => 1000, 2 => 600, 3 => 400, 4 => 200 ) ),
	);
}
function rs( string $tie = 'share_full', ?int $cap = null, string $basis = 'points', ?array $points = null ): Ruleset {
	return new Ruleset( $tie, $cap, $basis, $points ?? std_points() );
}
/** @param array<int, array{0: string, 1: int, 2: int|null, 3?: string}> $rows key, house, position, outcome */
function entries( array $rows ): array {
	return array_map( fn( $r ) => new Entry( $r[0], $r[1], $r[2], $r[3] ?? 'finished' ), $rows );
}
/** key => [rank, points, medal] for scored entries */
function summary( array $scored ): array {
	$out = array();
	foreach ( $scored as $s ) { $out[ $s->key ] = array( $s->rank, $s->points, $s->medal ); }
	return $out;
}
function score( Ruleset $r, array $rows, string $scope = 'individual', int $age = 0 ): array {
	return ScoreEngine::score_round( $r, $scope, $age, entries( $rows ) );
}

echo "== Points and medals without ties ==\n";
$s = summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 3 ), array( 'D', 1, 4 ), array( 'E', 2, 5 ) ) ) );
same( '1st 5, 2nd 3, 3rd 2, 4th 1', array( 'A' => array( 1, 500, 'gold' ), 'B' => array( 2, 300, 'silver' ), 'C' => array( 3, 200, 'bronze' ), 'D' => array( 4, 100, null ), 'E' => array( 5, 0, null ) ), $s );
$shuffled = summary( score( rs(), array( array( 'E', 2, 5 ), array( 'C', 3, 3 ), array( 'A', 1, 1 ), array( 'D', 1, 4 ), array( 'B', 2, 2 ) ) ) );
same( 'input order does not matter', $s, $shuffled );
$res = score( rs(), array( array( 'B', 2, 2 ), array( 'A', 1, 1 ) ) );
same( 'results come back in place order', array( 'A', 'B' ), array( $res[0]->key, $res[1]->key ) );
same( 'no entries, no results', array(), score( rs(), array() ) );
check( 'a place not in the table is worth nothing but is still a place', 0 === summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 1, 2 ), array( 'C', 1, 3 ), array( 'D', 1, 4 ), array( 'E', 1, 5 ), array( 'F', 1, 99 ) ) ) )['F'][1] );

echo "== Ties: both entries get the full points (share_full) ==\n";
same( 'tie for 1st: both gold, next is 3rd', array( 'A' => array( 1, 500, 'gold' ), 'B' => array( 1, 500, 'gold' ), 'C' => array( 3, 200, 'bronze' ) ), summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ), array( 'C', 3, 3 ) ) ) ) );
same( 'next place may be labelled 2 by the officials: it is still 3rd', summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ), array( 'C', 3, 3 ) ) ) ), summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ), array( 'C', 3, 2 ) ) ) ) );
same( 'tie for 2nd: both silver, next is 4th with no medal', array( 'A' => array( 1, 500, 'gold' ), 'B' => array( 2, 300, 'silver' ), 'C' => array( 2, 300, 'silver' ), 'D' => array( 4, 100, null ) ), summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 2 ), array( 'D', 1, 4 ) ) ) ) );
same( 'tie for 3rd: both bronze', array( 'A' => array( 1, 500, 'gold' ), 'B' => array( 2, 300, 'silver' ), 'C' => array( 3, 200, 'bronze' ), 'D' => array( 3, 200, 'bronze' ) ), summary( score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 3 ), array( 'D', 1, 3 ) ) ) ) );

echo "== Ties: points are shared (split_average) ==\n";
same( 'tie for 1st: (5+3)/2 = 4 each, next is 3rd', array( 'A' => array( 1, 400, 'gold' ), 'B' => array( 1, 400, 'gold' ), 'C' => array( 3, 200, 'bronze' ) ), summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ), array( 'C', 3, 3 ) ) ) ) );
same( 'three-way tie for 1st: (5+3+2)/3 = 3.33 each (rounded to the hundredth)', array( 333, 333, 333, 100 ), array_column( summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ), array( 'C', 3, 1 ), array( 'D', 1, 4 ) ) ) ), 1 ) );
same( 'tie for 2nd: (3+2)/2 = 2.5 each', array( 'A' => 500, 'B' => 250, 'C' => 250, 'D' => 100 ), array_map( fn( $v ) => $v[1], summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 2 ), array( 'D', 1, 4 ) ) ) ) ) );
same( 'split tie straddling the end of the table counts missing places as 0: tie for 4th: (1+0)/2 = 0.5', array( 50, 50 ), array_column( array_slice( summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 3 ), array( 'D', 1, 4 ), array( 'E', 2, 4 ) ) ) ), 3, 2 ), 1 ) );
same( 'medals are not split: tied for 1st both get gold', array( 'gold', 'gold' ), array( summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ) ) ) )['A'][2], summary( score( rs( 'split_average' ), array( array( 'A', 1, 1 ), array( 'B', 2, 1 ) ) ) )['B'][2] ) );

echo "== Entries that do not score ==\n";
$r = score( rs(), array( array( 'A', 1, 1 ), array( 'B', 2, null, 'dns' ), array( 'C', 3, 2, 'dq' ), array( 'D', 1, 2 ), array( 'E', 2, null, 'dnf' ), array( 'F', 3, 3, 'nr' ) ) );
$s = summary( $r );
same( 'did-not-start / disqualified / no-result take no place: D is 2nd', array( 2, 300, 'silver' ), $s['D'] );
same( 'non-finishers score 0 and have no medal', array( array( null, 0, null ), array( null, 0, null ), array( null, 0, null ), array( null, 0, null ) ), array( $s['B'], $s['C'], $s['E'], $s['F'] ) );
same( 'non-finishers are flagged "unplaced"', array( 'unplaced' ), array_values( array_unique( array_map( fn( $x ) => $x->reason, array_filter( $r, fn( $x ) => ! $x->scored ) ) ) ) );
same( 'a finisher with no place (or place 0) cannot score', array( null, null ), array( summary( score( rs(), array( array( 'A', 1, null ), array( 'B', 2, 0 ) ) ) )['A'][0], summary( score( rs(), array( array( 'A', 1, null ), array( 'B', 2, 0 ) ) ) )['B'][0] ) );
same( 'scored entries first, unscored after', array( true, false ), array( ( score( rs(), array( array( 'X', 1, null, 'dns' ), array( 'A', 1, 1 ) ) ) )[0]->scored, ( score( rs(), array( array( 'X', 1, null, 'dns' ), array( 'A', 1, 1 ) ) ) )[1]->scored ) );

echo "== At most N entrants of a house can score ==\n";
$rows = array( array( 'A', 1, 1 ), array( 'B', 1, 2 ), array( 'C', 1, 3 ), array( 'D', 2, 4 ), array( 'E', 3, 5 ) );
$s = summary( score( rs( 'share_full', 2 ), $rows ) );
same( 'cap 2: the house\'s third entrant is ignored and the next scorer moves up', array( 'A' => array( 1, 500, 'gold' ), 'B' => array( 2, 300, 'silver' ), 'D' => array( 3, 200, 'bronze' ), 'E' => array( 4, 100, null ), 'C' => array( null, 0, null ) ), $s );
same( 'the ignored entrant is flagged "cap"', 'cap', array_values( array_filter( score( rs( 'share_full', 2 ), $rows ), fn( $x ) => 'C' === $x->key ) )[0]->reason );
same( 'cap 1', array( 1, 2 ), array( summary( score( rs( 'share_full', 1 ), array( array( 'A', 1, 1 ), array( 'B', 1, 2 ), array( 'C', 2, 3 ) ) ) )['A'][0], summary( score( rs( 'share_full', 1 ), array( array( 'A', 1, 1 ), array( 'B', 1, 2 ), array( 'C', 2, 3 ) ) ) )['C'][0] ) );
same( 'no cap: everyone scores', array( 3, 200 ), array( summary( score( rs(), $rows ) )['C'][0], summary( score( rs(), $rows ) )['C'][1] ) );
same( 'cap + tie across the boundary: the first listed wins, the other is ignored', array( 'A' => array( 1, 500, 'gold' ), 'C' => array( 2, 300, 'silver' ), 'B' => array( null, 0, null ) ), summary( score( rs( 'share_full', 1 ), array( array( 'A', 1, 1 ), array( 'B', 1, 1 ), array( 'C', 2, 3 ) ) ) ) );
same( 'a non-finisher does not use up the house\'s cap', array( 1, 2 ), array( summary( score( rs( 'share_full', 1 ), array( array( 'A', 1, null, 'dns' ), array( 'B', 1, 1 ), array( 'C', 2, 2 ) ) ) )['B'][0], summary( score( rs( 'share_full', 1 ), array( array( 'A', 1, null, 'dns' ), array( 'B', 1, 1 ), array( 'C', 2, 2 ) ) ) )['C'][0] ) );

echo "== Age groups and relays ==\n";
$points = std_points();
$points['individual'][7] = array( 1 => 400, 2 => 250 );
$ru = rs( 'share_full', null, 'points', $points );
$rows = array( array( 'A', 1, 1 ), array( 'B', 2, 2 ), array( 'C', 3, 3 ) );
same( 'an age group with its own column uses it (and only it)', array( 400, 250, 0 ), array_column( summary( score( $ru, $rows, 'individual', 7 ) ), 1 ) );
same( 'other age groups use the "all" column', array( 500, 300, 200 ), array_column( summary( score( $ru, $rows, 'individual', 8 ) ), 1 ) );
same( 'no age group uses the "all" column', array( 500, 300, 200 ), array_column( summary( score( $ru, $rows, 'individual', 0 ) ), 1 ) );
same( 'relays have their own points', array( 1000, 600, 400 ), array_column( summary( score( $ru, $rows, 'relay', 0 ) ), 1 ) );
same( 'an unknown scope scores nothing', array( 0, 0, 0 ), array_column( summary( score( $ru, $rows, 'swimming', 0 ) ), 1 ) );
same( 'medals do not depend on the points table', array( 'gold', 'silver', 'bronze' ), array_column( summary( score( $ru, $rows, 'individual', 7 ) ), 2 ) );

echo "== Money-style arithmetic ==\n";
same( 'whole points', 500, Ruleset::to_hundredths( '5' ) );
same( 'half points', 250, Ruleset::to_hundredths( 2.5 ) );
same( 'two decimals', 333, Ruleset::to_hundredths( '3.33' ) );
same( 'float noise cannot leak in (0.29 * 100 = 28.999...)', 29, Ruleset::to_hundredths( 0.29 ) );
same( 'very small', 1, Ruleset::to_hundredths( '0.01' ) );

echo "== Standings ==\n";
$e1 = score( rs(), array( array( 'a', 1, 1 ), array( 'b', 2, 2 ), array( 'c', 3, 3 ) ) );           // h1 500 gold, h2 300 silver, h3 200 bronze
$e2 = score( rs(), array( array( 'a', 2, 1 ), array( 'b', 1, 2 ) ) );                                 // h2 500 gold, h1 300 silver
$e3 = score( rs(), array( array( 'a', 3, 1 ), array( 'b', 1, 2 ), array( 'c', 2, 3 ) ), 'relay' );  // h3 1000 gold, h1 600 silver, h2 400 bronze
$totals = Standings::aggregate( array_merge( $e1, $e2, $e3 ) );
same( 'house 1: 500+300+600 points, 1 gold 2 silver', array( 1400, 1, 2, 0 ), array( $totals[1]['points'], $totals[1]['gold'], $totals[1]['silver'], $totals[1]['bronze'] ) );
same( 'house 2: 300+500+400 points, 1 gold 1 silver 1 bronze', array( 1200, 1, 1, 1 ), array( $totals[2]['points'], $totals[2]['gold'], $totals[2]['silver'], $totals[2]['bronze'] ) );
same( 'house 3: 200+0+1000 points, 1 gold 0 silver 1 bronze', array( 1200, 1, 0, 1 ), array( $totals[3]['points'], $totals[3]['gold'], $totals[3]['silver'], $totals[3]['bronze'] ) );
same( 'a house with nothing scored still appears when asked', array( 0, 0 ), array( Standings::aggregate( array(), array( 9 ) )[9]['points'], Standings::aggregate( array(), array( 9 ) )[9]['gold'] ) );
same( 'entries that did not score add nothing', 0, array_sum( array_column( Standings::aggregate( score( rs(), array( array( 'a', 1, null, 'dns' ) ) ) ), 'points' ) ) );

$by_points = Standings::rank( $totals, 'points' );
same( 'basis "points": house 1 first; houses 2 and 3 are level and share 2nd', array( array( 1, 1, false ), array( 2, 2, true ), array( 3, 2, true ) ), array_map( fn( $r ) => array( $r['house_id'], $r['rank'], $r['tied'] ), $by_points ) );
$then_medals = Standings::rank( $totals, 'points_then_medals' );
same( 'basis "points then medals": level points are broken by medals (house 2 has more)', array( array( 1, 1, false ), array( 2, 2, false ), array( 3, 3, false ) ), array_map( fn( $r ) => array( $r['house_id'], $r['rank'], $r['tied'] ), $then_medals ) );
$medals = Standings::rank( array( 1 => array( 'house_id' => 1, 'points' => 100, 'gold' => 1, 'silver' => 0, 'bronze' => 0 ), 2 => array( 'house_id' => 2, 'points' => 900, 'gold' => 0, 'silver' => 5, 'bronze' => 5 ) ), 'medals' );
same( 'basis "medals": gold counts before anything else, points are ignored', array( 1, 2 ), array_column( $medals, 'house_id' ) );
$medals_pts = Standings::rank( array( 1 => array( 'house_id' => 1, 'points' => 100, 'gold' => 1, 'silver' => 1, 'bronze' => 0 ), 2 => array( 'house_id' => 2, 'points' => 900, 'gold' => 1, 'silver' => 1, 'bronze' => 0 ) ), 'medals_then_points' );
same( 'basis "medals then points": level medals are broken by points', array( 2, 1 ), array_column( $medals_pts, 'house_id' ) );
$level = Standings::rank( array( 5 => array( 'house_id' => 5, 'points' => 300, 'gold' => 0, 'silver' => 0, 'bronze' => 0 ), 2 => array( 'house_id' => 2, 'points' => 300, 'gold' => 0, 'silver' => 0, 'bronze' => 0 ), 7 => array( 'house_id' => 7, 'points' => 100, 'gold' => 0, 'silver' => 0, 'bronze' => 0 ) ), 'points' );
same( 'level houses share a rank, then the next is 3rd (1, 1, 3); order is stable by house id', array( array( 2, 1 ), array( 5, 1 ), array( 7, 3 ) ), array_map( fn( $r ) => array( $r['house_id'], $r['rank'] ), $level ) );
same( 'no houses, no standings', array(), Standings::rank( array(), 'points' ) );
same( 'an unknown basis falls back to points', array( 2, 1 ), array_column( Standings::rank( array( 1 => array( 'house_id' => 1, 'points' => 100, 'gold' => 5, 'silver' => 0, 'bronze' => 0 ), 2 => array( 'house_id' => 2, 'points' => 200, 'gold' => 0, 'silver' => 0, 'bronze' => 0 ) ), 'nonsense' ), 'house_id' ) );

echo "== Times, distances and heights as officials write them ==\n";
$p = fn( $t, $m ) => Performance::parse( $t, $m );
same( 'seconds with hundredths', array( 11520, null ), $p( '11.52', 'time' ) );
same( 'whole seconds', array( 12000, null ), $p( '12', 'time' ) );
same( 'minutes and seconds', array( 62450, null ), $p( '1:02.45', 'time' ) );
same( 'hours, minutes, seconds', array( 3723450, null ), $p( '1:02:03.45', 'time' ) );
same( 'comma as the decimal point (some keyboards) and a trailing s', array( 11520, null ), $p( '11,52 s', 'time' ) );
same( 'thousandths are kept', array( 11523, null ), $p( '11.523', 'time' ) );
same( 'empty means no result recorded', array( null, null ), $p( '   ', 'time' ) );
foreach ( array( 'abc', '1:2:3:4', '1:75.00', '0', '0.00', '11.5234', '-3', '1:02:99', '1.2.3' ) as $bad ) {
	check( "time \"$bad\" is refused with a message", null === $p( $bad, 'time' )[0] && is_string( $p( $bad, 'time' )[1] ) );
}
same( 'distance in metres', array( 5430, null ), $p( '5.43', 'distance' ) );
same( 'distance with m and spaces', array( 5430, null ), $p( ' 5.43 m ', 'distance' ) );
same( 'height', array( 1850, null ), $p( '1.85', 'height' ) );
same( 'whole metres', array( 6000, null ), $p( '6', 'distance' ) );
foreach ( array( 'far', '5.4321', '0', '-1', '1234' ) as $bad ) {
	check( "distance \"$bad\" is refused", null === $p( $bad, 'distance' )[0] && is_string( $p( $bad, 'distance' )[1] ) );
}
same( 'points', array( 17, null ), $p( '17', 'points' ) );
check( 'points must be whole', null === $p( '1.5', 'points' )[0] );
check( 'a measure of "none" refuses a result', null === $p( '5', 'none' )[0] && is_string( $p( '5', 'none' )[1] ) );
same( 'empty is fine even when not measured', array( null, null ), $p( '', 'none' ) );
same( 'format: seconds', '11.52', Performance::format( 11520, 'time' ) );
same( 'format: one decimal gets a zero', '12.00', Performance::format( 12000, 'time' ) );
same( 'format: thousandths shown when present', '11.523', Performance::format( 11523, 'time' ) );
same( 'format: minutes', '1:02.45', Performance::format( 62450, 'time' ) );
same( 'format: minutes keep a leading zero on seconds', '2:05.30', Performance::format( 125300, 'time' ) );
same( 'format: hours', '1:02:03.45', Performance::format( 3723450, 'time' ) );
same( 'format: distance', '5.43 m', Performance::format( 5430, 'distance' ) );
same( 'format: whole metres', '6.00 m', Performance::format( 6000, 'height' ) );
same( 'format: thousandths of a metre', '1.855 m', Performance::format( 1855, 'height' ) );
same( 'format: points', '17', Performance::format( 17, 'points' ) );
foreach ( array( '11.52', '1:02.45', '1:02:03.45', '59.99', '12' ) as $t ) {
	same( "parse then format round-trips \"$t\"", true, Performance::parse( Performance::format( Performance::parse( $t, 'time' )[0], 'time' ), 'time' )[0] === Performance::parse( $t, 'time' )[0] );
}

echo "== Places from performances ==\n";
same( 'times: the lowest wins', array( 'a' => 1, 'b' => 3, 'c' => 2 ), PlaceAssigner::from_performances( array( 'a' => 11200, 'b' => 12500, 'c' => 11900 ), true ) );
same( 'distances: the highest wins', array( 'a' => 3, 'b' => 1, 'c' => 2 ), PlaceAssigner::from_performances( array( 'a' => 4100, 'b' => 5300, 'c' => 4800 ), false ) );
same( 'equal performances tie and the next place is skipped', array( 'a' => 1, 'b' => 1, 'c' => 3, 'd' => 4 ), PlaceAssigner::from_performances( array( 'a' => 11200, 'b' => 11200, 'c' => 11900, 'd' => 12000 ), true ) );
same( 'a three-way tie for second', array( 'a' => 1, 'b' => 2, 'c' => 2, 'd' => 2, 'e' => 5 ), PlaceAssigner::from_performances( array( 'a' => 10, 'b' => 20, 'c' => 20, 'd' => 20, 'e' => 30 ), true ) );
same( 'one competitor', array( 'x' => 1 ), PlaceAssigner::from_performances( array( 'x' => 5 ), true ) );
same( 'nobody', array(), PlaceAssigner::from_performances( array(), true ) );

echo "== CSV formula protection and name formatting ==\n";
same( 'plain cell stays unchanged', 'Red House', Csv::safe_cell( 'Red House' ) );
same( 'leading equals is prefixed', "'=SUM(A1:A2)", Csv::safe_cell( '=SUM(A1:A2)' ) );
same( 'leading plus is prefixed', "'+123", Csv::safe_cell( '+123' ) );
same( 'leading minus is prefixed', "'-cmd", Csv::safe_cell( '-cmd' ) );
same( 'leading at is prefixed', "'@cmd", Csv::safe_cell( '@cmd' ) );
same( 'initials formatting', 'A. K. Perera', NameFormatter::display( 'Amal Kumara Perera', 'initials' ) );
same( 'hidden formatting', 'Athlete', NameFormatter::display( 'Amal Kumara Perera', 'hidden' ) );

require_once dirname( __DIR__, 2 ) . '/includes/Domain/Draw.php';
require_once $dir . 'Champions.php';

// Draw: 5 runners, 3 lanes => 2 heats of 3 and 2. With no shuffling, house 1 (ids 1,2,3) alternates heats.
$d = SchoolSportsMeet\Domain\Draw::heats( array( 1 => 1, 2 => 1, 3 => 1, 4 => 2, 5 => 2 ), 3, fn( $l ) => $l );
$h = array_column( $d, 'heat', 'id' );
same( 'draw makes two heats', array( 1 => 1, 3 => 1, 5 => 1, 2 => 2, 4 => 2 ), $h );
same( 'draw lanes start at one', array( 1, 2, 3, 1, 2 ), array_column( $d, 'lane' ) );
same( 'draw with nobody', array(), SchoolSportsMeet\Domain\Draw::heats( array(), 8, fn( $l ) => $l ) );

// Champions: athlete 2 has two golds; 1 and 3 have one gold each and tie for second.
$m = fn( $id, $medal ) => array( 'group' => 'g', 'id' => $id, 'medal' => $medal );
$c = SchoolSportsMeet\Domain\Scoring\Champions::rank( array( $m( 1, 'gold' ), $m( 2, 'gold' ), $m( 2, 'gold' ), $m( 3, 'gold' ), $m( 4, 'silver' ) ) )['g'];
same( 'champion order', array( 2, 1, 3, 4 ), array_column( $c, 'id' ) );
same( 'champion ties share a rank', array( 1, 2, 2, 4 ), array_column( $c, 'rank' ) );

require_once $dir . 'Attempts.php';
// Countback: 1 and 2 share a best of 500; 2 has the better second mark. 3 and 4 are identical. 5 only fouled.
same( 'attempt places', array( 1 => 2, 2 => 1, 3 => 3, 4 => 3 ), SchoolSportsMeet\Domain\Scoring\Attempts::places( array( 1 => array( 500, 400 ), 2 => array( 450, 500 ), 3 => array( 300 ), 4 => array( 300 ), 5 => array() ) ) );

// Qualifiers: top 1 of each heat (ids 1 and 4), then the best one of the rest (id 5 at 120).
$q = fn( $id, $place, $value ) => array( 'id' => $id, 'house' => 9, 'place' => $place, 'value' => $value );
$heats = array( array( $q( 1, 1, 100 ), $q( 2, 2, 130 ), $q( 3, 3, 140 ) ), array( $q( 4, 1, 110 ), $q( 5, 2, 120 ) ) );
same( 'qualifiers', array( 1, 4, 5 ), array_keys( SchoolSportsMeet\Domain\Draw::qualifiers( $heats, 1, 1, true ) ) );

// Awards: 250 hundredths added to house 1; an unknown house is ignored.
$base = array( 1 => array( 'house_id' => 1, 'points' => 500, 'gold' => 1, 'silver' => 0, 'bronze' => 0 ) );
same( 'awards add points only', array( 1 => array( 'house_id' => 1, 'points' => 750, 'gold' => 1, 'silver' => 0, 'bronze' => 0 ) ), Standings::add_awards( $base, array( 1 => 250, 7 => 100 ) ) );
same( 'points from text', array( 500, 250, null, null ), array_map( array( Standings::class, 'points_from_text' ), array( '5', '2.5', '-1', 'ten' ) ) );

require_once $dir . 'HighJump.php';
require_once dirname( __DIR__, 2 ) . '/includes/Domain/Clashes.php';
// All clear 1.20. 1 and 2 clear 1.30; 2 needed fewer tries there. 3 and 4 tie at 1.20 but 4 failed once less.
$hj = SchoolSportsMeet\Domain\Scoring\HighJump::rank( array(
	1 => array( 1200 => 'o', 1300 => 'xxo' ),
	2 => array( 1200 => 'o', 1300 => 'o' ),
	3 => array( 1200 => 'xxo', 1300 => 'xxx' ),
	4 => array( 1200 => 'xo', 1300 => 'xxx' ),
	5 => array( 1200 => 'xxx' ),
) );
same( 'high jump places', array( 1 => 2, 2 => 1, 3 => 4, 4 => 3 ), array_map( fn( $r ) => $r['place'], $hj ) );

// Slots 0-10 and 5-15 overlap; 15-20 does not.
$slot = fn( $e, $a, $b ) => array( 'event' => $e, 'start' => $a, 'end' => $b );
same( 'clashes', array( array( 'athlete' => 7, 'a' => 1, 'b' => 2 ) ), SchoolSportsMeet\Domain\Clashes::find( array( 7 => array( 2, 1, 3 ) ), array( $slot( 1, 0, 10 ), $slot( 2, 5, 15 ), $slot( 3, 15, 20 ) ) ) );

// By points, 2 leads; needing one first place removes 2.
$p = fn( $id, $medal, $points ) => array( 'group' => 'g', 'id' => $id, 'medal' => $medal, 'points' => $points );
$rows = array( $p( 1, 'gold', 500 ), $p( 2, 'silver', 300 ), $p( 2, 'silver', 300 ) );
same( 'champion by points', 2, SchoolSportsMeet\Domain\Scoring\Champions::rank( $rows, 'points' )['g'][0]['id'] );
same( 'champion needs a first', array( 1 ), array_column( SchoolSportsMeet\Domain\Scoring\Champions::rank( $rows, 'points', 1 )['g'], 'id' ) );

echo "\nUNIT RESULT: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
