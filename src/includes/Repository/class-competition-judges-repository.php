<?php
/**
 * Repository for the judges assigned to a competition.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use WP_Error;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Repository for competition-judge assignments, each carrying the judge's private link token.
 *
 * @since 0.4.0
 *
 * @package PhotoCompetitionManager\Repository
 */
class Competition_Judges_Repository extends Abstract_Repository {

	/**
	 * Assign a judge to a competition.
	 *
	 * An already-assigned judge keeps their existing token and number. A new
	 * one gets the number after the highest in the competition, so nobody
	 * else's changes.
	 *
	 * @since 0.4.0
	 * @param int $competition_id Competition ID.
	 * @param int $judge_id       Judge ID.
	 * @return string|WP_Error The raw link token or error.
	 */
	public function assign( int $competition_id, int $judge_id ) {
		global $wpdb;

		if ( $competition_id <= 0 || ! ( new Judges_Repository() )->find( $judge_id ) ) {
			return new WP_Error( 'invalid_data', __( 'Invalid competition or judge.', 'photo-competition-manager' ) );
		}

		$existing = $this->existing_token( $competition_id, $judge_id );
		if ( null !== $existing ) {
			return $existing;
		}

		$token = bin2hex( random_bytes( 32 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$highest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(judge_number) FROM %i WHERE competition_id = %d', $this->table(), $competition_id ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$this->table(),
			array(
				'competition_id' => $competition_id,
				'judge_id'       => $judge_id,
				'judge_number'   => $highest + 1,
				'token'          => $token,
				'created_at'     => utc_time(),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			// A concurrent assign may have won the unique key.
			$existing = $this->existing_token( $competition_id, $judge_id );
			if ( null !== $existing ) {
				return $existing;
			}

			return new WP_Error( 'db_insert_failed', __( 'Could not assign the judge.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return $token;
	}

	/**
	 * Remove a judge from a competition, revoking their link and deleting their draft ballots. Their votes stay.
	 *
	 * @since 0.4.0
	 * @param int $competition_id Competition ID.
	 * @param int $judge_id       Judge ID.
	 * @return bool
	 */
	public function unassign( int $competition_id, int $judge_id ): bool {
		global $wpdb;

		$assignment = array(
			'competition_id' => $competition_id,
			'judge_id'       => $judge_id,
		);

		// The link goes first, so it can't save another score.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $this->table(), $assignment, array( '%d', '%d' ) )
			&& ( new Draft_Scores_Repository() )->delete( $assignment );
	}

	/**
	 * Judges assigned to a competition, with their link token, number (judge_number) and email-sent time.
	 *
	 * @since 0.4.0
	 * @param int $competition_id Competition ID.
	 * @return object[]
	 */
	public function judges_for( int $competition_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT j.*, cj.token, cj.judge_number, cj.sent_at FROM %i AS cj
				INNER JOIN %i AS j ON j.id = cj.judge_id
				WHERE cj.competition_id = %d
				ORDER BY j.name, j.id',
				$this->table(),
				$wpdb->prefix . 'photocomp_judges',
				$competition_id
			)
		);

		return $rows ? $rows : array();
	}

	/**
	 * The competitions a judge is assigned to.
	 *
	 * @since 0.8.0
	 * @param int $judge_id Judge ID.
	 * @return int[] Competition IDs.
	 */
	public function competitions_for( int $judge_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT competition_id FROM %i WHERE judge_id = %d', $this->table(), $judge_id ) ) );
	}

	/**
	 * Some judges' assignments, without their link tokens.
	 *
	 * @since 0.8.0
	 * @param int[] $judge_ids Judge IDs.
	 * @return object[] Objects with judge_id, competition_id and sent_at.
	 */
	public function find_by_judges( array $judge_ids ): array {
		global $wpdb;

		$judge_ids = array_values( array_unique( array_map( 'intval', $judge_ids ) ) );
		if ( ! $judge_ids ) {
			return array();
		}
		$ids = implode( ',', array_fill( 0, count( $judge_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $ids holds only placeholders, one per judge.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT judge_id, competition_id, sent_at FROM %i WHERE judge_id IN ({$ids}) ORDER BY competition_id, judge_id",
				$this->table(),
				...$judge_ids
			)
		);
		// phpcs:enable

		return $rows ? $rows : array();
	}

	/**
	 * Find an assignment by its link token.
	 *
	 * @since 0.4.0
	 * @param string $token Raw link token.
	 * @return object|null Object with competition_id, judge_id, judge_number, name and email.
	 */
	public function find_by_token( string $token ): ?object {
		global $wpdb;

		if ( '' === $token ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT cj.competition_id, cj.judge_id, cj.judge_number, j.name, j.email FROM %i AS cj
				INNER JOIN %i AS j ON j.id = cj.judge_id
				WHERE cj.token = %s
				LIMIT 1',
				$this->table(),
				$wpdb->prefix . 'photocomp_judges',
				$token
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Record that the judge's link email was sent.
	 *
	 * @since 0.4.0
	 * @param int $competition_id Competition ID.
	 * @param int $judge_id       Judge ID.
	 * @return void
	 */
	public function mark_sent( int $competition_id, int $judge_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$this->table(),
			array( 'sent_at' => utc_time() ),
			array(
				'competition_id' => $competition_id,
				'judge_id'       => $judge_id,
			),
			array( '%s' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * Delete every judge assignment for a competition.
	 *
	 * @since 0.4.0
	 * @param int $competition_id Competition ID.
	 * @return void
	 */
	public function delete_by_competition( int $competition_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $this->table(), array( 'competition_id' => $competition_id ), array( '%d' ) );
	}

	/**
	 * Look up an assignment's existing token.
	 *
	 * @param int $competition_id Competition ID.
	 * @param int $judge_id       Judge ID.
	 * @return string|null
	 */
	private function existing_token( int $competition_id, int $judge_id ): ?string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$token = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT token FROM %i WHERE competition_id = %d AND judge_id = %d',
				$this->table(),
				$competition_id,
				$judge_id
			)
		);

		return $token ? (string) $token : null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function table_suffix(): string {
		return 'photocomp_competition_judges';
	}
}
