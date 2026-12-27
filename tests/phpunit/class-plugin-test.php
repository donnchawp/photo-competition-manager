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
	 * first request after an update. So loading the plugin mustn't upgrade, but
	 * must leave the upgrade to run first thing at init.
	 *
	 * @return void
	 */
	public function test_loading_the_plugin_leaves_the_upgrade_for_init(): void {
		update_option( Activator::DB_VERSION_OPTION, Activator::DB_VERSION - 1 );
		// The plugin the test suite loaded has hooked it already.
		remove_action( 'init', array( Activator::class, 'maybe_upgrade' ), 0 );

		( new Plugin() )->register();
		do_action( 'plugins_loaded' );

		$this->assertSame( Activator::DB_VERSION - 1, (int) get_option( Activator::DB_VERSION_OPTION ) );
		$this->assertSame( 0, has_action( 'init', array( Activator::class, 'maybe_upgrade' ) ) );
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

	/**
	 * A site's own mail settings survive the plugin. It used to turn off login and
	 * TLS for every email on a site with WP_DEBUG on and SMTP_HOST defined, so the
	 * mail server refused them (#459).
	 *
	 * @return void
	 */
	public function test_a_sites_own_mail_settings_are_left_alone(): void {
		$command = array( PHP_BINARY, __DIR__ . '/fixtures/site-mail-settings.php', ABSPATH );
		exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $output );

		$this->assertSame(
			'{"host":"smtp.example.com","port":587,"login":true,"secure":"tls","from":"wordpress@example.com"}',
			implode( "\n", $output )
		);
	}
}
