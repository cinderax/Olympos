<?php
namespace SchoolSportsMeet\Services;

use SchoolSportsMeet\Repository as Repo;
use SchoolSportsMeet\Staff;
use SchoolSportsMeet\Support\Time;
use SchoolSportsMeet\Support\DataVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a sample meet with made-up athletes, using the same services as real
 * data so every rule still applies. Only offered on a site with no meets.
 */
final class DemoMeetService {

	public const OPTION = 'ssm_demo_edition';

	/** @var array<string, string> login => password, for showing once after create(). */
	public array $logins = array();

	/** The demo meet's row, or null when there isn't one. */
	public static function current_demo(): ?array {
		$id = (int) get_option( self::OPTION, 0 );
		return $id ? ( new Repo\EditionRepository() )->find( $id ) : null;
	}

	/** @return string '' on success, otherwise what went wrong. */
	public function create(): string {
		$editions = new Repo\EditionRepository();
		if ( $editions->all() ) {
			return 'A demo can only be added while there are no meets, so it never mixes with real data.';
		}
		try {
			$this->build( $editions );
		} catch ( \RuntimeException $e ) {
			$this->remove();
			return 'The demo meet could not be created: ' . $e->getMessage();
		}
		return '';
	}

	/** @return string '' on success, otherwise what went wrong. */
	public function remove(): string {
		$demo = self::current_demo();
		if ( null === $demo ) {
			return 'There is no demo meet to remove.';
		}
		if ( false === stripos( (string) $demo['title'], 'demo' ) ) {
			return 'This meet was renamed, so it is treated as a real meet and will not be removed.';
		}
		$id = (int) $demo['id'];
		DataVersion::bump( $id );
		if ( ! ( new Repo\DemoRepository() )->purge( $id ) ) {
			return 'Some demo data could not be removed. Try again.';
		}
		foreach ( array( 'ssm_entry_rules_', 'ssm_champions_', 'ssm_hide_standings_' ) as $prefix ) {
			delete_option( $prefix . $id );
		}
		delete_option( self::OPTION );
		$this->delete_accounts();
		( new AuditLogger( new Repo\AuditRepository() ) )->record( 'demo.removed', 'edition', $id, $id );
		return '';
	}

