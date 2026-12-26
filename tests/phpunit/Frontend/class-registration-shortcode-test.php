<?php
/**
 * Tests for Registration_Shortcode: the page wiring around Registration.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Registration_Shortcode;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Registrations_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Registration;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use WP_UnitTestCase;

/**
 * The page lists competitions open for registration, posts the email form,
 * and finishes signing up from the emailed link. The rules are tested on Registration.
 */
class Registration_Shortcode_Test extends WP_UnitTestCase {

	/**
	 * The registration page.
	 *
	 * @var int
	 */
	private $page_id;

	/**
	 * A competition open for registration.
	 *
	 * @var object
	 */
	private $competition;

	/**
	 * Every email sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	public function setUp(): void {
		parent::setUp();

		$this->page_id   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[competition_registration]',
			)
		);
		$GLOBALS['post'] = get_post( $this->page_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The shortcode links back to the page it's on.

		$competitions      = new Competitions_Repository();
		$this->competition = $competitions->find(
			(int) $competitions->create(
				array(
					'type_id'           => Type_Fixtures::id(),
					'title'             => 'Autumn Interclub',
					'open_date'         => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
					'close_date'        => gmdate( 'Y-m-d H:i:s', time() + 10 * DAY_IN_SECONDS ),
					'entry_mode'        => 'selected',
					'registration_open' => true,
				)
			)
		);

		add_filter(
			'wp_mail',
			function ( $atts ) {
				$this->mails[] = $atts;
				return $atts;
			}
		);

		$_GET  = array();
		$_POST = array();
	}

	public function tearDown(): void {
		$_GET  = array();
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Render the page.
	 *
	 * @return string
	 */
	private function render(): string {
		return ( new Registration_Shortcode() )->render( array() );
	}

	/**
	 * Post the email-entry form.
	 *
	 * @param array<string, string> $extra Fields to add or change.
	 * @return string
	 */
	private function post_form( array $extra = array() ): string {
		$_GET  = array();
		$_POST = $extra + array(
			'photo_comp_register'       => '1',
			'photo_comp_register_nonce' => wp_create_nonce( 'photo_comp_register' ),
			'competition_id'            => (string) $this->competition->id,
			'member_email'              => 'new@example.com',
		);

		return $this->render();
	}

	/**
	 * The key in the last email's link.
	 *
	 * @return string
	 */
	private function emailed_key(): string {
		$mail = end( $this->mails );
		preg_match( '#' . preg_quote( get_permalink( $this->page_id ), '#' ) . '[^"\s<]*#', (string) $mail['message'], $match );
		parse_str( (string) wp_parse_url( html_entity_decode( $match[0] ), PHP_URL_QUERY ), $args );

		return (string) $args[ Registration::QUERY_ARG ];
	}

	/**
	 * Open the emailed link.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private function open_link( string $key ): string {
		$_GET  = array( Registration::QUERY_ARG => $key );
		$_POST = array();

		return $this->render();
	}

	/**
	 * Submit the form on the page the link opens.
	 *
	 * @param string $key    Key.
	 * @param array<string, string> $fields Name, grade and nonce to post.
	 * @return string
	 */
	private function finish( string $key, array $fields = array() ): string {
		$_GET  = array( Registration::QUERY_ARG => $key );
		$_POST = $fields + array(
			Registration_Shortcode::CONFIRM => '1',
			'photo_comp_registration_nonce' => wp_create_nonce( Registration_Shortcode::CONFIRM ),
			'registration_name'             => 'New Person',
			'registration_grade'            => 'beginner',
		);

		return html_entity_decode( $this->render(), ENT_QUOTES );
	}

	/**
	 * Create a member.
	 *
	 * @param string $email  Email.
	 * @param bool   $active Whether active.
	 * @return int Member ID.
	 */
	private function member( string $email, bool $active = true ): int {
		return (int) ( new Members_Repository() )->create(
			array(
				'name'    => 'Ann On File',
				'email'   => $email,
				'grade'   => 'beginner',
				'active'  => $active,
				'type_id' => Type_Fixtures::id(),
			)
		);
	}

