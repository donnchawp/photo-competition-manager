<?php
/**
 * Tests for Registration: people and clubs making themselves entrants.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Registrations_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Registration;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Upload_Link_Assertions;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * Registration is open for selected-entrants competitions with the switch on;
 * a registration counts once its emailed link is confirmed.
 *
 * @covers \PhotoCompetitionManager\Service\Registration
 */
class Registration_Test extends WP_UnitTestCase {
	use Upload_Link_Assertions;
	use \PhotoCompetitionManager\Tests\Sent_Mail;

	const PAGE = 'https://example.com/register/';

	/**
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * @var Entrants_Repository
	 */
	private $entrants;

	/**
	 * Type IDs by name.
	 *
	 * @var array<string, int>
	 */
	private $types;

	public function set_up(): void {
		parent::set_up();

		Type_Fixtures::clear();
		$this->types = array(
			'Individual' => Type_Fixtures::create( 'Individual', array(), array( 'advanced' ) ),
			'Interclub'  => (int) ( new Competition_Types_Repository() )->create(
				'Interclub',
				array(
					'categories' => array(
						array(
							'label' => 'Open',
							'slug'  => 'open',
							'quota' => 2,
						),
					),
					'interclub'  => array( 'enabled' => true ),
				)
			),
		);

		$this->competitions = new Competitions_Repository();
		$this->members      = new Members_Repository();
		$this->entrants     = new Entrants_Repository();

		$this->catch_mail();
	}

	/**
	 * Create a competition.
	 *
	 * @param array<string, mixed> $overrides Fields to change: open/close as day offsets, type, interclub, and repository fields.
	 * @return object Competition row.
	 */
	private function competition( array $overrides = array() ): object {
		static $count = 0;
		++$count;

		$overrides += array(
			'open'      => -1,
			'close'     => 10,
			'type'      => 'Individual',
			'interclub' => false,
		);

		$id = $this->competitions->create(
			array_diff_key( $overrides, array_flip( array( 'open', 'close', 'type', 'interclub' ) ) ) + array(
				'type_id'           => $this->types[ $overrides['type'] ],
				'title'             => 'Show ' . $count,
				'open_date'         => gmdate( 'Y-m-d H:i:s', time() + $overrides['open'] * DAY_IN_SECONDS ),
				'close_date'        => gmdate( 'Y-m-d H:i:s', time() + $overrides['close'] * DAY_IN_SECONDS ),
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
					'interclub'  => array( 'enabled' => $overrides['interclub'] ),
				),
			)
		);
		$this->assertIsInt( $id );

