<?php
/**
 * Shows what a waiting call would change.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

use SOKKET\Admin\ChangeView;
use SOKKET\History\ChangeStore;
use SOKKET\Tools\CustomCssTools;
use SOKKET\Tools\SeoTools;
use SOKKET\Tools\StyleTools;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the arguments of a call into something a person can judge.
 *
 * Every argument is shown. Where the current value is known, it stands next to
 * the new one. An argument this class doesn't understand is shown as the agent
 * sent it, never left out.
 *
 * @since 1.9.0
 */
final class Preview {

	/**
	 * Arguments that name a post, page, product or media file.
	 */
	const POST_KEYS = array( 'post_id', 'product_id', 'variation_id', 'attachment_id', 'image_id', 'gallery_ids', 'page_on_front', 'page_for_posts' );

	/**
	 * Post columns by argument name.
	 */
	const POST_FIELDS = array(
		'title'     => 'post_title',
		'content'   => 'post_content',
		'excerpt'   => 'post_excerpt',
		'slug'      => 'post_name',
		'status'    => 'post_status',
		'parent_id' => 'post_parent',
	);

	/**
	 * Refuse a call for something that doesn't exist.
	 *
	 * @since 1.9.0
	 *
	 * @param array $tool Tool definition.
	 * @param array $args Arguments.
	 * @return true|\WP_Error
	 */
	public static function check_target( array $tool, array $args ) {
		$target = 'addon' === $tool['origin'] ? null : self::target( $tool, $args );

		if ( $target && 'template' !== $target['type'] && null === self::object( $target ) ) {
			return new \WP_Error( 'sokket_target_missing', __( 'The item this call is about does not exist.', 'sokket-site-connector-for-mcp' ) );
		}

		return true;
	}

