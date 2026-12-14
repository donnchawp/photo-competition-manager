<?php
/**
 * Edit-member form partial for the admin members page.
 *
 * Reads $data['member'] (object with id, name, email, grade, active,
 * committee, images_public), $data['grade_options'] (array<string,string> of grade slug =>
 * label), $data['grade_notes'] (string[]: how types that differ name and use
 * the grades), $data['members_url'] (string), $data['type_options'] (array<int,string>
 * of type ID => name; empty unless the club has several types),
 * $data['member_type'] (int|null: the member's type ID),
 * $data['archive_on'] (bool: whether past competitions are on),
 * $data['stopped'] (bool: whether the member stopped emails about future competitions) and
 * $data['newsletter_url'] (string: the page those emails are sent from).
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<form method="post" class="card" style="max-width: 520px; margin-bottom: 24px; padding: 16px;">';
echo '<h2>' . esc_html__( 'Edit Member', 'photo-competition-manager' ) . '</h2>';

wp_nonce_field( 'photo_competition_member_update_' . (int) $data['member']->id, 'photo_competition_member_nonce' );

echo '<input type="hidden" name="photo_competition_action" value="update_member" />';
echo '<input type="hidden" name="member_id" value="' . esc_attr( $data['member']->id ) . '" />';

echo '<p>';
echo '<label for="member_name">' . esc_html__( 'Name', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="text" id="member_name" name="member_name" class="regular-text" required value="' . esc_attr( $data['member']->name ) . '" />';
echo '</p>';

echo '<p>';
echo '<label for="member_email">' . esc_html__( 'Email', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="email" id="member_email" name="member_email" class="regular-text" required value="' . esc_attr( $data['member']->email ) . '" />';
echo '</p>';

echo '<p>';
echo '<label for="member_grade">' . esc_html__( 'Grade', 'photo-competition-manager' ) . '</label><br />';
echo '<select id="member_grade" name="member_grade" class="regular-text" required>';
foreach ( $data['grade_options'] as $grade_slug => $grade_label ) {
	echo '<option value="' . esc_attr( $grade_slug ) . '"' . selected( $data['member']->grade, $grade_slug, false ) . '>' . esc_html( $grade_label ) . '</option>';
}
echo '</select>';
foreach ( $data['grade_notes'] as $grade_note ) {
	echo '<br /><span class="description">' . esc_html( $grade_note ) . '</span>';
}
echo '</p>';

echo '<p>';
echo '<label>';
echo '<input type="checkbox" name="member_active" value="1"' . checked( (bool) $data['member']->active, true, false ) . ' /> ';
echo esc_html__( 'Active', 'photo-competition-manager' );
echo '</label>';
echo '</p>';

echo '<p>';
echo '<label>';
echo '<input type="checkbox" name="member_committee" value="1"' . checked( (bool) ( $data['member']->committee ?? false ), true, false ) . ' /> ';
echo esc_html__( 'Committee Member', 'photo-competition-manager' );
echo '</label>';
echo '</p>';

if ( ! empty( $data['archive_on'] ) ) {
	echo '<p>';
	echo '<label>';
	echo '<input type="checkbox" name="member_images_public" value="1"' . checked( (bool) (int) ( $data['member']->images_public ?? 1 ), true, false ) . ' /> ';
	echo esc_html__( 'Show their images in past competitions', 'photo-competition-manager' );
	echo '</label>';
	echo '</p>';
	echo '<p class="description">' . esc_html__( 'Members can change this themselves, and hide single images, on their entries page.', 'photo-competition-manager' ) . '</p>';
}

echo '<p>';
echo '<label>';
echo '<input type="checkbox" name="member_announcements_on" value="1"' . checked( ! $data['stopped'], true, false ) . ' /> ';
echo esc_html__( 'Subscribe to newsletter emails', 'photo-competition-manager' );
echo '</label>';
echo '</p>';
echo '<p class="description">' . wp_kses(
	sprintf(
		/* translators: %s: link to the Send newsletter page */
		__( 'Sent by an organiser from Competitions → %s, to tell members about a competition before it opens. Only change this if the member asks you to. Upload links, voting links and results are sent either way.', 'photo-competition-manager' ),
		'<a href="' . esc_url( $data['newsletter_url'] ) . '">' . esc_html__( 'Send newsletter', 'photo-competition-manager' ) . '</a>'
	),
	array( 'a' => array( 'href' => array() ) )
) . '</p>';

if ( $data['type_options'] ) {
	echo '<p>';
	echo '<label for="member_type">' . esc_html__( 'Type', 'photo-competition-manager' ) . '</label><br />';
	echo '<select id="member_type" name="member_type">';
	echo '<option value="">' . esc_html__( 'None', 'photo-competition-manager' ) . '</option>';
	foreach ( $data['type_options'] as $type_id => $type_name ) {
		echo '<option value="' . esc_attr( $type_id ) . '"' . selected( $data['member_type'], (int) $type_id, false ) . '>' . esc_html( $type_name ) . '</option>';
	}
	echo '</select>';
	echo '</p>';
}

submit_button( __( 'Update Member', 'photo-competition-manager' ) );

echo '</form>';

printf(
	'<p><a href="%s">%s</a></p>',
	esc_url( $data['members_url'] ),
	esc_html__( 'Back to members', 'photo-competition-manager' )
);
