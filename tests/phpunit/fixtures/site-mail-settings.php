<?php
/**
 * Loads the plugin on a pretend site with its own mail server, and prints the
 * settings an email would be sent with, as JSON.
 *
 * Run in its own PHP process, because WP_DEBUG and SMTP_HOST are constants. It needs
 * only WordPress's hooks and PHPMailer, not a database.
 *
 * Usage: php site-mail-settings.php <WordPress folder>
 *
 * @package PhotoCompetitionManager\Tests
 */

// Local sites serve the whole repository, so keep requests out.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', $argv[1] );
define( 'WP_DEBUG', true );
define( 'SMTP_HOST', 'smtp.example.com' );
define( 'PHOTO_COMPETITION_MANAGER_URL', 'https://example.com/' );

require ABSPATH . 'wp-includes/plugin.php';
require ABSPATH . 'wp-includes/PHPMailer/PHPMailer.php';

$wpdb = (object) array( 'prefix' => 'wp_' );

require dirname( __DIR__, 3 ) . '/src/includes/bootstrap.php';

$mailer             = new PHPMailer\PHPMailer\PHPMailer( true );
$mailer->Mailer     = 'smtp';
$mailer->Host       = SMTP_HOST;
$mailer->Port       = 587;
$mailer->SMTPAuth   = true;
$mailer->SMTPSecure = 'tls';
$mailer->From       = 'wordpress@example.com';

do_action_ref_array( 'phpmailer_init', array( &$mailer ) );

echo json_encode(
	array(
		'host'   => $mailer->Host,
		'port'   => $mailer->Port,
		'login'  => $mailer->SMTPAuth,
		'secure' => $mailer->SMTPSecure,
		'from'   => $mailer->From,
	)
);
