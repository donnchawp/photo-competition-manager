<?php
/**
 * Tests for Unsubscribe_Page: the link in announcement emails that stops them.
 *
 * @package PhotoCompetitionManager\Tests\Frontend
 */

namespace PhotoCompetitionManager\Tests\Frontend;

use PhotoCompetitionManager\Frontend\Unsubscribe_Page;
use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_UnitTestCase;

/**
 * Only a POST stops announcements, and only for the member whose link it is.
 */
class Unsubscribe_Page_Test extends WP_UnitTestCase {

	/**
	 * Two members.
	 *
	 * @var array<string, object>
	 */
	private $members = array();

	/**
	 * Create the members and clear the request.
	 */
	public function setUp(): void {
		parent::setUp();

		foreach ( array( 'Ann', 'Bob' ) as $name ) {
			$id                     = Member_Fixtures::insert_with_grade( $name, strtolower( $name ) . '@example.com', 'beginner' );
			$this->members[ $name ] = ( new Members_Repository() )->find( $id );
		}
		$_POST = array();
	}

	/**
	 * Clear the request.
	 */
	public function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Follow a member's link.
	 *
	 * @param string                $name Whose link.
	 * @param array<string, string> $post Posted fields; none to only open it.
	 * @return string The page.
	 */
	private function follow( string $name, array $post = array() ): string {
		parse_str( (string) wp_parse_url( ( new Unsubscribe_Link() )->url( $this->members[ $name ] ), PHP_URL_QUERY ), $args );
		$_POST = $post;

		return ( new Unsubscribe_Page() )->respond( $args[ Unsubscribe_Link::QUERY_ARG ] );
	}

	/**
	 * The fields the page's form posts when its button is pressed.
	 *
	 * @param string $html Page.
	 * @return array<string, string>
	 */
	private function form_fields( string $html ): array {
		$document = new \DOMDocument();
		@$document->loadHTML( $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- HTML5 elements.
		$fields = array();
		foreach ( ( new \DOMXPath( $document ) )->query( '//form[@method="post"]//*[@name]' ) as $field ) {
			$fields[ $field->getAttribute( 'name' ) ] = $field->getAttribute( 'value' );
		}

		return $fields;
	}

	/**
	 * Whether a member may be sent announcements now.
	 *
	 * @param string $name Member.
	 * @return bool
	 */
	private function may_send( string $name ): bool {
		return ( new Announcements() )->may_send( $this->members[ $name ] );
	}

	public function test_opening_the_link_changes_nothing_and_pressing_its_button_stops_announcements_for_that_member_only(): void {
		$page = $this->follow( 'Ann' );
		$this->assertTrue( $this->may_send( 'Ann' ), 'mail scanners open links' );

		$done = $this->follow( 'Ann', $this->form_fields( $page ) );

		$this->assertFalse( $this->may_send( 'Ann' ) );
		$this->assertTrue( $this->may_send( 'Bob' ) );
		$this->assertStringNotContainsString( '<form', $done, 'nothing left to press' );
	}

	public function test_the_page_is_styled_with_the_public_stylesheet(): void {
		$GLOBALS['wp_styles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As on a request where nothing else loaded it.

		$this->assertMatchesRegularExpression( '#<link[^>]+assets/css/frontend\.css#', $this->follow( 'Ann' ) );
	}

	public function test_a_mail_apps_one_click_post_stops_announcements_without_the_button(): void {
		$this->follow( 'Ann', array( 'List-Unsubscribe' => 'One-Click' ) );

		$this->assertFalse( $this->may_send( 'Ann' ) );
	}

	public function test_a_tampered_link_changes_nothing_and_says_it_isnt_valid(): void {
		$bobs_signature = explode( '.', ( new Unsubscribe_Link() )->url( $this->members['Bob'] ) );
		$_POST          = array( 'List-Unsubscribe' => 'One-Click' );

		$page = ( new Unsubscribe_Page() )->respond( $this->members['Ann']->id . '.' . end( $bobs_signature ) );

		$this->assertTrue( $this->may_send( 'Ann' ) );
		$this->assertTrue( $this->may_send( 'Bob' ) );
		$this->assertStringContainsString( "This link isn't valid", html_entity_decode( $page, ENT_QUOTES ) );
	}

	public function test_a_button_pressed_after_its_form_expired_asks_for_another_press(): void {
		$page = $this->follow( 'Ann', array( 'photo_comp_unsubscribe_nonce' => 'stale' ) );

		$this->assertTrue( $this->may_send( 'Ann' ) );
		$this->assertStringContainsString( 'press the button again', $page );

		$this->follow( 'Ann', $this->form_fields( $page ) );
		$this->assertFalse( $this->may_send( 'Ann' ) );
	}

	public function test_when_stopping_cant_be_saved_the_page_says_so_and_offers_the_button_again(): void {
		add_filter( 'update_photocomp_member_metadata', '__return_false' );

		$page = $this->follow( 'Ann', array( 'List-Unsubscribe' => 'One-Click' ) );

		$this->assertStringContainsString( 'Please try again', $page );
		$this->assertNotEmpty( $this->form_fields( $page ) );
	}

	public function test_the_link_in_an_email_reaches_the_page(): void {
		$this->go_to( ( new Unsubscribe_Link() )->url( $this->members['Ann'] ) );
		$_POST = array( 'List-Unsubscribe' => 'One-Click' );
		$stop  = static function (): void {
			throw new \RuntimeException( 'stopped' );
		};
		// Serving the page ends the request, so stop once it has saved and starts to render. If it isn't served, stop before WordPress redirects.
		add_filter( 'pre_option_blogname', $stop );
		add_action( 'template_redirect', $stop, 1 );
		// PHPUnit's own output has already sent the headers.
		set_error_handler( '__return_true', E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_set_error_handler

		try {
			do_action( 'template_redirect' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'stopped', $e->getMessage() );
		} finally {
			restore_error_handler();
		}

		$this->assertFalse( $this->may_send( 'Ann' ) );
	}
}
