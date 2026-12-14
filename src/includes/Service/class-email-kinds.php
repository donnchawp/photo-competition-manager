<?php
/**
 * The kinds of email the plugin sends.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

/**
 * Class Email_Kinds
 *
 * The one definition of each kind of email: its label, whether it is a
 * notification or a requested email, its default subject and body, and the
 * merge tags it takes. A kind's key is its only name, used as the template
 * key, email job type and log event type.
 *
 * @since 0.4.0
 *
 * @package PhotoCompetitionManager\Service
 */
class Email_Kinds {

	/**
	 * Every kind of email, keyed by kind.
	 *
	 * Each kind has a label and description for the Email Templates screen,
	 * whether it is a notification (which an admin can switch off) and, if so,
	 * whether it is on by default, its default subject and body, and its own
	 * merge tags. A tag's type is text, link or html, and it may name an older
	 * tag it replaces in saved emails, or have the paragraph that goes at the end
	 * of a saved email without the tag (see Email_Service). A kind sent to members in
	 * bulk by an email job has the job's wording (sending, sent, and stopped,
	 * which takes the competition title, members emailed so far and members in
	 * the job), the admin page that sends it and, if the job can skip members,
	 * an _n_noop() plural saying why. One whose job finishes without that page
	 * says so in its wording (leave).
	 *
	 * Built once per locale, since it never changes within a request.
	 *
	 * @since 0.4.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		static $kinds = array();

		$locale = determine_locale();
		if ( ! isset( $kinds[ $locale ] ) ) {
			$kinds[ $locale ] = self::build();
		}

		return $kinds[ $locale ];
	}

	/**
	 * Build the table of kinds, translated.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function build(): array {
		$unsubscribe = sprintf(
			/* translators: %s: link to unsubscribe, reading "Stop these emails" */
			__( "Don't want emails about future competitions? %s. You'll still get upload links, voting links and results.", 'photo-competition-manager' ),
			'<a href="{unsubscribe_link}">' . esc_html__( 'Stop these emails', 'photo-competition-manager' ) . '</a>'
		);

		return array(
			'upload_reminder'        => array(
				'label'        => __( 'Upload link', 'photo-competition-manager' ),
				'description'  => __( 'Sent to members with a link to upload their images.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Upload your images for {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Here is your link to upload images for {competition_title}.', 'photo-competition-manager' ),
					self::button( '{upload_link}', __( 'Upload images', 'photo-competition-manager' ) ),
					__( 'This link stays active for 14 days, so you can come back and carry on uploading.', 'photo-competition-manager' ),
					'{fee_info}',
					'{voting_info}',
					'{archive_info}',
					__( "If you didn't ask for this email, your club's competitions officer may have sent it. You can ignore it if you don't want to enter this competition.", 'photo-competition-manager' ),
					__( 'If you have any questions, please contact your club competitions officer.', 'photo-competition-manager' )
				),
				'job'          => array(
					'page'    => 'photo-competition-manager',
					'sending' => __( 'Sending upload link emails...', 'photo-competition-manager' ),
					'sent'    => __( 'Upload link emails sent.', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending upload link emails for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
					/* translators: %d: Members skipped */
					'skipped' => _n_noop( '%d member was skipped because they were emailed in the last 5 minutes.', '%d members were skipped because they were emailed in the last 5 minutes.', 'photo-competition-manager' ),
				),
				'tags'         => array(
					'{upload_link}'  => array(
						'type'        => 'link',
						'description' => __( "The member's own upload link.", 'photo-competition-manager' ),
					),
					'{voting_page}'  => array(
						'type'        => 'link',
						'description' => __( 'The voting page.', 'photo-competition-manager' ),
					),
					'{fee_info}'     => array(
						'type'        => 'html',
						'description' => __( "The competition's entry fee and how to pay it. Empty when there's no fee.", 'photo-competition-manager' ),
					),
					'{voting_info}'  => array(
						'type'        => 'html',
						'description' => __( 'A paragraph saying where members can vote. Empty when judges score the competition.', 'photo-competition-manager' ),
					),
					'{archive_info}' => array(
						'type'        => 'html',
						'description' => __( "A paragraph saying whether the member's images show in the past competitions, with a link to their entries page to change it. Empty while past competitions are off.", 'photo-competition-manager' ),
					),
				),
			),
			'announcement'           => array(
				'label'        => __( 'Newsletter', 'photo-competition-manager' ),
				'description'  => __( 'Sent by an organiser from Competitions → Send newsletter, to tell members about a competition before it opens. Members can unsubscribe from these emails.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Coming up: {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( '{competition_title} is coming up. {dates_info}', 'photo-competition-manager' ),
					'{fee_info}',
					'{entry_info}',
					__( 'If you have any questions, please contact the competition organiser.', 'photo-competition-manager' ),
					$unsubscribe
				),
				'job'          => array(
					'page'    => 'photo-competition-manager-announcements',
					'sending' => __( 'Sending newsletter emails...', 'photo-competition-manager' ),
					'leave'   => __( 'You can leave this page. Anything left is sent in the background a few minutes later.', 'photo-competition-manager' ),
					'sent'    => __( 'Newsletter emails sent.', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending newsletter emails for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
					/* translators: %d: Members skipped */
					'skipped' => _n_noop( '%d member was skipped because they had unsubscribed or entered, or the competition had opened.', '%d members were skipped because they had unsubscribed or entered, or the competition had opened.', 'photo-competition-manager' ),
				),
				'tags'         => array(
					'{dates_info}'       => array(
						'type'        => 'text',
						'description' => __( 'A sentence saying when the competition opens and, if it has a close date, when it closes.', 'photo-competition-manager' ),
					),
					'{open_date}'        => array(
						'type'        => 'text',
						'description' => __( "The competition's open date.", 'photo-competition-manager' ),
					),
					'{close_date}'       => array(
						'type'        => 'text',
						'description' => __( "The competition's close date. Empty when it has none.", 'photo-competition-manager' ),
					),
					'{fee_info}'         => array(
						'type'        => 'html',
						'description' => __( "The competition's entry fee, without how to pay it, as only entrants are told that. Empty when there's no fee.", 'photo-competition-manager' ),
					),
					'{entry_info}'       => array(
						'type'        => 'html',
						'description' => __( "How to enter, with a button to the registration page, or to the upload page when everyone in the competition's type can enter. Empty when members can't enter by themselves.", 'photo-competition-manager' ),
					),
					'{unsubscribe_link}' => array(
						'type'        => 'link',
						'description' => __( "The member's own link to stop these emails. An email without it gets it at the end.", 'photo-competition-manager' ),
						'required'    => self::body( $unsubscribe ),
					),
				),
			),
			'voting_opened'          => array(
				'label'         => __( 'Voting opened', 'photo-competition-manager' ),
				'description'   => __( 'Sent to the competition type\'s active members when voting opens while none of the competition\'s categories is taking votes, when members vote with the voting password.', 'photo-competition-manager' ),
				'notification'  => true,
				'on_by_default' => false,
				'subject'       => __( 'Voting is now open for {competition_title}', 'photo-competition-manager' ),
				'body'          => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Voting is now open for {competition_title}. Visit the voting page to see the entries and cast your votes.', 'photo-competition-manager' ),
					self::button( '{voting_page}', __( 'Go to the voting page', 'photo-competition-manager' ) ),
					__( 'Voting closes on {close_date}.', 'photo-competition-manager' )
				),
				'job'           => array(
					'page'    => 'photo-competition-manager-voting',
					'sending' => __( 'Sending voting opened emails...', 'photo-competition-manager' ),
					'sent'    => __( 'Voting opened emails sent.', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending voting opened emails for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
					/* translators: %d: Members skipped */
					'skipped' => _n_noop( '%d member was skipped because the Voting opened email was switched off.', '%d members were skipped because the Voting opened email was switched off.', 'photo-competition-manager' ),
				),
				'tags'          => array(
					'{voting_page}' => array(
						'type'        => 'link',
						'description' => __( 'The voting page.', 'photo-competition-manager' ),
					),
					'{close_date}'  => array(
						'type'        => 'text',
						'description' => __( "The competition's close date.", 'photo-competition-manager' ),
					),
				),
			),
			'voting_link'            => array(
				'label'        => __( 'Voting link', 'photo-competition-manager' ),
				'description'  => __( 'Sent to members when an admin emails voting links, and to a member who asks for one on the voting page. It has a link for each category taking votes that the member hasn\'t voted in.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Vote in {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Voting is open in {competition_title}. Click a button below to open the voting form for that category.', 'photo-competition-manager' ),
					'{voting_links}',
					__( 'These links are yours alone and work until voting closes.', 'photo-competition-manager' ),
					__( "If you weren't expecting this link, you can ignore this email.", 'photo-competition-manager' )
				),
				'job'          => array(
					'page'    => 'photo-competition-manager-voting',
					'sending' => __( 'Sending voting links...', 'photo-competition-manager' ),
					'sent'    => __( 'Voting links sent.', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending voting links for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
					/* translators: %d: Members skipped */
					'skipped' => _n_noop( '%d member was skipped because they had already voted or can no longer vote.', '%d members were skipped because they had already voted or can no longer vote.', 'photo-competition-manager' ),
				),
				'tags'         => array(
					'{voting_links}' => array(
						'type'        => 'html',
						'description' => __( "A button for each of the member's voting links, one per category. A saved email without it gets it in place of its {voting_link} button, or at the end.", 'photo-competition-manager' ),
						'replaces'    => '{voting_link}',
						// The old body's wording, which a saved email still has.
						'rewords'     => array(
							__( 'This link is yours alone and expires in 1 hour.', 'photo-competition-manager' ) => __( 'These links are yours alone and work until voting closes.', 'photo-competition-manager' ),
						),
					),
					'{voting_link}'  => array(
						'type'        => 'link',
						'description' => __( "The member's voting link for the first category. Use {voting_links} when several categories take votes at once.", 'photo-competition-manager' ),
					),
					'{close_date}'   => array(
						'type'        => 'text',
						'description' => __( "The competition's close date.", 'photo-competition-manager' ),
					),
				),
			),
			'results_published'      => array(
				'label'        => __( 'Results published', 'photo-competition-manager' ),
				'description'  => __( 'Sent to members with a private link to the results.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Results for {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'The results for {competition_title} are now available.', 'photo-competition-manager' ),
					self::button( '{results_page}', __( 'View the results', 'photo-competition-manager' ) ),
					__( "This is a private link. Please don't share it publicly.", 'photo-competition-manager' ),
					__( 'Thank you to everyone who took part.', 'photo-competition-manager' )
				),
				'job'          => array(
					'page'    => 'photo-competition-manager-results',
					'sending' => __( 'Sending results link emails...', 'photo-competition-manager' ),
					'sent'    => __( 'Results link emails sent.', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending results link emails for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
				),
				'tags'         => array(
					'{results_page}'       => array(
						'type'        => 'link',
						'description' => __( 'The private link to the results.', 'photo-competition-manager' ),
					),
					'{results_share_link}' => array(
						'type'        => 'link',
						'description' => __( 'The same as {results_page}.', 'photo-competition-manager' ),
					),
				),
			),
			'results_detailed'       => array(
				'label'        => __( 'Detailed results', 'photo-competition-manager' ),
				'description'  => __( 'Sent to each member who entered, with the ranks, scores and votes for their images.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Results for {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'The results for {competition_title} are now available. Here are your results:', 'photo-competition-manager' ),
					'{results_table}',
					__( 'Thank you for taking part in this competition!', 'photo-competition-manager' )
				),
				'job'          => array(
					'page'    => 'photo-competition-manager-results',
					'sending' => __( 'Sending results emails...', 'photo-competition-manager' ),
					'sent'    => __( 'Email results sent successfully!', 'photo-competition-manager' ),
					/* translators: 1: Competition title, 2: Members emailed so far, 3: Members in the job */
					'stopped' => __( 'Sending results emails for %1$s stopped at %2$d of %3$d.', 'photo-competition-manager' ),
				),
				'tags'         => array(
					'{results_table}' => array(
						'type'        => 'html',
						'description' => __( "The ranks, scores and votes for the member's images.", 'photo-competition-manager' ),
					),
				),
			),
			'submission_confirmed'   => array(
				'label'         => __( 'Submission confirmed', 'photo-competition-manager' ),
				'description'   => __( 'Sent to a member each time they upload an image.', 'photo-competition-manager' ),
				'notification'  => true,
				'on_by_default' => false,
				'subject'       => __( 'Image uploaded for {competition_title}', 'photo-competition-manager' ),
				'body'          => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Your image has been uploaded to {competition_title} in the {category_name} category.', 'photo-competition-manager' ),
					__( 'You are entering in the {member_grade} grade.', 'photo-competition-manager' ),
					__( 'You have uploaded {current_count} of {quota} images for this category.', 'photo-competition-manager' ),
					__( 'Thank you for your entry!', 'photo-competition-manager' )
				),
				'tags'          => array(
					'{member_grade}'  => array(
						'type'        => 'text',
						'description' => __( "The member's grade.", 'photo-competition-manager' ),
					),
					'{category_name}' => array(
						'type'        => 'text',
						'description' => __( 'The category the image was uploaded to.', 'photo-competition-manager' ),
					),
					'{current_count}' => array(
						'type'        => 'text',
						'description' => __( 'How many images the member has uploaded to the category.', 'photo-competition-manager' ),
					),
					'{quota}'         => array(
						'type'        => 'text',
						'description' => __( 'How many images the category takes from each member.', 'photo-competition-manager' ),
					),
				),
			),
			'judge_link'             => array(
				'label'        => __( 'Judge link', 'photo-competition-manager' ),
				'description'  => __( 'Sent to a judge with their link to score a competition.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Your judging link for {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {judge_name},', 'photo-competition-manager' ),
					__( "You've been asked to judge {competition_title}. Use this link to score the images when the organiser opens each category.", 'photo-competition-manager' ),
					self::button( '{judge_link}', __( 'Start judging', 'photo-competition-manager' ) ),
					__( "Please don't share this link.", 'photo-competition-manager' )
				),
				'tags'         => array(
					'{judge_link}' => array(
						'type'        => 'link',
						'description' => __( "The judge's own link to score the competition.", 'photo-competition-manager' ),
					),
					'{judge_name}' => array(
						'type'        => 'text',
						'description' => __( "The judge's name.", 'photo-competition-manager' ),
					),
				),
			),
			'member_page_link'       => array(
				'label'        => __( 'Your entries link', 'photo-competition-manager' ),
				'description'  => __( 'Sent to a member who asks for a link to see every image they have entered.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Your competition entries at {site_name}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Here is your link to see every image you have entered in our competitions, with your total scores and positions where results have been published.', 'photo-competition-manager' ),
					self::button( '{member_page_link}', __( 'See your entries', 'photo-competition-manager' ) ),
					__( "This link is yours alone and works for 7 days. Please don't share it.", 'photo-competition-manager' ),
					__( "If you didn't ask for this link, you can ignore this email.", 'photo-competition-manager' )
				),
				'tags'         => array(
					'{member_page_link}' => array(
						'type'        => 'link',
						'description' => __( "The member's own link to their entries.", 'photo-competition-manager' ),
					),
				),
			),
			'registration_link'      => array(
				'label'        => __( 'Finish signing up', 'photo-competition-manager' ),
				'description'  => __( 'Sent to someone who signs up for a competition, with a link to finish signing up.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( 'Finish signing up for {competition_title}', 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Thanks for signing up for {competition_title}. Use the button below to finish signing up. You are not entered until you do.', 'photo-competition-manager' ),
					self::button( '{registration_link}', __( 'Finish signing up', 'photo-competition-manager' ) ),
					__( 'This link works for 7 days, or until registration closes.', 'photo-competition-manager' ),
					__( "If you didn't sign up, you can ignore this email.", 'photo-competition-manager' )
				),
				'tags'         => array(
					'{registration_link}' => array(
						'type'        => 'link',
						'description' => __( 'The link to finish signing up.', 'photo-competition-manager' ),
					),
				),
			),
			'registration_confirmed' => array(
				'label'        => __( 'Registration confirmed', 'photo-competition-manager' ),
				'description'  => __( 'Sent to someone once they confirm their registration for a competition.', 'photo-competition-manager' ),
				'notification' => false,
				'subject'      => __( "You're entered in {competition_title}", 'photo-competition-manager' ),
				'body'         => self::body(
					__( 'Hi {member_name},', 'photo-competition-manager' ),
					__( 'Your registration for {competition_title} is confirmed.', 'photo-competition-manager' ),
					'{fee_info}',
					'{upload_info}',
					__( 'If you have any questions, please contact the competition organiser.', 'photo-competition-manager' ),
					'{announcement_info}'
				),
				'tags'         => array(
					'{fee_info}'          => array(
						'type'        => 'html',
						'description' => __( "The competition's entry fee and how to pay it. Empty when there's no fee.", 'photo-competition-manager' ),
					),
					'{upload_info}'       => array(
						'type'        => 'html',
						'description' => __( 'A paragraph with the upload link while uploads are open. Empty before then: the upload link is emailed automatically when uploads open.', 'photo-competition-manager' ),
					),
					'{announcement_info}' => array(
						'type'        => 'html',
						'description' => __( 'A paragraph saying they may be emailed about future competitions, with their own link to stop those emails. Empty when they already have.', 'photo-competition-manager' ),
					),
				),
			),
			'registration_received'  => array(
				'label'         => __( 'Registration received', 'photo-competition-manager' ),
				'description'   => __( 'Sent to the organiser email each time someone confirms a registration.', 'photo-competition-manager' ),
				'notification'  => true,
				'on_by_default' => true,
				'subject'       => __( 'New registration for {competition_title}', 'photo-competition-manager' ),
				'body'          => self::body(
					__( '{entrant_name} ({entrant_email}) has registered for {competition_title} in the {entrant_grade} grade.', 'photo-competition-manager' ),
					'{fee_status}'
				),
				'tags'          => array(
					'{entrant_name}'  => array(
						'type'        => 'text',
						'description' => __( "The entrant's name.", 'photo-competition-manager' ),
					),
					'{entrant_email}' => array(
						'type'        => 'text',
						'description' => __( "The entrant's email address.", 'photo-competition-manager' ),
					),
					'{entrant_grade}' => array(
						'type'        => 'text',
						'description' => __( "The entrant's grade.", 'photo-competition-manager' ),
					),
					'{fee_status}'    => array(
						'type'        => 'text',
						'description' => __( "Whether the entrant has paid the entry fee. Empty when there's no fee.", 'photo-competition-manager' ),
					),
				),
			),
		);
	}

	/**
	 * One kind of email.
	 *
	 * @since 0.4.0
	 *
	 * @param string $kind Kind key.
	 * @return array<string, mixed>|null The kind, or null if there is no such kind.
	 */
	public static function get( string $kind ): ?array {
		return self::all()[ $kind ] ?? null;
	}

	/**
	 * Every merge tag a kind takes: the shared ones and its own.
	 *
	 * @since 0.4.0
	 *
	 * @param string $kind Kind key.
	 * @return array<string, array{type: string, description: string}>
	 */
	public static function tags( string $kind ): array {
		return self::shared_tags() + self::get( $kind )['tags'];
	}

	/**
	 * The merge tags every kind takes, filled in by Email_Service::send().
	 *
	 * @since 0.4.0
	 *
	 * @return array<string, array{type: string, description: string}>
	 */
	public static function shared_tags(): array {
		return array(
			'{member_name}'       => array(
				'type'        => 'text',
				'description' => __( "The member's name.", 'photo-competition-manager' ),
			),
			'{competition_title}' => array(
				'type'        => 'text',
				'description' => __( "The competition's title.", 'photo-competition-manager' ),
			),
			'{site_name}'         => array(
				'type'        => 'text',
				'description' => __( "This site's name.", 'photo-competition-manager' ),
			),
		);
	}

	/**
	 * A default body from its paragraphs.
	 *
	 * @param string ...$paragraphs Paragraph text or markup.
	 * @return string
	 */
	private static function body( string ...$paragraphs ): string {
		return implode(
			"\n\n",
			array_map(
				function ( $paragraph ) {
					return '<p>' . $paragraph . '</p>';
				},
				$paragraphs
			)
		);
	}

	/**
	 * A link button.
	 *
	 * @since 0.7.0 Public, for buttons built when an email is sent.
	 *
	 * @param string $href  Link, usually a link tag, or an escaped URL.
	 * @param string $label Button text.
	 * @return string
	 */
	public static function button( string $href, string $label ): string {
		return '<a href="' . $href . '" style="background-color: #0073aa; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block;">' . esc_html( $label ) . '</a>';
	}
}