	/**
	 * Whether the address is an entrant in the competition.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	private function is_entrant( string $email ): bool {
		$member = ( new Members_Repository() )->find_by_email( $email );

		return $member && ( new Entrants_Repository() )->has( (int) $this->competition->id, (int) $member->id );
	}

	public function test_signing_up_a_new_address_asks_for_the_email_then_a_name_and_grade(): void {
		$page = $this->render();
		$this->assertStringContainsString( 'Autumn Interclub', $page );
		$this->assertStringContainsString( 'name="member_email"', $page );
		$this->assertStringNotContainsString( 'name="registration_name"', $page, 'only the email is asked for first' );

		$reply = html_entity_decode( $this->post_form(), ENT_QUOTES );
		$this->assertStringContainsString( "Check your email. We've sent you a link to finish signing up.", $reply );
		$this->assertCount( 1, $this->mails );
		$key = $this->emailed_key();

		$link_page = $this->open_link( $key );
		$this->assertStringContainsString( 'name="registration_name"', $link_page );
		$this->assertStringContainsString( 'name="registration_grade"', $link_page );
		$this->assertFalse( $this->is_entrant( 'new@example.com' ), 'opening the link enters nobody' );

		$this->assertStringContainsString( "Thanks, you're signed up for Autumn Interclub", $this->finish( $key ) );
		$this->assertTrue( $this->is_entrant( 'new@example.com' ) );
	}

	/**
	 * Nobody can use the form to learn who is a member.
	 */
	public function test_the_email_page_answers_a_member_and_a_new_address_alike(): void {
		$this->member( 'ann@example.com' );

		$member_reply = $this->post_form( array( 'member_email' => 'ann@example.com' ) );
		$new_reply    = $this->post_form( array( 'member_email' => 'new@example.com' ) );

		$this->assertSame( $new_reply, $member_reply );
		$this->assertCount( 2, $this->mails );
	}

	public function test_a_member_checks_their_name_and_sees_their_grade_without_changing_it(): void {
		$member_id = $this->member( 'ann@example.com' );
		$this->post_form( array( 'member_email' => 'ann@example.com' ) );
		$key = $this->emailed_key();

		$link_page = html_entity_decode( $this->open_link( $key ), ENT_QUOTES );
		$this->assertStringContainsString( 'value="Ann On File"', $link_page );
		$this->assertStringNotContainsString( 'name="registration_grade"', $link_page, 'grade is read-only' );
		$this->assertStringContainsString( 'Beginner', $link_page );
		$this->assertStringContainsString( 'Sign me up for Autumn Interclub', $link_page );

		$this->finish( $key, array( 'registration_name' => 'Ann Corrected' ) );

		$member = ( new Members_Repository() )->find( $member_id );
		$this->assertSame( 'Ann Corrected', $member->name );
		$this->assertSame( 'beginner', $member->grade );
		$this->assertTrue( $this->is_entrant( 'ann@example.com' ) );
	}

