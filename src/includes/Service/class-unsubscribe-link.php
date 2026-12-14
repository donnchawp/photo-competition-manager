<?php
/**
 * The link in an announcement that stops them.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Repository\Members_Repository;

use function PhotoCompetitionManager\Support\sign_for_site;

/**
 * An unsubscribe link carries a member's ID and a signature over it and the
 * site's ID, made with the site's salts. Nothing is stored and it never
 * expires, since people unsubscribe from old emails: it works until the
 * member is deleted or the site's salts change. It opens nothing but the
 * unsubscribe page, and can't be used as a link to the member's own page.
 *
 * @since 0.7.0
 */
class Unsubscribe_Link {

	/**
	 * Query argument the key travels in.
	 */
	const QUERY_ARG = 'photo_comp_unsubscribe';

	/**
	 * What a key is signed for, so no other link's key opens this one.
	 */
	const PURPOSE = 'photocomp-unsubscribe';

	/**
	 * Members repository.
	 *
	 * @var Members_Repository
	 */
	private $members;

	/**
	 * Constructor.
	 *
	 * @param Members_Repository|null $members Members repository.
	 */
	public function __construct( ?Members_Repository $members = null ) {
		$this->members = $members ?? new Members_Repository();
	}

	/**
	 * A member's unsubscribe link.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return string
	 */
	public function url( object $member ): string {
		$id = (string) (int) $member->id;

		return add_query_arg( self::QUERY_ARG, $id . '.' . sign_for_site( self::PURPOSE, $id ), home_url( '/' ) );
	}

	/**
	 * The member a key belongs to, if it's genuine.
	 *
	 * @since 0.7.0
	 *
	 * @param string $key Key from the link.
	 * @return object|null Member row, or null.
	 */
	public function member( string $key ): ?object {
		if ( ! preg_match( '/^(\d+)\.([a-f0-9]{64})$/D', $key, $parts ) || ! hash_equals( sign_for_site( self::PURPOSE, $parts[1] ), $parts[2] ) ) {
			return null;
		}

		return $this->members->find( (int) $parts[1] );
	}

	/**
	 * The headers that let a mail app show its own unsubscribe button, which
	 * stops announcements in one click (RFC 8058). For wp_mail().
	 *
	 * They go out as written over SMTP. When WordPress sends through PHP's
	 * mail() instead, PHPMailer encodes a header this long and a mail app may
	 * not show its button, so an announcement needs the link in its body too.
	 *
	 * @since 0.7.0
	 *
	 * @param object $member Member row.
	 * @return string[]
	 */
	public function headers( object $member ): array {
		return array(
			'List-Unsubscribe: <' . $this->url( $member ) . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);
	}
}
