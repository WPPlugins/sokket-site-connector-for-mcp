<?php
/**
 * MCP session handling.
 *
 * @package SOKKET
 */

namespace SOKKET\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Transient-backed Mcp-Session-Id sessions.
 *
 * @since 1.0.0
 */
class Session {

	const TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Create a session and return its id.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $token_id         Token id (0 for Application Password auth).
	 * @param int    $user_id          WordPress user id.
	 * @param string $protocol_version Negotiated protocol version.
	 * @return string Session id.
	 */
	public function create( $token_id, $user_id, $protocol_version ) {
		$session_id = bin2hex( random_bytes( 32 ) );

		set_transient(
			'sokket_sess_' . $session_id,
			array(
				'token_id'         => absint( $token_id ),
				'user_id'          => absint( $user_id ),
				'protocol_version' => $protocol_version,
				'created_at'       => time(),
			),
			self::TTL
		);

		return $session_id;
	}

	/**
	 * Validate a session id and refresh its TTL.
	 *
	 * @since 1.0.0
	 *
	 * @param string $session_id Session id from the Mcp-Session-Id header.
	 * @return array|false Session data or false.
	 */
	public function validate( $session_id ) {
		if ( ! self::is_valid_format( $session_id ) ) {
			return false;
		}

		$data = get_transient( 'sokket_sess_' . $session_id );

		if ( ! is_array( $data ) ) {
			return false;
		}

		// Sliding expiry: keep the session alive while in use.
		set_transient( 'sokket_sess_' . $session_id, $data, self::TTL );

		return $data;
	}

	/**
	 * Destroy a session.
	 *
	 * @since 1.0.0
	 *
	 * @param string $session_id Session id.
	 * @return void
	 */
	public function destroy( $session_id ) {
		if ( self::is_valid_format( $session_id ) ) {
			delete_transient( 'sokket_sess_' . $session_id );
		}
	}

	/**
	 * Whether a session id has the expected format.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $session_id Session id candidate.
	 * @return bool
	 */
	public static function is_valid_format( $session_id ) {
		return is_string( $session_id ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $session_id );
	}
}
