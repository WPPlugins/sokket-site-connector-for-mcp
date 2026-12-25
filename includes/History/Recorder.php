<?php
/**
 * Watches one tool call and collects what it changes.
 *
 * @package SOKKET
 */

namespace SOKKET\History;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the state of every object a tool call touches, before it changes.
 *
 * It listens to the hooks WordPress and WooCommerce fire just before a write,
 * instead of asking each tool to take its own snapshot. A tool can't forget
 * it, and tools bridged from other plugins are covered as well. The hooks are
 * only attached while a write tool runs.
 *
 * @since 1.7.0
 */
final class Recorder {

	/**
	 * Most objects recorded for one call.
	 */
	const MAX_OBJECTS = 500;

	/**
	 * Whether a call is being recorded.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Request context of the running call.
	 *
	 * @var array
	 */
	private static $context = array();

	/**
	 * State before the call, keyed "type:id".
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * Posts and child terms of deleted terms, keyed "term:id".
	 *
	 * @var array
	 */
	private static $links = array();

	/**
	 * Whether a term is being deleted. Its posts are kept in $links, not one by one.
	 *
	 * @var bool
	 */
	private static $deleting_term = false;

	/**
	 * Whether the call touched more objects than can be recorded.
	 *
	 * @var bool
	 */
	private static $overflow = false;

	/**
	 * Whether the call saved an order. Stock and order belong together, and
	 * orders are never recorded, so neither is the rest of the call.
	 *
	 * @var bool
	 */
	private static $order = false;

	/**
	 * Hooks and their handlers: hook => array( method, accepted arguments ).
	 *
	 * @return array[]
	 */
	private static function hooks() {
		return array(
			'pre_post_update'                             => array( 'touch_post', 1 ),
			'wp_trash_post'                               => array( 'touch_post', 1 ),
			'untrash_post'                                => array( 'touch_post', 1 ),
			'before_delete_post'                          => array( 'post_deleting', 1 ),
			'delete_attachment'                           => array( 'touch_post', 1 ),
			'wp_insert_post'                              => array( 'post_inserted', 3 ),
			'add_attachment'                              => array( 'attachment_added', 1 ),
			'add_post_meta'                               => array( 'touch_post', 1 ),
			'update_post_meta'                            => array( 'meta_updating', 2 ),
			'delete_post_meta'                            => array( 'meta_updating', 2 ),
			'add_term_relationship'                       => array( 'touch_post', 1 ),
			'delete_term_relationships'                   => array( 'touch_post', 1 ),
			'edit_terms'                                  => array( 'touch_term', 1 ),
			'created_term'                                => array( 'term_created', 1 ),
			'pre_delete_term'                             => array( 'term_deleting', 2 ),
			'delete_term'                                 => array( 'term_deleted', 1 ),
			'add_term_meta'                               => array( 'touch_term', 1 ),
			'update_term_meta'                            => array( 'term_meta_updating', 2 ),
			'delete_term_meta'                            => array( 'term_meta_updating', 2 ),
			'add_option'                                  => array( 'touch_option', 1 ),
			'update_option'                               => array( 'touch_option', 1 ),
			'delete_option'                               => array( 'touch_option', 1 ),
			'wp_insert_comment'                           => array( 'comment_inserted', 1 ),
			'trash_comment'                               => array( 'touch_comment', 1 ),
			'untrash_comment'                             => array( 'touch_comment', 1 ),
			'spam_comment'                                => array( 'touch_comment', 1 ),
			'transition_comment_status'                   => array( 'comment_changed', 3 ),
			'woocommerce_before_order_object_save'        => array( 'order_saving', 0 ),
			'woocommerce_before_order_refund_object_save' => array( 'order_saving', 0 ),
			'woocommerce_before_product_object_save'      => array( 'touch_product', 1 ),
			'woocommerce_product_before_set_stock'        => array( 'touch_product', 1 ),
			'woocommerce_variation_before_set_stock'      => array( 'touch_product', 1 ),
			'woocommerce_attribute_added'                 => array( 'attribute_added', 1 ),
			'woocommerce_before_attribute_delete'         => array( 'attribute_deleting', 1 ),
		);
	}

