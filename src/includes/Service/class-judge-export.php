<?php
/**
 * Exporting a judge's personal data.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Judges_Repository;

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
	const PAGES = array( 'judge_items' );

	/**
	 * Judges repository.
	 *
	 * @var Judges_Repository
	 */
	private $judges;

	/**
	 * Constructor.
	 *
	 * @param Judges_Repository|null $judges Judges repository.
	 */
	public function __construct( ?Judges_Repository $judges = null ) {
		$this->judges = $judges ?? new Judges_Repository();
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
}