	/**
	 * Describe a waiting call.
	 *
	 * @since 1.9.0
	 *
	 * @param array|null $tool Tool definition, null when it is not registered any more.
	 * @param array      $call Waiting call.
	 * @return array{subject:string,link:string,fields:array[],fingerprint:string} Each field has a `label`, a `new` value
	 *               and, when it is known, the `old` one. An uploaded picture comes as `image`.
	 */
	public static function build( $tool, array $call ) {
		$args   = $call['arguments'];
		$target = $tool ? self::target( $tool, $args ) : null;
		$fields = array();

		foreach ( $args as $key => $value ) {
			if ( $target && $key === $target['key'] ) {
				continue;
			}

			$field = array( 'label' => self::label( (string) $key, $target ) );
			$image = 'upload_media' === $call['tool'] && 'data' === $key ? self::image( $value ) : '';
			$old   = $target || $tool ? self::current( $call['tool'], (string) $key, $args, $target ) : null;

			if ( '' !== $image ) {
				$field['image'] = $image;
			} elseif ( 'update_stock' === $call['tool'] && 'items' === $key ) {
				$field['new'] = self::stock( (array) $value );
			} else {
				$field['new'] = self::text( self::upcoming( $call['tool'], (string) $key, $args ) );
			}

			if ( null !== $old && ! isset( $field['image'] ) ) {
				$field['old'] = self::text( $old );
			}

			$fields[] = $field;
		}

		$described = array(
			'subject' => $target ? self::subject( $target ) : '',
			'link'    => $target ? self::link( $target ) : '',
			'fields'  => $fields,
		);

		$json = json_encode( array( $call['tool'], $args, $described ), JSON_PARTIAL_OUTPUT_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		return $described + array( 'fingerprint' => wp_hash( (string) $json ) );
	}

	/**
	 * What a call is about.
	 *
	 * @param array $tool Tool definition.
	 * @param array $args Arguments.
	 * @return array|null With `type`, `id` and the argument's `key`.
	 */
	private static function target( array $tool, array $args ) {
		$name = $tool['name'];

		$keys = array(
			'comment_id' => 'comment',
			'term_id'    => 'term',
			'change_id'  => 'change',
			'post_id'    => 'post',
			'product_id' => 'post',
		);

		foreach ( $keys as $key => $type ) {
			if ( ! empty( $args[ $key ] ) && is_numeric( $args[ $key ] ) ) {
				return array(
					'type' => $type,
					'id'   => (int) $args[ $key ],
					'key'  => $key,
				);
			}
		}

		if ( ! empty( $args['id'] ) && is_string( $args['id'] ) && strpos( $args['id'], '//' ) ) {
			return array(
				'type' => 'template',
				'id'   => $args['id'],
				'key'  => 'id',
				'kind' => isset( $args['type'] ) && 'wp_template_part' === $args['type'] ? 'wp_template_part' : 'wp_template',
			);
		}

		if ( empty( $args['id'] ) || ! is_numeric( $args['id'] ) ) {
			return null;
		}

		$type = '';

		if ( 0 === strpos( $name, 'woocommerce_' ) ) {
			$types = array(
				'/^woocommerce_order_/'                   => 'order',
				'/^woocommerce_coupon_/'                  => 'post',
				'/^woocommerce_product_review_/'          => 'comment',
				'/^woocommerce_product_term_/'            => 'term',
				'/^woocommerce_product_(update|delete)$/' => 'post',
			);

			foreach ( $types as $pattern => $match ) {
				$type = '' === $type && preg_match( $pattern, $name ) ? $match : $type;
			}
		} elseif ( 'addon' !== $tool['origin'] && ! isset( $tool['validate'] ) ) {
			$type = 'post';
		}

		return '' === $type ? null : array(
			'type' => $type,
			'id'   => (int) $args['id'],
			'key'  => 'id',
		);
	}

	/**
	 * The object behind a target.
	 *
	 * @param array $target Target.
	 * @return object|array|null
	 */
	private static function object( array $target ) {
		switch ( $target['type'] ) {
			case 'post':
				return get_post( $target['id'] );

			case 'comment':
				return get_comment( $target['id'] );

			case 'term':
				$term = get_term( $target['id'] );

				return $term instanceof \WP_Term ? $term : null;

			case 'order':
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $target['id'] ) : null;

				return $order ? $order : null;

			case 'change':
				return ( new ChangeStore() )->get( $target['id'] );

			case 'template':
				return get_block_template( $target['id'], $target['kind'] );
		}

		return null;
	}

