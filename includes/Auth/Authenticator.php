<?php
/**
 * Request authentication.
 *
 * @package SOKKET
 */

namespace SOKKET\Auth;

use SOKKET\OAuth\ClientRepository;
use SOKKET\OAuth\TokenRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates MCP requests via bearer token or Application Password.
 *
 * @since 1.0.0
 */
class Authenticator {

	/**
	 * Token manager.
	 *
	 * @var TokenManager
	 */
	private $tokens;

	/**
	 * OAuth token repository.
	 *
	 * @var TokenRepository
	 */
	private $oauth_tokens;

	/**
	 * Constructor.
	 *
	 * @param TokenManager         $tokens       Token manager.
	 * @param TokenRepository|null $oauth_tokens OAuth token repository.
	 */
	public function __construct( TokenManager $tokens, TokenRepository $oauth_tokens = null ) {
		$this->tokens       = $tokens;
		$this->oauth_tokens = $oauth_tokens ? $oauth_tokens : new TokenRepository();
	}

	/**
	 * Authenticate a REST request.
	 *
	 * On success the current user is switched to the authenticated user and
	 * a request context describing the granted permissions is returned.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error Context array or WP_Error with an HTTP status.
	 */
	public function authenticate( \WP_REST_Request $request ) {
		$bearer = $this->get_bearer_token( $request );

		if ( null !== $bearer ) {
			// OAuth access tokens carry their own prefix and are checked first,
			// since they share the plugin-wide sokket_ namespace.
			if ( 0 === strpos( $bearer, TokenRepository::ACCESS_PREFIX ) ) {
				return $this->authenticate_oauth( $bearer );
			}

			return $this->authenticate_bearer( $bearer );
		}

		// Application Password path: WordPress core has already authenticated
		// the user via Basic auth before REST dispatch.
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			$limited = $this->check_rate_limit( 'user_' . $user_id );
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}

