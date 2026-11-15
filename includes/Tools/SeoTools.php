<?php
/**
 * SEO metadata tool set.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the meta description and focus keyword of a post.
 *
 * These fields belong to whichever SEO plugin the site runs, not to WordPress,
 * so the tools are only registered when a supported plugin is active and every
 * read and write goes through that plugin's own post meta keys. Only plugins
 * that store these fields in post meta are supported; ones that keep them in a
 * private table are left alone rather than written to behind their back.
 *
 * @since 1.2.0
 */
final class SeoTools {

	/**
	 * Longest meta description accepted.
	 *
	 * Search engines truncate long descriptions rather than reject them, so this
	 * is a sanity bound on the stored value, not an SEO recommendation.
	 */
	const MAX_DESCRIPTION_LENGTH = 300;

	/**
	 * Longest focus keyword accepted.
	 */
	const MAX_KEYWORD_LENGTH = 191;

	/**
	 * Supported SEO plugins, in detection order.
	 *
	 * @since 1.2.0
	 * @return array[] Adapter descriptors keyed by provider slug.
	 */
	private static function adapters() {
		return array(
			'yoast'    => array(
				'label'       => 'Yoast SEO',
				'constant'    => 'WPSEO_VERSION',
				'description' => '_yoast_wpseo_metadesc',
				'keyword'     => '_yoast_wpseo_focuskw',
			),
			'rankmath' => array(
				'label'       => 'Rank Math',
				'constant'    => 'RANK_MATH_VERSION',
				'description' => 'rank_math_description',
				'keyword'     => 'rank_math_focus_keyword',
			),
			'seopress' => array(
				'label'       => 'SEOPress',
				'constant'    => 'SEOPRESS_VERSION',
				'description' => '_seopress_titles_desc',
				'keyword'     => '_seopress_analysis_target_kw',
			),
		);
	}

	/**
	 * The active SEO plugin adapter, or null when none is active.
	 *
	 * @since 1.2.0
	 * @return array|null
	 */
	public static function active_adapter() {
		foreach ( self::adapters() as $slug => $adapter ) {
			if ( defined( $adapter['constant'] ) ) {
				$adapter['provider'] = $slug;

				return $adapter;
			}
		}

		return null;
	}

