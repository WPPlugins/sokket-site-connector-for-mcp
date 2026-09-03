<?php
/**
 * Plugin settings access.
 *
 * @package SOKKET
 */

namespace SOKKET;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around the sokket_settings option.
 *
 * @since 1.0.0
 */
final class Settings {

	const OPTION = 'sokket_settings';

	/**
	 * Get all settings merged with defaults.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function all() {
		$settings = get_option( self::OPTION, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::defaults() );
	}

	/**
	 * Default settings.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'       => false,
			'oauth_enabled' => false,
		);
	}

	/**
	 * Whether the MCP server is enabled.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = self::all();

		return ! empty( $settings['enabled'] );
	}

	/**
	 * Whether OAuth 2.1 authorization is offered.
	 *
	 * Requires the server itself to be enabled; the toggle alone is not enough.
	 *
	 * @since 1.1.0
	 * @return bool
	 */
	public static function is_oauth_enabled() {
		$settings = self::all();

		return ! empty( $settings['enabled'] ) && ! empty( $settings['oauth_enabled'] );
	}

	/**
	 * Persist settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Settings to save.
	 * @return void
	 */
	public static function save( array $settings ) {
		$clean = array(
			'enabled'       => ! empty( $settings['enabled'] ),
			'oauth_enabled' => ! empty( $settings['oauth_enabled'] ),
		);

		update_option( self::OPTION, $clean );
	}
}