	/**
	 * Start recording a call.
	 *
	 * @since 1.7.0
	 *
	 * @param array $context Request context from the Authenticator.
	 * @param bool  $watch   Whether the tool can change anything.
	 * @return void
	 */
	public static function start( array $context, $watch = true ) {
		self::$context       = $context;
		self::$before        = array();
		self::$links         = array();
		self::$deleting_term = false;
		self::$overflow      = false;
		self::$order         = false;

		if ( ! $watch || self::$active || ! ChangeStore::max_rows() ) {
			return;
		}

		self::$active = true;

		foreach ( self::hooks() as $hook => $handler ) {
			add_action( $hook, array( __CLASS__, $handler[0] ), 1, $handler[1] );
		}
	}

	/**
	 * Stop recording and return what changed.
	 *
	 * @since 1.7.0
	 * @return array[]|null Changed objects, oldest first; null when there were too many to record.
	 */
	public static function finish() {
		if ( ! self::$active ) {
			return array();
		}

		self::$active = false;

		foreach ( self::hooks() as $hook => $handler ) {
			remove_action( $hook, array( __CLASS__, $handler[0] ), 1 );
		}

		if ( self::$order ) {
			return array();
		}

		if ( self::$overflow ) {
			return null;
		}

		$objects = array();

		foreach ( self::$before as $key => $before ) {
			list( $type, $id ) = explode( ':', $key, 2 );

			$id    = 'option' === $type ? $id : (int) $id;
			$after = Snapshot::capture( $type, $id );
			$diff  = Snapshot::diff( $before, $after );

			if ( null === $diff ) {
				continue;
			}

			$object = array(
				'type'   => $type,
				'id'     => $id,
				'label'  => Snapshot::label( $type, $id, null === $after ? $before : $after ),
				'kind'   => self::kind( $type, null === $after ? $before : $after ),
				'before' => $diff[0],
				'after'  => $diff[1],
			);

			if ( null === $after && isset( self::$links[ $key ] ) ) {
				$object['links'] = self::$links[ $key ];
			}

			$objects[] = $object;
		}

		return $objects;
	}

	/**
	 * Request context of the call that is running.
	 *
	 * @since 1.7.0
	 * @return array
	 */
	public static function context() {
		return self::$context;
	}

	/**
	 * Post type, taxonomy or object type, for display.
	 *
	 * @param string $type  Object type.
	 * @param array  $state State.
	 * @return string
	 */
	private static function kind( $type, array $state ) {
		if ( 'post' === $type ) {
			return $state['post_type'];
		}

		return 'term' === $type ? $state['taxonomy'] : $type;
	}

	/**
	 * Remember the state of an object before its first change.
	 *
	 * @since 1.7.0
	 *
	 * @param string     $type Object type.
	 * @param int|string $id   Object id, or option name.
	 * @return void
	 */
	public static function touch( $type, $id ) {
		$key = $type . ':' . $id;

		if ( ! self::$active || ! $id || array_key_exists( $key, self::$before ) || ! Snapshot::supports( $type, $id ) || self::is_full() ) {
			return;
		}

		self::$before[ $key ] = Snapshot::capture( $type, $id );
	}

	/**
	 * Remember that an object didn't exist before the call.
	 *
	 * WordPress adds terms and meta to a new post before it announces the
	 * post, so this replaces a state remembered a moment earlier.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object id.
	 * @return void
	 */
	private static function created( $type, $id ) {
		if ( Snapshot::supports( $type, $id ) && ! self::is_full() ) {
			self::$before[ $type . ':' . $id ] = null;
		}
	}

	/**
	 * Note that a term just created now has another id.
	 *
	 * @since 1.7.0
	 *
	 * @param int $from Id it was created with.
	 * @param int $to   Id it has now.
	 * @return void
	 */
	public static function term_moved( $from, $to ) {
		if ( self::$active ) {
			unset( self::$before[ 'term:' . $from ] );
			self::$before += array( 'term:' . $to => null );
		}
	}

