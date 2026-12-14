<?php
/**
 * Live judging: judges score in front of an audience, led by the slideshow.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

/**
 * Knows which image the slideshow has on screen, and what the slideshow and
 * each judge's phone may be told about it. The scores are the judges' draft
 * ballots, which Ballots saves; closing voting casts them.
 *
 * What's on screen is one option, not a row per competition, because only one
 * competition takes votes at a time. It isn't autoloaded: it's written every
 * few seconds while a slideshow runs.
 *
 * @since 0.8.0
 */
final class Live_Judging {

	/**
	 * Option holding the running slideshow: run, competition_id, category,
	 * image (id, number and url, or null), closing, whether it's about to move
	 * on, and seen, when it last reported.
	 */
	const OPTION = 'photo_comp_live_slide';

	/**
	 * Seconds without a report before the slideshow counts as gone.
	 */
	const TIMEOUT = 10;

	/**
	 * Seconds between writes while the same image stays on screen. The
	 * slideshow reports every second.
	 */
	const WRITE_EVERY = 3;

	/**
	 * Competition workflow.
	 *
	 * @var Competition_Workflow
	 */
	private $workflow;

	/**
	 * Constructor.
	 *
	 * @param Competition_Workflow|null $workflow Competition workflow.
	 */
	public function __construct( ?Competition_Workflow $workflow = null ) {
		$this->workflow = $workflow ?? new Competition_Workflow();
	}

	/**
	 * Whether the competition's judges score live.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function enabled( object $competition ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return ! empty( $voting['live_judging'] ) && Ballots::is_judged( $competition );
	}

	/**
	 * Whether one of the competition's categories is being judged live, so
	 * its judges can't change: the slideshow waits for every one of them.
	 * Not once the competition has closed or been archived.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public function is_under_way( object $competition ): bool {
		return self::enabled( $competition ) && ! empty( $this->workflow->categories_accepting_votes( $competition ) );
	}

	/**
	 * Get ready for a change to a competition's judges, unless it's being
	 * judged live. Scores left when the competition closed are made final
	 * first, as taking a judge off deletes their draft.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return true|WP_Error 'judging_live', or 'insert_failed' when the scores couldn't be saved.
	 */
	public function prepare_judge_change( object $competition ) {
		if ( $this->is_under_way( $competition ) ) {
			return new WP_Error(
				'judging_live',
				sprintf(
					/* translators: %s: competition title */
					__( '%s is being judged live, and its slideshow waits for every judge, so they can\'t be added, taken off or deleted. Close voting in the category first, or reset it.', 'photo-competition-manager' ),
					$competition->title
				)
			);
		}

		$finished = $this->workflow->finish_live_judging( $competition );

		return is_wp_error( $finished ) && 'judging_unfinished' !== $finished->get_error_code() ? $finished : true;
	}

	/**
	 * Start the slideshow of a category. A slideshow already running, in
	 * another tab or on another computer, has to stop.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return array{run: string, slides: array<int, array{id: int, url: string, random_number: int}>, start: int}|WP_Error The slides, in run order, and the index to start from: the first image missing a score, or the last. Error codes: not_live, voting_closed, already_cast.
	 */
	public function start( object $competition, string $category ) {
		$refused = $this->refusal( $competition, $category );
		if ( $refused ) {
			return $refused;
		}

		// Left by a reset that kept the votes, or by a close that couldn't save every ballot.
		if ( ( new Votes_Repository() )->judges_with_ballot( (int) $competition->id, $category ) ) {
			return new WP_Error( 'already_cast', __( 'This category already has final scores from its judges. Close voting to keep them, or reset the category and clear its votes to judge it again.', 'photo-competition-manager' ) );
		}

		$entries = new Entries();
		$slides  = array();
		foreach ( $this->workflow->in_run( $competition, $category ) as $entry ) {
			$slides[] = array(
				'id'            => (int) $entry->id,
				// An entry whose file is missing still needs scores, so it still gets a slide.
				'url'           => $entries->public_urls( $competition, $entry )['full'],
				'random_number' => (int) $entry->random_number,
			);
		}

		$missing = array_flip( $this->images_missing_scores( $competition, $category ) );
		$start   = max( 0, count( $slides ) - 1 );
		foreach ( $slides as $index => $slide ) {
			if ( isset( $missing[ $slide['id'] ] ) ) {
				$start = $index;
				break;
			}
		}

		$run = wp_generate_password( 20, false );
		$this->write_slide( $competition, $category, $run, null );

		return array(
			'run'    => $run,
			'slides' => $slides,
			'start'  => $start,
		);
	}

