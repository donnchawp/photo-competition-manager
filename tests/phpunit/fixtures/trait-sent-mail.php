<?php
/**
 * Emails a test sent.
 *
 * @package PhotoCompetitionManager\Tests
 */

namespace PhotoCompetitionManager\Tests;

/**
 * Catch wp_mail() instead of sending, and read back what was sent.
 *
 * The filter goes when the test ends, with the rest of its hooks.
 */
trait Sent_Mail {

	/**
	 * The wp_mail() arguments of each email, in the order sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $sent_mail = array();

	/**
	 * Record each email and report it sent.
	 */
	private function catch_mail(): void {
		$this->sent_mail = array();
		// After fail_mail(), mail sends again.
		remove_filter( 'pre_wp_mail', '__return_false' );
		add_filter( 'pre_wp_mail', array( $this, 'record_sent_mail' ), 10, 2 );
	}

	/**
	 * Report each email as failed. A failed email isn't sent, so none is recorded.
	 */
	private function fail_mail(): void {
		$this->sent_mail = array();
		// Tests that catch_mail() in set_up would otherwise record the email before it fails.
		remove_filter( 'pre_wp_mail', array( $this, 'record_sent_mail' ), 10 );
		add_filter( 'pre_wp_mail', '__return_false' );
	}

	/**
	 * Record an email and report it sent.
	 *
	 * @param null|bool            $short_circuit Filter value.
	 * @param array<string, mixed> $atts          wp_mail() arguments.
	 * @return bool
	 */
	public function record_sent_mail( $short_circuit, array $atts ): bool {
		$this->sent_mail[] = $atts;

		return true;
	}

	/**
	 * The wp_mail() arguments of the last email sent.
	 *
	 * @return array<string, mixed>
	 */
	private function last_mail(): array {
		$this->assertNotEmpty( $this->sent_mail, 'No email was sent.' );

		return end( $this->sent_mail );
	}

	/**
	 * Who each email went to, in the order sent.
	 *
	 * @return string[]
	 */
	private function mail_recipients(): array {
		return array_map( array( self::class, 'recipient' ), $this->sent_mail );
	}

	/**
	 * Every email to an address, in the order sent.
	 *
	 * @param string $to Recipient.
	 * @return array<int, array<string, mixed>>
	 */
	private function mails_to( string $to ): array {
		return array_values(
			array_filter(
				$this->sent_mail,
				static function ( array $atts ) use ( $to ): bool {
					return self::recipient( $atts ) === $to;
				}
			)
		);
	}

	/**
	 * Body of the last email to an address.
	 *
	 * @param string $to Recipient.
	 * @return string
	 */
	private function mail_to( string $to ): string {
		$mails = $this->mails_to( $to );
		$this->assertNotEmpty( $mails, "No email to {$to}." );

		return (string) end( $mails )['message'];
	}

	/**
	 * Who an email went to, several recipients joined by commas.
	 *
	 * @param array<string, mixed> $atts wp_mail() arguments.
	 * @return string
	 */
	private static function recipient( array $atts ): string {
		return is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
	}
}
