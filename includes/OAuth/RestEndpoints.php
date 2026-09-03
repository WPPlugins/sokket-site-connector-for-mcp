<?php
/**
 * OAuth REST endpoints: registration, token, revocation.
 *
 * @package SOKKET
 */

namespace SOKKET\OAuth;

use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The machine-facing half of the OAuth server.
 *
 * These endpoints take no cookies and are deliberately public; each one
 * authenticates the client from the request itself.
 *
 * @since 1.1.0
 */
class RestEndpoints {

	const REST_NAMESPACE = 'sokket/v1';

	/**
	 * Registrations allowed per IP per hour.
	 */
	const REGISTER_LIMIT = 10;

	/**
	 * Client repository.
	 *
	 * @var ClientRepository
	 */
	private $clients;

	/**
	 * Token repository.
	 *
	 * @var TokenRepository
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param ClientRepository $clients Client repository.
	 * @param TokenRepository  $tokens  Token repository.
	 */
	public function __construct( ClientRepository $clients, TokenRepository $tokens ) {
		$this->clients = $clients;
		$this->tokens  = $tokens;
	}

	/**
	 * Register the OAuth routes.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function register_routes() {
		$public = '__return_true';

		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/register',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_register' ),
				'permission_callback' => $public,
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/token',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_token' ),
				'permission_callback' => $public,
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/oauth/revoke',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_revoke' ),
				'permission_callback' => $public,
			)
		);
	}

	/**
	 * Dynamic client registration (RFC 7591).
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_register( \WP_REST_Request $request ) {
		if ( ! $this->oauth_available() ) {
			return $this->error( 'invalid_request', __( 'OAuth is not enabled on this site.', 'sokket-site-connector-for-mcp' ), 404 );
		}

		if ( ! $this->allow_registration() ) {
			return $this->error( 'invalid_request', __( 'Registration rate limit exceeded. Try again later.', 'sokket-site-connector-for-mcp' ), 429 );
		}

		$uris = $request->get_param( 'redirect_uris' );
		if ( ! is_array( $uris ) || array() === $uris ) {
			return $this->error( 'invalid_redirect_uri', __( 'redirect_uris is required.', 'sokket-site-connector-for-mcp' ), 400 );
		}

		$auth_method  = (string) $request->get_param( 'token_endpoint_auth_method' );
		$confidential = ( '' !== $auth_method && 'none' !== $auth_method );

		$client = $this->clients->create(
			array(
				'client_name'   => (string) $request->get_param( 'client_name' ),
				'redirect_uris' => $uris,
				'confidential'  => $confidential,
				'created_by'    => 0,
			)
		);

		if ( is_wp_error( $client ) ) {
			return $this->error( 'invalid_redirect_uri', $client->get_error_message(), 400 );
		}

		$body = array(
			'client_id'                  => $client['client_id'],
			'client_id_issued_at'        => time(),
			'client_name'                => $client['client_name'],
			'redirect_uris'              => $client['redirect_uris'],
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $confidential ? 'client_secret_post' : 'none',
		);

		if ( $confidential ) {
			$body['client_secret']            = $client['client_secret'];
			$body['client_secret_expires_at'] = 0;
		}

		$response = new \WP_REST_Response( $body, 201 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Token endpoint: authorization_code and refresh_token grants.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_token( \WP_REST_Request $request ) {
		if ( ! $this->oauth_available() ) {
			return $this->error( 'invalid_request', __( 'OAuth is not enabled on this site.', 'sokket-site-connector-for-mcp' ), 404 );
		}

		$grant_type = (string) $request->get_param( 'grant_type' );
		$client     = $this->authenticate_client( $request );

		if ( is_wp_error( $client ) ) {
			return $this->error( 'invalid_client', $client->get_error_message(), 401 );
		}

		if ( 'authorization_code' === $grant_type ) {
			return $this->grant_authorization_code( $request, $client );
		}

		if ( 'refresh_token' === $grant_type ) {
			return $this->grant_refresh_token( $request, $client );
		}

		return $this->error( 'unsupported_grant_type', __( 'Unsupported grant_type.', 'sokket-site-connector-for-mcp' ), 400 );
	}

	/**
	 * Exchange an authorization code for tokens.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param array            $client  Authenticated client row.
	 * @return \WP_REST_Response
	 */
	private function grant_authorization_code( \WP_REST_Request $request, array $client ) {
		$code = $this->tokens->consume_code(
			(string) $request->get_param( 'code' ),
			$client['client_id'],
			(string) $request->get_param( 'redirect_uri' ),
			(string) $request->get_param( 'code_verifier' )
		);

		if ( is_wp_error( $code ) ) {
			return $this->error( $code->get_error_code(), $code->get_error_message(), 400 );
		}

		if ( ! get_userdata( (int) $code['user_id'] ) ) {
			return $this->error( 'invalid_grant', __( 'The approving user no longer exists.', 'sokket-site-connector-for-mcp' ), 400 );
		}

		$issued = $this->tokens->issue_tokens(
			array(
				'client_id' => $client['client_id'],
				'user_id'   => (int) $code['user_id'],
				'scope'     => $code['scope'],
				'read_only' => ! empty( $code['read_only'] ),
				'code_id'   => (int) $code['id'],
			)
		);

		if ( is_wp_error( $issued ) ) {
			return $this->error( 'server_error', $issued->get_error_message(), 500 );
		}

		$this->clients->touch( $client['client_id'] );

		return $this->token_response( $issued );
	}

