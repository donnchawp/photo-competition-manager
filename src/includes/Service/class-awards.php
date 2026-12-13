<?php
/**
 * The judges' awards in each category and grade of a competition.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

/**
 * Works out which images the judges pick from in each category and grade, and
 * gives their awards. The awards themselves are kept in the competition's
 * workflow, so Competition_Workflow reads and writes them, and locks them.
 *
 * @since 0.7.0
 */
class Awards {

	/**
	 * Results ranking.
	 *
	 * @var Results_Ranking
	 */
	private $ranking;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Results_Ranking|null      $ranking  Results ranking.
	 * @param Competition_Workflow|null $workflow Competition workflow.
	 */
	public function __construct( ?Results_Ranking $ranking = null, ?Competition_Workflow $workflow = null ) {
		$this->ranking  = $ranking ?? new Results_Ranking( new Images_Repository(), new Votes_Repository(), new Members_Repository() );
		$this->workflow = $workflow ?? new Competition_Workflow();
	}

	/**
	 * Whether the competition gives awards.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function enabled( object $competition ): bool {
		// Off by default, so the defaults needn't be filled in: the admin menu asks this of every competition.
		return ! empty( Competition_Settings::decode( $competition->settings )['voting']['give_awards'] );
	}

	/**
	 * The awards a competition gives in each category and grade, in the order
	 * they're shown. None ranks above another.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<string, string> Award ID => name.
	 */
	public static function names( object $competition ): array {
		return Competition_Settings::awards( Competition_Settings::decode( $competition->settings ) );
	}

	/**
	 * Each category's grades with images to give awards to, in the order
	 * results show them. Ungraded entries are left out, as they are from
	 * every result members see, and so are recorded entries since deleted.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition   Competition row.
	 * @param string $only_category Slug of the only category wanted, or '' for them all.
	 * @return array<int, array{category: string, grade: string, label: string, shortlist: array<int, array<string, mixed>>, awards: array<string, array<string, mixed>|null>, holders: array<string, int[]>, entry_ids: int[], given: int, needed: int, regraded: bool}>
	 *         The shortlist, and each award's holder or null, are entries as Results_Ranking::rank_category() gives them,
	 *         each with the `award` it holds, or ''. Correcting a member's grade can bring in an award the grade has
	 *         already given: `holders` has every entry ID with each award, and one that two entries hold counts as not given.
	 *         It's complete once `given` reaches `needed`: every award, or one per image when it has fewer.
	 *         `regraded` says an image has moved into or out of the grade since the awards were locked, so they may change.
	 */
	public function groups( object $competition, string $only_category = '' ): array {
		$groups = array();
		$names  = self::names( $competition );
		$given  = $this->workflow->awards( $competition );
		$locked = $this->workflow->grades_when_awards_locked( $competition );

		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			if ( '' !== $only_category && $only_category !== (string) $category['slug'] ) {
				continue;
			}

			$grades   = $this->ranking->rank_category( (int) $competition->id, (string) $category['slug'] );
			$regraded = array();
			foreach ( self::grades_by_entry( $grades ) as $entry_id => $slug ) {
				if ( isset( $locked[ $entry_id ] ) && $locked[ $entry_id ] !== $slug ) {
					$regraded[ $slug ]                = true;
					$regraded[ $locked[ $entry_id ] ] = true;
				}
			}

			foreach ( $grades as $grade ) {
				$entries = array_values( array_filter( $grade['entries'], static fn( array $entry ): bool => null !== $entry['image'] ) );

				if ( $grade['ungraded'] || ! $entries ) {
					continue;
				}

				$awards  = array_fill_keys( array_keys( $names ), null );
				$holders = array_fill_keys( array_keys( $names ), array() );
				foreach ( $entries as $index => $entry ) {
					$entry['award']    = $given[ (int) $entry['image']->id ] ?? '';
					$entries[ $index ] = $entry;
					if ( '' !== $entry['award'] ) {
						$holders[ $entry['award'] ][] = (int) $entry['image']->id;
						$awards[ $entry['award'] ]    = 1 === count( $holders[ $entry['award'] ] ) ? $entry : null;
					}
				}

				$groups[] = array(
					'category'  => (string) $category['slug'],
					'grade'     => $grade['slug'],
					/* translators: 1: category name, 2: grade name */
					'label'     => sprintf( __( '%1$s: %2$s', 'photo-competition-manager' ), $category['label'], $grade['label'] ),
					'shortlist' => self::shortlist( $entries, count( $names ) ),
					'awards'    => $awards,
					'holders'   => $holders,
					'entry_ids' => array_map( static fn( array $entry ): int => (int) $entry['image']->id, $entries ),
					'given'     => count( array_filter( $awards ) ),
					'needed'    => min( count( $names ), count( $entries ) ),
					'regraded'  => isset( $regraded[ $grade['slug'] ] ),
				);
			}
		}

