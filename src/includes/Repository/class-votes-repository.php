<?php
/**
 * Repository for votes table.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use WP_Error;
use function PhotoCompetitionManager\Support\utc_time;

/**
 * Repository for votes.
 *
 * @package PhotoCompetitionManager\Repository
 */
class Votes_Repository extends Abstract_Repository {

	/**
	 * How admin screens and exports name each vote's voter: the judge's label, else
	 * the voter's name, else the voting link's token, as a voting-link vote has no name.
	 *
	 * @since 0.4.0
	 *
	 * @param object[] $votes Vote rows.
	 * @return string[] A label per vote, with the votes' keys.
	 */
	public function voter_labels( array $votes ): array {
		$judges       = new Judges_Repository();
		$judge_labels = array();

		return array_map(
			function ( object $vote ) use ( $judges, &$judge_labels ): string {
				if ( empty( $vote->judge_id ) ) {
					return $vote->voter_name ? $vote->voter_name : 'Token #' . $vote->voting_token_id;
				}

				$judge_id = (int) $vote->judge_id;

				return $judge_labels[ $judge_id ] ??= $judges->vote_label( $judge_id );
			},
			$votes
		);
	}

	/**
	 * Table suffix.
	 *
	 * @return string
	 */
	protected function table_suffix(): string {
		return 'photocomp_votes';
	}

	/**
	 * Record a token voter's ballot: all of its votes, or none.
	 *
	 * @since 0.4.0
	 *
	 * @param int            $competition_id  Competition ID.
	 * @param string         $category        Category slug.
	 * @param int            $voting_token_id Voting token ID.
	 * @param array<int,int> $scores          Image ID => score.
	 * @return int|WP_Error Number of votes recorded, or error.
	 */
	public function create_anonymous_ballot( int $competition_id, string $category, int $voting_token_id, array $scores ) {
		if ( $voting_token_id <= 0 ) {
			return new WP_Error( 'missing_token_id', __( 'Voting token ID is required.', 'photo-competition-manager' ) );
		}

		return $this->insert_ballot( $competition_id, $category, 'voting_token_id', (string) $voting_token_id, $scores );
	}

	/**
	 * Record a named voter's ballot: all of its votes, or none.
	 *
	 * @since 0.4.0
	 *
	 * @param int            $competition_id Competition ID.
	 * @param string         $category       Category slug.
	 * @param string         $voter_name     Voter name.
	 * @param array<int,int> $scores         Image ID => score.
	 * @return int|WP_Error Number of votes recorded, or error.
	 */
	public function create_ballot( int $competition_id, string $category, string $voter_name, array $scores ) {
		if ( empty( $voter_name ) ) {
			return new WP_Error( 'missing_voter_name', __( 'Voter name is required.', 'photo-competition-manager' ) );
		}

		return $this->insert_ballot( $competition_id, $category, 'voter_name', $voter_name, $scores );
	}

	/**
	 * Record a judge's ballot: all of its votes with their critiques, or none.
	 *
	 * @since 0.4.0
	 * @since 0.8.0 Takes the critiques.
	 *
	 * @param int               $competition_id Competition ID.
	 * @param string            $category       Category slug.
	 * @param int               $judge_id       Judge ID.
	 * @param array<int,int>    $scores         Image ID => score.
	 * @param array<int,string> $critiques      Image ID => critique, for images with a score.
	 * @return int|WP_Error Number of votes recorded, or error.
	 */
	public function create_judge_ballot( int $competition_id, string $category, int $judge_id, array $scores, array $critiques = array() ) {
		if ( $judge_id <= 0 ) {
			return new WP_Error( 'missing_judge_id', __( 'Judge ID is required.', 'photo-competition-manager' ) );
		}

		return $this->insert_ballot( $competition_id, $category, 'judge_id', (string) $judge_id, $scores, $critiques );
	}

	/**
	 * Whether a judge has a ballot in a category.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param int    $judge_id       Judge ID.
	 * @return bool
	 */
	public function has_judge_voted( int $competition_id, string $category, int $judge_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return null !== $wpdb->get_var(
			$wpdb->prepare(
				'SELECT 1 FROM %i WHERE competition_id = %d AND category = %s AND judge_id = %d LIMIT 1',
				$this->table(),
				$competition_id,
				$category,
				$judge_id
			)
		);
	}

