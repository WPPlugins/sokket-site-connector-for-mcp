<?php
/**
 * Integration registry.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Knows every supported integration and which of them are enabled.
 *
 * @since 1.6.0
 */
final class Manager {

	/**
	 * Integrations, cached for the request.
	 *
	 * @var Integration[]|null
	 */
	private static $integrations = null;

	/**
	 * Every supported integration, keyed by id, whether or not its plugin is active.
	 *
	 * @since 1.6.0
	 * @return Integration[]
	 */
	public static function all() {
		if ( null !== self::$integrations ) {
			return self::$integrations;
		}

		$list = array_merge(
			array(
				new ImageGenerator(),
				new WooCommerce(),
				new Seo(),
			),
			AbilityProvider::discover()
		);

		self::$integrations = array();

		foreach ( $list as $integration ) {
			if ( $integration instanceof Integration && ! isset( self::$integrations[ $integration->id() ] ) ) {
				self::$integrations[ $integration->id() ] = $integration;
			}
		}

		return self::$integrations;
	}

	/**
	 * Integrations whose plugin is active on this site, including ones that
	 * are too old or switched off. Those are the ones worth showing the admin.
	 *
	 * @since 1.6.0
	 * @return Integration[]
	 */
	public static function present() {
		return array_filter(
			self::all(),
			function ( $integration ) {
				return 'inactive' !== $integration->state();
			}
		);
	}

	/**
	 * One integration by id.
	 *
	 * @since 1.6.0
	 *
	 * @param string $id Integration id.
	 * @return Integration|null
	 */
	public static function get( $id ) {
		$all = self::all();

		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Tool definitions of every enabled integration.
	 *
	 * @since 1.6.0
	 * @return array[]
	 */
	public static function definitions() {
		$definitions = array();

		foreach ( self::all() as $integration ) {
			if ( $integration->is_enabled() ) {
				$definitions = array_merge( $definitions, (array) $integration->definitions() );
			}
		}

		return $definitions;
	}

	/**
	 * Group labels of every available integration.
	 *
	 * @since 1.6.0
	 * @return array<string,string>
	 */
	public static function group_labels() {
		$labels = array();

		foreach ( self::all() as $integration ) {
			if ( $integration->is_available() ) {
				$labels += (array) $integration->group_labels();
			}
		}

		return $labels;
	}

	/**
	 * Forget the cached list (tests, and after the settings change).
	 *
	 * @since 1.6.0
	 * @return void
	 */
	public static function reset() {
		self::$integrations = null;
	}
}
