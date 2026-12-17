<?php
/**
 * Tests for the competition progress guide: the line on every plugin page,
 * and the Hide choice.
 *
 * Which step is current is Competition_Progress's rule, tested there; these
 * cover only where the guide shows, what it links to and who hid it.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Admin\Progress_Guide;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Service\Competition_Workflow;
use PhotoCompetitionManager\Tests\Type_Fixtures;

use function PhotoCompetitionManager\Support\utc_time;

/**
 * @covers \PhotoCompetitionManager\Admin\Progress_Guide
 */
class Progress_Guide_Test extends Admin_Controller_Test_Case {

	/** @var Competitions_Repository */
	private $competitions;

	public function set_up(): void {
		parent::set_up();
		$this->competitions = new Competitions_Repository();
	}

	/**
	 * Create a competition.
	 *
	 * @param string      $title     Title.
	 * @param string|null $open_date Open date, UTC; null for open already.
	 * @return int
	 */
	private function create_competition( string $title, ?string $open_date = null ): int {
		return (int) $this->competitions->create(
			array(
				'type_id'    => Type_Fixtures::id(),
				'title'      => $title,
				'slug'       => sanitize_title( $title ),
				'open_date'  => $open_date,
				'close_date' => null,
				'settings'   => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
							'quota' => 2,
						),
					),
				),
			)
		);
	}

	/**
	 * The admin notices a plugin page prints, as the shared admin screen hooks them.
	 *
	 * @param string $page The page's slug.
	 * @return string
	 */
	private function notices_on( string $page ): string {
		$this->set_query( array( 'page' => $page ) );
		remove_all_actions( 'admin_notices' );
		( new Admin_Screen() )->register();

		ob_start();
		do_action( 'admin_notices' );
		return (string) ob_get_clean();
	}

	/**
	 * The guide's line in some notices, as text, or '' when there's none.
	 *
	 * @param string $html Notices.
	 * @return string
	 */
	private function line_text( string $html ): string {
		if ( ! preg_match( '#<div class="[^"]*photo-comp-progress-line[^"]*".*?</div>#s', $html, $match ) ) {
			return '';
		}

		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[0] ) ) );
	}

	public function test_another_plugin_page_shows_the_current_step_and_links_to_the_page_that_does_it(): void {
		$id = $this->create_competition( 'Spring Open' );
		( new Competition_Workflow() )->record_upload_emails_sent( $id );

		$html = $this->notices_on( 'photo-competition-manager-members' );

		$this->assertStringContainsString( 'Spring Open, step 3 of 7: Close uploads', $this->line_text( $html ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-progress-line")]//a[contains(@href, "page=photo-competition-manager-voting")]' ) );
	}

	public function test_voting_controls_shows_the_row_of_steps_not_the_line(): void {
		$this->create_competition( 'Spring Open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-voting' ) ) );
	}

	public function test_pages_outside_the_plugin_show_no_line(): void {
		$this->create_competition( 'Spring Open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'some-other-plugin' ) ) );
	}

	public function test_with_two_competitions_open_the_line_is_not_shown(): void {
		$this->create_competition( 'Spring Open' );
		$this->insert_overlapping_competition( 'Autumn Open', 'autumn-open' );

		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	public function test_with_none_open_the_line_names_the_next_scheduled_competition(): void {
		$this->create_competition( 'Winter Open', utc_time( 3 * DAY_IN_SECONDS ) );

		$line = $this->line_text( $this->notices_on( 'photo-competition-manager' ) );

		$this->assertStringContainsString( 'Winter Open', $line );
		$this->assertStringContainsString( 'Uploads open', $line );
	}

	public function test_hiding_the_guide_is_kept_for_the_admin_who_hid_it(): void {
		$id    = $this->create_competition( 'Spring Open' );
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $other )->add_cap( 'manage_photo_competitions' );

		$this->set_query( array( 'show' => '0' ) );
		$this->set_query_nonce( Progress_Guide::ACTION );
		$this->capture_redirect(
			function () {
				( new Progress_Guide( $this->competitions ) )->handle_toggle();
			}
		);
		$this->reset_request();

		$guide = new Progress_Guide( $this->competitions );
		$this->assertSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ), 'Hidden: other pages show nothing.' );
		$folded = $guide->render_for_voting_controls( $this->competitions->find( $id ) );
		$this->assertSame( 0, $this->count_matching( $folded, '//ol[contains(@class, "photo-comp-progress-steps")]' ), 'Hidden: Voting Controls folds the row.' );
		$this->assertStringContainsString( 'Step 2 of 7: Upload emails', wp_strip_all_tags( $folded ) );

		wp_set_current_user( $other );
		$this->assertNotSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ), 'Another admin still sees the line.' );
		$this->assertSame( 1, $this->count_matching( $guide->render_for_voting_controls( $this->competitions->find( $id ) ), '//ol[contains(@class, "photo-comp-progress-steps")]' ) );
	}

	public function test_show_brings_the_guide_back(): void {
		$this->create_competition( 'Spring Open' );

		foreach ( array( '0', '1' ) as $show ) {
			$this->set_query( array( 'show' => $show ) );
			$this->set_query_nonce( Progress_Guide::ACTION );
			$this->capture_redirect(
				function () {
					( new Progress_Guide( $this->competitions ) )->handle_toggle();
				}
			);
			$this->reset_request();
		}

		$this->assertNotSame( '', $this->line_text( $this->notices_on( 'photo-competition-manager-members' ) ) );
	}
}
