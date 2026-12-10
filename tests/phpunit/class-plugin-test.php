<?php
/**
 * Basic plugin bootstrap test.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

use PhotoCompetitionManager\Install\Activator;
use PhotoCompetitionManager\Plugin;
use PhotoCompetitionManager\Repository\Logs_Repository;
use PhotoCompetitionManager\Service\Log_Retention;
use WP_UnitTestCase;

/**
 * Plugin bootstrap tests.
 */
class Plugin_Test extends WP_UnitTestCase {

	/**
	 * Upgrades wait for init: they read settings whose defaults are translated, and
	 * translating while plugins load logs a just-in-time textdomain notice on the
	 * first request after an update. So loading the plugin mustn't upgrade.
	 *
	 * @return void
	 */
	public function test_loading_the_plugin_leaves_the_upgrade_for_later(): void {
		update_option( Activator::DB_VERSION_OPTION, Activator::DB_VERSION - 1 );

		( new Plugin() )->register();
		do_action( 'plugins_loaded' );

		$this->assertSame( Activator::DB_VERSION - 1, (int) get_option( Activator::DB_VERSION_OPTION ) );
	}

	/**
	 * Bootstrapping schedules the daily log trim, and the event trims old rows.
	 *
	 * @return void
	 */
	public function test_bootstrap_schedules_the_daily_log_trim(): void {
		wp_unschedule_hook( Log_Retention::HOOK );
		update_option( Log_Retention::OPTION, 1 );
		$logs = new Logs_Repository();
		$logs->create(
			array(
				'event_type'     => 'email_sent',
				'event_category' => 'email',
				'created_at'     => '2015-01-01 00:00:00',
			)
		);

		$plugin = new Plugin();
		$plugin->register();
		$plugin->bootstrap();

		$this->assertSame( 'daily', wp_get_schedule( Log_Retention::HOOK ) );

		do_action( Log_Retention::HOOK );

		$this->assertSame( 0, $logs->count( array( 'date_to' => '2015-01-01 00:00:00' ) ) );
	}
}
