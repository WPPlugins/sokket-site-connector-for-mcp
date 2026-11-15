<?php
/**
 * Core tool set.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * The built-in tools, weighted toward site inspection.
 *
 * @since 1.0.0
 */
final class CoreTools {

	/**
	 * All core tool definitions.
	 *
	 * @since 1.0.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_site_info',
				'description'  => 'Get an overview of the site: WordPress version, PHP version, active theme, environment type, and debug settings.',
				'capability'   => 'manage_options',
				'is_write'     => false,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'get_site_info' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
			array(
				'name'         => 'list_plugins',
				'description'  => 'List installed plugins with their version, active state, and available updates.',
				'capability'   => 'activate_plugins',
				'is_write'     => false,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'list_plugins' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
			array(
				'name'         => 'list_themes',
				'description'  => 'List installed themes with their version and whether they are active.',
				'capability'   => 'switch_themes',
				'is_write'     => false,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'list_themes' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
			array(
				'name'         => 'get_php_error_log_tail',
				'description'  => 'Read the last lines of the PHP error log configured on the server (the path from ini_get("error_log") only). Useful for debugging.',
				'capability'   => 'manage_options',
				'is_write'     => false,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'get_php_error_log_tail' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'lines' => array(
							'type'        => 'integer',
							'description' => 'Number of lines from the end of the log (1-100). Default 50.',
							'minimum'     => 1,
							'maximum'     => 100,
						),
					),
				),
			),
			array(
				'name'         => 'list_posts',
				'description'  => 'List posts or pages with id, title, status, and dates. Supports pagination.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'list_posts' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Post type key. Default "post".',
						),
						'status'    => array(
							'type'        => 'string',
							'description' => 'Post status (publish, draft, pending, future, private, any). Default "any".',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-50). Default 10.',
							'minimum'     => 1,
							'maximum'     => 50,
						),
						'page'      => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'minimum'     => 1,
						),
					),
				),
			),
			array(
				'name'         => 'get_post',
				'description'  => 'Get one post or page in full, including its content.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'get_post' ),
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
				'name'         => 'search_content',
				'description'  => 'Search post and page titles and content for a keyword.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'search_content' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'query' ),
					'properties' => array(
						'query'     => array(
							'type'        => 'string',
							'description' => 'The search keyword or phrase.',
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Restrict to one post type. Default: posts and pages.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-50). Default 10.',
							'minimum'     => 1,
							'maximum'     => 50,
						),
					),
				),
			),
			array(
				'name'         => 'create_post',
				'description'  => 'Create a new post or page. Created as draft unless another status is requested and permitted.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'create_post' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'title' ),
					'properties' => array(
						'title'     => array(
							'type'        => 'string',
							'description' => 'The post title.',
						),
						'content'   => array(
							'type'        => 'string',
							'description' => 'The post content (HTML allowed, filtered).',
						),
						'excerpt'   => array(
							'type'        => 'string',
							'description' => 'The post excerpt.',
						),
						'slug'      => array(
							'type'        => 'string',
							'description' => 'URL slug. Generated from the title when omitted.',
						),
						'status'    => array(
							'type'        => 'string',
							'description' => 'draft, pending, private, or publish. Default "draft".',
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Post type key. Default "post".',
						),
					),
				),
			),
			array(
				'name'         => 'update_post',
				'description'  => 'Update the title, content, excerpt, slug, or status of an existing post or page.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'update_post' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'      => array(
							'type'        => 'integer',
							'description' => 'The post ID.',
						),
						'title'   => array(
							'type'        => 'string',
							'description' => 'New title.',
						),
						'content' => array(
							'type'        => 'string',
							'description' => 'New content (HTML allowed, filtered).',
						),
						'excerpt' => array(
							'type'        => 'string',
							'description' => 'New excerpt.',
						),
						'slug'    => array(
							'type'        => 'string',
							'description' => 'New URL slug. Changing this changes the post permalink.',
						),
						'status'  => array(
							'type'        => 'string',
							'description' => 'New status: draft, pending, private, or publish.',
						),
					),
				),
			),
			array(
				'name'           => 'delete_post',
				'description'    => 'Move a post or page to the trash. Use restore_post to undo. Permanent deletion is refused unless the site has explicitly enabled it.',
				'capability'     => 'delete_posts',
				'is_write'       => true,
				'is_destructive' => true,
				'group'          => 'content',
				'callback'       => array( __CLASS__, 'delete_post' ),
				'input_schema'   => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'    => array(
							'type'        => 'integer',
							'description' => 'The post ID.',
						),
						'force' => array(
							'type'        => 'boolean',
							'description' => 'Delete permanently instead of trashing. Refused unless the site opts in. Default false.',
						),
					),
				),
			),
			array(
				'name'         => 'restore_post',
				'description'  => 'Restore a trashed post or page to its previous status.',
				'capability'   => 'delete_posts',
				'is_write'     => true,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'restore_post' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'The trashed post ID.',
						),
					),
				),
			),
			array(
				'name'         => 'set_post_meta',
				'description'  => 'Set one of a small, fixed set of post meta values. Use it to assign a page template: pass key "_wp_page_template" with the template slug, or "default" to clear it. Arbitrary meta keys cannot be written.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'content',
				'callback'     => array( __CLASS__, 'set_post_meta' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id', 'key' ),
					'properties' => array(
						'id'    => array(
							'type'        => 'integer',
							'description' => 'The post or page ID.',
						),
						'key'   => array(
							'type'        => 'string',
							'description' => 'Meta key. Only "_wp_page_template" is writable unless the site allows more.',
						),
						'value' => array(
							'type'        => 'string',
							'description' => 'The value to store. Omit or pass null to remove the meta entirely.',
						),
					),
				),
			),
		);
	}

	/**
	 * Meta keys this tool may write.
	 *
	 * A general purpose meta writer is an arbitrary write primitive: post meta
	 * is where plugins keep everything from prices to access rules, and no
	 * capability check distinguishes one key from another. So this is an
	 * allowlist, and the one key on it exists because assigning a page
	 * template has no other route.
	 *
	 * @since 1.4.0
	 * @return string[]
	 */
	private static function allowed_meta_keys() {
		/**
		 * Filters the post meta keys the set_post_meta tool may write.
		 *
		 * Adding a key here lets any connection allowed to call the tool write
		 * it on any post the bound user can edit.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $keys Meta keys.
		 */
		return (array) apply_filters( 'sokket_allowed_post_meta', array( '_wp_page_template' ) );
	}

