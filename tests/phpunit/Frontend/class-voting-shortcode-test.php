<?php
/**
 * Tests for Voting_Shortcode token-based voting access.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Tests\Html;
use PhotoCompetitionManager\Frontend\Voting_Shortcode;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Actor;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Entries;
use PhotoCompetitionManager\Service\Written_Critiques;
use PhotoCompetitionManager\Tests\Admin\Redirect_Exception;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/Admin/class-redirect-exception.php';

/**
 * Deactivated members must not receive voting links or reach the ballot.
 */
class Voting_Shortcode_Test extends WP_UnitTestCase {

	use \PhotoCompetitionManager\Tests\Entry_Files;
	use \PhotoCompetitionManager\Tests\Sent_Mail;

	/**
	 * @var Voting_Shortcode
	 */
	private $shortcode;

	/**
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * @var Voting_Token_Repository
	 */
	private $tokens;

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * Each category's one entry, keyed by category slug.
	 *
	 * @var array<string, int>
	 */
	private $images = array();

	public function setUp(): void {
		parent::setUp();

		$this->shortcode = new Voting_Shortcode();
		$this->members   = new Members_Repository();
		$this->tokens    = new Voting_Token_Repository();

		$this->create_competition();

		$this->catch_mail();
		add_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );

		// The page only registers the scripts when the JS has been built, which CI doesn't do.
		foreach ( array( 'voting-validation', 'voting-gallery' ) as $script ) {
			wp_deregister_script( 'photo-competition-manager-' . $script );
			wp_register_script( 'photo-competition-manager-' . $script, $script . '.js', array(), '1', true );
		}
	}

	/**
	 * Redirect interceptor: stop before the exit that follows a cast ballot.
	 *
	 * @param string $location Redirect target.
	 * @throws Redirect_Exception Always, carrying the location.
	 */
	public function throw_on_redirect( $location ) {
		throw new Redirect_Exception( (string) $location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test harness; location captured, not output.
	}

	public function tearDown(): void {
		remove_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['post'] );
		$this->remove_entry_files();
		parent::tearDown();
	}

	/**
	 * Create the open token-voting competition under test, with voting open for colour.
	 */
	private function create_competition(): void {
		$competitions      = new Competitions_Repository();
		$competition_id    = $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Token Comp',
				'slug'      => 'token-comp',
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
						'auth_mode' => 'token',
					),
				),
			)
		);
		$this->competition = $competitions->find( (int) $competition_id );

		foreach ( array( 'colour', 'mono' ) as $category ) {
			$this->images[ $category ] = Entry_Fixtures::insert_entry( (int) $competition_id, $category, $this->make_member( $category . '-entrant@example.com', true ), array() );
		}

		$this->set_open_categories( array( 'colour' ) );
	}

	/**
	 * Replace the categories open for voting on the competition under test.
	 *
	 * @param array<string> $open_categories Category slugs open for voting.
	 */
	private function set_open_categories( array $open_categories ): void {
		$id       = (int) $this->competition->id;
		$workflow = new Competition_Workflow();

		foreach ( array( 'colour', 'mono' ) as $category ) {
			$workflow->reset_category( $id, $category, false );
		}

		foreach ( $open_categories as $category ) {
			Workflow_Fixtures::set_stage( $id, $category, Competition_Workflow::STAGE_VOTING );
		}

		$this->competition = ( new Competitions_Repository() )->find( $id );
	}

	/**
	 * Make a page the current post so get_permalink() has something to return.
	 *
	 * @return string The page's permalink.
	 */
	private function view_page(): string {
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		return get_permalink();
	}

	/**
	 * Extract the "Check If Voting Is Open" redirect URL from rendered output.
	 *
	 * @param string $html Rendered shortcode output.
	 * @return string
	 */
	private function check_open_url( string $html ): string {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'photo-comp-redirect-btn' ) ), 'No redirect button' );
		return (string) $tags->get_attribute( 'data-redirect-url' );
	}

	private function make_member( string $email, bool $active, string $name = 'Voter' ): int {
		return (int) $this->members->create(
			array(
				'name'   => $name,
				'email'  => $email,
				'grade'  => 'beginner',
				'active' => $active ? 1 : 0,
			)
		);
	}

	private function request_token( string $email, string $nonce = '' ): string {
		$nonce = '' !== $nonce ? $nonce : wp_create_nonce( 'photo_competition_request_voting_token' );

		$_POST['photo_competition_request_voting_token'] = '1';
		$_POST['photo_competition_voting_nonce']         = $nonce;
		$_REQUEST['photo_competition_voting_nonce']      = $nonce;
		$_POST['member_email']                           = $email;

		return $this->shortcode->render();
	}

	private function issue_token( int $member_id, int $expires = HOUR_IN_SECONDS, string $category = 'colour' ): string {
		$token_string = bin2hex( random_bytes( 32 ) );
		$this->tokens->renew(
			$member_id,
			(int) $this->competition->id,
			$category,
			hash( 'sha256', $token_string ),
			gmdate( 'Y-m-d H:i:s', time() + $expires )
		);
		return $token_string;
	}

	/**
	 * The category's one entry, created with the competition.
	 *
	 * @param string $category Category slug.
	 * @return int Image ID.
	 */
	private function make_image( string $category = 'colour' ): int {
		return $this->images[ $category ];
	}

	/**
	 * Add another entry to a category, from a new member.
	 *
	 * @param string $category Category slug.
	 * @return int Image ID.
	 */
	private function add_entry( string $category ): int {
		static $entrant = 0;
		++$entrant;

		return Entry_Fixtures::insert_entry( (int) $this->competition->id, $category, $this->make_member( 'entrant-' . $entrant . '@example.com', true ), array() );
	}

	/**
	 * Post a ballot with a token, the way template_redirect sees it.
	 *
	 * @param string             $token_string Voting token.
	 * @param int|array<int,int> $votes        Image ID to score 9, or image ID => score.
	 * @return string The redirect target when the ballot is cast or already cast, otherwise the rendered page.
	 */
	private function submit_vote( string $token_string, $votes ): string {
		$nonce = wp_create_nonce( 'photo_competition_vote_with_token' );

		$_GET['token']                            = $token_string;
		$_POST['photo_competition_vote']          = '1';
		$_POST['photo_competition_vote_nonce']    = $nonce;
		$_REQUEST['photo_competition_vote_nonce'] = $nonce;
		$_POST['votes']                           = is_array( $votes ) ? array_map( 'strval', $votes ) : array( $votes => '9' );

		try {
			$this->shortcode->handle_ballot();
		} catch ( Redirect_Exception $e ) {
			return $e->getMessage();
		}

		return $this->shortcode->render();
	}

	private function vote_count(): int {
		return count( ( new Votes_Repository() )->find_by_competition( (int) $this->competition->id ) );
	}

	public function test_active_member_is_sent_voting_link(): void {
		$member_id = $this->make_member( 'active@example.com', true );

		$message = $this->request_token( 'active@example.com' );

		$this->assertStringContainsString( 'class="success"', $message );
		$this->assertCount( 1, $this->sent_mail );
		$this->assertTrue( $this->tokens->has_recent_token( $member_id, (int) $this->competition->id, 'colour' ) );
	}

	public function test_a_stale_form_shows_the_form_again_and_the_retry_sends_the_link(): void {
		$this->make_member( 'active@example.com', true );

		$html = $this->request_token( 'active@example.com', 'stale' );

		$this->assertStringContainsString( 'value="active@example.com"', $html );

		$this->request_token( 'active@example.com' );
		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_voting_link_template_fills_in_every_merge_tag(): void {
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'close_date' => '2099-12-31 18:00:00' ) );
		update_option(
			'photo_comp_email_templates',
			array(
				'voting_link' => array(
					'enabled' => true,
					'subject' => 'Your voting link for {competition_title}',
					'body'    => '<p>Hi {member_name}, vote in {competition_title} at {voting_link} before {close_date}. From {site_name}.</p>',
				),
			)
		);
		$this->make_member( 'mary@example.com', true, 'Mary Murphy' );

		$this->request_token( 'mary@example.com' );

		$mail = $this->last_mail();
		$this->assertStringContainsString( 'Your voting link for Token Comp', $mail['subject'] );
		$this->assertStringContainsString( 'Hi Mary Murphy,', $mail['message'] );
		$this->assertStringContainsString( 'December 31, 2099', $mail['message'] );
		$this->assertStringContainsString( 'token=', $mail['message'] );
		$this->assertDoesNotMatchRegularExpression( '/\{[a-z_]+\}/', $mail['subject'] . $mail['message'] );
	}

	public function test_voting_link_with_nothing_saved_sends_the_email_the_screen_shows(): void {
		$this->make_member( 'mary@example.com', true, 'Mary Murphy' );

		$this->request_token( 'mary@example.com' );

		$mail = $this->last_mail();
		$this->assertStringContainsString( 'Vote in Token Comp', $mail['subject'] );
		$this->assertStringContainsString( 'Hi Mary Murphy,', $mail['message'] );
		$this->assertStringContainsString( 'Voting is open in Token Comp.', $mail['message'] );
		$this->assertStringContainsString( 'token=', $mail['message'] );
	}

	public function test_voting_link_sends_its_saved_template_even_when_saved_switched_off(): void {
		update_option(
			'photo_comp_email_templates',
			array(
				'voting_link' => array(
					'enabled' => false,
					'subject' => 'Saved subject',
					'body'    => 'Saved body for {member_name}',
				),
			)
		);
		$this->make_member( 'mary@example.com', true, 'Mary Murphy' );

		$this->request_token( 'mary@example.com' );

		$this->assertCount( 1, $this->sent_mail );
		$mail = $this->last_mail();
		$this->assertStringContainsString( 'Saved subject', $mail['subject'] );
		$this->assertStringContainsString( 'Saved body for Mary Murphy', $mail['message'] );
	}

	public function test_voting_link_is_logged_under_the_members_name(): void {
		$this->make_member( 'mary@example.com', true, 'Mary Murphy' );

		$this->request_token( 'mary@example.com' );

		$logs = ( new Logs_Repository() )->find_by_competition( (int) $this->competition->id, 50, 0, array( 'event_type' => 'voting_link' ) );
		$this->assertCount( 1, $logs );
		$this->assertSame( 'Email sent to Mary Murphy: Voting link', $logs[0]->description );
		$this->assertSame( 'mary@example.com', json_decode( $logs[0]->metadata, true )['email'] );
	}

	public function test_inactive_member_gets_generic_success_but_no_link(): void {
		$member_id = $this->make_member( 'inactive@example.com', false );

		$message = $this->request_token( 'inactive@example.com' );

		$this->assertStringContainsString( 'class="success"', $message );
		$this->assertCount( 0, $this->sent_mail );
		$this->assertFalse( $this->tokens->has_recent_token( $member_id, (int) $this->competition->id, 'colour' ) );
	}

	/**
	 * Give the competition under test's type (Individual) a second type (Team), and add a member of the given type.
	 *
	 * @param string $entry_mode 'all' or 'selected'.
	 * @param string $type       The member's type name.
	 * @return int Member ID.
	 */
	private function two_type_member( string $entry_mode, string $type ): int {
		// The competition has entries, so it keeps its type; a second type joins it.
		$type_ids = array(
			'Individual' => (int) $this->competition->type_id,
			'Team'       => Type_Fixtures::create( 'Team' ),
		);
		$this->assertTrue( ( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'entry_mode' => $entry_mode ) ) );
		$this->competition = ( new Competitions_Repository() )->find( (int) $this->competition->id );

		return (int) $this->members->create(
			array(
				'name'     => 'Voter',
				'email'    => 'voter@example.com',
				'grade'    => 'beginner',
				'type_id'  => $type_ids[ $type ],
			)
		);
	}

	public function test_non_entrant_cannot_request_voting_link_in_selected_competition(): void {
		$member_id = $this->two_type_member( 'selected', 'Individual' );

		$message = $this->request_token( 'voter@example.com' );

		$this->assertStringContainsString( 'If this email is registered, you will receive a voting link shortly.', $message );
		$this->assertCount( 0, $this->sent_mail );
		$this->assertFalse( $this->tokens->has_recent_token( $member_id, (int) $this->competition->id, 'colour' ) );
	}

	public function test_an_entrant_can_request_a_voting_link_in_selected_competition(): void {
		$member_id = $this->two_type_member( 'selected', 'Team' );
		( new Entrants_Repository() )->add( (int) $this->competition->id, $member_id );

		$this->request_token( 'voter@example.com' );

		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_a_member_without_the_type_cannot_request_a_voting_link(): void {
		$member_id = $this->two_type_member( 'all', 'Team' );

		$message = $this->request_token( 'voter@example.com' );

		$this->assertStringContainsString( 'class="success"', $message );
		$this->assertCount( 0, $this->sent_mail );
		$this->assertFalse( $this->tokens->has_recent_token( $member_id, (int) $this->competition->id, 'colour' ) );
	}

	public function test_a_member_with_the_type_can_request_a_voting_link(): void {
		$this->two_type_member( 'all', 'Individual' );

		$this->request_token( 'voter@example.com' );

		$this->assertCount( 1, $this->sent_mail );
	}

	/**
	 * Asking again renews the member's one token: the new link works and the
	 * first one doesn't.
	 *
	 * @dataProvider ages_of_a_first_link
	 *
	 * @param int $age How long ago the first link was sent.
	 */
	public function test_a_member_who_asks_again_gets_a_working_link_on_their_one_token( int $age ): void {
		$this->make_member( 'active@example.com', true );
		$this->request_token( 'active@example.com' );
		$first       = $this->link_from_last_mail();
		$first_token = $this->tokens->find_valid_token( hash( 'sha256', $first ) );
		$this->age_tokens( $age );

		$message = $this->request_token( 'active@example.com' );

		$this->assertStringContainsString( 'class="success"', $message );
		$this->assertCount( 2, $this->sent_mail );
		$renewed = $this->tokens->find_valid_token( hash( 'sha256', $this->link_from_last_mail() ) );
		$this->assertSame( $first_token->id, $renewed->id );
		$this->assertNull( $this->tokens->find_valid_token( hash( 'sha256', $first ) ) );
	}

	/**
	 * How long ago a member's first link was sent when they ask again.
	 *
	 * @return array<string, array<int>>
	 */
	public function ages_of_a_first_link(): array {
		return array(
			'after five minutes' => array( 6 * MINUTE_IN_SECONDS ),
			'after it expired'   => array( 2 * HOUR_IN_SECONDS ),
		);
	}

	public function test_a_member_who_voted_is_told_so_by_the_renewed_link(): void {
		$permalink = $this->view_page();
		$this->make_member( 'active@example.com', true );
		$this->request_token( 'active@example.com' );
		$this->submit_vote( $this->link_from_last_mail(), $this->make_image() );
		$this->age_tokens( 6 * MINUTE_IN_SECONDS );
		$_POST = array();
		$_GET  = array();
		$this->request_token( 'active@example.com' );

		$location = $this->submit_vote( $this->link_from_last_mail(), $this->make_image() );

		$this->assertSame( add_query_arg( 'ballot', 'already_cast', $permalink ), $location );
		$this->assertSame( 1, $this->vote_count() );
	}

	public function test_a_request_within_five_minutes_of_a_renewal_sends_nothing(): void {
		$this->make_member( 'active@example.com', true );
		$this->request_token( 'active@example.com' );
		$this->age_tokens( 6 * MINUTE_IN_SECONDS );
		$this->request_token( 'active@example.com' );

		$message = $this->request_token( 'active@example.com' );

		$this->assertStringContainsString( 'If this email is registered, you will receive a voting link shortly.', $message );
		$this->assertCount( 2, $this->sent_mail );
	}

	/**
	 * Age every voting token, as if it was sent that long ago.
	 *
	 * @param int $seconds How long ago the tokens were sent.
	 */
	private function age_tokens( int $seconds ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET created_at = created_at - INTERVAL %d SECOND, expires_at = expires_at - INTERVAL %d SECOND',
				$wpdb->prefix . 'photocomp_voting_tokens',
				$seconds,
				$seconds
			)
		);
	}

	/**
	 * The raw token in the voting link of the last email sent.
	 *
	 * @return string
	 */
	private function link_from_last_mail(): string {
		$this->assertSame( 1, preg_match( '/token=([0-9a-f]{64})/', $this->last_mail()['message'], $matches ) );
		return $matches[1];
	}

	public function test_active_member_token_opens_ballot(): void {
		$this->make_image();
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$output = $this->shortcode->render();

		$this->assertStringContainsString( 'id="voting-form"', $output );
		$this->assertStringNotContainsString( 'token-request-section', $output );
	}

	public function test_the_voting_page_loads_the_validation_script_translations(): void {
		$this->make_image();
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$this->shortcode->render();

		$this->assertSame( 'photo-competition-manager', wp_scripts()->registered['photo-competition-manager-voting-validation']->textdomain );
	}

	public function test_an_entry_whose_image_is_missing_shows_as_unavailable_on_the_ballot(): void {
		$this->make_image();
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$output = $this->shortcode->render();

		$this->assertStringContainsString( 'Image unavailable', $output );
		$this->assertStringNotContainsString( '<img', $output );
	}

	public function test_voting_grid_has_no_member_slug_in_markup(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$member   = $this->make_member( 'jane@example.com', true, 'Jane Murphy' );
		$entry_id = ( new Images_Repository() )->create(
			array(
				'competition_id' => (int) $this->competition->id,
				'member_id'      => $member,
				'category'       => 'colour',
				'filename'       => 'jane-murphy-colour.jpg',
			)
		);
		$this->assertIsInt( $entry_id, 'The entry was not created.' );
		$this->write_entry_files( $entry_id );
		$_GET['token'] = $this->issue_token( $member );

		$html = $this->shortcode->render();

		$this->assertStringContainsString( '/photocomp-image/' . $entry_id . '/', $html );
		$this->assertStringNotContainsString( 'jane-murphy', $html );
	}

	public function test_inactive_member_token_falls_back_to_request_form(): void {
		$_GET['token'] = $this->issue_token( $this->make_member( 'inactive@example.com', false ) );

		$this->assertStringContainsString( 'token-request-section', $this->shortcode->render() );
	}

	/**
	 * With a voting password set, a link voter gives it once, in the room,
	 * and isn't asked again in the competition's other categories.
	 */
	public function test_a_link_voter_gives_the_voting_password_once_per_competition(): void {
		$this->view_page();
		$this->update_voting( array( 'password' => 'snapdragon' ) );
		$member_id = $this->make_member( 'active@example.com', true );
		$colour    = $this->issue_token( $member_id );

		$_GET['token'] = $colour;
		$this->assertStringContainsString( 'name="voting_password"', $this->shortcode->render() );

		$this->submit_vote( $colour, $this->make_image() );
		$this->assertSame( 0, $this->vote_count() );

		$_POST['voting_password'] = 'Snapdragon';
		$this->submit_vote( $colour, $this->make_image() );
		$this->assertSame( 1, $this->vote_count() );

		$_POST = array();
		$this->set_open_categories( array( 'mono' ) );
		$mono          = $this->issue_token( $member_id, HOUR_IN_SECONDS, 'mono' );
		$_GET['token'] = $mono;
		$this->assertStringNotContainsString( 'name="voting_password"', $this->shortcode->render() );

		$this->submit_vote( $mono, $this->make_image( 'mono' ) );
		$this->assertSame( 2, $this->vote_count() );
	}

	public function test_a_cast_ballot_redirects_to_the_thank_you_page(): void {
		$permalink = $this->view_page();
		$token     = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$location = $this->submit_vote( $token, $this->make_image() );

		$this->assertSame( add_query_arg( 'ballot', 'cast', $permalink ), $location );
		$this->assertSame( 1, $this->vote_count() );

		$_POST          = array();
		$_GET['ballot'] = 'cast';
		$page           = $this->shortcode->render();
		$this->assertStringContainsString( 'Thank you for voting! Your votes have been recorded.', $page );
		$this->assertStringNotContainsString( 'already been recorded', $page );
	}

	public function test_a_refused_ballot_shows_why_and_keeps_the_voters_scores(): void {
		$first  = $this->make_image();
		$second = $this->add_entry( 'colour' );

		$page = $this->submit_vote( $this->issue_token( $this->make_member( 'active@example.com', true ) ), array( $second => 8 ) );

		$this->assertSame( 1, substr_count( $page, 'You have voted for 1 of 2 images.' ) );
		$this->assertMatchesRegularExpression( '/name="votes\[' . $second . '\]"[^>]*value="8" checked/', $page );
		$this->assertStringContainsString( 'name="votes[' . $first . ']"', $page );
		$this->assertSame( 0, $this->vote_count() );
	}

	public function test_a_voter_who_has_cast_their_ballot_is_told_so_once(): void {
		$token = $this->issue_token( $this->make_member( 'active@example.com', true ) );
		$this->submit_vote( $token, $this->make_image() );

		$_POST = array();
		$page  = $this->shortcode->render();

		$this->assertSame( 1, substr_count( $page, 'Your votes for this category have already been recorded.' ) );
		$this->assertStringNotContainsString( 'id="voting-form"', $page );
	}

	public function test_a_ballot_cast_again_redirects_to_already_cast(): void {
		$permalink = $this->view_page();
		$token     = $this->issue_token( $this->make_member( 'active@example.com', true ) );
		$this->submit_vote( $token, $this->make_image() );

		$location = $this->submit_vote( $token, $this->make_image() );

		$this->assertSame( add_query_arg( 'ballot', 'already_cast', $permalink ), $location );
		$this->assertSame( 1, $this->vote_count() );

		$_POST          = array();
		$_GET['ballot'] = 'already_cast';
		$this->assertSame( 1, substr_count( $this->shortcode->render(), 'Your votes for this category have already been recorded.' ) );
	}

	public function test_a_ballot_with_an_expired_link_says_so(): void {
		$token = $this->issue_token( $this->make_member( 'active@example.com', true ), -60 );

		$page = $this->submit_vote( $token, $this->make_image() );

		$this->assertStringContainsString( 'This voting link has expired or isn&#039;t valid.', Html::canonical( $page ) );
		$this->assertStringContainsString( 'token-request-section', $page );
		$this->assertSame( 0, $this->vote_count() );
	}

	public function test_a_ballot_for_a_closed_category_says_so_once(): void {
		$token = $this->issue_token( $this->make_member( 'active@example.com', true ) );
		$this->set_open_categories( array( 'mono' ) );

		$page = $this->submit_vote( $token, $this->make_image() );

		$this->assertSame( 1, substr_count( $page, 'open for this category.' ) );
		$this->assertSame( 0, $this->vote_count() );
	}

	public function test_check_open_button_keeps_token_when_no_category_open(): void {
		$this->set_open_categories( array() );
		$permalink     = $this->view_page();
		$token         = $this->issue_token( $this->make_member( 'active@example.com', true ) );
		$_GET['token'] = $token;

		$url = $this->check_open_url( $this->shortcode->render() );

		$this->assertSame( add_query_arg( 'token', $token, $permalink ), $url );
	}

	public function test_check_open_button_drops_token_when_token_category_closed(): void {
		$this->set_open_categories( array( 'mono' ) );
		$permalink     = $this->view_page();
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$html = $this->shortcode->render();

		$this->assertStringContainsString( 'Voting is no longer open for this category.', $html );
		$this->assertSame( $permalink, $this->check_open_url( $html ) );

		unset( $_GET['token'] );
		$this->assertStringContainsString( 'photo_competition_request_voting_token', $this->shortcode->render() );
	}

	public function test_check_open_button_has_no_token_without_one(): void {
		$this->set_open_categories( array() );
		$permalink = $this->view_page();

		$url = $this->check_open_url( $this->shortcode->render() );

		$this->assertSame( $permalink, $url );
	}

	public function test_check_open_button_encodes_token(): void {
		$this->set_open_categories( array() );
		$permalink     = $this->view_page();
		$_GET['token'] = 'abc&foo=bar';

		$url = $this->check_open_url( $this->shortcode->render() );

		$this->assertSame( add_query_arg( 'token', 'abc%26foo%3Dbar', $permalink ), $url );
	}

	/**
	 * Make the competition judged, with one judge assigned.
	 *
	 * @return string The judge's link token.
	 */
	private function make_judged_with_judge(): string {
		$repo     = new Competitions_Repository();
		$id       = (int) $this->competition->id;
		$settings = json_decode( $this->competition->settings, true );

		$settings['voting'] = array(
			'auth_mode'    => 'judges',
			'score_matrix' => array( 5, 4, 3 ),
		);
		$settings['urls']   = array( 'voting_page' => 'https://example.com/vote/' );
		$repo->update( $id, array( 'settings' => $settings ) );
		$this->competition = $repo->find( $id );

		$judge_id = ( new Judges_Repository() )->create( 'Jane Judge', 'jane@example.com' );
		$this->assertNotWPError( $judge_id );
		$token = ( new Competition_Judges_Repository() )->assign( $id, $judge_id );
		$this->assertNotWPError( $token );

		return $token;
	}

	/**
	 * Post a judge's ballot, the way template_redirect sees it.
	 *
	 * @param string         $token    Judge token.
	 * @param string         $category Category slug.
	 * @param array<int,int> $scores Image ID => score.
	 * @return string The redirect target, or the rendered page when the ballot is refused.
	 */
	private function submit_judge_ballot( string $token, string $category, array $scores ): string {
		$nonce = wp_create_nonce( 'photo_competition_vote_as_judge' );

		$_GET['judge']                            = $token;
		$_POST['photo_competition_vote']          = '1';
		$_POST['photo_competition_vote_nonce']    = $nonce;
		$_REQUEST['photo_competition_vote_nonce'] = $nonce;
		$_POST['category']                        = $category;
		$_POST['votes']                           = array_map( 'strval', $scores );

		try {
			$this->shortcode->handle_ballot();
		} catch ( Redirect_Exception $e ) {
			return $e->getMessage();
		}

		return $this->shortcode->render();
	}

	public function test_judge_sees_open_category_grid(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$_GET['judge'] = $token;

		$html = $this->shortcode->render();

		$this->assertStringContainsString( 'Jane Judge', $html );
		$this->assertStringContainsString( 'votes[' . $this->images['colour'] . ']', $html );
		$this->assertStringNotContainsString( 'votes[' . $this->images['mono'] . ']', $html );
		$this->assertStringContainsString( 'name="category" value="colour"', $html );
		$this->assertStringNotContainsString( 'colour-entrant', $html );
		$this->assertStringNotContainsString( 'photo_competition_request_voting_token', $html );
	}

	/**
	 * Change the competition's voting settings, keeping the rest.
	 *
	 * @param array $voting Voting settings to change.
	 */
	private function update_voting( array $voting ): void {
		$repo     = new Competitions_Repository();
		$settings = json_decode( $this->competition->settings, true );

		$settings['voting'] = array_merge( $settings['voting'], $voting );
		$repo->update( (int) $this->competition->id, array( 'settings' => $settings ) );
		$this->competition = $repo->find( (int) $this->competition->id );
	}

	/**
	 * Whether a rendered ballot is a voting gallery, with the script that opens its images, and where its first image links to.
	 *
	 * @param string $html Rendered shortcode output.
	 * @return array{gallery: bool, link: bool} link: the image links to its full size.
	 */
	private function ballot_images( string $html ): array {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'voting-form' ) ), 'No ballot' );
		$gallery = (bool) $tags->has_class( 'voting-gallery' );
		// Without a build the script can't be enqueued, but the page still gives it the translations.
		$script = 'photo-competition-manager' === wp_scripts()->registered['photo-competition-manager-voting-gallery']->textdomain;
		$this->assertSame( $gallery, $script, 'The gallery script goes with the gallery, and only with it.' );

		return array(
			'gallery' => $gallery,
			'link'    => $tags->next_tag( array( 'class_name' => 'image-link' ) ) && str_contains( (string) $tags->get_attribute( 'href' ), 'photocomp' ),
		);
	}

	/**
	 * "Click image to zoom", off and on.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public function zoom_settings(): array {
		return array(
			'zoom off' => array( false ),
			'zoom on'  => array( true ),
		);
	}

	/**
	 * @dataProvider zoom_settings
	 *
	 * @param bool $zoom Whether "Click image to zoom" is on.
	 */
	public function test_a_judge_gets_the_voting_gallery_whatever_the_zoom_setting( bool $zoom ): void {
		$_GET['judge'] = $this->make_judged_with_judge();
		$this->update_voting( array( 'click_image_to_zoom' => $zoom ) );
		$this->write_entry_files( $this->images['colour'] );
		$this->view_page();

		$this->assertSame(
			array(
				'gallery' => true,
				'link'    => true,
			),
			$this->ballot_images( $this->shortcode->render() )
		);
	}

	public function test_a_link_voter_gets_the_voting_gallery_when_several_categories_take_votes_at_once(): void {
		$this->update_voting( array( 'several_categories' => true ) );
		$this->write_entry_files( $this->images['colour'] );
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$this->assertSame(
			array(
				'gallery' => true,
				'link'    => true,
			),
			$this->ballot_images( $this->shortcode->render() )
		);
	}

	/**
	 * @dataProvider zoom_settings
	 *
	 * @param bool $zoom Whether "Click image to zoom" is on.
	 */
	public function test_a_member_voting_one_category_at_a_time_gets_the_plain_grid_and_the_zoom_setting( bool $zoom ): void {
		$this->update_voting( array( 'click_image_to_zoom' => $zoom ) );
		$this->write_entry_files( $this->images['colour'] );
		$_GET['token'] = $this->issue_token( $this->make_member( 'active@example.com', true ) );

		$this->assertSame(
			array(
				'gallery' => false,
				'link'    => $zoom,
			),
			$this->ballot_images( $this->shortcode->render() )
		);
	}

	public function test_a_judge_who_scored_one_open_category_is_shown_the_next(): void {
		$token = $this->make_judged_with_judge();
		$this->update_voting( array( 'several_categories' => true ) );
		$this->set_open_categories( array( 'colour', 'mono' ) );
		$this->view_page();

		$scores = array( $this->images['colour'] => 5 );
		foreach ( array( 'cast', 'already_cast' ) as $outcome ) {
			$redirect = $this->submit_judge_ballot( $token, 'colour', $scores );
			$this->assertStringContainsString( 'ballot=' . $outcome, $redirect );
			parse_str( wp_parse_url( $redirect, PHP_URL_QUERY ), $_GET );
			$_POST = array();
			$html  = $this->shortcode->render();
			$this->assertStringContainsString( 'cast' === $outcome ? 'Thank you, your scores for Colour have been recorded.' : 'Your scores for Colour have already been recorded.', $html );
			$this->assertStringContainsString( 'Now score Mono.', $html );
			$this->assertStringContainsString( 'name="category" value="mono"', $html );
			$this->assertStringNotContainsString( 'name="category" value="colour"', $html );
			$this->assertSame( 1, $this->vote_count() );
		}

		// Returning through the original judge link also resumes at Mono.
		$_GET = array( 'judge' => $token );
		$this->assertStringContainsString( 'name="category" value="mono"', $this->shortcode->render() );

		$redirect = $this->submit_judge_ballot( $token, 'mono', array( $this->images['mono'] => 5 ) );
		$this->assertStringContainsString( 'ballot=cast', $redirect );
		parse_str( wp_parse_url( $redirect, PHP_URL_QUERY ), $_GET );
		$_POST = array();
		$this->assertStringContainsString( 'Check If Voting Is Open', $this->shortcode->render() );
		$this->assertSame( 2, $this->vote_count() );
	}

	public function test_a_judge_gets_the_thank_you_page_when_the_only_other_open_category_lost_its_entries(): void {
		$token = $this->make_judged_with_judge();
		$this->update_voting( array( 'several_categories' => true ) );
		$this->set_open_categories( array( 'colour', 'mono' ) );
		$this->view_page();
		$this->assertTrue( ( new Entries() )->remove( Actor::admin(), (int) $this->competition->id, $this->images['mono'] ) );

		$redirect = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 5 ) );
		parse_str( wp_parse_url( $redirect, PHP_URL_QUERY ), $_GET );
		$_POST = array();

		$this->assertStringContainsString( 'Thank you, your scores have been recorded.', $this->shortcode->render() );
	}

	public function test_a_judge_is_told_which_open_categories_wait_after_this_one(): void {
		$token = $this->make_judged_with_judge();
		$this->update_voting( array( 'several_categories' => true ) );
		$this->set_open_categories( array( 'colour', 'mono' ) );
		$this->view_page();
		$_GET['judge'] = $token;

		$this->assertStringContainsString( 'Mono', $this->shortcode->render() );

		$this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 5 ) );
		$_POST = array();
		$this->assertStringNotContainsString( 'Colour', $this->shortcode->render() );
	}

	/**
	 * The room knows the judge by their number, and one image at a time is theirs to score.
	 */
	public function test_a_judge_scoring_live_follows_the_slideshow_with_no_ballot_to_submit(): void {
		$token = $this->make_judged_with_judge();
		$this->update_voting( array( 'live_judging' => true ) );
		$this->view_page();
		$_GET['judge'] = $token;

		$html = $this->shortcode->render();

		$this->assertStringContainsString( 'Judge 1', $html );
		$this->assertStringContainsString( 'Waiting for the slideshow', $html );
		$this->assertStringNotContainsString( 'votes[', $html );
		$this->assertStringNotContainsString( 'photo_competition_vote"', $html );

		$_GET['judge'] = 'not-a-link';
		$this->assertStringNotContainsString( 'Waiting for the slideshow', $this->shortcode->render() );
	}

	public function test_judge_page_uses_scoring_wording_and_member_page_keeps_voting_wording(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$_GET['judge'] = $token;

		$html = $this->shortcode->render();

		$this->assertStringContainsString( ' - Judging</h2>', $html );
		$this->assertStringContainsString( 'How to score', $html );
		$this->assertStringContainsString( 'You must score every image to submit your scores.', $html );
		$this->assertStringNotContainsString( 'How to Vote', $html );
		$this->assertStringNotContainsString( 'You must vote for all images', $html );
		$this->assertStringNotContainsString( ' - Voting</h2>', $html );

		$this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 5 ) );
		$_GET['judge'] = $token;
		$html          = $this->shortcode->render();
		$this->assertStringContainsString( 'Your scores for this category have already been recorded.', $html );
		$this->assertStringNotContainsString( 'Your votes for this category', $html );
	}

	public function test_judge_link_with_no_open_category_says_so(): void {
		$token = $this->make_judged_with_judge();
		$this->set_open_categories( array() );
		$permalink     = $this->view_page();
		$_GET['judge'] = $token;

		$html = $this->shortcode->render();

		$this->assertStringContainsString( 'Scoring isn&#039;t open yet.', Html::canonical( $html ) );
		$this->assertStringContainsString( 'Check again', $html );
		$this->assertSame( add_query_arg( 'judge', $token, $permalink ), $this->check_open_url( $html ) );
	}

	public function test_judged_competition_without_link_shows_notice_and_no_request_form(): void {
		$this->make_judged_with_judge();
		$this->view_page();

		foreach ( array( '', 'nope' ) as $token ) {
			$_GET['judge'] = $token;
			$html          = $this->shortcode->render();

			$this->assertStringContainsString( 'Judges are scoring this competition.', $html );
			$this->assertStringNotContainsString( 'photo_competition_request_voting_token', $html );
			$this->assertStringNotContainsString( 'voting_password', $html );
			$this->assertStringNotContainsString( 'votes[', $html );
		}
	}

	public function test_judge_ballot_redirect_keeps_judge_param(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();

		$redirect = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 5 ) );

		$this->assertSame( 1, $this->vote_count() );
		$this->assertStringContainsString( 'ballot=cast', $redirect );
		$this->assertStringContainsString( 'judge=' . $token, $redirect );

		$_GET['ballot'] = 'cast';
		$html           = $this->shortcode->render();
		$this->assertStringContainsString( 'Thank you, your scores have been recorded.', $html );
		$this->assertSame( add_query_arg( 'judge', $token, get_permalink() ), $this->check_open_url( $html ) );
	}

	public function test_judge_ballot_after_close_is_refused_and_kept(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$this->set_open_categories( array() );
		Workflow_Fixtures::set_stage( (int) $this->competition->id, 'colour', Competition_Workflow::STAGE_DONE );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );

		$this->assertSame( 0, $this->vote_count() );
		$this->assertStringContainsString( 'class="error"', $html );
		$this->assertMatchesRegularExpression( '/value="4"\s+checked/', $html );
	}

	public function test_judge_link_url_is_the_voting_page_with_the_token(): void {
		$token = $this->make_judged_with_judge();
		$url   = \PhotoCompetitionManager\Service\Judge_Link::url( $this->competition, $token );

		$this->assertSame( 'https://example.com/vote/?judge=' . $token, $url );
	}

	/**
	 * Save a score to the judge's draft, as their page does.
	 *
	 * @param string $token    Judge token.
	 * @param string $category Category slug.
	 * @param string $score    Score.
	 */
	private function save_draft( string $token, string $category, string $score ): void {
		$ballots = new Ballots();
		$this->assertTrue( $ballots->save_draft( $this->competition, $category, $ballots->judge_voter( $this->competition, $token ), $this->images[ $category ], $score ) );
	}

	public function test_a_judges_draft_is_filled_in_when_they_open_their_link_again(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$this->save_draft( $token, 'colour', '4' );

		$_GET['judge'] = $token;

		$this->assertMatchesRegularExpression( '/value="4"\s+checked/', $this->shortcode->render() );
	}

	/**
	 * Or going back to the page would show the draft as it was when the page
	 * was first opened, without the scores saved since.
	 */
	public function test_browsers_do_not_store_a_judges_page(): void {
		$_GET['judge'] = $this->make_judged_with_judge();
		$headers       = apply_filters( 'wp_headers', array( 'Cache-Control' => 'max-age=600' ) );

		$this->assertStringContainsString( 'no-store', $headers['Cache-Control'] );
		$this->assertStringNotContainsString( 'max-age=600', $headers['Cache-Control'] );
	}

	public function test_a_refused_ballot_shows_what_was_posted_not_the_draft(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$this->save_draft( $token, 'colour', '4' );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 9 ) );
		$this->assertStringContainsString( 'class="error"', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="\d+"\s+checked/', $html, 'a score not in the list' );

		$this->set_open_categories( array() );
		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 3 ) );
		$this->assertMatchesRegularExpression( '/value="3"\s+checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="4"\s+checked/', $html );
	}

	public function test_a_judge_is_shown_scores_changed_on_another_device_and_can_then_submit(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$this->save_draft( $token, 'colour', '4' );
		$_GET['judge']       = $token;
		$_POST['draft_seen'] = wp_slash( $this->draft_seen( $this->shortcode->render() ) );
		$this->save_draft( $token, 'colour', '5' );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );

		$this->assertSame( 0, $this->vote_count() );
		$this->assertStringContainsString( 'another device', $html );
		$this->assertMatchesRegularExpression( '/value="5"\s+checked/', $html );

		// They've seen it now, so whatever they choose is cast.
		$_POST['draft_seen'] = wp_slash( $this->draft_seen( $html ) );
		$this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );
		$this->assertSame( 1, $this->vote_count() );
	}

	/**
	 * Or the older score would be on screen as if the judge had seen the newer
	 * one, and be cast if voting opened again.
	 */
	public function test_a_judge_whose_ballot_is_too_late_is_shown_scores_changed_on_another_device(): void {
		$token = $this->make_judged_with_judge();
		$this->view_page();
		$this->save_draft( $token, 'colour', '4' );
		$_GET['judge']       = $token;
		$_POST['draft_seen'] = wp_slash( $this->draft_seen( $this->shortcode->render() ) );
		$this->save_draft( $token, 'colour', '5' );
		$this->set_open_categories( array() );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );

		$this->assertStringContainsString( 'Voting is not open for this category.', $html );
		$this->assertMatchesRegularExpression( '/value="5"\s+checked/', $html );
	}

	/**
	 * What a judge's page posts as the saved scores it knows of.
	 *
	 * @param string $html The page.
	 * @return string
	 */
	private function draft_seen( string $html ): string {
		$this->assertSame( 1, preg_match( '/name="draft_seen" value="([^"]*)"/', $html, $match ) );

		return html_entity_decode( $match[1], ENT_QUOTES );
	}

	public function test_a_judge_is_told_beforehand_that_submitting_is_final(): void {
		$_GET['judge'] = $this->make_judged_with_judge();
		$this->view_page();

		$this->assertStringContainsString( 'Once you submit your scores, you can&#039;t change them.', $this->shortcode->render() );
	}

	/**
	 * A judged competition whose judges write critiques, with voting open, and its judge's link.
	 *
	 * @return string The judge's token.
	 */
	private function make_judged_with_critiques(): string {
		$token    = $this->make_judged_with_judge();
		$settings = json_decode( $this->competition->settings, true );

		$settings['voting']['written_critiques'] = true;
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'settings' => $settings ) );
		$this->competition = ( new Competitions_Repository() )->find( (int) $this->competition->id );
		$this->view_page();

		return $token;
	}

	/**
	 * Save a critique to the judge's draft, as their page does.
	 *
	 * @param string $token    Judge token.
	 * @param string $critique Critique.
	 */
	private function save_draft_critique( string $token, string $critique ): void {
		$ballots = new Ballots();
		$this->assertTrue( $ballots->save_draft_critique( $this->competition, 'colour', $ballots->judge_voter( $this->competition, $token ), $this->images['colour'], $critique ) );
	}

	/**
	 * What's in each critique box on a judge's page.
	 *
	 * @param string $html The page.
	 * @return string[]
	 */
	private function critiques_shown( string $html ): array {
		preg_match_all( '#<textarea name="critiques\[\d+\]"[^>]*>(.*?)</textarea>#s', $html, $match );

		return array_map( fn( string $text ) => html_entity_decode( $text, ENT_QUOTES ), $match[1] );
	}

	/**
	 * What a judge's page posts as the saved critiques it knows of.
	 *
	 * @param string $html The page.
	 * @return string
	 */
	private function critiques_seen( string $html ): string {
		$this->assertSame( 1, preg_match( '/name="critiques_seen" value="([^"]*)"/', $html, $match ) );

		return html_entity_decode( $match[1], ENT_QUOTES );
	}

	public function test_a_judge_finds_the_critiques_they_havent_submitted_when_they_open_their_link_again(): void {
		$critique = "It's \"lovely\" \\o/\n</textarea><script>";
		$token    = $this->make_judged_with_critiques();
		$this->save_draft_critique( $token, $critique );
		$_GET['judge'] = $token;

		$html = $this->shortcode->render();

		$this->assertSame( array( $critique ), $this->critiques_shown( $html ), 'though the image has no score' );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_a_judge_isnt_asked_for_critiques_when_the_competition_doesnt_want_them(): void {
		$_GET['judge'] = $this->make_judged_with_judge();
		$this->view_page();

		$html = $this->shortcode->render();

		$this->assertStringContainsString( 'votes[' . $this->images['colour'] . ']', $html );
		$this->assertDoesNotMatchRegularExpression( '/critique/i', $html );
	}

	public function test_a_judges_critique_is_cast_with_their_scores(): void {
		$token              = $this->make_judged_with_critiques();
		$_POST['critiques'] = wp_slash( array( $this->images['colour'] => "It's \"lovely\" \\o/\r\nReally" ) );

		$this->assertStringContainsString( 'ballot=cast', $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) ) );

		$this->assertSame(
			array( $this->images['colour'] => array( "It's \"lovely\" \\o/\nReally" ) ),
			( new Written_Critiques() )->for_images( array( $this->images['colour'] ) )
		);
	}

	public function test_a_ballot_refused_over_a_long_critique_shows_what_the_judge_entered(): void {
		$token = $this->make_judged_with_critiques();
		$this->save_draft_critique( $token, 'Draft' );
		$long               = str_repeat( 'Too long. ', 101 );
		$_POST['critiques'] = wp_slash( array( $this->images['colour'] => $long ) );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );

		$this->assertSame( 0, $this->vote_count() );
		$this->assertStringContainsString( 'up to 1,000 characters', $html );
		$this->assertSame( array( $long ), $this->critiques_shown( $html ) );
		$this->assertMatchesRegularExpression( '/value="4"\s+checked/', $html );
	}

	public function test_a_judge_is_shown_critiques_changed_on_another_device_and_can_then_submit(): void {
		$token = $this->make_judged_with_critiques();
		$this->save_draft_critique( $token, 'Old' );
		$_GET['judge']           = $token;
		$_POST['critiques_seen'] = wp_slash( $this->critiques_seen( $this->shortcode->render() ) );
		$this->save_draft_critique( $token, 'New' );
		$_POST['critiques'] = wp_slash( array( $this->images['colour'] => 'Old' ) );

		$html = $this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );

		$this->assertSame( 0, $this->vote_count() );
		$this->assertStringContainsString( 'another device', $html );
		$this->assertSame( array( 'New' ), $this->critiques_shown( $html ) );

		// They've seen it now, so whatever they write is cast.
		$_POST['critiques_seen'] = wp_slash( $this->critiques_seen( $html ) );
		$this->submit_judge_ballot( $token, 'colour', array( $this->images['colour'] => 4 ) );
		$this->assertSame( 1, $this->vote_count() );
	}
}
