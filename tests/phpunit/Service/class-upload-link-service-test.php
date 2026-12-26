<?php
/**
 * Tests for Upload_Link_Service.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Dependencies;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Upload_Link_Assertions;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;
use PhotoCompetitionManager\Service\Email_Job_Manager;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use WP_UnitTestCase;

class Upload_Link_Service_Test extends WP_UnitTestCase {
	use Upload_Link_Assertions;
	use \PhotoCompetitionManager\Tests\Sent_Mail;

	/**
	 * @var Upload_Link_Service
	 */
	private $service;

	/**
	 * @var Competitions_Repository
	 */
	private $comps;

	/**
	 * @var Members_Repository
	 */
	private $members;

	public function setUp(): void {
		parent::setUp();
		$this->service = new Upload_Link_Service();
		$this->comps   = new Competitions_Repository();
		$this->members = new Members_Repository();

		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/' ) ) ) );

		$this->catch_mail();
	}

	private function make_open_competition(): int {
		return (int) $this->comps->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'     => 'Open Comp',
				'slug'      => 'open-comp',
				'open_date' => '2020-01-01 00:00:00',
			)
		);
	}

	private function make_closed_competition(): int {
		return (int) $this->comps->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Closed Comp',
				'slug'       => 'closed-comp',
				'open_date'  => '2020-01-01 00:00:00',
				'close_date' => '2020-01-02 00:00:00',
			)
		);
	}

	private function make_member( string $name, string $email, bool $active = true ): int {
		return (int) $this->members->create(
			array(
				'name'   => $name,
				'email'  => $email,
				'grade'  => 'beginner',
				'active' => $active ? 1 : 0,
			)
		);
	}

	// --- send_to_member ---

	public function test_send_to_member_missing_competition() {
		$member_id = $this->make_member( 'Alice', 'alice@example.com' );
		$result    = $this->service->send_to_member( 9999, $member_id );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_competition', $result->get_error_code() );
	}

	public function test_send_to_member_missing_member() {
		$competition_id = $this->make_open_competition();
		$result         = $this->service->send_to_member( $competition_id, 9999 );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_member', $result->get_error_code() );
	}

	public function test_send_to_member_missing_email() {
		global $wpdb;
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $this->members->table(), array( 'email' => '' ), array( 'id' => $member_id ), array( '%s' ), array( '%d' ) );

		$result = $this->service->send_to_member( $competition_id, $member_id );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_email', $result->get_error_code() );
	}

	public function test_send_to_member_inactive_member() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com', false );

		$result = $this->service->send_to_member( $competition_id, $member_id, true );
		$this->assertWPError( $result );
		$this->assertSame( 'inactive_member', $result->get_error_code() );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_send_to_member_success_and_rate_limit() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$first = $this->service->send_to_member( $competition_id, $member_id );
		$this->assertTrue( $first );
		$this->assertCount( 1, $this->sent_mail );

		$second = $this->service->send_to_member( $competition_id, $member_id );
		$this->assertTrue( $second );
		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_send_to_member_sends_the_upload_link_email_the_screen_shows() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		$mail = $this->last_mail();
		$this->assertSame( 'alice@example.com', $mail['to'] );
		$this->assertStringContainsString( 'Here is your link to upload images for Open Comp.', $mail['message'] );
		$this->assert_upload_link_for( $mail['message'], 'https://example.com/upload/', $member_id, $competition_id );
	}

	public function test_upload_link_email_in_judged_competition_has_no_voting_line() {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/', 'voting_page' => 'https://example.com/vote/' ) ) ) );
		$competition_id = $this->make_open_competition();
		$this->comps->update( $competition_id, array( 'settings' => array( 'voting' => array( 'auth_mode' => 'judges', 'score_matrix' => array( 5, 4, 3 ) ) ) ) );
		$member_id = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		$this->assertCount( 1, $this->sent_mail );
		$mail = $this->last_mail();
		$this->assertStringNotContainsString( 'you can vote at', $mail['message'] );
		$this->assertStringNotContainsString( 'example.com/vote', $mail['message'] );
		$this->assertStringNotContainsString( '<p></p>', $mail['message'] );
	}

	public function test_upload_link_email_in_judged_competition_ignores_voting_page_in_an_edited_template() {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/', 'voting_page' => 'https://example.com/vote/' ) ) ) );
		update_option(
			'photo_comp_email_templates',
			array(
				'upload_reminder' => array(
					'enabled' => true,
					'subject' => 'Upload',
					'body'    => '<p>Upload at {upload_link} and vote at {voting_page}</p>',
				),
			)
		);
		$competition_id = $this->make_open_competition();
		$this->comps->update( $competition_id, array( 'settings' => array( 'voting' => array( 'auth_mode' => 'judges', 'score_matrix' => array( 5, 4, 3 ) ) ) ) );
		$member_id = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		$this->assertCount( 1, $this->sent_mail );
		$this->assertStringNotContainsString( 'example.com/vote', $this->last_mail()['message'] );
	}

	public function test_upload_link_email_in_member_competition_keeps_voting_line() {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/', 'voting_page' => 'https://example.com/vote/' ) ) ) );
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		$this->assertStringContainsString( 'Once voting opens, you can vote at <a href="https://example.com/vote/">', $this->last_mail()['message'] );
	}

	public function test_upload_link_email_says_whether_the_members_images_show_in_the_past_competitions(): void {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => 'https://example.com/upload/' ) ) ) );
		$archive_page = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '[competition_archive]',
			)
		);
		\PhotoCompetitionManager\Service\Public_Results::save( \PhotoCompetitionManager\Service\Public_Results::WITH_ARCHIVE );
		\PhotoCompetitionManager\Service\Competition_Archive::save_settings( false );
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		// What the paragraph says is tested on Member_Visibility.
		$this->assertStringContainsString( 'href="' . esc_url( get_permalink( $archive_page ) ) . '"', $this->last_mail()['message'] );
	}

	public function test_send_to_member_links_the_pages_the_rule_finds() {
		update_option(
			'photo_comp_default_settings',
			wp_json_encode(
				array(
					'urls' => array(
						'upload_page' => 'https://example.com/club-upload/',
						'voting_page' => 'https://example.com/club-vote/',
					),
				)
			)
		);
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[competition_voting] [competition_upload]',
			)
		);
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$this->service->send_to_member( $competition_id, $member_id );

		$mail = $this->last_mail();
		$this->assert_upload_link_for( $mail['message'], 'https://example.com/club-upload/', $member_id, $competition_id );
		$this->assertStringContainsString( 'you can vote at <a href="https://example.com/club-vote/">', $mail['message'] );
	}

	public function test_send_to_member_refuses_when_no_upload_page_can_be_found() {
		delete_option( 'photo_comp_default_settings' );
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$result = $this->service->send_to_member( $competition_id, $member_id, true );

		$this->assertWPError( $result );
		$this->assertSame( 'no_upload_page', $result->get_error_code() );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_upload_links_are_refused_while_the_saved_page_is_not_published_and_sent_once_it_is() {
		$this->set_permalink_structure( '/%postname%/' );
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => get_permalink( $page_id ) ) ) ) );
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );
		wp_trash_post( $page_id );

		$result = $this->service->send_to_member( $competition_id, $member_id, true );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'The upload page saved in Settings isn\'t published', $result->get_error_message() );
		$this->assertCount( 0, $this->sent_mail );

		wp_untrash_post( $page_id );
		wp_publish_post( $page_id );

		$this->assertTrue( $this->service->send_to_member( $competition_id, $member_id, true ) );
		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_a_member_asking_while_the_saved_page_is_not_published_is_logged_with_the_reason() {
		update_option( 'photo_comp_default_settings', wp_json_encode( array( 'urls' => array( 'upload_page' => home_url( '/no-such-page/' ) ) ) ) );
		$competition_id = $this->make_open_competition();

		$this->assertFalse( $this->service->send_by_email( $competition_id, 'bob@example.com' ) );

		$logs = ( new Logs_Repository() )->find_by_competition( $competition_id, 50, 0, array( 'event_type' => 'upload_link_no_upload_page' ) );
		$this->assertStringContainsString( 'isn\'t published', $logs[0]->description );
	}

	public function test_send_by_email_fails_visibly_when_no_upload_page_can_be_found() {
		delete_option( 'photo_comp_default_settings' );
		$competition_id = $this->make_open_competition();
		$this->make_member( 'Bob', 'bob@example.com' );

		$this->assertFalse( $this->service->send_by_email( $competition_id, 'bob@example.com' ) );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_send_by_email_logs_why_it_failed_when_no_upload_page_can_be_found() {
		delete_option( 'photo_comp_default_settings' );
		$competition_id = $this->make_open_competition();

		$this->service->send_by_email( $competition_id, 'bob@example.com' );

		$logs = ( new Logs_Repository() )->find_by_competition( $competition_id, 50, 0, array( 'event_type' => 'upload_link_no_upload_page' ) );
		$this->assertCount( 1, $logs );
		$this->assertStringNotContainsString( 'bob@example.com', wp_json_encode( $logs ) );
	}

	public function test_send_to_member_send_failed() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );
		$this->fail_mail();

		$result = $this->service->send_to_member( $competition_id, $member_id );
		$this->assertWPError( $result );
		$this->assertSame( 'send_failed', $result->get_error_code() );
		$this->assertSame( array(), $this->sent_mail, 'A failed email is not recorded as sent.' );
	}

	// --- send_by_email ---

	public function test_send_by_email_unknown_email_is_success() {
		$competition_id = $this->make_open_competition();
		$result         = $this->service->send_by_email( $competition_id, 'nobody@example.com' );
		$this->assertTrue( $result );
	}

	public function test_send_by_email_send_failure_returns_false() {
		$competition_id = $this->make_open_competition();
		$this->make_member( 'Bob', 'bob@example.com' );
		$this->fail_mail();

		$result = $this->service->send_by_email( $competition_id, 'bob@example.com' );
		$this->assertFalse( $result );
	}

	public function test_send_by_email_inactive_member_is_silent_success() {
		$competition_id = $this->make_open_competition();
		$this->make_member( 'Dave', 'dave@example.com', false );

		$result = $this->service->send_by_email( $competition_id, 'dave@example.com' );
		$this->assertTrue( $result );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_send_by_email_non_send_error_is_success() {
		$this->make_member( 'Carol', 'carol@example.com' );
		$result = $this->service->send_by_email( 9999, 'carol@example.com' );
		$this->assertTrue( $result );
	}

	// --- send_reminder ---

	public function test_send_reminder_reports_sent_then_skipped() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com' );

		$this->assertSame( 'sent', $this->service->send_reminder( $competition_id, $member_id ) );
		$this->assertSame( 'skipped', $this->service->send_reminder( $competition_id, $member_id ) );
		$this->assertCount( 1, $this->sent_mail );
	}

	public function test_send_reminder_returns_send_error() {
		$competition_id = $this->make_open_competition();
		$member_id      = $this->make_member( 'Alice', 'alice@example.com', false );

		$result = $this->service->send_reminder( $competition_id, $member_id );
		$this->assertWPError( $result );
		$this->assertSame( 'inactive_member', $result->get_error_code() );
	}

	// --- queue_reminders ---

	private function jobs(): Email_Job_Manager {
		return ( new Dependencies() )->email_job_manager;
	}

	public function test_reminders_invalid_competition_id() {
		$result = $this->service->queue_reminders( 0, $this->jobs() );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_competition', $result->get_error_code() );
	}

	public function test_reminders_missing_competition() {
		$result = $this->service->queue_reminders( 9999, $this->jobs() );
		$this->assertWPError( $result );
		$this->assertSame( 'missing_competition', $result->get_error_code() );
	}

	public function test_reminders_competition_not_open() {
		$competition_id = $this->make_closed_competition();
		$result         = $this->service->queue_reminders( $competition_id, $this->jobs() );
		$this->assertWPError( $result );
		$this->assertSame( 'competition_not_open', $result->get_error_code() );
	}

	public function test_reminders_no_members() {
		$competition_id = $this->make_open_competition();
		$result         = $this->service->queue_reminders( $competition_id, $this->jobs() );
		$this->assertWPError( $result );
		$this->assertSame( 'no_members', $result->get_error_code() );
	}

	public function test_reminders_queue_active_members_without_sending() {
		$competition_id = $this->make_open_competition();
		$alice          = $this->make_member( 'Alice', 'alice@example.com' );
		$this->make_member( 'Bob', 'bob@example.com', false );
		$jobs = $this->jobs();

		$job_id = $this->service->queue_reminders( $competition_id, $jobs );

		$this->assertIsString( $job_id );
		$job = $jobs->get_job( $job_id );
		$this->assertSame( 'upload_reminder', $job['type'] );
		$this->assertSame( array( $alice ), $job['member_ids'] );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_reminders_refuse_when_no_upload_page_can_be_found() {
		delete_option( 'photo_comp_default_settings' );
		$competition_id = $this->make_open_competition();
		$this->make_member( 'Alice', 'alice@example.com' );

		$result = $this->service->queue_reminders( $competition_id, $this->jobs() );

		$this->assertWPError( $result );
		$this->assertSame( 'no_upload_page', $result->get_error_code() );
	}

	public function test_reminders_only_inactive_members_is_no_members() {
		$competition_id = $this->make_open_competition();
		$this->make_member( 'Bob', 'bob@example.com', false );

		$result = $this->service->queue_reminders( $competition_id, $this->jobs() );
		$this->assertWPError( $result );
		$this->assertSame( 'no_members', $result->get_error_code() );
	}

	// --- who may enter ---

	/**
	 * Two types, Individual and Team, with an open competition of Individual.
	 *
	 * @param string $entry_mode 'all' or 'selected'.
	 * @return array{0:int,1:array<string,int>} Competition ID and type IDs by name.
	 */
	private function two_type_competition( string $entry_mode = 'all' ): array {
		Type_Fixtures::clear();
		$types = array(
			'Individual' => Type_Fixtures::create( 'Individual' ),
			'Team'       => Type_Fixtures::create( 'Team' ),
		);

		$competition_id = (int) $this->comps->create(
			array(
				'type_id'    => $types['Individual'],
				'title'      => 'Open Comp',
				'slug'       => 'open-comp',
				'open_date'  => '2020-01-01 00:00:00',
				'entry_mode' => $entry_mode,
			)
		);

		return array( $competition_id, $types );
	}

	private function make_typed_member( string $name, int $type_id ): int {
		return (int) $this->members->create(
			array(
				'name'     => $name,
				'email'    => strtolower( $name ) . '@example.com',
				'grade'    => 'beginner',
				'type_id'  => $type_id,
			)
		);
	}

	public function test_untagged_member_gets_no_link_for_open_competition() {
		list( $competition_id, $types ) = $this->two_type_competition();
		$member_id                      = $this->make_typed_member( 'Tess', $types['Team'] );

		$result = $this->service->send_to_member( $competition_id, $member_id, true );

		$this->assertWPError( $result );
		$this->assertSame( 'not_an_entrant', $result->get_error_code() );
		$this->assertCount( 0, $this->sent_mail );
		$this->assertSame( array(), ( new Upload_Token_Repository() )->get_tracking_by_competition( $competition_id ) );
	}

	public function test_reminders_go_only_to_entrants_when_selected() {
		list( $competition_id, $types ) = $this->two_type_competition( 'selected' );
		$entrant                        = $this->make_typed_member( 'Ann', $types['Individual'] );
		$this->make_typed_member( 'Ben', $types['Individual'] );
		( new Entrants_Repository() )->add( $competition_id, $entrant );
		$jobs = $this->jobs();

		$job_id = $this->service->queue_reminders( $competition_id, $jobs );

		$this->assertIsString( $job_id );
		$this->assertSame( array( $entrant ), $jobs->get_job( $job_id )['member_ids'] );
	}

	public function test_upload_link_email_tells_an_entrant_the_fee_and_how_to_pay(): void {
		list( $competition_id, $types ) = $this->two_type_competition( 'selected' );
		$this->comps->update(
			$competition_id,
			array(
				'entry_fee'            => '€20',
				'payment_instructions' => 'Pay the treasurer by PayPal.',
			)
		);
		$entrant = $this->make_typed_member( 'Ann', $types['Individual'] );
		( new Entrants_Repository() )->add( $competition_id, $entrant );

		$this->service->send_to_member( $competition_id, $entrant, true );

		$mail = $this->last_mail();
		$this->assertStringContainsString( 'The entry fee is €20.', $mail['message'] );
		$this->assertStringContainsString( 'Pay the treasurer by PayPal.', $mail['message'] );
	}

	public function test_reminders_with_no_one_who_may_enter_is_no_members() {
		list( $competition_id, $types ) = $this->two_type_competition( 'selected' );
		$this->make_typed_member( 'Ann', $types['Individual'] );

		$result = $this->service->queue_reminders( $competition_id, $this->jobs() );

		$this->assertWPError( $result );
		$this->assertSame( 'no_members', $result->get_error_code() );
		$this->assertSame( 'No one may enter this competition yet.', $result->get_error_message() );
	}

	public function test_queued_reminder_for_a_removed_entrant_is_not_sent() {
		list( $competition_id, $types ) = $this->two_type_competition( 'selected' );
		$member_id                      = $this->make_typed_member( 'Ann', $types['Individual'] );
		$entrants                       = new Entrants_Repository();
		$entrants->add( $competition_id, $member_id );
		$this->assertIsString( $this->service->queue_reminders( $competition_id, $this->jobs() ) );
		$entrants->remove( $competition_id, $member_id );

		$result = $this->service->send_reminder( $competition_id, $member_id );

		$this->assertWPError( $result );
		$this->assertSame( 'not_an_entrant', $result->get_error_code() );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_request_link_by_email_for_non_entrant_sends_nothing() {
		list( $competition_id, $types ) = $this->two_type_competition( 'selected' );
		$this->make_typed_member( 'Ann', $types['Individual'] );

		$this->assertTrue( $this->service->send_by_email( $competition_id, 'ann@example.com' ) );
		$this->assertCount( 0, $this->sent_mail );
	}

	public function test_one_type_site_sends_links_to_all_active_members_as_before() {
		$competition_id = $this->make_open_competition();
		$alice          = $this->make_member( 'Alice', 'alice@example.com' );
		$bob            = $this->make_member( 'Bob', 'bob@example.com' );
		$jobs           = $this->jobs();

		$this->assertTrue( $this->service->send_to_member( $competition_id, $alice, true ) );
		$this->assertTrue( $this->service->send_by_email( $competition_id, 'bob@example.com' ) );
		$this->assertCount( 2, $this->sent_mail );

		$job_id = $this->service->queue_reminders( $competition_id, $jobs );
		$this->assertSame( array( $alice, $bob ), $jobs->get_job( $job_id )['member_ids'] );
	}
}
