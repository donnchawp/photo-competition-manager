<?php
/**
 * Repository for the scores and critiques in judges' draft ballots.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * One row per judge and image, holding either or both. They're apart from the votes, so
 * nothing that reads votes can pick one up. Ballots decides who may save.
 *
 * @since 0.8.0
 *
 * @package PhotoCompetitionManager\Repository
 */
class Draft_Scores_Repository extends Abstract_Repository {

	/**
	 * Save a judge's score for an image, over the one saved before.
	 *
	 * @since 0.8.0
	 *
	 * @param int      $competition_id Competition ID.
	 * @param string   $category       Category slug.
	 * @param int      $judge_id       Judge ID.
	 * @param int      $image_id       Image ID.
	 * @param int|null $score          Score, or null when it was cleared.
	 * @return bool
	 */
	public function save( int $competition_id, string $category, int $judge_id, int $image_id, ?int $score ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (competition_id, category, judge_id, image_id, score)
				VALUES (%d, %s, %d, %d, NULLIF(%s, ''))
				ON DUPLICATE KEY UPDATE category = VALUES(category), score = VALUES(score)",
				$this->table(),
				$competition_id,
				$category,
				$judge_id,
				$image_id,
				(string) $score
			)
		);
	}

	/**
	 * Save a judge's critique of an image, over the one saved before. The
	 * score saved for the image stays as it is.
	 *
	 * @since 0.8.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param int    $judge_id       Judge ID.
	 * @param int    $image_id       Image ID.
	 * @param string $critique       Critique, or '' when it was cleared.
	 * @return bool
	 */
	public function save_critique( int $competition_id, string $category, int $judge_id, int $image_id, string $critique ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (competition_id, category, judge_id, image_id, critique)
				VALUES (%d, %s, %d, %d, %s)
				ON DUPLICATE KEY UPDATE category = VALUES(category), critique = VALUES(critique)',
				$this->table(),
				$competition_id,
				$category,
				$judge_id,
				$image_id,
				$critique
			)
		);
	}

	/**
	 * A judge's draft critiques in a category. A cleared one is empty.
	 *
	 * @since 0.8.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param int    $judge_id       Judge ID.
	 * @return array<int, string> Image ID => critique.
	 */
	public function critiques( int $competition_id, string $category, int $judge_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT image_id, critique FROM %i WHERE competition_id = %d AND category = %s AND judge_id = %d AND critique IS NOT NULL ORDER BY image_id',
				$this->table(),
				$competition_id,
				$category,
				$judge_id
			)
		);

		return array_column( (array) $rows, 'critique', 'image_id' );
	}

	/**
	 * Judges' draft scores in a category. A cleared one is null.
	 *
	 * @since 0.8.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param int    $judge_id       One judge's only, or 0 for every judge's.
	 * @return array<int, array<int, int|null>> Judge ID => image ID => score.
	 */
	public function scores_by_judge( int $competition_id, string $category, int $judge_id = 0 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT judge_id, image_id, score FROM %i WHERE competition_id = %d AND category = %s AND (%d = 0 OR judge_id = %d) ORDER BY image_id',
				$this->table(),
				$competition_id,
				$category,
				$judge_id,
				$judge_id
			)
		);

		$scores = array();
		foreach ( (array) $rows as $row ) {
			$scores[ (int) $row->judge_id ][ (int) $row->image_id ] = null === $row->score ? null : (int) $row->score;
		}

		return $scores;
	}

	/**
	 * Delete the draft scores, and their critiques, matching every column given.
	 *
	 * @since 0.8.0
	 *
	 * @param array<string, int|string> $about competition_id, category, judge_id or image_id, and its value.
	 * @return bool
	 */
	public function delete( array $about ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->delete( $this->table(), $about );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function table_suffix(): string {
		return 'photocomp_draft_scores';
	}
}
