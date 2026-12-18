<?php
/**
 * The competition progress guide as one line: on the plugin's pages other
 * than Voting Controls, and on Voting Controls once the admin hides the row.
 *
 * Reads $data keys: line (text), button ({label, url} or null),
 * toggle_url, toggle_text (Hide or Show).
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// Inline layout: the plugin's stylesheets don't load on every page this shows on.
echo '<div class="notice notice-info photo-comp-progress-line"><p style="display: flex; align-items: center; gap: 8px;">';
echo '<strong>' . esc_html( $data['line'] ) . '</strong>';
if ( ! empty( $data['button'] ) ) {
	echo ' <a class="button button-small" href="' . esc_url( $data['button']['url'] ) . '">' . esc_html( $data['button']['label'] ) . '</a>';
}
echo ' <a class="photo-comp-progress-toggle" style="margin-left: auto;" href="' . esc_url( $data['toggle_url'] ) . '">' . esc_html( $data['toggle_text'] ) . '</a>';
echo '</p></div>';
