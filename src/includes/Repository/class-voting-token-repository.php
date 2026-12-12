<?php
/**
 * Repository for voting tokens.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use WP_Error;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Repository for voting authentication tokens.
 *
 * @package PhotoCompetitionManager\Repository
 */
class Voting_Token_Repository extends Abstract_Repository {

	/**
	 * Give a member a voting token for a category: renew their one token, or
	 * create it if they have none.
	 *
	 * A member has one token per competition and category, and their ballot
	 * hangs off it. Renewing gives it a new hash and expiry, so the old link
	 * stops working and the ballot stays with the member. Resetting
	 * created_at keeps has_recent_token() counting the renewal as recent.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $member_id      Member ID.
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $token_hash     Hashed token.
	 * @param string $expires_at     Expiration datetime.
	 * @return int|WP_Error Token ID or error.
	 */
	public function renew( int $member_id, int $competition_id, string $category, string $token_hash, string $expires_at ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new WP_Error( 'missing_table', __( 'Voting token table is not available.', 'photo-competition-manager' ) );
		}

		if ( $member_id <= 0 || $competition_id <= 0 || empty( $category ) || empty( $token_hash ) || empty( $expires_at ) ) {
			return new WP_Error( 'invalid_data', __( 'Invalid token data provided.', 'photo-competition-manager' ) );
		}

		$payload = array(
			'token_hash' => $token_hash,
			'expires_at' => $expires_at,
			'created_at' => utc_time(),
		);

		// Renew the member's token, and insert one only when there's none.
		// INSERT ... ON DUPLICATE KEY UPDATE would add a second token to a
		// table that doesn't have its unique key yet.
		$token_id = $this->member_token_id( $member_id, $competition_id, $category );

		if ( $token_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update( $this->table(), $payload, array( 'id' => $token_id ), array( '%s', '%s', '%s' ), array( '%d' ) );

			if ( false === $updated ) {
				return new WP_Error( 'db_update_failed', __( 'Could not renew voting token.', 'photo-competition-manager' ), $wpdb->last_error );
			}

			return $token_id;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert(
			$this->table(),
			array(
				'member_id'      => $member_id,
				'competition_id' => $competition_id,
				'category'       => $category,
			) + $payload,
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'Could not create voting token.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * The ID of a member's one voting token for a category, or 0 if they
	 * have none.
	 *
	 * A table without its unique key can hold several. Then the earliest
	 * with votes holds the member's ballot, so it's the one. With no ballot,
	 * it's the latest: the link the member last asked for.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $member_id      Member ID.
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return int
	 */
	public function member_token_id( int $member_id, int $competition_id, string $category ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$token_ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE member_id = %d AND competition_id = %d AND category = %s ORDER BY id',
				$this->table(),
				$member_id,
				$competition_id,
				$category
			)
		);
		$token_ids = array_map( 'intval', $token_ids );
		$votes     = new Votes_Repository();

		foreach ( $token_ids as $token_id ) {
			if ( $votes->has_voted_with_token( $token_id ) ) {
				return $token_id;
			}
		}

		return (int) end( $token_ids );
	}

	/**
	 * The members who have cast a ballot with their voting link in a category.
	 *
	 * @since 0.5.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return array<int, int> Member IDs.
	 */
	public function voted_member_ids( int $competition_id, string $category ): array {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT t.member_id FROM %i AS t INNER JOIN %i AS v ON v.voting_token_id = t.id WHERE t.competition_id = %d AND t.category = %s',
				$this->table(),
				$wpdb->prefix . 'photocomp_votes',
				$competition_id,
				$category
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Find a valid token by hash.
	 *
	 * Tokens belonging to deactivated members are treated as invalid.
	 * Records the first access timestamp if this is the first time the token is used.
	 *
	 * @param string $token_hash Hashed token.
	 * @return object|null Token record or null if not found/invalid.
	 */
	public function find_valid_token( string $token_hash ) {
		global $wpdb;

		if ( ! $this->table_exists() || empty( $token_hash ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$token = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT t.* FROM %i AS t
				INNER JOIN %i AS m ON m.id = t.member_id AND m.active = 1
				WHERE t.token_hash = %s
				AND t.expires_at > %s
				LIMIT 1',
				$this->table(),
				$wpdb->prefix . 'photocomp_members',
				$token_hash,
				utc_time()
			)
		);

		// Track first access if token is found and hasn't been accessed before.
		if ( $token && null === $token->first_accessed_at ) {
			$now = utc_time();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$this->table(),
				array( 'first_accessed_at' => $now ),
				array( 'id' => $token->id ),
				array( '%s' ),
				array( '%d' )
			);

			// Update the token object to reflect the change.
			$token->first_accessed_at = $now;
		}

		return $token;
	}

