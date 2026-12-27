<?php
/**
 * The names a competition shows for grades.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Competition_Types_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;

/**
 * A competition type may show a grade under its own name. Recorded results keep
 * the grade's slug, so a name is applied when shown and renaming relabels old results.
 *
 * @since 0.4.0
 *
 * @package PhotoCompetitionManager\Service
 */
class Competition_Labels {

	/**
	 * Types repository.
	 *
	 * @var Competition_Types_Repository
	 */
	private $types;

	/**
	 * Images repository.
	 *
	 * @var Images_Repository
	 */
	private $images;

	/**
	 * Each type's non-blank grade names and the slugs of the club grades it
	 * uses, by type ID, once looked up.
	 *
	 * @var array<int, array{names: array<string,string>, used: string[]}>
	 */
	private $type_grades = array();

	/**
	 * The "everyone" form of each competition's title, by competition ID, once built.
	 *
	 * @var array<int, string>
	 */
	private $everyone_titles = array();

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 * @param Competition_Types_Repository|null $types  Types repository.
	 * @param Images_Repository|null            $images Images repository.
	 */
	public function __construct( ?Competition_Types_Repository $types = null, ?Images_Repository $images = null ) {
		$this->types  = $types ?? new Competition_Types_Repository();
		$this->images = $images ?? new Images_Repository();
	}

	/**
	 * A grade's name for a competition: its type's name, else the club's label, else the slug.
	 *
	 * @since 0.4.0
	 * @param object $competition Competition row.
	 * @param string $grade_slug  Grade slug.
	 * @return string
	 */
	public function grade_label( object $competition, string $grade_slug ): string {
		return $this->grade_labels( $competition )[ $grade_slug ] ?? $grade_slug;
	}

	/**
	 * The name of a grade recorded in a competition's results: "Ungraded" for
	 * an entry ranked without one, as the results page shows it.
	 *
	 * @since 0.6.0
	 * @param object $competition Competition row.
	 * @param string $grade_slug  Recorded grade slug, '' when ungraded.
	 * @return string
	 */
	public function recorded_grade_label( object $competition, string $grade_slug ): string {
		return '' === $grade_slug ? __( 'Ungraded', 'photo-competition-manager' ) : $this->grade_label( $competition, $grade_slug );
	}

	/**
	 * The club's grades as slug => name for a competition, with its type's renames applied.
	 *
	 * @since 0.4.0
	 * @param object $competition Competition row.
	 * @return array<string,string>
	 */
	public function grade_labels( object $competition ): array {
		$labels = Competition_Settings::grade_labels();

		foreach ( $this->type_names( $competition ) as $slug => $name ) {
			if ( isset( $labels[ $slug ] ) ) {
				$labels[ $slug ] = $name;
			}
		}

		return $labels;
	}

	/**
	 * A grade's name for the admin: "Cup (Advanced)" when the type renames it, else the club's label.
	 *
	 * @since 0.4.0
	 * @param object $competition Competition row.
	 * @param string $grade_slug  Grade slug.
	 * @return string
	 */
	public function admin_grade_label( object $competition, string $grade_slug ): string {
		$club   = Competition_Settings::grade_labels()[ $grade_slug ] ?? $grade_slug;
		$custom = $this->type_names( $competition )[ $grade_slug ] ?? '';

		if ( '' === $custom || $custom === $club || ! isset( Competition_Settings::grade_labels()[ $grade_slug ] ) ) {
			return $club;
		}

		/* translators: 1: the grade name the competition type shows, 2: the club's name for the grade */
		return sprintf( __( '%1$s (%2$s)', 'photo-competition-manager' ), $custom, $club );
	}

	/**
	 * A competition's title as one recipient sees it.
	 *
	 * A {grade} in the title becomes the recipient's grade name, or, for no recipient or
	 * one without a grade the competition uses, the names of the grades that hold entries.
	 *
	 * @since 0.4.0
	 * @param object      $competition Competition row.
	 * @param object|null $recipient   Member (or judge) the title is shown to.
	 * @return string
	 */
	public function title_for( object $competition, ?object $recipient = null ): string {
		$title = (string) $competition->title;

		if ( false === strpos( $title, '{grade}' ) ) {
			return $title;
		}

		$grade  = (string) ( $recipient->grade ?? '' );
		$labels = $this->grade_labels( $competition );

		if ( '' !== $grade && isset( $labels[ $grade ] ) ) {
			return str_replace( '{grade}', $labels[ $grade ], $title );
		}

		return str_replace( '{grade}', $this->everyone_grades( $competition, $labels ), $title );
	}

