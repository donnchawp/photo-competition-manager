<?php
/**
 * Assertion for upload links in emails.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

use PhotoCompetitionManager\Repository\Upload_Token_Repository;

/**
 * Check an email's upload link carries the member's own upload token.
 */
trait Upload_Link_Assertions {

	/**
	 * Assert the message links the upload page with a valid upload token
	 * for this member and competition.
	 *
	 * Looks the token up the way the upload page does, so it also records
	 * the link as opened (first_accessed_at).
	 *
	 * @param string $message        Email body (HTML).
	 * @param string $page_url       Upload page the link should point at.
	 * @param int    $member_id      Member the link was sent to.
	 * @param int    $competition_id Competition the link is for.
	 */
	private function assert_upload_link_for( string $message, string $page_url, int $member_id, int $competition_id ): void {
		$this->assertSame( 1, preg_match( '#href="(' . preg_quote( $page_url, '#' ) . '[^"]*)"#', $message, $match ), "No link to {$page_url} in the email." );

		parse_str( (string) wp_parse_url( html_entity_decode( $match[1] ), PHP_URL_QUERY ), $query );
		$token = ( new Upload_Token_Repository() )->find_valid_token( (string) ( $query['token'] ?? '' ) );

		$this->assertNotNull( $token, 'The upload link has no valid upload token.' );
		$this->assertSame( $member_id, (int) $token->member_id );
		$this->assertSame( $competition_id, (int) $token->competition_id );
	}
}
