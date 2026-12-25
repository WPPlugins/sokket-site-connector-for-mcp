<?php
/**
 * State of one object before and after a change.
 *
 * @package SOKKET
 */

namespace SOKKET\History;

use SOKKET\Tools\PostTypePolicy;
use SOKKET\Tools\SettingsTools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads an object into a flat, comparable state and writes a state back.
 *
 * A state is an array of field => value, or null when the object doesn't
 * exist. Values are the raw stored values, so a state that is written back can
 * be compared with the original byte for byte. Object types:
 *
 * - post          Any post type outside the private list, attachments included:
 *                 columns, meta ("meta:key") and term ids ("terms:taxonomy").
 * - term          Columns and meta.
 * - option        One writable site setting.
 * - comment       The moderation status only. No personal data is read.
 * - wc_attribute  A global WooCommerce product attribute, created only.
 *
 * @since 1.7.0
 */
final class Snapshot {

	/**
	 * Post columns kept in a state. Dates of the last edit, counters and ping
	 * queues are left out: they change by themselves.
	 */
	const POST_FIELDS = array(
		'post_author',
		'post_date',
		'post_date_gmt',
		'post_content',
		'post_title',
		'post_excerpt',
		'post_status',
		'comment_status',
		'ping_status',
		'post_password',
		'post_name',
		'post_parent',
		'menu_order',
		'post_type',
		'post_mime_type',
		'guid',
	);

	/**
	 * Post meta that only records who has the editor open.
	 */
	const IGNORED_META = array( '_edit_lock', '_edit_last', '_pingme', '_encloseme' );

	/**
	 * Post types whose created posts are deleted by a revert. They are
	 * overrides or files: in the trash they would still be found, or still
	 * take up disk space.
	 */
	const DELETE_CREATED = array( 'attachment', 'custom_css', 'product_variation', 'wp_global_styles', 'wp_template', 'wp_template_part' );

	/**
	 * Whether changes to an object are recorded.
	 *
	 * @since 1.7.0
	 *
	 * @param string     $type Object type.
	 * @param int|string $id   Object id, or option name.
	 * @return bool
	 */
	public static function supports( $type, $id ) {
		if ( 'option' === $type ) {
			return in_array( $id, SettingsTools::write_allowlist(), true );
		}

		if ( 'post' === $type ) {
			$post_type = get_post_type( (int) $id );

			return $post_type && ! in_array( $post_type, array( 'revision', 'scheduled-action' ), true ) && true === PostTypePolicy::check_read( $post_type );
		}

		if ( 'comment' === $type ) {
			$comment = get_comment( (int) $id );

			return $comment && true === PostTypePolicy::check_read( get_post_type( (int) $comment->comment_post_ID ) );
		}

		return in_array( $type, array( 'term', 'wc_attribute' ), true );
	}

	/**
	 * Read the current state of an object.
	 *
	 * @since 1.7.0
	 *
	 * @param string     $type Object type.
	 * @param int|string $id   Object id, or option name.
	 * @return array|null Field => value, null when the object doesn't exist.
	 */
	public static function capture( $type, $id ) {
		switch ( $type ) {
			case 'post':
				return self::capture_post( (int) $id );

			case 'term':
				return self::capture_term( (int) $id );

			case 'option':
				$value = get_option( $id, null );

				return null === $value ? null : array( 'value' => (string) maybe_serialize( $value ) );

			case 'comment':
				$comment = get_comment( (int) $id );

				return $comment
					? array( 'status' => (string) $comment->comment_approved ) + self::meta( 'comment', (int) $id, array( '_wp_trash_meta_status', '_wp_trash_meta_time' ) )
					: null;

			case 'wc_attribute':
				$attribute = function_exists( 'wc_get_attribute' ) ? wc_get_attribute( (int) $id ) : null;

				return $attribute ? array(
					'name' => $attribute->name,
					'slug' => $attribute->slug,
				) : null;
		}

		return null;
	}