	/**
	 * IDs of the judges who have a ballot in a category.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return int[]
	 */
	public function judges_with_ballot( int $competition_id, string $category ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT judge_id FROM %i WHERE competition_id = %d AND category = %s AND judge_id IS NOT NULL',
				$this->table(),
				$competition_id,
				$category
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Insert a ballot in one statement, so it goes in whole or not at all.
	 * A voter gets one vote per image: the table's unique keys turn a vote
	 * that's already there into an insert of no rows.
	 *
	 * @since 0.4.0
	 *
	 * @param int               $competition_id Competition ID.
	 * @param string            $category       Category slug.
	 * @param string            $voter_column   voting_token_id, voter_name or judge_id.
	 * @param string            $voter          The voter's token ID, name or judge ID.
	 * @param array<int,int>    $scores         Image ID => score.
	 * @param array<int,string> $critiques      Image ID => critique.
	 * @return int|WP_Error Number of votes recorded, or error.
	 */
	private function insert_ballot( int $competition_id, string $category, string $voter_column, string $voter, array $scores, array $critiques = array() ) {
		global $wpdb;

		if ( empty( $scores ) ) {
			return new WP_Error( 'empty_ballot', __( 'A ballot needs at least one vote.', 'photo-competition-manager' ) );
		}

		if ( min( $scores ) < 0 ) {
			return new WP_Error( 'invalid_score', __( 'Score must be non-negative.', 'photo-competition-manager' ) );
		}

		$rows   = array();
		$values = array( $this->table(), $voter_column );
		$now    = utc_time();
		foreach ( $scores as $image_id => $score ) {
			$rows[] = "(%d, %s, %s, %d, %d, NULLIF(%s, ''), %s)";
			array_push( $values, $competition_id, $category, $voter, (int) $image_id, (int) $score, $critiques[ $image_id ] ?? '', $now );
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One row of placeholders per vote; the count matches at runtime.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $rows only holds literal placeholders.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (competition_id, category, %i, image_id, score, critique, created_at)
				VALUES ' . implode( ', ', $rows ) . '
				ON DUPLICATE KEY UPDATE id = id',
				$values
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		if ( false === $inserted ) {
			return new WP_Error( 'insert_failed', __( 'Could not record the vote.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		if ( 0 === $inserted ) {
			return new WP_Error( 'duplicate_vote', __( 'This image already has a vote from this voter.', 'photo-competition-manager' ) );
		}

		return $inserted;
	}

	/**
	 * Get all votes for a competition.
	 *
	 * @param int         $competition_id Competition ID.
	 * @param string|null $category       Optional category filter.
	 * @return array<object>
	 */
	public function find_by_competition( int $competition_id, ?string $category = null ): array {
		global $wpdb;

		$query        = 'SELECT * FROM %i WHERE competition_id = %d';
		$prepare_args = array( $this->table(), $competition_id );

		if ( null !== $category ) {
			$query         .= ' AND category = %s';
			$prepare_args[] = $category;
		}

		$query .= ' ORDER BY created_at DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query contains only placeholders (%d, %s), not user input.
		return $wpdb->get_results( $wpdb->prepare( $query, ...$prepare_args ) );
	}

	/**
	 * Get all votes for a specific image.
	 *
	 * @param int $image_id Image ID.
	 * @return array<object>
	 */
	public function find_by_image( int $image_id ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE image_id = %d ORDER BY created_at DESC',
			$this->table(),
			$image_id
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $sql );
	}

	/**
	 * The critiques judges wrote about some images, without saying who wrote them.
	 *
	 * @since 0.8.0
	 *
	 * @param array<int|string> $image_ids Image IDs.
	 * @return array<int, string[]> Image ID => its critiques, oldest first. An image without any is left out.
	 */
	public function critiques_for_images( array $image_ids ): array {
		global $wpdb;

		if ( ! $image_ids ) {
			return array();
		}

		$ids = implode( ',', array_fill( 0, count( $image_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $ids holds only placeholders, one per image.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT image_id, critique FROM %i WHERE image_id IN ({$ids}) AND critique IS NOT NULL ORDER BY id", $this->table(), ...array_values( $image_ids ) ) );

		$critiques = array();
		foreach ( (array) $rows as $row ) {
			$critiques[ (int) $row->image_id ][] = (string) $row->critique;
		}

		return $critiques;
	}

	/**
	 * A vote a judge wrote a critique with.
	 *
	 * @since 0.8.0
	 *
	 * @param int $vote_id Vote ID.
	 * @return object|null The vote, or null when it's gone or the judge wrote nothing.
	 */
	public function find_with_critique( int $vote_id ): ?object {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND critique IS NOT NULL', $this->table(), $vote_id ) );
	}

	/**
	 * Replace the critique a judge wrote with a vote, and note when.
	 *
	 * @since 0.8.0
	 *
	 * @param int    $vote_id  Vote ID.
	 * @param string $critique Critique, or '' to remove it.
	 * @return bool Whether it was saved.
	 */
	public function update_critique( int $vote_id, string $critique ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->update(
			$this->table(),
			array(
				'critique'           => '' === $critique ? null : $critique,
				'critique_edited_at' => utc_time(),
			),
			array( 'id' => $vote_id )
		);
	}

	/**
	 * Check if voting token has already been used to vote.
	 *
	 * @param int $voting_token_id Voting token ID.
	 * @return bool
	 */
	public function has_voted_with_token( int $voting_token_id ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE voting_token_id = %d',
			$this->table(),
			$voting_token_id
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $sql );

		return $count > 0;
	}

	/**
	 * Count the votes cast with a member's voting links.
	 *
	 * @since 0.4.0
	 *
	 * @param int $member_id Member ID.
	 * @return int
	 */
	public function count_by_member_tokens( int $member_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i AS v INNER JOIN %i AS t ON t.id = v.voting_token_id WHERE t.member_id = %d',
				$this->table(),
				( new Voting_Token_Repository() )->table(),
				$member_id
			)
		);
	}

	/**
	 * The votes some members cast: with their voting links, or under their
	 * names, matched as named voting matches them. Each vote once, with only
	 * its ID, competition, category, entry and score: never the voter's name
	 * or token.
	 *
	 * @since 0.4.0
	 *
	 * @param int[]    $member_ids  Member IDs.
	 * @param string[] $voter_names The members' names, as a named voter gives them.
	 * @return array<int, object>
	 */
	public function find_cast_by_members( array $member_ids, array $voter_names ): array {
		global $wpdb;

		$member_ids  = array_values( array_unique( array_map( 'intval', $member_ids ) ) );
		$voter_names = array_values( array_unique( $voter_names ) );
		$ids         = $member_ids ? implode( ',', array_fill( 0, count( $member_ids ), '%d' ) ) : 'NULL';
		$names       = $voter_names ? implode( ',', array_fill( 0, count( $voter_names ), '%s' ) ) : 'NULL';

		// Two indexed lookups rather than one OR across the join, which scans
		// every vote. UNION drops a vote both find.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $ids and $names hold only placeholders, one per value.
		$votes = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.id, v.competition_id, v.category, v.image_id, v.score FROM %i AS v
				JOIN %i AS t ON t.id = v.voting_token_id
				WHERE t.member_id IN ({$ids})
				UNION
				SELECT id, competition_id, category, image_id, score FROM %i
				WHERE voter_name IN ({$names})
				ORDER BY competition_id, category, id",
				$this->table(),
				( new Voting_Token_Repository() )->table(),
				...array_merge( $member_ids, array( $this->table() ), $voter_names )
			)
		);
		// phpcs:enable

		return $votes;
	}

	/**
	 * The votes some judges cast, with each image's number as the judges saw
	 * it. Nothing about whose image each was.
	 *
	 * @since 0.8.0
	 *
	 * @param int[] $judge_ids Judge IDs.
	 * @return array<int, object> Objects with id, judge_id, competition_id, category, image_number, score, critique and critique_edited_at.
	 */
	public function find_cast_by_judges( array $judge_ids ): array {
		global $wpdb;

		$judge_ids = array_values( array_unique( array_map( 'intval', $judge_ids ) ) );
		if ( ! $judge_ids ) {
			return array();
		}
		$ids = implode( ',', array_fill( 0, count( $judge_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $ids holds only placeholders, one per judge.
		$votes = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.id, v.judge_id, v.competition_id, v.category, i.random_number AS image_number, v.score, v.critique, v.critique_edited_at
				FROM %i AS v
				LEFT JOIN %i AS i ON i.id = v.image_id
				WHERE v.judge_id IN ({$ids})
				ORDER BY v.competition_id, v.category, i.random_number, v.id",
				$this->table(),
				( new Images_Repository() )->table(),
				...$judge_ids
			)
		);
		// phpcs:enable

		return $votes ? $votes : array();
	}

	/**
	 * Count the votes cast under a name, matched as named voting matches it.
	 *
	 * @since 0.4.0
	 *
	 * @param string $voter_name Voter name.
	 * @return int
	 */
	public function count_by_voter( string $voter_name ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE voter_name = %s',
				$this->table(),
				$voter_name
			)
		);
	}

