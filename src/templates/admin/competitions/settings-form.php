<?php
/**
 * Competition-specific settings form partial for the competition edit screen.
 *
 * Reads $data['competition_id'] (int), $data['category_rows_html'] (string):
 * pre-rendered category row markup, one row per configured category.
 * $data['upload_fields_html'] (string): pre-rendered
 * admin/shared/upload-constraint-fields.php markup. $data['auth_mode']
 * (string): 'password', 'token' or 'judges'. $data['scored_by_locked']
 * (bool): whether votes exist, so who scores can't move between members and
 * judges. $data['several'] (bool): several categories take votes at once.
 * $data['several_locked'] (bool): whether a category has started voting, so
 * that can't change. $data['live_judging_html'] (string): pre-rendered
 * admin/shared/live-judging-field.php markup. $data['critiques_html'] (string): pre-rendered
 * admin/shared/written-critiques-field.php markup. $data['give_awards'] (bool): whether the judges give
 * awards. $data['award_list_html'] (string): pre-rendered
 * admin/shared/award-list.php markup. $data['password_value'] (string):
 * plaintext password to prefill, or '' when unset/legacy-hashed.
 * $data['is_legacy_hash'] (bool): whether a legacy phpass-style password
 * hash is stored. $data['click_to_zoom'] (bool). $data['voting_ui_type']
 * (string): 'buttons' or 'dropdown'. $data['score_matrix_text'] (string):
 * comma-separated score matrix values. $data['progress_meter_type']
 * (string): 'bar', 'line', 'dots', or 'radial'. $data['urls']
 * (array{upload_page: string, voting_page: string}).
 * $data['share_hash'] (string): results share hash, or '' when not
 * generated. $data['share_url'] (string): the results page with the share
 * link, from Competition_Settings::share_url(), or '' when there's no page.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<form method="post" class="card" style="max-width: 720px; padding: 16px;">';
wp_nonce_field( 'photo_competition_update_settings_' . $data['competition_id'], 'photo_competition_nonce' );
echo '<input type="hidden" name="photo_competition_action" value="update_competition_settings" />';
echo '<input type="hidden" name="competition_id" value="' . esc_attr( $data['competition_id'] ) . '" />';

echo '<h3>' . esc_html__( 'Categories', 'photo-competition-manager' ) . '</h3>';
echo '<p class="description">' . esc_html__( 'Define competition categories and upload quotas. Members can upload up to the specified number of images per category.', 'photo-competition-manager' ) . '</p>';

echo '<div id="categories-container">';
echo $data['category_rows_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
echo '</div>';

echo '<p>';
echo '<button type="button" id="add-category" class="button">' . esc_html__( 'Add Category', 'photo-competition-manager' ) . '</button>';
echo '</p>';

echo '<h3>' . esc_html__( 'Upload Constraints', 'photo-competition-manager' ) . '</h3>';

echo $data['upload_fields_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

echo '<h3>' . esc_html__( 'Voting Configuration', 'photo-competition-manager' ) . '</h3>';

echo '<p>';
echo '<label for="voting_auth_mode">' . esc_html__( 'Who scores', 'photo-competition-manager' ) . '</label><br />';
echo '<select id="voting_auth_mode" name="voting_auth_mode">';
echo '<option value="password"' . selected( $data['auth_mode'], 'password', false ) . '>' . esc_html__( 'Members, with the voting password', 'photo-competition-manager' ) . '</option>';
echo '<option value="token"' . selected( $data['auth_mode'], 'token', false ) . '>' . esc_html__( 'Members, with emailed links', 'photo-competition-manager' ) . '</option>';
echo '<option value="judges"' . selected( $data['auth_mode'], 'judges', false ) . '>' . esc_html__( 'Judges', 'photo-competition-manager' ) . '</option>';
echo '</select><br />';
echo '<span class="description">' . esc_html__( 'Choose who scores. Members can vote with a shared voting password or with links emailed to them. Judges are people outside the club who each get their own link.', 'photo-competition-manager' ) . '</span>';
if ( $data['scored_by_locked'] ) {
	echo '<br /><span class="description">' . esc_html__( 'Votes have been cast, so this can switch between the two member options but not to or from Judges.', 'photo-competition-manager' ) . '</span>';
}
echo '</p>';

echo '<p>';
echo '<label for="voting_several_categories">';
echo '<input type="checkbox" id="voting_several_categories" name="voting_several_categories" value="1"' . checked( $data['several'], true, false ) . disabled( $data['several_locked'], true, false ) . ' />';
if ( $data['several_locked'] && $data['several'] ) {
	// A disabled checkbox isn't sent, so send the value it can't change from.
	echo '<input type="hidden" name="voting_several_categories" value="1" />';
}
echo ' ' . esc_html__( 'Let several categories take votes at once', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'Off, voting opens in one category at a time. On, voting opens in every category at once, and members are sent one email covering them all.', 'photo-competition-manager' ) . '</span>';
if ( $data['several_locked'] ) {
	echo '<br /><span class="description">' . esc_html__( 'Voting has started, so this can\'t change until the competition is reset.', 'photo-competition-manager' ) . '</span>';
}
echo '</p>';

echo $data['live_judging_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
echo $data['critiques_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

echo '<p>';
echo '<label for="voting_password">' . esc_html__( 'Voting password', 'photo-competition-manager' ) . '</label><br />';

echo '<input type="text" id="voting_password" name="voting_password" value="' . esc_attr( $data['password_value'] ) . '" class="regular-text" />';

if ( $data['is_legacy_hash'] ) {
	echo '<br /><label>';
	echo '<input type="checkbox" id="voting_password_clear" name="voting_password_clear" value="1" />';
	echo ' ' . esc_html__( 'Remove password protection', 'photo-competition-manager' );
	echo '</label>';
	echo '<br /><span class="description">' . esc_html__( 'A password is currently set. Enter a new password to change it, check the box above to remove password protection, or leave both blank to keep the existing password. Passwords are not case-sensitive.', 'photo-competition-manager' ) . '</span>';
} else {
	echo '<br /><span class="description">' . esc_html__( 'Members voting with the password need it. With emailed links, members need it too, as a check that they are in the room where it is shown. Leave blank for no password. Judges never need it. Passwords are case insensitive.', 'photo-competition-manager' ) . '</span>';
}
echo '</p>';

echo '<p>';
echo '<label for="click_image_to_zoom">';
echo '<input type="checkbox" id="click_image_to_zoom" name="click_image_to_zoom" value="1"' . checked( $data['click_to_zoom'], true, false ) . ' />';
echo ' ' . esc_html__( 'Click image to zoom on voting form', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'When enabled, images in the voting form can be clicked to open full-size in a new tab. When disabled, images are not clickable to prevent accidental navigation. Recommended: off for touch devices.', 'photo-competition-manager' ) . ' ' . esc_html__( 'Judges, and members when several categories take votes at once, can always open images full screen on the voting page, whatever this is set to.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="voting_ui_type">' . esc_html__( 'Voting UI Type', 'photo-competition-manager' ) . '</label><br />';
echo '<select id="voting_ui_type" name="voting_ui_type">';
echo '<option value="buttons"' . selected( $data['voting_ui_type'], 'buttons', false ) . '>' . esc_html__( 'Horizontal Score Buttons', 'photo-competition-manager' ) . '</option>';
echo '<option value="dropdown"' . selected( $data['voting_ui_type'], 'dropdown', false ) . '>' . esc_html__( 'Dropdown', 'photo-competition-manager' ) . '</option>';
echo '</select><br />';
echo '<span class="description">' . esc_html__( 'Pick the layout voters use in this competition. Leave set to buttons for the quickest scoring experience.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="score_matrix">' . esc_html__( 'Score Matrix (comma-separated)', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="text" id="score_matrix" name="score_matrix" value="' . esc_attr( $data['score_matrix_text'] ) . '" class="regular-text" />';
echo '<span class="description">' . esc_html__( 'E.g., 9, 8, 7, 6, 5', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="give_awards">';
echo '<input type="checkbox" id="give_awards" name="give_awards" value="1"' . checked( $data['give_awards'], true, false ) . ' />';
echo ' ' . esc_html__( 'Give awards', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'After scoring, the judges pick the winner of each award in each category and grade, and you enter their picks on the Awards page. Results can\'t be published until every award is given.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo $data['award_list_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

echo '<h3>' . esc_html__( 'Slideshow', 'photo-competition-manager' ) . '</h3>';

echo '<p>';
echo '<label>' . esc_html__( 'Progress Meter Style', 'photo-competition-manager' ) . '</label>';
echo '</p>';

$meter_types = array(
	'bar'    => __( 'Bar', 'photo-competition-manager' ),
	'line'   => __( 'Thin Line', 'photo-competition-manager' ),
	'dots'   => __( 'Dots', 'photo-competition-manager' ),
	'radial' => __( 'Radial', 'photo-competition-manager' ),
);

echo '<div class="progress-meter-selector" style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">';

foreach ( $meter_types as $meter_type_slug => $label ) {
	$is_active = ( $meter_type_slug === $data['progress_meter_type'] ) ? ' active' : '';
	echo '<label class="progress-meter-card' . esc_attr( $is_active ) . '" style="cursor: pointer; border: 2px solid ' . ( $is_active ? '#0073aa' : '#ddd' ) . '; border-radius: 8px; padding: 12px; text-align: center; background: #1a1a1a; min-width: 140px; transition: border-color 0.2s;">';
	echo '<input type="radio" name="progress_meter_type" value="' . esc_attr( $meter_type_slug ) . '"' . checked( $data['progress_meter_type'], $meter_type_slug, false ) . ' style="display: none;" />';
	echo '<div class="meter-preview" data-meter-type="' . esc_attr( $meter_type_slug ) . '" style="height: 50px; position: relative; margin-bottom: 8px; overflow: hidden; border-radius: 4px;"></div>';
	echo '<span style="color: #666; font-size: 13px; font-weight: 600;">' . esc_html( $label ) . '</span>';
	echo '</label>';
}

echo '</div>';
echo '<span class="description">' . esc_html__( 'Choose the progress indicator style shown during the slideshow.', 'photo-competition-manager' ) . '</span>';

echo '<h3>' . esc_html__( 'URLs', 'photo-competition-manager' ) . '</h3>';

echo '<p>';
echo '<label for="upload_page_url">' . esc_html__( 'Upload Page URL', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="url" id="upload_page_url" name="upload_page_url" value="' . esc_attr( $data['urls']['upload_page'] ) . '" class="regular-text" placeholder="https://example.com/upload" />';
echo '<br /><span class="description">' . esc_html__( 'The page where members can upload their images. This URL will be included in email notifications with the member\'s upload token.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="voting_page_url">' . esc_html__( 'Voting Page URL', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="url" id="voting_page_url" name="voting_page_url" value="' . esc_attr( $data['urls']['voting_page'] ) . '" class="regular-text" placeholder="https://example.com/vote" />';
echo '<br /><span class="description">' . esc_html__( 'The page where members can vote on images. This URL will be included in voting notification emails.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

if ( ! empty( $data['share_hash'] ) ) {
	echo '<p>';
	echo '<label>' . esc_html__( 'Results Share Hash', 'photo-competition-manager' ) . '</label><br />';
	echo '<code>' . esc_html( $data['share_hash'] ) . '</code>';

	if ( '' !== $data['share_url'] ) {
		echo '<br /><span class="description">' . esc_html__( 'Share link:', 'photo-competition-manager' ) . ' <a href="' . esc_url( $data['share_url'] ) . '" target="_blank">' . esc_html( $data['share_url'] ) . '</a></span>';
	}
	echo '</p>';
}

submit_button( __( 'Save Settings', 'photo-competition-manager' ) );

echo '</form>';