	/**
	 * Clean up expired tokens.
	 *
	 * @return int|false Number of deleted rows or false on failure.
	 */
	public function cleanup_expired() {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->query(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %s',
				$this->table(),
				utc_time()
			)
		);
	}

	/**
	 * Check if member has a recent unused token for competition/category.
	 *
	 * @param int    $member_id      Member ID.
	 * @param int    $competition_id Competition ID.
	 * @param string $category        Category slug.
	 * @return bool
	 */
	public function has_recent_token( int $member_id, int $competition_id, string $category ): bool {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return false;
		}

		// Check for tokens created in the last 5 minutes that are still valid.
		$now              = utc_time();
		$recent_threshold = utc_time( -5 * MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				WHERE member_id = %d
				AND competition_id = %d
				AND category = %s
				AND expires_at > %s
				AND created_at > %s',
				$this->table(),
				$member_id,
				$competition_id,
				$category,
				$now,
				$recent_threshold
			)
		);

		return $count > 0;
	}

	/**
	 * Get tracking data for all members in a competition.
	 *
	 * Returns array indexed by member_id with when the member first opened
	 * their link, or null if they haven't.
	 *
	 * @since 0.1.0
	 * @param int $competition_id Competition ID.
	 * @return array<int, object> Array of tracking data indexed by member_id.
	 */
	public function get_tracking_by_competition( int $competition_id ): array {
		global $wpdb;

		if ( ! $this->table_exists() || $competition_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT
					member_id,
					MIN(first_accessed_at) as first_opened_at
				FROM %i
				WHERE competition_id = %d
				GROUP BY member_id',
				$this->table(),
				$competition_id
			)
		);

		$tracking = array();
		foreach ( $results as $row ) {
			$tracking[ (int) $row->member_id ] = $row;
		}

		return $tracking;
	}

	/**
	 * Delete all voting tokens for a competition and category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return bool
	 */
	public function delete_by_competition_and_category( int $competition_id, string $category ): bool {
		global $wpdb;

		if ( ! $this->table_exists() || $competition_id <= 0 || empty( $category ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->table(),
			array(
				'competition_id' => $competition_id,
				'category'       => $category,
			),
			array( '%d', '%s' )
		);

		return false !== $deleted;
	}

	/**
	 * Delete all voting tokens for a competition.
	 *
	 * @param int $competition_id Competition ID.
	 * @return bool
	 */
	public function delete_by_competition( int $competition_id ): bool {
		global $wpdb;

		if ( ! $this->table_exists() || $competition_id <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->table(),
			array( 'competition_id' => $competition_id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Delete all of a member's voting tokens. Votes cast with them stay.
	 *
	 * @since 0.4.0
	 *
	 * @param int $member_id Member ID.
	 * @return bool
	 */
	public function delete_by_member( int $member_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $this->table(), array( 'member_id' => $member_id ), array( '%d' ) );
	}

	/**
	 * When a voting link stops working: when its competition closes, since
	 * members may vote days after the email arrives, or a week from now when
	 * the competition has no close date.
	 *
	 * @since 0.7.0 Was an hour after sending.
	 *
	 * @param string|null $close_date The competition's close date, in UTC.
	 * @return string UTC datetime.
	 */
	public static function expires_at_for( ?string $close_date ): string {
		return empty( $close_date ) ? utc_time( WEEK_IN_SECONDS ) : $close_date;
	}

	/**
	 * Keep a competition's working links working until its new close date.
	 * Links that stopped working at the old close date work again, so
	 * extending a date that has passed brings them back; other links that
	 * have stopped working stay stopped.
	 *
	 * @since 0.7.0
	 *
	 * @param int         $competition_id Competition ID.
	 * @param string|null $close_date     The new close date, in UTC.
	 * @param string|null $old_close_date The close date it replaces, in UTC.
	 * @return bool
	 */
	public function follow_close_date( int $competition_id, ?string $close_date, ?string $old_close_date = null ): bool {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->query(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'UPDATE %i SET expires_at = %s WHERE competition_id = %d AND ( expires_at > %s OR expires_at = %s )',
				$this->table(),
				self::expires_at_for( $close_date ),
				$competition_id,
				utc_time(),
				(string) $old_close_date
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function table_suffix(): string {
		return 'photocomp_voting_tokens';
	}
}
