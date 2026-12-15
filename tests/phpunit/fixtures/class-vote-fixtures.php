<?php
/**
 * Ballots cast in tests.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

use PHPUnit\Framework\Assert;
use PhotoCompetitionManager\Repository\Votes_Repository;

/**
 * Cast a ballot through the votes repository, and date it when the test
 * needs the votes in a fixed order.
 *
 * Votes are listed newest first, and two cast in the same second come out in
 * either order, so a test that reads them in order gives each ballot a time.
 */
class Vote_Fixtures {

	/**
	 * Number for the next made-up voter name, so every vote has its own voter.
	 *
	 * Votes come from named voters by default: a link voter's vote needs a
	 * real voting link, and a made-up link ID can match one the test creates.
	 *
	 * @var int
	 */
	private static $next_voter = 1;

	/**
	 * Cast a named voter's ballot.
	 *
	 * @param int            $competition_id Competition ID.
	 * @param string         $category       Category slug.
	 * @param array<int,int> $scores         Image ID => score.
	 * @param string         $voter          Voter name; a new one when empty.
	 * @param string         $cast_at        Vote time (UTC, Y-m-d H:i:s); now when empty.
	 */
	public static function cast( int $competition_id, string $category, array $scores, string $voter = '', string $cast_at = '' ): void {
		if ( '' === $voter ) {
			$voter = 'Fixture voter ' . self::$next_voter++;
		}

		$result = ( new Votes_Repository() )->create_ballot( $competition_id, $category, $voter, $scores );
		self::record( $result, $competition_id, $category, array( 'voter_name' => $voter ), $scores, $cast_at );
	}

	/**
	 * Cast a voting link's ballot.
	 *
	 * @param int            $competition_id  Competition ID.
	 * @param string         $category        Category slug.
	 * @param int            $voting_token_id Voting link (token) ID.
	 * @param array<int,int> $scores          Image ID => score.
	 * @param string         $cast_at         Vote time (UTC, Y-m-d H:i:s); now when empty.
	 */
	public static function cast_by_link( int $competition_id, string $category, int $voting_token_id, array $scores, string $cast_at = '' ): void {
		$result = ( new Votes_Repository() )->create_anonymous_ballot( $competition_id, $category, $voting_token_id, $scores );
		self::record( $result, $competition_id, $category, array( 'voting_token_id' => $voting_token_id ), $scores, $cast_at );
	}

	/**
	 * Cast a judge's ballot.
	 *
	 * @param int            $competition_id Competition ID.
	 * @param string         $category       Category slug.
	 * @param int            $judge_id       Judge ID.
	 * @param array<int,int> $scores         Image ID => score.
	 * @param string         $cast_at        Vote time (UTC, Y-m-d H:i:s); now when empty.
	 * @param string[]       $critiques      Image ID => critique.
	 */
	public static function cast_by_judge( int $competition_id, string $category, int $judge_id, array $scores, string $cast_at = '', array $critiques = array() ): void {
		$result = ( new Votes_Repository() )->create_judge_ballot( $competition_id, $category, $judge_id, $scores, $critiques );
		self::record( $result, $competition_id, $category, array( 'judge_id' => $judge_id ), $scores, $cast_at );
	}

	/**
	 * Fail the test if the ballot wasn't recorded, and date it if asked.
	 *
	 * @param int|\WP_Error             $result         What the repository returned.
	 * @param int                       $competition_id Competition ID.
	 * @param string                    $category       Category slug.
	 * @param array<string, int|string> $voter          Column naming the voter => the voter.
	 * @param int[]                     $scores         Image ID => score.
	 * @param string                    $cast_at        Vote time; none to leave it.
	 */
	private static function record( $result, int $competition_id, string $category, array $voter, array $scores, string $cast_at ): void {
		Assert::assertIsInt( $result, is_wp_error( $result ) ? 'The ballot was refused: ' . $result->get_error_code() : '' );
		Assert::assertSame( count( $scores ), $result, 'Some of the ballot was already recorded for this voter.' );

		if ( '' === $cast_at ) {
			return;
		}

		global $wpdb;
		$table  = ( new Votes_Repository() )->table();
		$column = key( $voter );
		$images = implode( ',', array_map( 'intval', array_keys( $scores ) ) );
		$where  = $wpdb->prepare( "competition_id = %d AND category = %s AND {$column} = %s AND image_id IN ({$images})", $competition_id, $category, current( $voter ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Counted first: MySQL's affected rows leave out a row whose time already matches.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		Assert::assertSame( $result, $found, 'The ballot to date was not found.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET created_at = %s WHERE {$where}", $cast_at ) );
		Assert::assertNotFalse( $dated, 'The ballot was not dated: ' . $wpdb->last_error );
	}
}
