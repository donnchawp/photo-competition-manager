<?php
/**
 * A checkbox for a setting that only applies to judges, on the type and
 * competition settings forms.
 *
 * Its script, admin-judges-only-fields.js, shows it only while "Who scores" is Judges.
 *
 * Reads $data['name'] (string: the field's name and ID), $data['checked'] (bool),
 * $data['locked'] (bool: it can't change), and the texts $data['label'],
 * $data['description'] and $data['locked_note'] (shown while it's locked).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<p class="photo-comp-judges-only-field">';
echo '<label for="' . esc_attr( $data['name'] ) . '">';
echo '<input type="checkbox" id="' . esc_attr( $data['name'] ) . '" name="' . esc_attr( $data['name'] ) . '" value="1"' . checked( $data['checked'], true, false ) . disabled( $data['locked'], true, false ) . ' />';
if ( $data['locked'] && $data['checked'] ) {
	// A disabled checkbox isn't sent, so send the value it can't change from.
	echo '<input type="hidden" name="' . esc_attr( $data['name'] ) . '" value="1" />';
}
echo ' ' . esc_html( $data['label'] );
echo '</label><br />';
echo '<span class="description">' . esc_html( $data['description'] ) . '</span>';
if ( $data['locked'] ) {
	echo '<br /><span class="description">' . esc_html( $data['locked_note'] ) . '</span>';
}
echo '</p>';