	/**
	 * Exchange a refresh token, rotating it.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param array            $client  Authenticated client row.
	 * @return \WP_REST_Response
	 */
	private function grant_refresh_token( \WP_REST_Request $request, array $client ) {
		$row = $this->tokens->validate_refresh_token( (string) $request->get_param( 'refresh_token' ) );

		if ( ! $row ) {
			return $this->error( 'invalid_grant', __( 'The refresh token is invalid or expired.', 'sokket-site-connector-for-mcp' ), 400 );
		}

		if ( ! hash_equals( (string) $row['client_id'], (string) $client['client_id'] ) ) {
			return $this->error( 'invalid_grant', __( 'The refresh token belongs to a different client.', 'sokket-site-connector-for-mcp' ), 400 );
		}

		if ( ! get_userdata( (int) $row['user_id'] ) ) {
			return $this->error( 'invalid_grant', __( 'The approving user no longer exists.', 'sokket-site-connector-for-mcp' ), 400 );
		}

		$issued = $this->tokens->rotate( $row );

		if ( is_wp_error( $issued ) ) {
			return $this->error( 'server_error', $issued->get_error_message(), 500 );
		}

		$this->clients->touch( $client['client_id'] );

		return $this->token_response( $issued );
	}

	/**
	 * Token revocation (RFC 7009).
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_revoke( \WP_REST_Request $request ) {
		$client = $this->authenticate_client( $request );

		if ( is_wp_error( $client ) ) {
			return $this->error( 'invalid_client', $client->get_error_message(), 401 );
		}

		$this->tokens->revoke( (string) $request->get_param( 'token' ), $client['client_id'] );

		// The spec requires 200 whether or not the token existed.
		$response = new \WP_REST_Response( null, 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Authenticate the client from the request.
	 *
	 * Public clients present only a client_id and are accepted because every
	 * grant is additionally bound to PKCE.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error Client row.
	 */
	private function authenticate_client( \WP_REST_Request $request ) {
		$client_id = (string) $request->get_param( 'client_id' );
		$secret    = (string) $request->get_param( 'client_secret' );

		// HTTP Basic credentials take precedence when present.
		$header = (string) $request->get_header( 'authorization' );
		if ( 0 === stripos( $header, 'Basic ' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding HTTP Basic credentials as RFC 7617 defines them.
			$decoded = base64_decode( trim( substr( $header, 6 ) ), true );

			if ( is_string( $decoded ) && false !== strpos( $decoded, ':' ) ) {
				list( $basic_id, $basic_secret ) = explode( ':', $decoded, 2 );

				$client_id = rawurldecode( $basic_id );
				$secret    = rawurldecode( $basic_secret );
			}
		}

		if ( '' === $client_id ) {
			return new \WP_Error( 'invalid_client', __( 'client_id is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$client = $this->clients->get( $client_id );
		if ( ! $client ) {
			return new \WP_Error( 'invalid_client', __( 'Unknown client.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! empty( $client['is_confidential'] ) && ! $this->clients->verify_secret( $client, $secret ) ) {
			return new \WP_Error( 'invalid_client', __( 'Client authentication failed.', 'sokket-site-connector-for-mcp' ) );
		}

		return $client;
	}

	/**
	 * Build a successful token response.
	 *
	 * @since 1.1.0
	 *
	 * @param array $issued Issued token set.
	 * @return \WP_REST_Response
	 */
	private function token_response( array $issued ) {
		$response = new \WP_REST_Response(
			array(
				'access_token'  => $issued['access_token'],
				'token_type'    => 'Bearer',
				'expires_in'    => $issued['expires_in'],
				'refresh_token' => $issued['refresh_token'],
				'scope'         => $issued['scope'],
			),
			200
		);

		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * Build an OAuth-shaped error response.
	 *
	 * @since 1.1.0
	 *
	 * @param string $code        OAuth error code.
	 * @param string $description Human-readable description.
	 * @param int    $status      HTTP status.
	 * @return \WP_REST_Response
	 */
	private function error( $code, $description, $status ) {
		$response = new \WP_REST_Response(
			array(
				'error'             => $code,
				'error_description' => $description,
			),
			$status
		);

		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Whether OAuth is switched on.
	 *
	 * @since 1.1.0
	 * @return bool
	 */
	private function oauth_available() {
		return Settings::is_enabled() && Settings::is_oauth_enabled();
	}

	/**
	 * Throttle self-registration per IP.
	 *
	 * @since 1.1.0
	 * @return bool
	 */
	private function allow_registration() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'sokket_dcr_' . md5( $ip );

		$count = (int) get_transient( $key );
		if ( $count >= self::REGISTER_LIMIT ) {
			return false;
		}

		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		return true;
	}
}
