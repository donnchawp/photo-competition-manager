<?php
/**
 * Member meta.
 *
 * @package PhotoCompetitionManager\Repository
 */

namespace PhotoCompetitionManager\Repository;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Per-member settings that aren't part of who the member is, kept in their
 * own table through WordPress's metadata API, so callers don't spell the
 * meta type everywhere.
 *
 * @since 0.7.0
 */
class Member_Meta {

	/**
	 * Meta type: core reads it from `$wpdb->photocomp_membermeta`, keyed by `photocomp_member_id`.
	 */
	const TYPE = 'photocomp_member';

	/**
	 * Meta table name, without the site's prefix.
	 */
	const TABLE = 'photocomp_membermeta';

	/**
	 * Tell `$wpdb` where the meta table is, for the current site.
	 *
	 * Run when the plugin loads, and again whenever the site switches, since
	 * the table name carries the site's prefix.
	 *
	 * @return void
	 */
	public static function register_table(): void {
		global $wpdb;

		$wpdb->photocomp_membermeta = $wpdb->prefix . self::TABLE;
	}

	/**
	 * A member's value for a key.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $key       Meta key.
	 * @return mixed The value, or '' when the member has none.
	 */
	public function get( int $member_id, string $key ) {
		return get_metadata( self::TYPE, $member_id, $key, true );
	}

	/**
	 * Load every value of many members in one query, so get() needs none for them.
	 *
	 * @param int[] $member_ids Member IDs.
	 * @return void
	 */
	public function prime( array $member_ids ): void {
		update_meta_cache( self::TYPE, $member_ids );
	}

	/**
	 * Set a member's value for a key.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $key       Meta key.
	 * @param mixed  $value     Value.
	 * @return int|bool The new meta ID, true when updated, false on failure or no change.
	 */
	public function update( int $member_id, string $key, $value ) {
		// Core unslashes what it's given, which would strip the value's own backslashes.
		return update_metadata( self::TYPE, $member_id, $key, wp_slash( $value ) );
	}

	/**
	 * Delete every value a member has, for when the member is deleted.
	 *
	 * @param int $member_id Member ID.
	 * @return bool False if the rows couldn't be deleted.
	 */
	public function delete_all( int $member_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $wpdb->photocomp_membermeta, array( 'photocomp_member_id' => $member_id ), array( '%d' ) );

		wp_cache_delete( $member_id, self::TYPE . '_meta' );

		return false !== $deleted;
	}
}
