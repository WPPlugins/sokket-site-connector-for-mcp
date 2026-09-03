<?php
/**
 * OAuth discovery documents (RFC 9728 and RFC 8414).
 *
 * @package SOKKET
 */

namespace SOKKET\OAuth;

use SOKKET\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the .well-known metadata that lets a client configure itself
 * from the MCP endpoint URL alone.
 *
 * These documents must live at the host root, above the REST namespace,
 * so they are matched directly on `init` rather than registered as routes.
 *
 * @since 1.1.0
 */
class Discovery {

	const SCOPE_READ  = 'mcp:read';
	const SCOPE_WRITE = 'mcp:write';

	const AUTHORIZE_PATH = 'sokket-oauth/authorize';

	/**
	 * The issuer identifier for this site.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * The protected resource identifier (the MCP endpoint).
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function resource() {
		return rest_url( 'sokket/v1/mcp' );
	}

	/**
	 * Authorization endpoint URL.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function authorize_url() {
		return home_url( '/' . self::AUTHORIZE_PATH );
	}

	/**
	 * Token endpoint URL.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function token_url() {
		return rest_url( 'sokket/v1/oauth/token' );
	}

	/**
	 * Dynamic client registration endpoint URL.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function register_url() {
		return rest_url( 'sokket/v1/oauth/register' );
	}

	/**
	 * Token revocation endpoint URL.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	public static function revoke_url() {
		return rest_url( 'sokket/v1/oauth/revoke' );
	}

	/**
	 * All scopes this server understands.
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public static function scopes() {
		return array( self::SCOPE_READ, self::SCOPE_WRITE );
	}

	/**
	 * Hook the well-known routes.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'maybe_serve' ), 0 );
	}

	/**
	 * Serve a discovery document when the request matches one.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function maybe_serve() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri ) {
			return;
		}

		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || false === strpos( $path, '.well-known/' ) ) {
			return;
		}

		// RFC 9728 and RFC 8414 both allow the resource path to be appended,
		// so anything after the document name is matched and ignored.
		if ( preg_match( '#/\.well-known/oauth-protected-resource(/.*)?$#', $path ) ) {
			$this->send( self::protected_resource_metadata() );
		}

		if ( preg_match( '#/\.well-known/oauth-authorization-server(/.*)?$#', $path ) ) {
			$this->send( self::authorization_server_metadata() );
		}
	}

	/**
	 * Protected resource metadata (RFC 9728).
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public static function protected_resource_metadata() {
		return array(
			'resource'                 => self::resource(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => self::scopes(),
			'bearer_methods_supported' => array( 'header' ),
			'resource_documentation'   => 'https://wordpress.org/plugins/sokket-site-connector-for-mcp/',
		);
	}

	/**
	 * Authorization server metadata (RFC 8414).
	 *
	 * @since 1.1.0
	 * @return array
	 */
	public static function authorization_server_metadata() {
		return array(
			'issuer'                                     => self::issuer(),
			'authorization_endpoint'                     => self::authorize_url(),
			'token_endpoint'                             => self::token_url(),
			'registration_endpoint'                      => self::register_url(),
			'revocation_endpoint'                        => self::revoke_url(),
			'scopes_supported'                           => self::scopes(),
			'response_types_supported'                   => array( 'code' ),
			'grant_types_supported'                      => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'           => array( 'S256' ),
			'token_endpoint_auth_methods_supported'      => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'service_documentation'                      => 'https://wordpress.org/plugins/sokket-site-connector-for-mcp/',
		);
	}

	/**
	 * Emit a JSON discovery document and stop.
	 *
	 * @since 1.1.0
	 *
	 * @param array $document Document body.
	 * @return void
	 */
	private function send( array $document ) {
		if ( ! Settings::is_enabled() || ! Settings::is_oauth_enabled() ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( array( 'error' => 'not_found' ) );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'Access-Control-Allow-Origin: *' );
		echo wp_json_encode( $document );
		exit;
	}
}
