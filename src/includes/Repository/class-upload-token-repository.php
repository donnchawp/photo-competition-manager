<?php
/**
 * Repository for upload tokens.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use WP_Error;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Repository for upload authentication tokens.
 *
 * @package PhotoCompetitionManager\Repository
 */
class Upload_Token_Repository extends Abstract_Repository {

	/**
	 * Find or create an upload token for a member and competition.
	 *
	 * Returns existing token if one exists, otherwise creates a new one.
	 * This ensures only one token per member per competition.
	 *
	 * @param int $member_id      Member ID.
	 * @param int $competition_id Competition ID.
	 * @return object|WP_Error Token object or error.
	 */
	public function find_or_create( int $member_id, int $competition_id ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new WP_Error( 'missing_table', __( 'Upload token table is not available.', 'photo-competition-manager' ) );
		}

		if ( $member_id <= 0 || $competition_id <= 0 ) {
			return new WP_Error( 'invalid_data', __( 'Invalid member or competition ID.', 'photo-competition-manager' ) );
		}

		// Try to find existing token. A table whose upgrade to the unique key
		// hasn't run may hold more than one: the earliest is the member's.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i
				WHERE member_id = %d
				AND competition_id = %d
				ORDER BY id
				LIMIT 1',
				$this->table(),
				$member_id,
				$competition_id
			)
		);

		if ( $existing ) {
			// Refresh token if expired.
			if ( $existing->expires_at < utc_time() ) {
				$new_token      = bin2hex( random_bytes( 32 ) );
				$new_expires_at = utc_time( 2 * WEEK_IN_SECONDS );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$updated = $wpdb->update(
					$this->table(),
					array(
						'token'      => $new_token,
						'expires_at' => $new_expires_at,
					),
					array( 'id' => $existing->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				if ( false === $updated ) {
					return new WP_Error( 'db_update_failed', __( 'Could not refresh token.', 'photo-competition-manager' ) );
				}

				// Return updated token object.
				$existing->token      = $new_token;
				$existing->expires_at = $new_expires_at;
			}

			return $existing;
		}

		// Create new token.
		$token_string = bin2hex( random_bytes( 32 ) );
		$expires_at   = utc_time( 2 * WEEK_IN_SECONDS );

		$payload = array(
			'member_id'      => $member_id,
			'competition_id' => $competition_id,
			'token'          => $token_string,
			'expires_at'     => $expires_at,
			'created_at'     => utc_time(),
		);

		$format = array( '%d', '%d', '%s', '%s', '%s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( $this->table(), $payload, $format );

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'Could not create upload token.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		// Return the newly created token.
		$token_id = (int) $wpdb->insert_id;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$token = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->table(),
				$token_id
			)
		);

		return $token ? $token : new WP_Error( 'token_not_found', __( 'Token was created but could not be retrieved.', 'photo-competition-manager' ) );
	}

	/**
	 * Find a valid token by token string.
	 *
	 * Tokens belonging to deactivated members are treated as invalid.
	 * Records the first access timestamp if this is the first time the token is used.
	 *
	 * @param string $token_string Token string.
	 * @return object|null Token record or null if not found/invalid.
	 */
	public function find_valid_token( string $token_string ) {
		global $wpdb;

		if ( ! $this->table_exists() || empty( $token_string ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$token = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT t.* FROM %i AS t
				INNER JOIN %i AS m ON m.id = t.member_id AND m.active = 1
				WHERE t.token = %s
				AND t.expires_at > %s
				LIMIT 1',
				$this->table(),
				$wpdb->prefix . 'photocomp_members',
				$token_string,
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
	 * Check if member has a recent unused token for competition.
	 *
	 * @param int $member_id      Member ID.
	 * @param int $competition_id Competition ID.
	 * @return bool
	 */
	/**
	 * Check if a member has been sent an email within the rate limit window.
	 *
	 * @param int $member_id      Member ID.
	 * @param int $competition_id Competition ID.
	 * @return bool True if an email was sent within the last 5 minutes.
	 */
	public function has_recent_email_send( int $member_id, int $competition_id ): bool {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return false;
		}

		// Check if sent_at is within the last 5 minutes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i
				WHERE member_id = %d
				AND competition_id = %d
				AND sent_at IS NOT NULL
				AND sent_at > DATE_SUB(%s, INTERVAL 5 MINUTE)',
				$this->table(),
				$member_id,
				$competition_id,
				utc_time()
			)
		);

		return $count > 0;
	}

	/**
	 * The members who have been emailed an upload link for a competition that
	 * still works.
	 *
	 * @since 0.6.0
	 * @param int $competition_id Competition ID.
	 * @return int[]
	 */
	public function sent_member_ids( int $competition_id ): array {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT member_id FROM %i WHERE competition_id = %d AND sent_at IS NOT NULL AND expires_at > %s',
				$this->table(),
				$competition_id,
				utc_time()
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * When an upload link for a competition was last emailed, to anyone.
	 *
	 * @since 0.8.0
	 * @param int $competition_id Competition ID.
	 * @return string|null UTC time, or null when none ever was.
	 */
	public function last_sent_at( int $competition_id ): ?string {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$sent = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sent_at) FROM %i WHERE competition_id = %d', $this->table(), $competition_id ) );

		return is_string( $sent ) ? $sent : null;
	}

	/**
	 * Record that an upload-link email was sent for a token.
	 *
	 * @since 0.3.0
	 * @param int $token_id Token row ID.
	 * @return void
	 */
	public function mark_sent( int $token_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$this->table(),
			array( 'sent_at' => utc_time() ),
			array( 'id' => $token_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Generate an upload URL for a member using their existing or new token.
	 *
	 * Finds existing token or creates one if needed. Does not update sent_at.
	 *
	 * @since 0.1.0
	 * @param int    $competition_id  Competition ID.
	 * @param int    $member_id       Member ID.
	 * @param string $upload_page_url Base URL of the upload page containing the [competition_upload] shortcode.
	 * @return string|WP_Error Upload URL with token on success, WP_Error on failure.
	 */
	public function generate_upload_url( int $competition_id, int $member_id, string $upload_page_url ) {
		// Validate competition and member.
		$competitions_repo = new Competitions_Repository();
		$members_repo      = new Members_Repository();

		$competition = $competitions_repo->find( $competition_id );
		if ( ! $competition ) {
			return new \WP_Error( 'missing_competition', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$member = $members_repo->find( $member_id );
		if ( ! $member ) {
			return new \WP_Error( 'missing_member', __( 'Member not found.', 'photo-competition-manager' ) );
		}

		// Get or create token.
		$token_obj = $this->find_or_create( $member_id, $competition_id );
		if ( is_wp_error( $token_obj ) ) {
			return $token_obj;
		}

		// Build magic link using the token from the database.
		$upload_url = add_query_arg(
			array(
				'token'       => $token_obj->token,
				'competition' => $competition->slug,
			),
			$upload_page_url
		);

		return $upload_url;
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
	 * Delete all upload tokens for a competition.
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
	 * Delete a member's upload token for one competition, revoking their link.
	 *
	 * @since 0.4.0
	 *
	 * @param int $member_id      Member ID.
	 * @param int $competition_id Competition ID.
	 * @return bool
	 */
	public function delete_for( int $member_id, int $competition_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete(
			$this->table(),
			array(
				'member_id'      => $member_id,
				'competition_id' => $competition_id,
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * Delete all of a member's upload tokens.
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
	 * {@inheritDoc}
	 */
	protected function table_suffix(): string {
		return 'photocomp_upload_tokens';
	}
}
