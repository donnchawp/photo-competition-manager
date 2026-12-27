<?php
/**
 * Tests for Competition_Workflow.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Upload_Link_Service;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Service\Competition_Workflow
 */
class Competition_Workflow_Test extends WP_UnitTestCase {

	/**
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * @var Competition_Workflow
	 */
	private $workflow;

	public function set_up(): void {
		parent::set_up();

		$this->competitions = new Competitions_Repository();
		$this->workflow     = new Competition_Workflow( $this->competitions );
	}

	/**
	 * Create a competition open now, with Colour and Mono categories.
	 *
	 * @param array<string, mixed> $data Overrides for the competition row.
	 * @return int Competition ID.
	 */
	private function create_competition( array $data = array() ): int {
		static $n = 0;
		++$n;

		return (int) $this->competitions->create(
			array_merge(
				array(
					'type_id'    => Type_Fixtures::id(),
					'title'      => 'Workflow ' . $n,
					'slug'       => 'workflow-' . $n,
					'open_date'  => utc_time( -DAY_IN_SECONDS ),
					'close_date' => utc_time( DAY_IN_SECONDS ),
					'settings'   => array(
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
					),
				),
				$data
			)
		);
	}

	/**
	 * Fetch a competition row fresh from the database.
	 *
	 * @param int $id Competition ID.
	 * @return object
	 */
	private function row( int $id ): object {
		return $this->competitions->find( $id, true );
	}

