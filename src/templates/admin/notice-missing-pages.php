<?php
/**
 * "Missing pages" notice partial, shown on every plugin admin page.
 *
 * @package PhotoCompetitionManager
 *
 * @var array $data {
 *     @type string[] $missing Labels of the missing pages (e.g. 'Upload', 'Voting').
 * }
 */

defined( 'ABSPATH' ) || exit;

echo '<div class="notice notice-warning photo-comp-missing-pages">';
echo '<p>';
printf(
	/* translators: %s: comma-separated list of missing pages */
	esc_html__( 'Missing pages: %s. Members need these pages to upload, vote and see the results.', 'photo-competition-manager' ),
	'<strong>' . esc_html( implode( ', ', $data['missing'] ) ) . '</strong>'
);
echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . \PhotoCompetitionManager\Admin\Setup_Wizard_Controller::PAGE ) ) . '">' . esc_html__( 'Run Setup Wizard', 'photo-competition-manager' ) . '</a>';
echo ' | <a href="' . esc_url( admin_url( 'admin.php?page=photo-competition-manager-settings' ) ) . '">' . esc_html__( 'Configure in Settings', 'photo-competition-manager' ) . '</a>';
echo '</p>';
echo '</div>';
