<?php
/**
 * Email service for sending notifications.
 *
 * @package PhotoCompetitionManager\Service
 */

namespace PhotoCompetitionManager\Service;

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

use PhotoCompetitionManager\Support\Email_Configuration;
use WP_Error;

/**
 * Class Email_Service
 *
 * @package PhotoCompetitionManager\Service
 */
class Email_Service {

	/**
	 * Event logger.
	 *
	 * @var Event_Logger
	 */
	private $event_logger;

	/**
	 * Competition labels, shared so a batch of emails looks each type up once.
	 *
	 * @var Competition_Labels
	 */
	private $labels;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->event_logger = new Event_Logger();
		$this->labels       = new Competition_Labels();
	}

	/**
	 * Send a member one kind of email.
	 *
	 * The saved template is laid over the kind's default. A notification that
	 * is switched off is skipped. A requested email always sends.
	 *
	 * @since 0.4.0
	 *
	 * @param string                $kind        Kind key, from Email_Kinds.
	 * @param object                $member      Member row.
	 * @param object|null           $competition Competition row, if the email is about one.
	 * @param array<string, string> $tags        Values for the kind's own merge tags, all of them.
	 * @return string|WP_Error 'sent', 'skipped', or why it wasn't sent.
	 */
	public function send( string $kind, object $member, ?object $competition, array $tags ) {
		$definition = Email_Kinds::get( $kind );
		if ( ! $definition ) {
			return new WP_Error( 'unknown_email_kind', sprintf( 'Unknown email kind "%s"', $kind ) );
		}

		$declared = array_keys( $definition['tags'] );
		if ( array_diff( $declared, array_keys( $tags ) ) || array_diff( array_keys( $tags ), $declared ) ) {
			return new WP_Error(
				'wrong_email_tags',
				sprintf( 'The "%s" email takes the tags %s, but was given %s', $kind, implode( ' ', $declared ), implode( ' ', array_keys( $tags ) ) )
			);
		}

		if ( ! $this->is_template_enabled( $kind ) ) {
			return 'skipped';
		}

		$template    = $this->get_template( $kind );
		$member_name = '' !== (string) ( $member->name ?? '' ) ? (string) $member->name : (string) $member->email;
		$values      = array(
			'{member_name}'       => $member_name,
			'{competition_title}' => $competition ? $this->labels->title_for( $competition, $member ) : '',
			'{site_name}'         => $this->site_name(),
		) + $tags;
		$types       = wp_list_pluck( Email_Kinds::tags( $kind ), 'type' );
		$html_tags   = array_keys( $types, 'html', true );

		// Tags are filled in after wpautop(), so an HTML value isn't reformatted.
		// An HTML value can't go inside a paragraph, so the paragraph an HTML tag
		// is in is split around it, and dropped when the tag is all it holds.
		// One with other markup is left alone, rather than split through it.
		$body = $this->sendable_body( $this->with_replacing_tags( $kind, $template['body'] ) );
		foreach ( $html_tags as $tag ) {
			$body = preg_replace_callback(
				'#<p(\s[^>]*)?>([^<]*)' . preg_quote( $tag, '#' ) . '([^<]*)</p>#',
				static function ( array $m ) use ( $tag ): string {
					$wrap = static fn( string $text ): string => '' === trim( $text ) ? '' : '<p' . $m[1] . '>' . trim( $text ) . '</p>';
					return $wrap( $m[2] ) . $tag . $wrap( $m[3] );
				},
				$body
			);
		}

		$filled = array();
		foreach ( $values as $tag => $value ) {
			if ( 'html' === $types[ $tag ] ) {
				$filled[ $tag ] = $value;
			} else {
				$filled[ $tag ] = 'link' === $types[ $tag ] ? esc_url( $value ) : esc_html( $value );
			}
		}

		$subject = $this->replace_merge_tags( $template['subject'], array_diff_key( $values, array_flip( $html_tags ) ) );
		$message = $this->wrap_html_email( $this->replace_merge_tags( $body, $filled ) );

		$sent = $this->send_mail( $member->email, $this->prefix_subject( $subject ), $message, array( 'Content-Type: text/html; charset=UTF-8' ) );

		if ( ! $sent ) {
			return new WP_Error( 'send_failed', __( 'Failed to send email.', 'photo-competition-manager' ) );
		}

		$this->event_logger->log_email_sent(
			$competition ? (int) $competition->id : null,
			$kind,
			$member_name,
			array( 'email' => $member->email )
		);

		return 'sent';
	}

	/**
	 * Whether a kind of email is sent.
	 *
	 * Only a notification can be switched off. A requested email is always on.
	 *
	 * @since 0.3.0
	 * @since 0.4.0 Uses the notification's default when nothing is saved, and
	 *              ignores a saved "off" for a requested email.
	 *
	 * @param string $template_key Kind key.
	 * @return bool
	 */
	public function is_template_enabled( string $template_key ): bool {
		$definition = Email_Kinds::get( $template_key );
		if ( ! $definition ) {
			return false;
		}

		if ( ! $definition['notification'] ) {
			return true;
		}

		return (bool) ( $this->saved_template( $template_key )['enabled'] ?? $definition['on_by_default'] );
	}

	/**
	 * A kind's subject and body: the saved template laid over the kind's default.
	 *
	 * @since 0.4.0
	 *
	 * @param string $kind Kind key, from Email_Kinds.
	 * @return array{subject: string, body: string}
	 */
	public function get_template( string $kind ): array {
		$definition = Email_Kinds::get( $kind );
		$saved      = $this->saved_template( $kind );

		return array(
			'subject' => ! empty( $saved['subject'] ) ? (string) $saved['subject'] : $definition['subject'],
			'body'    => ! empty( $saved['body'] ) ? (string) $saved['body'] : $definition['body'],
		);
	}

	/**
	 * Whether a subject and body are the kind's default.
	 *
	 * The body is compared as it would be sent, so the editor's paragraph and
	 * whitespace reformatting doesn't count as an edit, and with quotes as
	 * plain characters, since the editor writes back a default's &#039; or
	 * &quot; that way.
	 *
	 * @since 0.4.0
	 *
	 * @param string $kind    Kind key, from Email_Kinds.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 * @return bool
	 */
	public function is_default_template( string $kind, string $subject, string $body ): bool {
		$definition = Email_Kinds::get( $kind );
		$comparable = function ( string $body ): string {
			$quotes = array(
				'&#039;' => "'",
				'&#39;'  => "'",
				'&quot;' => '"',
				'&#034;' => '"',
				'&#34;'  => '"',
			);
			return trim( strtr( $this->sendable_body( $body ), $quotes ) );
		};

		return sanitize_text_field( $subject ) === sanitize_text_field( $definition['subject'] )
			&& $comparable( $body ) === $comparable( $definition['body'] );
	}

	/**
	 * A saved body with each tag that replaced an older one put in, for a
	 * template saved before the new tag existed. A link button for the old
	 * tag becomes the new tag, and so does the old tag on its own; without
	 * either, the new tag goes last. Sentences of the old default body that
	 * no longer hold are reworded.
	 *
	 * @since 0.7.0
	 *
	 * @param string $kind Email kind.
	 * @param string $body Template body.
	 * @return string
	 */
	private function with_replacing_tags( string $kind, string $body ): string {
		foreach ( Email_Kinds::tags( $kind ) as $tag => $definition ) {
			if ( empty( $definition['replaces'] ) || false !== strpos( $body, $tag ) ) {
				continue;
			}

			$replaced = preg_replace( '#<a\b[^>]*\bhref=(["\'])' . preg_quote( $definition['replaces'], '#' ) . '\1[^>]*>.*?</a>#is', $tag, $body, -1, $count );
			if ( ! $count ) {
				$replaced = str_replace( $definition['replaces'], $tag, $body, $count );
			}
			$body = $count ? $replaced : $body . "\n\n" . $tag;
			$body = strtr( $body, $definition['rewords'] ?? array() );
		}

		return $body;
	}

	/**
	 * A body in the form it is sent, before its tags are filled in.
	 *
	 * @param string $body Body.
	 * @return string
	 */
	private function sendable_body( string $body ): string {
		return wpautop( wp_kses_post( $body ) );
	}

	/**
	 * What an admin saved for a kind on the Email Templates screen.
	 *
	 * @param string $kind Kind key.
	 * @return array<string, mixed> Any of enabled, subject and body, or nothing.
	 */
	private function saved_template( string $kind ): array {
		return get_option( 'photo_comp_email_templates', array() )[ $kind ] ?? array();
	}

	/**
	 * Replace merge tags in a string.
	 *
	 * @param string               $content    Content with merge tags.
	 * @param array<string, mixed> $merge_data Merge tag data.
	 * @return string Content with merge tags replaced.
	 */
	private function replace_merge_tags( string $content, array $merge_data ): string {
		// One pass, so a value that looks like a tag isn't filled in too.
		return strtr( $content, $merge_data );
	}

	/**
	 * Prefix email subject with site title.
	 *
	 * @param string $subject The email subject.
	 * @return string Subject prefixed with [Site Title].
	 */
	private function prefix_subject( string $subject ): string {
		return sprintf( '[%s] %s', $this->site_name(), $subject );
	}

	/**
	 * The site name as typed. WordPress saves it HTML-escaped, which would
	 * show in a plain-text subject, so it's decoded here and the body
	 * escapes it again.
	 *
	 * @since 0.4.0
	 *
	 * @return string Site name.
	 */
	private function site_name(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Wrap content in HTML email template.
	 *
	 * @param string $content Email body content.
	 * @return string Wrapped HTML email.
	 */
	private function wrap_html_email( string $content ): string {
		ob_start();
		?>
		<!DOCTYPE html>
		<html>
		<head>
			<meta charset="UTF-8">
		</head>
		<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
			<div style="max-width: 600px; margin: 0 auto; padding: 20px;">
				<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered and escaped by the caller. ?>

				<hr style="border: none; border-top: 1px solid #ddd; margin: 30px 0;">

				<p style="color: #999; font-size: 12px;">
					<?php
					printf(
						/* translators: %s: Site name */
						esc_html__( 'This email was sent by %s', 'photo-competition-manager' ),
						esc_html( $this->site_name() )
					);
					?>
				</p>
			</div>
		</body>
		</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * Send an email with plugin context flag set.
	 *
	 * Wraps wp_mail to ensure Email_Configuration knows this is a plugin email.
	 *
	 * @param string       $to      Recipient email address.
	 * @param string       $subject Email subject.
	 * @param string       $message Email body.
	 * @param array|string $headers Optional headers.
	 * @return bool Whether the email was sent successfully.
	 */
	private function send_mail( string $to, string $subject, string $message, $headers = array() ): bool {
		Email_Configuration::begin_plugin_email();
		$result = wp_mail( $to, $subject, $message, $headers );
		Email_Configuration::end_plugin_email();
		return $result;
	}
}
