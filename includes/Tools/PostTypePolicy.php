<?php
/**
 * Post types the generic content tools stay away from.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which post types the generic post tools may read and write.
 *
 * `list_posts`, `get_post`, `create_post` and friends take any registered post
 * type. That is how block templates and patterns became readable before they
 * had tools of their own, but it also reaches post types that store data no
 * admin expects a content tool to touch:
 *
 * - Private: never read or written by the generic tools. WooCommerce orders
 *   on legacy storage are posts whose excerpt is the customer's note; coupons
 *   and webhooks hold codes and secrets; Image Generator templates are
 *   managed by their own API. A filter can add types, but this floor stays.
 * - Managed: readable, but written only through the tools built for them.
 *   A product written with wp_insert_post() skips WooCommerce's data store,
 *   so it has no price or stock and a stale lookup row: it saves fine and
 *   then never appears in the shop's filters.
 *
 * @since 1.6.0
 */
final class PostTypePolicy {

	/**
	 * Post types that are always private, whatever the filter returns.
	 */
	const PRIVATE_FLOOR = array(
		'shop_order',
		'shop_order_refund',
		'shop_order_placehold',
		'shop_coupon',
		'shop_webhook',
		'aimg_template',
		'oembed_cache',
		'user_request',
		'customize_changeset',
	);

	/**
	 * Post types the generic tools never touch.
	 *
	 * @since 1.6.0
	 * @return string[]
	 */
	public static function private_types() {
		/**
		 * Filters the post types the generic content tools refuse to read or write.
		 *
		 * Types can be added; the built-in floor (orders, refunds, coupons,
		 * webhooks, image templates, oEmbed cache, personal data requests and
		 * Customizer changesets) cannot be removed.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $types Post type names.
		 */
		$types = (array) apply_filters( 'sokket_private_post_types', self::PRIVATE_FLOOR );

		return array_values( array_unique( array_merge( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ), self::PRIVATE_FLOOR ) ) );
	}

	/**
	 * Post types the generic tools may read but not write, type => tool hint.
	 *
	 * @since 1.6.0
	 * @return array<string,string>
	 */
	public static function managed_types() {
		$types = array();

		if ( class_exists( 'WooCommerce' ) ) {
			$hint = __( 'Products are written through the WooCommerce tools (woocommerce_product_create, woocommerce_product_update, save_product_variation, set_product_gallery, update_stock), which keep prices, stock and the shop filters correct.', 'sokket-site-connector-for-mcp' );

			$types['product']           = $hint;
			$types['product_variation'] = $hint;
		}

		return $types;
	}

	/**
	 * Whether the generic tools may read posts of a type.
	 *
	 * @since 1.6.0
	 *
	 * @param string $post_type Post type.
	 * @return true|\WP_Error
	 */
	public static function check_read( $post_type ) {
		if ( in_array( $post_type, self::private_types(), true ) ) {
			return new \WP_Error(
				'sokket_post_type_private',
				__( 'This kind of content is not available through the general content tools.', 'sokket-site-connector-for-mcp' )
			);
		}

		return true;
	}

	/**
	 * Whether the generic tools may write posts of a type.
	 *
	 * @since 1.6.0
	 *
	 * @param string $post_type Post type.
	 * @return true|\WP_Error
	 */
	public static function check_write( $post_type ) {
		$readable = self::check_read( $post_type );

		if ( is_wp_error( $readable ) ) {
			return $readable;
		}

		$managed = self::managed_types();

		if ( isset( $managed[ $post_type ] ) ) {
			return new \WP_Error( 'sokket_post_type_managed', $managed[ $post_type ] );
		}

		return true;
	}
}
