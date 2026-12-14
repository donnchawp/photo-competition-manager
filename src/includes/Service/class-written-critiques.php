<?php
/**
 * What judges write about the images they score.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Votes_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use WP_Error;

/**
 * The rules for written critiques. Ballots saves them while a judge works,
 * then keeps each with the judge's vote on the image, so whatever deletes the
 * vote deletes its critique.
 *
 * They're plain text as the judge typed it, < and & included: escape them
 * wherever they're shown.
 *
 * @since 0.8.0
 */
final class Written_Critiques {

	/**
	 * The most characters in one.
	 */
	const MAX_LENGTH = 1000;

	/**
	 * Votes repository.
	 *
	 * @var Votes_Repository
	 */
	private $votes;

	/**
	 * Constructor.
	 *
	 * @param Votes_Repository|null $votes Votes repository.
	 */
	public function __construct( ?Votes_Repository $votes = null ) {
		$this->votes = $votes ?? new Votes_Repository();
	}

	/**
	 * Whether the competition's judges can write critiques.
	 *
	 * @since 0.8.0
	 *
	 * @param object $competition Competition row.
	 * @return bool
	 */
	public static function enabled( object $competition ): bool {
		$voting = Competition_Settings::get_voting_config( Competition_Settings::parse_without_pages( $competition->settings ) );

		return ! empty( $voting['written_critiques'] ) && Ballots::is_judged( $competition );
	}

	/**
	 * A critique as it's saved: valid text with \n line breaks, and nothing around it.
	 *
	 * @since 0.8.0
	 *
	 * @param string $critique The critique, as a page sent it.
	 * @return string
	 */
	public static function clean( string $critique ): string {
		$critique = str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( $critique ) );

		return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $critique ) );
	}

	/**
	 * Why critiques of some images can't be saved, if they're too long.
	 *
	 * @since 0.8.0
	 *
	 * @param array<int, string>     $critiques Image ID => critique, cleaned.
	 * @param array<int, int|string> $numbers   Image ID => the image's number.
	 * @return WP_Error|null 'critique_too_long', or null.
	 */
	public static function length_error( array $critiques, array $numbers ): ?WP_Error {
		$long = array_filter( $critiques, fn( string $critique ) => mb_strlen( $critique ) > self::MAX_LENGTH );
		if ( ! $long ) {
			return null;
		}

		return new WP_Error(
			'critique_too_long',
			sprintf(
				/* translators: 1: most characters in a critique, 2: list of image numbers, e.g. "#4, #7" */
				__( 'A critique can be up to %1$s characters long. Shorten the critique of: %2$s.', 'photo-competition-manager' ),
				number_format_i18n( self::MAX_LENGTH ),
				implode( ', ', array_map( fn( $number ) => '#' . $number, array_intersect_key( $numbers, $long ) ) )
			)
		);
	}

	/**
	 * What judges wrote about some images, without saying who wrote it. The
	 * caller decides who may read it.
	 *
	 * @since 0.8.0
	 *
	 * @param int[] $image_ids Image IDs.
	 * @return array<int, string[]> Image ID => its critiques. An image without any is left out.
	 */
	public function for_images( array $image_ids ): array {
		return $this->votes->critiques_for_images( $image_ids );
	}
}