		return $groups;
	}

	/**
	 * The group of one category and grade.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int, array<string, mixed>> $groups   What groups() returned.
	 * @param string                           $category Category slug.
	 * @param string                           $grade    Grade slug.
	 * @return array<string, mixed>|null
	 */
	public static function find_group( array $groups, string $category, string $grade ): ?array {
		foreach ( $groups as $group ) {
			if ( $category === $group['category'] && $grade === $group['grade'] ) {
				return $group;
			}
		}

		return null;
	}

	/**
	 * The categories and grades still missing awards, each with how many it
	 * has, e.g. "Colour: Beginner (3/5)". Those whose awards are locked are
	 * left out, as nobody can give them.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string[]
	 */
	public function missing( object $competition ): array {
		$missing = array();
		foreach ( $this->groups( $competition ) as $group ) {
			if ( $group['given'] < $group['needed'] && true === $this->workflow->can_change_awards( $competition, $group['regraded'] ) ) {
				$missing[] = self::progress( $group );
			}
		}

		return $missing;
	}

	/**
	 * The grade each image is judged in, ungraded ones included.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string> Entry ID => grade slug, '' for ungraded.
	 */
	public function grades( object $competition ): array {
		$grades = array();
		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			$grades += self::grades_by_entry( $this->ranking->rank_category( (int) $competition->id, (string) $category['slug'] ) );
		}

		return $grades;
	}

	/**
	 * A category and grade with how many of its awards are given.
	 *
	 * @since 0.7.0
	 *
	 * @param array{label: string, given: int, needed: int} $group One of groups().
	 * @return string
	 */
	public static function progress( array $group ): string {
		/* translators: 1: category and grade, e.g. "Colour: Beginner", 2: awards given, 3: awards to give */
		return sprintf( __( '%1$s (%2$d/%3$d)', 'photo-competition-manager' ), $group['label'], $group['given'], $group['needed'] );
	}

	/**
	 * Give an image on a category and grade's shortlist an award. An image
	 * holds one at most, so it loses any it has. Whichever image had this one
	 * takes that in exchange, or is left without. An image that has dropped
	 * off the shortlist can't be given an award, so it never takes one in
	 * exchange.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $grade          Grade slug.
	 * @param string $award          Award ID.
	 * @param int    $entry_id       Entry ID.
	 * @return true|WP_Error 'competition_not_found', 'unknown_award', 'not_shortlisted', 'no_awards', 'awards_locked' or 'awards_changed'.
	 */
	public function give( int $competition_id, string $category, string $grade, string $award, int $entry_id ) {
		return $this->change(
			$competition_id,
			$category,
			$grade,
			static function ( array $group ) use ( $award, $entry_id ) {
				if ( ! isset( $group['holders'][ $award ] ) ) {
					return self::unknown_award();
				}

				$shortlisted = array_map( static fn( array $entry ): int => (int) $entry['image']->id, $group['shortlist'] );
				if ( ! in_array( $entry_id, $shortlisted, true ) ) {
					return new WP_Error( 'not_shortlisted', __( 'That image isn\'t on the shortlist any more. Reload the Awards page.', 'photo-competition-manager' ) );
				}

				$held    = array_map( static fn( array $entry ): int => (int) $entry['image']->id, array_filter( $group['awards'] ) );
				$current = (string) array_search( $entry_id, $held, true );
				if ( $current === $award ) {
					return array();
				}

				$changes = array_fill_keys( $group['holders'][ $award ], null );
				if ( '' !== $current && isset( $held[ $award ] ) && in_array( $held[ $award ], $shortlisted, true ) ) {
					$changes[ $held[ $award ] ] = $current;
				}
				$changes[ $entry_id ] = $award;

				return $changes;
			}
		);
	}

	/**
	 * Take an image's award away, on the shortlist or not. If it has been given
	 * another since the caller looked, it keeps that.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $grade          Grade slug.
	 * @param string $award          ID of the award to take away.
	 * @param int    $entry_id       Entry ID.
	 * @return true|WP_Error 'competition_not_found', 'unknown_award', 'no_awards', 'awards_locked' or 'awards_changed'.
	 */
	public function remove( int $competition_id, string $category, string $grade, string $award, int $entry_id ) {
		return $this->change(
			$competition_id,
			$category,
			$grade,
			static function ( array $group ) use ( $award, $entry_id ) {
				foreach ( $group['holders'] as $held => $holders ) {
					if ( in_array( $entry_id, $holders, true ) ) {
						return $held === $award
							? array( $entry_id => null )
							: new WP_Error( 'awards_changed', __( 'That image has a different award now. Check the awards and try again.', 'photo-competition-manager' ) );
					}
				}

				return array();
			}
		);
	}

	/**
	 * Undo the last change to the competition's awards, if it was made in this
	 * category and grade, putting back every award it touched.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param string $grade          Grade slug.
	 * @return true|WP_Error 'competition_not_found', 'unknown_award', 'nothing_to_undo', 'no_awards', 'awards_locked' or 'awards_changed'.
	 */
	public function undo( int $competition_id, string $category, string $grade ) {
		return $this->change(
			$competition_id,
			$category,
			$grade,
			fn( array $group, object $competition ) => $this->undoable( $competition, $group ) ?? new WP_Error( 'nothing_to_undo', __( 'There\'s nothing to undo here.', 'photo-competition-manager' ) ),
			false
		);
	}

	/**
	 * What undo() would put back in a category and grade.
	 *
	 * @since 0.7.0
	 *
	 * @param object               $competition Competition row.
	 * @param array<string, mixed> $group       One of groups().
	 * @return array<int, string|null>|null Entry ID => the award it gets back, or null for none. Null when there's nothing to undo.
	 */
	public function undoable( object $competition, array $group ): ?array {
		$undo = $this->workflow->awards_undo( $competition );

		if ( ! $undo || $undo['category'] !== $group['category'] || $undo['grade'] !== $group['grade'] ) {
			return null;
		}

		// An image that has left the grade since would take an award with it, and an award may have been taken off the list.
		return array_diff( array_keys( $undo['awards'] ), $group['entry_ids'] ) || array_diff( array_filter( $undo['awards'] ), array_keys( $group['awards'] ) )
			? null
			: $undo['awards'];
	}

	/**
	 * Make one change to a category and grade's awards, all of it or none.
	 *
	 * @param int      $competition_id Competition ID.
	 * @param string   $category       Category slug.
	 * @param string   $grade          Grade slug.
	 * @param callable $work_out       Given the group and the competition, returns entry ID => its new award, or null for
	 *                                 none. Empty when there's nothing to change, or a WP_Error to refuse.
	 * @param bool     $can_undo       Whether the change can be undone.
	 * @return true|WP_Error
	 */
	private function change( int $competition_id, string $category, string $grade, callable $work_out, bool $can_undo = true ) {
		$competition = ( new Competitions_Repository() )->find( $competition_id );
		if ( ! $competition ) {
			return new WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		$group = self::find_group( $this->groups( $competition, $category ), $category, $grade );
		if ( ! $group ) {
			return self::unknown_award();
		}

		$allowed = $this->workflow->can_change_awards( $competition, $group['regraded'] );
		if ( true !== $allowed ) {
			return $allowed;
		}

		$changes = $work_out( $group, $competition );
		if ( is_wp_error( $changes ) || ! $changes ) {
			return is_wp_error( $changes ) ? $changes : true;
		}

		$before = $this->workflow->awards( $competition );
		$undo   = array(
			'category' => $category,
			'grade'    => $grade,
			'awards'   => array_replace( array_fill_keys( array_keys( $changes ), null ), array_intersect_key( $before, $changes ) ),
		);

		return $this->workflow->change_awards( $competition_id, $changes, $before, $group['regraded'], $can_undo ? $undo : null );
	}

	/**
	 * The refusal of an award, category or grade that doesn't exist.
	 *
	 * @return WP_Error
	 */
	private static function unknown_award(): WP_Error {
		return new WP_Error( 'unknown_award', __( 'There\'s no such award to give. Reload the Awards page.', 'photo-competition-manager' ) );
	}

	/**
	 * The grade of each image in a ranked category.
	 *
	 * @param array<int, array<string, mixed>> $grades What Results_Ranking::rank_category() returned.
	 * @return array<int, string> Entry ID => grade slug, '' for ungraded.
	 */
	private static function grades_by_entry( array $grades ): array {
		$by_entry = array();
		foreach ( $grades as $grade ) {
			foreach ( $grade['entries'] as $entry ) {
				if ( $entry['image'] ) {
					$by_entry[ (int) $entry['image']->id ] = (string) $grade['slug'];
				}
			}
		}

		return $by_entry;
	}

	/**
	 * The images the judges pick from: every image at each score, highest
	 * first, until there's at least one for each award. Ties are never split.
	 *
	 * @param array<int, array{total_score: int}> $entries Entries, highest score first.
	 * @param int                                 $awards  How many awards there are.
	 * @return array<int, array{total_score: int}>
	 */
	private static function shortlist( array $entries, int $awards ): array {
		$last = $entries[ $awards - 1 ] ?? end( $entries );

		return array_values( array_filter( $entries, static fn( array $entry ): bool => $entry['total_score'] >= $last['total_score'] ) );
	}
}
