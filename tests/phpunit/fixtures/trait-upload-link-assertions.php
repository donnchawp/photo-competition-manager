<?php
/**
 * Assertion for upload links in emails.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

use PhotoCompetitionManager\Repository\Competitions_Repository;
use PhotoCompetitionManager\Repository\Upload_Token_Repository;

/**
 * Check an email's upload link carries the member's own upload token.
 */
trait Upload_Link_Assertions {

	/**
	 * Assert the message links the upload page, with this member's current
	 * upload token and this competition's slug.
	 *
	 * Takes the email's links to the page and drops the token and
	 * competition arguments: what's left must be the page URL exactly, so a
	 * link to another page under the same path doesn't pass. The token is
	 * compared with the member's own, without marking the link as opened.
	 *
	 * @param string $message        Email body (HTML).
	 * @param string $page_url       Upload page the link should point at.
	 * @param int    $member_id      Member the link was sent to.
	 * @param int    $competition_id Competition the link is for.
	 */
	private function assert_upload_link_for( string $message, string $page_url, int $member_id, int $competition_id ): void {
		preg_match_all( '#href="([^"]*)"#', $message, $hrefs );
		$links = array();
		foreach ( $hrefs[1] as $href ) {
			$url = html_entity_decode( $href );
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			if ( isset( $query['token'] ) && remove_query_arg( array( 'token', 'competition' ), $url ) === $page_url ) {
				$links[] = $query;
			}
		}
		$this->assertCount( 1, $links, "No single tokened link to {$page_url} in the email." );

		$own_token = ( new Upload_Token_Repository() )->find_or_create( $member_id, $competition_id );
		$this->assertSame( $own_token->token, $links[0]['token'], 'The upload link carries another token.' );
		$this->assertSame( ( new Competitions_Repository() )->find( $competition_id )->slug, $links[0]['competition'] ?? null );
	}
}
