<?php
/**
 * "Missing pages" notice partial, shown on every plugin admin page.
 *
 * @package PhotoCompetitionManager
 *
 * @var array $data {
 *     @type string[] $missing           Labels of the pages that aren't set (e.g. 'Upload', 'Voting').
 *     @type string[] $in_competition    Labels of the unpublished pages saved on the open competition.
 *     @type string   $competition_title The open competition's title, when $in_competition isn't empty.
 *     @type string   $competition_url   Its Settings tab, when $in_competition isn't empty.
 *     @type string[] $in_settings       Labels of the unpublished pages saved in Settings.
 *     @type string   $settings_url      The plugin's Settings screen.
 * }
 */

defined( 'ABSPATH' ) || exit;

echo '<div class="notice notice-warning photo-comp-missing-pages">';

if ( $data['missing'] ) {
	echo '<p>';
	printf(
		/* translators: %s: comma-separated list of missing pages */
		esc_html__( 'Missing pages: %s. Members need these pages to upload, vote and see the results.', 'photo-competition-manager' ),
		'<strong>' . esc_html( implode( ', ', $data['missing'] ) ) . '</strong>'
	);
	echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . \PhotoCompetitionManager\Admin\Setup_Wizard_Controller::PAGE ) ) . '">' . esc_html__( 'Run Setup Wizard', 'photo-competition-manager' ) . '</a>';
	echo ' | <a href="' . esc_url( $data['settings_url'] ) . '">' . esc_html__( 'Configure in Settings', 'photo-competition-manager' ) . '</a>';
	echo '</p>';
}

if ( $data['in_competition'] ) {
	echo '<p>';
	printf(
		esc_html(
			/* translators: 1: comma-separated list of pages, 2: competition title */
			_n(
				'Missing pages: %1$s. The page saved in the competition "%2$s" isn\'t published, or its address has changed. Publish it again, or correct its address.',
				'Missing pages: %1$s. The pages saved in the competition "%2$s" aren\'t published, or their addresses have changed. Publish them again, or correct their addresses.',
				count( $data['in_competition'] ),
				'photo-competition-manager'
			)
		),
		'<strong>' . esc_html( implode( ', ', $data['in_competition'] ) ) . '</strong>',
		esc_html( $data['competition_title'] )
	);
	echo ' <a href="' . esc_url( $data['competition_url'] ) . '">' . esc_html__( 'Open the competition\'s Settings tab', 'photo-competition-manager' ) . '</a>';
	echo '</p>';
}

if ( $data['in_settings'] ) {
	echo '<p>';
	printf(
		esc_html(
			/* translators: %s: comma-separated list of pages */
			_n(
				'Missing pages: %s. The page saved in Settings isn\'t published, or its address has changed. Publish it again, or correct its address.',
				'Missing pages: %s. The pages saved in Settings aren\'t published, or their addresses have changed. Publish them again, or correct their addresses.',
				count( $data['in_settings'] ),
				'photo-competition-manager'
			)
		),
		'<strong>' . esc_html( implode( ', ', $data['in_settings'] ) ) . '</strong>'
	);
	echo ' <a href="' . esc_url( $data['settings_url'] ) . '">' . esc_html__( 'Open Settings', 'photo-competition-manager' ) . '</a>';
	echo '</p>';
}

echo '</div>';
