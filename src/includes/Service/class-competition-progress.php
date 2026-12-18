<?php
/**
 * The steps of a competition's life, and which one it's at.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Work out a competition's steps, from creating it to closing it, for the
 * guide at the top of the admin screens.
 *
 * @since 0.8.0
 */
class Competition_Progress {

	const DONE     = 'done';
	const CURRENT  = 'current';
	const TODO     = 'todo';
	const OPTIONAL = 'optional';
	const SKIPPED  = 'skipped';

	/**
	 * The steps, in order.
	 */
	const STEPS = array( 'create', 'upload_emails', 'close_uploads', 'finalise', 'voting', 'results', 'close' );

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
	 * What has happened to a competition, for states(), with its entry counts.
	 *
	 * @param object                  $competition Competition row.
	 * @param array<int, object>|null $entries     Its entries, from Competition_Workflow::judged_entries(),
	 *                                             when the caller has them already.
	 * @return array{upload_emails_sent_at: string|null, uploads_closed: bool, finalised: bool, finalise_required: bool, voting_started: bool, categories: int, categories_done: int, results_published: bool, entries: int, entrants: int}
	 *         entries and entrants count the entries to be judged and the members who made them.
	 */
	public function facts( object $competition, ?array $entries = null ): array {
		$entries         = $entries ?? $this->workflow->judged_entries( $competition );
		$finalised       = $this->workflow->is_finalised( $competition );
		$with_entries    = $this->workflow->categories_with_entries( $competition, $entries );
		$categories_done = 0;
		foreach ( array_keys( $with_entries ) as $slug ) {
			if ( Competition_Workflow::STAGE_DONE === $this->workflow->stage( $competition, (string) $slug ) ) {
				++$categories_done;
			}
		}

		return array(
			'upload_emails_sent_at' => $this->workflow->upload_emails_sent_at( $competition ),
			'uploads_closed'        => $this->workflow->uploads_closed( $competition ),
			'finalised'             => $finalised,
			// Voting can't start until it's finalised.
			'finalise_required'     => ! $finalised && $this->workflow->leaves_out_unpaid( $competition ),
			'voting_started'        => $this->workflow->has_any_voting_started( $competition ),
			'categories'            => count( $with_entries ),
			'categories_done'       => $categories_done,
			'results_published'     => $this->workflow->results_published( $competition ),
			'entries'               => count( $entries ),
			'entrants'              => count( array_unique( array_map( 'intval', wp_list_pluck( $entries, 'member_id' ) ) ) ),
		);
	}

	/**
	 * Each step's state, from what has happened to the competition.
	 *
	 * Finalise is optional, so it's never the current step: it stays
	 * available until voting starts, and is skipped if voting starts without
	 * it. The exception is a competition that leaves unpaid entrants out,
	 * where voting can't start until entries are finalised: there Finalise
	 * is a step like the others. Close is never done: a closed competition
	 * has left the guide. So one step is always current.
	 *
	 * The facts are upload_emails_sent_at (when, or null), uploads_closed,
	 * finalised, finalise_required, voting_started and results_published (bools), categories (how many
	 * categories have entries) and categories_done (how many of those have
	 * finished voting).
	 *
	 * @param array<string, bool|int|string|null> $facts What has happened, as facts() gives it.
	 * @return array<string, string> Step => state, in order.
	 */
	public static function states( array $facts ): array {
		$done = array(
			'create'        => true,
			'upload_emails' => null !== $facts['upload_emails_sent_at'] || $facts['uploads_closed'],
			'close_uploads' => $facts['uploads_closed'],
			'finalise'      => $facts['finalised'],
			'voting'        => $facts['categories'] > 0 && $facts['categories_done'] >= $facts['categories'],
			'results'       => $facts['results_published'],
			'close'         => false,
		);

		$states  = array();
		$current = null;
		foreach ( self::STEPS as $step ) {
			if ( 'finalise' === $step && ! $facts['finalised'] && ! $facts['finalise_required'] ) {
				$states[ $step ] = $facts['voting_started'] ? self::SKIPPED : self::OPTIONAL;
				continue;
			}

			if ( $done[ $step ] ) {
				$states[ $step ] = self::DONE;
			} elseif ( null === $current ) {
				$current         = $step;
				$states[ $step ] = self::CURRENT;
			} else {
				$states[ $step ] = self::TODO;
			}
		}

		return $states;
	}

	/**
	 * The current step.
	 *
	 * @param array<string, string> $states Step => state, from states().
	 * @return string
	 */
	public static function current( array $states ): string {
		return (string) array_search( self::CURRENT, $states, true );
	}

	/**
	 * A step's number, counting from 1.
	 *
	 * @param string $step Step.
	 * @return int
	 */
	public static function number( string $step ): int {
		return (int) array_search( $step, self::STEPS, true ) + 1;
	}
}
