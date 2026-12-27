<?php
/**
 * Competition workflow: a competition's phase and each category's voting stage.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Entrants_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Repository\Voting_Token_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * Owns where a competition is in its life and how far each category has got
 * on competition night. It's the only reader and writer of the competition's
 * workflow column.
 *
 * @since 0.4.0
 */
class Competition_Workflow {

	const PHASE_SCHEDULED         = 'scheduled';
	const PHASE_ACCEPTING_UPLOADS = 'accepting_uploads';
	const PHASE_UPLOADS_CLOSED    = 'uploads_closed';
	const PHASE_RESULTS_PUBLISHED = 'results_published';
	const PHASE_CLOSED            = 'closed';
	const PHASE_ARCHIVED          = 'archived';

	const STAGE_NOT_STARTED     = 'not_started';
	const STAGE_PREVIEWED       = 'previewed';
	const STAGE_VOTING          = 'voting';
	const STAGE_SLIDESHOW_SHOWN = 'slideshow_shown';
	const STAGE_CRITIQUE        = 'critique';
	const STAGE_DONE            = 'done';

	/**
	 * Every stage, in the order a category goes through them.
	 */
	const STAGES = array(
		self::STAGE_NOT_STARTED,
		self::STAGE_PREVIEWED,
		self::STAGE_VOTING,
		self::STAGE_SLIDESHOW_SHOWN,
		self::STAGE_CRITIQUE,
		self::STAGE_DONE,
	);

	/**
	 * Stages that accept votes.
	 */
	const VOTING_STAGES = array( self::STAGE_VOTING, self::STAGE_SLIDESHOW_SHOWN );

	/**
	 * The stage each slideshow stage moves on to.
	 */
	const ADVANCES = array(
		self::STAGE_NOT_STARTED => self::STAGE_PREVIEWED,
		self::STAGE_VOTING      => self::STAGE_SLIDESHOW_SHOWN,
		self::STAGE_CRITIQUE    => self::STAGE_DONE,
	);

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Voting token repository.
	 *
	 * @var Voting_Token_Repository
	 */
	private $voting_tokens;

	/**
	 * Results ranking, which records results when they're published. Made
	 * when first needed, as it uses this workflow too.
	 *
	 * @var Results_Ranking|null
	 */
	private $ranking;

	/**
	 * Category slugs of competitions with categories of their own, keyed by
	 * their settings JSON. Nearly every question needs them, and parsing
	 * settings isn't cheap.
	 *
	 * @var array<string, array<int, string>>
	 */
	private $category_slugs = array();

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Competitions_Repository|null $competitions  Competitions repository.
	 * @param Images_Repository|null       $images        Images repository.
	 * @param Votes_Repository|null        $votes         Votes repository.
	 * @param Voting_Token_Repository|null $voting_tokens Voting token repository.
	 * @param Results_Ranking|null         $ranking       Results ranking.
	 */
	public function __construct(
		?Competitions_Repository $competitions = null,
		?Images_Repository $images = null,
		?Votes_Repository $votes = null,
		?Voting_Token_Repository $voting_tokens = null,
		?Results_Ranking $ranking = null
	) {
		$this->competitions  = $competitions ?? new Competitions_Repository();
		$this->images        = $images ?? new Images_Repository();
		$this->votes         = $votes ?? new Votes_Repository();
		$this->voting_tokens = $voting_tokens ?? new Voting_Token_Repository();
		$this->ranking       = $ranking;
	}

	/**
	 * The competition's phase.
	 *
	 * @param object $competition Competition row.
	 * @return string One of the PHASE_* constants.
	 */
	public function phase( object $competition ): string {
		if ( ! empty( $competition->deleted_at ) ) {
			return self::PHASE_ARCHIVED;
		}

		if ( ! $this->is_open( $competition ) ) {
			return ! empty( $competition->open_date ) && $competition->open_date > utc_time() ? self::PHASE_SCHEDULED : self::PHASE_CLOSED;
		}

		$state = $this->state( $competition );

		if ( $state['results_published'] ) {
			return self::PHASE_RESULTS_PUBLISHED;
		}

		return $state['uploads_closed'] ? self::PHASE_UPLOADS_CLOSED : self::PHASE_ACCEPTING_UPLOADS;
	}

	/**
	 * Whether the competition has closed: its phase is Closed or Archived.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function has_closed( object $competition ): bool {
		return in_array( $this->phase( $competition ), array( self::PHASE_CLOSED, self::PHASE_ARCHIVED ), true );
	}

	/**
	 * When the competition became Closed or Archived: the earlier of its
	 * close date, once that has passed, and when it was archived.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return string|null UTC datetime, or null if it hasn't closed.
	 */
	public function closed_at( object $competition ): ?string {
		if ( ! $this->has_closed( $competition ) ) {
			return null;
		}

		$times = array_filter(
			array(
				$competition->deleted_at ?? null,
				$this->close_date_passed( $competition, utc_time() ) ? $competition->close_date : null,
			)
		);

		return $times ? min( $times ) : null;
	}

	/**
	 * Whether the competition is accepting uploads.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function is_accepting_uploads( object $competition ): bool {
		return self::PHASE_ACCEPTING_UPLOADS === $this->phase( $competition );
	}

	/**
	 * A category's voting stage.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return string One of the STAGE_* constants.
	 */
	public function stage( object $competition, string $category_slug ): string {
		return $this->state( $competition )['stages'][ $category_slug ] ?? self::STAGE_NOT_STARTED;
	}

	/**
	 * Whether a category's voting has started: its stage is past Previewed.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return bool
	 */
	public function has_voting_started( object $competition, string $category_slug ): bool {
		return ! in_array( $this->stage( $competition, $category_slug ), array( self::STAGE_NOT_STARTED, self::STAGE_PREVIEWED ), true );
	}

	/**
	 * Whether voting has started and closed in a category: it's at Critique or Done.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return bool
	 */
	public function has_voting_closed( object $competition, string $category_slug ): bool {
		return in_array( $this->stage( $competition, $category_slug ), array( self::STAGE_CRITIQUE, self::STAGE_DONE ), true );
	}

	/**
	 * Whether any of the competition's categories has started voting.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function has_any_voting_started( object $competition ): bool {
		foreach ( $this->category_slugs( $competition ) as $category_slug ) {
			if ( $this->has_voting_started( $competition, $category_slug ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether there's voting to reset: a category has moved past step 1, even
	 * if only to Preview, or the competition has votes, as a reset that kept
	 * them leaves.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function has_voting_to_reset( object $competition ): bool {
		foreach ( $this->category_slugs( $competition ) as $category_slug ) {
			if ( self::STAGE_NOT_STARTED !== $this->stage( $competition, $category_slug ) ) {
				return true;
			}
		}

		return $this->votes->has_votes( (int) $competition->id );
	}

	/**
	 * Whether a category is accepting votes: its stage takes votes, and the
	 * competition is inside its dates.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return bool
	 */
	public function is_accepting_votes( object $competition, string $category_slug ): bool {
		return $this->is_open( $competition )
			&& in_array( $this->stage( $competition, $category_slug ), self::VOTING_STAGES, true );
	}

