<?php
/**
 * Tests for member meta.
 *
 * @package PhotoCompetitionManager\Tests\Repository
 */

namespace PhotoCompetitionManager\Tests\Repository;

use PhotoCompetitionManager\Repository\Member_Meta;
use PhotoCompetitionManager\Tests\Member_Fixtures;
use WP_UnitTestCase;

/**
 * Per-member settings are kept with WordPress's metadata API.
 *
 * @covers \PhotoCompetitionManager\Repository\Member_Meta
 */
class Member_Meta_Test extends WP_UnitTestCase {

	public function test_the_accessor_reads_and_writes_the_same_meta_as_wordpress(): void {
		$meta      = new Member_Meta();
		$member_id = Member_Fixtures::insert_with_grade( 'Jane Doe', 'jane@example.com', 'beginner' );

		$meta->update( $member_id, 'colour', 'blue' );
		update_metadata( 'photocomp_member', $member_id, 'size', 'large' );

		$this->assertSame( 'blue', get_metadata( 'photocomp_member', $member_id, 'colour', true ) );
		$this->assertSame( 'large', $meta->get( $member_id, 'size' ) );
	}

	public function test_a_value_with_a_backslash_is_kept_as_given(): void {
		$meta      = new Member_Meta();
		$member_id = Member_Fixtures::insert_with_grade( 'Jane Doe', 'jane@example.com', 'beginner' );

		$meta->update( $member_id, 'note', 'a\\b' );

		$this->assertSame( 'a\\b', $meta->get( $member_id, 'note' ) );
	}

	/**
	 * Every site on a network has its own members, so a request that switches
	 * site must use that site's meta, and its own again afterwards.
	 */
	public function test_switching_site_switches_the_meta_table(): void {
		global $wpdb;

		$prefix       = $wpdb->prefix;
		$wpdb->prefix = $prefix . '7_';
		do_action( 'switch_blog', 7, 1, 'switch' );
		$switched     = _get_meta_table( Member_Meta::TYPE );
		$wpdb->prefix = $prefix;
		do_action( 'switch_blog', 1, 7, 'restore' );

		$this->assertSame( $prefix . '7_photocomp_membermeta', $switched );
		$this->assertSame( $prefix . 'photocomp_membermeta', _get_meta_table( Member_Meta::TYPE ) );
	}
}
