<?php
/**
 * @package PhotoCompetitionManager\Tests\Repository
 */

namespace PhotoCompetitionManager\Tests\Repository;

use PhotoCompetitionManager\Install\Activator;
use PhotoCompetitionManager\Repository\Votes_Repository;
use WP_UnitTestCase;

class Votes_Repository_Test extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		Activator::activate();
	}

	/**
	 * A ballot records every one of its votes.
	 *
	 * @dataProvider ballot_voters
	 *
	 * @param string $method create_ballot or create_anonymous_ballot.
	 * @param mixed  $voter  The voter's name or token ID.
	 */
	public function test_a_ballot_records_every_vote( string $method, $voter ): void {
		$repository = new Votes_Repository();

		$result = $repository->$method(
			1,
			'colour',
			$voter,
			array(
				42 => 9,
				43 => 8,
			)
		);

		$this->assertSame( 2, $result );
		$scores = array_map( 'intval', array_column( $repository->find_by_competition( 1 ), 'score', 'image_id' ) );
		ksort( $scores );
		$this->assertSame( array( 42 => 9, 43 => 8 ), $scores );
	}

	/**
	 * A ballot the database refuses records nothing, and keeps the database
	 * error out of the message.
	 *
	 * @dataProvider ballot_voters
	 *
	 * @param string $method create_ballot or create_anonymous_ballot.
	 * @param mixed  $voter  The voter's name or token ID.
	 */
	public function test_a_ballot_the_database_refuses_records_nothing( string $method, $voter ): void {
		global $wpdb;
		$repository = new Votes_Repository();

		$votes_table = $repository->table();
		$break_vote  = function ( $query ) use ( $votes_table ) {
			return 0 === strpos( $query, "INSERT INTO `{$votes_table}`" ) ? 'INSERT INTO no_such_table VALUES (1)' : $query;
		};
		add_filter( 'query', $break_vote );
		$suppress = $wpdb->suppress_errors( true );
		$result   = $repository->$method(
			1,
			'colour',
			$voter,
			array(
				42 => 9,
				43 => 8,
			)
		);
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break_vote );

		$this->assertWPError( $result );
		$this->assertSame( 'insert_failed', $result->get_error_code() );
		$this->assertNotSame( '', $result->get_error_message() );
		$this->assertStringNotContainsString( 'no_such_table', $result->get_error_message() );
		$this->assertStringContainsString( 'no_such_table', $result->get_error_data() );
		$this->assertSame( array(), $repository->find_by_competition( 1 ) );
	}

	/**
	 * A ballot with no votes is refused.
	 *
	 * @dataProvider ballot_voters
	 *
	 * @param string $method create_ballot or create_anonymous_ballot.
	 * @param mixed  $voter  The voter's name or token ID.
	 */
	public function test_an_empty_ballot_is_refused( string $method, $voter ): void {
		$result = ( new Votes_Repository() )->$method( 1, 'colour', $voter, array() );

		$this->assertWPError( $result );
		$this->assertSame( 'empty_ballot', $result->get_error_code() );
	}

	/**
	 * A ballot with a negative score is refused, and records nothing.
	 *
	 * @dataProvider ballot_voters
	 *
	 * @param string $method create_ballot or create_anonymous_ballot.
	 * @param mixed  $voter  The voter's name or token ID.
	 */
	public function test_a_ballot_with_a_negative_score_is_refused( string $method, $voter ): void {
		$repository = new Votes_Repository();

		$result = $repository->$method(
			1,
			'colour',
			$voter,
			array(
				42 => 9,
				43 => -1,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_score', $result->get_error_code() );
		$this->assertSame( array(), $repository->find_by_competition( 1 ) );
	}

	/**
	 * A ballot that's already recorded is a duplicate. One that's partly
	 * recorded adds the votes that aren't there yet.
	 *
	 * @dataProvider ballot_voters
	 *
	 * @param string $method create_ballot or create_anonymous_ballot.
	 * @param mixed  $voter  The voter's name or token ID.
	 */
	public function test_a_ballot_already_recorded_is_a_duplicate( string $method, $voter ): void {
		$repository = new Votes_Repository();
		$repository->$method( 1, 'colour', $voter, array( 42 => 9 ) );

		// A new score for an image already voted on doesn't replace the first.
		$this->assertSame( 1, $repository->$method( 1, 'colour', $voter, array( 42 => 3, 43 => 8 ) ) );

		$result = $repository->$method( 1, 'colour', $voter, array( 42 => 9, 43 => 8 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'duplicate_vote', $result->get_error_code() );
		$this->assertCount( 2, $repository->find_by_competition( 1 ) );
		$this->assertEquals( 9, $repository->find_by_image( 42 )[0]->score );
	}

	/**
	 * A named ballot and an anonymous one.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public function ballot_voters(): array {
		return array(
			'named'     => array( 'create_ballot', 'John Doe' ),
			'anonymous' => array( 'create_anonymous_ballot', 7 ),
		);
	}

	/**
	 * A named ballot needs the voter's name.
	 *
	 * @return void
	 */
	public function test_a_named_ballot_needs_a_voter_name(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$result = $repository->create_ballot( 1, 'colour', '', array( 42 => 9 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'missing_voter_name', $result->get_error_code() );
	}

	/**
	 * Find by competition filters correctly.
	 *
	 * @return void
	 */
	public function test_find_by_competition_filters(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 10 => 9 ) );
		$repository->create_ballot( 1, 'bw', 'Alice', array( 20 => 8 ) );
		$repository->create_ballot( 2, 'colour', 'Bob', array( 30 => 7 ) );

		$comp1_all = $repository->find_by_competition( 1 );
		$this->assertCount( 2, $comp1_all );

		$comp1_colour = $repository->find_by_competition( 1, 'colour' );
		$this->assertCount( 1, $comp1_colour );
		$this->assertSame( 'colour', $comp1_colour[0]->category );

		$comp2_all = $repository->find_by_competition( 2 );
		$this->assertCount( 1, $comp2_all );
	}

	/**
	 * Find by image returns votes.
	 *
	 * @return void
	 */
	public function test_find_by_image(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );
		$repository->create_ballot( 1, 'colour', 'Bob', array( 42 => 8 ) );
		$repository->create_ballot( 1, 'colour', 'Charlie', array( 43 => 7 ) );

		$votes = $repository->find_by_image( 42 );
		$this->assertCount( 2, $votes );
	}

	/**
	 * Has voted detects existing vote.
	 *
	 * @return void
	 */
	public function test_has_voted(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$this->assertFalse( $repository->has_voted( 1, 'colour', 'Alice' ) );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );

		$this->assertTrue( $repository->has_voted( 1, 'colour', 'Alice' ) );
		$this->assertFalse( $repository->has_voted( 1, 'bw', 'Alice' ) );
		$this->assertFalse( $repository->has_voted( 1, 'colour', 'Bob' ) );
	}

	/**
	 * Calculate averages computes correctly.
	 *
	 * @return void
	 */
	public function test_calculate_averages(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );
		$repository->create_ballot( 1, 'colour', 'Bob', array( 42 => 7 ) );
		$repository->create_ballot( 1, 'colour', 'Charlie', array( 43 => 10 ) );

		$averages = $repository->calculate_averages( 1, 'colour' );

		$this->assertArrayHasKey( 42, $averages );
		$this->assertArrayHasKey( 43, $averages );

		$this->assertSame( 42, $averages[42]['image_id'] );
		$this->assertSame( 8.0, $averages[42]['average_score'] ); // Average can still be float.
		$this->assertSame( 2, $averages[42]['vote_count'] );

		$this->assertSame( 43, $averages[43]['image_id'] );
		$this->assertSame( 10.0, $averages[43]['average_score'] ); // Average can still be float.
		$this->assertSame( 1, $averages[43]['vote_count'] );
	}

	/**
	 * Delete by competition removes votes.
	 *
	 * @return void
	 */
	public function test_delete_by_competition(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );
		$repository->create_ballot( 1, 'colour', 'Bob', array( 43 => 8 ) );
		$repository->create_ballot( 2, 'colour', 'Charlie', array( 44 => 7 ) );

		$this->assertCount( 2, $repository->find_by_competition( 1 ) );

		$result = $repository->delete_by_competition( 1 );
		$this->assertTrue( $result );

		$this->assertCount( 0, $repository->find_by_competition( 1 ) );
		$this->assertCount( 1, $repository->find_by_competition( 2 ) );
	}

	// ---------------------------------------------------------------
	// Anonymous (token-based) voting
	// ---------------------------------------------------------------

	public function test_an_anonymous_ballot_needs_a_token(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$result = $repository->create_anonymous_ballot( 1, 'colour', 0, array( 42 => 9 ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'missing_token_id', $result->get_error_code() );
	}

	public function test_has_voted_with_token_detects_votes(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$this->assertFalse( $repository->has_voted_with_token( 100 ) );

		$repository->create_anonymous_ballot( 1, 'colour', 100, array( 42 => 9 ) );

		$this->assertTrue( $repository->has_voted_with_token( 100 ) );
		$this->assertFalse( $repository->has_voted_with_token( 999 ) );
	}

	public function test_get_votes_by_token_returns_image_score_map(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_anonymous_ballot(
			1,
			'colour',
			100,
			array(
				42 => 9,
				43 => 7,
			)
		);

		$votes = $repository->get_votes_by_token( 100 );

		$this->assertCount( 2, $votes );
		$this->assertSame( 9.0, $votes[42] );
		$this->assertSame( 7.0, $votes[43] );
	}

	public function test_get_votes_by_token_returns_empty_for_unknown_token(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$this->assertSame( array(), $repository->get_votes_by_token( 999 ) );
	}

	// ---------------------------------------------------------------
	// Named voter operations
	// ---------------------------------------------------------------

	public function test_get_votes_by_voter_returns_image_score_map(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot(
			1,
			'colour',
			'Alice',
			array(
				42 => 9,
				43 => 7,
			)
		);
		$repository->create_ballot( 1, 'colour', 'Bob', array( 44 => 8 ) );

		$votes = $repository->get_votes_by_voter( 1, 'colour', 'Alice' );

		$this->assertCount( 2, $votes );
		$this->assertSame( 9.0, $votes[42] );
		$this->assertSame( 7.0, $votes[43] );
	}

	// ---------------------------------------------------------------
	// Bulk delete operations
	// ---------------------------------------------------------------

	public function test_delete_by_competition_and_category(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );
		$repository->create_ballot( 1, 'bw', 'Alice', array( 43 => 8 ) );
		$repository->create_ballot( 2, 'colour', 'Bob', array( 44 => 7 ) );

		$result = $repository->delete_by_competition_and_category( 1, 'colour' );
		$this->assertTrue( $result );

		$this->assertCount( 0, $repository->find_by_competition( 1, 'colour' ) );
		$this->assertCount( 1, $repository->find_by_competition( 1, 'bw' ) );
		$this->assertCount( 1, $repository->find_by_competition( 2 ) );
	}

	public function test_delete_by_image_removes_votes_for_image(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot(
			1,
			'colour',
			'Alice',
			array(
				42 => 9,
				43 => 7,
			)
		);
		$repository->create_ballot( 1, 'colour', 'Bob', array( 42 => 8 ) );

		$result = $repository->delete_by_image( 42 );
		$this->assertTrue( $result );

		$this->assertCount( 0, $repository->find_by_image( 42 ) );
		$this->assertCount( 1, $repository->find_by_image( 43 ) );
	}

	public function test_get_votes_by_competition_returns_all_votes(): void {
		$repository = new Votes_Repository( $GLOBALS['wpdb'] );

		$repository->create_ballot( 1, 'colour', 'Alice', array( 42 => 9 ) );
		$repository->create_ballot( 1, 'bw', 'Bob', array( 43 => 8 ) );
		$repository->create_ballot( 2, 'colour', 'Charlie', array( 44 => 7 ) );

		$votes = $repository->get_votes_by_competition( 1 );

		$this->assertCount( 2, $votes );
	}
}