			// An Application Password is the user's own full-account credential
			// issued from their WordPress profile, so it carries the same
			// ceiling their wp-admin session would: every tool, writes included.
			return array(
				'auth'          => 'application_password',
				'user_id'       => $user_id,
				'token_id'      => 0,
				'allowed_tools' => array( '*' ),
				'read_only'     => false,
			);
		}

		return new \WP_Error(
			'sokket_unauthorized',
			__( 'Authentication required. Provide a bearer token or an Application Password.', 'sokket-site-connector-for-mcp' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Authenticate an OAuth 2.1 access token.
	 *
	 * The granted scope maps onto the same read-only ceiling the manual
	 * tokens use, so PermissionGuard treats both identically.
	 *
	 * @since 1.1.0
	 *
	 * @param string $access_token Plaintext access token.
	 * @return array|\WP_Error
	 */
	private function authenticate_oauth( $access_token ) {
		if ( ! \SOKKET\Settings::is_oauth_enabled() ) {
			return new \WP_Error(
				'sokket_oauth_disabled',
				__( 'OAuth connections are disabled on this site.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 401 )
			);
		}

		$row = $this->oauth_tokens->validate_access_token( $access_token );

		if ( false === $row ) {
			return new \WP_Error(
				'sokket_invalid_token',
				__( 'The access token is invalid, expired, or revoked.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 401 )
			);
		}

		$user = get_userdata( (int) $row['user_id'] );
		if ( ! $user ) {
			return new \WP_Error(
				'sokket_invalid_token_user',
				__( 'The user bound to this connection no longer exists.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 401 )
			);
		}

		$limited = $this->check_rate_limit( 'oauth_' . (int) $row['id'] );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		wp_set_current_user( $user->ID );
		$this->oauth_tokens->touch( (int) $row['id'], isset( $row['code_id'] ) ? (int) $row['code_id'] : 0 );

		// A grant without the write scope is read-only regardless of the
		// stored flag; the two are set together but the scope is canonical.
		$read_only = ! empty( $row['read_only'] )
			|| false === strpos( (string) $row['scope'], \SOKKET\OAuth\Discovery::SCOPE_WRITE );

		return self::oauth_context( (string) $row['client_id'], $user->ID, $read_only );
	}

	/**
	 * Context of an OAuth connection.
	 *
	 * Full access reaches every tool the administrator left on for the client;
	 * capabilities remain the real limit.
	 *
	 * @param string $client_id Client id.
	 * @param int    $user_id   User id.
	 * @param bool   $read_only Whether write tools are blocked.
	 * @return array
	 */
	private static function oauth_context( $client_id, $user_id, $read_only ) {
		$client = ( new ClientRepository() )->get( $client_id );

		return array(
			'auth'          => 'oauth',
			'user_id'       => $user_id,
			'token_id'      => 0,
			'client_id'     => $client_id,
			'allowed_tools' => array( '*' ),
			'tool_modes'    => $client ? ToolModes::of_client( $client ) : array(),
			'read_only'     => $read_only,
		);
	}

	/**
	 * Context of a bearer token.
	 *
	 * @param array $row Token row.
	 * @return array
	 */
	private static function token_context( array $row ) {
		return array(
			'auth'           => 'token',
			'user_id'        => (int) $row['wp_user_id'],
			'token_id'       => (int) $row['id'],
			'allowed_tools'  => TokenManager::allowed_tools( $row ),
			'approval_tools' => TokenManager::approval_tools( $row ),
			'read_only'      => ! empty( $row['read_only'] ),
		);
	}

	/**
	 * What a connection may do at this moment, without a request from it.
	 *
	 * @since 1.9.0
	 *
	 * @param string $connection Connection key, see ChangeStore::connection().
	 * @return array|null Request context, null when the connection was revoked.
	 */
	public function context_for( $connection ) {
		list( $type, $id, $user_id ) = array_pad( explode( ':', $connection, 3 ), 3, '' );

		if ( 'token' === $type ) {
			$row = $this->tokens->get( (int) $id );

			return $row && ! empty( $row['is_active'] ) && get_userdata( (int) $row['wp_user_id'] ) ? self::token_context( $row ) : null;
		}

		if ( 'oauth' === $type && \SOKKET\Settings::is_oauth_enabled() && get_userdata( (int) $user_id ) && $this->oauth_tokens->has_write_grant( $id, (int) $user_id ) ) {
			return self::oauth_context( $id, (int) $user_id, false );
		}

		return null;
	}

	/**
	 * Authenticate a plaintext bearer token.
	 *
	 * @since 1.0.0
	 *
	 * @param string $bearer Plaintext bearer token.
	 * @return array|\WP_Error
	 */
	private function authenticate_bearer( $bearer ) {
		$row = $this->tokens->validate( $bearer );

		if ( false === $row ) {
			return new \WP_Error(
				'sokket_invalid_token',
				__( 'Invalid or revoked token.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 401 )
			);
		}

		$user = get_userdata( (int) $row['wp_user_id'] );
		if ( ! $user ) {
			return new \WP_Error(
				'sokket_invalid_token_user',
				__( 'The user bound to this token no longer exists.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 401 )
			);
		}

		$limited = $this->check_rate_limit( 'token_' . (int) $row['id'] );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		wp_set_current_user( $user->ID );
		$this->tokens->touch( (int) $row['id'] );

		return self::token_context( $row );
	}

	/**
	 * Extract the bearer token from the Authorization header.
	 *
	 * Falls back to getallheaders() because some Apache/FastCGI setups strip
	 * the Authorization header before PHP sees it in $_SERVER.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string|null Plaintext token, or null when no bearer header is present.
	 */
	private function get_bearer_token( \WP_REST_Request $request ) {
		$header = $request->get_header( 'authorization' );

		if ( empty( $header ) && function_exists( 'getallheaders' ) ) {
			$all = getallheaders();
			if ( is_array( $all ) ) {
				foreach ( $all as $name => $value ) {
					if ( 0 === strcasecmp( (string) $name, 'Authorization' ) ) {
						$header = $value;
						break;
					}
				}
			}
		}

		if ( ! is_string( $header ) || 0 !== stripos( $header, 'Bearer ' ) ) {
			return null;
		}

		$token = trim( substr( $header, 7 ) );

		// Only treat our own token format as bearer auth; other Bearer values
		// (for example from another auth plugin) are left to their own handlers.
		if ( 0 !== strpos( $token, TokenManager::TOKEN_PREFIX ) ) {
			return null;
		}

		return $token;
	}

	/**
	 * Sliding one-minute rate limit per credential.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Credential cache key.
	 * @return true|\WP_Error
	 */
	private function check_rate_limit( $key ) {
		/**
		 * Filters the maximum number of MCP requests per minute per credential.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max_requests Maximum requests per minute. Default 120.
		 */
		$max = (int) apply_filters( 'sokket_rate_limit_per_minute', 120 );

		if ( $max < 1 ) {
			return true;
		}

		$transient = 'sokket_rl_' . md5( $key );
		$count     = (int) get_transient( $transient );

		if ( $count >= $max ) {
			return new \WP_Error(
				'sokket_rate_limited',
				__( 'Rate limit exceeded. Try again in a minute.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $transient, $count + 1, MINUTE_IN_SECONDS );

		return true;
	}
}