	/**
	 * Move every vote cast under a name to another name. Names match as named
	 * voting matches them: the voter_name column's collation ignores case,
	 * accents and trailing spaces.
	 *
	 * @since 0.4.0
	 *
	 * @param string $voter_name The name the votes were cast under.
	 * @param string $new_name   The name to give them.
	 * @return int|WP_Error Number of votes renamed, or error.
	 */
	public function rename_voter( string $voter_name, string $new_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$renamed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET voter_name = %s WHERE voter_name = %s',
				$this->table(),
				$new_name,
				$voter_name
			)
		);

		if ( false === $renamed ) {
			return new WP_Error( 'db_update_failed', __( 'Could not remove the member\'s name from the votes they cast.', 'photo-competition-manager' ), $wpdb->last_error );
		}

		return (int) $renamed;
	}

	/**
	 * Whether any votes have been cast in a competition.
	 *
	 * @since 0.4.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return bool
	 */
	public function has_votes( int $competition_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE competition_id = %d LIMIT 1', $this->table(), $competition_id ) );
	}

	/**
	 * Whether any votes have been cast in one of a competition's categories.
	 *
	 * @since 0.4.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return bool
	 */
	public function has_votes_in_category( int $competition_id, string $category ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE competition_id = %d AND category = %s LIMIT 1', $this->table(), $competition_id, $category ) );
	}

	/**
	 * Retrieve votes recorded with a specific token.
	 *
	 * @param int $voting_token_id Voting token ID.
	 * @return array<int, float> Map of image ID to score.
	 */
	public function get_votes_by_token( int $voting_token_id ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT image_id, score FROM %i WHERE voting_token_id = %d',
			$this->table(),
			$voting_token_id
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return array();
		}

		$votes = array();
		foreach ( $results as $row ) {
			$votes[ (int) $row['image_id'] ] = (float) $row['score'];
		}

		return $votes;
	}

	/**
	 * Retrieve votes for a named voter within a competition/category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $voter_name     Voter name.
	 * @return array<int, float> Map of image ID to score.
	 */
	public function get_votes_by_voter( int $competition_id, string $category, string $voter_name ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT image_id, score FROM %i WHERE competition_id = %d AND category = %s AND voter_name = %s',
			$this->table(),
			$competition_id,
			$category,
			$voter_name
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return array();
		}

		$votes = array();
		foreach ( $results as $row ) {
			$votes[ (int) $row['image_id'] ] = (float) $row['score'];
		}

		return $votes;
	}

	/**
	 * Check if voter has already voted in a category (for password-based voting).
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $voter_name     Voter name.
	 * @return bool
	 */
	public function has_voted( int $competition_id, string $category, string $voter_name ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE competition_id = %d AND category = %s AND voter_name = %s',
			$this->table(),
			$competition_id,
			$category,
			$voter_name
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $sql );

		return $count > 0;
	}

	/**
	 * Calculate scores for images in a competition.
	 *
	 * @param int         $competition_id Competition ID.
	 * @param string|null $category       Optional category filter.
	 * @return array<int, array{image_id: int, total_score: int, average_score: float, vote_count: int}>
	 */
	public function calculate_averages( int $competition_id, ?string $category = null ): array {
		global $wpdb;

		$query        = 'SELECT image_id, SUM(score) as total_score, AVG(score) as average_score, COUNT(*) as vote_count FROM %i WHERE competition_id = %d';
		$prepare_args = array( $this->table(), $competition_id );

		if ( null !== $category ) {
			$query         .= ' AND category = %s';
			$prepare_args[] = $category;
		}

		$query .= ' GROUP BY image_id ORDER BY total_score DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $query contains only placeholders (%d, %s), not user input.
		$results = $wpdb->get_results( $wpdb->prepare( $query, ...$prepare_args ), ARRAY_A );

		if ( ! is_array( $results ) ) {
			return array();
		}

		$processed = array();
		foreach ( $results as $row ) {
			$processed[ (int) $row['image_id'] ] = array(
				'image_id'      => (int) $row['image_id'],
				'total_score'   => (int) $row['total_score'],
				'average_score' => (float) $row['average_score'],
				'vote_count'    => (int) $row['vote_count'],
			);
		}

		return $processed;
	}

	/**
	 * Delete all votes for a competition and category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @return bool
	 */
	public function delete_by_competition_and_category( int $competition_id, string $category ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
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
	 * Delete all votes for a competition.
	 *
	 * @param int $competition_id Competition ID.
	 * @return bool
	 */
	public function delete_by_competition( int $competition_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->table(),
			array( 'competition_id' => $competition_id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Get all votes for a competition, including voter name.
	 *
	 * @param int $competition_id Competition ID.
	 * @return array<object>
	 */
	public function get_votes_by_competition( int $competition_id ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL
		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE competition_id = %d ORDER BY voter_name, created_at',
			$this->table(),
			$competition_id
		);
		// phpcs:enable WordPress.DB.PreparedSQL

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $sql );
	}

	/**
	 * Delete all votes for a specific image.
	 *
	 * @param int $image_id Image ID.
	 * @return bool
	 */
	public function delete_by_image( int $image_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete(
			$this->table(),
			array( 'image_id' => $image_id ),
			array( '%d' )
		);

		return false !== $deleted;
	}
}
