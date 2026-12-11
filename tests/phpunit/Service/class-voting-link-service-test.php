<?php
/**
 * Tests for Voting_Link_Service: emailing a member their voting link.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Voting_Link_Service;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_Error;
use WP_UnitTestCase;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * An admin emails a member a link that lets them vote in the open category.
 */
class Voting_Link_Service_Test extends WP_UnitTestCase {

	/**
	 * @var Voting_Link_Service
	 */
	private $links;

	/**
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * @var int
	 */
	private $entry_id;

	/**
	 * Every email sent, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	public function setUp(): void {
		parent::setUp();

		$this->links   = new Voting_Link_Service();
		$this->members = new Members_Repository();

		$competitions   = new Competitions_Repository();
		$competition_id = (int) $competitions->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Links Comp',
				'slug'      => 'links-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 1,
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono',
							'quota' => 1,
						),
					),
					'voting'     => array(
						'auth_mode'    => 'token',
						'score_matrix' => array( 9, 8, 7 ),
					),
					'urls'       => array( 'voting_page' => 'https://example.com/vote/' ),
				),
			)
		);

		$this->entry_id = Entry_Fixtures::insert_entry( $competition_id, 'colour', $this->member( 'entrant@example.com' ), array() );
		Workflow_Fixtures::set_stage( $competition_id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->competition = $competitions->find( $competition_id );

		add_filter(
			'wp_mail',
			function ( $atts ) {
				$this->mails[] = $atts;
				return $atts;
			}
		);
	}

	/**
	 * Create a member.
	 *
	 * @param string $email  Email.
	 * @param bool   $active Whether they're active.
	 * @return int
	 */
	private function member( string $email, bool $active = true ): int {
		return (int) $this->members->create(
			array(
				'name'   => 'Voter',
				'email'  => $email,
				'grade'  => 'beginner',
				'active' => $active ? 1 : 0,
			)
		);
	}

	/**
	 * The raw token in the last email's voting link.
	 *
	 * @return string
	 */
	private function token_from_last_mail(): string {
		$mail = end( $this->mails );
		$this->assertSame( 1, preg_match( '#https://example\.com/vote/\?token=([0-9a-f]{64})#', $mail['message'], $matches ) );
		return $matches[1];
	}

	/**
	 * Send from the admin screens.
	 *
	 * @param int                $member_id  Member ID.
	 * @param array<int, string> $categories Category slugs.
	 * @return true|\WP_Error
	 */
	private function send( int $member_id, array $categories = array( 'colour' ) ) {
		return $this->links->send_from_admin( $this->competition, $this->members->find( $member_id ), $categories );
	}

	/**
	 * Give the competition a close date.
	 *
	 * @param string $close_date UTC datetime.
	 */
	private function close_competition_at( string $close_date ): void {
		global $wpdb;

		$wpdb->update( $wpdb->prefix . 'photocomp_competitions', array( 'close_date' => $close_date ), array( 'id' => (int) $this->competition->id ) );
		$this->competition = ( new Competitions_Repository() )->find( (int) $this->competition->id );
	}

	/**
	 * Make the competition's links stop working at a time, as they do when
	 * the close date they were sent with passes.
	 *
	 * @param string $expires_at UTC time.
	 */
	private function expire_links_at( string $expires_at ): void {
		global $wpdb;

		$wpdb->update( $wpdb->prefix . 'photocomp_voting_tokens', array( 'expires_at' => $expires_at ), array( 'competition_id' => (int) $this->competition->id ) );
	}

