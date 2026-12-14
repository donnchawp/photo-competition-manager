<?php
/**
 * The "Judges write critiques" setting on the type and competition settings forms.
 *
 * Its script, admin-judges-only-fields.js, shows it only while "Who scores" is Judges.
 *
 * Reads $data['critiques'] (bool) and $data['locked'] (bool: voting has started
 * or there are votes, so it can't change).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<p class="photo-comp-judges-only-field">';
echo '<label for="written_critiques">';
echo '<input type="checkbox" id="written_critiques" name="written_critiques" value="1"' . checked( $data['critiques'], true, false ) . disabled( $data['locked'], true, false ) . ' />';
if ( $data['locked'] && $data['critiques'] ) {
	// A disabled checkbox isn't sent, so send the value it can't change from.
	echo '<input type="hidden" name="written_critiques" value="1" />';
}
echo ' ' . esc_html__( 'Judges write critiques', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'Each judge can write about an image while scoring it. The entrant reads it with their results, and the Critique slideshow shows it beside the image. Neither says who wrote it. It can\'t be combined with judges scoring live.', 'photo-competition-manager' ) . '</span>';
if ( $data['locked'] ) {
	echo '<br /><span class="description">' . esc_html__( 'Voting has started or there are votes, so this can\'t change until the competition is reset and its votes are cleared.', 'photo-competition-manager' ) . '</span>';
}
echo '</p>';