	/**
	 * SEO tool definitions.
	 *
	 * Returns an empty set when no supported SEO plugin is active, so clients
	 * are never offered a tool that has nowhere to write.
	 *
	 * @since 1.2.0
	 * @return array[]
	 */
	public static function definitions() {
		$adapter = self::active_adapter();

		if ( null === $adapter ) {
			return array();
		}

		return array(
			array(
				'name'         => 'get_seo_meta',
				'description'  => sprintf(
					/* translators: %s: name of the active SEO plugin, for example "Yoast SEO". */
					'Get the SEO meta description and focus keyword stored by %s for a post or page.',
					$adapter['label']
				),
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'seo',
				'callback'     => array( __CLASS__, 'get_seo_meta' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The post ID.',
						),
					),
				),
			),
			array(
				'name'         => 'update_seo_meta',
				'description'  => sprintf(
					/* translators: %s: name of the active SEO plugin, for example "Yoast SEO". */
					'Set the SEO meta description and focus keyword stored by %s for a post or page. Omitted fields are left unchanged; pass an empty string to clear one.',
					$adapter['label']
				),
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'seo',
				'callback'     => array( __CLASS__, 'update_seo_meta' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'               => array(
							'type'        => 'integer',
							'description' => 'The post ID.',
						),
						'meta_description' => array(
							'type'        => 'string',
							'description' => 'The meta description. Around 155 characters reads best in search results; ' . self::MAX_DESCRIPTION_LENGTH . ' is the hard limit.',
							'maxLength'   => self::MAX_DESCRIPTION_LENGTH,
						),
						'focus_keyword'    => array(
							'type'        => 'string',
							'description' => 'The focus keyword or key phrase for this post.',
							'maxLength'   => self::MAX_KEYWORD_LENGTH,
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: get_seo_meta.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_seo_meta( array $args ) {
		$post = self::validate_post( isset( $args['id'] ) ? $args['id'] : 0, 'read_post' );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$adapter = self::active_adapter();

		if ( null === $adapter ) {
			return self::no_provider_error();
		}

		return array(
			'id'               => $post->ID,
			'provider'         => $adapter['provider'],
			'meta_description' => (string) get_post_meta( $post->ID, $adapter['description'], true ),
			'focus_keyword'    => (string) get_post_meta( $post->ID, $adapter['keyword'], true ),
		);
	}

	/**
	 * Tool: update_seo_meta.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_seo_meta( array $args ) {
		$post = self::validate_post( isset( $args['id'] ) ? $args['id'] : 0, 'edit_post' );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$adapter = self::active_adapter();

		if ( null === $adapter ) {
			return self::no_provider_error();
		}

		$updated = array();

		if ( isset( $args['meta_description'] ) ) {
			$description = sanitize_text_field( (string) $args['meta_description'] );

			if ( mb_strlen( $description ) > self::MAX_DESCRIPTION_LENGTH ) {
				return new \WP_Error(
					'sokket_seo_description_too_long',
					sprintf(
						/* translators: %d: maximum number of characters. */
						__( 'The meta description is longer than the %d character limit.', 'sokket-site-connector-for-mcp' ),
						self::MAX_DESCRIPTION_LENGTH
					)
				);
			}

			self::write_meta( $post->ID, $adapter['description'], $description );
			$updated[] = 'meta_description';
		}

		if ( isset( $args['focus_keyword'] ) ) {
			$keyword = sanitize_text_field( (string) $args['focus_keyword'] );

			if ( mb_strlen( $keyword ) > self::MAX_KEYWORD_LENGTH ) {
				return new \WP_Error(
					'sokket_seo_keyword_too_long',
					sprintf(
						/* translators: %d: maximum number of characters. */
						__( 'The focus keyword is longer than the %d character limit.', 'sokket-site-connector-for-mcp' ),
						self::MAX_KEYWORD_LENGTH
					)
				);
			}

			self::write_meta( $post->ID, $adapter['keyword'], $keyword );
			$updated[] = 'focus_keyword';
		}

		if ( empty( $updated ) ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide a meta description, a focus keyword, or both.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'               => $post->ID,
			'provider'         => $adapter['provider'],
			'updated'          => $updated,
			'meta_description' => (string) get_post_meta( $post->ID, $adapter['description'], true ),
			'focus_keyword'    => (string) get_post_meta( $post->ID, $adapter['keyword'], true ),
		);
	}

	/**
	 * Write one SEO meta value, deleting the row when the value is cleared.
	 *
	 * SEO plugins treat a missing key and an empty string alike, and removing
	 * the row keeps the meta table tidy when a field is cleared.
	 *
	 * @since 1.2.0
	 *
	 * @param int    $post_id Post id.
	 * @param string $key     Meta key.
	 * @param string $value   Sanitized value.
	 * @return void
	 */
	private static function write_meta( $post_id, $key, $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );

			return;
		}

		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * Resolve a post id and check the caller's capability for it.
	 *
	 * The tool definition's capability is the outer gate; this is the real
	 * per-object check.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed  $post_id Post id.
	 * @param string $cap     Capability to check against the post.
	 * @return \WP_Post|\WP_Error
	 */
	private static function validate_post( $post_id, $cap ) {
		$post_id = absint( $post_id );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( $cap, $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to work with this post.', 'sokket-site-connector-for-mcp' ) );
		}

		return $post;
	}

	/**
	 * Error returned when the SEO plugin is deactivated mid-request.
	 *
	 * @since 1.2.0
	 * @return \WP_Error
	 */
	private static function no_provider_error() {
		return new \WP_Error(
			'sokket_no_seo_plugin',
			__( 'No supported SEO plugin is active on this site.', 'sokket-site-connector-for-mcp' )
		);
	}
}
