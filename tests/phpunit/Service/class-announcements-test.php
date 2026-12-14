<?php
/**
 * Tests for Announcements: who may be sent news of future competitions.
 *
 * @package PhotoCompetitionManager\Tests\Service
 */

namespace PhotoCompetitionManager\Tests\Service;

use PhotoCompetitionManager\Repository\Members_Repository;
use PhotoCompetitionManager\Service\Announcements;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_UnitTestCase;

/**
 * Active members get announcements until they stop them.
 */
class Announcements_Test extends WP_UnitTestCase {

	public function test_active_members_get_announcements_unless_they_stopped_them_and_deactivated_members_never_do(): void {
		$members       = new Members_Repository();
		$announcements = new Announcements();
		$active        = $members->find( Member_Fixtures::insert_with_grade( 'Ann', 'ann@example.com', 'beginner' ) );
		$inactive      = $members->find( Member_Fixtures::insert_with_grade( 'Bob', 'bob@example.com', 'beginner', false ) );

		$this->assertTrue( $announcements->may_send( $active ) );
		$this->assertFalse( $announcements->may_send( $inactive ), 'deactivated' );

		$this->assertTrue( $announcements->set( $active, false ) );
		$this->assertFalse( $announcements->may_send( $active ), 'stopped' );
		$this->assertTrue( $announcements->set( $active, false ), 'stopping twice is fine' );

		$this->assertTrue( $announcements->set( $active, true ) );
		$this->assertTrue( $announcements->may_send( $active ), 'started again' );
	}
}
