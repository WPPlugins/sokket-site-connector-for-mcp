<?php
/**
 * Checks a call without running it to the end.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

defined( 'ABSPATH' ) || exit;

/**
 * Validates the arguments of a call that has to wait for approval.
 *
 * A call must not reach the reviewer when it could never work. The arguments
 * are checked against the tool's schema first. Then this plugin's own tools run
 * their real code up to the first change: every database query that writes,
 * every upload, email and outbound request stops the run before it happens. So
 * a tool can't have checks that this class doesn't know about.
 *
 * Tools of other plugins never run here, because their code could change
 * something in a way this class can't stop. They may bring a `validate`
 * callback instead.
 *
 * @since 1.9.0
 */
final class Rehearsal {

	/**
	 * Whether the call got as far as changing something.
	 *
	 * @var bool
	 */
	private static $reached = false;

	/**
	 * Check a call.
	 *
	 * @since 1.9.0
	 *
	 * @param array $tool Tool definition.
	 * @param array $args Arguments.
	 * @return true|\WP_Error
	 */
	public static function check( array $tool, array $args ) {
		if ( ! empty( $tool['input_schema'] ) ) {
			$valid = rest_validate_value_from_schema( $args, $tool['input_schema'], 'arguments' );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}

		if ( isset( $tool['validate'] ) && is_callable( $tool['validate'] ) ) {
			$valid = call_user_func( $tool['validate'], $args );

			return is_wp_error( $valid ) ? $valid : true;
		}

		if ( ! isset( $tool['origin'] ) || ! in_array( $tool['origin'], array( 'core', 'integration' ), true ) ) {
			return true;
		}

		return self::run( $tool['callback'], $args );
	}

	/**
	 * Run a tool up to its first change.
	 *
	 * @param callable $callback Tool callback.
	 * @param array    $args     Arguments.
	 * @return true|\WP_Error
	 */
	private static function run( $callback, array $args ) {
		global $wp_filter, $wp_current_filter;

		self::$reached = false;
		$running       = $wp_current_filter;
		$hooks         = $wp_filter;
		$result        = true;

		// The run works on copies of all hooks. It can stop between switching a
		// filter off and on again, such as the ones that clean HTML, and later
		// calls of a batch must not notice.
		foreach ( $hooks as $name => $hook ) {
			$wp_filter[ $name ] = clone $hook; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		}

		add_filter( 'query', array( __CLASS__, 'watch_query' ), PHP_INT_MAX );

		foreach ( array( 'wp_upload_bits', 'pre_move_uploaded_file', 'pre_wp_mail', 'pre_http_request' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'halt' ), PHP_INT_MIN );
		}

		try {
			$result = call_user_func( $callback, $args );
		} catch ( Halt $e ) {
			$result = true;
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'sokket_tool_exception', __( 'The tool failed with an internal error.', 'sokket-site-connector-for-mcp' ) );
		} finally {
			// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back what was there before the run.
			$wp_filter         = $hooks;
			$wp_current_filter = $running;
			// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		// A tool may catch the exception and report it as its own error.
		return ! self::$reached && is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Stop at the first query that isn't a plain read.
	 *
	 * @since 1.9.0
	 *
	 * @param string $query SQL.
	 * @return string
	 */
	public static function watch_query( $query ) {
		if ( ! preg_match( '/^[\s(]*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|SET)\b/i', (string) $query ) ) {
			self::halt();
		}

		return $query;
	}

	/**
	 * Stop the run.
	 *
	 * @since 1.9.0
	 * @throws Halt Always.
	 */
	public static function halt() {
		self::$reached = true;

		throw new Halt();
	}
}
