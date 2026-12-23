<?php
/**
 * Tests for the warning, on every plugin page, that a page members need is
 * missing.
 *
 * Whether a page is found is Competition_Settings::page_url()'s rule, tested
 * there; these cover which pages are warned about and where the warning shows.
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Admin_Screen;
use PhotoCompetitionManager\Admin\Voting_Controller;
use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Images_Repository;
use PhotoCompetitionManager\Support\Competition_Settings;
use PhotoCompetitionManager\Tests\Type_Fixtures;

/**
 * @covers \PhotoCompetitionManager\Admin\Missing_Pages_Notice
 */
class Missing_Pages_Notice_Test extends Admin_Controller_Test_Case {

	/**
	 * Save the club's page settings.
	 *
	 * @param array<string, string> $urls Page URLs, keyed by setting.
	 * @return void
	 */
	private function set_club_pages( array $urls ): void {
		update_option( 'photo_comp_default_settings', Competition_Settings::encode( array( 'urls' => $urls ) ) );
	}

	/**
	 * The club's three needed pages, less some.
	 *
	 * @param string ...$without Settings to leave out.
	 * @return array<string, string>
	 */
	private function needed_pages( string ...$without ): array {
		$urls = array(
			'upload_page'  => 'https://example.com/upload',
			'voting_page'  => 'https://example.com/vote',
			'results_page' => 'https://example.com/results',
		);

		return array_diff_key( $urls, array_flip( $without ) );
	}

	/**
	 * The admin notices a page prints, as the shared admin screen hooks them.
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
	 * The missing-pages warning in some notices, as text, or '' when there's none.
	 *
	 * @param string $html Notices.
	 * @return string
	 */
	private function warning_text( string $html ): string {
		if ( ! preg_match( '#<div class="[^"]*photo-comp-missing-pages[^"]*".*?</div>#s', $html, $match ) ) {
			return '';
		}

		return trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $match[0] ), ENT_QUOTES ) ) );
	}

	public function test_another_plugin_page_names_a_missing_upload_page_and_links_to_the_setup_wizard(): void {
		$this->set_club_pages( $this->needed_pages( 'upload_page' ) );

		$html    = $this->notices_on( 'photo-competition-manager-members' );
		$warning = $this->warning_text( $html );

		$this->assertStringContainsString( 'Missing pages: Upload.', $warning );
		$this->assertStringNotContainsString( 'Voting', $warning );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-missing-pages")]//a[contains(@href, "page=photo-competition-manager-setup")]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-missing-pages")]//a[contains(@href, "page=photo-competition-manager-settings")]' ) );
	}

	public function test_with_upload_voting_and_results_found_the_optional_pages_are_not_warned_about(): void {
		$this->set_club_pages( $this->needed_pages() );

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	public function test_a_page_with_the_shortcode_counts_as_found(): void {
		$this->set_club_pages( $this->needed_pages( 'results_page' ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[competition_results]',
			)
		);

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	public function test_the_open_competitions_own_page_counts_as_found(): void {
		$this->set_club_pages( $this->needed_pages( 'voting_page' ) );
		( new Competitions_Repository() )->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Open',
				'slug'     => 'spring-open',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
					'urls'       => array( 'voting_page' => 'https://example.com/spring-vote' ),
				),
			)
		);

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	/**
	 * An address on this site with no published page behind it.
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private function dead_address( string $slug ): string {
		return home_url( "/$slug/" );
	}

	/**
	 * Create an open competition with page addresses of its own.
	 *
	 * @param array<string, string> $urls Page URLs, keyed by setting.
	 * @return int Competition ID.
	 */
	private function open_competition_with_pages( array $urls ): int {
		return (int) ( new Competitions_Repository() )->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Open',
				'slug'     => 'spring-open',
				'settings' => array( 'urls' => $urls ),
			)
		);
	}

	public function test_an_unpublished_page_saved_in_settings_is_named_and_points_there(): void {
		$this->set_club_pages( array( 'upload_page' => $this->dead_address( 'upload' ) ) + $this->needed_pages() );

		$html    = $this->notices_on( 'photo-competition-manager-members' );
		$warning = $this->warning_text( $html );

		$this->assertStringContainsString( 'Missing pages: Upload. The page saved in Settings isn\'t published.', $warning );
		$this->assertStringNotContainsString( 'Setup Wizard', $warning );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-missing-pages")]//a[contains(@href, "page=photo-competition-manager-settings")]' ) );
	}

	public function test_an_unpublished_page_saved_on_the_open_competition_points_to_its_settings_tab(): void {
		$this->set_club_pages( $this->needed_pages() );
		$id = $this->open_competition_with_pages( array( 'voting_page' => $this->dead_address( 'vote' ) ) );

		$html = $this->notices_on( 'photo-competition-manager' );

		$this->assertStringContainsString( 'Missing pages: Voting. The page saved in the competition "Spring Open" isn\'t published.', $this->warning_text( $html ) );
		$this->assertSame( 1, $this->count_matching( $html, '//div[contains(@class, "photo-comp-missing-pages")]//a[contains(@href, "action=edit") and contains(@href, "competition=' . $id . '") and contains(@href, "tab=settings")]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//div[contains(@class, "photo-comp-missing-pages")]//a[contains(@href, "page=photo-competition-manager-settings")]' ) );
	}

	/**
	 * The next competition would copy the club's address.
	 */
	public function test_an_unpublished_page_in_settings_is_warned_about_though_the_open_competitions_own_works(): void {
		$this->set_club_pages( array( 'upload_page' => $this->dead_address( 'upload' ) ) + $this->needed_pages() );
		$this->open_competition_with_pages( array( 'upload_page' => 'https://example.com/spring-upload' ) );

		$warning = $this->warning_text( $this->notices_on( 'photo-competition-manager' ) );

		$this->assertStringContainsString( 'Missing pages: Upload. The page saved in Settings', $warning );
		$this->assertStringNotContainsString( 'Spring Open', $warning );
	}

	public function test_the_setup_wizard_page_shows_no_warning(): void {
		$this->set_club_pages( array() );

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'photo-competition-manager-setup' ) ) );
	}

	public function test_pages_outside_the_plugin_show_no_warning(): void {
		$this->set_club_pages( array() );

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'some-other-plugin' ) ) );
	}

	public function test_an_admin_without_the_competitions_permission_sees_no_warning(): void {
		$this->set_club_pages( array() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( '', $this->warning_text( $this->notices_on( 'photo-competition-manager' ) ) );
	}

	public function test_voting_controls_shows_the_warning_once(): void {
		$this->set_club_pages( array() );
		( new Competitions_Repository() )->create(
			array(
				'type_id'  => Type_Fixtures::id(),
				'title'    => 'Spring Open',
				'slug'     => 'spring-open',
				'settings' => array(
					'categories' => array(
						array(
							'slug'  => 'colour',
							'label' => 'Colour',
						),
					),
				),
			)
		);

		$html = $this->notices_on( 'photo-competition-manager-voting' );
		ob_start();
		( new Voting_Controller( new Competitions_Repository(), new Images_Repository() ) )->render();
		$html .= (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'Missing pages:' ) );
		$this->assertStringContainsString( 'Missing pages: Upload, Voting, Results.', $this->warning_text( $html ) );
	}
}