	/**
	 * Whether the limit is reached.
	 *
	 * @return bool
	 */
	private static function is_full() {
		self::$overflow = self::$overflow || count( self::$before ) >= self::MAX_OBJECTS;

		return self::$overflow;
	}

	// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Hook handlers; hooks() says what each one listens to.

	public static function touch_post( $post_id ) {
		if ( ! self::$deleting_term ) {
			self::touch( 'post', (int) $post_id );
		}
	}

	public static function post_deleting( $post_id ) {
		self::touch_post( $post_id );

		// WordPress moves children and attached files to another parent without a hook.
		$children = get_posts(
			array(
				'post_parent' => (int) $post_id,
				'post_type'   => array( get_post_type( $post_id ), 'attachment' ),
				'post_status' => array_keys( get_post_stati() ),
				'numberposts' => self::MAX_OBJECTS,
				'fields'      => 'ids',
			)
		);

		array_map( array( __CLASS__, 'touch_post' ), $children );
	}

	public static function meta_updating( $meta_id, $post_id ) {
		unset( $meta_id );
		self::touch_post( $post_id );
	}

	public static function post_inserted( $post_id, $post, $update ) {
		unset( $post );

		if ( ! $update ) {
			self::created( 'post', (int) $post_id );
		}
	}

	public static function attachment_added( $post_id ) {
		self::created( 'post', (int) $post_id );
	}

	public static function touch_term( $term_id ) {
		self::touch( 'term', (int) $term_id );
	}

	public static function term_meta_updating( $meta_id, $term_id ) {
		unset( $meta_id );
		self::touch_term( $term_id );
	}

	public static function term_created( $term_id ) {
		self::created( 'term', (int) $term_id );
	}

	public static function term_deleting( $term_id, $taxonomy ) {
		self::touch_term( $term_id );
		self::$deleting_term = true;

		$objects = array();

		foreach ( (array) get_objects_in_term( (int) $term_id, $taxonomy ) as $object_id ) {
			$ids = wp_get_object_terms( (int) $object_id, $taxonomy, array( 'fields' => 'ids' ) );

			$objects[ (int) $object_id ] = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		}

		$children = is_taxonomy_hierarchical( $taxonomy ) ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'parent'     => (int) $term_id,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		) : array();

		self::$links[ 'term:' . (int) $term_id ] = array(
			'objects'  => $objects,
			'children' => is_array( $children ) ? array_map( 'intval', $children ) : array(),
		);
	}

	public static function term_deleted() {
		self::$deleting_term = false;
	}

	public static function touch_option( $option ) {
		self::touch( 'option', (string) $option );
	}

	public static function touch_comment( $comment_id ) {
		self::touch( 'comment', (int) $comment_id );
	}

	public static function comment_changed( $new_status, $old_status, $comment ) {
		$key      = 'comment:' . $comment->comment_ID;
		$statuses = array(
			'approved'   => '1',
			'unapproved' => '0',
		);

		if ( array_key_exists( $key, self::$before ) ) {
			return;
		}

		// The status has already changed here, so put the old one in its place.
		self::touch_comment( $comment->comment_ID );

		if ( isset( self::$before[ $key ] ) ) {
			self::$before[ $key ]['status'] = isset( $statuses[ $old_status ] ) ? $statuses[ $old_status ] : $old_status;
		}
	}

	public static function order_saving() {
		self::$order = true;
	}

	public static function comment_inserted( $comment_id ) {
		self::created( 'comment', (int) $comment_id );
	}

	public static function touch_product( $product ) {
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			self::touch_post( $product->get_id() );
		}
	}

	public static function attribute_added( $attribute_id ) {
		self::created( 'wc_attribute', (int) $attribute_id );
	}

	public static function attribute_deleting( $attribute_id ) {
		self::touch( 'wc_attribute', (int) $attribute_id );
	}

	// phpcs:enable Squiz.Commenting.FunctionComment.Missing
}
