<?php
/**
 * Voting Controls line linking to a finalised competition's run order, for
 * sorting prints. Before finalising, the steps guide offers Finalise Entries.
 *
 * Reads $data['url'] (the competition's Finalise entries page).
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<p class="photo-comp-finalise-link">' . esc_html__( 'Entries are finalised.', 'photo-competition-manager' ) . ' <a href="' . esc_url( $data['url'] ) . '">' . esc_html__( 'Run order', 'photo-competition-manager' ) . '</a></p>';
