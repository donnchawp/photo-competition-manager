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

		self::record( ( new Votes_Repository() )->create_ballot( $competition_id, $category, $voter, $scores ), $competition_id, $category, $scores, 'voter_name', $voter, $cast_at );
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
		self::record( ( new Votes_Repository() )->create_anonymous_ballot( $competition_id, $category, $voting_token_id, $scores ), $competition_id, $category, $scores, 'voting_token_id', $voting_token_id, $cast_at );
	}

	/**
	 * Cast a judge's ballot.
	 *
	 * @param int            $competition_id Competition ID.
	 * @param string         $category       Category slug.
	 * @param int            $judge_id       Judge ID.
	 * @param array<int,int> $scores         Image ID => score.
	 * @param string         $cast_at        Vote time (UTC, Y-m-d H:i:s); now when empty.
	 */
	public static function cast_by_judge( int $competition_id, string $category, int $judge_id, array $scores, string $cast_at = '' ): void {
		self::record( ( new Votes_Repository() )->create_judge_ballot( $competition_id, $category, $judge_id, $scores ), $competition_id, $category, $scores, 'judge_id', $judge_id, $cast_at );
	}

	/**
	 * Fail the test if the ballot wasn't recorded, and date it if asked.
	 *
	 * @param int|\WP_Error $result         What the repository returned.
	 * @param int           $competition_id Competition ID.
	 * @param string        $category       Category slug.
	 * @param int[]         $scores         Image ID => score.
	 * @param string        $voter_column   Column naming the voter.
	 * @param int|string    $voter          The voter.
	 * @param string        $cast_at        Vote time; none to leave it.
	 */
	private static function record( $result, int $competition_id, string $category, array $scores, string $voter_column, $voter, string $cast_at ): void {
		Assert::assertIsInt( $result, is_wp_error( $result ) ? 'The ballot was refused: ' . $result->get_error_code() : '' );

		if ( '' === $cast_at ) {
			return;
		}

		global $wpdb;
		$dated = 0;
		foreach ( array_keys( $scores ) as $image_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$dated += (int) $wpdb->update(
				( new Votes_Repository() )->table(),
				array( 'created_at' => $cast_at ),
				array(
					'competition_id' => $competition_id,
					'category'       => $category,
					'image_id'       => $image_id,
					$voter_column    => $voter,
				)
			);
		}
		Assert::assertSame( $result, $dated, 'The ballot was not dated.' );
	}
}
