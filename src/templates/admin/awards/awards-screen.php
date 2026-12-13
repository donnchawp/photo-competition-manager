<?php
/**
 * The Awards page, where the organiser enters the awards the judges decide
 * on. The judges see it, so it shows no authors' names.
 *
 * Reads $data['selector_html']: the rendered selector of the competitions that
 * give awards, or '' when none does, and $data['competition_id'] (int): the
 * one shown, or 0 when the one asked for gives none; the keys below are set
 * only when it's shown.
 * $data['tabs']: its categories and grades with images (url, label with how
 * many awards are given, active, ready once it has them all). The rest are set only when it has any.
 * $data['category'] and $data['grade']: the selected one's slugs.
 * $data['summary']: the rendered award slots, and $data['status'] (string):
 * the same in words. $data['awards']: entry ID => the ID of the award it holds.
 * $data['award_names']: award ID => name, in the club's order.
 * $data['locked'] (bool): the awards can't change. $data['regraded'] (bool):
 * they can only because an image's grade was corrected after they were locked.
 * $data['shortlist']: the images to pick from, best first, each with id,
 * number, score, thumb and full ('' when its file is missing).
 * $data['ajax_url'] and $data['ajax_action'].
 *
 * Each image has a button for each award, and the preview has the same ones.
 * admin-awards.js saves each click and shows what the server returns.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

$award_buttons = static function ( string $held ) use ( $data ): void {
	$position = 0;

	echo '<div class="photo-comp-awards-choices" role="group" aria-label="' . esc_attr__( 'Award', 'photo-competition-manager' ) . '">';
	foreach ( $data['award_names'] as $award => $name ) {
		// The number key that gives it: 0 is the tenth.
		$key = ( ++$position ) % 10;
		echo '<button type="button" class="photo-comp-awards-choice photo-comp-awards-choice-' . esc_attr( $award ) . '" data-award="' . esc_attr( $award ) . '" aria-pressed="' . ( $award === $held ? 'true' : 'false' ) . '" aria-keyshortcuts="' . esc_attr( (string) $key ) . '"' . disabled( $data['locked'], true, false ) . '>' . esc_html( $name ) . '</button>';
	}
	echo '</div>';
};

echo '<div class="wrap photo-comp-awards">';
echo '<h1>' . esc_html__( 'Awards', 'photo-competition-manager' ) . '</h1>';

echo $data['selector_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

if ( ! $data['competition_id'] ) {
	echo '<p>' . esc_html__( 'That competition doesn\'t give awards. Turn on Give awards in its settings to use this page.', 'photo-competition-manager' ) . '</p></div>';
	return;
}

if ( ! $data['tabs'] ) {
	echo '<p>' . esc_html__( 'This competition has no images to give awards to yet.', 'photo-competition-manager' ) . '</p></div>';
	return;
}

echo '<p class="photo-comp-awards-groups">';
foreach ( $data['tabs'] as $group_tab ) {
	echo '<a href="' . esc_url( $group_tab['url'] ) . '" class="button' . ( $group_tab['ready'] ? ' is-ready' : '' ) . ( $group_tab['active'] ? ' button-primary" aria-current="page' : '' ) . '">' . esc_html( $group_tab['label'] ) . '</a> ';
}
echo '</p>';

if ( $data['regraded'] ) {
	echo '<p><strong>' . esc_html__( 'A member\'s grade was corrected after results were published, so this grade\'s awards can change. Check that each one is still right.', 'photo-competition-manager' ) . '</strong></p>';
}

if ( ! $data['locked'] ) {
	echo '<p>' . esc_html__( 'Click an award under an image to give it, and again to take it away. Images without an award have a red line around them. If another image has that award, the two swap awards, or it moves when this image has none. Click an image to see it larger. With an image selected, the number keys give awards too, in the order of the buttons: 1 for the first, 2 for the second, and 0 for the tenth. Changes are saved straight away. A category and grade goes green once it has all its awards.', 'photo-competition-manager' ) . '</p>';
}

echo '<div class="photo-comp-awards-app" data-ajax-url="' . esc_url( $data['ajax_url'] ) . '" data-action="' . esc_attr( $data['ajax_action'] ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'photo_comp_awards_' . $data['competition_id'] ) ) . '" data-competition-id="' . esc_attr( (string) $data['competition_id'] ) . '" data-category="' . esc_attr( $data['category'] ) . '" data-grade="' . esc_attr( $data['grade'] ) . '" data-failed="' . esc_attr__( 'That change couldn\'t be saved. Check your connection and try again, or reload the page.', 'photo-competition-manager' ) . '">';

echo '<p class="screen-reader-text" role="status">' . esc_html( $data['status'] ) . '</p>';

echo '<div class="photo-comp-awards-panel">';
echo '<div class="photo-comp-awards-summary" tabindex="-1">' . $data['summary'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
echo '<p class="photo-comp-awards-error" role="alert"></p>';
echo '</div>';

echo '<ul class="photo-comp-awards-shortlist">';
foreach ( $data['shortlist'] as $image ) {
	/* translators: %d: image number */
	$name = sprintf( __( 'Image %d', 'photo-competition-manager' ), $image['number'] );
	/* translators: %s: total score */
	$score = sprintf( _n( '%s point', '%s points', $image['score'], 'photo-competition-manager' ), number_format_i18n( $image['score'] ) );

	echo '<li class="photo-comp-awards-image" data-entry="' . esc_attr( (string) $image['id'] ) . '">';
	if ( '' !== $image['full'] ) {
		echo '<button type="button" class="photo-comp-awards-open" data-full="' . esc_url( $image['full'] ) . '">';
		echo '<img src="' . esc_url( $image['thumb'] ) . '" alt="" />';
	} else {
		echo '<div class="photo-comp-awards-open"><span class="photo-comp-awards-missing">' . esc_html__( 'Image unavailable', 'photo-competition-manager' ) . '</span>';
	}
	echo '<span class="photo-comp-awards-meta"><span>' . esc_html( $name ) . '</span> <span>' . esc_html( $score ) . '</span></span>';
	echo '' !== $image['full'] ? '</button>' : '</div>';
	$award_buttons( $data['awards'][ $image['id'] ] ?? '' );
	echo '</li>';
}
echo '</ul>';

echo '<dialog class="photo-comp-awards-preview" aria-labelledby="photo-comp-awards-preview-title" tabindex="-1">';
echo '<p id="photo-comp-awards-preview-title" class="photo-comp-awards-preview-title" aria-live="polite"></p>';
echo '<button type="button" class="photo-comp-awards-preview-close" data-close aria-label="' . esc_attr__( 'Close', 'photo-competition-manager' ) . '">&times;</button>';
echo '<div class="photo-comp-awards-preview-stage"></div>';
echo '<button type="button" class="photo-comp-awards-preview-previous" data-step="-1" aria-label="' . esc_attr__( 'Previous image', 'photo-competition-manager' ) . '">&lsaquo;</button>';
$award_buttons( '' );
echo '<button type="button" class="photo-comp-awards-preview-next" data-step="1" aria-label="' . esc_attr__( 'Next image', 'photo-competition-manager' ) . '">&rsaquo;</button>';
echo '<p class="photo-comp-awards-error" role="alert"></p>';
echo '</dialog>';

echo '</div></div>';
