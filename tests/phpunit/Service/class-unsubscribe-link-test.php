<?php
/**
 * Tests for Unsubscribe_Link: the link and headers an announcement carries.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Unsubscribe_Link;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_UnitTestCase;

/**
 * What the link does when it's opened is tested on Unsubscribe_Page.
 */
class Unsubscribe_Link_Test extends WP_UnitTestCase {

	public function test_an_email_sent_with_the_headers_offers_one_click_unsubscribe_through_the_members_link(): void {
		$ann  = ( new Members_Repository() )->find( Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ) );
		$link = new Unsubscribe_Link();
		reset_phpmailer_instance();
		// PHPMailer encodes long headers for PHP's mail(), the default here.
		add_action(
			'phpmailer_init',
			static function ( $mailer ) {
				$mailer->Mailer = 'smtp'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's name.
			}
		);

		wp_mail( 'ann@example.com', 'Subject', 'Body', $link->headers( $ann ) );

		$sent = tests_retrieve_phpmailer_instance()->get_sent()->header;
		$this->assertStringContainsString( 'List-Unsubscribe: <' . $link->url( $ann ) . '>', $sent );
		$this->assertStringContainsString( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $sent );
	}
}