	/**
	 * Record the image the slideshow has on screen, and say who has scored it.
	 *
	 * The slideshow asks every second. The total comes only once every judge
	 * has scored, and no judge's score or name is ever in the answer.
	 *
	 * Before moving on it asks with $closing, so no score is taken that the
	 * room wouldn't see counted: the total in that answer is the last, unless
	 * it shows the image again without $closing.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @param string $run         The run start() gave.
	 * @param int    $image_id    The image on screen.
	 * @param bool   $closing     Whether the slideshow is about to move on, so the image takes no more scores.
	 * @return array{judges: array<int, array{number: int, scored: bool}>, total: int|null, on_ballot: bool}|WP_Error on_ballot is false once the image has been disqualified. Error codes: not_live, voting_closed, taken_over.
	 */
	public function show( object $competition, string $category, string $run, int $image_id, bool $closing = false ) {
		$refused = $this->refusal( $competition, $category );
		if ( $refused ) {
			return $refused;
		}

		$slide = self::slide();
		if ( '' === $run || $slide['run'] !== $run ) {
			return new WP_Error( 'taken_over', __( 'This slideshow has stopped. It may have been started again in another window.', 'photo-competition-manager' ) );
		}

		$entry = array_column( $this->workflow->judged_entries( $competition, $category ), null, 'id' )[ $image_id ] ?? null;

		$was_on_screen = $slide['image']['id'] ?? 0;
		$on_screen     = $entry ? $image_id : 0;
		if ( $was_on_screen !== $on_screen || $closing !== $slide['closing'] ) {
			$this->write_slide(
				$competition,
				$category,
				$run,
				$entry
					? array(
						'id'     => $image_id,
						'number' => (int) $entry->random_number,
						'url'    => ( new Entries() )->public_urls( $competition, $entry )['full'],
					)
					: null,
				$closing
			);
		} elseif ( time() - $slide['seen'] >= self::WRITE_EVERY ) {
			$this->write_slide( $competition, $category, $run, $slide['image'], $closing );
		}

		$scores = $entry ? $this->ballots()->draft_scores( $competition, $category, array( $image_id ) ) : array();
		$judges = array();
		$total  = 0;
		foreach ( $this->judges( $competition ) as $judge ) {
			$score    = $scores[ (int) $judge->id ][ $image_id ] ?? null;
			$total    = null === $total || null === $score ? null : $total + $score;
			$judges[] = array(
				'number' => (int) $judge->judge_number,
				'scored' => null !== $score,
			);
		}

		return array(
			'judges'    => $judges,
			'total'     => $judges ? $total : null,
			'on_ballot' => (bool) $entry,
		);
	}

