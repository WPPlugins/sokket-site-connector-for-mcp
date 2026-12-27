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
	 * @since 1.6.0 Added `integrations` and `sensitive_wildcard`.
	 * @since 1.9.0 Added `approval_email`.
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'            => false,
			'oauth_enabled'      => false,
			'integrations'       => array(),
			'sensitive_wildcard' => false,
			'approval_email'     => '',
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
	 * The admin's choice for one integration, or null when never saved.
	 *
	 * @since 1.6.0
	 *
	 * @param string $id Integration id.
	 * @return bool|null
	 */
	public static function integration_choice( $id ) {
		$settings = self::all();
		$choices  = is_array( $settings['integrations'] ) ? $settings['integrations'] : array();

		return isset( $choices[ $id ] ) ? (bool) $choices[ $id ] : null;
	}

	/**
	 * Whether connections holding every tool (Application Passwords and full
	 * OAuth grants) may also use tools that return personal data.
	 *
	 * Off by default: those tools otherwise need a bearer token with the tool
	 * ticked by name.
	 *
	 * @since 1.6.0
	 * @return bool
	 */
	public static function sensitive_wildcard() {
		$settings = self::all();

		return ! empty( $settings['sensitive_wildcard'] );
	}

	/**
	 * Address that gets an email when a call waits for approval.
	 *
	 * @since 1.9.0
	 * @return string Empty when no email is wanted.
	 */
	public static function approval_email() {
		$settings = self::all();

		return is_string( $settings['approval_email'] ) ? $settings['approval_email'] : '';
	}

	/**
	 * Persist settings.
	 *
	 * Keys left out keep their stored value, so the integration toggles and
	 * the connection toggles can be saved from separate forms.
	 *
	 * @since 1.0.0
	 * @since 1.6.0 Partial saves keep the keys they leave out.
	 *
	 * @param array $settings Settings to save.
	 * @return void
	 */
	public static function save( array $settings ) {
		$clean = self::all();

		foreach ( array( 'enabled', 'oauth_enabled', 'sensitive_wildcard' ) as $flag ) {
			if ( array_key_exists( $flag, $settings ) ) {
				$clean[ $flag ] = ! empty( $settings[ $flag ] );
			}
		}

		if ( isset( $settings['approval_email'] ) ) {
			$clean['approval_email'] = sanitize_email( (string) $settings['approval_email'] );
		}

		if ( isset( $settings['integrations'] ) && is_array( $settings['integrations'] ) ) {
			$integrations = array();

			foreach ( $settings['integrations'] as $id => $on ) {
				$id = sanitize_key( (string) $id );

				if ( '' !== $id ) {
					$integrations[ $id ] = (bool) $on;
				}
			}

			$clean['integrations'] = $integrations;
		}

		update_option( self::OPTION, array_intersect_key( $clean, self::defaults() ) );
	}
}
