<?php
/**
 * The list of awards under Give awards, shared by the type and competition
 * settings forms. admin-award-list.js adds, removes and moves them, and hides
 * the list while Give awards is off.
 *
 * Reads $data['awards'] (array<string, string>): award ID => name.
 * $data['locked'] (string): why awards can't be added or removed, or '' when they can.
 *
 * @package PhotoCompetitionManager
 */

use PhotoCompetitionManager\Support\Competition_Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

$award_row = static function ( string $id, string $name ) use ( $data ): void {
	echo '<li>';
	echo '<input type="text" name="awards[' . esc_attr( $id ) . ']" value="' . esc_attr( $name ) . '" class="regular-text" maxlength="' . esc_attr( (string) Competition_Settings::MAX_AWARD_NAME_LENGTH ) . '" aria-label="' . esc_attr__( 'Award name', 'photo-competition-manager' ) . '" /> ';
	echo '<button type="button" class="button" data-move="-1" aria-label="' . esc_attr__( 'Move up', 'photo-competition-manager' ) . '">&uarr;</button> ';
	echo '<button type="button" class="button" data-move="1" aria-label="' . esc_attr__( 'Move down', 'photo-competition-manager' ) . '">&darr;</button>';
	if ( '' === $data['locked'] ) {
		echo ' <button type="button" class="button" data-remove-award style="color: #b32d2e;">' . esc_html__( 'Remove', 'photo-competition-manager' ) . '</button>';
	}
	echo '</li>';
};

echo '<div class="photo-comp-award-list" data-max="' . esc_attr( (string) Competition_Settings::MAX_AWARDS ) . '" role="group" aria-labelledby="photo-comp-award-list-title">';
echo '<input type="hidden" name="awards_section" value="1" />';
echo '<p id="photo-comp-award-list-title"><strong>' . esc_html__( 'Awards', 'photo-competition-manager' ) . '</strong></p>';

echo '<ol>';
foreach ( $data['awards'] as $award_id => $award_name ) {
	$award_row( $award_id, $award_name );
}
echo '</ol>';

if ( '' === $data['locked'] ) {
	echo '<template>';
	$award_row( 'new', '' );
	echo '</template>';
	echo '<p><button type="button" class="button" data-add-award>' . esc_html__( 'Add Award', 'photo-competition-manager' ) . '</button></p>';
	/* translators: %d: the most awards allowed */
	echo '<p class="description">' . esc_html( sprintf( __( 'Each award is given once in each category and grade. Use any names you like, for up to %d awards. They\'re shown in this order. An award with a blank name is removed.', 'photo-competition-manager' ), Competition_Settings::MAX_AWARDS ) ) . '</p>';
} else {
	echo '<p class="description">' . esc_html( $data['locked'] ) . '</p>';
}
echo '</div>';
