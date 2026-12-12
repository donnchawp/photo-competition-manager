<?php
/**
 * Tests for Judges_Controller::render().
 *
 * @package PhotoCompetitionManager\Tests\Admin
 */

namespace PhotoCompetitionManager\Tests\Admin;

require_once __DIR__ . '/class-admin-controller-test-case.php';

use PhotoCompetitionManager\Admin\Judges_Controller;
use PhotoCompetitionManager\Repository\Judges_Repository;

/**
 * @covers \PhotoCompetitionManager\Admin\Judges_Controller
 */
class Judges_Controller_Render_Test extends Admin_Controller_Test_Case {

	/** @var Judges_Repository */
	private $judges;

	/** @var Judges_Controller */
	private $controller;

	public function set_up(): void {
		parent::set_up();
		$this->judges     = new Judges_Repository();
		$this->controller = new Judges_Controller( $this->judges );
	}

	/**
	 * Render the screen with per-run values normalized.
	 *
	 * @param int[] $judge_ids Judge IDs to normalize (auto-increment survives rollback).
	 */
	private function render_normalized( array $judge_ids = array() ): string {
		ob_start();
		$this->controller->render();
		$html = (string) ob_get_clean();

		$html = preg_replace( '/_wpnonce=[a-f0-9]{10}/', '_wpnonce=NONCE', $html );
		$html = preg_replace( '/(name="photo_competition_judge_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );
		$html = preg_replace( '/(id="photo_competition_judge_nonce" name="photo_competition_judge_nonce" value=")[a-f0-9]{10}(")/', '$1NONCE$2', $html );
		$html = preg_replace( '/(name="_wp_http_referer" value=")[^"]*(")/', '$1REFERER$2', $html );

		foreach ( $judge_ids as $id ) {
			$pattern = preg_quote( (string) $id, '/' );
			$html    = preg_replace( '/judge=' . $pattern . '(?!\d)/', 'judge=ID', $html );
			$html    = preg_replace( '/name="judge_id" value="' . $pattern . '"/', 'name="judge_id" value="ID"', $html );
		}

		return (string) preg_replace( '/&#0*38;/', '&amp;', $html );
	}

	public function test_with_no_judges_it_offers_the_add_form_and_no_table(): void {
		$html = $this->render_normalized();

		$this->assertSame( 0, $this->count_matching( $html, '//table' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_action"][@value="create_judge"]]' ) );
	}

	public function test_the_list_shows_each_judge_with_links_to_edit_and_delete_them(): void {
		$rows = array(
			'ann@example.com' => array( 'Ann Judge', $this->judges->create( 'Ann Judge', 'ann@example.com' ) ),
			'bob@example.com' => array( 'Bob Judge', $this->judges->create( 'Bob <b>Judge</b>', 'bob@example.com' ) ),
		);

		$html = $this->render_normalized();

		$this->assertSame( 2, $this->count_matching( $html, '//tbody/tr' ) );
		foreach ( $rows as $email => list( $name, $id ) ) {
			$row = '//tbody/tr[td[1]="' . $name . '"][td[2]="' . $email . '"]';
			foreach ( array( 'edit', 'delete' ) as $action ) {
				$href = admin_url( 'admin.php?page=photo-competition-manager-judges&judge_action=' . $action . '&judge=' . $id );
				$this->assertSame( 1, $this->count_matching( $html, $row . '//a[@href="' . $href . '"]' ), "{$name} {$action}" );
			}
		}
		// A name is shown as text, never as markup.
		$this->assertSame( 0, $this->count_matching( $html, '//td//b' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_judge_nonce"]]//input[@name="photo_competition_action"][@value="create_judge"]' ) );
	}

	public function test_editing_a_judge_fills_the_form_with_theirs(): void {
		$id = $this->judges->create( 'Ann Judge', 'ann@example.com' );
		$this->set_query(
			array(
				'judge_action' => 'edit',
				'judge'        => $id,
			)
		);

		$html = $this->render_normalized( array( $id ) );

		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="photo_competition_action"][@value="update_judge"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="judge_id"][@value="ID"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="judge_name"][@value="Ann Judge"]' ) );
		$this->assertSame( 1, $this->count_matching( $html, '//input[@name="judge_email"][@value="ann@example.com"]' ) );
	}

	public function test_editing_an_unknown_judge_shows_no_form(): void {
		$this->set_query(
			array(
				'judge_action' => 'edit',
				'judge'        => 999999,
			)
		);

		$html = $this->render_normalized();

		$this->assertSame( 1, $this->count_matching( $html, '//a[@href="' . admin_url( 'admin.php?page=photo-competition-manager-judges' ) . '"]' ) );
		$this->assertSame( 0, $this->count_matching( $html, '//form' ) );
	}

	public function test_deleting_a_judge_asks_first_and_names_them(): void {
		$id = $this->judges->create( 'Ann Judge', 'ann@example.com' );
		$this->set_query(
			array(
				'judge_action' => 'delete',
				'judge'        => $id,
			)
		);

		$html = $this->render_normalized( array( $id ) );

		$this->assertSame( 1, $this->count_matching( $html, '//form[.//input[@name="photo_competition_action"][@value="delete_judge"]][.//input[@name="judge_id"][@value="ID"]]' ) );
		// The question names the judge, so the admin deletes the right one.
		$this->assertStringContainsString( 'Ann Judge', $html );
		$this->assertStringContainsString( 'ann@example.com', $html );
	}
}
