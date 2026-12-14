<?php
/**
 * Judges partial for the admin voting controls page.
 *
 * Says the competition is scored by external judges, and whether each one
 * has scored the open category, or how many images their draft ballot has
 * scored, as of this page load, never the scores themselves. The judges are in the room, so it doesn't refresh itself, except
 * that the script loads it again when a live slideshow stops; it's there to check before closing voting, which doesn't wait for missing ballots unless the judges score live.
 *
 * @package PhotoCompetitionManager
 *
 * @var array $data {
 *     @type array<int, array{name: string, submitted: bool, scored: int}> $judges Judges assigned to the competition; scored counts the images in their draft.
 *     @type int                                                           $total  Images in the category.
 *     @type bool                                                          $live   Whether judges score live, when names start with the judge's number.
 * }
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

// The heading sits inside .inside, as on the page's other cards, which gives it the card's padding.
echo '<div class="postbox photo-comp-judges-progress">';
echo '<div class="inside">';
echo '<h2>' . esc_html__( 'Judges', 'photo-competition-manager' ) . '</h2>';
if ( $data['live'] ) {
	echo '<p>' . esc_html__( 'Judges score each image as the slideshow shows it. The room sees only their numbers. This list updates when the slideshow stops.', 'photo-competition-manager' ) . '</p>';
} else {
	echo '<p>' . esc_html__( 'Judging is by external judges. Before you close voting, check every judge\'s scores have arrived: a draft doesn\'t count until the judge submits it. Reload the page to update this list.', 'photo-competition-manager' ) . '</p>';
}
echo '<table class="widefat striped"><tbody>';
foreach ( $data['judges'] as $judge ) {
	echo '<tr>';
	echo '<td>' . esc_html( $judge['name'] ) . '</td>';
	if ( $judge['submitted'] ) {
		echo '<td>' . esc_html__( 'Scored', 'photo-competition-manager' ) . '</td>';
	} elseif ( $data['live'] ) {
		/* translators: 1: number of images the judge has scored so far, 2: number of images in the category */
		echo '<td>' . esc_html( sprintf( __( '%1$d of %2$d scored', 'photo-competition-manager' ), $judge['scored'], $data['total'] ) ) . '</td>';
	} else {
		/* translators: 1: number of images the judge has scored so far, 2: number of images in the category */
		echo '<td>' . esc_html( sprintf( __( 'Draft: %1$d of %2$d scored', 'photo-competition-manager' ), $judge['scored'], $data['total'] ) ) . '</td>';
	}
	echo '</tr>';
}
echo '</tbody></table>';
echo '</div>';
echo '</div>';
