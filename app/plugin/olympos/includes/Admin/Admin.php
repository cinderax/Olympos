<?php
namespace SchoolSportsMeet\Admin;

use SchoolSportsMeet\Admin\Pages\AnnouncementsPage;
use SchoolSportsMeet\Admin\Pages\AuditPage;
use SchoolSportsMeet\Admin\Pages\DashboardPage;
use SchoolSportsMeet\Admin\Pages\EditionsPage;
use SchoolSportsMeet\Admin\Pages\EventsPage;
use SchoolSportsMeet\Admin\Pages\ExportsPage;
use SchoolSportsMeet\Admin\Pages\HousesPage;
use SchoolSportsMeet\Admin\Pages\ImportPage;
use SchoolSportsMeet\Admin\Pages\ParticipantsPage;
use SchoolSportsMeet\Admin\Pages\ResultsPage;
use SchoolSportsMeet\Admin\Pages\ScoringPage;
use SchoolSportsMeet\Admin\Pages\SettingsPage;
use SchoolSportsMeet\Admin\Pages\SetupPage;
use SchoolSportsMeet\Admin\Pages\StandingsPage;
use SchoolSportsMeet\Admin\Pages\TimetablePage;
use SchoolSportsMeet\Capabilities;
use SchoolSportsMeet\Repository\AnnouncementRepository;
use SchoolSportsMeet\Repository\AuditRepository;
use SchoolSportsMeet\Repository\EditionRepository;
use SchoolSportsMeet\Repository\EventRepository;
use SchoolSportsMeet\Repository\HouseRepository;
use SchoolSportsMeet\Repository\LookupRepository;
use SchoolSportsMeet\Repository\ParticipantRepository;
use SchoolSportsMeet\Repository\ResultRepository;
use SchoolSportsMeet\Repository\ResultSetRepository;
use SchoolSportsMeet\Repository\RoundRepository;
use SchoolSportsMeet\Repository\ScheduleRepository;
use SchoolSportsMeet\Repository\ScoringRepository;
use SchoolSportsMeet\Repository\TeamRepository;
use SchoolSportsMeet\Services\AnnouncementService;
use SchoolSportsMeet\Services\AuditLogger;
use SchoolSportsMeet\Services\CsvImportService;
use SchoolSportsMeet\Services\EditionService;
use SchoolSportsMeet\Services\EventService;
use SchoolSportsMeet\Services\ExportService;
use SchoolSportsMeet\Services\HouseService;
use SchoolSportsMeet\Services\LookupService;
use SchoolSportsMeet\Services\ParticipantService;
use SchoolSportsMeet\Services\ResultService;
use SchoolSportsMeet\Services\RoundService;
use SchoolSportsMeet\Services\RulesetService;
use SchoolSportsMeet\Services\ScheduleService;
use SchoolSportsMeet\Services\SetupCopyService;
use SchoolSportsMeet\Services\StandingsService;
use SchoolSportsMeet\Services\TeamService;

defined( 'ABSPATH' ) || exit;

/** Wires repositories, services and admin screens together and registers the Sports Meet menu. */
final class Admin {

	private DashboardPage $dashboard;
	private EditionsPage $editions_page;
	private HousesPage $houses_page;
	private SetupPage $setup_page;
	private EventsPage $events_page;
	private TimetablePage $timetable_page;
	private ParticipantsPage $participants_page;
	private ScoringPage $scoring_page;
	private ResultsPage $results_page;
	private StandingsPage $standings_page;
	private AnnouncementsPage $announcements_page;
	private ExportsPage $exports_page;
	private ImportPage $import_page;
	private AuditPage $audit_page;
	private SettingsPage $settings_page;

