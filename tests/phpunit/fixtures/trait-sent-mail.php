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
		add_filter( 'pre_wp_mail', array( $this, 'record_sent_mail' ), 10, 2 );
	}

	/**
	 * Record each email and report that it failed to send.
	 */
	private function fail_mail(): void {
		$this->catch_mail();
		add_filter( 'pre_wp_mail', '__return_false', 11 );
	}

	/**
	 * Record an email and report it sent; fail_mail() overrides the report.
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
		return array_map(
			static function ( array $atts ): string {
				return is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
			},
			$this->sent_mail
		);
	}

	/**
	 * Body of the last email to an address.
	 *
	 * @param string $to Recipient.
	 * @return string
	 */
	private function mail_to( string $to ): string {
		$bodies = array_combine( $this->mail_recipients(), array_column( $this->sent_mail, 'message' ) );
		$this->assertArrayHasKey( $to, $bodies, "No email to {$to}." );

		return (string) $bodies[ $to ];
	}
}
