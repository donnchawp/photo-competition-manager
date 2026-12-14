<?php
/**
 * Whether members get announcements.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Member_Meta;

use function PhotoCompetitionManager\Support\site_name;

/**
 * An announcement is an email about a competition that hasn't opened yet. A
 * member can stop them, which stops no other email. The choice is kept as
 * member meta, so a member who has never made one gets them.
 *
 * @since 0.7.0
 */
class Announcements {

	/**
	 * Meta key for stopping every announcement: '1' while stopped. A narrower
	 * choice, such as one competition type, would be a key of its own.
	 */
	const META_KEY = 'announcements_stopped';

	/**
	 * Member meta.
	 *
	 * @var Member_Meta
	 */
	private $meta;

	/**
	 * Constructor.
	 *
	 * @param Member_Meta|null $meta Member meta.
	 */
	public function __construct( ?Member_Meta $meta = null ) {
		$this->meta = $meta ?? new Member_Meta();
	}

	/**
	 * Whether a member may be sent announcements: they're active and haven't
	 * stopped them.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return bool
	 */
	public function may_send( object $member ): bool {
		return (bool) (int) $member->active && ! $this->stopped( $member );
	}

	/**
	 * Whether a member has stopped announcements.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return bool
	 */
	public function stopped( object $member ): bool {
		return '1' === $this->meta->get( (int) $member->id, self::META_KEY );
	}

	/**
	 * What someone signing up is told about announcements, on the page and in
	 * the email confirming they're entered.
	 *
	 * @since 0.7.0
	 *
	 * @return string Unescaped.
	 */
	public static function sign_up_notice(): string {
		return sprintf(
			/* translators: %s: Site name */
			__( "We'll use this address for this competition, and may also email you about future competitions from %s. You can stop those at any time.", 'photo-competition-manager' ),
			site_name()
		);
	}

	/**
	 * Load many members' choices in one query, so stopped() needs none for them.
	 *
	 * @since 0.7.0
	 *
	 * @param array<int, object> $members Member rows.
	 * @return void
	 */
	public function prime( array $members ): void {
		$this->meta->prime( array_map( 'intval', wp_list_pluck( $members, 'id' ) ) );
	}

	/**
	 * Stop announcements for a member, or start them again.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @param bool   $on     Whether they get announcements.
	 * @return bool False if it couldn't be saved.
	 */
	public function set( object $member, bool $on ): bool {
		// Saving the choice they already have isn't a failure, though the metadata API returns false for it.
		return $this->stopped( $member ) === ! $on
			|| false !== $this->meta->update( (int) $member->id, self::META_KEY, $on ? '0' : '1' );
	}
}