	/**
	 * Stop a slideshow, so judges' phones wait. One that's been taken over is already stopped.
	 *
	 * @since 0.8.0
	 *
	 * @param string $run The run start() gave.
	 * @return void
	 */
	public function stop( string $run ): void {
		if ( '' !== $run && self::slide()['run'] === $run ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * The image of the category that can be scored: the one a running
	 * slideshow has on screen, until it's about to move on.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return int Image ID, or 0.
	 */
	public static function image_taking_scores( object $competition, string $category ): int {
		$slide = self::running_slide( $competition );

		return $slide && $category === $slide['category'] && ! $slide['closing'] ? (int) ( $slide['image']['id'] ?? 0 ) : 0;
	}

	/**
	 * What a judge's phone shows. Every phone asks every two seconds, so
	 * this reads the image from the slide and not from the entries.
	 *
	 * @since 0.8.0
	 *
	 * @param object      $competition Competition row.
	 * @param Judge_Voter $judge       The judge.
	 * @return array{category: string, image: array{id: int, number: int, url: string}|null, score: int|null} Without an image, the judge waits for the slideshow.
	 */
	public function judge_view( object $competition, Judge_Voter $judge ): array {
		$slide = self::enabled( $competition ) ? self::running_slide( $competition ) : null;
		if ( $slide && ! $this->workflow->is_accepting_votes( $competition, $slide['category'] ) ) {
			$slide = null;
		}

		if ( empty( $slide['image'] ) ) {
			return array(
				'category' => '',
				'image'    => null,
				'score'    => null,
			);
		}

		$scores = ( new Draft_Scores_Repository() )->scores_by_judge( (int) $competition->id, $slide['category'], $judge->judge_id() );

		return array(
			'category' => $slide['category'],
			'image'    => $slide['image'],
			'score'    => $scores[ $judge->judge_id() ][ $slide['image']['id'] ] ?? null,
		);
	}

	/**
	 * Cast every judge's ballot in a category from their scores, as voting closes.
	 *
	 * Nothing is cast while any image lacks a score. A judge whose ballot is
	 * already in is left alone, so when one can't be saved, closing voting
	 * again casts the rest.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return true|WP_Error 'scores_missing', or why a ballot couldn't be saved.
	 */
	public function cast_ballots( object $competition, string $category ) {
		$missing = count( $this->images_missing_scores( $competition, $category ) );
		if ( $missing ) {
			return new WP_Error(
				'scores_missing',
				sprintf(
					/* translators: %d: number of images */
					_n(
						'Voting can\'t close: %d image still needs a score from every judge. Start the slideshow to carry on from it, or reset the category.',
						'Voting can\'t close: %d images still need a score from every judge. Start the slideshow to carry on from the first one, or reset the category.',
						$missing,
						'photo-competition-manager'
					),
					$missing
				)
			);
		}

		$votes  = new Votes_Repository();
		$scores = $this->ballots()->draft_scores( $competition, $category, $this->ballots()->entry_ids( $competition, $category ) );
		foreach ( $this->judges_still_scoring( $competition, $category ) as $judge_id ) {
			// No entry is left on the ballot once every one is disqualified.
			if ( empty( $scores[ $judge_id ] ) ) {
				continue;
			}

			$cast = $votes->create_judge_ballot( (int) $competition->id, $category, $judge_id, $scores[ $judge_id ] );
			if ( is_wp_error( $cast ) ) {
				return new WP_Error( 'insert_failed', __( 'The judges\' scores couldn\'t all be saved, so voting is still open. Close it again.', 'photo-competition-manager' ), $cast->get_error_data() );
			}
		}

		( new Draft_Scores_Repository() )->delete(
			array(
				'competition_id' => (int) $competition->id,
				'category'       => $category,
			)
		);

		return true;
	}

	/**
	 * Why the category can't have a live slideshow, if it can't.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return WP_Error|null
	 */
	private function refusal( object $competition, string $category ): ?WP_Error {
		if ( ! self::enabled( $competition ) ) {
			return new WP_Error( 'not_live', __( 'This competition isn\'t judged live.', 'photo-competition-manager' ) );
		}

		return $this->workflow->is_accepting_votes( $competition, $category ) ? null : Ballots::voting_closed_error();
	}

	/**
	 * The entries a judge hasn't scored yet, leaving out judges whose ballots are in.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return int[] Image IDs.
	 */
	private function images_missing_scores( object $competition, string $category ): array {
		$entries = $this->ballots()->entry_ids( $competition, $category );
		$scores  = $this->ballots()->draft_scores( $competition, $category, $entries );
		$missing = array();
		foreach ( $this->judges_still_scoring( $competition, $category ) as $judge_id ) {
			$missing += array_diff_key( array_flip( $entries ), $scores[ $judge_id ] ?? array() );
		}

		return array_keys( $missing );
	}

	/**
	 * The competition's judges whose ballots in the category aren't in.
	 *
	 * @param object $competition Competition row.
	 * @param string $category    Category slug.
	 * @return int[] Judge IDs.
	 */
	private function judges_still_scoring( object $competition, string $category ): array {
		return array_diff(
			array_map( 'intval', wp_list_pluck( $this->judges( $competition ), 'id' ) ),
			( new Votes_Repository() )->judges_with_ballot( (int) $competition->id, $category )
		);
	}

	/**
	 * The competition's judges, in number order.
	 *
	 * @param object $competition Competition row.
	 * @return object[]
	 */
	private function judges( object $competition ): array {
		return wp_list_sort( ( new Competition_Judges_Repository() )->judges_for( (int) $competition->id ), 'judge_number' );
	}

	/**
	 * The ballots, which hold the scores given so far.
	 *
	 * @return Ballots
	 */
	private function ballots(): Ballots {
		return new Ballots( $this->workflow );
	}

	/**
	 * Save what's on screen.
	 *
	 * @param object                                        $competition Competition row.
	 * @param string                                        $category    Category slug.
	 * @param string                                        $run         The slideshow's run.
	 * @param array{id: int, number: int, url: string}|null $image       The image, or null before the first is shown.
	 * @param bool                                          $closing     Whether the slideshow is about to move on from it.
	 * @return void
	 */
	private function write_slide( object $competition, string $category, string $run, ?array $image, bool $closing = false ): void {
		update_option(
			self::OPTION,
			array(
				'run'            => $run,
				'competition_id' => (int) $competition->id,
				'category'       => $category,
				'image'          => $image,
				'closing'        => $closing,
				'seen'           => time(),
			),
			false
		);
	}

	/**
	 * What was last on screen, whether or not its slideshow still runs.
	 *
	 * @return array{run: string, competition_id: int, category: string, image: array|null, closing: bool, seen: int}
	 */
	private static function slide(): array {
		return array_merge(
			array(
				'run'            => '',
				'competition_id' => 0,
				'category'       => '',
				'image'          => null,
				'closing'        => false,
				'seen'           => 0,
			),
			(array) get_option( self::OPTION, array() )
		);
	}

	/**
	 * What's on screen now in the competition, if a slideshow is running.
	 *
	 * @param object $competition Competition row.
	 * @return array|null See slide().
	 */
	private static function running_slide( object $competition ): ?array {
		$slide = self::slide();

		return (int) $competition->id === $slide['competition_id'] && time() - $slide['seen'] <= self::TIMEOUT ? $slide : null;
	}
}
