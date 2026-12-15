<?php
/**
 * The plugin's suggested privacy-policy text.
 *
 * @package PhotoCompetitionManager\Support
 */

namespace PhotoCompetitionManager\Support;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Suggests a section for the site's privacy policy, shown in Settings >
 * Privacy > Policy Guide: what the club holds about members and judges, why,
 * and what deleting a member keeps.
 *
 * @since 0.4.0
 */
class Privacy_Policy {

	/**
	 * Add the plugin's text to WordPress's privacy policy guide. Runs on admin_init.
	 *
	 * @return void
	 */
	public static function suggest(): void {
		$paragraphs = array(
			__( 'For each club member, we hold their name, email address and grade. We also hold the images they enter in competitions, and the original file of each until we discard it after the competition; the votes they cast; what judges write about their images; whether they\'ve stopped emails about future competitions; and a log of the emails we send them.', 'photo-competition-manager' ),
			__( 'We use this to run the club\'s competitions: to send members links to upload their images and to vote, to show their entries for voting, and to publish the results.', 'photo-competition-manager' ),
			__( 'A member can ask for a copy of what we hold about them, or ask us to delete it. Deleting a member deletes their details, their entries (with their images, originals and anything judges wrote about them), their upload and voting links, and our log of the emails we sent them. To preserve past results, we keep each entry\'s score, grade and position without the member\'s name. We also remove their name from the votes we can match to them, so the votes still count.', 'photo-competition-manager' ),
			__( 'When members vote with the club\'s password, we match votes to a member only by their current name, ignoring case, accents and surrounding spaces. When we export or delete a member\'s data, we miss votes under a different or earlier name. Those votes keep the name typed. We can\'t tell people with the same name apart. This doesn\'t affect votes cast with emailed voting links.', 'photo-competition-manager' ),
			__( 'For each judge, we hold their name and email address, the competitions they judge, the scores they give and anything they write about the images. A judge can ask for a copy of what we hold about them, or ask us to delete it.', 'photo-competition-manager' ),
			__( 'In some competitions, judges write about the images they score. The person who entered an image can read what was written about it once the results are published, and it may be shown with the image at a club meeting. Neither says which judge wrote it. We can edit or remove what a judge wrote at any time. It\'s deleted with the entry it\'s about, the member or the competition. If we delete a judge, what they wrote stays, without their name.', 'photo-competition-manager' ),
			__( 'In a competition between clubs, each club gives the name of the photographer who took each image it enters. We show that name with the image in the results, but never to the judges. We hold only the name, so a request made with an email address can\'t find it. A photographer can ask their club, or us, to correct or remove their name, and we can do that at any time, even after the results are published. Deleting a club, or one of its entries, removes the names with them.', 'photo-competition-manager' ),
		);

		wp_add_privacy_policy_content(
			__( 'Photo Competition Manager', 'photo-competition-manager' ),
			'<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>'
		);
	}
}
