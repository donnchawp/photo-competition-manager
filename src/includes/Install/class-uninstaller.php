<?php
/**
 * Remove the plugin's options, transients, cron events and tables on uninstall.
 *
 * @package PhotoCompetitionManager\Install
 */

namespace PhotoCompetitionManager\Install;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Plugin Uninstaller.
 *
 * Loaded directly by uninstall.php, as the plugin's autoloader isn't
 * running then, so it mustn't depend on other plugin classes.
 *
 * @since 0.3.0
 */
class Uninstaller {

	/**
	 * Delete the plugin's options, transients and cron events.
	 *
	 * @return void
	 */
	public static function delete_data(): void {
		// Every plugin option is prefixed, including one per bulk email job
		// and a lock left by any request that died mid-batch.
		self::delete_options_starting_with( 'photo_comp_' );

		// Transient names vary by competition and member.
		self::delete_options_starting_with( '_transient_photo_comp_' );
		self::delete_options_starting_with( '_transient_timeout_photo_comp_' );

		// The batch hooks were scheduled with a job ID argument, which
		// wp_clear_scheduled_hook() without args wouldn't match.
		wp_unschedule_hook( 'photo_comp_cleanup_email_jobs' );
		wp_unschedule_hook( 'photo_comp_trim_logs' );
		wp_unschedule_hook( 'photo_comp_registration_cleanup' );
		wp_unschedule_hook( 'photo_comp_send_email_batch' );
		wp_unschedule_hook( 'photo_comp_send_results_batch' );
		wp_unschedule_hook( 'photo_competition_daily_cron' );
		wp_unschedule_hook( 'photo_comp_send_upload_links_on_open' );
		wp_unschedule_hook( 'photo_comp_send_email_job' );

		// Each admin's choice to hide the progress guide.
		delete_metadata( 'user', 0, 'photo_comp_progress_guide_hidden', '', true );
	}

	/**
	 * Drop the plugin's tables.
	 *
	 * @since 0.7.0 Moved here from uninstall.php.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$tables = array(
			'photocomp_members',
			'photocomp_membermeta',
			'photocomp_competitions',
			'photocomp_images',
			'photocomp_votes',
			'photocomp_upload_tokens',
			'photocomp_voting_tokens',
			'photocomp_logs',
			'photocomp_recorded_results',
			'photocomp_judges',
			'photocomp_competition_judges',
			'photocomp_draft_scores',
			'photocomp_competition_types',
			'photocomp_member_types',
			'photocomp_entrants',
			'photocomp_registrations',
		);

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}
	}

	/**
	 * Delete the folder in uploads where versions before 0.7.0 built the
	 * originals ZIP. A cancelled download left its ZIP there.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function delete_old_export_zips(): void {
		$folder = wp_upload_dir()['basedir'] . '/photo-competition-manager-temp';
		if ( ! is_dir( $folder ) ) {
			return;
		}

		// Hidden files too, such as an .htaccess a security plugin added.
		foreach ( array_diff( (array) scandir( $folder ), array( '.', '..' ) ) as $file ) {
			wp_delete_file( $folder . '/' . $file );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $folder );
	}

	/**
	 * Delete every option whose name starts with a prefix.
	 *
	 * Goes through delete_option() rather than one DELETE query, so the
	 * options cache doesn't keep serving autoloaded values.
	 *
	 * @param string $prefix Option name prefix, matched literally.
	 * @return void
	 */
	private static function delete_options_starting_with( string $prefix ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$names = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT option_name FROM %i WHERE option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( $prefix ) . '%'
			)
		);

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}
}
