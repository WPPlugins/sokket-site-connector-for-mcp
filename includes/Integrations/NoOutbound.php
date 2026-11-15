<?php
/**
 * Outbound request guard.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Runs code from another plugin with every HTTP request refused.
 *
 * The readme promises this plugin makes no outbound requests. Its own code
 * never does, and integrations only call local code paths in other plugins,
 * but reading their code is not proof. This makes it a runtime fact: while the
 * callback runs, any request through the WordPress HTTP API is refused and the
 * call fails with `sokket_outbound_blocked`.
 *
 * @since 1.6.0
 */
final class NoOutbound {

	/**
	 * Nesting depth of run() calls.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Hosts of the requests refused during the outermost run.
	 *
	 * @var string[]
	 */
	private static $attempts = array();

	/**
	 * Run a callback with outbound HTTP refused.
	 *
	 * @since 1.6.0
	 *
	 * @param callable $callback Callback.
	 * @return mixed|\WP_Error The callback's return value, or an error when it tried to make a request.
	 */
	public static function run( callable $callback ) {
		if ( 0 === self::$depth ) {
			self::$attempts = array();
			add_filter( 'pre_http_request', array( __CLASS__, 'refuse' ), PHP_INT_MAX, 3 );
		}

		++self::$depth;

		try {
			$result = call_user_func( $callback );
		} finally {
			--self::$depth;

			if ( 0 === self::$depth ) {
				remove_filter( 'pre_http_request', array( __CLASS__, 'refuse' ), PHP_INT_MAX );
			}
		}

		if ( 0 === self::$depth && ! empty( self::$attempts ) ) {
			return new \WP_Error(
				'sokket_outbound_blocked',
				sprintf(
					/* translators: %s: comma separated host names. */
					__( 'The call was stopped because it tried to contact an external service (%s). This plugin never makes outbound requests.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', array_unique( self::$attempts ) )
				)
			);
		}

		return $result;
	}

	/**
	 * Hosts refused during the last run.
	 *
	 * @since 1.6.0
	 * @return string[]
	 */
	public static function attempts() {
		return self::$attempts;
	}

	/**
	 * Refuse a request.
	 *
	 * @since 1.6.0
	 *
	 * @param false|array|\WP_Error $pre  Short-circuit value.
	 * @param array                 $args Request arguments.
	 * @param string                $url  Request URL.
	 * @return \WP_Error
	 */
	public static function refuse( $pre, $args, $url ) {
		$host             = wp_parse_url( (string) $url, PHP_URL_HOST );
		self::$attempts[] = $host ? (string) $host : 'unknown';

		return new \WP_Error( 'sokket_outbound_blocked', __( 'Outbound requests are blocked while an MCP tool runs.', 'sokket-site-connector-for-mcp' ) );
	}
}