	/**
	 * A registration made before the email was asked for first holds a name
	 * and grade, so its link's page starts with them.
	 */
	public function test_a_registration_from_before_the_change_fills_in_its_name_and_grade(): void {
		$key = str_repeat( 'a', 64 );
		( new Registrations_Repository() )->create(
			array(
				'competition_id' => (int) $this->competition->id,
				'name'           => 'Old Form Person',
				'email'          => 'old@example.com',
				'grade'          => 'intermediate',
				'token_hash'     => hash( 'sha256', $key ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		$link_page = $this->open_link( $key );

		$this->assertStringContainsString( 'value="Old Form Person"', $link_page );
		$this->assertMatchesRegularExpression( '/<option value="intermediate"\s+selected/', $link_page );
	}

	public function test_a_blank_name_shows_an_error_above_the_refilled_form_and_the_link_still_works(): void {
		$this->post_form();
		$key = $this->emailed_key();

		$html = $this->finish(
			$key,
			array(
				'registration_name'  => '',
				'registration_grade' => 'intermediate',
			)
		);

		$this->assertStringContainsString( 'Enter a name', $html );
		$this->assertMatchesRegularExpression( '/<option value="intermediate"\s+selected/', $html );
		$this->assertFalse( $this->is_entrant( 'new@example.com' ) );
		$this->assertStringContainsString( "you're signed up", $this->finish( $key ) );
	}

	public function test_opening_a_refused_link_shows_why_instead_of_the_form(): void {
		$this->member( 'new@example.com', false );
		$this->post_form();
		$key = $this->emailed_key();

		$html = $this->open_link( $key );

		$this->assertStringContainsString( 'deactivated', $html );
		$this->assertStringNotContainsString( 'name="' . Registration_Shortcode::CONFIRM . '"', $html );
		$this->assertStringContainsString( 'name="member_email"', $html, 'the form is there to sign up again' );
	}

	public function test_a_dead_link_says_to_sign_up_again(): void {
		$html = $this->open_link( str_repeat( 'b', 64 ) );

		$this->assertStringContainsString( 'This link has expired or has already been used. Sign up again below to get a new one.', $html );
		$this->assertStringContainsString( 'name="member_email"', $html );
	}

	public function test_submitting_without_a_valid_nonce_enters_nobody_and_offers_the_form_again(): void {
		$this->post_form();
		$key = $this->emailed_key();

		$html = $this->finish( $key, array( 'photo_comp_registration_nonce' => 'stale' ) );

		$this->assertStringContainsString( 'This form has expired', $html );
		$this->assertStringContainsString( 'name="' . Registration_Shortcode::CONFIRM . '"', $html );
		$this->assertFalse( $this->is_entrant( 'new@example.com' ) );
	}

	/**
	 * A grade named in a script with no Latin spelling, such as Greek, can
	 * be chosen when signing up.
	 */
	public function test_a_grade_named_in_greek_can_be_chosen(): void {
		// As the Settings screen saves a grade typed in with no slug.
		$grades = \PhotoCompetitionManager\Support\Competition_Settings::sanitize_grades( array( array( 'label' => 'Αρχάριος' ) ) );
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'grades' => $grades ) ) );
		$slug = \PhotoCompetitionManager\Support\Competition_Settings::club_grades()[0]['slug'];
		$this->post_form();

		$this->finish( $this->emailed_key(), array( 'registration_grade' => $slug ) );

		$this->assertTrue( $this->is_entrant( 'new@example.com' ) );
	}

	/**
	 * Someone signing up needs the next date that matters to them: when they
	 * can upload, or by when they must.
	 */
	public function test_a_competition_shows_when_uploads_open_then_when_they_close(): void {
		$competitions = new Competitions_Repository();
		$competitions->update(
			(int) $this->competition->id,
			array(
				'open_date'  => '2030-03-05 12:00:00',
				'close_date' => '2030-03-20 12:00:00',
			)
		);
		$scheduled = $this->render();
		$this->assertStringContainsString( 'March 5, 2030', $scheduled );
		$this->assertStringNotContainsString( 'March 20, 2030', $scheduled );

		$competitions->update( (int) $this->competition->id, array( 'open_date' => '2020-03-05 12:00:00' ) );
		$uploading = $this->render();
		$this->assertStringContainsString( 'March 20, 2030', $uploading );
		$this->assertStringNotContainsString( 'March 5, 2020', $uploading );
	}

	public function test_a_page_with_several_open_competitions_repeats_no_id(): void {
		( new Competitions_Repository() )->create(
			array(
				'type_id'           => Type_Fixtures::id(),
				'title'             => 'Spring Interclub',
				'open_date'         => gmdate( 'Y-m-d H:i:s', time() + 20 * DAY_IN_SECONDS ),
				'close_date'        => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ),
				'entry_mode'        => 'selected',
				'registration_open' => true,
			)
		);

