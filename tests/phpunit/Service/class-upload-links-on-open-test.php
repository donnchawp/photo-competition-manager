<?php
/**
 * Tests for sending upload links when uploads open.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Registration;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Service\Upload_Links_On_Open;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

class Upload_Links_On_Open_Test extends WP_UnitTestCase {

	/**
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * @var Entrants_Repository
	 */
	private $entrants;

	/**
	 * @var int
	 */
	private $type_id;

	/**
	 * Recipients of every email sent.
	 *
	 * @var string[]
	 */
	private $sent_to = array();

	/**
	 * Body of the last email sent.
	 *
	 * @var string
	 */
	private $last_message = '';

	public function set_up(): void {
		parent::set_up();

		Type_Fixtures::clear();
		$this->type_id      = Type_Fixtures::create( 'Individual' );
		$this->competitions = new Competitions_Repository();
		$this->entrants     = new Entrants_Repository();

		add_filter( 'wp_mail', array( $this, 'capture_mail' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_mail', array( $this, 'capture_mail' ) );
		parent::tear_down();
	}

	public function capture_mail( array $atts ): array {
		$this->sent_to[]    = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		$this->last_message = (string) $atts['message'];

		return $atts;
	}

	/**
	 * A competition for selected entrants that takes registrations.
	 *
	 * @param array<string, mixed> $overrides Fields to change; 'open' is days from now.
	 * @return object
	 */
	private function competition( array $overrides = array() ): object {
		static $count = 0;
		++$count;

		$open = $overrides['open'] ?? -1;
		unset( $overrides['open'] );

		$id = $this->competitions->create(
			$overrides + array(
				'type_id'           => $this->type_id,
				'title'             => 'Show ' . $count,
				'open_date'         => gmdate( 'Y-m-d H:i:s', time() + $open * DAY_IN_SECONDS ),
				'close_date'        => gmdate( 'Y-m-d H:i:s', time() + 10 * DAY_IN_SECONDS ),
				'entry_mode'        => 'selected',
				'registration_open' => true,
				'settings'          => array(
					'categories' => array(
						array(
							'label' => 'Open',
							'slug'  => 'open',
							'quota' => 2,
						),
					),
					'urls'       => array( 'upload_page' => 'https://example.com/upload/' ),
				),
			)
		);
		$this->assertIsInt( $id );

		return $this->competitions->find( $id );
	}

	/**
	 * An entrant added without being sent anything, as an admin adding them
	 * before uploads open, or someone confirming then.
	 *
	 * @param object $competition Competition row.
	 * @param string $email       Email address.
	 * @return int Member ID.
	 */
	private function entrant( object $competition, string $email ): int {
		$id = ( new Members_Repository() )->create(
			array(
				'name'    => $email,
				'email'   => $email,
				'grade'   => 'beginner',
				'active'  => 1,
				'type_id' => $this->type_id,
			)
		);
		$this->assertIsInt( $id );
		$this->entrants->add( (int) $competition->id, $id );

		return $id;
	}

	private function on_open(): Upload_Links_On_Open {
		return new Upload_Links_On_Open();
	}

	public function test_opening_sends_each_entrant_one_upload_link(): void {
		$competition = $this->competition();
		$this->entrant( $competition, 'ann@example.com' );
		$this->entrant( $competition, 'bob@example.com' );

		$this->on_open()->send( (int) $competition->id );

		$this->assertEqualsCanonicalizing( array( 'ann@example.com', 'bob@example.com' ), $this->sent_to );
	}

	public function test_an_entrant_already_sent_a_link_is_not_sent_another(): void {
		$competition = $this->competition();
		$this->entrant( $competition, 'ann@example.com' );
		$bob = $this->entrant( $competition, 'bob@example.com' );
		( new Upload_Link_Service() )->send_to_member( (int) $competition->id, $bob, true );
		$this->sent_to = array();

		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array( 'ann@example.com' ), $this->sent_to );
	}

	public function test_an_entrant_who_confirmed_while_uploads_were_open_is_not_sent_another(): void {
		$competition  = $this->competition();
		$registration = new Registration();
		$registration->request( (int) $competition->id, 'Cat', 'cat@example.com', 'beginner', 'https://example.com/register/' );
		preg_match( '#https://example\.com/register/[^"\s<]*#', $this->last_message, $match );
		parse_str( (string) wp_parse_url( html_entity_decode( $match[0] ?? '' ), PHP_URL_QUERY ), $args );
		$this->assertSame( 'registered', $registration->confirm( (string) ( $args[ Registration::QUERY_ARG ] ?? '' ) )['status'] );
		$this->sent_to = array();

		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array(), $this->sent_to );
	}

	public function test_it_sends_once_however_often_it_fires(): void {
		$competition = $this->competition();
		$this->entrant( $competition, 'ann@example.com' );
		$this->on_open()->send( (int) $competition->id );
		$this->entrant( $competition, 'bob@example.com' );
		$this->sent_to = array();

		$this->on_open()->send( (int) $competition->id );
		Workflow_Fixtures::close_uploads( (int) $competition->id );
		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array(), $this->sent_to );
	}

	public function test_a_competition_open_to_everyone_in_its_type_sends_nothing(): void {
		$competition = $this->competition( array( 'entry_mode' => 'all' ) );
		$this->entrant( $competition, 'ann@example.com' );

		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array(), $this->sent_to );
	}

	public function test_selected_entrants_without_registration_send_nothing(): void {
		$competition = $this->competition( array( 'registration_open' => false ) );
		$this->entrant( $competition, 'ann@example.com' );

		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array(), $this->sent_to );
	}

	public function test_firing_before_uploads_open_sends_nothing_and_still_sends_once_they_do(): void {
		$competition = $this->competition( array( 'open' => 2 ) );
		$this->entrant( $competition, 'ann@example.com' );

		$this->on_open()->send( (int) $competition->id );
		$this->assertSame( array(), $this->sent_to );

		$this->competitions->update( (int) $competition->id, array( 'open_date' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array( 'ann@example.com' ), $this->sent_to );
	}

	public function test_the_send_is_in_the_competitions_event_log(): void {
		$competition = $this->competition();
		$this->entrant( $competition, 'ann@example.com' );

		$this->on_open()->send( (int) $competition->id );

		$types = wp_list_pluck( ( new Logs_Repository() )->find_by_competition( (int) $competition->id ), 'event_type' );
		$this->assertContains( Upload_Links_On_Open::EVENT, $types );
	}

	public function test_without_an_upload_page_nothing_is_recorded_so_the_next_save_sends(): void {
		$competition = $this->competition( array( 'settings' => array( 'urls' => array() ) ) );
		$this->entrant( $competition, 'ann@example.com' );

		$this->on_open()->send( (int) $competition->id );
		$this->on_open()->schedule( $this->competitions->find( (int) $competition->id ) );

		$this->assertSame( array(), $this->sent_to );
		$this->assertCount( 1, $this->scheduled( Upload_Links_On_Open::HOOK ) );
	}

	public function test_an_entrant_whose_link_has_expired_is_sent_a_new_one(): void {
		global $wpdb;

		$competition = $this->competition();
		$ann         = $this->entrant( $competition, 'ann@example.com' );
		( new Upload_Link_Service() )->send_to_member( (int) $competition->id, $ann, true );
		$wpdb->update(
			$wpdb->prefix . 'photocomp_upload_tokens',
			array(
				'sent_at'    => gmdate( 'Y-m-d H:i:s', time() - 15 * DAY_IN_SECONDS ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
			),
			array( 'member_id' => $ann )
		);
		$this->sent_to = array();

		$this->on_open()->send( (int) $competition->id );

		$this->assertSame( array( 'ann@example.com' ), $this->sent_to );
	}

	public function test_saving_an_open_competition_without_registration_schedules_nothing(): void {
		$competition = $this->competition( array( 'entry_mode' => 'all' ) );

		$this->on_open()->schedule( $competition );

		$this->assertSame( array(), $this->scheduled( Upload_Links_On_Open::HOOK ) );
	}

	public function test_it_is_scheduled_for_the_open_date_and_moves_with_it(): void {
		$competition = $this->competition( array( 'open' => 2 ) );
		$on_open     = $this->on_open();

		$on_open->schedule( $competition );
		$first = wp_next_scheduled( Upload_Links_On_Open::HOOK, array( (int) $competition->id ) );

		$this->competitions->update( (int) $competition->id, array( 'open_date' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ) ) );
		$on_open->schedule( $this->competitions->find( (int) $competition->id ) );

		$this->assertSame( strtotime( $competition->open_date . ' UTC' ), $first );
		$this->assertSame(
			strtotime( $this->competitions->find( (int) $competition->id )->open_date . ' UTC' ),
			wp_next_scheduled( Upload_Links_On_Open::HOOK, array( (int) $competition->id ) )
		);
		$this->assertCount( 1, $this->scheduled( Upload_Links_On_Open::HOOK ), 'the old time is cleared' );
	}

	public function test_opening_uploads_early_sends_on_the_next_run(): void {
		$competition = $this->competition( array( 'open' => 2 ) );
		$on_open     = $this->on_open();
		$on_open->schedule( $competition );

		$this->competitions->update( (int) $competition->id, array( 'open_date' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
		$on_open->schedule( $this->competitions->find( (int) $competition->id ) );

		$this->assertLessThanOrEqual( time(), wp_next_scheduled( Upload_Links_On_Open::HOOK, array( (int) $competition->id ) ) );
		$this->assertCount( 1, $this->scheduled( Upload_Links_On_Open::HOOK ) );
	}

	public function test_once_sent_saving_schedules_nothing(): void {
		$competition = $this->competition();
		$this->entrant( $competition, 'ann@example.com' );
		$on_open = $this->on_open();
		$on_open->send( (int) $competition->id );

		$on_open->schedule( $this->competitions->find( (int) $competition->id ) );

		$this->assertSame( array(), $this->scheduled( Upload_Links_On_Open::HOOK ) );
	}

	public function test_a_competition_whose_uploads_have_closed_schedules_nothing(): void {
		$competition = $this->competition( array( 'open' => -3 ) );
		$this->competitions->update( (int) $competition->id, array( 'close_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );

		$this->on_open()->schedule( $this->competitions->find( (int) $competition->id ) );

		$this->assertSame( array(), $this->scheduled( Upload_Links_On_Open::HOOK ) );
	}

	/**
	 * The events scheduled for a hook.
	 *
	 * @param string $hook Cron hook.
	 * @return array<int, array{time: int, args: array}>
	 */
	private function scheduled( string $hook ): array {
		$events = array();
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks[ $hook ] ?? array() as $event ) {
				$events[] = array(
					'time' => (int) $timestamp,
					'args' => $event['args'],
				);
			}
		}

		return $events;
	}
}
