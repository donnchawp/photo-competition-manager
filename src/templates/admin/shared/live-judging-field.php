<?php
/**
 * The "Judges score live" setting on the type and competition settings forms.
 *
 * Its script, admin-judges-only-fields.js, shows it only while "Who scores" is Judges.
 *
 * Reads $data['live'] (bool) and $data['locked'] (bool: voting has started,
 * so it can't change).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<p class="photo-comp-judges-only-field">';
echo '<label for="live_judging">';
echo '<input type="checkbox" id="live_judging" name="live_judging" value="1"' . checked( $data['live'], true, false ) . disabled( $data['locked'], true, false ) . ' />';
if ( $data['locked'] && $data['live'] ) {
	// A disabled checkbox isn't sent, so send the value it can't change from.
	echo '<input type="hidden" name="live_judging" value="1" />';
}
echo ' ' . esc_html__( 'Judges score live', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'For judging in front of an audience. Each judge\'s phone shows the image on screen, and the slideshow waits until every judge has scored it, then shows its total score. Off, judges score each category at their own pace. It can\'t be combined with several categories taking votes at once, or with judges writing critiques.', 'photo-competition-manager' ) . '</span>';
if ( $data['locked'] ) {
	echo '<br /><span class="description">' . esc_html__( 'Voting has started, so this can\'t change until the competition is reset.', 'photo-competition-manager' ) . '</span>';
}
echo '</p>';
