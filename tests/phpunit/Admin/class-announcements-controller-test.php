<?php
/**
 * Tests for Announcements_Controller, the Send newsletter page.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Announcements_Controller;
use PhotoCompetitionManager\Dependencies;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Tests\Sent_Mail;
use PhotoCompetitionManager\Tests\Type_Fixtures;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Admin\Announcements_Controller
 */
class Announcements_Controller_Test extends Admin_Controller_Test_Case {

	use Sent_Mail;

	private const GROUP = 'photo_competition_announcements';

	private const SEND_BUTTON = '//form[.//input[@value="send_announcement"]]//button[@type="submit"]';

	private const CONFIRMATION = '//form//input[@type="checkbox"][@name="again"][@required]';

	/**
	 * @var Dependencies
	 */
	private $deps;

	/**
	 * @var Announcements_Controller
	 */
	private $controller;

	/**
	 * @var int
	 */
	private $competition_id;

	public function set_up(): void {
		parent::set_up();

		$this->deps           = new Dependencies();
		$this->controller     = new Announcements_Controller( $this->deps->competitions, $this->deps->members, $this->deps->email_job_manager );
		$this->competition_id = $this->seed_competition( 'Winter Show', 10 );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[competition_upload]',
			)
		);
		$this->catch_mail();
	}

	public function test_the_page_offers_upcoming_competitions_and_opens_on_the_soonest(): void {
		$this->seed_competition( 'Open Show', -2 );
		$this->seed_competition( 'Spring Show', 30 );

		$html = $this->render_page();

		$this->assertSame( 2, $this->count_matching( $html, '//select[@name="competition"]/option' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//select[@name="competition"]/option[@selected][contains(., "Winter Show")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//option[contains(., "Open Show")]' ) );
	}

	public function test_the_page_shows_how_many_will_get_it_and_the_email_before_sending(): void {
		$this->seed_member( 'Ann' );
		$this->seed_member( 'Bob' );
		$stopped = $this->seed_member( 'Cat' );
		( new Announcements() )->set( $this->deps->members->find( $stopped ), false );

		$html = $this->render_page();

		$this->assertStringContainsString( '2 members', $html );
		$this->assertSame( 1, $this->count_matching( $html, '//iframe[@sandbox=""][contains(@srcdoc, "Hi Ann,")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, self::SEND_BUTTON ) );
		$this->assertSame( 0, $this->count_matching( $html, self::CONFIRMATION ) );
		$this->assertSame( array(), $this->mail_recipients() );
	}

	public function test_the_preview_keeps_escaped_text_escaped(): void {
		update_option( 'blogname', 'The <b>Club</b>' );
		$this->seed_member( 'Ann' );

		$this->assertSame( 1, $this->count_matching( $this->render_page(), '//iframe[contains(@srcdoc, "The &lt;b&gt;Club")]' ) );
	}

	public function test_with_no_one_to_send_to_there_is_no_send_button(): void {
		$this->assertSame( 0, $this->count_matching( $this->render_page(), self::SEND_BUTTON ) );
	}

	public function test_sending_queues_the_emails_and_shows_their_progress(): void {
		$this->seed_member( 'Ann' );

		$location = $this->send();

		parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
		$this->assertSame( Announcements_Controller::PAGE, $query['page'] );
		$this->assertSame( array(), $this->mail_recipients(), 'the page sends them in batches' );

		$this->set_query( $query );
		$html = $this->render_page();
		$this->assertSame( 1, $this->count_matching( $html, '//*[@data-job-id="' . $query['job_id'] . '"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//*[@data-photo-comp-reload-when-sent]' ), 'the rest of the page comes back once it is sent' );
	}

	public function test_while_its_being_sent_the_page_links_to_the_progress_instead_of_offering_to_send(): void {
		$this->seed_member( 'Ann' );
		parse_str( (string) wp_parse_url( $this->send(), PHP_URL_QUERY ), $query );

		$html = $this->render_page();
		$this->assertSame( 1, $this->count_matching( $html, '//a[contains(@href, "job_id=' . $query['job_id'] . '")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, self::SEND_BUTTON ) );
		$this->assertStringNotContainsString( 'Already sent', $html );
	}

	public function test_sending_again_needs_the_box_ticked(): void {
		$this->seed_member( 'Ann' );
		$this->send_all();

		$html = $this->render_page();
		$this->assertStringContainsString( 'to 1 member.', $html );
		$this->assertSame( 1, $this->count_matching( $html, self::CONFIRMATION ) );

		$this->send();
		$this->assertContains( 'already_announced', $this->settings_error_codes( self::GROUP ) );

		$this->seed_member( 'Bob' );
		$this->send_all( array( 'again' => '1' ) );
		$this->assertCount( 3, $this->mail_recipients() );

		$html = $this->render_page();
		$this->assertStringContainsString( 'to 1 member.', $html, 'the first send is still shown' );
		$this->assertStringContainsString( 'to 2 members.', $html );
	}

	public function test_sending_needs_the_competitions_own_nonce(): void {
		$this->seed_member( 'Ann' );
		$this->set_post(
			array(
				'photo_competition_action' => 'send_announcement',
				'competition_id'           => $this->competition_id,
			)
		);
		$this->set_post_nonce( 'photo_comp_announce_' . ( $this->competition_id + 1 ), 'photo_comp_announce_nonce' );

		$this->expectException( \WPDieException::class );
		$this->controller->handle_actions();
	}

	public function test_without_capability_nothing_is_sent(): void {
		$this->seed_member( 'Ann' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->set_post(
			array(
				'photo_competition_action' => 'send_announcement',
				'competition_id'           => $this->competition_id,
			)
		);
		$this->set_post_nonce( 'photo_comp_announce_' . $this->competition_id, 'photo_comp_announce_nonce' );

		$this->controller->handle_actions();

		$this->assertSame( array(), $this->deps->email_job_manager->get_all_jobs() );
	}

	/**
	 * Press Send.
	 *
	 * @param array<string, string> $fields Other posted fields.
	 * @return string Where it redirects.
	 */
	private function send( array $fields = array() ): string {
		$this->set_post(
			$fields + array(
				'photo_competition_action' => 'send_announcement',
				'competition_id'           => $this->competition_id,
			)
		);
		$this->set_post_nonce( 'photo_comp_announce_' . $this->competition_id, 'photo_comp_announce_nonce' );
		$location = $this->capture_redirect( array( $this->controller, 'handle_actions' ) );
		$this->reset_request();

		return $location;
	}

	/**
	 * Press Send, and send every email it queued.
	 *
	 * @param array<string, string> $fields Other posted fields.
	 * @return void
	 */
	private function send_all( array $fields = array() ): void {
		parse_str( (string) wp_parse_url( $this->send( $fields ), PHP_URL_QUERY ), $query );
		$this->deps->email_job_manager->run_in_background( $query['job_id'] );
	}

	/**
	 * Render the page.
	 *
	 * @return string
	 */
	private function render_page(): string {
		ob_start();
		$this->controller->render();

		return (string) ob_get_clean();
	}

	/**
	 * Create a competition open for three days.
	 *
	 * @param string $title    Title.
	 * @param int    $opens_in Days until it opens.
	 * @return int Competition ID.
	 */
	private function seed_competition( string $title, int $opens_in ): int {
		$id = $this->deps->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'open_date'  => utc_time( $opens_in * DAY_IN_SECONDS ),
				'close_date' => utc_time( ( $opens_in + 3 ) * DAY_IN_SECONDS ),
				'settings'   => array(),
			)
		);
		$this->assertIsInt( $id );

		return $id;
	}

	/**
	 * Create a member of the competitions' type.
	 *
	 * @param string $name Name; the address is made from it.
	 * @return int Member ID.
	 */
	private function seed_member( string $name ): int {
		$id = $this->deps->members->create(
			array(
				'name'    => $name,
				'email'   => strtolower( $name ) . '@example.com',
				'grade'   => 'beginner',
				'type_id' => Type_Fixtures::id(),
			)
		);
		$this->assertIsInt( $id );

		return $id;
	}
}