	public function __construct() {
		$edition_repo  = new EditionRepository();
		$house_repo    = new HouseRepository();
		$audit_repo    = new AuditRepository();
		$event_repo    = new EventRepository();
		$round_repo    = new RoundRepository();
		$schedule_repo = new ScheduleRepository();
		$participant_repo = new ParticipantRepository();
		$team_repo     = new TeamRepository();
		$scoring_repo  = new ScoringRepository();
		$result_set_repo = new ResultSetRepository();
		$result_repo     = new ResultRepository();
		$announcement_repo = new AnnouncementRepository();
		$lookups       = array(
			'event_types' => new LookupRepository( 'event_types' ),
			'age_groups'  => new LookupRepository( 'age_groups' ),
			'divisions'   => new LookupRepository( 'divisions' ),
			'venues'      => new LookupRepository( 'venues' ),
		);
		$audit = new AuditLogger( $audit_repo );

		$edition_service  = new EditionService( $edition_repo, $audit );
		$house_service    = new HouseService( $house_repo, $edition_repo, $audit, $participant_repo, $result_repo );
		$lookup_service   = new LookupService( $lookups, $event_repo, $schedule_repo, $edition_repo, $audit, $participant_repo, $scoring_repo, $result_repo );
		$event_service    = new EventService( $event_repo, $round_repo, $lookups, $edition_repo, $audit, $result_repo );
		$round_service    = new RoundService( $round_repo, $event_repo, $schedule_repo, $edition_repo, $audit, $result_set_repo );
		$schedule_service = new ScheduleService( $schedule_repo, $round_repo, $event_repo, $lookups['venues'], $edition_repo, $audit );
		$copier           = new SetupCopyService( $lookups, $event_repo, $round_repo, $edition_repo, $audit, $scoring_repo );
		$ruleset_service     = new RulesetService( $scoring_repo, $edition_repo, $lookups['age_groups'], $audit );
		$participant_service = new ParticipantService( $participant_repo, $edition_repo, $house_repo, $lookups, $team_repo, $audit, $result_repo );
		$team_service        = new TeamService( $team_repo, $participant_repo, $event_repo, $house_repo, $lookups, $edition_repo, $audit, $result_repo );
		$result_service      = new ResultService( $result_set_repo, $result_repo, $round_repo, $event_repo, $edition_repo, $participant_repo, $team_repo, $lookups['event_types'], $ruleset_service, $audit );
		$standings_service   = new StandingsService( $result_repo, $house_repo, $edition_repo, $scoring_repo );
		$announcement_service = new AnnouncementService( $announcement_repo, $edition_repo, $audit );
		$export_service       = new ExportService( $edition_repo, $house_repo, $event_repo, $round_repo, $schedule_repo, $result_set_repo, $result_repo, $standings_service, $audit );
		$importer            = new CsvImportService( $edition_repo, $lookups, $event_repo, $round_repo, $schedule_repo, $event_service, $schedule_service, $house_repo, $participant_repo, $participant_service );

		$this->dashboard      = new DashboardPage( $edition_repo, $house_repo, $event_repo, $round_repo, $schedule_repo, $participant_repo, $scoring_repo, $result_set_repo );
		$this->editions_page  = new EditionsPage( $edition_repo, $house_repo, $edition_service );
		$this->houses_page    = new HousesPage( $edition_repo, $house_repo, $house_service );
		$this->setup_page     = new SetupPage( $edition_repo, $lookups, $lookup_service, $copier );
		$this->events_page    = new EventsPage( $edition_repo, $event_repo, $round_repo, $schedule_repo, $lookups, $event_service, $round_service, $schedule_service, $team_repo, $participant_repo, $house_repo, $team_service );
		$this->timetable_page = new TimetablePage( $edition_repo, $schedule_repo, $lookups['venues'], $schedule_service );
		$this->participants_page = new ParticipantsPage( $edition_repo, $house_repo, $participant_repo, $lookups, $participant_service );
		$this->scoring_page      = new ScoringPage( $edition_repo, $scoring_repo, $lookups['age_groups'], $house_repo, $ruleset_service );
		$this->results_page      = new ResultsPage( $edition_repo, $event_repo, $round_repo, $schedule_repo, $result_set_repo, $result_repo, $participant_repo, $team_repo, $house_repo, $lookups, $result_service );
		$this->standings_page    = new StandingsPage( $edition_repo, $standings_service, $result_repo, $result_set_repo, $round_repo, $lookups['event_types'] );
		$this->announcements_page = new AnnouncementsPage( $edition_repo, $announcement_repo, $announcement_service );
		$this->exports_page       = new ExportsPage( $edition_repo, $export_service );
		$this->import_page    = new ImportPage( $edition_repo, $importer );
		$this->audit_page     = new AuditPage( $audit_repo );
		$this->settings_page  = new SettingsPage();
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'migration_notice' ) );

		$this->editions_page->register();
		$this->houses_page->register();
		$this->setup_page->register();
		$this->events_page->register();
		$this->timetable_page->register();
		$this->participants_page->register();
		$this->scoring_page->register();
		$this->results_page->register();
		$this->announcements_page->register();
		$this->exports_page->register();
		$this->import_page->register();
		$this->settings_page->register();
	}

	/** Menu items are shown by capability, but every screen and every form handler re-checks it on the server. */
	public function menu(): void {
		add_menu_page( 'Olympos', 'Olympos', Capabilities::ACCESS, 'ssm', array( $this->dashboard, 'render' ), 'dashicons-awards', 26 );
		add_submenu_page( 'ssm', 'Sports Meet Dashboard', 'Dashboard', Capabilities::ACCESS, 'ssm', array( $this->dashboard, 'render' ) );
		add_submenu_page( 'ssm', 'Editions', 'Editions', Capabilities::ACCESS, 'ssm-editions', array( $this->editions_page, 'render' ) );
		add_submenu_page( 'ssm', 'Houses', 'Houses', Capabilities::ACCESS, 'ssm-houses', array( $this->houses_page, 'render' ) );
		add_submenu_page( 'ssm', 'Event Setup', 'Event Setup', Capabilities::ACCESS, 'ssm-setup', array( $this->setup_page, 'render' ) );
		add_submenu_page( 'ssm', 'Events', 'Events', Capabilities::ACCESS, 'ssm-events', array( $this->events_page, 'render' ) );
		add_submenu_page( 'ssm', 'Timetable', 'Timetable', Capabilities::ACCESS, 'ssm-timetable', array( $this->timetable_page, 'render' ) );
		add_submenu_page( 'ssm', 'Results', 'Results', Capabilities::ACCESS, 'ssm-results', array( $this->results_page, 'render' ) );
		add_submenu_page( 'ssm', 'Standings', 'Standings', Capabilities::ACCESS, 'ssm-standings', array( $this->standings_page, 'render' ) );
		add_submenu_page( 'ssm', 'Announcements', 'Announcements', Capabilities::ACCESS, 'ssm-announcements', array( $this->announcements_page, 'render' ) );
		add_submenu_page( 'ssm', 'Scoring', 'Scoring', Capabilities::ACCESS, 'ssm-scoring', array( $this->scoring_page, 'render' ) );
		add_submenu_page( 'ssm', 'Athletes', 'Athletes', Capabilities::VIEW_PARTICIPANTS, 'ssm-athletes', array( $this->participants_page, 'render' ) );
		if ( current_user_can( Capabilities::MANAGE_EVENTS ) || current_user_can( Capabilities::MANAGE_PARTICIPANTS ) ) {
			add_submenu_page( 'ssm', 'Import from CSV', 'Import CSV', Capabilities::ACCESS, 'ssm-import', array( $this->import_page, 'render' ) );
		}
		add_submenu_page( 'ssm', 'Reports & Exports', 'Exports', Capabilities::EXPORT_DATA, 'ssm-exports', array( $this->exports_page, 'render' ) );
		add_submenu_page( 'ssm', 'Audit History', 'Audit History', Capabilities::VIEW_AUDIT_LOG, 'ssm-audit', array( $this->audit_page, 'render' ) );
		add_submenu_page( 'ssm', 'Sports Meet Settings', 'Settings', Capabilities::MANAGE_SETTINGS, 'ssm-settings', array( $this->settings_page, 'render' ) );
	}

	public function assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 !== strpos( $page, 'ssm' ) ) {
			return;
		}
		wp_enqueue_style( 'ssm-fonts', SSM_PLUGIN_URL . 'assets/fonts/fonts.css', array(), SSM_VERSION );
		wp_enqueue_style( 'ssm-admin', SSM_PLUGIN_URL . 'assets/admin.css', array( 'ssm-fonts' ), SSM_VERSION );

		if ( in_array( $page, array( 'ssm-houses', 'ssm-settings', 'ssm-announcements' ), true ) ) {
			wp_enqueue_media();
			wp_enqueue_script( 'ssm-admin', SSM_PLUGIN_URL . 'assets/admin.js', array( 'media-editor' ), SSM_VERSION, true );
		}
	}

	public function migration_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$error = get_transient( 'ssm_migration_error' );
		if ( $error ) {
			echo '<div class="notice notice-error"><p><strong>Olympos:</strong> the database could not be updated. '
				. esc_html( (string) $error ) . '</p></div>';
		}
	}
}