	/**
	 * Whether the competition is inside its dates and not archived:
	 * open_date <= now < close_date, with a missing date unbounded on that
	 * side. Competitions_Repository::find_current_active() selects with the
	 * same rule.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function is_open( object $competition ): bool {
		$now = utc_time();

		return empty( $competition->deleted_at )
			&& ( empty( $competition->open_date ) || $competition->open_date <= $now )
			&& ! $this->close_date_passed( $competition, $now );
	}

	/**
	 * Whether the competition has a close date, and it has passed.
	 *
	 * @param object $competition Competition row.
	 * @param string $now         UTC datetime.
	 * @return bool
	 */
	private function close_date_passed( object $competition, string $now ): bool {
		return ! empty( $competition->close_date ) && $competition->close_date <= $now;
	}

	/**
	 * Whether uploads have been closed, whatever the dates say.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function uploads_closed( object $competition ): bool {
		return $this->state( $competition )['uploads_closed'];
	}

	/**
	 * Close uploads.
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function close_uploads( int $competition_id ) {
		return $this->set_flag( $competition_id, 'uploads_closed', true, fn() => true );
	}

	/**
	 * Whether uploads may reopen.
	 *
	 * Not while results are published, since uploads stay shut then. Not
	 * while a category is accepting votes, or once any category's voting
	 * has started: its entries are fixed until it's reset. Not once any
	 * votes are cast either: a new image would leave the ballots already
	 * cast incomplete.
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'results_published', 'finalised', 'voting_open', 'voting_started' or 'votes_exist'.
	 */
	public function can_reopen_uploads( object $competition ) {
		if ( $this->results_published( $competition ) ) {
			return new WP_Error( 'results_published', __( 'Hide results before reopening uploads.', 'photo-competition-manager' ) );
		}

		if ( $this->is_finalised( $competition ) ) {
			return new WP_Error( 'finalised', __( 'The entries are finalised. Undo finalising before reopening uploads.', 'photo-competition-manager' ) );
		}

		if ( ! empty( $this->categories_accepting_votes( $competition ) ) ) {
			return new WP_Error( 'voting_open', __( 'Close voting before reopening uploads.', 'photo-competition-manager' ) );
		}

		$started = array();
		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ?? '' ) ) as $category ) {
			if ( $this->has_voting_started( $competition, (string) $category['slug'] ) ) {
				$started[] = (string) ( $category['label'] ?? $category['slug'] );
			}
		}

		if ( ! empty( $started ) ) {
			return new WP_Error(
				'voting_started',
				sprintf(
					/* translators: %s: category names, e.g. "Open and Monochrome". */
					_n(
						'Voting has started in %s. Reset that category before reopening uploads.',
						'Voting has started in %s. Reset those categories before reopening uploads.',
						count( $started ),
						'photo-competition-manager'
					),
					wp_sprintf( '%l', $started )
				)
			);
		}

		if ( $this->votes->has_votes( (int) $competition->id ) ) {
			return new WP_Error( 'votes_exist', __( 'Votes have been cast, so uploads can\'t reopen. Reset the competition and clear its votes first.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Reopen uploads.
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function reopen_uploads( int $competition_id ) {
		return $this->set_flag( $competition_id, 'uploads_closed', false, array( $this, 'can_reopen_uploads' ) );
	}

	/**
	 * Whether the competition's entries are finalised: which entries are
	 * judged, and their run positions, are fixed.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function is_finalised( object $competition ): bool {
		return $this->state( $competition )['finalised'];
	}

	/**
	 * The member IDs of the entrants finalising left out as unpaid. They stay
	 * out until finalising is undone, even once they've paid, so none of
	 * their entries may join the run. None until the entries are finalised.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return int[]
	 */
	public function left_out_at_finalising( object $competition ): array {
		return $this->state( $competition )['left_out'];
	}

	/**
	 * A category's entries in run order: the entries voted on, in the order
	 * the ballot and slideshow show them. judged_entries() gives the same
	 * entries in image-number order.
	 *
	 * Until the competition's entries are finalised, that's its entered
	 * entries in their shuffled order. Once finalised, it's the entered
	 * entries given a run position, in position order; a position whose entry
	 * has since been disqualified or removed is a gap. Each entry carries its
	 * `run_position`.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return array<int, object>
	 */
	public function in_run( object $competition, string $category ): array {
		$entries = $this->judged_entries( $competition, $category );

		if ( ! $this->is_finalised( $competition ) ) {
			$entries = $this->images->shuffle_deterministic( $entries, (int) $competition->id, $category );
			foreach ( $entries as $index => $entry ) {
				$entry->run_position = $index + 1;
			}

			return $entries;
		}

		usort( $entries, fn( $a, $b ) => $a->run_position <=> $b->run_position );

		return $entries;
	}

	/**
	 * The entries a competition judges, in image-number order: the same
	 * entries as in_run(), for lists that don't follow the run, such as
	 * results, where tied entries come in number order.
	 *
	 * Until the competition's entries are finalised, that's its entered
	 * entries, less those of entrants still unpaid when the competition
	 * leaves them out. Once finalised, it's the entered entries given a run
	 * position, each carrying its `run_position`: paying later doesn't add
	 * an entry left out.
	 *
	 * @since 0.7.0
	 *
	 * @param object      $competition Competition row.
	 * @param string|null $category    Category slug, or null for every category.
	 * @return array<int, object>
	 */
	public function judged_entries( object $competition, ?string $category = null ): array {
		$state   = $this->state( $competition );
		$entered = $this->images->find_entered( (int) $competition->id, $category );

		if ( ! $state['finalised'] ) {
			$left_out = array_flip( $this->members_to_leave_out( $competition ) );

			return $left_out ? array_values( array_filter( $entered, fn( $entry ) => ! isset( $left_out[ (int) $entry->member_id ] ) ) ) : $entered;
		}

		$entries = array();
		foreach ( $entered as $entry ) {
			$position = $state['run'][ (string) $entry->category ][ (int) $entry->id ] ?? null;
			if ( null !== $position ) {
				$entry->run_position = $position;
				$entries[]           = $entry;
			}
		}

		return $entries;
	}

	/**
	 * A finalised category's saved run positions, whether or not each entry
	 * is still judged: what says which entry a gap belonged to.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return array<int, int> Image ID => run position; empty until finalised.
	 */
	public function run_positions( object $competition, string $category ): array {
		return $this->state( $competition )['run'][ $category ] ?? array();
	}

	/**
	 * How many run positions a category has, gaps included: the highest
	 * position once finalised, else the number of entries voted on. It's
	 * the N in a slideshow's "n of N".
	 *
	 * @since 0.7.0
	 *
	 * @param object             $competition Competition row.
	 * @param string             $category    Category slug.
	 * @param array<int, object> $in_run      The category's in_run() entries, which the caller already has.
	 * @return int
	 */
	public function run_length( object $competition, string $category, array $in_run ): int {
		// A saved position past the last judged entry is a trailing gap.
		return max( array( count( $in_run ), ...array_values( $this->run_positions( $competition, $category ) ) ) );
	}

	/**
	 * Whether the competition's entries may be finalised: uploads are closed,
	 * results are hidden, no category's voting has started, and they aren't
	 * finalised already.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'already_finalised', 'uploads_open', 'results_published' or 'voting_started'.
	 */
	public function can_finalise_entries( object $competition ) {
		$state = $this->state( $competition );

		if ( $state['finalised'] ) {
			return new WP_Error( 'already_finalised', __( 'This competition\'s entries are already finalised.', 'photo-competition-manager' ) );
		}

		if ( ! $state['uploads_closed'] ) {
			return new WP_Error( 'uploads_open', __( 'Close uploads before finalising entries.', 'photo-competition-manager' ) );
		}

		if ( $state['results_published'] ) {
			return new WP_Error( 'results_published', __( 'Hide results before finalising entries.', 'photo-competition-manager' ) );
		}

		if ( $this->has_any_voting_started( $competition ) ) {
			return new WP_Error( 'voting_started', __( 'Voting has started, so entries can\'t be finalised now.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Finalise the competition's entries: save each entered entry's run
	 * position, in the order the ballot shows them now, and which entrants
	 * were left out as unpaid.
	 *
	 * @since 0.7.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function finalise_entries( int $competition_id ) {
		return $this->transition(
			$competition_id,
			array( $this, 'can_finalise_entries' ),
			function ( array $state, object $competition ) {
				$run = array();
				foreach ( $this->category_slugs( $competition ) as $category_slug ) {
					$run[ $category_slug ] = array_map( 'intval', wp_list_pluck( $this->in_run( $competition, $category_slug ), 'run_position', 'id' ) );
				}

				$state['finalised'] = true;
				$state['run']       = $run;
				$state['left_out']  = $this->members_to_leave_out( $competition );
				return $state;
			}
		);
	}

	/**
	 * Give an entry a place at the end of a finalised category's run, after
	 * every position it has, gaps included. An entry already in the run keeps
	 * its place, and a competition that isn't finalised is left alone: its
	 * run follows its entered entries anyway.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category       Category slug.
	 * @param int    $image_id       Image ID.
	 * @return true|WP_Error
	 */
	public function add_to_run( int $competition_id, string $category, int $image_id ) {
		return $this->transition(
			$competition_id,
			fn( $competition ) => $this->check_category( $competition, $category ),
			function ( array $state ) use ( $category, $image_id ) {
				$positions = $state['run'][ $category ] ?? array();

				if ( $state['finalised'] && ! isset( $positions[ $image_id ] ) ) {
					$state['run'][ $category ][ $image_id ] = ( $positions ? max( $positions ) : 0 ) + 1;
				}

				return $state;
			}
		);
	}

	/**
	 * Whether finalising may be undone: the entries are finalised and no
	 * category's voting has started, since its ballots were cast on the run.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'not_finalised' or 'voting_started'.
	 */
	public function can_undo_finalise( object $competition ) {
		if ( ! $this->is_finalised( $competition ) ) {
			return new WP_Error( 'not_finalised', __( 'This competition\'s entries aren\'t finalised.', 'photo-competition-manager' ) );
		}

		if ( $this->has_any_voting_started( $competition ) ) {
			return new WP_Error( 'voting_started', __( 'Voting has started, so finalising can\'t be undone.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Undo finalising: forget the run positions, so the entries are worked
	 * out from the entered entries again.
	 *
	 * @since 0.7.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function undo_finalise( int $competition_id ) {
		return $this->transition(
			$competition_id,
			array( $this, 'can_undo_finalise' ),
			function ( array $state ) {
				$state['finalised'] = false;
				$state['run']       = array();
				$state['left_out']  = array();
				return $state;
			}
		);
	}

	/**
	 * Whether results are published.
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function results_published( object $competition ): bool {
		return $this->state( $competition )['results_published'];
	}

	/**
	 * Whether the competition's results are read from its record: they're
	 * published, or the competition has closed. Members can be told them
	 * from then on.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function reads_recorded_results( object $competition ): bool {
		return $this->results_published( $competition ) || $this->has_closed( $competition );
	}

	/**
	 * Whether results may be published: uploads are closed, no category is
	 * accepting votes, and every award is given when the competition gives
	 * them. Locked awards can't be added to, so they're not checked again,
	 * except in a grade an image has moved into or out of since.
	 *
	 * @since 0.7.0 Requires the awards.
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'uploads_open', 'voting_open' or 'awards_missing'.
	 */
	public function can_publish_results( object $competition ) {
		$finished = $this->check_uploads_and_voting_closed( $competition );

		if ( true !== $finished ) {
			return $finished;
		}

		if ( Awards::enabled( $competition ) ) {
			$missing = ( new Awards( $this->ranking(), $this ) )->missing( $competition );
			if ( $missing ) {
				return new WP_Error(
					'awards_missing',
					sprintf(
						/* translators: %s: categories and grades with how many of their awards are given, e.g. "Colour: Beginner (3/5) and Mono: Advanced (0/5)". */
						__( 'Give every award on the Awards page before publishing results. Still missing some: %s.', 'photo-competition-manager' ),
						wp_sprintf( '%l', $missing )
					)
				);
			}
		}

		return true;
	}

	/**
	 * The part of can_publish_results() that needs no ranking.
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'uploads_open' or 'voting_open'.
	 */
	private function check_uploads_and_voting_closed( object $competition ) {
		if ( ! $this->uploads_closed( $competition ) ) {
			return new WP_Error( 'uploads_open', __( 'Close uploads before publishing results.', 'photo-competition-manager' ) );
		}

		if ( ! empty( $this->categories_accepting_votes( $competition ) ) ) {
			return new WP_Error( 'voting_open', __( 'Close voting before publishing results.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Whether the competition's scores may be shown to the room: voting has
	 * closed in every category with entries, so nobody who sees them can
	 * still vote.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'voting_not_finished'.
	 */
	public function can_show_scores( object $competition ) {
		if ( $this->categories_at_voting( $competition ) || $this->categories_to_open( $competition ) ) {
			return new WP_Error( 'voting_not_finished', __( 'Close voting in every category before showing the scores.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Publish the results, recording them first.
	 *
	 * Publishing again replaces the record, as the votes can change while
	 * results are hidden. Once the competition has closed, a trusted record
	 * stays as it is (see Results_Ranking::record()).
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function publish_results( int $competition_id ) {
		$competition = $this->load( $competition_id );

		if ( is_wp_error( $competition ) ) {
			return $competition;
		}

		$finished = $this->finish_live_judging( $competition );

		if ( true !== $finished ) {
			return $finished;
		}

		$allowed = $this->can_publish_results( $competition );

		if ( true !== $allowed ) {
			return $allowed;
		}

		// Publishing locks the awards, even while Give awards is off, so a grade corrected later is told by comparing with these.
		$state  = $this->state( $competition );
		$grades = $state['awards'] && ! $state['awards_locked'] ? ( new Awards( $this->ranking(), $this ) )->grades( $competition ) : null;

		$recorded = $this->ranking()->record( $competition );

		if ( is_wp_error( $recorded ) ) {
			return $recorded;
		}

		return $this->transition(
			$competition_id,
			// The awards were checked above, and checking them ranks every category, so that isn't repeated here.
			fn( $competition ) => $this->check_uploads_and_voting_closed( $competition ),
			function ( array $state ) use ( $grades ) {
				$state['results_published'] = true;
				$state['awards_grades']     = $grades ?? $state['awards_grades'];
				$state['awards_undo']       = null;
				return $state;
			}
		);
	}

	/**
	 * Whether results may be hidden: not once the competition has closed,
	 * since publishing again then can't replace the record.
	 *
	 * @since 0.4.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'competition_closed'.
	 */
	public function can_unpublish_results( object $competition ) {
		if ( $this->has_closed( $competition ) ) {
			return new WP_Error( 'competition_closed', __( 'Results can\'t be hidden after the competition has closed. To correct them, move the close date into the future first.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Unpublish the results. Their record stays (see Results_Ranking::record()).
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function unpublish_results( int $competition_id ) {
		return $this->set_flag( $competition_id, 'results_published', false, array( $this, 'can_unpublish_results' ) );
	}

	/**
	 * The judges' awards, whether or not each entry is still judged, or none
	 * while the competition doesn't give awards. Awards groups them by
	 * category and grade.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string> Entry ID => award ID.
	 */
	public function awards( object $competition ): array {
		return Awards::enabled( $competition ) ? $this->state( $competition )['awards'] : array();
	}

	/**
	 * Whether the judges' awards may change: the competition gives awards,
	 * and its results have never been published. Hiding them again doesn't
	 * unlock the awards. Those of a grade that an image has moved into or out
	 * of since they were locked may still change.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param bool   $regraded    Whether it's about such a grade: the `regraded` of Awards::groups().
	 * @return true|WP_Error 'no_awards' or 'awards_locked'.
	 */
	public function can_change_awards( object $competition, bool $regraded = false ) {
		if ( ! Awards::enabled( $competition ) ) {
			return new WP_Error( 'no_awards', __( 'This competition doesn\'t give awards.', 'photo-competition-manager' ) );
		}

		if ( ! $regraded && $this->state( $competition )['awards_locked'] ) {
			return new WP_Error( 'awards_locked', __( 'Results have been published, so the awards can\'t change.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Whether awards may be added to the competition's list or removed from
	 * it: none has been given, even if Give awards is off now, and publishing
	 * hasn't locked them. They can be renamed and reordered at any time.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'awards_locked' or 'awards_given'.
	 */
	public function can_add_or_remove_awards( object $competition ) {
		$state = $this->state( $competition );

		if ( $state['awards_locked'] ) {
			return new WP_Error( 'awards_locked', __( 'Results have been published, so awards can be renamed or reordered, but not added or removed.', 'photo-competition-manager' ) );
		}

		// An award whose image is gone or disqualified can't be taken away on the Awards page, so it doesn't count.
		if ( $state['awards'] && array_intersect_key( $state['awards'], ( new Awards( $this->ranking(), $this ) )->grades( $competition ) ) ) {
			return new WP_Error( 'awards_given', __( 'Awards have been given, so they can be renamed or reordered, but not added or removed. To change how many there are, take away the ones given on the Awards page first. If correcting a member\'s grade left two images in a grade with the same award, it shows as empty there: give it to any image there, then take it away.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Whether it may still change if a competition's judges write critiques:
	 * not once voting has started in a category, or while a reset has kept
	 * some votes.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'written_critiques_locked'.
	 */
	public function can_change_written_critiques( object $competition ) {
		if ( $this->has_any_voting_started( $competition ) || $this->votes->has_votes( (int) $competition->id ) ) {
			return new WP_Error( 'written_critiques_locked', __( 'Voting has started or there are votes, so whether judges write critiques can\'t change. Reset the competition and clear its votes first.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * The grade each image was judged in when the awards were locked.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string> Entry ID => grade slug, '' for ungraded. Empty until they're locked.
	 */
	public function grades_when_awards_locked( object $competition ): array {
		return $this->state( $competition )['awards_grades'];
	}

	/**
	 * What the last change to the awards replaced, for Awards::undo(). Lost
	 * when results are published or the votes are cleared.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array{category: string, grade: string, awards: array<int, string|null>}|null
	 */
	public function awards_undo( object $competition ): ?array {
		return $this->state( $competition )['awards_undo'];
	}

	/**
	 * Change entries' awards. Awards works out the changes, so that each award
	 * in a category and grade goes to one entry. They're saved together.
	 *
	 * @since 0.7.0
	 *
	 * @param int                       $competition_id Competition ID.
	 * @param array<int, string|null>   $changes        Entry ID => award ID, or null for none.
	 * @param array<int, string>        $before         The awards() the changes were worked out from. If another request has
	 *                                                  changed them since, two entries could end up with one award.
	 * @param bool                      $regraded       Whether an image has moved into or out of their grade since the awards were locked.
	 * @param array<string, mixed>|null $undo           What awards_undo() should return from now on.
	 * @return true|WP_Error 'awards_changed', or see can_change_awards().
	 */
	public function change_awards( int $competition_id, array $changes, array $before, bool $regraded = false, ?array $undo = null ) {
		return $this->transition(
			$competition_id,
			function ( $competition ) use ( $before, $regraded ) {
				$allowed = $this->can_change_awards( $competition, $regraded );

				return true === $allowed && $this->awards( $competition ) !== $before
					? new WP_Error( 'awards_changed', __( 'The awards were changed in another window. Check them and try again.', 'photo-competition-manager' ) )
					: $allowed;
			},
			function ( array $state ) use ( $changes, $undo ) {
				$state['awards']      = array_filter( array_replace( $state['awards'], $changes ) );
				$state['awards_undo'] = $undo;
				return $state;
			}
		);
	}

	/**
	 * Whether a category may move on to the next stage after a slideshow.
	 *
	 * Only the slideshow moves are allowed: not started to previewed, voting
	 * to slideshow shown, and critique to done. Opening and closing voting
	 * have their own transitions. A stage the competition skips is refused.
	 *
	 * @since 0.7.0 Refuses a stage the competition skips.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @param string $to            The stage to move to.
	 * @return true|WP_Error 'unknown_category' or 'wrong_stage'.
	 */
	public function can_advance( object $competition, string $category_slug, string $to ) {
		$from = $this->skips_stage( $competition, $to ) ? array() : array_keys( self::ADVANCES, $to, true );

		return $this->require_stage( $competition, $category_slug, $from );
	}

	/**
	 * Move a category on to the next stage after a slideshow.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category_slug  Category slug.
	 * @param string $to             The stage to move to.
	 * @return true|WP_Error
	 */
	public function advance( int $competition_id, string $category_slug, string $to ) {
		return $this->transition(
			$competition_id,
			fn( $competition ) => $this->can_advance( $competition, $category_slug, $to ),
			fn( array $state ) => $this->with_stage( $state, $category_slug, $to )
		);
	}

	/**
	 * Whether the voting workflow can start at all: uploads are closed,
	 * results are hidden, and, when the competition leaves unpaid entrants
	 * out, entries are finalised, since that's when they're left out.
	 *
	 * @since 0.7.0 Requires finalising when unpaid entrants are left out.
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'uploads_open', 'results_published' or 'not_finalised'.
	 */
	public function can_start_voting( object $competition ) {
		$state = $this->state( $competition );

		if ( ! $state['uploads_closed'] ) {
			return new WP_Error( 'uploads_open', __( 'Close uploads before starting the voting workflow.', 'photo-competition-manager' ) );
		}

		if ( $state['results_published'] ) {
			return new WP_Error( 'results_published', __( 'Hide results before starting the voting workflow.', 'photo-competition-manager' ) );
		}

		if ( ! $state['finalised'] && $this->leaves_out_unpaid( $competition ) ) {
			return new WP_Error( 'not_finalised', __( 'This competition leaves unpaid entrants out of judging, so finalise its entries before starting the voting workflow.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Whether voting may open on a category.
	 *
	 * @since 0.7.0 A competition taking several categories at once can open one while another takes votes. It and a judged competition open without a preview.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return true|WP_Error
	 */
	public function can_open_voting( object $competition, string $category_slug ) {
		$ready = $this->can_open_voting_in( $competition );

		if ( true !== $ready ) {
			return $ready;
		}

		$at_stage = $this->require_stage( $competition, $category_slug, $this->stages_voting_opens_from( $competition ) );

		if ( true !== $at_stage ) {
			return $at_stage;
		}

		if ( ! $this->judged_entries( $competition, $category_slug ) ) {
			return new WP_Error( 'no_images', __( 'That category has no images to vote on.', 'photo-competition-manager' ) );
		}

		// They can't be added once it's open.
		if ( Live_Judging::enabled( $competition ) && ! ( new Competition_Judges_Repository() )->judges_for( (int) $competition->id ) ) {
			return new WP_Error( 'no_judges', __( 'This competition is judged live, so choose its judges before opening voting.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Whether a competition's categories never reach a stage.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @param string $stage       The stage to check.
	 * @return bool
	 */
	public function skips_stage( object $competition, string $stage ): bool {
		return in_array( $stage, $this->skipped_stages( $competition ), true );
	}

	/**
	 * The stages a competition's categories never reach. Members of a
	 * competition taking several categories at once vote from home over days,
	 * so there's no slideshow for the room before or during voting: no
	 * Previewed, and no Slideshow shown. Judges go through the images at their
	 * own pace, so a judged competition has no Previewed. Its preview can still
	 * be played, but playing it doesn't move the category on. When judges score
	 * live, the slideshow is how they score, so there's no Slideshow shown either.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string[]
	 */
	private function skipped_stages( object $competition ): array {
		if ( Ballots::takes_several_categories( $competition ) || Live_Judging::enabled( $competition ) ) {
			return array( self::STAGE_PREVIEWED, self::STAGE_SLIDESHOW_SHOWN );
		}

		return Ballots::is_judged( $competition ) ? array( self::STAGE_PREVIEWED ) : array();
	}

	/**
	 * The stages a category can open for voting from: Previewed, and Not
	 * started too when the competition skips the preview.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string[]
	 */
	private function stages_voting_opens_from( object $competition ): array {
		return $this->skips_stage( $competition, self::STAGE_PREVIEWED )
			? array( self::STAGE_NOT_STARTED, self::STAGE_PREVIEWED )
			: array( self::STAGE_PREVIEWED );
	}

	/**
	 * Whether the competition is in a state to open voting on any category:
	 * open, ready to start voting, and no category it can't share voting with
	 * is taking votes.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error
	 */
	private function can_open_voting_in( object $competition ) {
		if ( ! $this->is_open( $competition ) ) {
			return new WP_Error( 'competition_closed', __( 'This competition is closed, so voting can\'t open.', 'photo-competition-manager' ) );
		}

		$ready = $this->can_start_voting( $competition );

		if ( true !== $ready ) {
			return $ready;
		}

		// Competitions saved before only one could take votes may still overlap, so every open one is checked.
		foreach ( $this->competitions->all_open() as $other ) {
			if ( empty( $this->categories_accepting_votes( $other ) ) ) {
				continue;
			}

			if ( (int) $other->id !== (int) $competition->id || ! Ballots::takes_several_categories( $competition ) ) {
				return new WP_Error( 'another_category_voting', __( 'Close voting in the other category first.', 'photo-competition-manager' ) );
			}
		}

		return true;
	}

	/**
	 * Whether voting may open on every category of a competition taking
	 * several at once that hasn't been voted on yet. Categories taking votes,
	 * finished or without entries are left as they are.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'one_category_at_a_time', 'nothing_to_open', or why voting can't open in the competition.
	 */
	public function can_open_all_voting( object $competition ) {
		if ( ! Ballots::takes_several_categories( $competition ) ) {
			return new WP_Error( 'one_category_at_a_time', __( 'This competition opens voting one category at a time.', 'photo-competition-manager' ) );
		}

		$ready = $this->can_open_voting_in( $competition );

		if ( true !== $ready ) {
			return $ready;
		}

		if ( empty( $this->categories_to_open( $competition ) ) ) {
			return new WP_Error( 'nothing_to_open', __( 'Every category with entries is already taking votes or finished, so there\'s nothing left to open.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * The categories that haven't been voted on yet and have entries, so
	 * voting can open on them. One taking votes or finished is left alone,
	 * and so is one without entries.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string> Category slugs.
	 */
	public function categories_to_open( object $competition ): array {
		return array_values(
			array_filter(
				$this->category_slugs( $competition ),
				fn( string $slug ) => ! $this->has_voting_started( $competition, $slug ) && ! empty( $this->judged_entries( $competition, $slug ) )
			)
		);
	}

	/**
	 * Open voting on every category of a competition taking several at once.
	 *
	 * @since 0.7.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error See can_open_all_voting().
	 */
	public function open_all_voting( int $competition_id ) {
		return $this->transition(
			$competition_id,
			fn( $competition ) => $this->can_open_all_voting( $competition ),
			function ( array $state, object $competition ) {
				foreach ( $this->categories_to_open( $competition ) as $slug ) {
					$state = $this->with_stage( $state, $slug, self::STAGE_VOTING );
				}

				return $state;
			}
		);
	}

	/**
	 * Open voting on a category.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category_slug  Category slug.
	 * @return true|WP_Error
	 */
	public function open_voting( int $competition_id, string $category_slug ) {
		return $this->transition(
			$competition_id,
			fn( $competition ) => $this->can_open_voting( $competition, $category_slug ),
			fn( array $state ) => $this->with_stage( $state, $category_slug, self::STAGE_VOTING )
		);
	}

	/**
	 * Whether voting may close on a category.
	 *
	 * Allowed after the close date too, so an admin can finish a
	 * competition off.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return true|WP_Error 'unknown_category' or 'wrong_stage'.
	 */
	public function can_close_voting( object $competition, string $category_slug ) {
		return $this->require_stage( $competition, $category_slug, self::VOTING_STAGES );
	}

	/**
	 * Close voting on a category, moving it on to critique. When judges score
	 * live, this makes their scores final, and is refused while any are missing.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category_slug  Category slug.
	 * @return true|WP_Error
	 */
	public function close_voting( int $competition_id, string $category_slug ) {
		return $this->close_categories(
			$competition_id,
			fn( $competition ) => $this->can_close_voting( $competition, $category_slug ),
			fn() => array( $category_slug )
		);
	}

	/**
	 * Move categories on from voting to critique, first making the judges'
	 * scores final when they score live. Every way of closing voting ends here.
	 *
	 * @param int      $competition_id Competition ID.
	 * @param callable $check          Given the competition, returns true or a WP_Error.
	 * @param callable $categories     Given the competition, returns the slugs of the categories to close.
	 * @return true|WP_Error
	 */
	private function close_categories( int $competition_id, callable $check, callable $categories ) {
		return $this->transition(
			$competition_id,
			function ( $competition ) use ( $check, $categories ) {
				$allowed = $check( $competition );
				if ( true !== $allowed || ! Live_Judging::enabled( $competition ) ) {
					return $allowed;
				}

				foreach ( $categories( $competition ) as $category_slug ) {
					$cast = ( new Live_Judging( $this ) )->cast_ballots( $competition, $category_slug );
					if ( true !== $cast ) {
						return $cast;
					}
				}

				return true;
			},
			function ( array $state, object $competition ) use ( $categories ) {
				foreach ( $categories( $competition ) as $category_slug ) {
					$state = $this->with_stage( $state, $category_slug, self::STAGE_CRITIQUE );
				}

				return $state;
			}
		);
	}

	/**
	 * Close voting in what was being judged live when the competition closed.
	 *
	 * The room has seen the totals and the judges have nothing to submit, so
	 * the scores mustn't be lost because nobody closed voting before the
	 * close date. A category with scores missing stays as it is.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'judging_unfinished' when scores are missing, or 'insert_failed'.
	 */
	public function finish_live_judging( object $competition ) {
		if ( ! $this->has_closed( $competition ) || ! Live_Judging::enabled( $competition ) ) {
			return true;
		}

		$finished = true;
		foreach ( $this->categories_at_voting( $competition ) as $category_slug ) {
			$closed = $this->close_voting( (int) $competition->id, $category_slug );
			if ( is_wp_error( $closed ) && 'scores_missing' !== $closed->get_error_code() ) {
				return $closed;
			}
			if ( is_wp_error( $closed ) ) {
				$finished = new WP_Error( 'judging_unfinished', __( 'The competition closed before its judges had scored every image. Move the close date into the future, then finish judging on Voting Controls.', 'photo-competition-manager' ) );
			}
		}

		return $finished;
	}

	/**
	 * Close voting on every category of a competition that is taking votes,
	 * moving each on to critique.
	 *
	 * @since 0.7.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error 'nothing_to_close' when no category is taking votes.
	 */
	public function close_all_voting( int $competition_id ) {
		return $this->close_categories(
			$competition_id,
			fn( $competition ) => empty( $this->categories_at_voting( $competition ) )
				? new WP_Error( 'nothing_to_close', __( 'No category is taking votes, so there\'s nothing to close.', 'photo-competition-manager' ) )
				: true,
			array( $this, 'categories_at_voting' )
		);
	}

	/**
	 * When upload links went out automatically as uploads opened, in UTC.
	 *
	 * @since 0.6.0
	 *
	 * @param object $competition Competition row.
	 * @return string|null Null when they haven't.
	 */
	public function upload_links_sent_on_open_at( object $competition ): ?string {
		return $this->state( $competition )['upload_links_sent_on_open'];
	}

	/**
	 * Record that upload links went out as uploads opened. Only once: it's
	 * never cleared, so reopening uploads doesn't send them again.
	 *
	 * @since 0.6.0
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error 'upload_links_already_sent'.
	 */
	public function record_upload_links_sent_on_open( int $competition_id ) {
		return $this->transition(
			$competition_id,
			function ( $competition ) {
				if ( null !== $this->upload_links_sent_on_open_at( $competition ) ) {
					return new WP_Error( 'upload_links_already_sent', __( 'Upload links were already sent when uploads opened.', 'photo-competition-manager' ) );
				}

				return true;
			},
			function ( array $state ) {
				$state['upload_links_sent_on_open'] = utc_time();
				return $state;
			}
		);
	}

	/**
	 * When upload emails last went out: automatically as uploads opened, or
	 * any upload link emailed since, by any route. In UTC.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return string|null Null when they never have.
	 */
	public function upload_emails_sent_at( object $competition ): ?string {
		$times = array_filter( array( $this->upload_links_sent_on_open_at( $competition ), ( new Upload_Token_Repository() )->last_sent_at( (int) $competition->id ) ) );

		return $times ? max( $times ) : null;
	}

	/**
	 * The competition's categories that have entries to vote on, in the
	 * order the competition lists them, with how many entries each has.
	 *
	 * @since 0.8.0
	 *
	 * @param object             $competition Competition row.
	 * @param array<int, object> $entries     Its entries, from judged_entries().
	 * @return array<string, int> Category slug => number of entries.
	 */
	public function categories_with_entries( object $competition, array $entries ): array {
		$counts = array_count_values( wp_list_pluck( $entries, 'category' ) );
		$with   = array();
		foreach ( Competition_Settings::get_categories( Competition_Settings::parse( $competition->settings ) ) as $category ) {
			$slug = (string) ( $category['slug'] ?? '' );
			if ( ! empty( $counts[ $slug ] ) ) {
				$with[ $slug ] = $counts[ $slug ];
			}
		}

		return $with;
	}

	/**
	 * The last time the competition was announced to members.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array{at: string, job_id: string, count: int, earlier: array<int, array{at: string, count: int}>}|null
	 *         When (UTC), the email job, how many members it was for and the sends before it, or null when it hasn't been.
	 */
	public function announced( object $competition ): ?array {
		return $this->state( $competition )['announced'];
	}

	/**
	 * Record that an announcement of the competition was queued.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $job_id         Email job ID.
	 * @param int    $count          How many members it's for.
	 * @param array  $earlier        The sends before it: when (UTC) and to how many members, oldest first.
	 * @return true|WP_Error
	 */
	public function record_announced( int $competition_id, string $job_id, int $count, array $earlier ) {
		return $this->transition(
			$competition_id,
			fn() => true,
			function ( array $state ) use ( $job_id, $count, $earlier ) {
				$state['announced'] = array(
					'at'      => utc_time(),
					'job_id'  => $job_id,
					'count'   => $count,
					'earlier' => $earlier,
				);
				return $state;
			}
		);
	}

	/**
	 * When a category's voting links were emailed to its voters, in UTC.
	 *
	 * @since 0.5.0
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return string|null Null when they haven't been, since the category last started.
	 */
	public function voting_links_sent_at( object $competition, string $category_slug ): ?string {
		return $this->state( $competition )['links_sent'][ $category_slug ] ?? null;
	}

	/**
	 * The competition's categories taking votes whose voting links haven't been emailed.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string>
	 */
	public function categories_awaiting_links( object $competition ): array {
		return array_values(
			array_filter(
				$this->categories_accepting_votes( $competition ),
				fn( $slug ) => null === $this->voting_links_sent_at( $competition, $slug )
			)
		);
	}

	/**
	 * Record that categories' voting links were emailed. Only once per
	 * category while it takes votes: sending again would replace the links
	 * of members part-way through voting. Resetting the category allows it again.
	 *
	 * @since 0.5.0
	 * @since 0.7.0 Takes a list of categories, recorded together or not at all.
	 *
	 * @param int                $competition_id Competition ID.
	 * @param array<int, string> $category_slugs Category slugs.
	 * @return true|WP_Error 'not_accepting_votes', or 'voting_links_already_sent'.
	 */
	public function record_voting_links_sent( int $competition_id, array $category_slugs ) {
		return $this->transition(
			$competition_id,
			function ( $competition ) use ( $category_slugs ) {
				foreach ( $category_slugs as $category_slug ) {
					if ( ! $this->is_accepting_votes( $competition, $category_slug ) ) {
						return new WP_Error( 'not_accepting_votes', __( 'Voting is not open for this category.', 'photo-competition-manager' ) );
					}

					if ( null !== $this->voting_links_sent_at( $competition, $category_slug ) ) {
						return new WP_Error( 'voting_links_already_sent', __( 'Voting links for this category have already been sent. Send a link to one member instead.', 'photo-competition-manager' ) );
					}
				}

				return true;
			},
			function ( array $state ) use ( $category_slugs ) {
				foreach ( $category_slugs as $category_slug ) {
					$state['links_sent'][ $category_slug ] = utc_time();
				}

				return $state;
			}
		);
	}

	/**
	 * Reset a category to not started, optionally clearing its votes, judges'
	 * draft ballots and voting tokens, and with them the awards picked from its scores, unless
	 * they're locked. Reset is the escape hatch, so it's always allowed.
	 *
	 * @param int    $competition_id Competition ID.
	 * @param string $category_slug  Category slug.
	 * @param bool   $clear_votes    Whether to delete the category's votes and voting tokens.
	 * @return true|WP_Error
	 */
	public function reset_category( int $competition_id, string $category_slug, bool $clear_votes ) {
		$result = $this->transition(
			$competition_id,
			fn( $competition ) => $this->check_category( $competition, $category_slug ),
			function ( array $state ) use ( $competition_id, $category_slug, $clear_votes ) {
				unset( $state['stages'][ $category_slug ], $state['links_sent'][ $category_slug ] );
				return $clear_votes ? $this->without_awards( $state, array_column( $this->images->find_uploads( $competition_id, $category_slug ), 'id' ) ) : $state;
			}
		);

		if ( true === $result && $clear_votes ) {
			$this->votes->delete_by_competition_and_category( $competition_id, $category_slug );
			( new Draft_Scores_Repository() )->delete(
				array(
					'competition_id' => $competition_id,
					'category'       => $category_slug,
				)
			);
			$this->voting_tokens->delete_by_competition_and_category( $competition_id, $category_slug );
		}

		return $result;
	}

	/**
	 * Reset every category to not started, and by default delete all the
	 * competition's votes, judges' draft ballots and voting tokens, and with them its awards, unless
	 * they're locked. Uploads and results stay as they are.
	 *
	 * @since 0.7.0 Can keep the votes.
	 *
	 * @param int  $competition_id Competition ID.
	 * @param bool $clear_votes    Whether to delete the votes and voting tokens.
	 * @return true|WP_Error
	 */
	public function reset_competition( int $competition_id, bool $clear_votes = true ) {
		$result = $this->transition(
			$competition_id,
			fn() => true,
			function ( array $state ) use ( $clear_votes ) {
				$state['stages']     = array();
				$state['links_sent'] = array();
				return $clear_votes ? $this->without_awards( $state ) : $state;
			}
		);

		if ( true === $result && $clear_votes ) {
			$this->votes->delete_by_competition( $competition_id );
			( new Draft_Scores_Repository() )->delete( array( 'competition_id' => $competition_id ) );
			$this->voting_tokens->delete_by_competition( $competition_id );
		}

		return $result;
	}

	/**
	 * Whether the competition may be closed now: only while it's open, so a
	 * replayed link can't move an existing close date.
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'competition_already_closed'.
	 */
	public function can_close_competition( object $competition ) {
		if ( ! $this->is_open( $competition ) ) {
			return new WP_Error( 'competition_already_closed', __( 'Competition is already closed.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Close the competition now, closing voting on any category accepting votes.
	 *
	 * @param int $competition_id Competition ID.
	 * @return true|WP_Error
	 */
	public function close_competition( int $competition_id ) {
		$closed = $this->close_categories(
			$competition_id,
			array( $this, 'can_close_competition' ),
			array( $this, 'categories_accepting_votes' )
		);

		if ( true !== $closed ) {
			return $closed;
		}

		// Use the current time, not a date-only "today": that is stored as
		// midnight UTC, which is still in the future just after midnight on
		// sites ahead of UTC.
		return $this->competitions->update( $competition_id, array( 'close_date' => utc_time() ) );
	}

	/**
	 * The competition with categories accepting votes, if any.
	 *
	 * Only one competition takes votes at a time. Competitions saved before
	 * that rule may still overlap, so every open competition is checked and
	 * the first found is returned.
	 *
	 * @since 0.7.0 Replaces category_accepting_votes(), as several of its categories can take votes.
	 *
	 * @return object|null Competition row; categories_accepting_votes() lists its open categories.
	 */
	public function competition_accepting_votes(): ?object {
		foreach ( $this->competitions->all_open() as $competition ) {
			if ( ! empty( $this->categories_accepting_votes( $competition ) ) ) {
				return $competition;
			}
		}

		return null;
	}

	/**
	 * Slugs of the competition's categories accepting votes.
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string>
	 */
	public function categories_accepting_votes( object $competition ): array {
		return $this->is_open( $competition ) ? $this->categories_at_voting( $competition ) : array();
	}

	/**
	 * The categories at a voting stage, whether or not the competition is
	 * still open: voting can be closed after the close date.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return string[] Category slugs.
	 */
	public function categories_at_voting( object $competition ): array {
		$voting = array_filter(
			$this->state( $competition )['stages'],
			fn( $stage ) => in_array( $stage, self::VOTING_STAGES, true )
		);

		return array_map( 'strval', array_keys( $voting ) );
	}

	/**
	 * Find the competition the results pages show by default.
	 *
	 * That's the latest competition, by open date, with results published,
	 * so last month's results stay up until the next ones are published.
	 * With none published, it's the current competition, then the one with
	 * the latest open date, so the page can still name a competition.
	 * Archived competitions are ignored.
	 *
	 * @return object|null
	 */
	public function find_for_results() {
		$competitions = $this->competitions->all_by_opening();
		$open         = null;

		foreach ( $competitions as $competition ) {
			if ( $this->results_published( $competition ) ) {
				return $competition;
			}

			if ( null === $open && $this->is_open( $competition ) ) {
				$open = $competition;
			}
		}

		return $open ?? ( $competitions[0] ?? null );
	}

	/**
	 * Check a category belongs to the competition and is at one of the given stages.
	 *
	 * @param object             $competition   Competition row.
	 * @param string             $category_slug Category slug.
	 * @param array<int, string> $stages        Stages the category may be at.
	 * @return true|WP_Error 'unknown_category' or 'wrong_stage'.
	 */
	private function require_stage( object $competition, string $category_slug, array $stages ) {
		$known = $this->check_category( $competition, $category_slug );

		if ( true !== $known ) {
			return $known;
		}

		if ( ! in_array( $this->stage( $competition, $category_slug ), $stages, true ) ) {
			return new WP_Error( 'wrong_stage', __( 'That category has moved on since this page loaded. Reload Voting Controls.', 'photo-competition-manager' ) );
		}

		return true;
	}

	/**
	 * Check a category belongs to the competition.
	 *
	 * @param object $competition   Competition row.
	 * @param string $category_slug Category slug.
	 * @return true|WP_Error 'unknown_category'.
	 */
	private function check_category( object $competition, string $category_slug ) {
		if ( in_array( $category_slug, $this->category_slugs( $competition ), true ) ) {
			return true;
		}

		return new WP_Error( 'unknown_category', __( 'This competition doesn\'t have that category. Reload Voting Controls.', 'photo-competition-manager' ) );
	}

	/**
	 * Slugs of the competition's categories.
	 *
	 * @param object $competition Competition row.
	 * @return array<int, string>
	 */
	private function category_slugs( object $competition ): array {
		$json = (string) ( $competition->settings ?? '' );

		if ( isset( $this->category_slugs[ $json ] ) ) {
			return $this->category_slugs[ $json ];
		}

		$settings = Competition_Settings::parse_without_pages( $json );
		$slugs    = wp_list_pluck( Competition_Settings::get_categories( $settings ), 'slug' );

		// A competition without categories uses the club's, which can change.
		if ( ! empty( $settings['categories'] ) ) {
			$this->category_slugs[ $json ] = $slugs;
		}

		return $slugs;
	}

	/**
	 * The results ranking, made when first needed.
	 *
	 * @return Results_Ranking
	 */
	private function ranking(): Results_Ranking {
		if ( null === $this->ranking ) {
			$this->ranking = new Results_Ranking( $this->images, $this->votes, new Members_Repository(), $this->competitions, $this );
		}

		return $this->ranking;
	}

	/**
	 * Set one of the competition-wide flags.
	 *
	 * @param int      $competition_id Competition ID.
	 * @param string   $flag           'uploads_closed' or 'results_published'.
	 * @param bool     $value          New value.
	 * @param callable $check          Given the competition, returns true or a WP_Error.
	 * @return true|WP_Error
	 */
	private function set_flag( int $competition_id, string $flag, bool $value, callable $check ) {
		return $this->transition(
			$competition_id,
			$check,
			function ( array $state ) use ( $flag, $value ) {
				$state[ $flag ] = $value;
				return $state;
			}
		);
	}

	/**
	 * Take away the awards picked from votes being cleared, unless they're locked.
	 *
	 * @param array<string, mixed> $state     Workflow state.
	 * @param int[]|null           $entry_ids Entries whose votes are cleared, or null for every entry.
	 * @return array<string, mixed>
	 */
	private function without_awards( array $state, ?array $entry_ids = null ): array {
		if ( ! $state['awards_locked'] ) {
			$state['awards']      = null === $entry_ids ? array() : array_diff_key( $state['awards'], array_flip( $entry_ids ) );
			$state['awards_undo'] = null;
		}

		return $state;
	}

	/**
	 * Set a category's stage in the state.
	 *
	 * @param array<string, mixed> $state         Workflow state.
	 * @param string               $category_slug Category slug.
	 * @param string               $stage         Stage.
	 * @return array<string, mixed>
	 */
	private function with_stage( array $state, string $category_slug, string $stage ): array {
		$state['stages'][ $category_slug ] = $stage;

		return $state;
	}

	/**
	 * Load a competition fresh, check a transition is allowed, then save the new state.
	 *
	 * @param int      $competition_id Competition ID.
	 * @param callable $check          Given the competition, returns true or a WP_Error.
	 * @param callable $apply          Given the state and the competition, returns the new state.
	 * @return true|WP_Error
	 */
	private function transition( int $competition_id, callable $check, callable $apply ) {
		$competition = $this->load( $competition_id );

		if ( is_wp_error( $competition ) ) {
			return $competition;
		}

		$allowed = $check( $competition );

		if ( true !== $allowed ) {
			return $allowed;
		}

		return $this->competitions->save_workflow( $competition_id, $apply( $this->state( $competition ), $competition ) );
	}

	/**
	 * Load a competition fresh, archived or not, before changing it.
	 *
	 * @param int $competition_id Competition ID.
	 * @return object|WP_Error
	 */
	private function load( int $competition_id ) {
		$competition = $this->competitions->find( $competition_id, true );

		if ( ! $competition ) {
			return new WP_Error( 'competition_not_found', __( 'Competition not found.', 'photo-competition-manager' ) );
		}

		return $competition;
	}

	/**
	 * Whether the competition leaves unpaid entrants out of judging as it
	 * stands. A competition that started voting without finalising finishes
	 * without the rule, even if it's turned on or a fee is added mid-vote:
	 * it can't be finalised now, so its ballot mustn't change under it.
	 *
	 * @since 0.7.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function leaves_out_unpaid( object $competition ): bool {
		return Competition_Entry::leaves_out_unpaid( $competition )
			&& ( $this->is_finalised( $competition ) || ! $this->has_any_voting_started( $competition ) );
	}

	/**
	 * The member IDs of the entrants whose entries the competition leaves out
	 * as it stands: the unpaid ones, when it leaves them out.
	 *
	 * @param object $competition Competition row.
	 * @return int[]
	 */
	private function members_to_leave_out( object $competition ): array {
		return $this->leaves_out_unpaid( $competition )
			? array_map( 'intval', ( new Entrants_Repository() )->unpaid_member_ids( (int) $competition->id ) )
			: array();
	}

	/**
	 * Read the stored workflow, filling in a new competition's empty state.
	 *
	 * @param object $competition Competition row.
	 * @return array{uploads_closed: bool, results_published: bool, stages: array<string, string>, links_sent: array<string, string>, upload_links_sent_on_open: string|null, announced: array{at: string, job_id: string, count: int, earlier: array<int, array{at: string, count: int}>}|null, finalised: bool, run: array<string, array<int, int>>, left_out: int[], awards: array<int, string>, awards_locked: bool, awards_grades: array<int, string>, awards_undo: array{category: string, grade: string, awards: array<int, string|null>}|null}
	 */
	private function state( object $competition ): array {
		$stored = json_decode( (string) ( $competition->workflow ?? '' ), true );
		$stored = is_array( $stored ) ? $stored : array();

		$stages = is_array( $stored['stages'] ?? null ) ? $stored['stages'] : array();

		// A category the competition no longer has keeps no stage, and an
		// unknown stage counts as not started.
		$stages = array_intersect_key( $stages, array_flip( $this->category_slugs( $competition ) ) );
		$stages = array_filter( $stages, fn( $stage ) => in_array( $stage, self::STAGES, true ) );

		$links_sent = is_array( $stored['links_sent'] ?? null ) ? $stored['links_sent'] : array();
		$links_sent = array_filter( array_intersect_key( $links_sent, $stages ), 'is_string' );

		// Only a finalised competition has a run. A category it no longer has
		// keeps none, and anything but a positive position is dropped.
		$finalised = ! empty( $stored['finalised'] );
		$run       = $finalised && is_array( $stored['run'] ?? null ) ? $stored['run'] : array();
		$run       = array_intersect_key( $run, array_flip( $this->category_slugs( $competition ) ) );
		foreach ( $run as $category_slug => $positions ) {
			$run[ $category_slug ] = is_array( $positions )
				? array_filter( $positions, fn( $position, $image_id ) => is_int( $position ) && $position > 0 && is_int( $image_id ), ARRAY_FILTER_USE_BOTH )
				: array();
		}

		// An award no longer on the competition's list counts as not given. Most competitions have none, so the list isn't read for them.
		$awards = is_array( $stored['awards'] ?? null ) ? $stored['awards'] : array();
		if ( $awards ) {
			$names  = Awards::names( $competition );
			$awards = array_filter( $awards, fn( $award ) => isset( $names[ $award ] ) );
		}

		// Only a finalised competition left anyone out.
		$left_out = $finalised && is_array( $stored['left_out'] ?? null ) ? array_values( array_filter( $stored['left_out'], 'is_int' ) ) : array();

		return array(
			'uploads_closed'            => ! empty( $stored['uploads_closed'] ),
			'results_published'         => ! empty( $stored['results_published'] ),
			'stages'                    => $stages,
			'links_sent'                => $links_sent,
			'upload_links_sent_on_open' => is_string( $stored['upload_links_sent_on_open'] ?? null ) ? $stored['upload_links_sent_on_open'] : null,
			'announced'                 => is_array( $stored['announced'] ?? null ) ? $stored['announced'] : null,
			'finalised'                 => $finalised,
			'run'                       => $run,
			'left_out'                  => $left_out,
			'awards'                    => $awards,
			// Published results lock the awards for good: hiding them saves this as true.
			'awards_locked'             => ! empty( $stored['awards_locked'] ) || ! empty( $stored['results_published'] ),
			'awards_grades'             => is_array( $stored['awards_grades'] ?? null ) ? $stored['awards_grades'] : array(),
			'awards_undo'               => is_array( $stored['awards_undo'] ?? null ) ? $stored['awards_undo'] : null,
		);
	}
}
