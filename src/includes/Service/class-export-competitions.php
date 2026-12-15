<?php
/**
 * The competitions an export's items are about.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * Loads the competitions a personal data export's items are about, archived
 * or not, once per export page, and labels each item by its competition and
 * category. Shared by the members' and judges' exporters.
 *
 * @since 0.8.0
 */
class Export_Competitions {

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Competition titles.
	 *
	 * @var Competition_Labels
	 */
	private $labels;

	/**
	 * Competitions already loaded, by ID; null for one that's gone.
	 *
	 * @var array<int, object|null>
	 */
	private $loaded = array();

	/**
	 * Competition and category fields already built, by competition ID and category.
	 *
	 * @var array<string, array<string, string>>
	 */
	private $fields = array();

	/**
	 * Constructor.
	 *
	 * @param Competition_Labels|null $labels Competition titles.
	 */
	public function __construct( ?Competition_Labels $labels = null ) {
		$this->competitions = new Competitions_Repository();
		$this->labels       = $labels ?? new Competition_Labels();
	}

	/**
	 * A competition, archived or not.
	 *
	 * @param int $competition_id Competition ID.
	 * @return object|null Null if it's gone.
	 */
	public function find( int $competition_id ) {
		if ( ! array_key_exists( $competition_id, $this->loaded ) ) {
			$this->loaded[ $competition_id ] = $this->competitions->find( $competition_id, true );
		}

		return $this->loaded[ $competition_id ];
	}

	/**
	 * The competition's title and the category's label, for an item about one.
	 *
	 * @param object|null $competition Competition record, or null if it's gone.
	 * @param string      $category    Category slug.
	 * @return array<string, string>
	 */
	public function fields( $competition, string $category ): array {
		if ( ! $competition ) {
			return array(
				__( 'Competition', 'photo-competition-manager' ) => '',
				__( 'Category', 'photo-competition-manager' ) => $category,
			);
		}

		$key = $competition->id . ' ' . $category;
		if ( ! isset( $this->fields[ $key ] ) ) {
			$found = Competition_Settings::find_category( Competition_Settings::parse( $competition->settings ), $category );

			$this->fields[ $key ] = array(
				__( 'Competition', 'photo-competition-manager' ) => $this->labels->title_for_everyone( $competition ),
				__( 'Category', 'photo-competition-manager' ) => $found['label'] ?? $category,
			);
		}

		return $this->fields[ $key ];
	}

	/**
	 * The competition's title, for an item about it.
	 *
	 * @param object|null $competition Competition record, or null if it's gone.
	 * @return string Empty if it's gone.
	 */
	public function title( $competition ): string {
		return $competition ? $this->labels->title_for_everyone( $competition ) : '';
	}
}