	/**
	 * Name of what a call is about.
	 *
	 * @param array $target Target.
	 * @return string
	 */
	private static function subject( array $target ) {
		$object = self::object( $target );
		$id     = $target['id'];

		if ( null === $object ) {
			/* translators: %s: id. */
			return 'template' === $target['type'] ? (string) $id : sprintf( __( '#%s (not found)', 'sokket-site-connector-for-mcp' ), $id );
		}

		switch ( $target['type'] ) {
			case 'post':
				$type = get_post_type_object( $object->post_type );

				return ( $type ? $type->labels->singular_name : $object->post_type ) . ': ' . self::post_name( $id );

			case 'term':
				$taxonomy = get_taxonomy( $object->taxonomy );

				return ( $taxonomy ? $taxonomy->labels->singular_name : $object->taxonomy ) . ': ' . $object->name . ' #' . $id;

			case 'comment':
				/* translators: 1: comment id, 2: author name, 3: the comment. */
				return sprintf( __( 'Comment #%1$s by %2$s: %3$s', 'sokket-site-connector-for-mcp' ), $id, $object->comment_author, wp_html_excerpt( $object->comment_content, 200, '…' ) );

			case 'order':
				/* translators: 1: order number, 2: customer name, 3: order total. */
				return sprintf( __( 'Order #%1$s, %2$s, %3$s', 'sokket-site-connector-for-mcp' ), $object->get_order_number(), trim( $object->get_formatted_billing_full_name() ), html_entity_decode( wp_strip_all_tags( $object->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) );

			case 'change':
				/* translators: 1: change id, 2: tool name, 3: what it changed. */
				return sprintf( __( 'Change #%1$s by %2$s: %3$s', 'sokket-site-connector-for-mcp' ), $id, $object['tool'], ChangeView::summary( $object ) );
		}

		return $object->title ? $object->title . ' (' . $id . ')' : (string) $id;
	}

	/**
	 * Where a person can look at it.
	 *
	 * @param array $target Target.
	 * @return string
	 */
	private static function link( array $target ) {
		$object = self::object( $target );

		if ( null === $object ) {
			return '';
		}

		switch ( $target['type'] ) {
			case 'post':
				return (string) get_edit_post_link( $target['id'], 'raw' );

			case 'term':
				return (string) get_edit_term_link( $target['id'], $object->taxonomy );

			case 'comment':
				return (string) get_edit_comment_link( $target['id'] );

			case 'order':
				return (string) $object->get_edit_order_url();

			case 'change':
				return ChangeView::url( $target['id'] );
		}

		return '';
	}

	/**
	 * Name of an argument.
	 *
	 * @param string     $key    Argument.
	 * @param array|null $target Target.
	 * @return string
	 */
	private static function label( $key, $target ) {
		if ( isset( self::POST_FIELDS[ $key ] ) && ( ! $target || in_array( $target['type'], array( 'post', 'template' ), true ) ) ) {
			return ChangeView::field( self::POST_FIELDS[ $key ] );
		}

		$names = array(
			'blogname'        => __( 'Site title', 'sokket-site-connector-for-mcp' ),
			'blogdescription' => __( 'Tagline', 'sokket-site-connector-for-mcp' ),
			'css'             => __( 'CSS', 'sokket-site-connector-for-mcp' ),
			'data'            => __( 'File', 'sokket-site-connector-for-mcp' ),
		);

		if ( isset( $names[ $key ] ) ) {
			return $names[ $key ];
		}

		$name = ChangeView::field( $key );

		return $name === $key ? ucfirst( str_replace( '_', ' ', $key ) ) : $name;
	}

	/**
	 * Value an argument would replace.
	 *
	 * @param string     $tool   Tool name.
	 * @param string     $key    Argument.
	 * @param array      $args   Arguments.
	 * @param array|null $target Target.
	 * @return mixed Null when it is unknown.
	 */
	private static function current( $tool, $key, array $args, $target ) {
		if ( 'update_site_settings' === $tool ) {
			$value = get_option( $key, null );

			return in_array( $key, self::POST_KEYS, true ) && null !== $value ? self::post_names( $value ) : $value;
		}

		if ( 'update_custom_css' === $tool ) {
			return 'css' === $key ? self::css( $args ) : null;
		}

		if ( 'update_global_styles' === $tool && in_array( $key, array( 'settings', 'styles' ), true ) ) {
			$config = StyleTools::user_config();
			$old    = isset( $config[ $key ] ) ? $config[ $key ] : array();

			return isset( $args['merge'] ) && ! $args['merge'] ? $old : self::same_keys( $old, (array) $args[ $key ] );
		}

		$object = $target ? self::object( $target ) : null;

		if ( null === $object ) {
			return null;
		}

		switch ( $target['type'] ) {
			case 'post':
				return self::current_post( $tool, $key, $args, $object );

			case 'term':
				return in_array( $key, array( 'name', 'slug', 'description', 'parent' ), true ) ? $object->$key : null;

			case 'template':
				return in_array( $key, array( 'title', 'description', 'content', 'area' ), true ) && isset( $object->$key ) ? (string) $object->$key : null;

			case 'comment':
				return in_array( $key, array( 'action', 'status' ), true ) ? wp_get_comment_status( $object ) : null;

			case 'order':
				if ( in_array( $key, array( 'billing', 'shipping' ), true ) && is_array( $args[ $key ] ) ) {
					return self::same_keys( $object->get_address( $key ), $args[ $key ] );
				}

				return in_array( $key, array( 'status', 'customer_note' ), true ) && 'woocommerce_order_add_note' !== $tool ? $object->{"get_$key"}() : null;
		}

		return null;
	}

	/**
	 * Current value of a post or product field.
	 *
	 * @param string   $tool Tool name.
	 * @param string   $key  Argument.
	 * @param array    $args Arguments.
	 * @param \WP_Post $post Post.
	 * @return mixed
	 */
	private static function current_post( $tool, $key, array $args, $post ) {
		if ( 'set_post_meta' === $tool ) {
			return 'value' === $key && isset( $args['key'] ) ? get_post_meta( $post->ID, sanitize_key( (string) $args['key'] ), true ) : null;
		}

		if ( 'update_seo_meta' === $tool ) {
			$seo = SeoTools::get_seo_meta( array( 'id' => $post->ID ) );

			return ! is_wp_error( $seo ) && isset( $seo[ $key ] ) ? $seo[ $key ] : null;
		}

		if ( 'assign_terms' === $tool ) {
			$names = 'terms' === $key ? wp_get_object_terms( $post->ID, sanitize_key( (string) $args['taxonomy'] ), array( 'fields' => 'names' ) ) : null;

			return is_array( $names ) ? $names : null;
		}

		if ( 'set_featured_image' === $tool ) {
			return 'attachment_id' === $key ? self::post_names( get_post_thumbnail_id( $post ) ) : null;
		}

		$product = in_array( $post->post_type, array( 'product', 'product_variation' ), true ) && function_exists( 'wc_get_product' ) ? wc_get_product( $post ) : null;

		if ( $product ) {
			return self::current_product( $key, $args, $product );
		}

		if ( ! preg_match( '/^update_/', $tool ) || ! isset( self::POST_FIELDS[ $key ] ) ) {
			return null;
		}

		return $post->{self::POST_FIELDS[ $key ]};
	}

	/**
	 * Current value of a product field.
	 *
	 * @param string      $key     Argument.
	 * @param array       $args    Arguments.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	private static function current_product( $key, array $args, $product ) {
		// A variation is named next to its parent.
		if ( ! empty( $args['variation_id'] ) ) {
			$variation = wc_get_product( (int) $args['variation_id'] );
			$product   = $variation ? $variation : $product;
		}

		$getters = array(
			'title'       => 'get_name',
			'content'     => 'get_description',
			'excerpt'     => 'get_short_description',
			'gallery_ids' => 'get_gallery_image_ids',
		);

		$getter = isset( $getters[ $key ] ) ? $getters[ $key ] : 'get_' . $key;

		if ( in_array( $key, array( 'variation_id', 'attributes', 'variations', 'type', 'force' ), true ) || ! is_callable( array( $product, $getter ) ) ) {
			return null;
		}

		$value = 'image_id' === $key || 'gallery_ids' === $key ? self::post_names( $product->$getter() ) : $product->$getter();

		return is_object( $value ) ? (string) $value : ( null === $value ? '' : $value );
	}

	/**
	 * Value an argument would write.
	 *
	 * @param string $tool Tool name.
	 * @param string $key  Argument.
	 * @param array  $args Arguments.
	 * @return mixed
	 */
	private static function upcoming( $tool, $key, array $args ) {
		$value = $args[ $key ];

		if ( in_array( $key, self::POST_KEYS, true ) ) {
			return self::post_names( $value );
		}

		// Appended CSS is shown where it will end up.
		if ( 'update_custom_css' === $tool && 'css' === $key && isset( $args['mode'] ) && 'append' === $args['mode'] && is_string( $value ) ) {
			return ltrim( rtrim( self::css( $args ) ) . "\n\n" . $value );
		}

		if ( 'assign_terms' === $tool && 'terms' === $key && is_array( $value ) ) {
			return array_map(
				static function ( $term ) use ( $args ) {
					$found = is_numeric( $term ) ? get_term( (int) $term, sanitize_key( (string) $args['taxonomy'] ) ) : null;

					return $found instanceof \WP_Term ? $found->name : $term;
				},
				$value
			);
		}

		return $value;
	}

	/**
	 * CSS that is stored where the call would write.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private static function css( array $args ) {
		$css    = CustomCssTools::get_custom_css();
		$target = isset( $args['target'] ) && isset( $css[ $args['target'] ]['css'] ) ? $args['target'] : $css['default_target'];

		return (string) $css[ $target ]['css'];
	}

	/**
	 * The part of a nested array that another one would replace.
	 *
	 * @param mixed $old     Stored value.
	 * @param array $changes Values that would be written.
	 * @return array
	 */
	private static function same_keys( $old, array $changes ) {
		$part = array();

		foreach ( is_array( $old ) ? array_intersect_key( $old, $changes ) : array() as $key => $value ) {
			$part[ $key ] = is_array( $value ) && is_array( $changes[ $key ] ) && ! wp_is_numeric_array( $value ) ? self::same_keys( $value, $changes[ $key ] ) : $value;
		}

		return $part;
	}

	/**
	 * Stock changes, one product per line.
	 *
	 * @param array $items Items of the update_stock tool.
	 * @return string
	 */
	private static function stock( array $items ) {
		$lines = array();

		foreach ( $items as $item ) {
			$item = (array) $item;
			$id   = ! empty( $item['id'] ) ? (int) $item['id'] : ( isset( $item['sku'] ) ? (int) wc_get_product_id_by_sku( (string) $item['sku'] ) : 0 );
			$now  = $id ? wc_get_product( $id ) : null;
			$line = $now ? self::post_name( $id ) : self::text( $item );
			$had  = $now ? (int) $now->get_stock_quantity() : 0;

			if ( isset( $item['quantity'] ) || isset( $item['adjust'] ) ) {
				$line .= ': ' . $had . ' → ' . ( isset( $item['quantity'] ) ? (int) $item['quantity'] : $had + (int) $item['adjust'] );
			}

			if ( $now && isset( $item['stock_status'] ) ) {
				$line .= ', ' . $now->get_stock_status() . ' → ' . $item['stock_status'];
			}

			$lines[] = $line;
		}

		return implode( "\n", $lines );
	}

	/**
	 * An uploaded picture as a data URI.
	 *
	 * @param mixed $data Base64 data, with or without a data URI prefix.
	 * @return string Empty when it isn't a picture a browser shows.
	 */
	private static function image( $data ) {
		$data  = (string) preg_replace( '#^data:[^,]*,#', '', is_string( $data ) ? $data : '' );
		$bytes = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The picture an agent wants to upload.
		$size  = $bytes ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Warns on data that isn't a picture.

		if ( ! $size || ! in_array( $size['mime'], array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ), true ) ) {
			return '';
		}

		return 'data:' . $size['mime'] . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI.
	}

	/**
	 * Name of a post with its id.
	 *
	 * @param int $id Post id.
	 * @return string
	 */
	private static function post_name( $id ) {
		$post = get_post( $id );

		return $post ? trim( $post->post_title . ' #' . $id ) : '#' . $id;
	}

	/**
	 * Names for one post id or a list of them.
	 *
	 * @param mixed $ids Id or ids.
	 * @return string
	 */
	private static function post_names( $ids ) {
		$names = array();

		foreach ( (array) $ids as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$names[] = self::post_name( (int) $id );
			} elseif ( ! is_numeric( $id ) ) {
				$names[] = self::text( $id );
			}
		}

		return $names ? implode( "\n", $names ) : __( 'none', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * A value as text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? __( 'Yes', 'sokket-site-connector-for-mcp' ) : __( 'No', 'sokket-site-connector-for-mcp' );
		}

		if ( null === $value || is_scalar( $value ) ) {
			return (string) $value;
		}

		$value = (array) $value;
		$plain = wp_is_numeric_array( $value ) && array_filter( $value, 'is_scalar' ) === $value;

		return $plain ? implode( "\n", $value ) : (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
	}
}
