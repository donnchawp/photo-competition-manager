<?php
/**
 * Tests for the competition progress guide: the line on every plugin page,
 * and the Hide choice.
 *
 * Which step is current is Competition_Progress's rule, tested there; these
 * cover only where the guide shows, what it links to and who hid it.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Admin\Progress_Guide;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Competition_Entry;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Admin\Progress_Guide
 */
class Progress_Guide_Test extends Admin_Controller_Test_Case {

	/** @var Competitions_Repository */
	private $competitions;

	public function set_up(): void {
		parent::set_up();
		$this->competitions = new Competitions_Repository();
	}

	/**
	 * Create a competition.
	 *
	 * @param string      $title     Title.
	 * @param string|null $open_date Open date, UTC; null for open already.
	 * @return int
	 */
	private function create_competition( string $title, ?string $open_date = null ): int {
		return (int) $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => sanitize_title( $title ),
				'open_date'  => $open_date,
				'close_date' => null,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 2,
						),
					),
				),
			)
		);
	}

	/**
	 * The admin notices a plugin page prints, as the shared admin screen hooks them.
	 *
	 * @param string $page The page's slug.
	 * @return string
	 */
	private function notices_on( string $page ): string {
		$this->set_query( array( 'page' => $page ) );
		remove_all_actions( 'admin_notices' );
		( new Admin_Screen() )->register();

		ob_start();
		do_action( 'admin_notices' );
		return (string) ob_get_clean();
	}

	/**
	 * The guide's line in some notices, as text, or '' when there's none.
	 *
	 * @param string $html Notices.
	 * @return string
	 */
	private function line_text( string $html ): string {
		if ( ! preg_match( '#<div class="[^"]*photo-comp-progress-line[^"]*".*?</div>#s', $html, $match ) ) {
			return '';
		}

		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[0] ) ) );
	}

	public function test_another_plugin_page_shows_the_current_step_and_links_to_the_page_that_does_it(): void {
		$id = $this->create_competition( 'Spring Open' );
		( new Upload_Link_Service() )->record_sent( $id, Member_Fixtures::insert_with_grade( 'Ann Entrant', 'ann@example.com', 'beginner' ) );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertStringContainsString( 'Spring Open, step 3 of 7: Close uploads', $this->line_text( $html ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "page=photo-competition-manager-voting")]' ) );
	}

	public function test_voting_controls_shows_the_row_of_steps_not_the_line(): void {
		$this->create_competition( 'Spring Open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-voting' ) ) );
	}

	public function test_pages_outside_the_plugin_show_no_line(): void {
		$this->create_competition( 'Spring Open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'some-other-plugin' ) ) );
	}

	public function test_with_two_competitions_open_the_line_is_not_shown(): void {
		$this->create_competition( 'Spring Open' );
		$this->insert_overlapping_competition( 'Autumn Open', 'autumn-open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	public function test_with_none_open_the_line_names_the_next_scheduled_competition(): void {
		$this->create_competition( 'Winter Open', utc_time( 3 * DAY_IN_SECONDS ) );

		$line = $this->line_text( $this->notices_on( 'photo-competition-manager' ) );

		$this->assertStringContainsString( 'Winter Open', $line );
		$this->assertStringContainsString( 'Uploads open', $line );
	}

	public function test_hiding_the_guide_is_kept_for_the_admin_who_hid_it(): void {
		$id    = $this->create_competition( 'Spring Open' );
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $other )->add_cap( 'manage_photo_competitions' );

		$this->set_query( array( 'show' => '0' ) );
		$this->set_query_nonce( Progress_Guide::ACTION );
		$this->capture_redirect(
			function () {
				( new Progress_Guide( $this->competitions ) )->handle_toggle();
			}
		);
		$this->reset_request();

		$guide = new Progress_Guide( $this->competitions );
		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ), 'Hidden: other pages show nothing.' );
		$folded = $guide->render_for_voting_controls( $this->competitions->find( $id ) );
		$this->assertSame( 0, $this->count_matching( $folded, '//ol[contains(@class, "photo-comp-progress-steps")]' ), 'Hidden: Voting Controls folds the row.' );
		$this->assertStringContainsString( 'Step 2 of 7: Send upload emails', wp_strip_all_tags( $folded ) );

		wp_set_current_user( $other );
		$this->assertNotSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ), 'Another admin still sees the line.' );
		$this->assertSame( 1, $this->count_matching( $guide->render_for_voting_controls( $this->competitions->find( $id ) ), '//ol[contains(@class, "photo-comp-progress-steps")]' ) );
	}

	public function test_show_brings_the_guide_back(): void {
		$this->create_competition( 'Spring Open' );

		foreach ( array( '0', '1' ) as $show ) {
			$this->set_query( array( 'show' => $show ) );
			$this->set_query_nonce( Progress_Guide::ACTION );
			$this->capture_redirect(
				function () {
					( new Progress_Guide( $this->competitions ) )->handle_toggle();
				}
			);
			$this->reset_request();
		}

		$this->assertNotSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ) );
	}

	public function test_the_line_sends_the_admin_to_competitions_for_upload_emails_rather_than_sending_them(): void {
		$this->create_competition( 'Spring Open' );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertStringContainsString( 'step 2 of 7: Send upload emails', $this->line_text( $html ) );
		$this->assertSame( 0, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "send_emails")]' ), 'One click on a banner mustn\'t email every entrant.' );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@class, "button") and contains(@href, "page=photo-competition-manager") and not(contains(@href, "page=photo-competition-manager-"))]' ) );
	}

	public function test_the_line_has_no_button_on_the_page_that_does_the_step(): void {
		$this->create_competition( 'Spring Open' );

		$html = $this->notices_on( 'photo-competition-manager' );

		$this->assertStringContainsString( 'step 2 of 7: Send upload emails', $this->line_text( $html ) );
		$this->assertSame( 0, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@class, "button")]' ) );
	}

	public function test_the_close_uploads_button_asks_to_close_so_a_second_click_cannot_reopen(): void {
		$id = $this->create_competition( 'Spring Open' );
		( new Upload_Link_Service() )->record_sent( $id, Member_Fixtures::insert_with_grade( 'Ann Entrant', 'ann@example.com', 'beginner' ) );

		$row = ( new Progress_Guide( $this->competitions ) )->render_for_voting_controls( $this->competitions->find( $id ) );

		$this->assertSame( 1, $this->count_matching( $row, '//a[contains(@href, "action=toggle_uploads")][contains(@href, "uploads=close")][.="Close Uploads"]' ) );
	}

	public function test_a_competition_that_leaves_unpaid_entrants_out_is_sent_to_finalise_before_voting(): void {
		$id = $this->create_competition( 'Spring Open' );
		$this->competitions->update(
			$id,
			array(
				'entry_mode' => 'selected',
				'entry_fee'  => '€10',
			)
		);
		( new Competition_Entry() )->set_leave_out_unpaid( $this->competitions->find( $id ), true );
		( new Competition_Workflow() )->close_uploads( $id );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertStringContainsString( 'Spring Open, step 4 of 7: Finalise', $this->line_text( $html ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "page=photo-competition-manager-finalise")]' ) );

		$row = ( new Progress_Guide( $this->competitions ) )->render_for_voting_controls( $this->competitions->find( $id ) );
		$this->assertStringNotContainsString( 'Only needed if', wp_strip_all_tags( $row ), 'Finalising is needed here, not optional.' );
	}

	public function test_upload_emails_done_by_closing_uploads_does_not_say_not_sent_yet(): void {
		$id = $this->create_competition( 'Spring Open' );
		( new Competition_Workflow() )->close_uploads( $id );

		$row = ( new Progress_Guide( $this->competitions ) )->render_for_voting_controls( $this->competitions->find( $id ) );

		$this->assertStringNotContainsString( 'Not sent yet', wp_strip_all_tags( $row ) );
	}

	public function test_a_hidden_guide_still_offers_finalise_entries_before_voting_starts(): void {
		$id = $this->create_competition( 'Spring Open' );
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array() );
		( new Competition_Workflow() )->close_uploads( $id );
		update_user_meta( get_current_user_id(), Progress_Guide::HIDDEN_META, 1 );

		$folded = ( new Progress_Guide( $this->competitions ) )->render_for_voting_controls( $this->competitions->find( $id ) );

		$this->assertSame( 1, $this->count_matching( $folded, '//a[contains(@href, "page=photo-competition-manager-finalise")]' ) );
	}

	public function test_on_voting_controls_the_voting_step_has_no_button_to_the_steps_below_it(): void {
		$id = $this->create_competition( 'Spring Open' );
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array() );
		( new Competition_Workflow() )->close_uploads( $id );

		$row = ( new Progress_Guide( $this->competitions ) )->render_for_voting_controls( $this->competitions->find( $id ) );

		$this->assertSame( 0, $this->count_matching( $row, '//a[contains(@href, "#focus-panel")]' ), 'The steps card is already on screen under the guide.' );
		$this->assertSame( 1, $this->count_matching( $this->notices_on( 'photo-competition-manager-members' ), '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "page=photo-competition-manager-voting")]' ), 'Other pages still link to Voting Controls.' );
	}

	public function test_with_no_entries_to_vote_on_other_pages_do_not_send_the_admin_to_voting_controls(): void {
		$id = $this->create_competition( 'Spring Open' );
		( new Competition_Workflow() )->close_uploads( $id );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertSame( 0, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "page=photo-competition-manager-voting")]' ), 'Voting Controls has nothing to vote on.' );
	}

	public function test_at_publish_results_another_page_sends_the_admin_to_voting_controls(): void {
		// The Results page only publishes competitions that have closed.
		$id = $this->create_competition( 'Spring Open' );
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array() );
		( new Competition_Workflow() )->close_uploads( $id );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_DONE );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertStringContainsString( 'step 6 of 7', $this->line_text( $html ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@class, "button") and contains(@href, "page=photo-competition-manager-voting")]' ) );
	}

	public function test_an_admin_without_the_competitions_permission_cannot_hide_the_guide(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->set_query( array( 'show' => '0' ) );
		$this->set_query_nonce( Progress_Guide::ACTION );

		try {
			( new Progress_Guide( $this->competitions ) )->handle_toggle();
			$this->fail( 'Expected wp_die.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( '', get_user_meta( get_current_user_id(), Progress_Guide::HIDDEN_META, true ) );
		}
	}

	public function test_with_none_open_a_hidden_guide_can_still_be_shown_again(): void {
		$this->set_query( array( 'show' => '0' ) );
		$this->set_query_nonce( Progress_Guide::ACTION );
		$this->capture_redirect(
			function () {
				( new Progress_Guide( $this->competitions ) )->handle_toggle();
			}
		);
		$this->reset_request();

		$guide = new Progress_Guide( $this->competitions );
		$this->assertSame( 1, $this->count_matching( $guide->render_without_open_competition(), '//a[contains(@href, "show=1")]' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $guide->render_without_open_competition(), 'Nothing to show for an admin who didn\'t hide it.' );
	}
}
