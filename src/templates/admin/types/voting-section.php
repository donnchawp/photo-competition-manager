<?php
/**
 * Voting configuration section partial for the competition type form.
 *
 * Reads $data['auth_mode'] (string: 'password'|'token'|'judges'),
 * $data['password'] (string), $data['click_to_zoom'] (bool),
 * $data['several'] (bool: several categories take votes at once),
 * $data['live_judging_html'] (string: pre-rendered admin/shared/live-judging-field.php markup),
 * $data['critiques_html'] (string: pre-rendered admin/shared/written-critiques-field.php markup),
 * $data['give_awards'] (bool: whether the judges give awards),
 * $data['award_list_html'] (string: pre-rendered admin/shared/award-list.php markup), and
 * $data['score_matrix_str'] (string, comma-separated scores).
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

echo '<h2>' . esc_html__( 'Voting Configuration', 'photo-competition-manager' ) . '</h2>';

echo '<p>';
echo '<label for="voting_auth_mode">' . esc_html__( 'Who scores', 'photo-competition-manager' ) . '</label><br />';
echo '<select id="voting_auth_mode" name="voting_auth_mode">';
echo '<option value="password"' . selected( $data['auth_mode'], 'password', false ) . '>' . esc_html__( 'Members, with the voting password', 'photo-competition-manager' ) . '</option>';
echo '<option value="token"' . selected( $data['auth_mode'], 'token', false ) . '>' . esc_html__( 'Members, with emailed links', 'photo-competition-manager' ) . '</option>';
echo '<option value="judges"' . selected( $data['auth_mode'], 'judges', false ) . '>' . esc_html__( 'Judges', 'photo-competition-manager' ) . '</option>';
echo '</select><br />';
echo '<span class="description">' . esc_html__( 'Choose who scores. Members can vote with a shared voting password or with links emailed to them. Judges are people outside the club who each get their own link.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="voting_several_categories">';
echo '<input type="checkbox" id="voting_several_categories" name="voting_several_categories" value="1"' . checked( $data['several'], true, false ) . ' />';
echo ' ' . esc_html__( 'Let several categories take votes at once', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'Off, voting opens in one category at a time. On, voting opens in every category at once, and members are sent one email covering them all. New competitions of this type start with this choice.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo $data['live_judging_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
echo $data['critiques_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

echo '<p>';
echo '<label for="voting_password">' . esc_html__( 'Voting password', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="text" id="voting_password" name="voting_password" value="' . esc_attr( $data['password'] ) . '" class="regular-text" />';
echo '<span class="description">' . esc_html__( 'Members voting with the password need it. With emailed links, members need it too, as a check that they are in the room where it is shown. Leave blank for no password. Judges never need it. Passwords are case insensitive.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="click_image_to_zoom">';
echo '<input type="checkbox" id="click_image_to_zoom" name="click_image_to_zoom" value="1"' . checked( $data['click_to_zoom'], true, false ) . ' />';
echo ' ' . esc_html__( 'Click image to zoom on voting form', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'When enabled, images in the voting form can be clicked to open full-size in a new tab. When disabled, images are not clickable to prevent accidental navigation. Recommended: off for touch devices.', 'photo-competition-manager' ) . ' ' . esc_html__( 'Judges, and members when several categories take votes at once, can always open images full screen on the voting page, whatever this is set to.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="score_matrix">' . esc_html__( 'Score Matrix (comma-separated)', 'photo-competition-manager' ) . '</label><br />';
echo '<input type="text" id="score_matrix" name="score_matrix" value="' . esc_attr( $data['score_matrix_str'] ) . '" class="regular-text" />';
echo '<span class="description">' . esc_html__( 'E.g., 9, 8, 7, 6, 5', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo '<p>';
echo '<label for="give_awards">';
echo '<input type="checkbox" id="give_awards" name="give_awards" value="1"' . checked( $data['give_awards'], true, false ) . ' />';
echo ' ' . esc_html__( 'Give awards', 'photo-competition-manager' );
echo '</label><br />';
echo '<span class="description">' . esc_html__( 'After scoring, the judges pick the winner of each award in each category and grade, and you enter their picks on the Awards page. Results can\'t be published until every award is given. New competitions of this type start with this choice and these awards.', 'photo-competition-manager' ) . '</span>';
echo '</p>';

echo $data['award_list_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