	/** A real WordPress account with a random password, marked so removal only touches demo ones. */
	private function account( string $login, string $name, string $role, int $house = 0 ): int {
		$password = Staff::password();
		$id       = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $password, 'display_name' => $name, 'role' => $role ) );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( $id->get_error_message() );
		}
		update_user_meta( $id, 'ssm_demo', 1 );
		update_user_meta( $id, 'ssm_house', $house ?: '' );
		$this->logins[ $login ] = $password;
		return (int) $id;
	}

	private function delete_accounts(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( get_users( array( 'meta_key' => 'ssm_demo', 'meta_value' => '1', 'fields' => 'ID' ) ) as $id ) {
			if ( (int) $id !== get_current_user_id() ) {
				wp_delete_user( (int) $id, get_current_user_id() );
			}
		}
	}

	/** Empty string from a service means it worked. */
	private function done( string $error ): void {
		if ( '' !== $error ) {
			throw new \RuntimeException( $error );
		}
	}

	/** Stops with the service's own message if a step fails. */
	private function ok( $result ): array {
		if ( ! $result->ok ) {
			throw new \RuntimeException( implode( ' ', (array) $result->errors ) );
		}
		return (array) $result->data;
	}

	private function build( Repo\EditionRepository $editions ): void {
		$audit        = new AuditLogger( new Repo\AuditRepository() );
		$houses       = new Repo\HouseRepository();
		$events       = new Repo\EventRepository();
		$rounds       = new Repo\RoundRepository();
		$participants = new Repo\ParticipantRepository();
		$results      = new Repo\ResultRepository();
		$sets         = new Repo\ResultSetRepository();
		$teams        = new Repo\TeamRepository();
		$schedule     = new Repo\ScheduleRepository();
		$scoring      = new Repo\ScoringRepository();
		$lookups      = array();
		foreach ( array( 'event_types', 'age_groups', 'divisions', 'venues' ) as $kind ) {
			$lookups[ $kind ] = new Repo\LookupRepository( $kind );
		}

		$edition_service = new EditionService( $editions, $audit );
		$rulesets        = new RulesetService( $scoring, $editions, $lookups['age_groups'], $audit );
		$timezone        = wp_timezone_string();

		$edition = (int) $this->ok(
			$edition_service->create(
				array(
					'title'          => 'Demo Meet',
					'edition_year'   => (int) gmdate( 'Y' ),
					'timezone'       => in_array( $timezone, timezone_identifiers_list(), true ) ? $timezone : 'UTC',
					'countdown_at'   => wp_date( 'Y-m-d\TH:i', time() + 14 * DAY_IN_SECONDS ),
					'public_visible' => 1,
					'name_display'   => 'full',
				)
			)
		)['id'];
		update_option( self::OPTION, $edition, false ); // Saved first, so a failure can be cleaned up.
		$this->ok( $edition_service->set_current( $edition ) );
		$this->ok( $edition_service->change_status( $edition, 'active' ) );

		$house_service = new HouseService( $houses, $editions, $audit, $participants, $results );
		$house_ids     = array();
		foreach ( array( 'Red' => '#d62828', 'Blue' => '#1d4ed8', 'Green' => '#15803d', 'Yellow' => '#eab308' ) as $name => $colour ) {
			$house_ids[] = (int) $this->ok(
				$house_service->create( $edition, array( 'name' => $name . ' House', 'short_code' => strtoupper( $name ), 'colour' => $colour, 'captain_name' => $name . ' Demo Captain' ) )
			)['id'];
			$house = end( $house_ids );
			$this->account( 'demo_captain_' . strtolower( $name ), $name . ' Captain', 'ssm_captain', $house );
			$this->account( 'demo_teacher_' . strtolower( $name ), $name . ' House Teacher', 'ssm_house_teacher', $house );
		}

		$lookup_service = new LookupService( $lookups, $events, $schedule, $editions, $audit, $participants, $scoring, $results );
		$add            = fn( string $kind, array $input ): int => (int) $this->ok( $lookup_service->create( $kind, $edition, $input ) )['id'];
		$ages           = array( 'Under 14' => $add( 'age_groups', array( 'name' => 'Under 14' ) ), 'Under 17' => $add( 'age_groups', array( 'name' => 'Under 17' ) ) );
		$divisions      = array( 'Boys' => $add( 'divisions', array( 'name' => 'Boys' ) ), 'Girls' => $add( 'divisions', array( 'name' => 'Girls' ) ) );
		$disciplines    = array(
			'100 m'     => array( $add( 'event_types', array( 'name' => 'Track', 'measure' => 'time' ) ), array( '12.41', '12.68', '12.90', '13.15', '13.32', '13.57', '13.80', '14.02' ) ),
			'Long Jump' => array( $add( 'event_types', array( 'name' => 'Field', 'measure' => 'distance' ) ), array( '5.12', '4.96', '4.81', '4.70', '4.55', '4.43', '4.30', '4.18' ) ),
		);

		$this->ok( $rulesets->set_active( (int) $this->ok( $rulesets->create_standard( $edition ) )['id'] ) );

		$athlete_service = new ParticipantService( $participants, $editions, $houses, $lookups, $teams, $audit, $results );
		$event_service   = new EventService( $events, $rounds, $lookups, $editions, $audit, $results );
		$result_service  = new ResultService( $sets, $results, $rounds, $events, $editions, $participants, $teams, $lookups['event_types'], $rulesets, $audit );

		$venues      = array( $add( 'venues', array( 'name' => 'Main Ground' ) ), $add( 'venues', array( 'name' => 'Sports Hall' ) ) );
		$relay_type  = $add( 'event_types', array( 'name' => 'Relay', 'measure' => 'time', 'is_relay' => 1 ) );
		$schedules   = new ScheduleService( $schedule, $rounds, $events, $lookups['venues'], $editions, $audit );
		$team_service = new TeamService( $teams, $participants, $events, $houses, $lookups, $editions, $audit, $results );
		$entries     = new Repo\EntryRepository();
		$draw        = new DrawService();
		$day         = time() + 14 * DAY_IN_SECONDS;
		$slot        = 0;
		$all_events  = array();
		$timetable   = function ( int $round, bool $finished ) use ( $schedules, $venues, $day, &$slot ): void {
			$start = wp_date( 'Y-m-d', $day ) . sprintf( 'T%02d:%02d', 8 + intdiv( $slot * 30, 60 ), ( $slot * 30 ) % 60 );
			$this->ok( $schedules->create( $round, array( 'venue_id' => $venues[ $slot % 2 ], 'starts_at' => $start, 'status' => $finished ? 'completed' : 'scheduled' ) ) );
			++$slot;
		};

		$number = 0;
		$code   = 0;
		foreach ( $ages as $age_name => $age_id ) {
			foreach ( $divisions as $division_name => $division_id ) {
				$athletes = array();
				for ( $i = 0; $i < 16; $i++ ) { // Four from each house.
					++$number;
					$athletes[] = (int) $this->ok(
						$athlete_service->create( $edition, array( 'display_name' => "Demo Athlete {$number}", 'house_id' => $house_ids[ $i % 4 ], 'age_group_id' => $age_id, 'division_id' => $division_id, 'school_ref' => sprintf( 'D%03d', $number ) ) )
					)['id'];
				}
				foreach ( $disciplines as $discipline => list( $type_id, $marks ) ) {
					++$code;
					$event = (int) $this->ok(
						$event_service->create( $edition, array( 'code' => 'D' . $code, 'name' => "{$discipline} {$age_name} {$division_name}", 'event_type_id' => $type_id, 'age_group_id' => $age_id, 'division_id' => $division_id ) )
					)['id'];
					$all_events[] = $event;
					$round        = (int) $rounds->for_event( $event )[0]['id'];
					for ( $i = 0; $i < 8; $i++ ) { // Two approved entries per house.
						if ( ! $entries->insert( array( 'edition_id' => $edition, 'event_id' => $event, 'participant_id' => $athletes[ $i ], 'house_id' => $house_ids[ $i % 4 ], 'status' => 'approved', 'created_by' => get_current_user_id(), 'created_at' => Time::now_utc() ) ) ) {
							throw new \RuntimeException( 'An entry could not be saved.' );
						}
					}
					$this->done( ( new EntryService() )->set_lock( $edition, $event, true ) ); // Draws need locked entries.
					$this->done( $draw->generate( $event, 8 ) );
					$timetable( $round, $code <= 5 );
					if ( $code > 5 ) {
						continue; // Left without results, for practising.
					}
					$set   = (int) $this->ok( $result_service->start( $round ) )['id'];
					$rows  = array();
					foreach ( $marks as $place => $mark ) {
						$rows[] = array( 'competitor' => $athletes[ ( $place + $code ) % 8 ], 'position' => (string) ( $place + 1 ), 'performance' => $mark, 'outcome' => 'finished' );
					}
					$this->ok( $result_service->save( $set, $rows, (int) $sets->find( $set )['row_version'] ) );
					$this->ok( $result_service->submit( $set ) );
					$this->ok( $result_service->approve( $set ) );
				}
			}
		}

		// One relay with four teams, ready to run.
		$relay = (int) $this->ok(
			$event_service->create( $edition, array( 'code' => 'D9', 'name' => '4 x 100 m Under 17 Girls', 'event_type_id' => $relay_type, 'age_group_id' => $ages['Under 17'], 'division_id' => $divisions['Girls'] ) )
		)['id'];
		foreach ( $house_ids as $h => $house ) {
			$members = array( $athletes[ $h ], $athletes[ $h + 4 ], $athletes[ $h + 8 ], $athletes[ $h + 12 ] ); // $athletes holds the last group.
			$this->ok( $team_service->create( $relay, $house, '', $members ) );
		}
		$this->done( ( new EntryService() )->set_lock( $edition, $relay, true ) );
		$this->done( $draw->generate( $relay, 8 ) );
		$timetable( (int) $rounds->for_event( $relay )[0]['id'], false );
		$all_events[] = $relay;

		// One event still open, so captains can try entering athletes.
		$open = (int) $this->ok(
			$event_service->create( $edition, array( 'code' => 'D10', 'name' => '200 m Under 17 Boys', 'event_type_id' => $disciplines['100 m'][0], 'age_group_id' => $ages['Under 17'], 'division_id' => $divisions['Boys'] ) )
		)['id'];
		$timetable( (int) $rounds->for_event( $open )[0]['id'], false );

		$this->account( 'demo_meet_teacher', 'Demo Meet Teacher', 'ssm_meet_teacher' );
		$judges = new JudgeService();
		foreach ( array( 'demo_judge_1' => array_slice( $all_events, 5 ), 'demo_judge_2' => array_slice( $all_events, 0, 5 ) ) as $login => $mine ) {
			$this->done( $judges->assign( $this->account( $login, ucwords( str_replace( '_', ' ', $login ) ), 'ssm_judge' ), $mine ) );
		}

		// Open entries so captains can try adding more.
		update_option( 'ssm_entry_rules_' . $edition, array( 'open' => 1, 'cutoff' => gmdate( 'Y' ) . '-01-31', 'max_age' => array( $ages['Under 14'] => 13, $ages['Under 17'] => 16 ), 'per_athlete' => 0, 'per_house' => 3, 'type' => array() ), false );

		$awards = new AwardService();
		foreach ( array( '5', '3', '2' ) as $i => $points ) {
			$this->done( $awards->give( $edition, $house_ids[ $i ], $points, 'March past (demo)' ) );
		}

		$announcements = new AnnouncementService( new Repo\AnnouncementRepository(), $editions, $audit );
		$this->ok(
			$announcements->create( $edition, array( 'title' => 'This is a demo meet', 'body' => 'All names and results are made up. Remove the demo before entering real students.', 'status' => 'published', 'is_pinned' => 1 ) )
		);
		foreach ( array( 'Entries are open' => 'House captains can add athletes from the staff login page.', 'March past points added' => 'Points for the march past now count in the standings.' ) as $title => $body ) {
			$this->ok( $announcements->create( $edition, array( 'title' => $title, 'body' => $body, 'status' => 'published' ) ) );
		}
	}
}