	/**
	 * Tool: set_post_meta.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function set_post_meta( array $args ) {
		$post_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_write( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		// The tool capability is the outer gate; this post is the real one.
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to edit this post.', 'sokket-site-connector-for-mcp' ) );
		}

		$key     = isset( $args['key'] ) ? (string) $args['key'] : '';
		$allowed = self::allowed_meta_keys();

		if ( ! in_array( $key, $allowed, true ) ) {
			return new \WP_Error(
				'sokket_meta_key_not_allowed',
				sprintf(
					/* translators: %s: comma separated list of writable meta keys. */
					__( 'That meta key cannot be written. These can be: %s.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', $allowed )
				)
			);
		}

		$remove = ! isset( $args['value'] ) || null === $args['value'];
		$value  = $remove ? '' : sanitize_text_field( (string) $args['value'] );

		if ( '_wp_page_template' === $key && ! $remove ) {
			$check = self::validate_page_template( $post, $value );

			if ( is_wp_error( $check ) ) {
				return $check;
			}

			$value = $check;

			// "default" is stored as the absence of a template, not as a value.
			$remove = ( 'default' === $value );
		}

		if ( $remove ) {
			delete_post_meta( $post->ID, $key );
		} else {
			update_post_meta( $post->ID, $key, $value );
		}

		return array(
			'id'      => (int) $post->ID,
			'key'     => $key,
			'value'   => $remove ? null : $value,
			'removed' => $remove,
		);
	}

	/**
	 * Check a page template slug against the ones this theme offers.
	 *
	 * @since 1.4.0
	 *
	 * @param \WP_Post $post  Post the template is for.
	 * @param string   $value Template slug, or "default".
	 * @return string|\WP_Error
	 */
	private static function validate_page_template( \WP_Post $post, $value ) {
		if ( 'default' === $value || '' === $value ) {
			return 'default';
		}

		/*
		 * get_page_templates() covers block themes too -- it reads the
		 * customTemplates entries out of theme.json -- but it lives in an admin
		 * include that a REST request never loads.
		 */
		if ( ! function_exists( 'get_page_templates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/theme.php';
		}

		$templates = array_values( (array) get_page_templates( $post, $post->post_type ) );

		if ( ! in_array( $value, $templates, true ) ) {
			return new \WP_Error(
				'sokket_invalid_page_template',
				$templates
					? sprintf(
						/* translators: 1: the slug given, 2: comma separated list of available slugs. */
						__( '"%1$s" is not a template this theme offers for that post type. Available: %2$s.', 'sokket-site-connector-for-mcp' ),
						$value,
						implode( ', ', $templates )
					)
					: sprintf(
						/* translators: %s: the slug given. */
						__( '"%s" is not available: this theme offers no custom templates for that post type.', 'sokket-site-connector-for-mcp' ),
						$value
					)
			);
		}

		return $value;
	}

	/**
	 * Tool: get_site_info.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function get_site_info() {
		global $wpdb;

		$theme = wp_get_theme();

		return array(
			'site_name'           => get_bloginfo( 'name' ),
			'site_url'            => home_url(),
			'wordpress_version'   => get_bloginfo( 'version' ),
			'php_version'         => PHP_VERSION,
			'database_version'    => $wpdb->db_version(),
			'active_theme'        => array(
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'parent'  => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
			),
			'environment_type'    => wp_get_environment_type(),
			'locale'              => get_locale(),
			'timezone'            => wp_timezone_string(),
			'is_multisite'        => is_multisite(),
			'permalink_structure' => get_option( 'permalink_structure' ),
			'https'               => is_ssl(),
			'debug'               => array(
				'wp_debug'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'wp_debug_log'     => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
				'wp_debug_display' => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
			),
		);
	}

	/**
	 * Tool: list_plugins.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function list_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$updates = get_site_transient( 'update_plugins' );
		$result  = array();

		foreach ( get_plugins() as $file => $plugin ) {
			$result[] = array(
				'file'             => $file,
				'name'             => $plugin['Name'],
				'version'          => $plugin['Version'],
				'active'           => is_plugin_active( $file ),
				'update_available' => is_object( $updates ) && isset( $updates->response[ $file ] ),
			);
		}

		return array( 'plugins' => $result );
	}

	/**
	 * Tool: list_themes.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function list_themes() {
		$active = get_stylesheet();
		$result = array();

		foreach ( wp_get_themes() as $slug => $theme ) {
			$result[] = array(
				'slug'    => $slug,
				'name'    => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'active'  => $slug === $active,
				'parent'  => $theme->parent() ? $theme->parent()->get_stylesheet() : null,
			);
		}

		return array( 'themes' => $result );
	}

	/**
	 * Tool: get_php_error_log_tail.
	 *
	 * Reads only the file configured in the server's error_log ini setting;
	 * a caller can never supply a path. Capped at the last 100 lines.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_php_error_log_tail( array $args ) {
		$lines = isset( $args['lines'] ) ? absint( $args['lines'] ) : 50;
		$lines = max( 1, min( 100, $lines ) );

		$path = ini_get( 'error_log' );

		if ( empty( $path ) || 'syslog' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'sokket_no_error_log', __( 'No readable PHP error log file is configured on this server.', 'sokket-site-connector-for-mcp' ) );
		}

		try {
			$file = new \SplFileObject( $path, 'r' );
			$size = $file->getSize();

			// Read at most the trailing 128 KB of the file.
			$chunk = min( $size, 131072 );
			$file->fseek( $size - $chunk );
			$data = (string) $file->fread( $chunk );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'sokket_log_read_failed', __( 'The PHP error log could not be read.', 'sokket-site-connector-for-mcp' ) );
		}

		$all_lines = preg_split( '/\r\n|\r|\n/', trim( $data ) );
		$tail      = array_slice( $all_lines, -$lines );

		return array(
			'log_lines'    => $tail,
			'lines'        => count( $tail ),
			'log_size'     => $size,
			'truncated_to' => $chunk < $size ? '128KB tail' : 'full file',
		);
	}

	/**
	 * Tool: list_posts.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_posts( array $args ) {
		$post_type = self::validate_post_type( isset( $args['post_type'] ) ? $args['post_type'] : 'post' );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}

		$status  = isset( $args['status'] ) ? sanitize_key( $args['status'] ) : 'any';
		$allowed = array( 'publish', 'draft', 'pending', 'future', 'private', 'any' );
		if ( ! in_array( $status, $allowed, true ) ) {
			return new \WP_Error( 'sokket_invalid_status', __( 'Invalid post status filter.', 'sokket-site-connector-for-mcp' ) );
		}

		$per_page = isset( $args['per_page'] ) ? max( 1, min( 50, absint( $args['per_page'] ) ) ) : 10;
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;

		$query = new \WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => $status,
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$posts = array();
		foreach ( $query->posts as $post ) {
			if ( ! self::can_see_post( $post ) ) {
				continue;
			}

			$posts[] = array(
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'status'   => $post->post_status,
				'type'     => $post->post_type,
				'author'   => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'date'     => $post->post_date_gmt,
				'modified' => $post->post_modified_gmt,
				'link'     => get_permalink( $post ),
			);
		}

		return array(
			'posts'       => $posts,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
		);
	}

	/**
	 * Tool: get_post.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_post( array $args ) {
		$post_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to access this post.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'         => $post->ID,
			'title'      => get_the_title( $post ),
			'content'    => $post->post_content,
			'excerpt'    => $post->post_excerpt,
			'status'     => $post->post_status,
			'type'       => $post->post_type,
			'slug'       => $post->post_name,
			'author'     => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'date'       => $post->post_date_gmt,
			'modified'   => $post->post_modified_gmt,
			'link'       => get_permalink( $post ),
			'categories' => wp_get_post_terms( $post->ID, 'category', array( 'fields' => 'names' ) ),
			'tags'       => wp_get_post_terms( $post->ID, 'post_tag', array( 'fields' => 'names' ) ),
		);
	}

	/**
	 * Tool: search_content.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function search_content( array $args ) {
		$search = isset( $args['query'] ) ? sanitize_text_field( (string) $args['query'] ) : '';
		if ( '' === $search ) {
			return new \WP_Error( 'sokket_empty_query', __( 'A search query is required.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( isset( $args['post_type'] ) && '' !== $args['post_type'] ) {
			$post_type = self::validate_post_type( $args['post_type'] );
			if ( is_wp_error( $post_type ) ) {
				return $post_type;
			}
		} else {
			$post_type = array( 'post', 'page' );
		}

		$per_page = isset( $args['per_page'] ) ? max( 1, min( 50, absint( $args['per_page'] ) ) ) : 10;

		$query = new \WP_Query(
			array(
				's'              => $search,
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => $per_page,
			)
		);

		$results = array();
		foreach ( $query->posts as $post ) {
			if ( ! self::can_see_post( $post ) ) {
				continue;
			}

			$results[] = array(
				'id'      => $post->ID,
				'title'   => get_the_title( $post ),
				'status'  => $post->post_status,
				'type'    => $post->post_type,
				'link'    => get_permalink( $post ),
				'snippet' => wp_trim_words( wp_strip_all_tags( $post->post_content ), 40 ),
			);
		}

		return array(
			'results' => $results,
			'total'   => (int) $query->found_posts,
		);
	}

	/**
	 * Tool: create_post.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function create_post( array $args ) {
		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		if ( '' === $title ) {
			return new \WP_Error( 'sokket_missing_title', __( 'A title is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$post_type = self::validate_post_type( isset( $args['post_type'] ) ? $args['post_type'] : 'post' );
		if ( is_wp_error( $post_type ) ) {
			return $post_type;
		}

		$policy = PostTypePolicy::check_write( $post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		$status = self::validate_status( isset( $args['status'] ) ? $args['status'] : 'draft', $post_type );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$insert = array(
			'post_title'   => $title,
			'post_content' => isset( $args['content'] ) ? BlockContent::sanitize( (string) $args['content'] ) : '',
			'post_excerpt' => isset( $args['excerpt'] ) ? sanitize_textarea_field( (string) $args['excerpt'] ) : '',
			'post_status'  => $status,
			'post_type'    => $post_type,
			'post_author'  => get_current_user_id(),
		);

		// An empty slug is left out so WordPress derives one from the title.
		if ( isset( $args['slug'] ) ) {
			$slug = sanitize_title( (string) $args['slug'] );

			if ( '' !== $slug ) {
				$insert['post_name'] = $slug;
			}
		}

		$post_id = BlockContent::insert_post( $insert );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return array(
			'id'     => (int) $post_id,
			'status' => get_post_status( $post_id ),
			'slug'   => get_post_field( 'post_name', $post_id ),
			'link'   => get_permalink( $post_id ),
		);
	}

	/**
	 * Tool: update_post.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_post( array $args ) {
		$post_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_write( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to edit this post.', 'sokket-site-connector-for-mcp' ) );
		}

		$update = array( 'ID' => $post->ID );

		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $args['title'] );
		}

		if ( isset( $args['content'] ) ) {
			$update['post_content'] = BlockContent::sanitize( (string) $args['content'] );
		}

		if ( isset( $args['excerpt'] ) ) {
			$update['post_excerpt'] = sanitize_textarea_field( (string) $args['excerpt'] );
		}

		if ( isset( $args['slug'] ) ) {
			$slug = sanitize_title( (string) $args['slug'] );

			if ( '' === $slug ) {
				return new \WP_Error( 'sokket_invalid_slug', __( 'The slug is empty after sanitizing. Provide a slug with at least one alphanumeric character.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['post_name'] = $slug;
		}

		if ( isset( $args['status'] ) && $args['status'] !== $post->post_status ) {
			$status = self::validate_status( $args['status'], $post->post_type );
			if ( is_wp_error( $status ) ) {
				return $status;
			}
			$update['post_status'] = $status;
		}

		if ( count( $update ) < 2 ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide at least one field to update.', 'sokket-site-connector-for-mcp' ) );
		}

		$result = BlockContent::update_post( $update );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'id'     => $post->ID,
			'status' => get_post_status( $post->ID ),
			'slug'   => get_post_field( 'post_name', $post->ID ),
			'link'   => get_permalink( $post->ID ),
		);
	}

	/**
	 * Tool: delete_post.
	 *
	 * Trashes by default. Permanent deletion is the one action in this plugin
	 * that no other tool can undo, so it needs both an explicit force argument
	 * from the caller and an opt-in from the site.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function delete_post( array $args ) {
		$post_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to delete this post.', 'sokket-site-connector-for-mcp' ) );
		}

		$reserved = self::reserved_page_reason( $post->ID );
		if ( $reserved ) {
			return new \WP_Error( 'sokket_post_reserved', $reserved );
		}

		$force = ! empty( $args['force'] );

		if ( $force ) {
			/**
			 * Filters whether delete_post may permanently delete a post.
			 *
			 * False by default: the tool trashes instead, so a mistaken call is
			 * always recoverable from wp-admin.
			 *
			 * @since 1.2.0
			 *
			 * @param bool $allowed Whether permanent deletion is permitted.
			 * @param int  $post_id The post being deleted.
			 */
			if ( ! apply_filters( 'sokket_allow_permanent_delete', false, $post->ID ) ) {
				return new \WP_Error(
					'sokket_permanent_delete_disabled',
					__( 'Permanent deletion is disabled on this site. Omit "force" to move the post to the trash instead.', 'sokket-site-connector-for-mcp' )
				);
			}

			if ( ! wp_delete_post( $post->ID, true ) ) {
				return new \WP_Error( 'sokket_delete_failed', __( 'The post could not be deleted.', 'sokket-site-connector-for-mcp' ) );
			}

			return array(
				'id'      => $post->ID,
				'deleted' => 'permanent',
				'status'  => null,
			);
		}

		if ( 'trash' === $post->post_status ) {
			return new \WP_Error( 'sokket_already_trashed', __( 'This post is already in the trash.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! wp_trash_post( $post->ID ) ) {
			return new \WP_Error( 'sokket_trash_failed', __( 'The post could not be moved to the trash. Trash may be disabled on this site.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'      => $post->ID,
			'deleted' => 'trashed',
			'status'  => get_post_status( $post->ID ),
		);
	}

	/**
	 * Tool: restore_post.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function restore_post( array $args ) {
		$post_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( 'trash' !== $post->post_status ) {
			return new \WP_Error( 'sokket_post_not_trashed', __( 'This post is not in the trash.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to restore this post.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! wp_untrash_post( $post->ID ) ) {
			return new \WP_Error( 'sokket_restore_failed', __( 'The post could not be restored.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'     => $post->ID,
			'status' => get_post_status( $post->ID ),
			'link'   => get_permalink( $post->ID ),
		);
	}

	/**
	 * Reason a page is protected from deletion, or an empty string.
	 *
	 * Trashing the front page or the posts page breaks the site's navigation in
	 * a way that is not obvious from the tool response, so both are refused.
	 *
	 * @since 1.2.0
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function reserved_page_reason( $post_id ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $post_id ) {
			return __( 'This page is set as the site front page. Change the front page in Settings > Reading first.', 'sokket-site-connector-for-mcp' );
		}

		if ( (int) get_option( 'page_for_posts' ) === (int) $post_id ) {
			return __( 'This page is set as the posts page. Change the posts page in Settings > Reading first.', 'sokket-site-connector-for-mcp' );
		}

		return '';
	}

	/**
	 * Validate a post type argument against registration and user capability.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $post_type Raw post type value.
	 * @return string|\WP_Error Sanitized post type key or error.
	 */
	private static function validate_post_type( $post_type ) {
		$post_type = sanitize_key( (string) $post_type );
		$object    = get_post_type_object( $post_type );

		if ( ! $object ) {
			return new \WP_Error( 'sokket_invalid_post_type', __( 'Unknown post type.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( $object->cap->edit_posts ) ) {
			return new \WP_Error( 'sokket_post_type_forbidden', __( 'You are not allowed to work with this post type.', 'sokket-site-connector-for-mcp' ) );
		}

		return $post_type;
	}

	/**
	 * Validate a requested post status against the user's publish capability.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $status    Raw status value.
	 * @param string $post_type Post type the status applies to.
	 * @return string|\WP_Error Sanitized status or error.
	 */
	private static function validate_status( $status, $post_type ) {
		$status = sanitize_key( (string) $status );

		if ( ! in_array( $status, array( 'draft', 'pending', 'private', 'publish' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_status', __( 'Status must be draft, pending, private, or publish.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object || ! current_user_can( $object->cap->publish_posts ) ) {
				return new \WP_Error( 'sokket_cannot_publish', __( 'You are not allowed to publish this post type.', 'sokket-site-connector-for-mcp' ) );
			}
		}

		return $status;
	}

	/**
	 * Whether the current user may see a post in listings.
	 *
	 * Published content is visible to any connected user with the tool's
	 * capability; anything else requires edit permission on that post.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function can_see_post( \WP_Post $post ) {
		if ( 'publish' === $post->post_status ) {
			return true;
		}

		return current_user_can( 'edit_post', $post->ID );
	}
}