	/**
	 * When the member's colour link stops working, in UTC.
	 *
	 * @param int $member_id Member ID.
	 * @return string
	 */
	private function link_expiry( int $member_id ): string {
		global $wpdb;

		return (string) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT expires_at FROM %i WHERE member_id = %d AND competition_id = %d AND category = %s',
				$wpdb->prefix . 'photocomp_voting_tokens',
				$member_id,
				(int) $this->competition->id,
				'colour'
			)
		);
	}

	/**
	 * Let the competition's categories take votes at once, and open mono too.
	 *
	 * @return int The mono entry's ID.
	 */
	private function open_mono_too(): int {
		$competitions = new Competitions_Repository();
		$settings     = json_decode( $this->competition->settings, true );

		$settings['voting']['several_categories'] = true;
		$competitions->update( (int) $this->competition->id, array( 'settings' => $settings ) );
		$mono_entry = Entry_Fixtures::insert_entry( (int) $this->competition->id, 'mono', $this->member( 'mono-entrant@example.com' ), array() );
		Workflow_Fixtures::set_stage( (int) $this->competition->id, 'mono', Competition_Workflow::STAGE_VOTING );
		$this->competition = $competitions->find( (int) $this->competition->id );

		return $mono_entry;
	}

	/**
	 * Every raw token in the last email, by the category its link votes in.
	 *
	 * @return array<string, string>
	 */
	private function tokens_from_last_mail(): array {
		$mail = end( $this->mails );
		preg_match_all( '#https://example\.com/vote/\?token=([0-9a-f]{64})#', $mail['message'], $matches );

		$ballots = new Ballots();
		$tokens  = array();
		foreach ( array_unique( $matches[1] ) as $token ) {
			$tokens[ $ballots->link_voter( $this->competition, $token )->category() ] = $token;
		}

		return $tokens;
	}

	public function test_an_admin_sent_link_lets_the_member_vote_in_that_category() {
		$this->assertTrue( $this->send( $this->member( 'ann@example.com' ) ) );

		$ballots = new Ballots();
		$voter   = $ballots->link_voter( $this->competition, $this->token_from_last_mail() );

		$this->assertTrue( $ballots->cast( $this->competition, 'colour', $voter, array( $this->entry_id => 9 ) ) );
	}

	/**
	 * Members may vote days after the email arrives, so a link works for as
	 * long as the competition is open.
	 */
	public function test_a_link_works_until_the_competition_closes() {
		$close = utc_time( 5 * DAY_IN_SECONDS );
		$this->close_competition_at( $close );
		$member_id = $this->member( 'ann@example.com' );

		$this->send( $member_id );

		$this->assertSame( $close, $this->link_expiry( $member_id ) );
	}

	public function test_a_link_sent_before_the_close_date_moves_works_until_the_new_date() {
		$this->close_competition_at( utc_time( 2 * DAY_IN_SECONDS ) );
		$member_id = $this->member( 'ann@example.com' );
		$this->send( $member_id );

		$later = utc_time( 4 * DAY_IN_SECONDS );
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'close_date' => $later ) );

		$this->assertSame( $later, $this->link_expiry( $member_id ) );
	}

	/**
	 * Voting from home can run past the close date. Extending it brings back
	 * the links that died with it, since they can't all be sent again.
	 */
	public function test_a_link_that_expired_at_the_close_date_works_again_when_the_date_is_extended() {
		$member_id = $this->member( 'ann@example.com' );
		$this->send( $member_id );
		$passed = utc_time( -HOUR_IN_SECONDS );
		$this->close_competition_at( $passed );
		$this->expire_links_at( $passed );

		$later = utc_time( 2 * DAY_IN_SECONDS );
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'close_date' => $later ) );

		$this->assertSame( $later, $this->link_expiry( $member_id ) );
	}

	public function test_a_link_in_a_competition_with_no_close_date_works_for_a_week() {
		$member_id = $this->member( 'ann@example.com' );

		$this->send( $member_id );

		$this->assertGreaterThanOrEqual( utc_time( WEEK_IN_SECONDS - MINUTE_IN_SECONDS ), $this->link_expiry( $member_id ) );
	}

	public function test_an_admin_send_replaces_the_earlier_link_without_waiting_five_minutes() {
		$member_id = $this->member( 'ann@example.com' );
		$this->send( $member_id );
		$first = $this->token_from_last_mail();

		$this->assertTrue( $this->send( $member_id ) );

		$this->assertCount( 2, $this->mails );
		$ballots = new Ballots();
		$this->assertWPError( $ballots->link_voter( $this->competition, $first ) );
		$this->assertNotWPError( $ballots->link_voter( $this->competition, $this->token_from_last_mail() ) );
	}

	public function test_a_member_who_has_voted_in_the_category_is_not_sent_a_link() {
		$member_id = $this->member( 'ann@example.com' );
		$this->send( $member_id );
		$ballots = new Ballots();
		$ballots->cast( $this->competition, 'colour', $ballots->link_voter( $this->competition, $this->token_from_last_mail() ), array( $this->entry_id => 9 ) );

		$result = $this->send( $member_id );

		$this->assertWPError( $result );
		$this->assertSame( 'already_voted', $result->get_error_code() );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_member_who_may_not_vote_is_not_sent_a_link() {
		$result = $this->send( $this->member( 'gone@example.com', false ) );

		$this->assertWPError( $result );
		$this->assertCount( 0, $this->mails );
	}

	public function test_no_link_is_sent_for_a_category_not_taking_votes() {
		$result = $this->send( $this->member( 'ann@example.com' ), array( 'mono' ) );

		$this->assertWPError( $result );
		$this->assertCount( 0, $this->mails );
	}

	public function test_the_members_to_send_are_those_who_may_vote_and_havent() {
		$ann = $this->member( 'ann@example.com' );
		$ben = $this->member( 'ben@example.com' );
		$this->member( 'gone@example.com', false );
		$this->send( $ann );
		$ballots = new Ballots();
		$ballots->cast( $this->competition, 'colour', $ballots->link_voter( $this->competition, $this->token_from_last_mail() ), array( $this->entry_id => 9 ) );

		$ids = array_map( 'intval', wp_list_pluck( $this->links->members_to_send( $this->competition, array( 'colour' ) ), 'id' ) );

		$this->assertContains( $ben, $ids );
		$this->assertNotContains( $ann, $ids );
		$this->assertSame( array(), $this->links->members_to_send( $this->competition, array( 'mono' ) ) );
	}

	public function test_one_email_carries_a_link_for_each_open_category_that_votes_in_its_own() {
		$mono_entry = $this->open_mono_too();

		$this->assertTrue( $this->send( $this->member( 'ann@example.com' ), array( 'colour', 'mono' ) ) );

		$this->assertCount( 1, $this->mails );
		$tokens  = $this->tokens_from_last_mail();
		$ballots = new Ballots();
		$this->assertSame( array( 'colour', 'mono' ), array_keys( $tokens ) );
		$this->assertTrue( $ballots->cast( $this->competition, 'colour', $ballots->link_voter( $this->competition, $tokens['colour'] ), array( $this->entry_id => 9 ) ) );
		$this->assertTrue( $ballots->cast( $this->competition, 'mono', $ballots->link_voter( $this->competition, $tokens['mono'] ), array( $mono_entry => 9 ) ) );
	}

	public function test_a_member_is_sent_links_only_for_the_categories_they_havent_voted_in() {
		$this->open_mono_too();
		$ann = $this->member( 'ann@example.com' );
		$this->send( $ann );
		$ballots = new Ballots();
		$ballots->cast( $this->competition, 'colour', $ballots->link_voter( $this->competition, $this->token_from_last_mail() ), array( $this->entry_id => 9 ) );

		$this->assertTrue( $this->send( $ann, array( 'colour', 'mono' ) ) );

		$this->assertSame( array( 'mono' ), array_keys( $this->tokens_from_last_mail() ) );
		$this->assertContains( $ann, array_map( 'intval', wp_list_pluck( $this->links->members_to_send( $this->competition, array( 'colour', 'mono' ) ), 'id' ) ) );
	}

	public function test_a_member_asking_on_the_voting_page_gets_a_link_for_every_open_category() {
		$this->open_mono_too();

		$this->assertTrue( $this->links->send_requested( $this->competition, $this->members->find( $this->member( 'ann@example.com' ) ), 'https://example.com/vote/' ) );

		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( 'colour', 'mono' ), array_keys( $this->tokens_from_last_mail() ) );
	}

	public function test_a_voting_link_template_edited_before_several_categories_still_sends_every_link() {
		update_option(
			'photo_comp_email_templates',
			array(
				'voting_link' => array(
					'enabled' => true,
					'subject' => 'Vote',
					'body'    => '<p>Hi {member_name}, click below.</p><p><a href="{voting_link}" style="color: red;">Vote now</a></p><p>Thanks!</p>',
				),
			)
		);
		$this->open_mono_too();

		$this->assertTrue( $this->send( $this->member( 'ann@example.com' ), array( 'colour', 'mono' ) ) );

		$message = end( $this->mails )['message'];
		$this->assertSame( array( 'colour', 'mono' ), array_keys( $this->tokens_from_last_mail() ) );
		$this->assertStringNotContainsString( 'Vote now', $message );
		$this->assertStringContainsString( 'Thanks!', $message );
	}

	/**
	 * Saving the email templates stored the old wording too, and links now
	 * last until voting closes, so members mustn't be told they expire in an hour.
	 */
	public function test_a_voting_link_template_saved_before_links_lasted_doesnt_say_they_expire_in_an_hour() {
		update_option(
			'photo_comp_email_templates',
			array(
				'voting_link' => array(
					'enabled' => true,
					'subject' => 'Vote',
					'body'    => '<p><a href="{voting_link}">Vote now</a></p><p>This link is yours alone and expires in 1 hour.</p>',
				),
			)
		);

		$this->assertTrue( $this->send( $this->member( 'ann@example.com' ) ) );

		$this->assertStringNotContainsString( '1 hour', end( $this->mails )['message'] );
	}

	public function test_a_voting_link_template_with_the_link_as_text_sends_each_link_once() {
		update_option(
			'photo_comp_email_templates',
			array(
				'voting_link' => array(
					'enabled' => true,
					'subject' => 'Vote',
					'body'    => '<p>Your link: {voting_link}</p><p>Thanks!</p>',
				),
			)
		);
		$this->open_mono_too();

		$this->assertTrue( $this->send( $this->member( 'ann@example.com' ), array( 'colour', 'mono' ) ) );

		$message = end( $this->mails )['message'];
		$this->assertSame( array( 'colour', 'mono' ), array_keys( $this->tokens_from_last_mail() ) );
		$this->assertSame( 2, preg_match_all( '#https://example\.com/vote/\?token=#', $message ) );
		$this->assertStringContainsString( 'Your link:', $message );
		$this->assertDoesNotMatchRegularExpression( '#<p\b[^>]*>(?:(?!</p>).)*<p\b#s', $message, 'A paragraph inside a paragraph.' );
	}

	public function test_a_recent_link_for_one_category_doesnt_stop_a_request_sending_the_others() {
		$this->open_mono_too();
		$ann = $this->member( 'ann@example.com' );
		$this->send( $ann );

		$this->assertTrue( $this->links->send_requested( $this->competition, $this->members->find( $ann ), 'https://example.com/vote/' ) );

		$this->assertCount( 2, $this->mails );
		$this->assertSame( array( 'mono' ), array_keys( $this->tokens_from_last_mail() ) );
	}

	public function test_a_link_that_cant_be_renewed_still_sends_the_others_so_no_member_is_left_without_one() {
		$this->open_mono_too();
		$ann = $this->member( 'ann@example.com' );
		$this->send( $ann );

		$links  = new Voting_Link_Service(
			null,
			null,
			new class() extends Voting_Token_Repository {
				public function renew( int $member_id, int $competition_id, string $category, string $token_hash, string $expires_at ) {
					return 'mono' === $category ? new WP_Error( 'db_update_failed', 'Could not renew voting token.' ) : parent::renew( $member_id, $competition_id, $category, $token_hash, $expires_at );
				}
			}
		);
		$result = $links->send_from_admin( $this->competition, $this->members->find( $ann ), array( 'colour', 'mono' ) );

		$this->assertSame( 'db_update_failed', $result->get_error_code() );
		$this->assertCount( 2, $this->mails );
		$ballots = new Ballots();
		$this->assertTrue( $ballots->cast( $this->competition, 'colour', $ballots->link_voter( $this->competition, $this->tokens_from_last_mail()['colour'] ), array( $this->entry_id => 9 ) ) );
	}
}
