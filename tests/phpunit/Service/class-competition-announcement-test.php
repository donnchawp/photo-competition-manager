<?php
/**
 * Tests for Competition_Announcement: telling members about a competition before it opens.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Dependencies;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Competition_Announcement;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Tests\Sent_Mail;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use WP_UnitTestCase;

use function PhotoCompetitionManager\Support\format_site_date;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Service\Competition_Announcement
 */
class Competition_Announcement_Test extends WP_UnitTestCase {

	use Sent_Mail;

	/**
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * @var Competition_Announcement
	 */
	private $announcement;

	/**
	 * @var Email_Job_Manager
	 */
	private $jobs;

	/**
	 * @var int
	 */
	private $upload_page;

	public function set_up(): void {
		parent::set_up();

		$deps               = new Dependencies();
		$this->competitions = $deps->competitions;
		$this->members      = $deps->members;
		$this->jobs         = $deps->email_job_manager;
		$this->announcement = new Competition_Announcement( $deps->competitions, $deps->members, $deps->email_service );

		$this->upload_page = $this->page( 'Upload here', '[competition_upload]' );

		$this->catch_mail();
	}

	public function test_only_competitions_that_havent_opened_can_be_announced_the_soonest_first(): void {
		$later    = $this->competition( 20 );
		$soon     = $this->competition( 10 );
		$archived = $this->competition( 30 );
		$this->competition( -2 );
		$this->competitions->archive( (int) $archived->id );

		$this->assertSame( array( $soon->id, $later->id ), wp_list_pluck( $this->announcement->competitions(), 'id' ) );
	}

	public function test_it_goes_to_active_members_of_the_type_who_havent_unsubscribed_or_entered(): void {
		$competition = $this->competition( 10, array( 'entry_mode' => 'selected' ) );
		$ann         = $this->member( 'Ann' );
		$this->member( 'Other Type', Type_Fixtures::create( 'Juniors' ) );
		$this->members->set_active( $this->member( 'Left' ), false );
		( new Announcements() )->set( $this->members->find( $this->member( 'Unsubscribed' ) ), false );
		( new Entrants_Repository() )->add( (int) $competition->id, $this->member( 'Entrant' ) );

		$this->assertSame( array( $ann ), $this->recipient_ids( $competition ) );
	}

	public function test_old_entrants_of_a_competition_now_open_to_everyone_are_still_told(): void {
		$competition = $this->competition( 10 );
		$ann         = $this->member( 'Ann' );
		( new Entrants_Repository() )->add( (int) $competition->id, $ann );

		$this->assertSame( array( $ann ), $this->recipient_ids( $competition ) );
	}