	/**
	 * A competition's title for display to everyone.
	 *
	 * @since 0.4.0
	 * @param object $competition Competition row.
	 * @return string
	 */
	public function title_for_everyone( object $competition ): string {
		return $this->title_for( $competition, null );
	}

	/**
	 * A competition's title in an admin drop-down that lists archived ones: marked "(Archived)" when it is.
	 *
	 * @since 0.8.0
	 * @param object $competition Competition row.
	 * @return string
	 */
	public function picker_title( object $competition ): string {
		$title = $this->title_for_everyone( $competition );

		return empty( $competition->deleted_at ) ? $title : $title . ' ' . __( '(Archived)', 'photo-competition-manager' );
	}

	/**
	 * The names of the grades that hold entries, joined; the names of every grade
	 * the type uses when none do.
	 *
	 * @param object               $competition Competition row.
	 * @param array<string,string> $labels      Grade names by slug.
	 * @return string
	 */
	private function everyone_grades( object $competition, array $labels ): string {
		$id = (int) ( $competition->id ?? 0 );

		if ( ! isset( $this->everyone_titles[ $id ] ) ) {
			$entered = $id ? $this->images->entrant_grades( $id ) : array();
			$names   = array_values( array_intersect_key( $labels, array_flip( (array) $entered ) ) );
			if ( ! $names ) {
				$names = array_values( array_intersect_key( $labels, array_flip( $this->used_grades( $competition ) ) ) );
			}

			$this->everyone_titles[ $id ] = implode( ' / ', $names );
		}

		return $this->everyone_titles[ $id ];
	}

	/**
	 * The non-blank grade names of a competition's type.
	 *
	 * @param object $competition Competition row.
	 * @return array<string,string>
	 */
	private function type_names( object $competition ): array {
		return $this->type_grades( $competition )['names'];
	}

	/**
	 * The slugs of the club's grades a competition's type uses, in the club's order.
	 *
	 * @since 0.4.0
	 * @param object $competition Competition row.
	 * @return string[]
	 */
	public function used_grades( object $competition ): array {
		return $this->type_grades( $competition )['used'];
	}

	/**
	 * A competition's type's grade names and used grades, looked up once per type.
	 *
	 * @param object $competition Competition row.
	 * @return array{names: array<string,string>, used: string[]}
	 */
	private function type_grades( object $competition ): array {
		$type_id = (int) ( $competition->type_id ?? 0 );

		if ( ! isset( $this->type_grades[ $type_id ] ) ) {
			$type   = $type_id ? $this->types->find( $type_id ) : null;
			$unused = $type ? $type->unused_grades : array();

			$this->type_grades[ $type_id ] = array(
				'names' => $type ? array_filter( array_map( 'strval', (array) $type->grade_names ), 'strlen' ) : array(),
				'used'  => array_values( array_diff( array_map( 'strval', array_keys( Competition_Settings::grade_labels() ) ), $unused ) ),
			);
		}

		return $this->type_grades[ $type_id ];
	}

	/**
	 * Who an entry is by, as results show it: its member, or in an interclub competition its
	 * photographer and club ("Photographer — Club"). A member deleted since is a former member.
	 *
	 * @since 0.4.0
	 *
	 * @param object      $competition Competition row.
	 * @param object|null $entry       The entry, or null for a recorded entry removed since.
	 * @param object|null $member      The entry's member, or null for a former member.
	 * @return string
	 */
	public function entry_by( object $competition, ?object $entry, ?object $member ): string {
		$name = $this->member_name( $member );

		if ( ! $entry || '' === (string) $entry->photographer || ! Competition_Settings::parse( $competition->settings )['interclub']['enabled'] ) {
			return $name;
		}

		/* translators: 1: photographer's name, 2: club's name */
		return sprintf( __( '%1$s — %2$s', 'photo-competition-manager' ), $entry->photographer, $name );
	}

	/**
	 * An entry's member by name, without its photographer: in an interclub competition,
	 * the club alone. A member deleted since is a former member.
	 *
	 * @since 0.7.0
	 *
	 * @param object|null $member The entry's member, or null for a former member.
	 * @return string
	 */
	public function member_name( ?object $member ): string {
		return $member ? (string) $member->name : __( 'Former member', 'photo-competition-manager' );
	}
}
