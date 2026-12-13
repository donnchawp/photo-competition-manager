<?php
/**
 * Tests for a judge's draft ballot, through the Ballots module.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Service\Ballots;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Service\Judge_Deletion;
use PhotoCompetitionManager\Service\Judge_Voter;
use PhotoCompetitionManager\Service\Results_Ranking;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Tests\Entry_Fixtures;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use PhotoCompetitionManager\Tests\Type_Fixtures;
use PhotoCompetitionManager\Tests\Workflow_Fixtures;
use WP_UnitTestCase;

/**
 * Saving a judge's scores before they submit, and everything that removes them.
 */
class Draft_Ballots_Test extends WP_UnitTestCase {

	/**
	 * @var Ballots
	 */
	private $ballots;

	/**
	 * @var object
	 */
	private $competition;

	/**
	 * Entries keyed by category slug, then in the order they were added.
	 *
	 * @var array<string, int[]>
	 */
	private $images = array();

	/**
	 * The judge whose draft it is.
	 *
	 * @var Judge_Voter
	 */
	private $judge;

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
		$competition_id = (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'   => Type_Fixtures::id(),
				'title'     => 'Judged Comp',
				'slug'      => 'judged-comp',
				'open_date' => '2020-01-01 00:00:00',
				'settings'  => array(
					'categories' => $categories,
					'voting'     => array(
						'auth_mode'          => 'judges',
						'score_matrix'       => array( 5, 4, 3 ),
						'several_categories' => true,
					),
				),
			)
		);

		foreach ( array( 'colour', 'colour', 'mono' ) as $i => $category ) {
			$member_id                   = Member_Fixtures::insert_with_grade( 'Entrant ' . $i, 'entrant-' . $i . '@example.com', 'beginner' );
			$this->images[ $category ][] = Entry_Fixtures::insert_entry( $competition_id, $category, $member_id, array() );
		}
		Workflow_Fixtures::set_stage( $competition_id, 'colour', Competition_Workflow::STAGE_VOTING );
		Workflow_Fixtures::set_stage( $competition_id, 'mono', Competition_Workflow::STAGE_VOTING );

		$this->ballots = new Ballots();
		$this->reload( $competition_id );
		$this->judge = $this->judge( 'jo@example.com' );
	}

	/**
	 * Read the competition again, as the next request does.
	 *
	 * @param int $competition_id Competition ID; the one under test by default.
	 */
	private function reload( int $competition_id = 0 ): void {
		$this->competition = ( new Competitions_Repository() )->find( $competition_id ? $competition_id : (int) $this->competition->id );
	}

	private function judge( string $email ): Judge_Voter {
		$judge_id = ( new Judges_Repository() )->create( 'Judge ' . $email, $email );
		$this->assertNotWPError( $judge_id );
		$voter = $this->ballots->judge_voter( $this->competition, ( new Competition_Judges_Repository() )->assign( (int) $this->competition->id, $judge_id ) );
		$this->assertNotWPError( $voter );

		return $voter;
	}

	/**
	 * Save one of the judge's scores, as the page does after each change.
	 *
	 * @param int    $image_id Image ID.
	 * @param string $score    Score, or '' to clear it.
	 * @param string $category Category slug.
	 */
	private function save( int $image_id, string $score, string $category = 'colour' ): void {
		$this->assertTrue( $this->ballots->save_draft( $this->competition, $category, $this->judge, $image_id, $score ) );
	}

	private function draft( string $category = 'colour' ): array {
		return $this->ballots->draft( $this->competition, $category, $this->judge );
	}

	/**
	 * The code a save is refused with.
	 *
	 * @param int    $image_id Image ID.
	 * @param string $score    Score.
	 * @return string
	 */
	private function refusal( int $image_id, string $score ): string {
		$result = $this->ballots->save_draft( $this->competition, 'colour', $this->judge, $image_id, $score );
		$this->assertWPError( $result );

		return $result->get_error_code();
	}

	public function test_a_draft_keeps_the_latest_score_saved_for_each_image(): void {
		list( $one, $two ) = $this->images['colour'];

		$this->save( $one, '5' );
		$this->save( $two, '4' );
		$this->save( $one, '3' );
		$this->assertSame( array( $one => 3, $two => 4 ), $this->draft() );

		$this->save( $two, '' );
		$this->assertSame( array( $one => 3 ), $this->draft(), 'a cleared score' );
		$this->assertSame( array(), $this->draft( 'mono' ), 'another category' );
		$this->assertSame( array(), $this->ballots->draft( $this->competition, 'colour', $this->judge( 'other@example.com' ) ), 'another judge' );
	}

	public function test_a_save_is_refused_unless_the_category_takes_votes_and_the_judge_hasnt_submitted(): void {
		list( $one, $two ) = $this->images['colour'];
		$this->save( $one, '5' );

		$this->assertTrue(
			$this->ballots->cast(
				$this->competition,
				'colour',
				$this->judge,
				array(
					$one => '5',
					$two => '4',
				)
			)
		);
		$this->assertSame( 'already_cast', $this->refusal( $one, '3' ) );

		$this->assertTrue( ( new Competition_Workflow() )->close_voting( (int) $this->competition->id, 'colour' ) );
		$this->reload();
		$this->assertSame( 'voting_closed', $this->refusal( $one, '3' ) );
	}

	/**
	 * A page left open on one device doesn't have the scores saved on another
	 * since, and a ballot can't be changed once it's cast.
	 *
	 * @dataProvider scores_changed_on_another_device
	 *
	 * @param string   $saved  The first image's score, saved on the other device.
	 * @param string   $posted Its score on the page being submitted.
	 * @param string[] $seen   The scores the page knows were saved for it.
	 * @param bool     $casts  Whether the ballot is cast.
	 */
	public function test_a_ballot_is_refused_when_another_device_saved_a_score_the_page_never_had( string $saved, string $posted, array $seen, bool $casts ): void {
		list( $one, $two ) = $this->images['colour'];
		$this->save( $one, '5' );
		$this->save( $one, $saved );

		$result = $this->ballots->cast(
			$this->competition,
			'colour',
			$this->judge,
			array(
				$one => $posted,
				$two => '3',
			),
			$seen ? array( $one => $seen ) : array()
		);

		if ( $casts ) {
			$this->assertTrue( $result );
			return;
		}
		$this->assertWPError( $result );
		$this->assertSame( 'draft_changed', $result->get_error_code() );
		$this->assertSame(
			array(
				$one => $saved,
				$two => '3',
			),
			$result->get_error_data()['scores'],
			'the latest score, and the ones only this page has'
		);
		$this->assertFalse( $this->ballots->has_cast( $this->competition, 'colour', $this->judge ) );
		$this->assertSame( '' === $saved ? array() : array( $one => (int) $saved ), $this->draft(), 'the draft is kept' );
	}

	/**
	 * @return array<string, array{string, string, string[], bool}>
	 */
	public function scores_changed_on_another_device(): array {
		return array(
			'changed'                                 => array( '4', '5', array( '5' ), false ),
			'cleared'                                 => array( '', '5', array( '5' ), false ),
			'scored, and the page opened before it'   => array( '4', '5', array(), false ),
			'changed to what the page has'            => array( '4', '4', array( '5' ), true ),
			'changed on this page, not saved yet'     => array( '4', '3', array( '4' ), true ),
			'changed on this page, the answer lost'   => array( '4', '3', array( '5', '4' ), true ),
		);
	}

	public function test_a_ballot_on_screen_can_be_submitted_after_a_reset_deletes_its_draft(): void {
		list( $one, $two ) = $this->images['colour'];
		$this->save( $one, '5' );
		$this->save( $two, '4' );
		$id = (int) $this->competition->id;
		$this->assertTrue( ( new Competition_Workflow() )->reset_category( $id, 'colour', true ) );
		Workflow_Fixtures::set_stage( $id, 'colour', Competition_Workflow::STAGE_VOTING );
		$this->reload();

		$result = $this->ballots->cast(
			$this->competition,
			'colour',
			$this->judge,
			array(
				$one => '5',
				$two => '4',
			),
			array(
				$one => array( '5' ),
				$two => array( '4' ),
			)
		);

		$this->assertTrue( $result, 'deleted scores are not scores cleared on another device' );
	}

	public function test_a_save_is_refused_for_an_image_or_score_the_ballot_doesnt_have(): void {
		$one = $this->images['colour'][0];

		$this->assertSame( 'not_on_ballot', $this->refusal( $this->images['mono'][0], '5' ) );
		foreach ( array( '9', '-3', '4.5', 'abc' ) as $score ) {
			$this->assertSame( 'invalid_score', $this->refusal( $one, $score ), $score );
		}
		$this->assertSame( array(), $this->draft() );
	}

	public function test_a_score_that_cant_be_stored_is_an_error(): void {
		global $wpdb;
		$break = fn( $query ) => preg_match( '/^INSERT INTO `\w+photocomp_draft_scores`/', $query ) ? 'INSERT INTO no_such_table_pcm' : $query;
		add_filter( 'query', $break );
		$errors = $wpdb->suppress_errors();

		$code = $this->refusal( $this->images['colour'][0], '5' );

		$wpdb->suppress_errors( $errors );
		remove_filter( 'query', $break );
		$this->assertSame( 'save_failed', $code );
	}

	public function test_scores_no_longer_on_the_ballot_or_in_the_score_list_are_neither_filled_in_nor_counted(): void {
		list( $one, $two ) = $this->images['colour'];
		$this->save( $one, '5' );
		$this->save( $two, '4' );
		$this->judge( 'idle@example.com' );
		$this->assertSame(
			array(
				'scored' => array( $this->judge->judge_id() => 2 ),
				'total'  => 2,
			),
			$this->ballots->draft_progress( $this->competition, 'colour' )
		);

		// The club drops 5 from the score list.
		$settings                           = json_decode( $this->competition->settings, true );
		$settings['voting']['score_matrix'] = array( 4, 3 );
		( new Competitions_Repository() )->update( (int) $this->competition->id, array( 'settings' => $settings ) );
		$this->reload();
		$this->assertSame( array( $two => 4 ), $this->draft(), 'score dropped' );
		$this->assertSame( array( $this->judge->judge_id() => 1 ), $this->ballots->draft_progress( $this->competition, 'colour' )['scored'] );

		// The other image is disqualified.
		$this->assertNotWPError( ( new Images_Repository() )->update_entry_status( $two, 'disqualified' ) );
		$this->assertSame( array(), $this->draft(), 'image disqualified' );
		$this->assertSame(
			array(
				'scored' => array( $this->judge->judge_id() => 0 ),
				'total'  => 1,
			),
			$this->ballots->draft_progress( $this->competition, 'colour' )
		);
	}

	/**
	 * A complete colour ballot, as the form posts it.
	 *
	 * @return array<int, string>
	 */
	private function full_ballot(): array {
		return array_fill_keys( $this->images['colour'], '4' );
	}

	/**
	 * How many draft scores are stored, whoever's and wherever they are. A
	 * stale row is never filled in or counted, so only the table shows it.
	 *
	 * @return int
	 */
	private function stored(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}photocomp_draft_scores" );
	}

	public function test_submitting_deletes_the_draft_for_that_category_and_judge_alone(): void {
		$one = $this->images['colour'][0];
		$this->save( $one, '5' );
		$this->save( $this->images['mono'][0], '3', 'mono' );
		$other = $this->judge( 'other@example.com' );
		$this->assertTrue( $this->ballots->save_draft( $this->competition, 'colour', $other, $one, '3' ) );

		$this->assertTrue( $this->ballots->cast( $this->competition, 'colour', $this->judge, $this->full_ballot() ) );

		$this->assertSame( array(), $this->draft() );
		$this->assertSame( 2, $this->stored() );
		$this->assertSame( array( $this->images['mono'][0] => 3 ), $this->draft( 'mono' ) );
		$this->assertSame( array( $one => 3 ), $this->ballots->draft( $this->competition, 'colour', $other ) );
	}

	public function test_an_incomplete_ballot_is_refused_and_the_draft_kept(): void {
		$one = $this->images['colour'][0];
		$this->save( $one, '5' );

		$this->assertSame( 'incomplete_ballot', $this->ballots->cast( $this->competition, 'colour', $this->judge, array( $one => '4' ) )->get_error_code() );

		$this->assertSame( array( $one => 5 ), $this->draft() );
	}

	public function test_a_draft_counts_for_nothing_even_once_voting_closes(): void {
		foreach ( $this->images['colour'] as $image_id ) {
			$this->save( $image_id, '5' );
		}

		$this->assertTrue( ( new Competition_Workflow() )->close_voting( (int) $this->competition->id, 'colour' ) );

		$this->assertFalse( ( new Votes_Repository() )->has_votes( (int) $this->competition->id ) );
		$ranking = new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$totals  = array();
		foreach ( $ranking->rank_category( (int) $this->competition->id, 'colour' ) as $group ) {
			array_push( $totals, ...array_column( $group['entries'], 'total_score' ) );
		}
		$this->assertSame( array( 0, 0 ), $totals );
	}

	/**
	 * Things that delete a draft, and one that doesn't: what happens, and how
	 * many of the judge's two draft scores, one in each category, are left.
	 *
	 * @return array<string, array{callable, int}>
	 */
	public function removals(): array {
		$workflow = fn() => new Competition_Workflow();

		return array(
			'judge deleted'                => array( fn( $test ) => ( new Judge_Deletion() )->delete( $test->judge->judge_id() ), 0 ),
			'judge taken off'              => array( fn( $test ) => ( new Competition_Judges_Repository() )->unassign( (int) $test->competition->id, $test->judge->judge_id() ), 0 ),
			'entry deleted'                => array( fn( $test ) => ( new Images_Repository() )->delete( $test->images['colour'][0] ), 1 ),
			'category reset, votes gone'   => array( fn( $test ) => $workflow()->reset_category( (int) $test->competition->id, 'colour', true ), 1 ),
			'category reset, votes kept'   => array( fn( $test ) => $workflow()->reset_category( (int) $test->competition->id, 'colour', false ), 2 ),
			'everything reset, votes gone' => array( fn( $test ) => $workflow()->reset_competition( (int) $test->competition->id ), 0 ),
			'everything reset, votes kept' => array( fn( $test ) => $workflow()->reset_competition( (int) $test->competition->id, false ), 2 ),
		);
	}

	/**
	 * @dataProvider removals
	 *
	 * @param callable $remove What happens.
	 * @param int      $left   Draft scores left.
	 */
	public function test_a_draft_goes_with_what_it_belongs_to( callable $remove, int $left ): void {
		$this->save( $this->images['colour'][0], '5' );
		$this->save( $this->images['mono'][0], '3', 'mono' );

		$this->assertTrue( $remove( $this ) );

		$this->assertSame( $left, $this->stored() );
	}

	public function test_taking_a_judge_off_one_competition_keeps_the_other_judges_drafts(): void {
		$this->save( $this->images['colour'][0], '5' );
		$other = $this->judge( 'other@example.com' );
		$this->assertTrue( $this->ballots->save_draft( $this->competition, 'colour', $other, $this->images['colour'][0], '3' ) );

		$this->assertTrue( ( new Competition_Judges_Repository() )->unassign( (int) $this->competition->id, $other->judge_id() ) );

		$this->assertSame( 1, $this->stored() );
		$this->assertSame( array( $this->images['colour'][0] => 5 ), $this->draft() );
	}

	public function test_deleting_a_competition_deletes_drafts_left_behind_by_its_entries(): void {
		global $wpdb;
		$this->save( $this->images['colour'][0], '5' );
		// Entries go first, and take their drafts. Any left behind go with the competition.
		$wpdb->delete( ( new Images_Repository() )->table(), array( 'competition_id' => $this->competition->id ) );

		$this->assertTrue( ( new Competitions_Repository() )->delete( (int) $this->competition->id ) );

		$this->assertSame( 0, $this->stored() );
	}
}
