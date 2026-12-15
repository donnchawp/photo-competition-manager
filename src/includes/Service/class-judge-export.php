<?php
/**
 * Exporting a judge's personal data.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Judges_Repository;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Draft_Scores_Repository;
use PhotoCompetitionManager\Repository\Judges_Repository;
use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * WordPress's personal data exporter for judges: what the club holds about the
 * judges with an email address. Never their judge link, nor anything about
 * the entrants or the other judges. The emails sent to them are left to
 * Member_Export, which lists them by address.
 *
 * @since 0.8.0
 */
class Judge_Export {

	/**
	 * What each page exports, in order: one kind of data for every judge
	 * record holding the address.
	 */
	const PAGES = array( 'judge_items', 'judging_items', 'score_items', 'draft_items' );

	/**
	 * Judges repository.
	 *
	 * @var Judges_Repository
	 */
	private $judges;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Competitions already loaded, by ID; null for one that's gone.
	 *
	 * @var array<int, object|null>
	 */
	private $competition_cache = array();

	/**
	 * Competition grade names and titles.
	 *
	 * @var Competition_Labels
	 */
	private $labels;

	/**
	 * Constructor.
	 *
	 * @param Judges_Repository|null $judges Judges repository.
	 */
	public function __construct( ?Judges_Repository $judges = null ) {
		$this->judges       = $judges ?? new Judges_Repository();
		$this->competitions = new Competitions_Repository();
		$this->labels       = new Competition_Labels();
	}

	/**
	 * Add the judges exporter to WordPress's personal data exporters.
	 *
	 * @param array<string, array> $exporters Registered exporters.
	 * @return array<string, array>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['photo-competition-manager-judges'] = array(
			'exporter_friendly_name' => __( 'Photo Competition Manager judges', 'photo-competition-manager' ),
			'callback'               => array( new self(), 'export' ),
		);

		return $exporters;
	}

	/**
	 * WordPress's personal data exporter: one page of what the club holds
	 * about the judges with an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$judges  = $this->judges->find_by_email( $email );
		$section = self::PAGES[ $page - 1 ] ?? null;

		if ( ! $judges || ! $section ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		return array(
			'data' => $this->$section( $judges ),
			'done' => count( self::PAGES ) <= $page,
		);
	}

	/**
	 * The judge records.
	 *
	 * @param array<int, object> $judges Judge records.
	 * @return array<int, array<string, mixed>>
	 */
	private function judge_items( array $judges ): array {
		$items = array();

		foreach ( $judges as $judge ) {
			$items[] = Member_Export::item(
				'photo-competition-judge',
				__( 'Competition judge', 'photo-competition-manager' ),
				'photo-competition-judge-' . $judge->id,
				array(
					__( 'Name', 'photo-competition-manager' )  => $judge->name,
					__( 'Email', 'photo-competition-manager' ) => $judge->email,
					__( 'Added', 'photo-competition-manager' ) => $judge->created_at,
				)
			);
		}

		return $items;
	}

	/**
	 * The competitions the judges are assigned to, and whether their link
	 * was emailed. Never the link: it works while voting is open.
	 *
	 * @param array<int, object> $judges Judge records.
	 * @return array<int, array<string, mixed>>
	 */
	private function judging_items( array $judges ): array {
		$items = array();

		foreach ( ( new Competition_Judges_Repository() )->find_by_judges( wp_list_pluck( $judges, 'id' ) ) as $row ) {
			$competition = $this->competition( (int) $row->competition_id );
			$fields      = array(
				__( 'Competition', 'photo-competition-manager' )     => $competition ? $this->labels->title_for_everyone( $competition ) : '',
				__( 'Opens', 'photo-competition-manager' )           => $competition ? $competition->open_date : '',
				__( 'Closes', 'photo-competition-manager' )          => $competition ? $competition->close_date : '',
				__( 'Judge link sent', 'photo-competition-manager' ) => $row->sent_at ? __( 'Yes', 'photo-competition-manager' ) : __( 'No', 'photo-competition-manager' ),
			);
			if ( $row->sent_at ) {
				$fields[ __( 'Sent', 'photo-competition-manager' ) ] = $row->sent_at;
			}

			$items[] = Member_Export::item(
				'photo-competition-judging',
				__( 'Competitions judged', 'photo-competition-manager' ),
				'photo-competition-judging-' . $row->competition_id . '-' . $row->judge_id,
				$fields
			);
		}

		return $items;
	}

	/**
	 * The scores and critiques the judges submitted. A critique an admin
	 * edited is the edited text, with when: the original isn't kept.
	 *
	 * @param array<int, object> $judges Judge records.
	 * @return array<int, array<string, mixed>>
	 */
	private function score_items( array $judges ): array {
		$items = array();

		foreach ( ( new Votes_Repository() )->find_cast_by_judges( wp_list_pluck( $judges, 'id' ) ) as $vote ) {
			$fields = $this->scored_fields( $vote );
			if ( $vote->critique_edited_at ) {
				$fields[ __( 'Critique edited by the club', 'photo-competition-manager' ) ] = $vote->critique_edited_at;
			}

			$items[] = Member_Export::item(
				'photo-competition-judge-scores',
				__( 'Scores and critiques submitted', 'photo-competition-manager' ),
				'photo-competition-judge-score-' . $vote->id,
				$fields
			);
		}

		return $items;
	}

	/**
	 * The scores and critiques the judges saved in their draft ballots and
	 * haven't submitted. A cleared or never-given score is empty.
	 *
	 * @param array<int, object> $judges Judge records.
	 * @return array<int, array<string, mixed>>
	 */
	private function draft_items( array $judges ): array {
		$items = array();

		foreach ( ( new Draft_Scores_Repository() )->find_by_judges( wp_list_pluck( $judges, 'id' ) ) as $draft ) {
			$items[] = Member_Export::item(
				'photo-competition-judge-drafts',
				__( 'Scores and critiques not submitted', 'photo-competition-manager' ),
				'photo-competition-judge-draft-' . $draft->id,
				$this->scored_fields( $draft )
			);
		}

		return $items;
	}

	/**
	 * What a judge gave an image: where it was, its number as they saw it, the
	 * score and the critique, as escaped text that keeps its line breaks.
	 *
	 * @param object $row Vote or draft score, with competition_id, category, image_number, score and critique.
	 * @return array<string, string>
	 */
	private function scored_fields( object $row ): array {
		$competition = $this->competition( (int) $row->competition_id );
		$category    = $competition ? Competition_Settings::find_category( Competition_Settings::parse( $competition->settings ), (string) $row->category ) : null;

		return array(
			__( 'Competition', 'photo-competition-manager' )  => $competition ? $this->labels->title_for_everyone( $competition ) : '',
			__( 'Category', 'photo-competition-manager' )     => $category['label'] ?? (string) $row->category,
			__( 'Image number', 'photo-competition-manager' ) => (string) $row->image_number,
			__( 'Score', 'photo-competition-manager' )        => (string) $row->score,
			__( 'Critique', 'photo-competition-manager' )     => nl2br( esc_html( (string) $row->critique ) ),
		);
	}

	/**
	 * A competition, archived or not, loaded once per export page.
	 *
	 * @param int $competition_id Competition ID.
	 * @return object|null
	 */
	private function competition( int $competition_id ) {
		if ( ! array_key_exists( $competition_id, $this->competition_cache ) ) {
			$this->competition_cache[ $competition_id ] = $this->competitions->find( $competition_id, true );
		}

		return $this->competition_cache[ $competition_id ];
	}
}
