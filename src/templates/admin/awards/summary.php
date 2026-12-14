<?php
/**
 * The Awards page's summary: a slot for each award, how many are given, and
 * Undo. Rendered with the page, and again after each change.
 *
 * Reads $data['slots']: award => its label and the image that holds it (id,
 * number, thumb), null while empty. $data['locked'] (string): why the awards
 * can't change, or '' when they can. $data['given'] and $data['needed'] (int).
 * $data['can_undo'] (bool).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<ul class="photo-comp-awards-slots">';
foreach ( $data['slots'] as $award => $slot ) {
	$image = $slot['image'];

	echo '<li class="photo-comp-awards-slot" data-slot="' . esc_attr( $award ) . '"' . ( $image ? ' data-holder="' . esc_attr( (string) $image['id'] ) . '"' : '' ) . '>';
	echo '<span class="photo-comp-awards-slot-picture">';
	if ( $image && '' !== $image['thumb'] ) {
		echo '<img src="' . esc_url( $image['thumb'] ) . '" alt="" />';
	}
	echo '</span>';
	echo '<span class="photo-comp-awards-slot-text"><span class="photo-comp-award photo-comp-award-' . esc_attr( $award ) . '">';
	echo esc_html( $slot['label'] ) . '</span> ';
	/* translators: %d: image number */
	echo '<span class="photo-comp-awards-slot-number">' . esc_html( $image ? sprintf( __( 'Image %d', 'photo-competition-manager' ), $image['number'] ) : __( 'Empty', 'photo-competition-manager' ) ) . '</span></span>';
	if ( $image && '' === $data['locked'] ) {
		/* translators: 1: award, e.g. "Gold", 2: image number */
		echo '<button type="button" class="photo-comp-awards-remove" data-remove="' . esc_attr( $award ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %1$s from image %2$d', 'photo-competition-manager' ), $slot['label'], $image['number'] ) ) . '">&times;</button>';
	}
	echo '</li>';
}
echo '</ul>';

echo '<p class="photo-comp-awards-progress">';
if ( $data['given'] >= $data['needed'] ) {
	echo '<span class="photo-comp-awards-ready"><span aria-hidden="true">&#10003;</span> ' . esc_html__( 'All awards given', 'photo-competition-manager' ) . '</span>';
} else {
	/* translators: 1: awards given, 2: awards to give */
	echo '<span>' . esc_html( sprintf( __( '%1$d of %2$d awards given', 'photo-competition-manager' ), $data['given'], $data['needed'] ) ) . '</span>';
}
if ( '' === $data['locked'] ) {
	echo ' <button type="button" class="button button-small" data-undo' . disabled( $data['can_undo'], false, false ) . '>' . esc_html__( 'Undo', 'photo-competition-manager' ) . '</button>';
} else {
	echo ' <span>' . esc_html( $data['locked'] ) . '</span>';
}
echo '</p>';
