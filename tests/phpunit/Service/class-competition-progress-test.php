<?php
/**
 * Tests for Competition_Progress: which of a competition's steps are done,
 * and which one is next.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Competition_Progress;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Service\Competition_Progress
 */
class Competition_Progress_Test extends WP_UnitTestCase {

	/**
	 * A competition that has just opened, with nothing done yet.
	 *
	 * @param array<string, mixed> $facts Overrides.
	 * @return array<string, mixed>
	 */
	private function facts( array $facts = array() ): array {
		return array_merge(
			array(
				'upload_emails_sent_at' => null,
				'uploads_closed'        => false,
				'finalised'             => false,
				'finalise_required'     => false,
				'voting_started'        => false,
				'categories'            => 2,
				'categories_done'       => 0,
				'results_published'     => false,
			),
			$facts
		);
	}

	public function test_a_new_competition_is_at_upload_emails_with_finalise_still_optional(): void {
		$this->assertSame(
			array(
				'create'        => 'done',
				'upload_emails' => 'current',
				'close_uploads' => 'todo',
				'finalise'      => 'optional',
				'voting'        => 'todo',
				'results'       => 'todo',
				'close'         => 'todo',
			),
			Competition_Progress::states( $this->facts() )
		);
	}

	public function test_upload_emails_are_done_once_sent(): void {
		$states = Competition_Progress::states( $this->facts( array( 'upload_emails_sent_at' => '2026-12-01 09:00:00' ) ) );

		$this->assertSame( 'done', $states['upload_emails'] );
		$this->assertSame( 'close_uploads', Competition_Progress::current( $states ) );
	}

	public function test_upload_emails_count_as_done_once_uploads_are_closed_even_if_never_sent(): void {
		$states = Competition_Progress::states( $this->facts( array( 'uploads_closed' => true ) ) );

		$this->assertSame( 'done', $states['upload_emails'] );
		$this->assertSame( 'done', $states['close_uploads'] );
		$this->assertSame( 'voting', Competition_Progress::current( $states ) );
	}

	public function test_finalise_is_never_the_current_step(): void {
		$states = Competition_Progress::states( $this->facts( array( 'uploads_closed' => true ) ) );

		$this->assertSame( 'optional', $states['finalise'] );
		$this->assertSame( 'current', $states['voting'] );
	}

	public function test_finalise_is_a_required_step_when_the_competition_leaves_unpaid_entrants_out(): void {
		// Voting can't start until entries are finalised then.
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed'    => true,
					'finalise_required' => true,
				)
			)
		);

		$this->assertSame( 'current', $states['finalise'] );
		$this->assertSame( 'todo', $states['voting'] );
	}

	public function test_finalise_is_skipped_once_voting_starts_without_it(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed' => true,
					'voting_started' => true,
				)
			)
		);

		$this->assertSame( 'skipped', $states['finalise'] );
	}

	public function test_finalise_is_done_when_entries_are_finalised(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed' => true,
					'finalised'      => true,
					'voting_started' => true,
				)
			)
		);

		$this->assertSame( 'done', $states['finalise'] );
	}

	public function test_voting_is_done_when_every_category_with_entries_is_done(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed'  => true,
					'voting_started'  => true,
					'categories'      => 2,
					'categories_done' => 2,
				)
			)
		);

		$this->assertSame( 'done', $states['voting'] );
		$this->assertSame( 'results', Competition_Progress::current( $states ) );
	}

	public function test_voting_is_not_done_while_a_category_with_entries_is_not(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed'  => true,
					'voting_started'  => true,
					'categories'      => 2,
					'categories_done' => 1,
				)
			)
		);

		$this->assertSame( 'current', $states['voting'] );
	}

	public function test_voting_is_not_done_while_no_category_has_entries(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed' => true,
					'categories'     => 0,
				)
			)
		);

		$this->assertSame( 'current', $states['voting'] );
	}

	public function test_with_results_published_close_is_next_and_never_done(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'upload_emails_sent_at' => '2026-12-01 09:00:00',
					'uploads_closed'        => true,
					'voting_started'        => true,
					'categories_done'       => 2,
					'results_published'     => true,
				)
			)
		);

		$this->assertSame( 'current', $states['close'] );
		$this->assertSame( 7, Competition_Progress::number( 'close' ) );
	}

	/**
	 * Results can be published while a category with entries never had
	 * voting, and voting can't open after that.
	 */
	public function test_voting_counts_as_done_once_results_are_published(): void {
		$states = Competition_Progress::states(
			$this->facts(
				array(
					'uploads_closed'    => true,
					'voting_started'    => true,
					'categories'        => 2,
					'categories_done'   => 1,
					'results_published' => true,
				)
			)
		);

		$this->assertSame( 'done', $states['voting'] );
		$this->assertSame( 'close', Competition_Progress::current( $states ) );
	}

	public function test_voting_counts_only_the_categories_with_entries(): void {
		$competitions = new Competitions_Repository();
		$id           = (int) $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Progress',
				'slug'       => 'progress',
				'open_date'  => utc_time( -DAY_IN_SECONDS ),
				'close_date' => utc_time( DAY_IN_SECONDS ),
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 2,
						),
						array(
							'slug'  => 'mono',
							'label' => 'Mono',
							'quota' => 2,
						),
					),
				),
			)
		);
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array() );
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Bob', 'beginner', array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_DONE );

		$facts = ( new Competition_Progress() )->facts( $competitions->find( $id ) );

		$this->assertSame( 2, $facts['entries'] );
		$this->assertSame( 2, $facts['entrants'] );
		$this->assertSame( 'done', Competition_Progress::states( $facts )['voting'] );
	}

	/**
	 * Publishing results needs voting closed, not the critique shown, so a
	 * club that skips critiques must still get past the voting step.
	 */
	public function test_a_category_counts_as_done_once_its_voting_has_closed_without_a_critique(): void {
		$competitions = new Competitions_Repository();
		$id           = (int) $competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => 'Progress',
				'slug'       => 'progress',
				'open_date'  => utc_time( -DAY_IN_SECONDS ),
				'close_date' => utc_time( DAY_IN_SECONDS ),
			)
		);
		Entry_Fixtures::insert_scored_entry( $id, 'colour', 'Ann', 'beginner', array() );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_CRITIQUE );

		$facts = ( new Competition_Progress() )->facts( $competitions->find( $id ) );

		$this->assertSame( 'done', Competition_Progress::states( $facts )['voting'] );
	}
}
