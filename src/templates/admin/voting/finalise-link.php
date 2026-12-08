<?php
/**
 * Voting Controls line linking to the competition's Finalise entries page.
 *
 * Reads $data['url'] (the page) and $data['finalised'] (bool).
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<p class="photo-comp-finalise-link">';
if ( $data['finalised'] ) {
	echo esc_html__( 'Entries are finalised.', 'photo-competition-manager' ) . ' <a href="' . esc_url( $data['url'] ) . '">' . esc_html__( 'Run order', 'photo-competition-manager' ) . '</a>';
} else {
	echo esc_html__( 'Entries aren\'t finalised. Finalise them to fix the run order, such as for sorting prints.', 'photo-competition-manager' ) . ' <a href="' . esc_url( $data['url'] ) . '">' . esc_html__( 'Finalise entries', 'photo-competition-manager' ) . '</a>';
}
echo '</p>';
