<?php
/**
 * Tests for live judging: the slideshow leads, the judges' phones follow.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Judge_Deletion;
use PhotoCompetitionManager\Service\Judge_Voter;
use PhotoCompetitionManager\Service\Live_Judging;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * Two judges scoring three images in front of an audience.
 */
class Live_Judging_Test extends WP_UnitTestCase {

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * @var Live_Judging
	 */
	private $live;

	/**
	 * Zoe, added first, then Bob.
	 *
	 * @var Judge_Voter[]
	 */
	private $judges = array();

	/**
	 * The running slideshow.
	 *
	 * @var string
	 */
	private $run = '';

	/**
	 * The category's image IDs, in run order.
	 *
	 * @var int[]
	 */
	private $images = array();

	public function setUp(): void {
		parent::setUp();

		$categories = array();
		foreach ( array( 'colour', 'mono' ) as $slug ) {
			$categories[] = array(
				'slug'  => $slug,
				'label' => ucfirst( $slug ),
				'quota' => 1,
			);
		}
		$id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Live Comp',
				'slug'      => 'live-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => $categories,
					'voting'     => array(
						'auth_mode'    => 'judges',
						'score_matrix' => array( 5, 4, 3 ),
						'live_judging' => true,
					),
				),
			)
		);
		foreach ( array( 'colour', 'colour', 'colour', 'mono' ) as $i => $category ) {
			Entry_Fixtures::insert_entry( $id, $category, Member_Fixtures::insert_with_grade( 'Entrant ' . $i, 'entrant-' . $i . '@example.com', 'beginner' ), array() );
		}
		$this->competition = ( new Competitions_Repository() )->find( $id );
		$this->judges      = array( $this->add_judge( 'Zoe' ), $this->add_judge( 'Bob' ) );
		$this->live        = new Live_Judging();
	}

	private function add_judge( string $name ): Judge_Voter {
		$judge_id = ( new Judges_Repository() )->create( $name, strtolower( $name ) . '@example.com' );
		$token    = ( new Competition_Judges_Repository() )->assign( (int) $this->competition->id, $judge_id );

		return $this->voter( $token );
	}

	private function voter( string $token ): Judge_Voter {
		$voter = ( new Ballots() )->judge_voter( $this->competition, $token );
		$this->assertNotWPError( $voter );

		return $voter;
	}

	private function open( string $category = 'colour' ): void {
		Workflow_Fixtures::set_stage( (int) $this->competition->id, $category, Competition_Workflow::STAGE_VOTING );
		$this->reload();
	}

	private function reload(): void {
		$this->competition = ( new Competitions_Repository() )->find( (int) $this->competition->id );
	}

	/**
	 * Open Colour and start its slideshow, which puts no image on screen yet.
	 *
	 * @return array What the slideshow starts with.
	 */
	private function start(): array {
		if ( ! ( new Competition_Workflow() )->is_accepting_votes( $this->competition, 'colour' ) ) {
			$this->open();
		}
		$started = $this->live->start( $this->competition, 'colour' );
		$this->assertNotWPError( $started );
		$this->run    = $started['run'];
		$this->images = wp_list_pluck( $started['slides'], 'id' );

		return $started;
	}

	/**
	 * The slideshow reports what it shows.
	 *
	 * @param int $index Index of the image in the run.
	 * @return array
	 */
	private function show( int $index ): array {
		$state = $this->live->show( $this->competition, 'colour', $this->run, $this->images[ $index ] );
		$this->assertNotWPError( $state );

		return $state;
	}

	/**
	 * A judge taps a score on their phone.
	 *
	 * @param int $judge Index of the judge.
	 * @param int $index Index of the image in the run.
	 * @param int $score Score.
	 * @return true|\WP_Error
	 */
	private function tap( int $judge, int $index, int $score ) {
		return ( new Ballots() )->save_draft( $this->competition, 'colour', $this->judges[ $judge ], $this->images[ $index ], (string) $score );
	}

	private function score_everything(): void {
		foreach ( array_keys( $this->images ) as $index ) {
			$this->show( $index );
			$this->assertTrue( $this->tap( 0, $index, 5 ) );
			$this->assertTrue( $this->tap( 1, $index, 3 ) );
		}
	}

	private function phone( int $judge = 0 ): array {
		return $this->live->judge_view( $this->competition, $this->judges[ $judge ] );
	}

	public function test_the_slideshow_gets_a_total_only_once_every_judge_has_scored_and_never_a_judges_score(): void {
		$this->start();

		$this->assertSame(
			array(
				'judges'    => array(
					array(
						'number' => 1,
						'scored' => false,
					),
					array(
						'number' => 2,
						'scored' => false,
					),
				),
				'total'     => null,
				'on_ballot' => true,
			),
			$this->show( 0 )
		);

		$this->tap( 1, 0, 4 );
		$state = $this->show( 0 );
		$this->assertSame( array( false, true ), wp_list_pluck( $state['judges'], 'scored' ) );
		$this->assertNull( $state['total'] );
		$this->assertStringNotContainsString( 'Bob', (string) wp_json_encode( $state ) );

		$this->tap( 0, 0, 5 );
		$this->assertSame( 9, $this->show( 0 )['total'] );

		$this->tap( 0, 0, 3 );
		$this->assertSame( 7, $this->show( 0 )['total'], 'a score changed while the total is up' );
	}

	public function test_a_score_is_taken_only_for_the_image_on_screen(): void {
		$this->start();
		$refused = $this->tap( 0, 0, 5 );
		$this->assertWPError( $refused, 'before any image is shown' );
		$this->assertSame( 'not_on_screen', $refused->get_error_code() );

		$this->show( 0 );
		$this->assertTrue( $this->tap( 0, 0, 5 ) );
		$this->assertWPError( $this->tap( 0, 1, 5 ) );

		$this->show( 1 );
		$this->assertWPError( $this->tap( 0, 0, 4 ), 'the image before, once the next is shown' );

		$this->show( 0 );
		$this->assertTrue( $this->tap( 0, 0, 4 ), 'after going back to it' );
	}

	public function test_no_score_is_taken_while_the_slideshow_moves_on_so_the_last_total_shown_is_final(): void {
		$this->start();
		$this->show( 0 );
		$this->tap( 0, 0, 5 );
		$this->tap( 1, 0, 3 );

		$state = $this->live->show( $this->competition, 'colour', $this->run, $this->images[0], true );
		$this->assertSame( 8, $state['total'] );
		$refused = $this->tap( 0, 0, 4 );
		$this->assertWPError( $refused );
		$this->assertSame( 'not_on_screen', $refused->get_error_code() );
		$this->assertSame( $this->images[0], $this->phone()['image']['id'], 'phones keep the image until the next one' );

		$this->show( 0 );
		$this->assertTrue( $this->tap( 0, 0, 4 ), 'it stayed, to show a new total' );
	}

	public function test_a_score_cant_be_cleared(): void {
		$this->start();
		$this->show( 0 );
		$this->tap( 0, 0, 5 );

		$this->assertWPError( ( new Ballots() )->save_draft( $this->competition, 'colour', $this->judges[0], $this->images[0], '' ) );
		$this->assertTrue( $this->show( 0 )['judges'][0]['scored'] );
	}

	public function test_a_judges_phone_shows_the_image_on_screen_with_their_own_score(): void {
		$this->start();
		$this->assertNull( $this->phone()['image'], 'before any image is shown' );

		$this->show( 1 );
		$this->tap( 0, 1, 5 );
		$this->tap( 1, 1, 3 );

		$view = $this->phone();
		$this->assertSame( $this->images[1], $view['image']['id'] );
		$this->assertSame( 'colour', $view['category'] );
		$this->assertSame( 5, $view['score'] );
		$this->assertArrayNotHasKey( 'total', $view );

		$this->show( 2 );
		$this->assertSame( $this->images[2], $this->phone()['image']['id'] );
		$this->assertNull( $this->phone()['score'] );
	}

	public function test_phones_wait_once_the_slideshow_stops_or_goes_quiet(): void {
		$this->start();
		$this->show( 0 );
		$this->live->stop( $this->run );
		$this->assertNull( $this->phone()['image'], 'stopped' );
		$this->assertWPError( $this->tap( 0, 0, 5 ) );

		$this->start();
		$this->show( 0 );
		$slide          = get_option( Live_Judging::OPTION );
		$slide['seen'] -= Live_Judging::TIMEOUT + 1;
		update_option( Live_Judging::OPTION, $slide );
		$this->assertNull( $this->phone()['image'], 'its browser closed' );

		$this->show( 0 );
		$this->assertNotNull( $this->phone()['image'], 'it came back' );
	}

	public function test_a_second_slideshow_takes_over_from_the_first(): void {
		$this->start();
		$first = $this->run;
		$this->show( 0 );
		$this->start();
		$this->show( 1 );

		$refused = $this->live->show( $this->competition, 'colour', $first, $this->images[0] );
		$this->assertWPError( $refused );
		$this->assertSame( 'taken_over', $refused->get_error_code() );
		$this->live->stop( $first );
		$this->assertSame( $this->images[1], $this->phone()['image']['id'] );
	}

	public function test_restarting_begins_at_the_first_image_missing_a_score(): void {
		$this->assertSame( 0, $this->start()['start'] );
		$this->show( 0 );
		$this->tap( 0, 0, 5 );
		$this->tap( 1, 0, 5 );
		$this->show( 1 );
		$this->tap( 0, 1, 5 );

		$this->assertSame( 1, $this->start()['start'] );

		$this->score_everything();
		$this->assertSame( 2, $this->start()['start'], 'the last image, when none is missing a score' );
	}

	public function test_closing_voting_needs_every_score_then_casts_every_ballot(): void {
		$workflow = new Competition_Workflow();
		$id       = (int) $this->competition->id;
		$this->start();
		$this->show( 0 );
		$this->tap( 0, 0, 5 );
		$this->tap( 1, 0, 3 );
		$this->show( 1 );
		$this->tap( 0, 1, 5 );

		$refused = $workflow->close_voting( $id, 'colour' );
		$this->assertWPError( $refused );
		$this->assertSame( 'scores_missing', $refused->get_error_code() );
		$this->assertStringContainsString( '2 images', $refused->get_error_message() );
		$this->assertFalse( ( new Votes_Repository() )->has_votes( $id ) );
		$this->assertWPError( $workflow->close_competition( $id ), 'closing the competition closes its voting' );

		$this->score_everything();
		$this->assertTrue( $workflow->close_voting( $id, 'colour' ) );

		$totals = array();
		foreach ( ( new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() ) )->rank_category( $id, 'colour' ) as $group ) {
			foreach ( $group['entries'] as $entry ) {
				if ( $entry['image'] ) {
					$totals[ (int) $entry['image']->id ] = $entry['total_score'];
				}
			}
		}
		$this->assertEqualsCanonicalizing( $this->images, array_keys( $totals ) );
		$this->assertSame( array( 8 ), array_values( array_unique( $totals ) ), 'the totals the room saw' );
	}

	public function test_a_disqualified_image_leaves_the_slideshow_and_needs_no_score(): void {
		$this->start();
		$this->score_everything();
		( new Draft_Scores_Repository() )->delete(
			array(
				'judge_id' => $this->judges[1]->judge_id(),
				'image_id' => $this->images[2],
			)
		);
		( new Images_Repository() )->update_entry_status( $this->images[2], 'disqualified' );

		$this->assertFalse( $this->show( 2 )['on_ballot'] );
		$this->assertNull( $this->phone()['image'] );
		$this->assertWPError( $this->tap( 1, 2, 4 ) );
		$this->assertTrue( ( new Competition_Workflow() )->close_voting( (int) $this->competition->id, 'colour' ) );
	}

	public function test_resetting_with_votes_cleared_clears_the_live_scores(): void {
		$this->start();
		$this->score_everything();

		$this->assertTrue( ( new Competition_Workflow() )->reset_category( (int) $this->competition->id, 'colour', true ) );
		$this->reload();

		$this->assertWPError( $this->live->show( $this->competition, 'colour', $this->run, $this->images[0] ) );
		$this->assertSame( 0, $this->start()['start'] );
		$this->assertNull( $this->show( 0 )['total'] );
	}

	public function test_a_category_whose_votes_were_kept_by_a_reset_cant_be_judged_live_until_theyre_cleared(): void {
		$workflow = new Competition_Workflow();
		$id       = (int) $this->competition->id;
		$this->start();
		$this->score_everything();
		$this->assertTrue( $workflow->close_voting( $id, 'colour' ) );
		$this->assertTrue( $workflow->reset_category( $id, 'colour', false ) );
		$this->reload();
		$this->open();

		$refused = $this->live->start( $this->competition, 'colour' );

		$this->assertWPError( $refused );
		$this->assertSame( 'already_cast', $refused->get_error_code() );
	}

	public function test_judge_numbers_follow_the_order_added_and_stay_when_others_come_and_go(): void {
		$links   = new Competition_Judges_Repository();
		$numbers = fn() => array_map( 'intval', wp_list_pluck( $links->judges_for( (int) $this->competition->id ), 'judge_number', 'name' ) );
		$this->assertEquals(
			array(
				'Zoe' => 1,
				'Bob' => 2,
			),
			$numbers()
		);

		$this->add_judge( 'Ann' );
		$links->unassign( (int) $this->competition->id, $this->judges[0]->judge_id() );

		$this->assertEquals(
			array(
				'Bob' => 2,
				'Ann' => 3,
			),
			$numbers()
		);
		$this->assertSame( 2, $this->judges[1]->number() );
	}

	public function test_voting_cant_open_without_judges_as_none_can_be_added_after(): void {
		foreach ( $this->judges as $judge ) {
			( new Competition_Judges_Repository() )->unassign( (int) $this->competition->id, $judge->judge_id() );
		}
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( (int) $this->competition->id );

		$refused = $workflow->open_voting( (int) $this->competition->id, 'colour' );

		$this->assertWPError( $refused );
		$this->assertSame( 'no_judges', $refused->get_error_code() );
	}

	public function test_a_judge_cant_be_deleted_while_their_competition_is_being_judged_live(): void {
		$this->start();
		$refused = ( new Judge_Deletion() )->delete( $this->judges[0]->judge_id() );
		$this->assertWPError( $refused );
		$this->assertSame( 'judging_live', $refused->get_error_code() );

		$other = ( new Judges_Repository() )->create( 'Other', 'other@example.com' );
		$this->assertTrue( ( new Judge_Deletion() )->delete( $other ), 'a judge of no competition' );

		$this->score_everything();
		$this->assertTrue( ( new Competition_Workflow() )->close_voting( (int) $this->competition->id, 'colour' ) );
		$this->assertTrue( ( new Judge_Deletion() )->delete( $this->judges[0]->judge_id() ) );
	}

	/**
	 * The room saw the totals, so they're the results even if nobody pressed Close Voting.
	 */
	public function test_finished_scores_are_the_results_when_the_competition_closes_before_voting_does(): void {
		$this->start();
		$this->score_everything();
		$total = $this->show( 0 )['total'];
		$this->pass_close_date();

		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$totals  = array();
		foreach ( $ranking->rank_category( (int) $this->competition->id, 'colour' ) as $grade ) {
			foreach ( $grade['entries'] as $entry ) {
				$totals[ (int) $entry['image']->id ] = $entry['total_score'];
			}
		}

		$this->assertSame( $total, $totals[ $this->images[0] ] );
	}

	public function test_results_cant_be_published_when_the_competition_closed_with_scores_missing(): void {
		$this->start();
		$this->show( 0 );
		$this->assertTrue( $this->tap( 0, 0, 5 ) );
		$this->pass_close_date();
		$workflow = new Competition_Workflow();
		$workflow->close_uploads( (int) $this->competition->id );

		$refused = $workflow->publish_results( (int) $this->competition->id );

		$this->assertWPError( $refused );
		$this->assertSame( 'judging_unfinished', $refused->get_error_code() );
	}

	public function test_a_judge_can_be_deleted_after_the_close_date_and_their_scores_still_count(): void {
		$this->start();
		$this->score_everything();
		$this->pass_close_date();

		$this->assertTrue( ( new Judge_Deletion() )->delete( $this->judges[0]->judge_id() ) );

		$votes = ( new Votes_Repository() )->calculate_averages( (int) $this->competition->id, 'colour' );
		$this->assertSame( 2, (int) $votes[ $this->images[0] ]['vote_count'] );
	}

	private function pass_close_date(): void {
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'close_date' => '2020-01-05 00:00:00' ) );
		$this->reload();
	}

	public function test_a_judge_cant_submit_a_whole_ballot_themselves(): void {
		$this->start();

		$refused = ( new Ballots() )->cast( $this->competition, 'colour', $this->judges[0], array_fill_keys( $this->images, '5' ) );

		$this->assertWPError( $refused );
		$this->assertFalse( ( new Votes_Repository() )->has_votes( (int) $this->competition->id ) );
	}

	public function test_a_competition_not_judged_live_has_no_live_slideshow(): void {
		$settings                           = json_decode( $this->competition->settings, true );
		$settings['voting']['live_judging'] = false;
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'settings' => $settings ) );
		$this->reload();
		$this->open();

		$this->assertWPError( $this->live->start( $this->competition, 'colour' ) );
		$this->images = wp_list_pluck( ( new Competition_Workflow() )->in_run( $this->competition, 'colour' ), 'id' );
		$this->assertTrue( $this->tap( 0, 2, 5 ), 'its judges score any image, at their own pace' );
	}
}
