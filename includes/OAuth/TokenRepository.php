<?php
/**
 * OAuth 2.1 authorization codes and tokens.
 *
 * @package SOKKET
 */

namespace SOKKET\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Issues and validates authorization codes, access tokens, and refresh tokens.
 *
 * Only hashes are stored; plaintext values exist for the length of one request.
 *
 * @since 1.1.0
 */
class TokenRepository {

	const ACCESS_PREFIX  = 'sokket_at_';
	const REFRESH_PREFIX = 'sokket_rt_';
	const CODE_PREFIX    = 'sokket_ac_';

	const CODE_TTL    = 300;         // 5 minutes.
	const ACCESS_TTL  = 3600;        // 1 hour.
	const REFRESH_TTL = 2592000;     // 30 days.

	/**
	 * Authorization codes table name (with prefix).
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function codes_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_oauth_codes';
	}

	/**
	 * Tokens table name (with prefix).
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function tokens_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_oauth_tokens';
	}

	/**
	 * Create an authorization code bound to a PKCE challenge.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args {
	 *     Code details.
	 *
	 *     @type string $client_id     Client id.
	 *     @type int    $user_id       Approving WordPress user.
	 *     @type string $redirect_uri  Redirect URI used in the request.
	 *     @type string $challenge     PKCE code_challenge.
	 *     @type string $scope         Granted scope.
	 *     @type bool   $read_only     Whether the grant blocks write tools.
	 *     @type string $resource      RFC 8707 resource indicator.
	 * }
	 * @return string|\WP_Error Plaintext authorization code.
	 */
	public function create_code( array $args ) {
		global $wpdb;

		$code = self::CODE_PREFIX . bin2hex( random_bytes( 32 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom OAuth table; no core API exists.
		$result = $wpdb->insert(
			self::codes_table(),
			array(
				'code_hash'             => hash( 'sha256', $code ),
				'client_id'             => (string) $args['client_id'],
				'user_id'               => absint( $args['user_id'] ),
				'redirect_uri'          => (string) $args['redirect_uri'],
				'code_challenge'        => (string) $args['challenge'],
				'code_challenge_method' => 'S256',
				'scope'                 => (string) $args['scope'],
				'read_only'             => empty( $args['read_only'] ) ? 0 : 1,
				'resource'              => isset( $args['resource'] ) ? (string) $args['resource'] : '',
				'is_used'               => 0,
				'expires_at'            => gmdate( 'Y-m-d H:i:s', time() + self::CODE_TTL ),
				'created_at'            => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);

		if ( false === $result ) {
			return new \WP_Error( 'sokket_code_create_failed', __( 'Failed to issue an authorization code.', 'sokket-site-connector-for-mcp' ) );
		}

		return $code;
	}

	/**
	 * Exchange an authorization code, verifying PKCE and single use.
	 *
	 * Replaying a code revokes every token that was issued from it, as
	 * OAuth 2.1 requires.
	 *
	 * @since 1.1.0
	 *
	 * @param string $code         Plaintext authorization code.
	 * @param string $client_id    Client presenting the code.
	 * @param string $redirect_uri Redirect URI from the token request.
	 * @param string $verifier     PKCE code_verifier.
	 * @return array|\WP_Error Code row on success.
	 */
	public function consume_code( $code, $client_id, $redirect_uri, $verifier ) {
		global $wpdb;

		if ( ! is_string( $code ) || 0 !== strpos( $code, self::CODE_PREFIX ) ) {
			return new \WP_Error( 'invalid_grant', __( 'The authorization code is invalid.', 'sokket-site-connector-for-mcp' ) );
		}

		$hash = hash( 'sha256', $code );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code_hash = %s', self::codes_table(), $hash ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return new \WP_Error( 'invalid_grant', __( 'The authorization code is invalid.', 'sokket-site-connector-for-mcp' ) );
		}

		// Replay: the code was already exchanged. Burn everything it produced.
		if ( ! empty( $row['is_used'] ) ) {
			$this->revoke_by_code( (int) $row['id'] );

			return new \WP_Error( 'invalid_grant', __( 'The authorization code has already been used.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( strtotime( $row['expires_at'] . ' UTC' ) < time() ) {
			return new \WP_Error( 'invalid_grant', __( 'The authorization code has expired.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! hash_equals( (string) $row['client_id'], (string) $client_id ) ) {
			return new \WP_Error( 'invalid_grant', __( 'The authorization code was issued to a different client.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! hash_equals( (string) $row['redirect_uri'], (string) $redirect_uri ) ) {
			return new \WP_Error( 'invalid_grant', __( 'The redirect URI does not match the authorization request.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! self::verify_pkce( (string) $row['code_challenge'], $verifier ) ) {
			return new \WP_Error( 'invalid_grant', __( 'PKCE verification failed.', 'sokket-site-connector-for-mcp' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$wpdb->update( self::codes_table(), array( 'is_used' => 1 ), array( 'id' => (int) $row['id'] ), array( '%d' ), array( '%d' ) );

		return $row;
	}

	/**
	 * Verify a PKCE code_verifier against a stored S256 challenge.
	 *
	 * @since 1.1.0
	 *
	 * @param string $challenge Stored code_challenge.
	 * @param string $verifier  Presented code_verifier.
	 * @return bool
	 */
	public static function verify_pkce( $challenge, $verifier ) {
		if ( ! is_string( $verifier ) || '' === $challenge ) {
			return false;
		}

		// RFC 7636: the verifier is 43-128 characters from an unreserved set.
		$length = strlen( $verifier );
		if ( $length < 43 || $length > 128 ) {
			return false;
		}

		if ( ! preg_match( '/^[A-Za-z0-9\-._~]+$/', $verifier ) ) {
			return false;
		}

		$computed = self::base64url( hash( 'sha256', $verifier, true ) );

		return hash_equals( $challenge, $computed );
	}

	/**
	 * Base64url-encode without padding.
	 *
	 * @since 1.1.0
	 *
	 * @param string $raw Raw bytes.
	 * @return string
	 */
	public static function base64url( $raw ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url is the encoding RFC 7636 specifies for the PKCE challenge.
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	/**
	 * Issue an access/refresh token pair.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args {
	 *     Grant details.
	 *
	 *     @type string $client_id Client id.
	 *     @type int    $user_id   Bound WordPress user.
	 *     @type string $scope     Granted scope.
	 *     @type bool   $read_only Whether write tools are blocked.
	 *     @type int    $code_id   Originating authorization code id.
	 * }
	 * @return array|\WP_Error Array with access_token, refresh_token, expires_in.
	 */
	public function issue_tokens( array $args ) {
		global $wpdb;

		$access  = self::ACCESS_PREFIX . bin2hex( random_bytes( 32 ) );
		$refresh = self::REFRESH_PREFIX . bin2hex( random_bytes( 32 ) );

		$common = array(
			'client_id'  => (string) $args['client_id'],
			'user_id'    => absint( $args['user_id'] ),
			'scope'      => (string) $args['scope'],
			'read_only'  => empty( $args['read_only'] ) ? 0 : 1,
			'code_id'    => isset( $args['code_id'] ) ? absint( $args['code_id'] ) : 0,
			'is_revoked' => 0,
			'created_at' => current_time( 'mysql', true ),
		);

		// Column order below must match this format list positionally.
		$formats = array( '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom OAuth table.
		$ok = $wpdb->insert(
			self::tokens_table(),
			array_merge(
				$common,
				array(
					'token_hash' => hash( 'sha256', $access ),
					'token_type' => 'access',
					'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::ACCESS_TTL ),
				)
			),
			$formats
		);

		if ( false === $ok ) {
			return new \WP_Error( 'sokket_token_create_failed', __( 'Failed to issue an access token.', 'sokket-site-connector-for-mcp' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom OAuth table.
		$ok = $wpdb->insert(
			self::tokens_table(),
			array_merge(
				$common,
				array(
					'token_hash' => hash( 'sha256', $refresh ),
					'token_type' => 'refresh',
					'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::REFRESH_TTL ),
				)
			),
			$formats
		);

		if ( false === $ok ) {
			return new \WP_Error( 'sokket_token_create_failed', __( 'Failed to issue a refresh token.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'access_token'  => $access,
			'refresh_token' => $refresh,
			'expires_in'    => self::ACCESS_TTL,
			'scope'         => (string) $args['scope'],
		);
	}

	/**
	 * Validate an access token and return its row.
	 *
	 * @since 1.1.0
	 *
	 * @param string $token Plaintext access token.
	 * @return array|false
	 */
	public function validate_access_token( $token ) {
		return $this->find_token( $token, 'access', self::ACCESS_PREFIX );
	}

	/**
	 * Validate a refresh token and return its row.
	 *
	 * @since 1.1.0
	 *
	 * @param string $token Plaintext refresh token.
	 * @return array|false
	 */
	public function validate_refresh_token( $token ) {
		return $this->find_token( $token, 'refresh', self::REFRESH_PREFIX );
	}

	/**
	 * Look up a live token of a given type.
	 *
	 * @since 1.1.0
	 *
	 * @param string $token  Plaintext token.
	 * @param string $type   'access' or 'refresh'.
	 * @param string $prefix Expected prefix.
	 * @return array|false
	 */
	private function find_token( $token, $type, $prefix ) {
		global $wpdb;

		if ( ! is_string( $token ) || 0 !== strpos( $token, $prefix ) ) {
			return false;
		}

		$hash = hash( 'sha256', $token );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; token lookup must not be cached.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s AND token_type = %s', self::tokens_table(), $hash, $type ),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return false;
		}

		if ( ! hash_equals( (string) $row['token_hash'], $hash ) ) {
			return false;
		}

		if ( ! empty( $row['is_revoked'] ) ) {
			return false;
		}

		if ( strtotime( $row['expires_at'] . ' UTC' ) < time() ) {
			return false;
		}

		return $row;
	}

	/**
	 * Rotate a refresh token, revoking the old pair.
	 *
	 * @since 1.1.0
	 *
	 * @param array $row Refresh token row.
	 * @return array|\WP_Error
	 */
	public function rotate( array $row ) {
		$this->revoke_by_code( (int) $row['code_id'], (int) $row['id'] );

		// Revoke the presented refresh token itself.
		$this->revoke_row( (int) $row['id'] );

		return $this->issue_tokens(
			array(
				'client_id' => $row['client_id'],
				'user_id'   => (int) $row['user_id'],
				'scope'     => $row['scope'],
				'read_only' => ! empty( $row['read_only'] ),
				'code_id'   => (int) $row['code_id'],
			)
		);
	}

	/**
	 * Revoke a token by its plaintext value.
	 *
	 * @since 1.1.0
	 *
	 * @param string $token     Plaintext token.
	 * @param string $client_id Client id that must own the token.
	 * @return bool
	 */
	public function revoke( $token, $client_id ) {
		global $wpdb;

		if ( ! is_string( $token ) || '' === $token ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		return (bool) $wpdb->update(
			self::tokens_table(),
			array( 'is_revoked' => 1 ),
			array(
				'token_hash' => hash( 'sha256', $token ),
				'client_id'  => (string) $client_id,
			),
			array( '%d' ),
			array( '%s', '%s' )
		);
	}

	/**
	 * Revoke one token row.
	 *
	 * @since 1.1.0
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	private function revoke_row( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$wpdb->update( self::tokens_table(), array( 'is_revoked' => 1 ), array( 'id' => absint( $id ) ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Revoke every token descended from one authorization code.
	 *
	 * @since 1.1.0
	 *
	 * @param int $code_id Authorization code id.
	 * @param int $except  Optional row id to leave untouched.
	 * @return void
	 */
	private function revoke_by_code( $code_id, $except = 0 ) {
		global $wpdb;

		$code_id = absint( $code_id );
		if ( 0 === $code_id ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; bulk revocation.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET is_revoked = 1 WHERE code_id = %d AND id <> %d',
				self::tokens_table(),
				$code_id,
				absint( $except )
			)
		);
	}

	/**
	 * Revoke every token issued to a user, optionally for one client only.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $user_id   User id.
	 * @param string $client_id Optional client id.
	 * @return void
	 */
	public function revoke_for_user( $user_id, $client_id = '' ) {
		global $wpdb;

		if ( '' === $client_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET is_revoked = 1 WHERE user_id = %d', self::tokens_table(), absint( $user_id ) ) );

			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET is_revoked = 1 WHERE user_id = %d AND client_id = %s',
				self::tokens_table(),
				absint( $user_id ),
				$client_id
			)
		);
	}

	/**
	 * Record that an access token was used.
	 *
	 * The admin screen lists grants from their refresh rows, because those
	 * outlive the hour-long access tokens, so stamping only the access row left
	 * "Last used" blank forever. Both rows of a grant share a code_id (rotation
	 * carries it over), so one throttled UPDATE stamps the access row and the
	 * grant's live refresh row together.
	 *
	 * @since 1.1.0
	 * @since 1.5.0 Also stamps the grant's live refresh token.
	 *
	 * @param int $id      Access token row id.
	 * @param int $code_id Authorization code id the grant came from. 0 stamps
	 *                     only the access row.
	 * @return void
	 */
	public function touch( $id, $code_id = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; throttled write.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET last_used_at = UTC_TIMESTAMP()
				 WHERE ( id = %d OR ( %d > 0 AND code_id = %d AND token_type = 'refresh' AND is_revoked = 0 ) )
				 AND ( last_used_at IS NULL OR last_used_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE) )",
				self::tokens_table(),
				absint( $id ),
				absint( $code_id ),
				absint( $code_id )
			)
		);
	}

	/**
	 * Delete expired codes and long-dead tokens.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function cleanup() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)', self::codes_table() ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)', self::tokens_table() ) );
	}

	/**
	 * List active grants for the admin screen.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public function active_grants() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin listing.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT client_id, user_id, scope, read_only, MAX(last_used_at) AS last_used_at, MAX(created_at) AS created_at
				 FROM %i
				 WHERE token_type = 'refresh' AND is_revoked = 0 AND expires_at > UTC_TIMESTAMP()
				 GROUP BY client_id, user_id, scope, read_only
				 ORDER BY created_at DESC
				 LIMIT 200",
				self::tokens_table()
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a client still holds full access for a user.
	 *
	 * @since 1.9.0
	 *
	 * @param string $client_id Client id.
	 * @param int    $user_id   User id.
	 * @return bool
	 */
	public function has_write_grant( $client_id, $user_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom OAuth table; must be current.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE client_id = %s AND user_id = %d AND token_type = 'refresh' AND is_revoked = 0 AND read_only = 0 AND scope LIKE %s AND expires_at > UTC_TIMESTAMP() LIMIT 1", self::tokens_table(), $client_id, absint( $user_id ), '%' . $wpdb->esc_like( Discovery::SCOPE_WRITE ) . '%' ) );
	}
}