		$html = $this->render();
		$this->assertStringContainsString( 'Spring Interclub', $html );

		preg_match_all( '/\bid="([^"]+)"/', $html, $ids );
		$this->assertSame( array(), array_keys( array_filter( array_count_values( $ids[1] ), fn( $count ) => $count > 1 ) ) );
	}

	public function test_a_failed_email_is_not_reported_as_sent_and_the_form_keeps_the_address(): void {
		add_filter( 'pre_wp_mail', '__return_false' );

		$reply = $this->post_form();

		$this->assertStringNotContainsString( 'Check your email', $reply );
		$this->assertStringContainsString( '<p class="error">', $reply );
		$this->assertStringContainsString( 'value="new@example.com"', $reply );
	}

	public function test_a_filled_in_hidden_field_gets_the_usual_reply_and_sends_nothing(): void {
		$reply = $this->post_form( array( Registration_Shortcode::HONEYPOT => 'http://spam.example' ) );

		$this->assertStringContainsString( 'Check your email', $reply );
		$this->assertSame( array(), $this->mails );
	}

	/**
	 * The checkbox to opt out of announcements, if the page has one.
	 *
	 * @param string $html Page.
	 * @return string Its tag, or ''.
	 */
	private function opt_out_box( string $html ): string {
		return preg_match( '/<input type="checkbox" name="stop_announcements"[^>]*>/', $html, $match ) ? $match[0] : '';
	}

	public function test_people_are_told_of_emails_about_future_competitions_and_can_tick_a_box_to_opt_out(): void {
		update_option( 'blogname', "Cork's Camera Club" );

		$page = html_entity_decode( $this->render(), ENT_QUOTES );
		$this->assertStringContainsString( "may also email you about future competitions from Cork's Camera Club. You can stop those at any time.", $page );
		$this->assertNotSame( '', $this->opt_out_box( $page ) );
		$this->assertStringNotContainsString( 'checked', $this->opt_out_box( $page ) );

		$this->post_form( array( 'stop_announcements' => '1' ) );
		$this->finish( $this->emailed_key() );

		$this->assertTrue( ( new Announcements() )->stopped( ( new Members_Repository() )->find_by_email( 'new@example.com' ) ) );
	}

	/**
	 * They have nothing to finish, so the tick isn't applied. Opening the
	 * link changes nothing, since mail scanners open links too.
	 */
	public function test_an_entrant_who_ticked_the_opt_out_box_gets_their_link_to_stop_the_emails(): void {
		$member        = ( new Members_Repository() )->find( $this->member( 'ann@example.com' ) );
		$announcements = new Announcements();
		$link          = esc_url( ( new Unsubscribe_Link() )->url( $member ) );
		( new Entrants_Repository() )->add( (int) $this->competition->id, (int) $member->id );
		$this->post_form(
			array(
				'member_email'       => 'ann@example.com',
				'stop_announcements' => '1',
			)
		);
		$key = $this->emailed_key();

		$page = $this->open_link( $key );

		$this->assertStringContainsString( 'already entered', $page );
		$this->assertStringContainsString( $link, $page );
		$this->assertFalse( $announcements->stopped( $member ) );

		$announcements->set( $member, false );
		$this->assertStringNotContainsString( $link, $this->open_link( $key ) );
	}

	public function test_a_refused_or_expired_form_keeps_the_opt_out_box_ticked(): void {
		$refused = $this->post_form(
			array(
				'member_email'       => 'not an address',
				'stop_announcements' => '1',
			)
		);
		$expired = $this->post_form(
			array(
				'photo_comp_register_nonce' => 'stale',
				'stop_announcements'        => '1',
			)
		);

		$this->assertStringContainsString( 'checked', $this->opt_out_box( $refused ) );
		$this->assertStringContainsString( 'checked', $this->opt_out_box( $expired ) );
	}
}
