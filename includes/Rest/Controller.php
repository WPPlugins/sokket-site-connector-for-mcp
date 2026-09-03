<?php
/**
 * REST transport for the MCP endpoint.
 *
 * @package SOKKET
 */

namespace SOKKET\Rest;

use SOKKET\Auth\Authenticator;
use SOKKET\Mcp\Server;
use SOKKET\Mcp\Session;
use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Streamable HTTP transport: one REST route speaking JSON-RPC 2.0.
 *
 * @since 1.0.0
 */
class Controller {

	const REST_NAMESPACE = 'sokket/v1';
	const ROUTE          = '/mcp';
	const MAX_BODY_BYTES = 1048576; // 1 MB.
	const MAX_BATCH_SIZE = 10;

	/**
	 * MCP server.
	 *
	 * @var Server
	 */
	private $server;

	/**
	 * Authenticator.
	 *
	 * @var Authenticator
	 */
	private $authenticator;

	/**
	 * Session manager.
	 *
	 * @var Session
	 */
	private $session;

	/**
	 * Context of the authenticated request (set by the permission callback).
	 *
	 * @var array|null
	 */
	private $context = null;

	/**
	 * Constructor.
	 *
	 * @param Server        $server        MCP server.
	 * @param Authenticator $authenticator Authenticator.
	 */
	public function __construct( Server $server, Authenticator $authenticator ) {
		$this->server        = $server;
		$this->authenticator = $authenticator;
		$this->session       = new Session();
	}

