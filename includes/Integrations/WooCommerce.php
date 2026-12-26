<?php
/**
 * WooCommerce integration.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Catalog tools for what WooCommerce's own abilities do not cover.
 *
 * WooCommerce publishes product and order abilities (bridged by
 * AbilityProvider as `woocommerce_*` tools): simple product create, update,
 * delete and query, and order query, notes and status. This class adds the
 * rest of a catalog an agent needs: the store's units and pages, product
 * images and galleries, bulk stock, attributes, and variations.
 *
 * Everything goes through the WooCommerce CRUD classes, never raw post meta,
 * so lookup tables, transients and variable-product price ranges stay right.
 * No tool here touches orders, customers, payments or coupons.
 *
 * @since 1.6.0
 */
final class WooCommerce extends Integration {

	/**
	 * Most items in one update_stock call.
	 */
	const MAX_STOCK_ITEMS = 100;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'WooCommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Store profile, sales and stock reports, product images and galleries, bulk stock, attributes and variations. Product create/update, orders, customers and coupons come from the WooCommerce abilities below.', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version() {
		return defined( 'WC_VERSION' ) && class_exists( 'WooCommerce' ) ? (string) WC_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function required_version() {
		return '8.0';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group_labels() {
		return array( 'woocommerce' => 'WooCommerce' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function definitions() {
		$product_id = array(
			'type'        => 'integer',
			'description' => 'Product id.',
		);
		$price      = array(
			'type'        => 'string',
			'description' => 'Decimal price without currency symbol, e.g. "19.99". Empty string clears it.',
		);

		$definitions = array(
			array(
				'name'        => 'get_store_profile',
				'description' => 'Get the WooCommerce store setup: currency and how prices are formatted, weight and dimension units, tax display, store page ids (shop, cart, checkout, my account), product types, global attributes, and whether the cart/checkout pages use blocks. Read this before writing prices or designing store pages.',
				'capability'  => 'edit_products',
				'is_write'    => false,
				'group'       => 'woocommerce',
				'callback'    => array( __CLASS__, 'get_store_profile' ),
			),
			array(
				'name'         => 'set_product_gallery',
				'description'  => 'Set a product\'s main image and/or its ordered gallery images from Media Library attachment ids. image_id 0 removes the main image; gallery_ids replaces the gallery ([] clears it).',
				'capability'   => 'edit_products',
				'is_write'     => true,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'set_product_gallery' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'product_id' ),
					'properties' => array(
						'product_id'  => $product_id,
						'image_id'    => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'gallery_ids' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => 50,
						),
					),
				),
			),
			array(
				'name'         => 'update_stock',
				'description'  => 'Set or adjust stock for up to 100 products or variations at once, by id or SKU. Each item: quantity (set), adjust (add or subtract), and/or stock_status. Everything is validated first; one bad item writes nothing.',
				'capability'   => 'edit_products',
				'is_write'     => true,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'update_stock' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'items' ),
					'properties' => array(
						'items' => array(
							'type'     => 'array',
							'maxItems' => self::MAX_STOCK_ITEMS,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'id'           => array( 'type' => 'integer' ),
									'sku'          => array( 'type' => 'string' ),
									'quantity'     => array( 'type' => 'integer' ),
									'adjust'       => array( 'type' => 'integer' ),
									'stock_status' => array(
										'type' => 'string',
										'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
									),
								),
							),
						),
					),
				),
			),
			array(
				'name'         => 'list_product_attributes',
				'description'  => 'List the store\'s global product attributes (e.g. Color, Size) with their taxonomy (pa_color) and terms. Use the taxonomy and term names in set_product_attributes and save_product_variation.',
				'capability'   => 'edit_products',
				'is_write'     => false,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'list_product_attributes' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'with_terms' => array(
							'type'        => 'boolean',
							'description' => 'Include up to 100 terms per attribute. Default true.',
						),
					),
				),
			),
			array(
				'name'         => 'create_product_attribute',
				'description'  => 'Create a global product attribute (e.g. "Color") and optionally its terms (e.g. ["Red","Blue"]). Existing terms are reused.',
				'capability'   => 'manage_product_terms',
				'is_write'     => true,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'create_product_attribute' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'name' ),
					'properties' => array(
						'name'  => array( 'type' => 'string' ),
						'terms' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'string' ),
							'maxItems' => 100,
						),
					),
				),
			),
			array(
				'name'         => 'set_product_attributes',
				'description'  => 'Replace a product\'s attributes. Each attribute is either global (taxonomy: "pa_color", options: term names) or custom (name: "Material", options: values). Set variation: true on attributes used for variations. type: "variable" converts the product into a variable product first, so save_product_variation can add variations.',
				'capability'   => 'edit_products',
				'is_write'     => true,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'set_product_attributes' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'product_id', 'attributes' ),
					'properties' => array(
						'product_id' => $product_id,
						'type'       => array(
							'type'        => 'string',
							'enum'        => array( 'simple', 'variable' ),
							'description' => 'Change the product type. Optional.',
						),
						'attributes' => array(
							'type'     => 'array',
							'maxItems' => 20,
							'items'    => array(
								'type'       => 'object',
								'required'   => array( 'options' ),
								'properties' => array(
									'taxonomy'  => array( 'type' => 'string' ),
									'name'      => array( 'type' => 'string' ),
									'options'   => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'visible'   => array( 'type' => 'boolean' ),
									'variation' => array( 'type' => 'boolean' ),
								),
							),
						),
					),
				),
			),
			array(
				'name'         => 'list_product_variations',
				'description'  => 'List the variations of a variable product with their attributes, prices, SKU, stock and image.',
				'capability'   => 'edit_products',
				'is_write'     => false,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'list_product_variations' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'product_id' ),
					'properties' => array( 'product_id' => $product_id ),
				),
			),
			array(
				'name'         => 'save_product_variation',
				'description'  => 'Create a variation of a variable product (omit variation_id) or update one. attributes maps each variation attribute to a value: {"pa_color": "Red", "Material": "Cotton"}; use "" for "any". The parent\'s price range is resynced afterwards.',
				'capability'   => 'edit_products',
				'is_write'     => true,
				'group'        => 'woocommerce',
				'callback'     => array( __CLASS__, 'save_product_variation' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'product_id' ),
					'properties' => array(
						'product_id'     => $product_id,
						'variation_id'   => array( 'type' => 'integer' ),
						'attributes'     => array(
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'string' ),
						),
						'regular_price'  => $price,
						'sale_price'     => $price,
						'sku'            => array( 'type' => 'string' ),
						'manage_stock'   => array( 'type' => 'boolean' ),
						'stock_quantity' => array( 'type' => 'integer' ),
						'stock_status'   => array(
							'type' => 'string',
							'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
						),
						'image_id'       => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'description'    => array( 'type' => 'string' ),
						'status'         => array(
							'type' => 'string',
							'enum' => array( 'publish', 'private' ),
						),
					),
				),
			),
		);

		return array_merge( $definitions, StoreReports::definitions() );
	}

	/**
	 * Tool: get_store_profile.
	 *
	 * @since 1.6.0
	 * @return array
	 */
	public static function get_store_profile() {
		$pages = array();

		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $page ) {
			$id             = (int) wc_get_page_id( $page );
			$pages[ $page ] = $id > 0 ? array(
				'id'   => $id,
				'link' => get_permalink( $id ),
			) : null;
		}

		$blocks = array(
			'cart'     => $pages['cart'] ? has_block( 'woocommerce/cart', $pages['cart']['id'] ) : false,
			'checkout' => $pages['checkout'] ? has_block( 'woocommerce/checkout', $pages['checkout']['id'] ) : false,
		);

		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		return array(
			'currency'          => array(
				'code'               => get_woocommerce_currency(),
				'symbol'             => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'           => get_option( 'woocommerce_currency_pos' ),
				'decimals'           => wc_get_price_decimals(),
				'decimal_separator'  => wc_get_price_decimal_separator(),
				'thousand_separator' => wc_get_price_thousand_separator(),
			),
			'units'             => array(
				'weight'    => get_option( 'woocommerce_weight_unit' ),
				'dimension' => get_option( 'woocommerce_dimension_unit' ),
			),
			'taxes'             => array(
				'enabled'            => wc_tax_enabled(),
				'prices_include_tax' => wc_prices_include_tax(),
				'display_shop'       => get_option( 'woocommerce_tax_display_shop' ),
			),
			'stock_management'  => 'yes' === get_option( 'woocommerce_manage_stock' ),
			'pages'             => $pages,
			'block_cart'        => $blocks['cart'],
			'block_checkout'    => $blocks['checkout'],
			'product_types'     => wc_get_product_types(),
			'attributes'        => wp_list_pluck( self::attribute_rows(), 'taxonomy' ),
			'product_count'     => (int) wp_count_posts( 'product' )->publish,
			'order_storage'     => $hpos ? 'hpos' : 'posts',
			'woocommerce'       => WC_VERSION,
			'abilities_enabled' => ( function () {
				$provider = Manager::get( 'abilities-woocommerce' );

				return $provider ? $provider->is_enabled() : false;
			} )(),
		);
	}

	/**
	 * Load a product the current user may edit.
	 *
	 * @param mixed $product_id Product id.
	 * @return \WC_Product|\WP_Error
	 */
	private static function editable_product( $product_id ) {
		$product = wc_get_product( absint( $product_id ) );

		if ( ! $product ) {
			return new \WP_Error( 'sokket_product_not_found', __( 'Product not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$check = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();

		if ( ! current_user_can( 'edit_post', $check ) ) {
			return new \WP_Error( 'sokket_product_forbidden', __( 'You are not allowed to edit this product.', 'sokket-site-connector-for-mcp' ) );
		}

		return $product;
	}

	/**
	 * Whether an id is an image attachment the user may use.
	 *
	 * @param int $id Attachment id.
	 * @return bool
	 */
	private static function usable_image( $id ) {
		return $id > 0 && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id );
	}

	/**
	 * Tool: set_product_gallery.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function set_product_gallery( array $args ) {
		$product = self::editable_product( isset( $args['product_id'] ) ? $args['product_id'] : 0 );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( ! isset( $args['image_id'] ) && ! isset( $args['gallery_ids'] ) ) {
			return new \WP_Error( 'sokket_nothing_to_do', __( 'Give image_id, gallery_ids, or both.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( isset( $args['image_id'] ) ) {
			$image = absint( $args['image_id'] );

			if ( $image && ! self::usable_image( $image ) ) {
				return new \WP_Error( 'sokket_not_an_image', __( 'image_id is not an image in the Media Library.', 'sokket-site-connector-for-mcp' ) );
			}

			$product->set_image_id( $image );
		}

		if ( isset( $args['gallery_ids'] ) ) {
			$gallery = array_values( array_unique( array_map( 'absint', (array) $args['gallery_ids'] ) ) );

			foreach ( $gallery as $id ) {
				if ( ! self::usable_image( $id ) ) {
					/* translators: %d: attachment id. */
					return new \WP_Error( 'sokket_not_an_image', sprintf( __( 'Gallery item %d is not an image in the Media Library.', 'sokket-site-connector-for-mcp' ), $id ) );
				}
			}

			$product->set_gallery_image_ids( $gallery );
		}

		$product->save();

		return array(
			'id'          => $product->get_id(),
			'image_id'    => (int) $product->get_image_id(),
			'gallery_ids' => array_map( 'intval', $product->get_gallery_image_ids() ),
		);
	}

	/**
	 * Tool: update_stock.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_stock( array $args ) {
		$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();

		if ( empty( $items ) || count( $items ) > self::MAX_STOCK_ITEMS ) {
			/* translators: %d: maximum items. */
			return new \WP_Error( 'sokket_invalid_items', sprintf( __( 'Give between 1 and %d items.', 'sokket-site-connector-for-mcp' ), self::MAX_STOCK_ITEMS ) );
		}

		$plan = array();

		// Validate everything before writing anything.
		foreach ( $items as $n => $item ) {
			$item = is_array( $item ) ? $item : array();
			$id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

			if ( ! $id && ! empty( $item['sku'] ) ) {
				$id = (int) wc_get_product_id_by_sku( sanitize_text_field( (string) $item['sku'] ) );
			}

			$product = self::editable_product( $id );

			if ( is_wp_error( $product ) ) {
				/* translators: 1: item number, 2: error message. */
				return new \WP_Error( $product->get_error_code(), sprintf( __( 'Item %1$d: %2$s', 'sokket-site-connector-for-mcp' ), $n + 1, $product->get_error_message() ) );
			}

			if ( isset( $item['quantity'] ) && isset( $item['adjust'] ) ) {
				/* translators: %d: item number. */
				return new \WP_Error( 'sokket_invalid_items', sprintf( __( 'Item %d: give quantity or adjust, not both.', 'sokket-site-connector-for-mcp' ), $n + 1 ) );
			}

			if ( ! isset( $item['quantity'] ) && ! isset( $item['adjust'] ) && empty( $item['stock_status'] ) ) {
				/* translators: %d: item number. */
				return new \WP_Error( 'sokket_invalid_items', sprintf( __( 'Item %d: nothing to change.', 'sokket-site-connector-for-mcp' ), $n + 1 ) );
			}

			if ( ! empty( $item['stock_status'] ) && ! in_array( $item['stock_status'], array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				/* translators: %d: item number. */
				return new \WP_Error( 'sokket_invalid_items', sprintf( __( 'Item %d: stock_status must be instock, outofstock or onbackorder.', 'sokket-site-connector-for-mcp' ), $n + 1 ) );
			}

			$plan[] = array( $product, $item );
		}

		$results = array();

		foreach ( $plan as $step ) {
			list( $product, $item ) = $step;

			if ( isset( $item['quantity'] ) || isset( $item['adjust'] ) ) {
				if ( ! $product->get_manage_stock() ) {
					$product->set_manage_stock( true );
					$product->save();
				}

				if ( isset( $item['quantity'] ) ) {
					wc_update_product_stock( $product, (int) $item['quantity'], 'set' );
				} else {
					wc_update_product_stock( $product, abs( (int) $item['adjust'] ), (int) $item['adjust'] < 0 ? 'decrease' : 'increase' );
				}
			}

			if ( ! empty( $item['stock_status'] ) ) {
				$product = wc_get_product( $product->get_id() );
				$product->set_stock_status( $item['stock_status'] );
				$product->save();
			}

			$fresh     = wc_get_product( $product->get_id() );
			$results[] = array(
				'id'             => $fresh->get_id(),
				'sku'            => $fresh->get_sku(),
				'stock_quantity' => $fresh->get_stock_quantity(),
				'stock_status'   => $fresh->get_stock_status(),
			);
		}

		return array(
			'updated' => $results,
			'count'   => count( $results ),
		);
	}

	/**
	 * Global attribute rows.
	 *
	 * @return array[]
	 */
	private static function attribute_rows() {
		$rows = array();

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$rows[] = array(
				'id'       => (int) $attribute->attribute_id,
				'name'     => $attribute->attribute_label,
				'slug'     => $attribute->attribute_name,
				'taxonomy' => wc_attribute_taxonomy_name( $attribute->attribute_name ),
			);
		}

		return $rows;
	}

	/**
	 * Tool: list_product_attributes.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array
	 */
	public static function list_product_attributes( array $args ) {
		$with_terms = ! isset( $args['with_terms'] ) || ! empty( $args['with_terms'] );
		$rows       = self::attribute_rows();

		if ( $with_terms ) {
			foreach ( $rows as &$row ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $row['taxonomy'],
						'hide_empty' => false,
						'number'     => 100,
					)
				);

				$row['terms'] = is_wp_error( $terms ) ? array() : array_map(
					function ( $term ) {
						return array(
							'id'   => (int) $term->term_id,
							'name' => $term->name,
							'slug' => $term->slug,
						);
					},
					$terms
				);
			}
			unset( $row );
		}

		return array( 'attributes' => $rows );
	}

	/**
	 * Tool: create_product_attribute.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function create_product_attribute( array $args ) {
		$name = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';

		if ( '' === $name ) {
			return new \WP_Error( 'sokket_missing_name', __( 'An attribute name is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$slug     = wc_sanitize_taxonomy_name( $name );
		$existing = wc_attribute_taxonomy_id_by_name( $slug );
		$id       = $existing ? $existing : wc_create_attribute(
			array(
				'name' => $name,
				'slug' => $slug,
			)
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$taxonomy = wc_attribute_taxonomy_name( $slug );

		// A taxonomy created in this request is not registered until the next one.
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, array( 'product' ), array( 'hierarchical' => false ) );
		}

		$terms = array();

		foreach ( isset( $args['terms'] ) ? (array) $args['terms'] : array() as $term ) {
			$term = sanitize_text_field( (string) $term );

			if ( '' === $term ) {
				continue;
			}

			$found = term_exists( $term, $taxonomy );
			$found = $found ? $found : wp_insert_term( $term, $taxonomy );

			if ( ! is_wp_error( $found ) ) {
				$terms[] = array(
					'id'   => (int) $found['term_id'],
					'name' => $term,
				);
			}
		}

		return array(
			'id'       => (int) $id,
			'name'     => $name,
			'taxonomy' => $taxonomy,
			'existed'  => (bool) $existing,
			'terms'    => $terms,
		);
	}

	/**
	 * Tool: set_product_attributes.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function set_product_attributes( array $args ) {
		$product = self::editable_product( isset( $args['product_id'] ) ? $args['product_id'] : 0 );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( $product->is_type( 'variation' ) ) {
			return new \WP_Error( 'sokket_invalid_product', __( 'Set attributes on the parent product, not a variation.', 'sokket-site-connector-for-mcp' ) );
		}

		$attributes = array();
		$position   = 0;

		foreach ( isset( $args['attributes'] ) ? (array) $args['attributes'] : array() as $spec ) {
			$spec      = is_array( $spec ) ? $spec : array();
			$options   = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', isset( $spec['options'] ) ? (array) $spec['options'] : array() ) ) ) );
			$attribute = new \WC_Product_Attribute();
			$taxonomy  = isset( $spec['taxonomy'] ) ? sanitize_key( (string) $spec['taxonomy'] ) : '';

			if ( '' !== $taxonomy ) {
				if ( ! taxonomy_exists( $taxonomy ) || 0 !== strpos( $taxonomy, 'pa_' ) ) {
					/* translators: %s: taxonomy name. */
					return new \WP_Error( 'sokket_unknown_attribute', sprintf( __( 'Unknown global attribute %s. See list_product_attributes.', 'sokket-site-connector-for-mcp' ), $taxonomy ) );
				}

				$ids = array();

				foreach ( $options as $option ) {
					$term = get_term_by( 'name', $option, $taxonomy );
					$term = $term ? $term : get_term_by( 'slug', sanitize_title( $option ), $taxonomy );

					if ( ! $term ) {
						/* translators: 1: term name, 2: taxonomy. */
						return new \WP_Error( 'sokket_unknown_term', sprintf( __( '"%1$s" is not a term of %2$s. Add it with create_product_attribute.', 'sokket-site-connector-for-mcp' ), $option, $taxonomy ) );
					}

					$ids[] = (int) $term->term_id;
				}

				$attribute->set_id( wc_attribute_taxonomy_id_by_name( $taxonomy ) );
				$attribute->set_name( $taxonomy );
				$attribute->set_options( $ids );
			} else {
				$name = isset( $spec['name'] ) ? sanitize_text_field( (string) $spec['name'] ) : '';

				if ( '' === $name ) {
					return new \WP_Error( 'sokket_missing_name', __( 'Each attribute needs taxonomy (global) or name (custom).', 'sokket-site-connector-for-mcp' ) );
				}

				$attribute->set_id( 0 );
				$attribute->set_name( $name );
				$attribute->set_options( $options );
			}

			if ( empty( $options ) ) {
				return new \WP_Error( 'sokket_missing_options', __( 'Each attribute needs at least one option.', 'sokket-site-connector-for-mcp' ) );
			}

			$attribute->set_position( $position++ );
			$attribute->set_visible( ! isset( $spec['visible'] ) || ! empty( $spec['visible'] ) );
			$attribute->set_variation( ! empty( $spec['variation'] ) );

			$attributes[] = $attribute;
		}

		if ( isset( $args['type'] ) && in_array( $args['type'], array( 'simple', 'variable' ), true ) && $product->get_type() !== $args['type'] ) {
			$class   = \WC_Product_Factory::get_product_classname( $product->get_id(), $args['type'] );
			$product = new $class( $product->get_id() );
		}

		$product->set_attributes( $attributes );
		$product->save();

		return array(
			'id'         => $product->get_id(),
			'type'       => $product->get_type(),
			'attributes' => self::describe_attributes( $product ),
		);
	}

	/**
	 * Attributes of a product as plain arrays.
	 *
	 * @param \WC_Product $product Product.
	 * @return array[]
	 */
	private static function describe_attributes( $product ) {
		$out = array();

		foreach ( $product->get_attributes() as $key => $attribute ) {
			$out[] = array(
				'key'       => $key,
				'name'      => wc_attribute_label( $attribute->get_name() ),
				'taxonomy'  => $attribute->is_taxonomy() ? $attribute->get_name() : null,
				'options'   => $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) ) : $attribute->get_options(),
				'variation' => $attribute->get_variation(),
				'visible'   => $attribute->get_visible(),
			);
		}

		return $out;
	}

	/**
	 * Load a variable product the user may edit.
	 *
	 * @param mixed $product_id Product id.
	 * @return \WC_Product_Variable|\WP_Error
	 */
	private static function variable_product( $product_id ) {
		$product = self::editable_product( $product_id );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( ! $product->is_type( 'variable' ) ) {
			return new \WP_Error( 'sokket_not_variable', __( 'This is not a variable product. Convert it with set_product_attributes type: "variable".', 'sokket-site-connector-for-mcp' ) );
		}

		return $product;
	}

	/**
	 * A variation as a plain array.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array
	 */
	private static function describe_variation( $variation ) {
		return array(
			'id'             => $variation->get_id(),
			'attributes'     => $variation->get_attributes(),
			'regular_price'  => $variation->get_regular_price(),
			'sale_price'     => $variation->get_sale_price(),
			'price'          => $variation->get_price(),
			'sku'            => $variation->get_sku(),
			'manage_stock'   => $variation->get_manage_stock(),
			'stock_quantity' => $variation->get_stock_quantity(),
			'stock_status'   => $variation->get_stock_status(),
			'image_id'       => (int) $variation->get_image_id(),
			'status'         => $variation->get_status(),
		);
	}

	/**
	 * Tool: list_product_variations.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_product_variations( array $args ) {
		$product = self::variable_product( isset( $args['product_id'] ) ? $args['product_id'] : 0 );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$variations = array();

		foreach ( $product->get_children() as $child ) {
			$variation = wc_get_product( $child );

			if ( $variation ) {
				$variations[] = self::describe_variation( $variation );
			}
		}

		return array(
			'product_id' => $product->get_id(),
			'attributes' => self::describe_attributes( $product ),
			'variations' => $variations,
		);
	}

	/**
	 * Tool: save_product_variation.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function save_product_variation( array $args ) {
		$product = self::variable_product( isset( $args['product_id'] ) ? $args['product_id'] : 0 );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$variation_id = isset( $args['variation_id'] ) ? absint( $args['variation_id'] ) : 0;

		if ( $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation || ! $variation->is_type( 'variation' ) || $variation->get_parent_id() !== $product->get_id() ) {
				return new \WP_Error( 'sokket_variation_not_found', __( 'That variation does not belong to this product.', 'sokket-site-connector-for-mcp' ) );
			}
		} else {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
		}

		if ( isset( $args['attributes'] ) ) {
			if ( ! is_array( $args['attributes'] ) ) {
				return new \WP_Error( 'sokket_invalid_attributes', __( 'attributes must be an object of attribute => value.', 'sokket-site-connector-for-mcp' ) );
			}

			$allowed = array();

			foreach ( $product->get_attributes() as $key => $attribute ) {
				if ( $attribute->get_variation() ) {
					$allowed[ strtolower( $attribute->get_name() ) ] = array( $key, $attribute );
				}
			}

			$values = array();

			foreach ( $args['attributes'] as $name => $value ) {
				$lookup = strtolower( (string) $name );

				if ( ! isset( $allowed[ $lookup ] ) ) {
					/* translators: %s: attribute name. */
					return new \WP_Error( 'sokket_invalid_attributes', sprintf( __( '%s is not a variation attribute of this product. Set it with set_product_attributes variation: true.', 'sokket-site-connector-for-mcp' ), sanitize_text_field( (string) $name ) ) );
				}

				list( $key, $attribute ) = $allowed[ $lookup ];
				$value                   = sanitize_text_field( (string) $value );

				if ( '' !== $value && $attribute->is_taxonomy() ) {
					$term = get_term_by( 'name', $value, $attribute->get_name() );
					$term = $term ? $term : get_term_by( 'slug', sanitize_title( $value ), $attribute->get_name() );

					if ( ! $term || ! in_array( (int) $term->term_id, array_map( 'intval', $attribute->get_options() ), true ) ) {
						/* translators: 1: value, 2: attribute. */
						return new \WP_Error( 'sokket_invalid_attributes', sprintf( __( '"%1$s" is not an option of %2$s on this product.', 'sokket-site-connector-for-mcp' ), $value, $attribute->get_name() ) );
					}

					$value = $term->slug;
				}

				$values[ $key ] = $value;
			}

			$variation->set_attributes( $values );
		}

		foreach ( array( 'regular_price', 'sale_price' ) as $field ) {
			if ( isset( $args[ $field ] ) ) {
				$value = trim( (string) $args[ $field ] );

				if ( '' !== $value && ! is_numeric( $value ) ) {
					/* translators: %s: field name. */
					return new \WP_Error( 'sokket_invalid_price', sprintf( __( '%s must be a decimal number like "19.99".', 'sokket-site-connector-for-mcp' ), $field ) );
				}

				$variation->{'set_' . $field}( '' === $value ? '' : wc_format_decimal( $value ) );
			}
		}

		if ( isset( $args['sku'] ) ) {
			try {
				$variation->set_sku( sanitize_text_field( (string) $args['sku'] ) );
			} catch ( \WC_Data_Exception $e ) {
				return new \WP_Error( 'sokket_invalid_sku', $e->getMessage() );
			}
		}

		if ( isset( $args['manage_stock'] ) ) {
			$variation->set_manage_stock( (bool) $args['manage_stock'] );
		}

		if ( isset( $args['stock_quantity'] ) ) {
			$variation->set_manage_stock( true );
			$variation->set_stock_quantity( (int) $args['stock_quantity'] );
		}

		if ( isset( $args['stock_status'] ) && in_array( $args['stock_status'], array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$variation->set_stock_status( $args['stock_status'] );
		}

		if ( isset( $args['image_id'] ) ) {
			$image = absint( $args['image_id'] );

			if ( $image && ! self::usable_image( $image ) ) {
				return new \WP_Error( 'sokket_not_an_image', __( 'image_id is not an image in the Media Library.', 'sokket-site-connector-for-mcp' ) );
			}

			$variation->set_image_id( $image );
		}

		if ( isset( $args['description'] ) ) {
			$variation->set_description( wp_kses_post( (string) $args['description'] ) );
		}

		if ( isset( $args['status'] ) && in_array( $args['status'], array( 'publish', 'private' ), true ) ) {
			$variation->set_status( $args['status'] );
		}

		$variation->save();
		\WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );

		$result            = self::describe_variation( wc_get_product( $variation->get_id() ) );
		$result['created'] = 0 === $variation_id;

		return $result;
	}
}
