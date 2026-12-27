<?php
/**
 * Tells people that a call waits for approval.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an email when that is switched on. The notice in wp-admin is part of
 * the Approvals screen.
 *
 * The email goes through the site's own wp_mail(). Nothing is sent to any
 * other service.
 *
 * @since 1.9.0
 */
final class Alerts {

	/**
	 * Holds the time of the last email.
	 */
	const SENT = 'sokket_approval_mail';

	/**
	 * Email the approver about a new waiting call.
	 *
	 * One email covers a burst of calls: another one goes out when the queue was
	 * empty in between, or an hour after the last.
	 *
	 * @since 1.9.0
	 *
	 * @param array $call    Waiting call.
	 * @param int   $waiting Number of waiting calls, this one included.
	 * @return bool Whether an email was sent.
	 */
	public static function send( array $call, $waiting ) {
		$to = Settings::approval_email();

		if ( '' === $to || ( $waiting > 1 && get_transient( self::SENT ) ) ) {
			return false;
		}

		$user = get_userdata( $call['user_id'] );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$lines = array(
			__( 'An AI client asked to change something on your site. Nothing happens until you approve it.', 'sokket-site-connector-for-mcp' ),
			'',
			/* translators: %s: tool name. */
			sprintf( __( 'Tool: %s', 'sokket-site-connector-for-mcp' ), $call['tool'] ),
			/* translators: %s: user name. */
			sprintf( __( 'Runs as: %s', 'sokket-site-connector-for-mcp' ), $user ? $user->user_login : '—' ),
			/* translators: %s: date and time. */
			sprintf( __( 'Expires: %s UTC', 'sokket-site-connector-for-mcp' ), $call['expires_at'] ),
			/* translators: %d: number of calls. */
			sprintf( __( 'Waiting in total: %d', 'sokket-site-connector-for-mcp' ), $waiting ),
			'',
			/* translators: %s: URL. */
			sprintf( __( 'Review it: %s', 'sokket-site-connector-for-mcp' ), Approvals::url( $call['id'] ) ),
		);

		set_transient( self::SENT, time(), HOUR_IN_SECONDS );

		return wp_mail(
			$to,
			/* translators: %s: site name. */
			sprintf( __( '[%s] A change waits for your approval', 'sokket-site-connector-for-mcp' ), $site ),
			implode( "\n", $lines )
		);
	}
}