	/**
	 * Register the MCP REST route.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_post' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle_get' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'handle_delete' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		add_filter( 'rest_request_after_callbacks', array( $this, 'convert_core_json_error' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'add_auth_challenge' ), 10, 3 );
	}

	/**
	 * Advertise the OAuth discovery document on unauthenticated requests.
	 *
	 * RFC 9728: a 401 from a protected resource carries a WWW-Authenticate
	 * header naming its metadata URL. This is how a client that was handed
	 * only the endpoint URL finds the authorization server.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_REST_Server   $server   Server instance.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function add_auth_challenge( $response, $server, $request ) {
		if ( ! $response instanceof \WP_REST_Response ) {
			return $response;
		}

		if ( '/' . self::REST_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $response;
		}

		if ( 401 !== $response->get_status() || ! Settings::is_oauth_enabled() ) {
			return $response;
		}

		$metadata = home_url( '/.well-known/oauth-protected-resource' );

		$response->header(
			'WWW-Authenticate',
			sprintf(
				'Bearer realm="%s", resource_metadata="%s"',
				esc_url_raw( home_url() ),
				esc_url_raw( $metadata )
			)
		);

		return $response;
	}

	/**
	 * Convert core's invalid-JSON REST error into a JSON-RPC parse error.
	 *
	 * WordPress rejects malformed JSON bodies before the route callback runs;
	 * MCP clients expect a JSON-RPC -32700 object instead.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed            $response Result to send.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function convert_core_json_error( $response, $handler, $request ) {
		if (
			is_wp_error( $response )
			&& 'rest_invalid_json' === $response->get_error_code()
			&& '/' . self::REST_NAMESPACE . self::ROUTE === $request->get_route()
		) {
			return $this->jsonrpc_response( JsonRpc::error( null, JsonRpc::PARSE_ERROR, 'Parse error' ), 400 );
		}

		return $response;
	}

	/**
	 * Permission callback: master toggle, origin validation, authentication.
	 *
	 * Runs before any request parsing.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_permission( \WP_REST_Request $request ) {
		if ( ! Settings::is_enabled() ) {
			return new \WP_Error(
				'sokket_disabled',
				__( 'The MCP server is disabled on this site.', 'sokket-site-connector-for-mcp' ),
				array( 'status' => 503 )
			);
		}

		// DNS-rebinding protection: browser-originated cross-site requests are
		// rejected. Native MCP clients do not send an Origin header.
		$origin = $request->get_header( 'origin' );
		if ( ! empty( $origin ) ) {
			$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
			$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );

			if ( empty( $origin_host ) || 0 !== strcasecmp( (string) $origin_host, (string) $site_host ) ) {
				return new \WP_Error(
					'sokket_invalid_origin',
					__( 'Cross-origin requests are not allowed.', 'sokket-site-connector-for-mcp' ),
					array( 'status' => 403 )
				);
			}
		}

		$context = $this->authenticator->authenticate( $request );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$this->context = $context;

		return true;
	}

	/**
	 * Handle POST: the JSON-RPC message channel.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_post( \WP_REST_Request $request ) {
		$context = is_array( $this->context ) ? $this->context : array();
		$body    = $request->get_body();

		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return $this->jsonrpc_response( JsonRpc::error( null, JsonRpc::INVALID_REQUEST, 'Request body too large' ), 400 );
		}

		// Validate an incoming session id before doing any other work.
		$session_id   = $request->get_header( 'mcp-session-id' );
		$session_data = null;
		if ( ! empty( $session_id ) ) {
			$session_data = $this->session->validate( $session_id );

			if ( false === $session_data ) {
				// Spec: unknown/expired session gets 404 so the client re-initializes.
				return new \WP_REST_Response( array( 'error' => 'Session not found' ), 404 );
			}
		}

		$parsed = JsonRpc::parse( $body );
		if ( is_wp_error( $parsed ) ) {
			return $this->jsonrpc_response( JsonRpc::from_wp_error( null, $parsed ), 400 );
		}

		// Batch handling: JSON-RPC batching was removed in protocol 2025-06-18.
		if ( isset( $parsed['batch'] ) ) {
			$protocol = is_array( $session_data ) && isset( $session_data['protocol_version'] ) ? $session_data['protocol_version'] : '';

			if ( '' !== $protocol && '2025-03-26' !== $protocol ) {
				return $this->jsonrpc_response( JsonRpc::error( null, JsonRpc::INVALID_REQUEST, 'JSON-RPC batching is not supported by this protocol version' ), 400 );
			}

			if ( count( $parsed['batch'] ) > self::MAX_BATCH_SIZE ) {
				return $this->jsonrpc_response( JsonRpc::error( null, JsonRpc::INVALID_REQUEST, 'Batch size exceeds the limit of ' . self::MAX_BATCH_SIZE ), 400 );
			}

			$responses = array();
			foreach ( $parsed['batch'] as $message ) {
				$response = $this->process_message( $message, $context );
				if ( null !== $response ) {
					$responses[] = $response;
				}
			}

			if ( array() === $responses ) {
				return new \WP_REST_Response( null, 202 );
			}

			return $this->jsonrpc_response( $responses, 200 );
		}

		$is_initialize = 'initialize' === $parsed['method'];
		$response      = $this->process_message( $parsed, $context );

		// Notification (including notifications/initialized): accepted, no body.
		if ( null === $response ) {
			return new \WP_REST_Response( null, 202 );
		}

		$rest_response = $this->jsonrpc_response( $response, 200 );

		// A successful initialize opens a session.
		if ( $is_initialize && isset( $response['result'] ) ) {
			$new_session = $this->session->create(
				isset( $context['token_id'] ) ? (int) $context['token_id'] : 0,
				isset( $context['user_id'] ) ? (int) $context['user_id'] : 0,
				$this->server->get_negotiated_version()
			);
			$rest_response->header( 'Mcp-Session-Id', $new_session );
		}

		return $rest_response;
	}

	/**
	 * Handle GET: SSE streams are not offered in this version.
	 *
	 * @since 1.0.0
	 * @return \WP_REST_Response
	 */
	public function handle_get() {
		// Spec: servers that do not offer an SSE stream return 405.
		$response = new \WP_REST_Response( array( 'error' => 'This server does not offer a server-initiated stream. Use POST.' ), 405 );
		$response->header( 'Allow', 'POST, DELETE' );

		return $response;
	}

	/**
	 * Handle DELETE: explicit session termination.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_delete( \WP_REST_Request $request ) {
		$session_id = $request->get_header( 'mcp-session-id' );

		if ( ! empty( $session_id ) ) {
			$this->session->destroy( $session_id );
		}

		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Process one normalized message through the server.
	 *
	 * @since 1.0.0
	 *
	 * @param array|\WP_Error $message Normalized message or per-item batch error.
	 * @param array           $context Request context.
	 * @return array|null JSON-RPC response object or null for notifications.
	 */
	private function process_message( $message, array $context ) {
		if ( is_wp_error( $message ) ) {
			return JsonRpc::from_wp_error( null, $message );
		}

		return $this->server->handle( $message, $context );
	}

	/**
	 * Wrap a JSON-RPC payload in a REST response.
	 *
	 * @since 1.0.0
	 *
	 * @param array $payload JSON-RPC response object or list of them.
	 * @param int   $status  HTTP status code.
	 * @return \WP_REST_Response
	 */
	private function jsonrpc_response( array $payload, $status ) {
		return new \WP_REST_Response( $payload, $status );
	}
}
