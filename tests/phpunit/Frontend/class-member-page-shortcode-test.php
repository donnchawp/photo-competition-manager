<?php
/**
 * Tests for Member_Page_Shortcode: the page wiring around the member page link and entries.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Member_Page_Shortcode;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Competition_Archive;
use PhotoCompetitionManager\Service\Member_Entries;
use PhotoCompetitionManager\Service\Member_Page_Link;
use PhotoCompetitionManager\Service\Member_Visibility;
use PhotoCompetitionManager\Tests\Admin\Redirect_Exception;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Vote_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/Admin/class-redirect-exception.php';

/**
 * The page asks for an email address, and a member's link opens their entries.
 * The rules behind both are tested on Member_Page_Link and Member_Entries.
 */
class Member_Page_Shortcode_Test extends WP_UnitTestCase {

	/**
	 * The member page.
	 *
	 * @var int
	 */
	private $page_id;

	/**
	 * A member.
	 *
	 * @var object
	 */
	private $ann;

	/**
	 * Every email sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	/**
	 * Create the page and a member, and record emails.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->page_id   = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[competition_my_entries]',
			)
		);
		$GLOBALS['post'] = get_post( $this->page_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The shortcode links back to the page it's on.

		$members   = new Members_Repository();
		$this->ann = $members->find(
			(int) $members->create(
				array(
					'name'  => 'Ann',
					'email' => 'ann@example.com',
					'grade' => 'beginner',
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

		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		add_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );
	}

	/**
	 * Stop before the exit that follows a redirect.
	 *
	 * @param string $location Redirect target.
	 * @throws Redirect_Exception Always, carrying the location.
	 */
	public function throw_on_redirect( $location ) {
		throw new Redirect_Exception( (string) $location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test harness; location captured, not output.
	}

	/**
	 * Clear the request.
	 */
	public function tearDown(): void {
		remove_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tearDown();
	}

	/**
	 * Render the shortcode.
	 *
	 * @return string
	 */
	private function render(): string {
		return ( new Member_Page_Shortcode() )->render( array() );
	}

	/**
	 * Post the form with an email address.
	 *
	 * @param string $email Address.
	 * @param string $nonce Nonce, or '' for a valid one.
	 * @return string
	 */
	private function post( string $email, string $nonce = '' ): string {
		$_POST    = array(
			'photo_comp_member_link'       => '1',
			'member_email'                 => $email,
			'photo_comp_member_link_nonce' => '' !== $nonce ? $nonce : wp_create_nonce( 'photo_comp_member_link' ),
		);
		$_REQUEST = $_POST;

		return $this->render();
	}

	/**
	 * Open the page with a member's link.
	 *
	 * @param string $key  Key.
	 * @param string $sort Sort, or ''.
	 * @return string
	 */
	private function open( string $key, string $sort = '' ): string {
		$_GET = array( Member_Page_Link::QUERY_ARG => $key );
		if ( '' !== $sort ) {
			$_GET['sort'] = $sort;
		}

		return $this->render();
	}

	/**
	 * A valid key for Ann.
	 *
	 * @return string
	 */
	private function ann_key(): string {
		parse_str( (string) wp_parse_url( ( new Member_Page_Link() )->url( $this->ann, get_permalink( $this->page_id ) ), PHP_URL_QUERY ), $args );

		return (string) $args[ Member_Page_Link::QUERY_ARG ];
	}

	public function test_without_a_link_the_page_asks_for_an_email_address(): void {
		$html = $this->render();

		$this->assertStringContainsString( 'name="member_email"', $html );
		$this->assertStringNotContainsString( 'Your entries', $html );
	}

	public function test_the_reply_is_the_same_for_a_member_and_a_stranger_and_only_the_member_is_emailed(): void {
		$member_reply   = $this->post( 'ann@example.com' );
		$stranger_reply = $this->post( 'stranger@example.com' );

		$this->assertSame( $member_reply, $stranger_reply );
		$this->assertStringContainsString( 'If that address is on our list', $member_reply );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'ann@example.com', $this->mails[0]['to'] );
		$this->assertStringContainsString( esc_url( get_permalink( $this->page_id ) ), (string) $this->mails[0]['message'] );
	}