		return $this->competitions->find( $id );
	}

	/**
	 * Create a member.
	 *
	 * @param string   $email  Email.
	 * @param string|null $type   Type name, or null for none.
	 * @param string      $grade  Grade slug.
	 * @param bool        $active Whether active.
	 * @return int Member ID.
	 */
	private function member( string $email, ?string $type = 'Individual', string $grade = 'beginner', bool $active = true ): int {
		$id = $this->members->create(
			array(
				'name'    => 'Ann On File',
				'email'   => $email,
				'grade'   => $grade,
				'active'  => $active,
				'type_id' => null === $type ? null : $this->types[ $type ],
			)
		);
		$this->assertIsInt( $id );

		return $id;
	}

	/**
	 * Ask for a sign-up link, returning the key from the emailed link.
	 *
	 * @param object        $competition Competition row.
	 * @param string        $email       Email typed in.
	 * @param callable|null $clock       Clock for the request.
	 * @param bool          $opt_out     Whether the box to stop announcements was ticked.
	 * @return string Key, or '' when no link was emailed.
	 */
	private function register( object $competition, string $email = 'new@example.com', ?callable $clock = null, bool $opt_out = false ): string {
		$before = count( $this->sent_mail );
		$this->assertTrue( ( new Registration( $clock ) )->request( (int) $competition->id, $email, self::PAGE, $opt_out ) );

		$sent = array_slice( $this->sent_mail, $before );
		if ( ! $sent ) {
			return '';
		}

		preg_match( '#' . preg_quote( self::PAGE, '#' ) . '[^"\s<]*#', (string) $sent[0]['message'], $match );
		parse_str( (string) wp_parse_url( html_entity_decode( $match[0] ?? '' ), PHP_URL_QUERY ), $args );

		return (string) ( $args[ Registration::QUERY_ARG ] ?? '' );
	}

	/**
	 * Finish signing up from the emailed link's page.
	 *
	 * @param string        $key   Key from the link.
	 * @param string        $name  Name submitted.
	 * @param string        $grade Grade submitted.
	 * @param callable|null $clock Clock.
	 * @return array{status: string, message: string}
	 */
	private function confirm( string $key, string $name = 'New Person', string $grade = 'beginner', ?callable $clock = null ): array {
		return ( new Registration( $clock ) )->confirm( $key, $name, $grade );
	}

	public function test_only_competitions_open_for_registration_are_listed(): void {
		$open       = $this->competition();
		$scheduled  = $this->competition(
			array(
				'open'  => 20,
				'close' => 30,
			)
		);
		$everyone   = $this->competition(
			array(
				'open'       => 40,
				'close'      => 50,
				'entry_mode' => 'all',
			)
		);
		$switch_off = $this->competition(
			array(
				'open'              => 60,
				'close'             => 70,
				'registration_open' => false,
			)
		);
		$past_close = $this->competition(
			array(
				'open'                => 80,
				'close'               => 90,
				'registration_closes' => gmdate( 'Y-m-d H:i:s', time() - 60 ),
			)
		);

		$listed = wp_list_pluck( ( new Registration() )->open_competitions(), 'id' );

		$this->assertEqualsCanonicalizing( array( $open->id, $scheduled->id ), $listed );
		$this->assertNotContains( $everyone->id, $listed );
		$this->assertNotContains( $switch_off->id, $listed );
		$this->assertNotContains( $past_close->id, $listed );

		Workflow_Fixtures::close_uploads( (int) $open->id );
		$this->assertSame( array( $scheduled->id ), wp_list_pluck( ( new Registration() )->open_competitions(), 'id' ), 'closing uploads closes registration' );
	}

	public function test_registering_creates_nothing_until_the_emailed_link_is_confirmed(): void {
		$competition = $this->competition();

		$key = $this->register( $competition );

		$this->assertNotSame( '', $key );
		$this->assertCount( 1, $this->mails_to( 'new@example.com' ) );
		$this->assertNull( $this->members->find_by_email( 'new@example.com' ) );
		$this->assertSame( array(), $this->entrants->member_ids( (int) $competition->id ) );
	}

	public function test_the_link_email_asks_them_to_finish_signing_up(): void {
		$competition = $this->competition();

		$this->register( $competition, 'new@example.com' );

		$mail = $this->mails_to( 'new@example.com' )[0];
		$this->assertStringEndsWith( ' Finish signing up for ' . $competition->title, $mail['subject'] );
		$this->assertMatchesRegularExpression( '#<a [^>]*href="' . preg_quote( self::PAGE, '#' ) . '[^"]*"[^>]*>\s*Finish signing up\s*</a>#', $mail['message'] );
	}

	public function test_a_new_address_a_member_and_a_deactivated_member_get_the_same_response(): void {
		$competition = $this->competition();
		$this->member( 'member@example.com' );
		$this->member( 'gone@example.com', 'Individual', 'beginner', false );

		// register() asserts the request returns true for each.
		foreach ( array( 'new@example.com', 'member@example.com', 'gone@example.com' ) as $email ) {
			$this->assertNotSame( '', $this->register( $competition, $email ), $email );
		}
	}

	public function test_a_bad_address_is_refused_on_the_form(): void {
		$competition = $this->competition();

		$result = ( new Registration() )->request( (int) $competition->id, 'not an address', self::PAGE );

		$this->assertSame( 'invalid_email', $result->get_error_code() );
		$this->assertSame( array(), $this->sent_mail );
	}

	public function test_registering_for_a_competition_not_open_for_registration_is_refused(): void {
		$competition = $this->competition( array( 'registration_open' => false ) );

		$result = ( new Registration() )->request( (int) $competition->id, 'new@example.com', self::PAGE );

		$this->assertSame( 'registration_closed', $result->get_error_code() );
		$this->assertSame( array(), $this->sent_mail );
	}

	public function test_confirming_as_a_new_address_creates_a_member_tagged_with_the_type_and_an_unpaid_entrant(): void {
		$competition = $this->competition( array( 'entry_fee' => '€20' ) );
		$key         = $this->register( $competition, 'new@example.com' );

		$result = $this->confirm( $key, 'New Person', 'intermediate' );

		$this->assertSame( 'registered', $result['status'] );
		$member = $this->members->find_by_email( 'new@example.com' );
		$this->assertSame( 'New Person', $member->name );
		$this->assertSame( 'intermediate', $member->grade );
		$this->assertSame( $this->types['Individual'], (int) $this->members->find( (int) $member->id )->type_id );
		$this->assertSame( array( (int) $member->id ), $this->entrants->member_ids( (int) $competition->id ) );
		$this->assertSame( array( (int) $member->id ), $this->entrants->unpaid_member_ids( (int) $competition->id ) );
		$this->assertSame( array( (int) $member->id ), $this->entrants->registered_member_ids( (int) $competition->id ) );
	}

	/**
	 * A member can correct their name when signing up; grade and type are
	 * an admin's, whatever was posted.
	 */
	public function test_confirming_as_a_member_saves_their_name_and_keeps_their_grade_and_type(): void {
		$competition = $this->competition();
		$member_id   = $this->member( 'ann@example.com', 'Individual', 'beginner' );
		$key         = $this->register( $competition, 'ann@example.com' );

		$result = $this->confirm( $key, 'Ann Renamed', 'intermediate' );

		$this->assertSame( 'registered', $result['status'] );
		$member = $this->members->find( $member_id );
		$this->assertSame( 'Ann Renamed', $member->name );
		$this->assertSame( 'beginner', $member->grade );
		$this->assertSame( $this->types['Individual'], (int) $this->members->find( $member_id )->type_id );
		$this->assertSame( array( $member_id ), $this->entrants->member_ids( (int) $competition->id ) );

		// The organiser can find out who the new name used to be.
		$logs = ( new Logs_Repository() )->find_by_competition( (int) $competition->id, 50, 0, array( 'event_type' => 'member_renamed' ) );
		$this->assertCount( 1, $logs );
		$this->assertStringContainsString( 'Ann On File', $logs[0]->description );
		$this->assertStringContainsString( 'Ann Renamed', $logs[0]->description );
	}

	public function test_a_name_that_could_not_be_saved_leaves_the_link_working(): void {
		$competition = $this->competition();
		$member_id   = $this->member( 'ann@example.com' );
		$key         = $this->register( $competition, 'ann@example.com' );
		$fail        = static function ( string $query ): string {
			return preg_match( '/^UPDATE `\w*photocomp_members`/', $query ) ? '' : $query;
		};

		add_filter( 'query', $fail );
		$failed = $this->confirm( $key, 'Ann Renamed' );
		remove_filter( 'query', $fail );

		$this->assertSame( 'refused', $failed['status'] );
		$this->assertSame( 'registered', $this->confirm( $key, 'Ann Renamed' )['status'] );
		$this->assertSame( array( $member_id ), $this->entrants->member_ids( (int) $competition->id ) );
	}

	/**
	 * A mistake on the link's page is said there, and the link still works
	 * once it's put right.
	 */
	public function test_a_blank_name_or_a_grade_the_type_does_not_use_is_refused_and_the_link_still_works(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );

		$blank = $this->confirm( $key, ' ', 'beginner' );
		$grade = $this->confirm( $key, 'New Person', 'advanced' );

		$this->assertSame( 'invalid_input', $blank['status'] );
		$this->assertSame( 'invalid_input', $grade['status'] );
		$this->assertNull( $this->members->find_by_email( 'new@example.com' ) );
		$this->assertSame( 'registered', $this->confirm( $key, 'New Person', 'beginner' )['status'] );
	}

	public function test_a_member_submitting_a_blank_name_is_refused_and_keeps_theirs(): void {
		$competition = $this->competition();
		$member_id   = $this->member( 'ann@example.com' );
		$key         = $this->register( $competition, 'ann@example.com' );

		$this->assertSame( 'invalid_input', $this->confirm( $key, '', '' )['status'] );
		$this->assertSame( 'Ann On File', $this->members->find( $member_id )->name );
		$this->assertSame( array(), $this->entrants->member_ids( (int) $competition->id ) );
	}

	public function test_confirming_when_already_an_entrant_changes_nothing_and_says_so(): void {
		$competition = $this->competition( array( 'entry_fee' => '€20' ) );
		$member_id   = $this->member( 'ann@example.com' );
		$this->entrants->add( (int) $competition->id, $member_id );
		$key = $this->register( $competition, 'ann@example.com' );

		$result = $this->confirm( $key );

		$this->assertSame( 'already_entrant', $result['status'] );
		$this->assertSame( array(), $this->entrants->unpaid_member_ids( (int) $competition->id ), 'still paid' );
		$this->assertSame( array(), $this->entrants->registered_member_ids( (int) $competition->id ), 'still added by admin' );
	}

	/**
	 * An admin added the member, then moved them to another type. They're
	 * still entered, so they're told so, not that they can't register.
	 */
	public function test_an_entrant_moved_to_another_type_is_told_they_are_already_entered(): void {
		$competition = $this->competition();
		$member_id   = $this->member( 'ann@example.com' );
		$this->entrants->add( (int) $competition->id, $member_id );
		$this->members->set_type( $member_id, Type_Fixtures::create( 'Juniors' ) );
		$key = $this->register( $competition, 'ann@example.com' );

		$result = $this->confirm( $key );

		$this->assertSame( 'already_entrant', $result['status'] );
	}

	/**
	 * Confirm a registration that should be refused, and check nothing changed.
	 *
	 * @param object $competition Competition row.
	 * @param string $key         Key from the link.
	 * @param string $reason      Text the refusal should contain.
	 * @return void
	 */
	private function assert_refused( object $competition, string $key, string $reason ): void {
		$members_before = count( $this->members->all( 1000, false ) );

		$result = $this->confirm( $key );

		$this->assertSame( 'refused', $result['status'] );
		$this->assertStringContainsString( $reason, $result['message'] );
		$this->assertSame( array(), $this->entrants->member_ids( (int) $competition->id ) );
		$this->assertCount( $members_before, $this->members->all( 1000, false ) );
	}

	/**
	 * Opening the link says why confirming wouldn't enter them, and neither
	 * that nor a refused confirm uses it up, so once an admin fixes the
	 * reason the same link works.
	 */
	public function test_a_refused_link_says_why_when_opened_and_works_once_the_reason_is_fixed(): void {
		$competition  = $this->competition();
		$member_id    = $this->member( 'gone@example.com', 'Individual', 'beginner', false );
		$key          = $this->register( $competition, 'gone@example.com' );
		$registration = new Registration();

		$outcome = $registration->wont_enter( $registration->pending( $key ) );

		$this->assertSame( 'refused', $outcome['status'] );
		$this->assertStringContainsString( 'deactivated', $outcome['message'] );
		$this->assertSame( 'refused', $registration->confirm( $key, 'Ann', '' )['status'] );

		$this->members->set_active( $member_id, true );
		$this->assertNull( $registration->wont_enter( $registration->pending( $key ) ) );
		$this->assertSame( 'registered', $registration->confirm( $key, 'Ann', '' )['status'] );
	}

	public function test_a_deactivated_member_is_refused(): void {
		$competition = $this->competition();
		$this->member( 'gone@example.com', 'Individual', 'beginner', false );

		$this->assert_refused( $competition, $this->register( $competition, 'gone@example.com' ), 'deactivated' );
	}

	public function test_a_member_in_a_grade_the_type_does_not_use_is_refused(): void {
		$competition = $this->competition();
		$this->member( 'ann@example.com', 'Individual', 'advanced' );

		$this->assert_refused( $competition, $this->register( $competition, 'ann@example.com' ), 'grade' );
	}

	public function test_a_person_registering_for_an_interclub_competition_is_refused(): void {
		$competition = $this->competition(
			array(
				'type'      => 'Interclub',
				'interclub' => true,
			)
		);
		$this->member( 'ann@example.com', 'Individual' );

		$this->assert_refused( $competition, $this->register( $competition, 'ann@example.com' ), 'between clubs' );
		$this->assertSame( $this->types['Individual'], (int) $this->members->find_by_email( 'ann@example.com' )->type_id, 'type unchanged' );
	}

	/**
	 * A member must have a type. Nothing says whether one with none is a
	 * person or a club, so registering mustn't decide it.
	 */
	public function test_a_member_with_no_type_is_refused_and_keeps_none(): void {
		$competition = $this->competition();
		$member_id   = $this->member( 'ann@example.com', null );

		$this->assert_refused( $competition, $this->register( $competition, 'ann@example.com' ), 'no type' );
		$this->assertNull( $this->members->find( $member_id )->type_id );
	}

	public function test_a_club_registering_for_a_competition_between_people_is_refused(): void {
		$competition = $this->competition();
		$this->member( 'club@example.com', 'Interclub' );

		$this->assert_refused( $competition, $this->register( $competition, 'club@example.com' ), 'individual photographers' );
	}

	public function test_a_member_of_another_type_is_refused_and_keeps_their_type(): void {
		$competition = $this->competition();
		$juniors     = Type_Fixtures::create( 'Juniors' );
		$member_id   = $this->members->create(
			array(
				'name'    => 'Jo Junior',
				'email'   => 'jo@example.com',
				'grade'   => 'beginner',
				'type_id' => $juniors,
			)
		);

		$this->assert_refused( $competition, $this->register( $competition, 'jo@example.com' ), 'Juniors' );
		$this->assertSame( $juniors, (int) $this->members->find( $member_id )->type_id );
	}

	/**
	 * A club in one interclub type registering for another's competition
	 * isn't told its address is a person's.
	 */
	public function test_a_club_of_another_interclub_type_is_told_its_type(): void {
		$competition = $this->competition(
			array(
				'type'      => 'Interclub',
				'interclub' => true,
			)
		);
		$league      = (int) ( new Competition_Types_Repository() )->create(
			'League',
			array(
				'categories' => array(
					array(
						'label' => 'Open',
						'slug'  => 'open',
						'quota' => 2,
					),
				),
				'interclub'  => array( 'enabled' => true ),
			)
		);
		$this->members->create(
			array(
				'name'    => 'Riverside',
				'email'   => 'club@example.com',
				'grade'   => 'beginner',
				'type_id' => $league,
			)
		);

		$this->assert_refused( $competition, $this->register( $competition, 'club@example.com' ), 'League' );
	}

	public function test_a_link_confirmed_after_registration_closed_is_refused(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );
		$this->competitions->update( (int) $competition->id, array( 'registration_open' => false ) );

		$this->assert_refused( $competition, $key, 'closed' );
	}

	public function test_a_link_works_once(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );
		$this->confirm( $key );
		$this->entrants->remove( (int) $competition->id, (int) $this->members->find_by_email( 'new@example.com' )->id );

		$this->assertSame( 'invalid', $this->confirm( $key )['status'] );
		$this->assertSame( array(), $this->entrants->member_ids( (int) $competition->id ) );
	}

	/**
	 * A double-click on Confirm sends the link twice, and the browser shows
	 * the second answer: it says they're entered, and nothing happens twice.
	 */
	public function test_confirming_twice_says_registered_both_times_and_enters_once(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );
		$first       = $this->confirm( $key );
		$emails      = count( $this->mails_to( 'new@example.com' ) );

		$second = $this->confirm( $key );

		$this->assertSame( 'registered', $first['status'] );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $this->entrants->member_ids( (int) $competition->id ) );
		$this->assertCount( $emails, $this->mails_to( 'new@example.com' ), 'no second email' );
	}

	/**
	 * The second click usually lands while the first is still sending its
	 * email, before it has finished.
	 */
	public function test_a_second_confirm_while_the_first_is_sending_gets_the_same_answer(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );
		$second      = null;
		$click       = function ( $atts ) use ( $key, &$second ) {
			if ( null === $second ) {
				$second = array();
				$second = $this->confirm( $key );
			}
			return $atts;
		};
		add_filter( 'wp_mail', $click );

		$first = $this->confirm( $key );

		remove_filter( 'wp_mail', $click );
		$this->assertSame( 'registered', $first['status'] );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $this->entrants->member_ids( (int) $competition->id ) );
	}

	public function test_a_link_older_than_seven_days_does_nothing(): void {
		$competition = $this->competition();
		$key         = $this->register(
			$competition,
			'new@example.com',
			static function (): int {
				return time() - 7 * DAY_IN_SECONDS - 60;
			}
		);

		$this->assertSame( 'invalid', $this->confirm( $key )['status'] );
		$this->assertNull( $this->members->find_by_email( 'new@example.com' ) );
		$this->assertNull( ( new Registration() )->pending( $key ) );
	}

	public function test_a_link_used_after_the_registration_close_date_says_registration_has_closed(): void {
		$competition = $this->competition( array( 'registration_closes' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		$key         = $this->register( $competition );
		$later       = static function (): int {
			return time() + 2 * DAY_IN_SECONDS;
		};

		$result = $this->confirm( $key, 'New Person', 'beginner', $later );

		$this->assertSame( 'refused', $result['status'] );
		$this->assertStringContainsString( 'closed', $result['message'] );
		$this->assertNull( $this->members->find_by_email( 'new@example.com' ) );
	}

	public function test_when_the_email_cannot_be_sent_they_are_told_and_can_try_again_straight_away(): void {
		$competition = $this->competition();
		$this->member( 'member@example.com' );

		// A member and a new address get the same answer, so it doesn't say who is a member.
		foreach ( array( 'new@example.com', 'member@example.com' ) as $email ) {
			$this->fail_mail();
			$result = ( new Registration() )->request( (int) $competition->id, $email, self::PAGE );
			$this->assertWPError( $result, $email );
			$this->assertSame( 'registration_not_sent', $result->get_error_code(), $email );
			$this->assertSame( array(), ( new Registrations_Repository() )->find_by_email( $email ), 'nothing is kept about an address that was sent no link' );

			$this->catch_mail();
			$this->assertSame( 'registered', $this->confirm( $this->register( $competition, $email ) )['status'], $email );
		}
	}

	public function test_when_the_sign_up_cannot_be_saved_they_are_told_and_can_try_again_straight_away(): void {
		global $wpdb;
		$competition = $this->competition();

		$break_insert = function ( $query ) {
			return preg_match( '/^INSERT INTO `\w*photocomp_registrations`/', $query ) ? 'INSERT INTO no_such_table VALUES (1)' : $query;
		};
		add_filter( 'query', $break_insert );
		$suppress = $wpdb->suppress_errors( true );
		$result   = ( new Registration() )->request( (int) $competition->id, 'new@example.com', self::PAGE );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break_insert );

		$this->assertWPError( $result );
		$this->assertSame( 'registration_not_sent', $result->get_error_code() );
		$this->assertSame( array(), $this->sent_mail );
		$this->assertNotSame( '', $this->register( $competition, 'new@example.com' ) );
	}

	public function test_asking_again_from_the_same_address_soon_after_sends_nothing(): void {
		$competition = $this->competition();
		$this->register( $competition, 'new@example.com' );

		$this->assertSame( '', $this->register( $competition, 'NEW@example.com' ) );
		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_the_entrant_is_emailed_the_fee_how_to_pay_and_their_upload_link(): void {
		$competition = $this->competition(
			array(
				'entry_fee'            => '€20',
				'payment_instructions' => 'Pay by PayPal to treasurer@example.com',
			)
		);
		$key             = $this->register( $competition );
		$this->sent_mail = array();

		$this->confirm( $key );

		$confirmed = $this->mails_to( 'new@example.com' );
		$this->assertCount( 1, $confirmed );
		$this->assertStringContainsString( '€20', $confirmed[0]['message'] );
		$this->assertStringContainsString( 'Pay by PayPal to treasurer@example.com', $confirmed[0]['message'] );
		$member = $this->members->find_by_email( 'new@example.com' );
		$this->assert_upload_link_for( $confirmed[0]['message'], 'https://example.com/upload/', (int) $member->id, (int) $competition->id );
	}

	public function test_without_a_fee_or_open_uploads_the_entrant_email_has_neither(): void {
		$competition = $this->competition(
			array(
				'open'  => 20,
				'close' => 30,
			)
		);
		$key             = $this->register( $competition );
		$this->sent_mail = array();

		$this->confirm( $key );

		$confirmed = $this->mails_to( 'new@example.com' );
		$this->assertCount( 1, $confirmed );
		$this->assertStringNotContainsString( 'entry fee', $confirmed[0]['message'] );
		$this->assertStringNotContainsString( 'https://example.com/upload/', $confirmed[0]['message'] );
	}

	/**
	 * Save the club's email settings.
	 *
	 * @param array<string, string> $email Email settings.
	 * @return void
	 */
	private function email_settings( array $email ): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'email' => $email ) ) );
	}

	public function test_the_organiser_is_told_of_each_confirmed_registration(): void {
		$this->email_settings(
			array(
				'from_email'      => 'club@example.com',
				'organiser_email' => 'organiser@example.com',
			)
		);
		$competition = $this->competition( array( 'entry_fee' => '€20' ) );
		$key         = $this->register( $competition, 'new@example.com' );

		$this->confirm( $key, 'New Person', 'intermediate' );

		$told = $this->mails_to( 'organiser@example.com' );
		$this->assertCount( 1, $told );
		$this->assertStringContainsString( 'New Person', $told[0]['message'] );
		$this->assertStringContainsString( 'new@example.com', $told[0]['message'] );
		$this->assertStringContainsString( 'Unpaid', $told[0]['message'] );
		$this->assertSame( array(), $this->mails_to( 'club@example.com' ) );
	}

	public function test_without_an_organiser_email_the_from_address_is_told(): void {
		$this->email_settings( array( 'from_email' => 'club@example.com' ) );
		$key = $this->register( $this->competition() );

		$this->confirm( $key );

		$this->assertCount( 1, $this->mails_to( 'club@example.com' ) );
	}

	public function test_nobody_is_told_when_the_notification_is_switched_off(): void {
		$this->email_settings( array( 'organiser_email' => 'organiser@example.com' ) );
		update_option( 'photo_comp_email_templates', array( 'registration_received' => array( 'enabled' => false ) ) );
		$key = $this->register( $this->competition() );

		$this->confirm( $key );

		$this->assertSame( array(), $this->mails_to( 'organiser@example.com' ) );
		$this->assertNotNull( $this->members->find_by_email( 'new@example.com' ), 'still registered' );
	}

	public function test_expired_registrations_are_deleted(): void {
		$competition = $this->competition();
		$old         = $this->register(
			$competition,
			'old@example.com',
			static function (): int {
				return time() - 8 * DAY_IN_SECONDS;
			}
		);
		$this->register( $competition, 'new@example.com' );

		( new Registration() )->delete_expired();

		$this->assertSame( array(), ( new Registrations_Repository() )->find_by_email( 'old@example.com' ) );
		$this->assertCount( 1, ( new Registrations_Repository() )->find_by_email( 'new@example.com' ) );
		$this->assertNotSame( '', $old );
	}

	public function test_a_pending_registration_is_exported_and_erased_by_email(): void {
		$this->register( $this->competition(), 'new@example.com', null, true );
		$registration = new Registration();

		$export = $registration->export( 'new@example.com' );
		$values = wp_list_pluck( $export['data'][0]['data'], 'value' );
		$this->assertContains( 'new@example.com', $values );
		$this->assertContains(
			array(
				'name'  => 'Opted out of emails about future competitions',
				'value' => 'Yes',
			),
			$export['data'][0]['data']
		);

		$erased = $registration->erase( 'new@example.com' );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertSame( array(), $registration->export( 'new@example.com' )['data'] );
	}

	/**
	 * Whether the member with an address has stopped announcements.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	private function stopped( string $email ): bool {
		return ( new Announcements() )->stopped( $this->members->find_by_email( $email ) );
	}

	public function test_opting_out_of_announcements_counts_once_they_finish_signing_up(): void {
		$competition = $this->competition();
		$this->member( 'ann@example.com' );
		$new    = $this->register( $competition, 'new@example.com', null, true );
		$member = $this->register( $competition, 'ann@example.com', null, true );
		$this->assertFalse( $this->stopped( 'ann@example.com' ), 'anyone can type in her address' );

		$this->confirm( $new );
		$this->confirm( $member );

		$this->assertTrue( $this->stopped( 'new@example.com' ) );
		$this->assertTrue( $this->stopped( 'ann@example.com' ) );
	}

	public function test_signing_up_without_opting_out_leaves_the_members_choice_alone(): void {
		$competition = $this->competition();
		$this->member( 'ann@example.com' );
		$this->member( 'bob@example.com' );
		( new Announcements() )->set( $this->members->find_by_email( 'bob@example.com' ), false );

		$this->confirm( $this->register( $competition, 'ann@example.com' ) );
		$this->confirm( $this->register( $competition, 'bob@example.com' ) );

		$this->assertFalse( $this->stopped( 'ann@example.com' ) );
		$this->assertTrue( $this->stopped( 'bob@example.com' ) );
	}

	/**
	 * Someone who notices the box after sending the form sends it again. No
	 * second link is emailed, so the first one carries the choice.
	 */
	public function test_opting_out_when_asking_again_soon_after_counts_for_the_link_already_sent(): void {
		$competition = $this->competition();
		$key         = $this->register( $competition );
		$bystander   = $this->register( $competition, 'other@example.com' );

		$this->assertSame( '', $this->register( $competition, 'new@example.com', null, true ) );
		$this->confirm( $key );
		$this->confirm( $bystander );

		$this->assertTrue( $this->stopped( 'new@example.com' ) );
		$this->assertFalse( $this->stopped( 'other@example.com' ) );
	}

	public function test_the_entrant_email_has_a_link_to_stop_announcements_unless_they_have(): void {
		update_option( 'blogname', "Cork's Camera Club" );
		$competition     = $this->competition();
		$gets_them       = $this->register( $competition );
		$opted_out       = $this->register( $competition, 'out@example.com', null, true );
		$this->sent_mail = array();

		$this->confirm( $gets_them );
		$this->confirm( $opted_out );

		$message = html_entity_decode( $this->mails_to( 'new@example.com' )[0]['message'], ENT_QUOTES );
		$url     = ( new Unsubscribe_Link() )->url( $this->members->find_by_email( 'new@example.com' ) );
		$this->assertStringContainsString( "may also email you about future competitions from Cork's Camera Club", $message );
		$this->assertStringContainsString( 'href="' . $url . '"', $message );
		$this->assertStringNotContainsString( 'future competitions', $this->mails_to( 'out@example.com' )[0]['message'] );
	}
}
