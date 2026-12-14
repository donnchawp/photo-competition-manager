<?php
/**
 * Send newsletter screen partial: the competition to tell members about, how
 * many will be emailed, a preview and the Send button.
 *
 * Reads $data['page'] (the page's slug), $data['progress'] (the email job's
 * progress notice, pre-escaped HTML, or ''), $data['titles'] (competition ID
 * => title, of those that haven't opened), $data['selected'] (competition ID,
 * or 0), $data['not_available'] (bool: the competition asked for can't be
 * sent), $data['templates_url'] and $data['send'], null without a
 * competition, else an array of count (members who'd be emailed), sends
 * (each time it was sent: at and count, oldest first), progress_url (the progress of a send that hasn't
 * finished, or ''), problem (why it can't be sent, or ''),
 * has_entry_link, preview (null, or name (who it's for), subject and
 * message), action, action_url, nonce_action and nonce_field.
 *
 * Pure function of $data — reaches into no controller/trait state.
 *
 * @package PhotoCompetitionManager
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method, so these are its locals.

echo '<div class="wrap">';
echo '<h1>' . esc_html__( 'Send newsletter', 'photo-competition-manager' ) . '</h1>';

echo $data['progress']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted pre-escaped partial HTML.

echo '<p>' . esc_html__( 'Email members about a competition before it opens. It goes to active members of the competition\'s type, except those who have unsubscribed from newsletter emails or are already entrants.', 'photo-competition-manager' ) . '</p>';
echo '<p>' . esc_html__( 'If you added members yourself, or they joined before the sign-up page told people about these emails, it\'s up to the club to have told them.', 'photo-competition-manager' ) . '</p>';

if ( $data['not_available'] ) {
	echo '<p><strong>' . esc_html__( 'That competition has opened or no longer exists, so a newsletter can\'t be sent about it.', 'photo-competition-manager' ) . '</strong></p>';
}

if ( ! $data['titles'] ) {
	echo '<p>' . esc_html__( 'There is no competition waiting to open. Create one with an open date in the future to tell members about it.', 'photo-competition-manager' ) . '</p>';
	echo '</div>';
	return;
}

echo '<form method="get">';
echo '<input type="hidden" name="page" value="' . esc_attr( $data['page'] ) . '" />';
echo '<p><label for="photo-comp-announce-competition">' . esc_html__( 'Competition', 'photo-competition-manager' ) . '</label> ';
echo '<select id="photo-comp-announce-competition" name="competition">';
foreach ( $data['titles'] as $competition_id => $competition_title ) {
	echo '<option value="' . esc_attr( (string) $competition_id ) . '"' . selected( $data['selected'], (int) $competition_id, false ) . '>' . esc_html( $competition_title ) . '</option>';
}
echo '</select> <button type="submit" class="button">' . esc_html__( 'Show', 'photo-competition-manager' ) . '</button></p>';
echo '</form>';

$send = $data['send'];
if ( ! $send ) {
	echo '</div>';
	return;
}

echo '<h2>' . esc_html( $data['titles'][ $data['selected'] ] ) . '</h2>';

if ( '' !== $send['progress_url'] ) {
	// The progress notice above says it already, and says when it's done.
	if ( '' === $data['progress'] ) {
		echo '<p><strong>' . esc_html__( 'This newsletter is still being sent.', 'photo-competition-manager' ) . '</strong> <a href="' . esc_url( $send['progress_url'] ) . '">' . esc_html__( 'See its progress', 'photo-competition-manager' ) . '</a></p>';
	} else {
		// admin-email-job.js reloads the page when it's done, to show what's left out below.
		echo '<div data-photo-comp-reload-when-sent></div>';
	}
	echo '</div>';
	return;
}

foreach ( $send['sends'] as $sent ) {
	echo '<p><strong>' . esc_html(
		sprintf(
			/* translators: 1: date and time, 2: number of members, such as "12 members" */
			__( 'Already sent on %1$s, to %2$s.', 'photo-competition-manager' ),
			$sent['at'],
			/* translators: %d: number of members */
			sprintf( _n( '%d member', '%d members', $sent['count'], 'photo-competition-manager' ), $sent['count'] )
		)
	) . '</strong></p>';
}

if ( ! $send['count'] ) {
	echo '<p>' . esc_html__( 'There is no one to send this to.', 'photo-competition-manager' ) . '</p>';
	echo '</div>';
	return;
}

echo '<p>' . esc_html(
	sprintf(
		/* translators: %d: number of members */
		_n( 'It will be sent to %d member.', 'It will be sent to %d members.', $send['count'], 'photo-competition-manager' ),
		$send['count']
	)
) . '</p>';

if ( '' !== $send['problem'] ) {
	echo '<div class="notice notice-error inline"><p>' . esc_html( $send['problem'] ) . '</p></div>';
} elseif ( ! $send['has_entry_link'] ) {
	echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Members can\'t enter this competition by themselves, so the email has no link to enter. To let them sign up, turn on registration on the competition\'s Entrants tab, or move the day it closes if that has passed.', 'photo-competition-manager' ) . '</p></div>';
}

if ( $send['preview'] ) {
	echo '<h3>' . esc_html__( 'Preview', 'photo-competition-manager' ) . '</h3>';
	/* translators: %s: member's name */
	echo '<p>' . esc_html( sprintf( __( 'The email as %s will get it:', 'photo-competition-manager' ), $send['preview']['name'] ) ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Subject:', 'photo-competition-manager' ) . '</strong> ' . esc_html( $send['preview']['subject'] ) . '</p>';
	// Sandboxed, so the email's styles and links stay out of the admin page. Escaped with
	// esc_textarea(), as esc_attr() leaves an &lt; in the email as it is, and the frame would read it as a tag.
	echo '<iframe sandbox="" title="' . esc_attr__( 'Email preview', 'photo-competition-manager' ) . '" srcdoc="' . esc_textarea( $send['preview']['message'] ) . '" style="width: 100%; max-width: 700px; height: 480px; background: #fff; border: 1px solid #c3c4c7;"></iframe>';
	echo '<p><a href="' . esc_url( $data['templates_url'] ) . '">' . esc_html__( 'Change the wording on the Email Templates screen', 'photo-competition-manager' ) . '</a></p>';
}

if ( '' === $send['problem'] ) {
	echo '<form method="post" action="' . esc_url( $send['action_url'] ) . '">';
	wp_nonce_field( $send['nonce_action'], $send['nonce_field'] );
	echo '<input type="hidden" name="photo_competition_action" value="' . esc_attr( $send['action'] ) . '" />';
	echo '<input type="hidden" name="competition_id" value="' . esc_attr( (string) $data['selected'] ) . '" />';
	if ( $send['sends'] ) {
		echo '<p><label><input type="checkbox" name="again" value="1" required /> ' . esc_html__( 'Send it again. Members who got it before will get it a second time.', 'photo-competition-manager' ) . '</label></p>';
	}
	echo '<p><button type="submit" class="button button-primary">' . esc_html(
		sprintf(
			/* translators: %d: number of members */
			_n( 'Send to %d member', 'Send to %d members', $send['count'], 'photo-competition-manager' ),
			$send['count']
		)
	) . '</button></p>';
	echo '</form>';
}

echo '</div>';