	public function test_each_recipient_is_emailed_once_with_the_details_and_their_own_unsubscribe_link(): void {
		$competition = $this->competition(
			10,
			array(
				'entry_mode'           => 'selected',
				'registration_open'    => true,
				'entry_fee'            => '€20',
				'payment_instructions' => 'Pay into account 12345678',
			)
		);
		$sign_up = $this->page( 'Sign up here', '[competition_registration]' );
		$ann = $this->members->find( $this->member( 'Ann' ) );
		$bob = $this->members->find( $this->member( 'Bob' ) );

		$job = $this->send_all( $competition );

		$this->assertSame( array( 'ann@example.com', 'bob@example.com' ), $this->mail_recipients() );
		$this->assertSame( 2, $job['sent_count'] );

		$link    = new Unsubscribe_Link();
		$message = $this->mail_to( 'ann@example.com' );
		$this->assertStringContainsString( 'Show 10', $message );
		$this->assertStringContainsString( format_site_date( $competition->open_date ), $message );
		$this->assertStringContainsString( format_site_date( $competition->close_date ), $message );
		$this->assertStringContainsString( '€20', $message );
		$this->assertStringNotContainsString( '12345678', $message, 'only entrants are told how to pay' );
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $sign_up ) ) . '"', $message );
		$this->assertStringContainsString( 'href="' . esc_url( $link->url( $ann ) ) . '"', $message );
		$this->assertStringNotContainsString( esc_url( $link->url( $bob ) ), $message );

		$headers = $this->mails_to( 'ann@example.com' )[0]['headers'];
		$this->assertContains( 'List-Unsubscribe: <' . $link->url( $ann ) . '>', $headers );
		$this->assertContains( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $headers );
	}

	public function test_a_competition_open_to_everyone_links_to_the_upload_page(): void {
		$this->member( 'Ann' );

		$this->send_all( $this->competition( 10 ) );

		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $this->upload_page ) ) . '"', $this->mail_to( 'ann@example.com' ) );
	}

	public function test_a_member_who_unsubscribes_or_enters_after_sending_started_isnt_emailed(): void {
		$competition = $this->competition( 10, array( 'entry_mode' => 'selected' ) );
		$this->member( 'Ann' );
		$unsubscribed = $this->member( 'Bob' );
		$entered      = $this->member( 'Cat' );
		$job_id       = $this->queue( $competition );

		( new Announcements() )->set( $this->members->find( $unsubscribed ), false );
		( new Entrants_Repository() )->add( (int) $competition->id, $entered );
		$job = $this->jobs->process_batch( $job_id );

		$this->assertSame( array( 'ann@example.com' ), $this->mail_recipients() );
		$this->assertSame( 2, $job['skipped_count'] );
	}

	public function test_nothing_more_is_sent_once_the_competition_opens(): void {
		$competition = $this->competition( 10 );
		$this->member( 'Ann' );
		$job_id = $this->queue( $competition );

		$this->competitions->update( (int) $competition->id, array( 'open_date' => utc_time( -HOUR_IN_SECONDS ) ) );
		$this->jobs->process_batch( $job_id );

		$this->assertSame( array(), $this->mail_recipients() );
	}

	public function test_sending_finishes_without_the_page_open(): void {
		$this->member( 'Ann' );
		$job_id = $this->queue( $this->competition( 10 ) );

		$this->assertNotFalse( wp_next_scheduled( Email_Job_Manager::BACKGROUND_HOOK, array( $job_id ) ) );
	}

	/**
	 * Bodies an organiser may have saved, and what's around the one unsubscribe link each should send.
	 *
	 * @return array<string, array{string}>
	 */
	public function saved_bodies(): array {
		return array(
			'link deleted'                         => array( '<p>Come along to {competition_title}</p>' ),
			'link kept'                            => array( '<p>Come along. <a href="{unsubscribe_link}">No thanks</a></p>' ),
			'link added with the editor\'s button' => array( '<p>Come along. <a href="http://{unsubscribe_link}">No thanks</a></p>' ),
		);
	}

	/**
	 * @dataProvider saved_bodies
	 *
	 * @param string $body Saved body.
	 */
	public function test_an_edited_email_always_has_one_working_unsubscribe_link( string $body ): void {
		update_option(
			'photo_comp_email_templates',
			array(
				'announcement' => array(
					'subject' => 'News',
					'body'    => $body,
				),
			)
		);
		$ann = $this->members->find( $this->member( 'Ann' ) );

		$this->send_all( $this->competition( 10 ) );

		$message = $this->mail_to( 'ann@example.com' );
		$this->assertStringContainsString( 'Come along', $message );
		$this->assertSame( 1, substr_count( $message, Unsubscribe_Link::QUERY_ARG ) );
		$this->assertStringContainsString( 'href="' . esc_url( ( new Unsubscribe_Link() )->url( $ann ) ) . '"', $message );
	}

	public function test_the_preview_is_the_email_its_recipient_gets(): void {
		$this->member( 'Ann' );
		$competition = $this->competition( 10 );

		$preview = $this->announcement->preview( $competition, $this->announcement->recipients( $competition )[0] );
		$this->assertSame( array(), $this->mail_recipients(), 'a preview sends nothing' );
		$this->send_all( $competition );

		$this->assertSame( $this->last_mail()['subject'], $preview['subject'] );
		$this->assertSame( $this->last_mail()['message'], $preview['message'] );
	}

	public function test_a_competition_is_only_announced_again_once_confirmed(): void {
		$competition = $this->competition( 10 );
		$this->member( 'Ann' );
		$this->assertNull( $this->announcement->last_sent( $competition, $this->jobs ) );
		$this->send_all( $competition );

		$last = $this->announcement->last_sent( $this->competitions->find( (int) $competition->id ), $this->jobs );
		$this->assertSame( 1, $last['count'] );
		$this->assertEqualsWithDelta( time(), strtotime( $last['at'] . ' UTC' ), 5 );

		$refused = $this->announcement->queue( (int) $competition->id, $this->jobs );
		$this->assertWPError( $refused );
		$this->assertCount( 1, $this->mail_recipients() );

		$this->send_all( $competition, true );
		$this->assertCount( 2, $this->mail_recipients() );
	}

	public function test_a_resend_that_reaches_no_one_doesnt_hide_the_send_that_did(): void {
		$competition = $this->competition( 10 );
		$this->member( 'Ann' );
		$this->member( 'Bob' );
		$first = $this->queue( $competition );
		$this->jobs->run_in_background( $first );

		$this->fail_mail();
		$this->send_all( $competition, true );
		// Finished jobs are cleaned up, so the first send's count can't come from its job.
		delete_option( Email_Job_Manager::OPTION_PREFIX . $first );

		$last = $this->announcement->last_sent( $this->competitions->find( (int) $competition->id ), $this->jobs );
		$this->assertSame( 0, $last['count'] );
		$this->assertSame( array( 2 ), array_column( $last['earlier'], 'count' ) );
	}

	public function test_pressing_send_twice_carries_on_the_same_send(): void {
		$competition = $this->competition( 10 );
		$this->member( 'Ann' );

		$this->assertSame( $this->queue( $competition ), $this->queue( $competition ) );
	}

	public function test_nothing_is_sent_when_the_send_cant_be_recorded(): void {
		$competition  = $this->competition( 10 );
		$competitions = new class() extends Competitions_Repository {
			public function save_workflow( int $id, array $workflow ) {
				return new \WP_Error( 'db_update_failed', 'Could not update competition.' );
			}
		};
		$this->member( 'Ann' );

		$refused = ( new Competition_Announcement( $competitions, $this->members ) )->queue( (int) $competition->id, $this->jobs );
		foreach ( array_keys( Email_Job_Manager::get_all_jobs() ) as $job_id ) {
			$this->jobs->run_in_background( (string) $job_id );
		}

		$this->assertWPError( $refused );
		$this->assertSame( array(), $this->mail_recipients() );
	}

	public function test_how_many_it_went_to_is_kept_after_the_job_is_cleaned_up(): void {
		$competition = $this->competition( 10 );
		$this->member( 'Ann' );
		$this->member( 'Bob' );
		$job_id = $this->queue( $competition );
		$this->jobs->run_in_background( $job_id );
		delete_option( Email_Job_Manager::OPTION_PREFIX . $job_id );

		$this->assertSame( 2, $this->announcement->last_sent( $this->competitions->find( (int) $competition->id ), $this->jobs )['count'] );
	}

	/**
	 * Competitions that can't be announced, as the test sets them up, and why.
	 *
	 * @return array<string, array{int, array<string, mixed>, bool, string}>
	 */
	public function refusals(): array {
		$registers = array(
			'entry_mode'        => 'selected',
			'registration_open' => true,
		);

		return array(
			'already open'         => array( -1, array(), true, 'competition_not_upcoming' ),
			'no registration page' => array( 10, $registers, true, 'no_registration_page' ),
			'no one to send to'    => array( 10, array(), false, 'no_recipients' ),
		);
	}

	/**
	 * @dataProvider refusals
	 *
	 * @param int                  $opens_in   Days until it opens.
	 * @param array<string, mixed> $fields     Competition fields.
	 * @param bool                 $has_member Whether its type has a member.
	 * @param string               $code       Why it's refused.
	 */
	public function test_an_announcement_that_shouldnt_go_out_is_refused( int $opens_in, array $fields, bool $has_member, string $code ): void {
		$competition = $this->competition( $opens_in, $fields );
		if ( $has_member ) {
			$this->member( 'Ann' );
		}

		$refused = $this->announcement->queue( (int) $competition->id, $this->jobs );

		$this->assertWPError( $refused );
		$this->assertSame( $code, $refused->get_error_code() );
		$this->assertNull( $this->announcement->last_sent( $this->competitions->find( (int) $competition->id ), $this->jobs ) );
	}

	/**
	 * Queue a competition's announcement, which should be allowed.
	 *
	 * @param object $competition Competition row.
	 * @param bool   $again       Whether sending it again was confirmed.
	 * @return string Job ID.
	 */
	private function queue( object $competition, bool $again = false ): string {
		$job_id = $this->announcement->queue( (int) $competition->id, $this->jobs, $again );
		$this->assertIsString( $job_id );

		return $job_id;
	}

	/**
	 * Queue a competition's announcement and send all of it.
	 *
	 * @param object $competition Competition row.
	 * @param bool   $again       Whether sending it again was confirmed.
	 * @return array<string, mixed> Job data once sent.
	 */
	private function send_all( object $competition, bool $again = false ): array {
		$job_id = $this->queue( $competition, $again );
		$this->jobs->run_in_background( $job_id );

		return $this->jobs->get_job( $job_id );
	}

	/**
	 * Publish a page.
	 *
	 * @param string $title   Title.
	 * @param string $content Content.
	 * @return int Page ID.
	 */
	private function page( string $title, string $content ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
	}

	/**
	 * The IDs of the members an announcement would go to.
	 *
	 * @param object $competition Competition row.
	 * @return int[]
	 */
	private function recipient_ids( object $competition ): array {
		return array_map( 'intval', wp_list_pluck( $this->announcement->recipients( $competition ), 'id' ) );
	}

	/**
	 * Create a competition open for a day.
	 *
	 * @param int                  $opens_in Days until it opens.
	 * @param array<string, mixed> $fields   Other fields.
	 * @return object Competition row.
	 */
	private function competition( int $opens_in, array $fields = array() ): object {
		$id = $this->competitions->create(
			$fields + array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Show ' . $opens_in,
				'slug'       => 'show-' . $opens_in,
				'open_date'  => utc_time( $opens_in * DAY_IN_SECONDS ),
				'close_date' => utc_time( ( $opens_in + 3 ) * DAY_IN_SECONDS ),
				'settings'   => array(),
			)
		);
		$this->assertIsInt( $id );

		return $this->competitions->find( $id );
	}

	/**
	 * Create a member of a type.
	 *
	 * @param string   $name    Name; the address is made from it.
	 * @param int|null $type_id Type ID, or null for the competitions' type.
	 * @return int Member ID.
	 */
	private function member( string $name, ?int $type_id = null ): int {
		$id = $this->members->create(
			array(
				'name'    => $name,
				'email'   => sanitize_title( $name ) . '@example.com',
				'grade'   => 'beginner',
				'type_id' => $type_id ?? Type_Fixtures::id(),
			)
		);
		$this->assertIsInt( $id );

		return $id;
	}
}
