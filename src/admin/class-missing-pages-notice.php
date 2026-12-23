<?php
/**
 * The warning that a page members need is missing.
 *
 * @package PhotoCompetitionManager\Admin
 */

namespace PhotoCompetitionManager\Admin;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Admin\Traits\Current_Plugin_Page;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;

use function PhotoCompetitionManager\Support\render_template;

/**
 * Warn on every plugin page when the Upload, Voting or Results page can't be
 * found, and point to the Setup Wizard that creates them.
 *
 * @since 0.8.0
 */
class Missing_Pages_Notice {

	use Current_Plugin_Page;

	/**
	 * Competitions repository.
	 *
	 * @var Competitions_Repository
	 */
	private $competitions;

	/**
	 * Constructor.
	 *
	 * @param Competitions_Repository $competitions Competitions repository.
	 */
	public function __construct( Competitions_Repository $competitions ) {
		$this->competitions = $competitions;
	}

	/**
	 * Attach hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	/**
	 * Print the warning on the plugin's pages, other than the Setup Wizard.
	 *
	 * @return void
	 */
	public function render_notice(): void {
		$page = self::page();

		if ( ! self::is_plugin_page( $page ) || Setup_Wizard_Controller::PAGE === $page ) {
			return;
		}

		if ( ! current_user_can( 'manage_photo_competitions' ) ) {
			return;
		}

		// The competition the public pages show, whose own pages come first.
		$competition = $this->competitions->find_current_active();
		$needed      = array(
			'upload_page'  => __( 'Upload', 'photo-competition-manager' ),
			'voting_page'  => __( 'Voting', 'photo-competition-manager' ),
			'results_page' => __( 'Results', 'photo-competition-manager' ),
		);

		$missing = array();
		foreach ( $needed as $setting => $label ) {
			if ( '' === Competition_Settings::page_url( $setting, $competition ) ) {
				$missing[] = $label;
			}
		}

		if ( ! $missing ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.
		echo render_template( 'admin/notice-missing-pages.php', array( 'missing' => $missing ) );
	}
}