	public function test_a_stale_form_shows_the_form_again_and_the_retry_sends_the_link(): void {
		$html = $this->post( 'ann@example.com', 'stale' );

		$this->assertStringContainsString( 'value="ann@example.com"', $html );

		$this->post( 'ann@example.com' );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_bad_link_says_so_and_offers_the_form(): void {
		$html = $this->open( '1.2.' . str_repeat( 'a', 64 ) );

		$this->assertStringContainsString( "This link has expired or isn't valid", html_entity_decode( $html, ENT_QUOTES ) );
		$this->assertStringContainsString( 'name="member_email"', $html );
	}

	public function test_a_members_link_lists_their_entries_in_the_order_asked_for(): void {
		$competitions = new Competitions_Repository();
		$ids          = array();
		foreach ( array(
			'Spring' => '2026-03-01',
			'Autumn' => '2026-09-01',
		) as $title => $date ) {
			$ids[ $title ] = (int) $competitions->create(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => $title,
					'slug'       => strtolower( $title ),
					'open_date'  => $date . ' 00:00:00',
					'close_date' => $date . ' 23:00:00',
				)
			);
		}
		$category = 'colour';
		Entry_Fixtures::insert_entry( $ids['Spring'], $category, (int) $this->ann->id, array( 9 ) );
		Entry_Fixtures::insert_entry( $ids['Autumn'], $category, (int) $this->ann->id, array( 1 ) );
		Entry_Fixtures::insert_scored_entry( $ids['Autumn'], $category, 'Bob', 'beginner', array( 9 ) );
		Workflow_Fixtures::publish_results( $ids['Spring'] );
		Workflow_Fixtures::publish_results( $ids['Autumn'] );

		$by_date     = $this->open( $this->ann_key() );
		$by_position = $this->open( $this->ann_key(), 'position' );

		$this->assertStringContainsString( 'Your entries', $by_date );
		$this->assertLessThan( strpos( $by_date, 'Spring' ), strpos( $by_date, 'Autumn' ), 'newest first by default' );
		$this->assertLessThan( strpos( $by_position, 'Autumn' ), strpos( $by_position, 'Spring' ), 'best position first when asked' );
	}

	public function test_a_member_reads_what_each_judge_wrote_as_plain_text_without_their_name(): void {
		$entry       = $this->ann_entry();
		$competition = (int) ( new Images_Repository() )->find( $entry )->competition_id;
		$judges      = new Judges_Repository();
		Vote_Fixtures::cast_by_judge( $competition, 'colour', $judges->create( 'Judy', 'judy@example.com' ), array( $entry => 4 ), '', array( $entry => "<b>Lovely</b>\nlight" ) );
		Vote_Fixtures::cast_by_judge( $competition, 'colour', $judges->create( 'Punch', 'punch@example.com' ), array( $entry => 3 ), '', array( $entry => 'Too dark' ) );
		Workflow_Fixtures::publish_results( $competition );

		$html = $this->open( $this->ann_key() );

		$this->assertSame( 1, preg_match( '#<p>&lt;b&gt;Lovely&lt;/b&gt;<br />\s*light</p>\s*<p>Too dark</p>#', $html ) );
		$this->assertDoesNotMatchRegularExpression( '/judy|punch/i', $html );
	}

