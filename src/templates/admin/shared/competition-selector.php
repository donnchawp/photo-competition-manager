<?php
/**
 * Competition selector shared by the admin screens that work on one
 * competition. Choosing one goes to its address.
 *
 * $data['options']: the competitions (url, selected, title). When none is
 * selected, a "Choose a competition" option is shown first.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<div class="competition-selector" style="margin: 20px 0;">';
echo '<label for="competition-select" style="margin-right: 10px;"><strong>' . esc_html__( 'Competition:', 'photo-competition-manager' ) . '</strong></label>';
echo '<select id="competition-select">';
if ( ! in_array( true, array_column( $data['options'], 'selected' ), true ) ) {
	echo '<option value="" selected>' . esc_html__( 'Choose a competition', 'photo-competition-manager' ) . '</option>';
}
foreach ( $data['options'] as $option ) {
	$selected = $option['selected'] ? ' selected' : '';
	echo '<option value="' . esc_url( $option['url'] ) . '"' . esc_attr( $selected ) . '>' . esc_html( $option['title'] ) . '</option>';
}
echo '</select>';
echo '</div>';