	/**
	 * Read the state of a post.
	 *
	 * @param int $id Post id.
	 * @return array|null
	 */
	private static function capture_post( $id ) {
		$post = get_post( $id );

		if ( ! $post ) {
			return null;
		}

		$state = array();

		foreach ( self::POST_FIELDS as $field ) {
			$state[ $field ] = (string) $post->$field;
		}

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );

			if ( is_array( $ids ) && $ids ) {
				$ids = array_map( 'intval', $ids );
				sort( $ids );
				$state[ 'terms:' . $taxonomy ] = $ids;
			}
		}

		return $state + self::meta( 'post', $id );
	}

	/**
	 * Read the state of a term.
	 *
	 * @param int $id Term id.
	 * @return array|null
	 */
	private static function capture_term( $id ) {
		$term = get_term( $id );

		if ( ! $term instanceof \WP_Term ) {
			return null;
		}

		return array(
			'name'        => (string) $term->name,
			'slug'        => (string) $term->slug,
			'description' => (string) $term->description,
			'parent'      => (string) $term->parent,
			'taxonomy'    => (string) $term->taxonomy,
		) + self::meta( 'term', $id );
	}

	/**
	 * Raw meta values of an object.
	 *
	 * @param string        $type Meta type.
	 * @param int           $id   Object id.
	 * @param string[]|null $only Keys to read, null for all.
	 * @return array "meta:key" => list of stored strings.
	 */
	private static function meta( $type, $id, $only = null ) {
		$state = array();
		$meta  = get_metadata( $type, $id );

		foreach ( is_array( $meta ) ? $meta : array() as $key => $values ) {
			if ( in_array( $key, self::IGNORED_META, true ) || ( null !== $only && ! in_array( $key, $only, true ) ) ) {
				continue;
			}

			$state[ 'meta:' . $key ] = array_map( 'strval', array_values( $values ) );
		}

		return $state;
	}

	/**
	 * Fields that differ between two states.
	 *
	 * @since 1.7.0
	 *
	 * @param array|null $before State before.
	 * @param array|null $after  State after.
	 * @return array|null array( before, after ) holding only what differs, null when nothing does.
	 */
	public static function diff( $before, $after ) {
		// Created or deleted: the whole state is the change.
		if ( null === $before || null === $after ) {
			return $before === $after ? null : array( $before, $after );
		}

		$old = array();
		$new = array();

		foreach ( array_keys( $before + $after ) as $field ) {
			$was = isset( $before[ $field ] ) ? $before[ $field ] : null;
			$is  = isset( $after[ $field ] ) ? $after[ $field ] : null;

			if ( $was !== $is ) {
				$old[ $field ] = $was;
				$new[ $field ] = $is;
			}
		}

		return $new ? array( $old, $new ) : null;
	}

	/**
	 * Fields that no longer hold the value a change left behind.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object: type, id, before, after.
	 * @return string[] Field names, empty when the object is untouched since.
	 */
	public static function conflicts( array $item ) {
		$current = self::capture( $item['type'], $item['id'] );

		if ( null === $item['after'] ) {
			return null === $current ? array() : array( 'exists' );
		}

		if ( null === $current ) {
			return null === $item['before'] ? array() : array( 'deleted' );
		}

		$fields = array();

		foreach ( $item['after'] as $field => $value ) {
			$now = isset( $current[ $field ] ) ? $current[ $field ] : null;

			// Already back at the old value: nothing to lose.
			if ( $now !== $value && ( null === $item['before'] || $now !== $item['before'][ $field ] ) ) {
				$fields[] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Whether the current user may put an object back.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object: type, id, before, after.
	 * @return bool
	 */
	public static function can_restore( array $item ) {
		$id     = $item['id'];
		$before = $item['before'];

		switch ( $item['type'] ) {
			case 'option':
				return current_user_can( 'manage_options' ) && self::supports( 'option', $id );

			case 'comment':
				return current_user_can( 'moderate_comments' ) && current_user_can( 'edit_comment', $id );

			case 'wc_attribute':
				return current_user_can( 'manage_product_terms' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.

			case 'term':
				if ( null === $before ) {
					return current_user_can( 'delete_term', $id );
				}

				if ( null !== $item['after'] ) {
					return current_user_can( 'edit_term', $id );
				}

				$taxonomy = get_taxonomy( $before['taxonomy'] );

				return $taxonomy && current_user_can( $taxonomy->cap->manage_terms ) && current_user_can( $taxonomy->cap->edit_terms );

			case 'post':
				return self::can_restore_post( (int) $id, $before, $item['after'] );
		}

		return false;
	}

	/**
	 * Whether the current user may put a post back.
	 *
	 * @param int        $id     Post id.
	 * @param array|null $before Fields before.
	 * @param array|null $after  Fields after.
	 * @return bool
	 */
	private static function can_restore_post( $id, $before, $after ) {
		$type = get_post_type_object( null === $after ? $before['post_type'] : (string) get_post_type( $id ) );

		if ( ! $type ) {
			return false;
		}

		if ( null === $before ) {
			return current_user_can( 'delete_post', $id );
		}

		if ( null === $after ? ! current_user_can( $type->cap->edit_others_posts ) : ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}

		// Putting a post back online needs the right to publish.
		if ( isset( $before['post_status'] ) && in_array( $before['post_status'], array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
			return false;
		}

		return ! isset( $before['post_author'] ) || get_current_user_id() === (int) $before['post_author'] || current_user_can( $type->cap->edit_others_posts );
	}

	/**
	 * Whether the old content holds markup the current user may not write.
	 *
	 * An undo writes the old bytes back unfiltered. Without this, somebody who
	 * can't post scripts could bring back one that had been removed.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object: type, id, before, after.
	 * @return bool
	 */
	public static function needs_unfiltered_html( array $item ) {
		if ( 'post' !== $item['type'] || null === $item['before'] || current_user_can( 'unfiltered_html' ) ) {
			return false;
		}

		$type = isset( $item['before']['post_type'] ) ? $item['before']['post_type'] : get_post_type( (int) $item['id'] );

		foreach ( $item['before'] as $field => $value ) {
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}

			if ( 'post_content' === $field && 'wp_global_styles' === $type ) {
				$safe = false === strpos( $value, '"css"' );
			} elseif ( 'post_content' === $field ) {
				$safe = \SOKKET\Tools\BlockContent::sanitize( $value ) === $value;
			} elseif ( 'post_title' === $field || 'post_excerpt' === $field ) {
				$safe = wp_kses_post( $value ) === $value;
			} else {
				$safe = true;
			}

			if ( ! $safe ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Put an object back to its state before a change.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object: type, id, before, after, and "links" for a deleted term.
	 * @return true|\WP_Error
	 */
	public static function restore( array $item ) {
		$id     = $item['id'];
		$before = $item['before'];

		switch ( $item['type'] ) {
			case 'post':
				$done = self::restore_post( (int) $id, $before, $item['after'] );
				break;

			case 'term':
				$done = self::restore_term( (int) $id, $before, isset( $item['links'] ) ? $item['links'] : array() );
				break;

			case 'comment':
				$done = self::restore_comment( (int) $id, $before );
				break;

			case 'option':
				if ( null === $before ) {
					delete_option( $id );
				} else {
					update_option( $id, maybe_unserialize( $before['value'] ) );
				}

				if ( in_array( $id, SettingsTools::STRUCTURAL, true ) ) {
					flush_rewrite_rules( false );
				}

				$done = true;
				break;

			case 'wc_attribute':
				$done = null === $before && function_exists( 'wc_delete_attribute' ) && ( ! self::capture( 'wc_attribute', $id ) || wc_delete_attribute( (int) $id ) );
				break;

			default:
				$done = false;
		}

		if ( is_wp_error( $done ) ) {
			return $done;
		}

		if ( ! $done ) {
			return new \WP_Error( 'sokket_revert_failed', __( 'WordPress refused the change.', 'sokket-site-connector-for-mcp' ) );
		}

		$left = null === $before ? array() : self::left_over( $item );

		if ( $left ) {
			return new \WP_Error(
				'sokket_revert_incomplete',
				/* translators: %s: comma separated field names. */
				sprintf( __( 'These fields did not take their old value: %s.', 'sokket-site-connector-for-mcp' ), implode( ', ', $left ) )
			);
		}

		return true;
	}

	/**
	 * Fields that don't hold their old value after a restore.
	 *
	 * @param array $item Recorded object.
	 * @return string[]
	 */
	private static function left_over( array $item ) {
		$current = (array) self::capture( $item['type'], $item['id'] );
		$left    = array();

		foreach ( $item['before'] as $field => $value ) {
			// Lists the comments of today, see restore_post().
			if ( 'meta:_wp_trash_meta_comments_status' === $field ) {
				continue;
			}

			// A term deleted since can't be assigned again.
			if ( 0 === strpos( $field, 'terms:' ) && is_array( $value ) ) {
				$value = self::existing_terms( $value, substr( $field, 6 ) );
				$value = $value ? $value : null;
			}

			if ( ( isset( $current[ $field ] ) ? $current[ $field ] : null ) !== $value ) {
				$left[] = $field;
			}
		}

		return $left;
	}

	/**
	 * Term ids that still exist in a taxonomy.
	 *
	 * @param int[]  $ids      Term ids.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function existing_terms( array $ids, $taxonomy ) {
		return array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( $id ) use ( $taxonomy ) {
					return (bool) term_exists( $id, $taxonomy );
				}
			)
		);
	}

	/**
	 * Put a post back.
	 *
	 * WordPress and other plugins add things of their own while a post is
	 * saved: an old slug, a synced price, a new date. So the whole state the
	 * post must end up in is worked out first, and enforced at the end.
	 *
	 * @param int        $id     Post id.
	 * @param array|null $before Fields before.
	 * @param array|null $after  Fields after.
	 * @return bool|\WP_Error
	 */
	private static function restore_post( $id, $before, $after ) {
		if ( null === $before ) {
			return self::remove_created_post( $id );
		}

		$current = self::capture_post( $id );
		$target  = null === $current ? $before : array_merge( $current, $before );
		$columns = array_intersect_key( $target, array_flip( self::POST_FIELDS ) );
		$changed = array_intersect_key( $before, $columns );
		$trash   = 'meta:_wp_trash_meta_comments_status';

		// Reads its own meta, which is removed further down.
		if ( isset( $after['post_status'] ) && 'trash' === $after['post_status'] ) {
			wp_untrash_post_comments( $id );
		}

		// The old bytes go back as they were, not as today's filters would write them.
		$had_kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' ) || has_filter( 'content_save_pre', 'wp_filter_global_styles_post' );

		if ( $had_kses ) {
			kses_remove_filters();
		}

		if ( null === $current ) {
			$saved = wp_insert_post( wp_slash( array( 'import_id' => $id ) + $columns ), true );
		} elseif ( $changed ) {
			$saved = wp_update_post(
				wp_slash(
					array(
						'ID'        => $id,
						'edit_date' => true,
					) + $changed
				),
				true
			);
		} else {
			$saved = $id;
		}

		if ( $had_kses ) {
			kses_init_filters();
		}

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( (int) $saved !== $id ) {
			wp_delete_post( (int) $saved, true );

			return new \WP_Error( 'sokket_revert_id_taken', __( 'The old id is in use by something else.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( isset( $before['post_status'] ) && 'trash' === $before['post_status'] && null !== $current ) {
			wp_trash_post_comments( $id );

			// Comments may have been added since, so keep the list just made.
			$status           = self::meta( 'post', $id, array( substr( $trash, 5 ) ) );
			$target[ $trash ] = isset( $status[ $trash ] ) ? $status[ $trash ] : null;
		}

		foreach ( get_object_taxonomies( $columns['post_type'] ) as $taxonomy ) {
			$field = 'terms:' . $taxonomy;
			$ids   = isset( $target[ $field ] ) ? self::existing_terms( $target[ $field ], $taxonomy ) : array();
			$now   = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );

			if ( array_diff( $ids, (array) $now ) || array_diff( (array) $now, $ids ) ) {
				wp_set_object_terms( $id, $ids, $taxonomy );
			}
		}

		self::fix_columns( $id, $columns );

		// Twice: other plugins may answer the first pass with meta of their own.
		self::restore_meta( 'post', $id, $target, true );
		self::restore_meta( 'post', $id, $target, true );

		clean_post_cache( $id );
		self::refresh( get_post( $id ) );

		return true;
	}

	/**
	 * Remove a post that a change created.
	 *
	 * @param int $id Post id.
	 * @return bool|\WP_Error
	 */
	private static function remove_created_post( $id ) {
		$post = get_post( $id );

		if ( ! $post || 'trash' === $post->post_status ) {
			return true;
		}

		if ( 'page' === get_option( 'show_on_front' ) && in_array( $id, array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ), true ) ) {
			return new \WP_Error( 'sokket_revert_front_page', __( 'This page is the front page or posts page now. Choose another one first.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'attachment' === $post->post_type ) {
			$done = wp_delete_attachment( $id, true );
		} elseif ( in_array( $post->post_type, self::DELETE_CREATED, true ) ) {
			$done = wp_delete_post( $id, true );
		} else {
			$done = wp_trash_post( $id );
		}

		self::refresh( $post );

		return (bool) $done;
	}

	/**
	 * Write columns that WordPress adjusted while saving, such as the date of
	 * a draft or a slug it thinks is taken.
	 *
	 * @param int   $id     Post id.
	 * @param array $fields Column => old value.
	 * @return void
	 */
	private static function fix_columns( $id, array $fields ) {
		global $wpdb;

		clean_post_cache( $id );
		$post  = get_post( $id );
		$wrong = array();

		foreach ( $fields as $field => $value ) {
			if ( (string) $post->$field !== (string) $value ) {
				$wrong[ $field ] = $value;
			}
		}

		if ( $wrong ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post() can't store these values; the cache is cleaned right after.
			$wpdb->update( $wpdb->posts, $wrong, array( 'ID' => $id ) );
			clean_post_cache( $id );
		}
	}

	/**
	 * Put meta values back.
	 *
	 * @param string $type   Meta type.
	 * @param int    $id     Object id.
	 * @param array  $before Fields before.
	 * @param bool   $whole  Whether $before is the whole state, so that other keys go.
	 * @return void
	 */
	private static function restore_meta( $type, $id, array $before, $whole = false ) {
		$now = self::meta( $type, $id );

		if ( $whole ) {
			$before += array_fill_keys( array_keys( $now ), null );
		}

		foreach ( $before as $field => $values ) {
			if ( 0 !== strpos( $field, 'meta:' ) || ( isset( $now[ $field ] ) ? $now[ $field ] : null ) === $values ) {
				continue;
			}

			$key = substr( $field, 5 );
			delete_metadata( $type, $id, $key );

			foreach ( (array) $values as $value ) {
				add_metadata( $type, $id, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Refresh what WordPress and WooCommerce derive from a post.
	 *
	 * @param \WP_Post $post The post, or what it was before it was deleted.
	 * @return void
	 */
	private static function refresh( $post ) {
		if ( 'wp_global_styles' === $post->post_type && function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}

		if ( ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) || ! function_exists( 'WC' ) ) {
			return;
		}

		$product_id = 'product_variation' === $post->post_type ? (int) $post->post_parent : (int) $post->ID;

		foreach ( array_unique( array( (int) $post->ID, $product_id ) ) as $id ) {
			\WC_Cache_Helper::invalidate_cache_group( 'product_' . $id );
			wc_delete_product_transients( $id );

			if ( get_post( $id ) ) {
				self::refresh_lookup( $id );
			}
		}

		$product = wc_get_product( $product_id );
		$lookup  = '\Automattic\WooCommerce\Internal\ProductAttributesLookup\LookupDataStore';

		if ( $product && method_exists( $lookup, 'create_data_for_product' ) ) {
			try {
				wc_get_container()->get( $lookup )->create_data_for_product( $product );
			} catch ( \Throwable $e ) {
				// The table is optional; WooCommerce can regenerate it.
				unset( $e );
			}
		}
	}

	/**
	 * Write a product's row in the table behind the shop's sorting and
	 * filters again, from its prices and stock.
	 *
	 * @param int $id Product or variation id.
	 * @return void
	 */
	private static function refresh_lookup( $id ) {
		wp_cache_delete( 'lookup_table', 'object_' . $id );

		$store = new class() extends \WC_Product_Data_Store_CPT {
			/**
			 * Update the row. WooCommerce only offers this to data stores.
			 *
			 * @param int $id Product or variation id.
			 * @return void
			 */
			public function refresh_lookup( $id ) {
				$this->update_lookup_table( $id, 'wc_product_meta_lookup' );
			}
		};

		$store->refresh_lookup( $id );
	}

	/**
	 * Put a term back.
	 *
	 * @param int        $id     Term id.
	 * @param array|null $before Fields before.
	 * @param array      $links  What a deleted term was attached to: objects, children.
	 * @return bool|\WP_Error
	 */
	private static function restore_term( $id, $before, array $links ) {
		$term = get_term( $id );
		$term = $term instanceof \WP_Term ? $term : null;

		if ( null === $before ) {
			return ! $term || true === wp_delete_term( $id, $term->taxonomy );
		}

		$fields = array_intersect_key( $before, array_flip( array( 'name', 'slug', 'description', 'parent' ) ) );

		if ( ! $term ) {
			$recreated = self::recreate_term( $id, $before );

			if ( is_wp_error( $recreated ) ) {
				return $recreated;
			}

			self::relink_term( $id, $before, $links );
		} elseif ( $fields ) {
			$had_kses = has_filter( 'pre_term_description', 'wp_filter_kses' );

			if ( $had_kses ) {
				remove_filter( 'pre_term_description', 'wp_filter_kses' );
			}

			$saved = wp_update_term( $id, $term->taxonomy, wp_slash( $fields ) );

			if ( $had_kses ) {
				add_filter( 'pre_term_description', 'wp_filter_kses' );
			}

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		self::restore_meta( 'term', $id, $before );

		return true;
	}

	/**
	 * Create a deleted term again under its old id, so that menus, blocks and
	 * settings that point at it work again.
	 *
	 * @param int   $id     Term id.
	 * @param array $before State before it was deleted.
	 * @return true|\WP_Error
	 */
	private static function recreate_term( $id, array $before ) {
		global $wpdb;

		if ( ! taxonomy_exists( $before['taxonomy'] ) ) {
			return new \WP_Error( 'sokket_revert_no_taxonomy', __( 'Its taxonomy no longer exists.', 'sokket-site-connector-for-mcp' ) );
		}

		$created = wp_insert_term(
			wp_slash( $before['name'] ),
			$before['taxonomy'],
			array(
				'slug'        => $before['slug'],
				'description' => wp_slash( $before['description'] ),
				'parent'      => term_exists( (int) $before['parent'], $before['taxonomy'] ) ? (int) $before['parent'] : 0,
			)
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$new = (int) $created['term_id'];

		if ( $new === $id ) {
			return true;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no way to choose a term id; the caches are cleaned right after.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->terms} WHERE term_id = %d", $id ) ) ) {
			wp_delete_term( $new, $before['taxonomy'] );

			return new \WP_Error( 'sokket_revert_id_taken', __( 'The old id is in use by something else.', 'sokket-site-connector-for-mcp' ) );
		}

		$wpdb->update( $wpdb->terms, array( 'term_id' => $id ), array( 'term_id' => $new ) );
		$wpdb->update( $wpdb->term_taxonomy, array( 'term_id' => $id ), array( 'term_id' => $new ) );
		$wpdb->update( $wpdb->termmeta, array( 'term_id' => $id ), array( 'term_id' => $new ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		clean_term_cache( array( $id, $new ), $before['taxonomy'] );

		// The recorder saw the temporary id; point it at the real one.
		Recorder::term_moved( $new, $id );

		return true;
	}

	/**
	 * Attach a recreated term to its posts and child terms again.
	 *
	 * @param int   $id     Term id.
	 * @param array $before State before it was deleted.
	 * @param array $links  objects: object id => term ids it had; children: term ids.
	 * @return void
	 */
	private static function relink_term( $id, array $before, array $links ) {
		$taxonomy = $before['taxonomy'];

		foreach ( isset( $links['objects'] ) ? $links['objects'] : array() as $object_id => $had ) {
			$now = wp_get_object_terms( (int) $object_id, $taxonomy, array( 'fields' => 'ids' ) );

			if ( ! is_array( $now ) ) {
				continue;
			}

			// WordPress puts a post without a category in the default one. Take
			// it out again when it was not there before.
			$default = (int) get_option( 'default_term_' . $taxonomy, 'category' === $taxonomy ? get_option( 'default_category' ) : 0 );
			$now     = array_map( 'intval', $now );
			$now     = in_array( $default, $had, true ) ? $now : array_diff( $now, array( $default ) );

			wp_set_object_terms( (int) $object_id, array_values( array_unique( array_merge( $now, array( $id ) ) ) ), $taxonomy );
		}

		foreach ( isset( $links['children'] ) ? $links['children'] : array() as $child ) {
			$term = get_term( (int) $child, $taxonomy );

			// Only children that are still where the deletion left them.
			if ( $term instanceof \WP_Term && (int) $term->parent === (int) $before['parent'] ) {
				wp_update_term( (int) $child, $taxonomy, array( 'parent' => $id ) );
			}
		}
	}

	/**
	 * Put a comment back to its old status, or trash a reply that was added.
	 *
	 * @param int        $id     Comment id.
	 * @param array|null $before Fields before.
	 * @return bool
	 */
	private static function restore_comment( $id, $before ) {
		$comment = get_comment( $id );

		if ( ! $comment ) {
			return null === $before;
		}

		if ( null === $before ) {
			return 'trash' === $comment->comment_approved || wp_trash_comment( $id );
		}

		if ( isset( $before['status'] ) ) {
			$statuses = array(
				'0' => 'hold',
				'1' => 'approve',
			);
			$status   = isset( $statuses[ $before['status'] ] ) ? $statuses[ $before['status'] ] : $before['status'];

			if ( $before['status'] !== (string) $comment->comment_approved && ! wp_set_comment_status( $id, $status ) ) {
				return false;
			}
		}

		self::restore_meta( 'comment', $id, $before );

		return true;
	}

	/**
	 * Name of an object for the change list.
	 *
	 * @since 1.7.0
	 *
	 * @param string     $type  Object type.
	 * @param int|string $id    Object id, or option name.
	 * @param array      $state Any known state of it.
	 * @return string
	 */
	public static function label( $type, $id, array $state ) {
		if ( 'option' === $type ) {
			return (string) $id;
		}

		if ( 'comment' === $type ) {
			$comment = get_comment( (int) $id );

			/* translators: %s: post title. */
			return sprintf( __( 'Comment on "%s"', 'sokket-site-connector-for-mcp' ), $comment ? get_post_field( 'post_title', (int) $comment->comment_post_ID, 'raw' ) : '—' );
		}

		if ( isset( $state['name'] ) ) {
			return (string) $state['name'];
		}

		$title = isset( $state['post_title'] ) && '' !== $state['post_title'] ? $state['post_title'] : ( isset( $state['post_name'] ) ? $state['post_name'] : '' );

		return '' === $title ? '#' . $id : $title;
	}
}