	/**
	 * A competition with one entry of Ann's.
	 *
	 * @return int Entry ID.
	 */
	private function ann_entry(): int {
		$competition = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Spring',
				'slug'       => 'spring',
				'open_date'  => '2026-03-01 00:00:00',
				'close_date' => '2026-03-02 00:00:00',
			)
		);

		return Entry_Fixtures::insert_entry( $competition, 'colour', (int) $this->ann->id, array() );
	}

	public function test_while_past_competitions_are_on_the_page_offers_show_and_hide_for_all_images_and_each_one(): void {
		$entry = $this->ann_entry();

		$off = $this->open( $this->ann_key() );
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );
		$on = $this->open( $this->ann_key() );

		$this->assertStringNotContainsString( 'name="visibility_all"', $off );
		$this->assertStringContainsString( 'name="visibility_all"', $on );
		$this->assertStringContainsString( 'name="visibility[' . $entry . ']"', $on );
	}

	/**
	 * Post a form that works without JavaScript, from Ann's page, the way
	 * template_redirect sees it.
	 *
	 * @param array<string, mixed> $choices Posted choices.
	 * @param string               $sort    Sort the page was showing, or ''.
	 * @return string Where the page redirects to, or '' when it doesn't.
	 */
	private function save_form( array $choices, string $sort = '' ): string {
		$_GET = array( Member_Page_Link::QUERY_ARG => $this->ann_key() );
		if ( '' !== $sort ) {
			$_GET['sort'] = $sort;
		}
		$_POST    = $choices;
		$_REQUEST = $_POST;

		return $this->handle();
	}

	/**
	 * Handle the request, the way template_redirect does.
	 *
	 * @return string Where the page redirects to, or '' when it doesn't.
	 */
	private function handle(): string {
		try {
			( new Member_Page_Shortcode() )->handle_visibility();
		} catch ( Redirect_Exception $e ) {
			return $e->getMessage();
		}

		return '';
	}

	/**
	 * Open the page a redirect points to.
	 *
	 * @param string $location Redirect target.
	 * @return string
	 */
	private function follow( string $location ): string {
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $args );
		$_GET     = $args;
		$_POST    = array();
		$_REQUEST = array();

		return $this->render();
	}

	public function test_saving_the_form_saves_the_choices_and_goes_back_to_the_list_so_a_refresh_cant_post_them_again(): void {
		$entry = $this->ann_entry();
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );

		$location = $this->save_form(
			array(
				'photo_comp_visibility' => '1',
				'visibility_all'        => 'hide',
				'visibility'            => array( $entry => 'hide' ),
			),
			Member_Entries::SORT_POSITION
		);

		$this->assertSame(
			array(
				'shown'        => false,
				'hidden_count' => 1,
			),
			( new Member_Visibility() )->status( ( new Members_Repository() )->find( (int) $this->ann->id ) )
		);
		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $args );
		$this->assertStringStartsWith( (string) get_permalink( $this->page_id ), $location );
		$this->assertSame( $this->ann_key(), $args[ Member_Page_Link::QUERY_ARG ] );
		$this->assertSame( Member_Entries::SORT_POSITION, $args['sort'], 'the order the member picked' );
		$this->assertStringContainsString( '<p class="success">', $this->follow( $location ) );
	}

	public function test_the_form_says_when_a_choice_wasnt_saved(): void {
		$entry = $this->ann_entry();
		$bobs  = Entry_Fixtures::insert_scored_entry( (int) ( new \PhotoCompetitionManager\Repository\Images_Repository() )->find( $entry )->competition_id, 'colour', 'Bob', 'beginner', array() );
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );

		$html = $this->follow( $this->save_form( array( 'photo_comp_visibility' => '1', 'visibility' => array( $bobs => 'hide' ) ) ) );

		$this->assertStringContainsString( '<p class="error">', $html );
		$this->assertStringNotContainsString( '<p class="success">', $html );
	}

	public function test_while_past_competitions_are_off_the_form_saves_nothing(): void {
		$this->ann_entry();

		$this->assertSame( '', $this->save_form( array( 'photo_comp_visibility' => '1', 'visibility_all' => 'hide' ) ) );
		$this->assertTrue( ( new Member_Visibility() )->status( ( new Members_Repository() )->find( (int) $this->ann->id ) )['shown'] );
	}

	/**
	 * Mail scanners open links, so only a posted form may change a choice.
	 */
	public function test_opening_a_members_link_changes_nothing(): void {
		$entry = $this->ann_entry();
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );
		$forms = array(
			array(
				'photo_comp_visibility' => '1',
				'visibility_all'        => 'hide',
				'visibility'            => array( $entry => 'hide' ),
			),
			array( 'announcements' => 'off' ),
		);

		foreach ( $forms as $form ) {
			$_GET     = array( Member_Page_Link::QUERY_ARG => $this->ann_key() ) + $form;
			$_REQUEST = $_GET;

			$this->handle();
			$this->render();
		}

		$this->assertTrue( ( new Announcements() )->may_send( $this->ann ) );
		$this->assertSame(
			array(
				'shown'        => true,
				'hidden_count' => 0,
			),
			( new Member_Visibility() )->status( ( new Members_Repository() )->find( (int) $this->ann->id ) )
		);
	}

	/**
	 * Whether the page shows announcements as on.
	 *
	 * @param string $html Page.
	 * @return bool
	 */
	private function shows_announcements_on( string $html ): bool {
		$this->assertSame( 1, preg_match( '/name="announcements" value="(on|off)"\s+checked/', $html, $chosen ) );

		return 'on' === $chosen[1];
	}

	public function test_a_member_with_no_entries_can_turn_emails_about_future_competitions_off_and_on(): void {
		$this->assertTrue( $this->shows_announcements_on( $this->open( $this->ann_key() ) ) );

		foreach ( array( 'off', 'on' ) as $choice ) {
			$html = $this->follow( $this->save_form( array( 'announcements' => $choice ) ) );

			$this->assertSame( 'on' === $choice, ( new Announcements() )->may_send( $this->ann ) );
			$this->assertSame( 'on' === $choice, $this->shows_announcements_on( $html ) );
			$this->assertStringContainsString( '<p class="success">', $html );
		}
	}

	public function test_saving_one_form_doesnt_say_the_choice_in_the_other_is_saved(): void {
		$this->ann_entry();
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		Competition_Archive::save_settings( false );
		$message = function ( array $choices ): string {
			$this->assertSame( 1, preg_match( '/<p class="success">(.*?)<\/p>/', $this->follow( $this->save_form( $choices ) ), $found ) );
			return $found[1];
		};

		$images = $message( array( 'photo_comp_visibility' => '1', 'visibility_all' => 'hide' ) );
		$emails = $message( array( 'announcements' => 'off' ) );

		$this->assertStringContainsString( 'past competitions', $images );
		$this->assertStringNotContainsString( 'emails', $images );
		$this->assertStringContainsString( 'emails', $emails );
		$this->assertStringNotContainsString( 'past competitions', $emails );
	}
}