	public function test_new_competition_accepts_uploads_and_has_not_started_voting(): void {
		$competition = $this->row( $this->create_competition() );

		$this->assertSame( Competition_Workflow::PHASE_ACCEPTING_UPLOADS, $this->workflow->phase( $competition ) );
		$this->assertTrue( $this->workflow->is_accepting_uploads( $competition ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertFalse( $this->workflow->is_accepting_votes( $competition, 'colour' ) );
	}

	public function test_any_voting_started_once_one_category_is_past_previewed(): void {
		$id = $this->ready_to_open( 'mono' );

		$this->assertFalse( $this->workflow->has_any_voting_started( $this->row( $id ) ) );

		$this->workflow->open_voting( $id, 'mono' );

		$this->assertTrue( $this->workflow->has_any_voting_started( $this->row( $id ) ) );
	}

	public function test_closing_uploads_is_saved(): void {
		$id = $this->create_competition();

		$this->assertTrue( $this->workflow->close_uploads( $id ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::PHASE_UPLOADS_CLOSED, $this->workflow->phase( $competition ) );
		$this->assertFalse( $this->workflow->is_accepting_uploads( $competition ) );
		$this->assertTrue( $this->workflow->uploads_closed( $competition ) );
	}

	public function test_advancing_from_not_started_marks_the_category_previewed(): void {
		$id = $this->create_competition();

		$this->assertTrue( $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::STAGE_PREVIEWED, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'mono' ) );
	}

	public function test_advance_refuses_to_skip_opening_voting(): void {
		$id = $this->create_competition();
		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$result = $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->assertWPError( $result );
		$this->assertSame( 'wrong_stage', $result->get_error_code() );
		$this->assertSame( Competition_Workflow::STAGE_PREVIEWED, $this->workflow->stage( $this->row( $id ), 'colour' ) );
	}

	public function test_advance_twice_from_a_stale_page_is_refused(): void {
		$id = $this->create_competition();
		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$result = $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertSame( 'wrong_stage', $result->get_error_code() );
	}

	public function test_advance_refuses_a_category_the_competition_does_not_have(): void {
		$id = $this->create_competition();

		$result = $this->workflow->advance( $id, 'landscape', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertSame( 'unknown_category', $result->get_error_code() );
	}

	public function test_opening_voting_on_a_previewed_category_accepts_votes(): void {
		$id = $this->ready_to_open( 'colour' );

		$this->assertTrue( $this->workflow->open_voting( $id, 'colour' ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::STAGE_VOTING, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertTrue( $this->workflow->is_accepting_votes( $competition, 'colour' ) );
		$this->assertFalse( $this->workflow->is_accepting_votes( $competition, 'mono' ) );
	}

	public function test_opening_voting_while_uploads_are_open_is_refused(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertSame( 'uploads_open', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_opening_voting_on_a_category_without_images_is_refused(): void {
		$id = $this->create_competition();
		$this->workflow->close_uploads( $id );
		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertSame( 'no_images', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_opening_voting_after_the_close_date_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->set_dates( $id, '-2 days', '-1 hour' );

		$this->assertSame( 'competition_closed', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_opening_voting_on_an_archived_competition_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->competitions->archive( $id );

		$this->assertSame( 'competition_closed', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_opening_voting_while_another_category_is_voting_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->advance( $id, 'mono', Competition_Workflow::STAGE_PREVIEWED );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertSame( 'another_category_voting', $this->workflow->open_voting( $id, 'mono' )->get_error_code() );
	}

	public function test_opening_voting_while_another_competition_is_voting_is_refused(): void {
		$other = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $other, 'colour' );

		// Competitions saved before only one could be open may still overlap.
		$id = $this->ready_to_open(
			'colour',
			array(
				'open_date'  => utc_time( 10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 11 * DAY_IN_SECONDS ),
			)
		);
		$this->set_dates( $id, '-1 day', '+1 day' );

		$this->assertSame( 'another_category_voting', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_voting_one_category_at_a_time_opens_only_after_the_preview(): void {
		$id = $this->ready_to_open( 'colour' );

		$this->assertSame( 'wrong_stage', $this->workflow->open_voting( $id, 'mono' )->get_error_code() );
	}

	/**
	 * Judges go through the images at their own pace, so there's nothing to
	 * preview to the room first. The slideshow during voting isn't skipped.
	 */
	public function test_a_judged_competition_opens_voting_without_a_preview(): void {
		$id = $this->create_competition( array( 'settings' => array( 'voting' => array( 'auth_mode' => 'judges' ) ) ) );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		$this->workflow->close_uploads( $id );

		$this->assertTrue( $this->workflow->open_voting( $id, 'colour' ) );
		$this->assertTrue( $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_SLIDESHOW_SHOWN ) );
		$this->assertSame( array( 'colour' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_playing_the_preview_in_a_judged_competition_doesnt_move_the_category_on(): void {
		$id = $this->create_competition( array( 'settings' => array( 'voting' => array( 'auth_mode' => 'judges' ) ) ) );

		$this->assertSame( 'wrong_stage', $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED )->get_error_code() );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $this->row( $id ), 'colour' ) );
	}

	/**
	 * Members vote from home over several days, so there's no slideshow to
	 * preview the categories with first.
	 */
	public function test_a_competition_taking_several_categories_opens_voting_without_a_preview(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );

		$this->assertTrue( $this->workflow->open_voting( $id, 'mono' ) );
		$this->assertSame( array( 'mono' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_a_competition_taking_several_categories_cant_be_moved_to_a_slideshow_stage_it_skips(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertSame( 'wrong_stage', $this->workflow->advance( $id, 'mono', Competition_Workflow::STAGE_PREVIEWED )->get_error_code() );
		$this->assertSame( 'wrong_stage', $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_SLIDESHOW_SHOWN )->get_error_code() );
	}

	public function test_a_competition_taking_several_categories_opens_a_second_while_the_first_takes_votes(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->open_voting( $id, 'mono' ) );
		$this->assertSame( array( 'colour', 'mono' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_a_competition_taking_several_categories_cant_open_one_while_another_competition_is_voting(): void {
		$other = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $other, 'colour' );

		$id = $this->ready_to_open(
			'colour',
			array_merge(
				$this->taking_several(),
				array(
					'open_date'  => utc_time( 10 * DAY_IN_SECONDS ),
					'close_date' => utc_time( 11 * DAY_IN_SECONDS ),
				)
			)
		);
		$this->set_dates( $id, '-1 day', '+1 day' );

		$this->assertSame( 'another_category_voting', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_the_competition_taking_votes_is_found_with_every_open_category(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_all_voting( $id );

		$this->assertSame( $id, (int) $this->workflow->competition_accepting_votes()->id );
	}

	public function test_opening_voting_in_all_categories_leaves_one_already_taking_votes_open(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->open_all_voting( $id ) );
		$this->assertSame( array( 'colour', 'mono' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_opening_voting_in_all_categories_leaves_a_finished_category_closed(): void {
		$id = $this->ready_to_open( 'mono', $this->taking_several() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_DONE );

		$this->assertTrue( $this->workflow->open_all_voting( $id ) );
		$this->assertSame( array( 'mono' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
		$this->assertSame( Competition_Workflow::STAGE_DONE, $this->workflow->stage( $this->row( $id ), 'colour' ) );
	}

	public function test_opening_voting_in_all_categories_skips_a_category_with_no_entries(): void {
		$id = $this->create_competition( $this->taking_several() );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		$this->workflow->close_uploads( $id );

		$this->assertTrue( $this->workflow->open_all_voting( $id ) );
		$this->assertSame( array( 'colour' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_opening_voting_in_all_categories_is_refused_when_none_is_left_to_open(): void {
		$id = $this->create_competition( $this->taking_several() );
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Entry_Fixtures::insert_entry( $id, 'mono', 2, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_DONE );
		Workflow_Fixtures::set_stage( $id, 'mono', Competition_Workflow::STAGE_DONE );

		$this->assertSame( 'nothing_to_open', $this->workflow->open_all_voting( $id )->get_error_code() );
	}

	public function test_opening_voting_in_all_categories_opens_every_one(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );

		$this->assertTrue( $this->workflow->open_all_voting( $id ) );
		$this->assertSame( array( 'colour', 'mono' ), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_opening_voting_in_all_categories_is_refused_one_category_at_a_time(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->advance( $id, 'mono', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertSame( 'one_category_at_a_time', $this->workflow->open_all_voting( $id )->get_error_code() );
		$this->assertSame( array(), $this->workflow->categories_accepting_votes( $this->row( $id ) ) );
	}

	public function test_closing_voting_in_all_categories_moves_each_to_critique(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_all_voting( $id );

		$this->assertTrue( $this->workflow->close_all_voting( $id ) );

		$competition = $this->row( $id );
		$this->assertSame( array(), $this->workflow->categories_accepting_votes( $competition ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $this->workflow->stage( $competition, 'mono' ) );
	}

	/**
	 * Members voting from home can run past the close date: the admin must
	 * still be able to close voting and finish the competition.
	 */
	public function test_closing_voting_in_all_categories_works_after_the_close_date(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		$this->workflow->open_all_voting( $id );
		$this->set_dates( $id, '-2 days', '-1 hour' );

		$this->assertTrue( $this->workflow->close_all_voting( $id ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $this->workflow->stage( $this->row( $id ), 'mono' ) );
	}

	public function test_closing_voting_in_all_categories_is_refused_when_none_is_taking_votes(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );

		$this->assertSame( 'nothing_to_close', $this->workflow->close_all_voting( $id )->get_error_code() );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $this->row( $id ), 'mono' ) );
	}

	public function test_a_closed_competition_still_voting_does_not_block_another(): void {
		$other = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $other, 'colour' );
		$this->set_dates( $other, '-2 days', '-1 hour' );

		$id = $this->ready_to_open( 'colour' );

		$this->assertTrue( $this->workflow->open_voting( $id, 'colour' ) );
	}

	public function test_a_category_runs_through_competition_night(): void {
		$id = $this->ready_to_open( 'colour' );

		$this->assertTrue( $this->workflow->open_voting( $id, 'colour' ) );
		$this->assertTrue( $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_SLIDESHOW_SHOWN ) );
		$this->assertTrue( $this->workflow->is_accepting_votes( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->close_voting( $id, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $this->workflow->stage( $this->row( $id ), 'colour' ) );
		$this->assertFalse( $this->workflow->is_accepting_votes( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_DONE ) );

		$this->assertSame( Competition_Workflow::STAGE_DONE, $this->workflow->stage( $this->row( $id ), 'colour' ) );
	}

	public function test_closing_voting_that_is_not_open_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );

		$this->assertSame( 'wrong_stage', $this->workflow->close_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_voting_can_be_closed_and_finished_after_the_close_date(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );
		$this->set_dates( $id, '-2 days', '-1 hour' );

		$this->assertFalse( $this->workflow->is_accepting_votes( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->close_voting( $id, 'colour' ) );
		$this->assertTrue( $this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_DONE ) );
	}

	public function test_reopening_uploads_accepts_uploads_again(): void {
		$id = $this->create_competition();
		$this->workflow->close_uploads( $id );

		$this->assertTrue( $this->workflow->reopen_uploads( $id ) );
		$this->assertTrue( $this->workflow->is_accepting_uploads( $this->row( $id ) ) );
	}

	public function test_reopening_uploads_while_voting_is_open_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertSame( 'voting_open', $this->workflow->reopen_uploads( $id )->get_error_code() );
	}

	public function test_reopening_uploads_once_votes_are_cast_is_refused(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array( 9 ) );
		$this->workflow->close_uploads( $id );

		$this->assertSame( 'votes_exist', $this->workflow->reopen_uploads( $id )->get_error_code() );
		$this->assertTrue( $this->workflow->uploads_closed( $this->row( $id ) ) );
	}

	public function test_reopening_uploads_once_a_category_has_started_voting_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );
		$this->workflow->close_voting( $id, 'colour' );

		$result = $this->workflow->reopen_uploads( $id );

		$this->assertSame( 'voting_started', $result->get_error_code() );
		$this->assertStringContainsString( 'Colour', $result->get_error_message() );
		$this->assertStringNotContainsString( 'Mono', $result->get_error_message() );
		$this->assertTrue( $this->workflow->uploads_closed( $this->row( $id ) ) );
	}

	public function test_reopening_uploads_names_every_category_whose_voting_has_started(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );
		$this->workflow->close_voting( $id, 'colour' );
		$this->workflow->advance( $id, 'mono', Competition_Workflow::STAGE_PREVIEWED );
		$this->workflow->open_voting( $id, 'mono' );
		$this->workflow->close_voting( $id, 'mono' );

		$result = $this->workflow->reopen_uploads( $id );

		$this->assertSame( 'voting_started', $result->get_error_code() );
		$this->assertStringContainsString( 'Colour', $result->get_error_message() );
		$this->assertStringContainsString( 'Mono', $result->get_error_message() );
	}

	public function test_reopening_uploads_with_a_category_only_previewed_is_allowed(): void {
		$id = $this->ready_to_open( 'colour' );

		$this->assertTrue( $this->workflow->reopen_uploads( $id ) );
		$this->assertTrue( $this->workflow->is_accepting_uploads( $this->row( $id ) ) );
	}

	public function test_reopening_uploads_is_allowed_once_the_started_category_is_reset(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );
		$this->workflow->close_voting( $id, 'colour' );

		$this->workflow->reset_category( $id, 'colour', false );

		$this->assertTrue( $this->workflow->reopen_uploads( $id ) );
	}

	public function test_reopening_uploads_with_votes_and_a_started_category_names_the_category(): void {
		$id = $this->ready_to_open( 'colour' );
		Entry_Fixtures::insert_entry( $id, 'colour', 3, array( 9 ) );
		$this->workflow->open_voting( $id, 'colour' );
		$this->workflow->close_voting( $id, 'colour' );

		$result = $this->workflow->reopen_uploads( $id );

		$this->assertSame( 'voting_started', $result->get_error_code() );
		$this->assertStringContainsString( 'Colour', $result->get_error_message() );
	}

	public function test_reopening_uploads_while_results_are_published_is_refused(): void {
		$id = $this->create_competition();
		Workflow_Fixtures::publish_results( $id );

		$this->assertSame( 'results_published', $this->workflow->reopen_uploads( $id )->get_error_code() );
	}

	public function test_a_stage_that_is_not_a_known_stage_is_ignored(): void {
		$id = $this->create_competition();
		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => 'judging' ) ) );

		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $this->row( $id ), 'colour' ) );
	}

	public function test_publishing_results_is_saved_and_can_be_undone(): void {
		$id = $this->create_competition();
		$this->workflow->close_uploads( $id );

		$this->assertTrue( $this->workflow->publish_results( $id ) );
		$this->assertSame( Competition_Workflow::PHASE_RESULTS_PUBLISHED, $this->workflow->phase( $this->row( $id ) ) );
		$this->assertTrue( $this->workflow->results_published( $this->row( $id ) ) );

		$this->assertTrue( $this->workflow->unpublish_results( $id ) );
		$this->assertFalse( $this->workflow->results_published( $this->row( $id ) ) );
	}

	public function test_hiding_results_once_the_competition_has_closed_is_refused(): void {
		$id = $this->create_competition();
		Workflow_Fixtures::publish_results( $id );
		$this->assertTrue( $this->workflow->close_competition( $id ) );

		$result = $this->workflow->unpublish_results( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'competition_closed', $result->get_error_code() );
		$this->assertStringContainsString( 'move the close date into the future', $result->get_error_message() );
		$this->assertTrue( $this->workflow->results_published( $this->row( $id ) ) );
	}

	public function test_publishing_results_while_uploads_are_open_is_refused(): void {
		$id = $this->create_competition();

		$this->assertSame( 'uploads_open', $this->workflow->publish_results( $id )->get_error_code() );
	}

	public function test_publishing_results_while_voting_is_open_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertSame( 'voting_open', $this->workflow->publish_results( $id )->get_error_code() );
	}

	public function test_opening_voting_while_results_are_published_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->publish_results( $id );

		$this->assertSame( 'results_published', $this->workflow->open_voting( $id, 'colour' )->get_error_code() );
	}

	public function test_resetting_a_category_keeps_its_votes_by_default(): void {
		$id = $this->ready_to_open( 'colour' );
		Entry_Fixtures::insert_entry( $id, 'colour', 3, array( 9, 8 ) );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->reset_category( $id, 'colour', false ) );

		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $this->row( $id ), 'colour' ) );
		$this->assertNull( $this->workflow->competition_accepting_votes() );
		$this->assertCount( 2, ( new Votes_Repository() )->find_by_competition( $id, 'colour' ) );
	}

	public function test_resetting_a_category_can_clear_its_votes_and_voting_tokens(): void {
		$id = $this->ready_to_open( 'colour' );
		Entry_Fixtures::insert_entry( $id, 'colour', 3, array( 9 ) );
		Entry_Fixtures::insert_entry( $id, 'mono', 4, array( 7 ) );
		$voter  = Member_Fixtures::insert_with_grade( 'Voter', 'voter@example.com', 'advanced' );
		$tokens = new Voting_Token_Repository();
		$tokens->renew( $voter, $id, 'colour', hash( 'sha256', 'colour-token' ), utc_time( DAY_IN_SECONDS ) );
		$tokens->renew( $voter, $id, 'mono', hash( 'sha256', 'mono-token' ), utc_time( DAY_IN_SECONDS ) );

		$this->assertTrue( $this->workflow->reset_category( $id, 'colour', true ) );

		$votes = new Votes_Repository();
		$this->assertSame( array(), $votes->find_by_competition( $id, 'colour' ) );
		$this->assertCount( 1, $votes->find_by_competition( $id, 'mono' ) );
		$this->assertNull( $tokens->find_valid_token( hash( 'sha256', 'colour-token' ) ) );
		$this->assertNotNull( $tokens->find_valid_token( hash( 'sha256', 'mono-token' ) ) );
	}

	public function test_a_competition_with_every_category_at_step_1_has_nothing_to_reset(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		$this->workflow->close_uploads( $id );

		$this->assertFalse( $this->workflow->has_voting_to_reset( $this->row( $id ) ) );
	}

	public function test_a_competition_taking_votes_has_voting_to_reset(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->has_voting_to_reset( $this->row( $id ) ) );
	}

	public function test_a_previewed_category_has_voting_to_reset(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );

		$this->assertTrue( $this->workflow->has_voting_to_reset( $this->row( $id ) ) );
	}

	public function test_votes_kept_by_a_reset_still_leave_voting_to_reset(): void {
		$id = $this->ready_to_open( 'colour' );
		Entry_Fixtures::insert_entry( $id, 'colour', 3, array( 9 ) );
		$this->workflow->open_voting( $id, 'colour' );
		$this->workflow->reset_competition( $id, false );

		$this->assertTrue( $this->workflow->has_voting_to_reset( $this->row( $id ) ) );
	}

	public function test_resetting_the_competition_starts_voting_over(): void {
		$id = $this->ready_to_open( 'colour' );
		Entry_Fixtures::insert_entry( $id, 'mono', 4, array( 7 ) );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->reset_competition( $id ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'mono' ) );
		$this->assertSame( array(), ( new Votes_Repository() )->find_by_competition( $id ) );
		$this->assertTrue( $this->workflow->uploads_closed( $competition ), 'A reset leaves uploads closed.' );
	}

	public function test_resetting_the_competition_can_keep_its_votes(): void {
		$id = $this->ready_to_open( 'colour', $this->taking_several() );
		Entry_Fixtures::insert_entry( $id, 'mono', 4, array( 7 ) );
		$this->workflow->open_all_voting( $id );

		$this->assertTrue( $this->workflow->reset_competition( $id, false ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'colour' ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $competition, 'mono' ) );
		$this->assertCount( 1, ( new Votes_Repository() )->find_by_competition( $id ) );
	}

	public function test_closing_the_competition_ends_it_now_and_closes_voting(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$this->assertTrue( $this->workflow->close_competition( $id ) );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::PHASE_CLOSED, $this->workflow->phase( $competition ) );
		$this->assertLessThanOrEqual( utc_time(), $competition->close_date );
		$this->assertSame( Competition_Workflow::STAGE_CRITIQUE, $this->workflow->stage( $competition, 'colour' ) );
	}

	public function test_closing_a_closed_competition_again_is_refused(): void {
		$id = $this->create_competition();
		$this->set_dates( $id, '-2 days', '-1 day' );
		$close_date = $this->row( $id )->close_date;

		$this->assertSame( 'competition_already_closed', $this->workflow->close_competition( $id )->get_error_code() );
		$this->assertSame( $close_date, $this->row( $id )->close_date, 'A replayed link must not move the close date.' );
	}

	public function test_a_competition_not_yet_open_is_scheduled(): void {
		$competition = $this->row(
			$this->create_competition(
				array(
					'open_date'  => utc_time( DAY_IN_SECONDS ),
					'close_date' => utc_time( 2 * DAY_IN_SECONDS ),
				)
			)
		);

		$this->assertSame( Competition_Workflow::PHASE_SCHEDULED, $this->workflow->phase( $competition ) );
		$this->assertFalse( $this->workflow->is_open( $competition ) );
		$this->assertFalse( $this->workflow->is_accepting_uploads( $competition ) );
	}

	/**
	 * A competition is open while open_date <= now < close_date, so it is
	 * already closed at the moment its close date arrives.
	 */
	public function test_a_competition_is_closed_from_its_close_date(): void {
		$id = $this->create_competition();
		$this->set_dates( $id, '-1 day', 'now' );

		$competition = $this->row( $id );
		$this->assertSame( Competition_Workflow::PHASE_CLOSED, $this->workflow->phase( $competition ) );
		$this->assertFalse( $this->workflow->is_accepting_uploads( $competition ) );
	}

	public function test_an_archived_competition_is_archived_whatever_its_dates(): void {
		$id = $this->create_competition();
		$this->workflow->close_uploads( $id );
		$this->workflow->publish_results( $id );
		$this->competitions->archive( $id );

		$this->assertSame( Competition_Workflow::PHASE_ARCHIVED, $this->workflow->phase( $this->row( $id ) ) );
	}

	/**
	 * Competitions open, closed and archived, with when each became Closed
	 * or Archived.
	 *
	 * @return array<string, array{int|null, int|null, string|null}>
	 */
	public function closing_times(): array {
		return array(
			'open'                           => array( DAY_IN_SECONDS, null, null ),
			'closed'                         => array( -HOUR_IN_SECONDS, null, 'close' ),
			'archived before its close date' => array( DAY_IN_SECONDS, -HOUR_IN_SECONDS, 'archive' ),
			'archived after it closed'       => array( -2 * HOUR_IN_SECONDS, -HOUR_IN_SECONDS, 'close' ),
			'archived without a close date'  => array( null, -HOUR_IN_SECONDS, 'archive' ),
		);
	}

	/**
	 * A competition became Closed or Archived at the earlier of its passed
	 * close date and its archive time.
	 *
	 * @dataProvider closing_times
	 *
	 * @param int|null    $close    Close date, in seconds from now.
	 * @param int|null    $archive  Archive time, in seconds from now.
	 * @param string|null $expected Which time closed_at() gives, or null.
	 */
	public function test_closed_at_is_when_it_became_closed_or_archived( ?int $close, ?int $archive, ?string $expected ): void {
		$now         = time();
		$competition = (object) array(
			'open_date'  => gmdate( 'Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS ),
			'close_date' => null === $close ? null : gmdate( 'Y-m-d H:i:s', $now + $close ),
			'deleted_at' => null === $archive ? null : gmdate( 'Y-m-d H:i:s', $now + $archive ),
			'settings'   => '',
		);
		$times       = array(
			'close'   => $competition->close_date,
			'archive' => $competition->deleted_at,
		);

		$this->assertSame( null === $expected ? null : $times[ $expected ], $this->workflow->closed_at( $competition ) );
	}

	public function test_a_competition_without_dates_is_open(): void {
		$competition = $this->row(
			$this->create_competition(
				array(
					'open_date'  => null,
					'close_date' => null,
				)
			)
		);

		$this->assertTrue( $this->workflow->is_open( $competition ) );
	}

	/**
	 * find_current_active() selects in SQL with the same rule is_open()
	 * applies in PHP. This pins them together.
	 */
	public function test_the_current_competition_is_the_one_the_workflow_calls_open(): void {
		$cases = array(
			'scheduled' => array( '+1 day', '+2 days' ),
			'closed'    => array( '-2 days', '-1 day' ),
			'closing'   => array( '-1 day', 'now' ),
			'archived'  => array( '-1 day', '+1 day' ),
			'open'      => array( '-1 day', '+1 day' ),
		);

		foreach ( $cases as $name => $dates ) {
			$id = $this->create_competition(
				array(
					'open_date'  => utc_time( 100 * DAY_IN_SECONDS ),
					'close_date' => utc_time( 101 * DAY_IN_SECONDS ),
				)
			);
			$this->set_dates( $id, $dates[0], $dates[1] );

			if ( 'archived' === $name ) {
				$this->competitions->archive( $id );
			}

			$current = $this->competitions->find_current_active();
			$this->assertSame(
				$this->workflow->is_open( $this->row( $id ) ),
				null !== $current && (int) $current->id === $id,
				$name
			);

			// Leave the next case alone in the window.
			$this->set_dates( $id, '-10 days', '-9 days' );
		}
	}

	/**
	 * Results night when next month's competition was created early: the
	 * results pages keep showing the competition whose results are out.
	 */
	public function test_results_pages_show_the_latest_competition_with_results_published(): void {
		$published = $this->create_competition(
			array(
				'open_date'  => utc_time( -30 * DAY_IN_SECONDS ),
				'close_date' => utc_time( DAY_IN_SECONDS ),
			)
		);
		Workflow_Fixtures::publish_results( $published );
		$this->create_competition(
			array(
				'open_date'  => utc_time( DAY_IN_SECONDS ),
				'close_date' => utc_time( 31 * DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $published, (int) $this->workflow->find_for_results()->id );
	}

	public function test_results_pages_pick_the_latest_opened_of_several_published(): void {
		$august = $this->create_competition(
			array(
				'open_date'  => '2020-08-01 00:00:00',
				'close_date' => '2020-09-01 00:00:00',
			)
		);
		$july   = $this->create_competition(
			array(
				'open_date'  => '2020-07-01 00:00:00',
				'close_date' => '2020-08-01 00:00:00',
			)
		);
		Workflow_Fixtures::publish_results( $august );
		Workflow_Fixtures::publish_results( $july );

		$this->assertSame( $august, (int) $this->workflow->find_for_results()->id );
	}

	public function test_results_pages_fall_back_to_the_current_competition(): void {
		$this->create_competition(
			array(
				'open_date'  => utc_time( 10 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 40 * DAY_IN_SECONDS ),
			)
		);
		$current = $this->create_competition(
			array(
				'open_date'  => utc_time( -5 * DAY_IN_SECONDS ),
				'close_date' => utc_time( 5 * DAY_IN_SECONDS ),
			)
		);

		$this->assertSame( $current, (int) $this->workflow->find_for_results()->id );
	}

	public function test_results_pages_fall_back_to_the_latest_opened_ignoring_archived(): void {
		$august = $this->create_competition(
			array(
				'open_date'  => '2020-08-01 00:00:00',
				'close_date' => '2020-09-01 00:00:00',
			)
		);
		$this->create_competition(
			array(
				'open_date'  => '2020-07-01 00:00:00',
				'close_date' => '2020-08-01 00:00:00',
			)
		);
		$archived = $this->create_competition(
			array(
				'open_date'  => '2020-10-01 00:00:00',
				'close_date' => '2020-11-01 00:00:00',
			)
		);
		Workflow_Fixtures::publish_results( $archived );
		$this->competitions->archive( $archived );

		$this->assertSame( $august, (int) $this->workflow->find_for_results()->id );
	}

	/**
	 * A competition saved without an open date opened when it was created,
	 * so it ranks by its creation time rather than below every dated one.
	 */
	public function test_results_pages_rank_a_missing_open_date_by_creation(): void {
		$august = $this->create_competition(
			array(
				'open_date'  => '2020-08-01 00:00:00',
				'close_date' => '2020-09-01 00:00:00',
			)
		);
		Workflow_Fixtures::publish_results( $august );
		$undated = $this->create_competition(
			array(
				'open_date'  => null,
				'close_date' => utc_time( DAY_IN_SECONDS ),
			)
		);
		Workflow_Fixtures::publish_results( $undated );

		$this->assertSame( $undated, (int) $this->workflow->find_for_results()->id );
	}

	public function test_results_pages_have_nothing_to_show_without_competitions(): void {
		$this->assertNull( $this->workflow->find_for_results() );
	}

	public function test_a_removed_category_loses_its_stage(): void {
		$id = $this->ready_to_open( 'mono' );
		$this->workflow->open_voting( $id, 'mono' );
		$colour_only = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			),
		);
		$both        = json_decode( $this->row( $id )->settings, true );

		$this->competitions->update( $id, array( 'settings' => $colour_only ) );
		$this->assertNull( $this->workflow->competition_accepting_votes(), 'A removed category is ignored.' );

		$this->workflow->advance( $id, 'colour', Competition_Workflow::STAGE_PREVIEWED );
		$this->competitions->update( $id, array( 'settings' => $both ) );
		$this->assertSame( Competition_Workflow::STAGE_NOT_STARTED, $this->workflow->stage( $this->row( $id ), 'mono' ), 'Its stage was dropped on the next write.' );
	}

	/**
	 * Set a competition's dates directly, skipping the overlap check.
	 *
	 * @param int         $id    Competition ID.
	 * @param string|null $open  Open date relative to now, e.g. '-1 day'.
	 * @param string|null $close Close date relative to now.
	 */
	private function set_dates( int $id, ?string $open, ?string $close ): void {
		global $wpdb;

		$wpdb->update(
			$this->competitions->table(),
			array(
				'open_date'  => $open ? gmdate( 'Y-m-d H:i:s', strtotime( $open ) ) : null,
				'close_date' => $close ? gmdate( 'Y-m-d H:i:s', strtotime( $close ) ) : null,
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Row data for a competition whose categories can take votes at once.
	 *
	 * @return array<string, mixed>
	 */
	private function taking_several(): array {
		return array(
			'settings' => array(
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
				'voting'     => array( 'several_categories' => true ),
			),
		);
	}

	/**
	 * A competition with uploads closed, an entry in each category, and the
	 * given category previewed, so voting can open on it.
	 *
	 * @param string               $category_slug Category to preview.
	 * @param array<string, mixed> $data          Overrides for the competition row.
	 * @return int Competition ID.
	 */
	private function ready_to_open( string $category_slug, array $data = array() ): int {
		$id = $this->create_competition( $data );

		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Entry_Fixtures::insert_entry( $id, 'mono', 2, array() );
		$this->workflow->close_uploads( $id );
		Workflow_Fixtures::set_stage( $id, $category_slug, Competition_Workflow::STAGE_PREVIEWED );

		return $id;
	}
	public function test_a_categorys_voting_links_are_sent_once_until_it_is_reset(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->assertNull( $this->workflow->voting_links_sent_at( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->record_voting_links_sent( $id, array( 'colour' ) ) );
		$this->assertNotNull( $this->workflow->voting_links_sent_at( $this->row( $id ), 'colour' ) );
		$this->assertWPError( $this->workflow->record_voting_links_sent( $id, array( 'colour' ) ) );

		$this->workflow->reset_category( $id, 'colour', false );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		$this->assertNull( $this->workflow->voting_links_sent_at( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->record_voting_links_sent( $id, array( 'colour' ) ) );
	}

	public function test_resetting_the_competition_lets_every_categorys_links_be_sent_again(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_entry( $id, 'colour', 1, array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->workflow->record_voting_links_sent( $id, array( 'colour' ) );

		$this->workflow->reset_competition( $id );

		$this->assertNull( $this->workflow->voting_links_sent_at( $this->row( $id ), 'colour' ) );
	}

	public function test_voting_links_are_sent_only_for_a_category_taking_votes(): void {
		$id = $this->create_competition();

		$this->assertWPError( $this->workflow->record_voting_links_sent( $id, array( 'colour' ) ) );
	}

	public function test_finalising_entries_keeps_the_order_the_ballot_showed(): void {
		$id     = $this->with_entries( 'colour', 5 );
		$images = new Images_Repository();
		$ballot = array_map( 'intval', array_column( $images->shuffle_deterministic( $images->find_entered( $id, 'colour' ), $id, 'colour' ), 'id' ) );

		$this->assertTrue( $this->workflow->finalise_entries( $id ) );

		$run = $this->workflow->in_run( $this->row( $id ), 'colour' );
		$this->assertTrue( $this->workflow->is_finalised( $this->row( $id ) ) );
		$this->assertSame( $ballot, array_map( 'intval', array_column( $run, 'id' ) ) );
		$this->assertSame( array( 1, 2, 3, 4, 5 ), array_column( $run, 'run_position' ) );
	}

	public function test_an_entry_disqualified_after_finalising_leaves_a_gap(): void {
		$id = $this->with_entries( 'colour', 4 );
		$this->workflow->finalise_entries( $id );
		$third = $this->workflow->in_run( $this->row( $id ), 'colour' )[2];

		( new Images_Repository() )->update_entry_status( (int) $third->id, 'disqualified' );

		$run = $this->workflow->in_run( $this->row( $id ), 'colour' );
		$this->assertSame( array( 1, 2, 4 ), array_column( $run, 'run_position' ) );
		$this->assertSame( 4, $this->workflow->run_length( $this->row( $id ), 'colour', $run ) );
	}

	public function test_finalising_entries_while_uploads_are_open_is_refused(): void {
		$id = $this->create_competition();

		$result = $this->workflow->finalise_entries( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'uploads_open', $result->get_error_code() );
		$this->assertFalse( $this->workflow->is_finalised( $this->row( $id ) ) );
	}

	public function test_finalising_entries_once_voting_has_started_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$result = $this->workflow->finalise_entries( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'voting_started', $result->get_error_code() );
	}

	public function test_undoing_finalising_brings_back_the_live_run(): void {
		$id = $this->with_entries( 'colour', 2 );
		$this->workflow->finalise_entries( $id );
		$late = Entry_Fixtures::insert_entry( $id, 'colour', 9, array() );

		$this->assertTrue( $this->workflow->undo_finalise( $id ) );

		$this->assertFalse( $this->workflow->is_finalised( $this->row( $id ) ) );
		$this->assertContains( $late, array_map( 'intval', array_column( $this->workflow->in_run( $this->row( $id ), 'colour' ), 'id' ) ) );
	}

	public function test_undoing_finalising_once_voting_has_started_is_refused(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->finalise_entries( $id );
		$this->workflow->open_voting( $id, 'colour' );

		$result = $this->workflow->undo_finalise( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'voting_started', $result->get_error_code() );
		$this->assertTrue( $this->workflow->is_finalised( $this->row( $id ) ) );
	}

	public function test_reopening_uploads_while_entries_are_finalised_is_refused(): void {
		$id = $this->with_entries( 'colour', 1 );
		$this->workflow->finalise_entries( $id );

		$result = $this->workflow->reopen_uploads( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'finalised', $result->get_error_code() );
	}

	public function test_resetting_the_competition_keeps_its_finalised_run(): void {
		$id = $this->ready_to_open( 'colour' );
		$this->workflow->finalise_entries( $id );
		$before = $this->workflow->in_run( $this->row( $id ), 'colour' );
		$this->workflow->open_voting( $id, 'colour' );

		$this->workflow->reset_competition( $id );

		$this->assertTrue( $this->workflow->is_finalised( $this->row( $id ) ) );
		$this->assertEquals( $before, $this->workflow->in_run( $this->row( $id ), 'colour' ) );
	}

	public function test_an_entry_added_to_a_finalised_run_goes_last(): void {
		$id     = $this->with_entries( 'colour', 3 );
		$images = new Images_Repository();
		$this->workflow->finalise_entries( $id );
		$first = (int) $this->workflow->in_run( $this->row( $id ), 'colour' )[0]->id;
		$last  = (int) $this->workflow->in_run( $this->row( $id ), 'colour' )[2]->id;
		$images->update_entry_status( $last, 'disqualified' );
		$sub = Entry_Fixtures::insert_entry( $id, 'colour', 8, array() );

		$this->assertTrue( $this->workflow->add_to_run( $id, 'colour', $sub ) );
		$this->assertTrue( $this->workflow->add_to_run( $id, 'colour', $first ) );

		$run = $this->workflow->in_run( $this->row( $id ), 'colour' );
		$this->assertSame( array( 1, 2, 4 ), array_column( $run, 'run_position' ) );
		$this->assertSame( $sub, (int) end( $run )->id );
	}

	public function test_unpaid_entrants_are_left_out_of_the_run_when_the_competition_says_so(): void {
		$id = $this->with_unpaid_entrant( true );

		$run = $this->workflow->in_run( $this->row( $id ), 'colour' );

		$this->assertEqualsCanonicalizing( array( 1, 2 ), array_map( 'intval', array_column( $run, 'member_id' ) ) );
		$this->assertSame( array( 1, 2 ), array_column( $run, 'run_position' ) );
	}

	public function test_an_unpaid_entrant_left_out_at_finalising_stays_out_after_paying_until_finalising_is_undone(): void {
		$id = $this->with_unpaid_entrant( true );
		$this->workflow->finalise_entries( $id );

		( new Entrants_Repository() )->set_paid( $id, 3, true );

		$this->assertSame( array( 1, 2 ), array_map( 'intval', array_column( $this->workflow->judged_entries( $this->row( $id ), 'colour' ), 'member_id' ) ) );

		$this->workflow->undo_finalise( $id );

		$this->assertSame( array( 1, 2, 3 ), array_map( 'intval', array_column( $this->workflow->judged_entries( $this->row( $id ), 'colour' ), 'member_id' ) ) );
	}

	public function test_a_competition_with_no_leave_out_setting_stored_keeps_unpaid_entrants_in(): void {
		$id = $this->with_unpaid_entrant( null );

		$this->assertCount( 3, $this->workflow->judged_entries( $this->row( $id ), 'colour' ) );
	}

	public function test_voting_cant_start_until_entries_are_finalised_when_unpaid_entrants_are_left_out(): void {
		$id = $this->with_unpaid_entrant( true );

		$result = $this->workflow->can_start_voting( $this->row( $id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'not_finalised', $result->get_error_code() );

		$this->workflow->finalise_entries( $id );

		$this->assertTrue( $this->workflow->can_start_voting( $this->row( $id ) ) );
	}

	public function test_a_competition_that_started_voting_without_leaving_unpaid_entrants_out_finishes_without_it(): void {
		$id = $this->with_unpaid_entrant( false );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );

		// Ticking the setting, or adding a fee to a competition that has it, mid-vote.
		$settings                     = json_decode( $this->row( $id )->settings, true );
		$settings['leave_out_unpaid'] = true;
		$this->competitions->update( $id, array( 'settings' => $settings ) );

		$this->assertCount( 3, $this->workflow->judged_entries( $this->row( $id ), 'colour' ) );
		$this->assertTrue( $this->workflow->can_start_voting( $this->row( $id ) ) );
	}

	/**
	 * A competition with uploads closed, an entry fee, and three entrants
	 * with a Colour entry each, the third unpaid.
	 *
	 * @param bool|null $leave_out Its leave-out-unpaid setting, or null to store none.
	 * @return int Competition ID.
	 */
	private function with_unpaid_entrant( ?bool $leave_out ): int {
		$settings = array(
			'categories' => array(
				array(
					'slug'  => 'colour',
					'label' => 'Colour',
					'quota' => 1,
				),
			),
		);
		if ( null !== $leave_out ) {
			$settings['leave_out_unpaid'] = $leave_out;
		}

		$id = $this->create_competition(
			array(
				'entry_mode' => 'selected',
				'entry_fee'  => '€10',
				'settings'   => $settings,
			)
		);

		$entrants = new Entrants_Repository();
		foreach ( array( 1, 2, 3 ) as $member_id ) {
			$entrants->add( $id, $member_id, Entrants_Repository::SOURCE_ADMIN, 3 !== $member_id );
			Entry_Fixtures::insert_entry( $id, 'colour', $member_id, array() );
		}
		$this->workflow->close_uploads( $id );

		return $id;
	}

	/**
	 * A competition with uploads closed and the given number of entries in one category.
	 *
	 * @param string $category_slug Category slug.
	 * @param int    $count         How many entries.
	 * @return int Competition ID.
	 */
	private function with_entries( string $category_slug, int $count ): int {
		$id = $this->create_competition();

		for ( $member_id = 1; $member_id <= $count; $member_id++ ) {
			Entry_Fixtures::insert_entry( $id, $category_slug, $member_id, array() );
		}
		$this->workflow->close_uploads( $id );

		return $id;
	}

	/**
	 * Stages at which a category still has votes to come.
	 *
	 * @return array<string, array{string}>
	 */
	public static function stages_before_voting_closes(): array {
		return array(
			'not started'     => array( Competition_Workflow::STAGE_NOT_STARTED ),
			'previewed'       => array( Competition_Workflow::STAGE_PREVIEWED ),
			'voting'          => array( Competition_Workflow::STAGE_VOTING ),
			'slideshow shown' => array( Competition_Workflow::STAGE_SLIDESHOW_SHOWN ),
		);
	}

	/**
	 * @dataProvider stages_before_voting_closes
	 *
	 * @param string $stage Mono's stage.
	 */
	public function test_scores_stay_hidden_until_voting_closes_in_every_category( string $stage ): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Jane', 'beginner', array( 9 ) );
		Entry_Fixtures::insert_scored_entry( $id, 'mono', 'John', 'beginner', array( 8 ) );
		$stages = array( 'colour' => Competition_Workflow::STAGE_DONE );

		$this->competitions->save_workflow( $id, array( 'stages' => $stages + array( 'mono' => $stage ) ) );
		$refused = $this->workflow->can_show_scores( $this->row( $id ) );
		$this->competitions->save_workflow( $id, array( 'stages' => $stages + array( 'mono' => Competition_Workflow::STAGE_CRITIQUE ) ) );
		$allowed = $this->workflow->can_show_scores( $this->row( $id ) );

		$this->assertWPError( $refused );
		$this->assertTrue( $allowed );
	}

	public function test_a_category_with_no_entries_does_not_hold_scores_back(): void {
		$id = $this->create_competition();
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Jane', 'beginner', array( 9 ) );
		$this->competitions->save_workflow( $id, array( 'stages' => array( 'colour' => Competition_Workflow::STAGE_DONE ) ) );

		$this->assertTrue( $this->workflow->can_show_scores( $this->row( $id ) ) );
	}

	public function test_upload_emails_count_as_sent_when_they_went_out_as_uploads_opened(): void {
		$id = $this->create_competition();
		$this->assertNull( $this->workflow->upload_emails_sent_at( $this->row( $id ) ) );

		$this->workflow->record_upload_links_sent_on_open( $id );

		$this->assertNotNull( $this->workflow->upload_emails_sent_at( $this->row( $id ) ) );
	}

	/**
	 * Every upload link that goes out is marked as sent: from the Send Upload
	 * Emails link, to one entrant, or with a registration email, and before
	 * this was counted (#432).
	 */
	public function test_upload_emails_count_as_sent_once_any_upload_link_was_emailed(): void {
		$id     = $this->create_competition();
		$member = Member_Fixtures::insert_with_grade( 'Ann Entrant', 'ann@example.com', 'beginner' );
		$this->assertNull( $this->workflow->upload_emails_sent_at( $this->row( $id ) ) );

		( new Upload_Link_Service() )->record_sent( $id, $member );

		$this->assertNotNull( $this->workflow->upload_emails_sent_at( $this->row( $id ) ) );
		// Sending them by hand doesn't stop the automatic send on opening.
		$this->assertNull( $this->workflow->upload_links_sent_on_open_at( $this->row( $id ) ) );
	}
}
