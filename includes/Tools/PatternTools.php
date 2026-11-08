<?php
/**
 * Block pattern tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads registered and user block patterns, and writes user patterns.
 *
 * WordPress has two unrelated kinds of pattern. Registered patterns live in
 * WP_Block_Patterns_Registry: core's own, the files in a theme's `patterns/`
 * directory, and anything a plugin registers in PHP. They are referenced from
 * markup with `<!-- wp:pattern {"slug":"…"} /-->` and cannot be edited. User
 * patterns are `wp_block` posts created in the editor, and they come in two
 * flavours that look identical in the posts table:
 *
 *  - synced: the old "reusable block". Inserted as `<!-- wp:block {"ref":ID} /-->`,
 *    so editing the pattern changes every place it is used.
 *  - unsynced: a starting point whose markup is copied in on insertion. Marked
 *    by the post meta `wp_pattern_sync_status` = `unsynced`.
 *
 * Getting that meta wrong silently turns one into the other, which is why
 * these tools take a plain `synced` boolean and own the meta themselves.
 *
 * This class deliberately never calls _load_remote_block_patterns() or its
 * siblings. Core's REST endpoint does, and they fetch from the WordPress.org
 * pattern directory -- an outbound request this plugin must never make. Only
 * patterns already registered locally are listed.
 *
 * @since 1.5.0
 */
final class PatternTools {

	/**
	 * Post type of user patterns.
	 *
	 * @since 1.5.0
	 * @var string
	 */
	const POST_TYPE = 'wp_block';

	/**
	 * Taxonomy holding user pattern categories.
	 *
	 * @since 1.5.0
	 * @var string
	 */
	const TAXONOMY = 'wp_pattern_category';

	/**
	 * Meta key that marks a user pattern as unsynced.
	 *
	 * @since 1.5.0
	 * @var string
	 */
	const SYNC_META = 'wp_pattern_sync_status';

	/**
	 * Most categories one pattern may be given in a single call.
	 *
	 * @since 1.5.0
	 * @var int
	 */
	const MAX_CATEGORIES = 20;

	/**
	 * Most user patterns scanned for a listing.
	 *
	 * @since 1.5.0
	 * @var int
	 */
	const MAX_USER_PATTERNS = 500;

	/**
	 * Tool definitions.
	 *
	 * @since 1.5.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_patterns',
				'description'  => 'List block patterns: the ones the theme, core and plugins register, and the user patterns saved on this site. Each result says how to insert it — registered patterns and synced user patterns have a one-line reference block; unsynced user patterns are copied in, so fetch their markup with get_pattern. Reuse a theme\'s own patterns before composing a layout from scratch.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'patterns',
				'callback'     => array( __CLASS__, 'list_patterns' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'source'     => array(
							'type'        => 'string',
							'description' => '"registered" for theme, core and plugin patterns, "user" for patterns saved on this site. Default: both.',
							'enum'        => array( 'registered', 'user', 'all' ),
						),
						'category'   => array(
							'type'        => 'string',
							'description' => 'Only patterns in this category slug, for example "header" or "footer". The response lists every category in use.',
						),
						'block_type' => array(
							'type'        => 'string',
							'description' => 'Only registered patterns declared for this block type, for example "core/template-part/header" for header layouts.',
						),
						'search'     => array(
							'type'        => 'string',
							'description' => 'Case-insensitive match against the name, title, description and keywords.',
						),
						'page'       => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
						),
						'per_page'   => array(
							'type'        => 'integer',
							'description' => 'Results per page, 1-50. Default 20.',
						),
					),
				),
			),
			array(
				'name'         => 'get_pattern',
				'description'  => 'Get one block pattern in full, including its block markup. Pass a registered pattern name such as "twentytwentyfive/banner-intro", or the id of a user pattern.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'patterns',
				'callback'     => array( __CLASS__, 'get_pattern' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'name' => array(
							'type'        => 'string',
							'description' => 'Registered pattern name, or "core/block/<id>" for a user pattern. Either this or id is required.',
						),
						'id'   => array(
							'type'        => 'integer',
							'description' => 'User pattern post id.',
						),
					),
				),
			),
			array(
				'name'         => 'create_pattern',
				'description'  => 'Save block markup as a user pattern. Unsynced (the default) makes a reusable starting layout whose markup is copied wherever it is inserted. Synced makes a single shared block: inserting it adds a reference, and editing the pattern later changes every page that uses it.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'patterns',
				'callback'     => array( __CLASS__, 'create_pattern' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'title'      => array(
							'type'        => 'string',
							'description' => 'Pattern name shown in the inserter.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'Block markup.',
						),
						'synced'     => array(
							'type'        => 'boolean',
							'description' => 'Whether the pattern is synced. Default false.',
						),
						'categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Pattern category names or slugs. Categories that do not exist yet are created when the user may manage categories.',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => 'publish (the default, available in the inserter) or draft.',
							'enum'        => array( 'publish', 'draft' ),
						),
					),
					'required'   => array( 'title', 'content' ),
				),
			),
			array(
				'name'         => 'update_pattern',
				'description'  => 'Change a user pattern\'s title, markup, sync mode, categories or status. Registered patterns come from code and cannot be edited; save a copy with create_pattern instead. Changing the markup of a synced pattern changes every page that uses it.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'patterns',
				'callback'     => array( __CLASS__, 'update_pattern' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'         => array(
							'type'        => 'integer',
							'description' => 'User pattern post id.',
						),
						'title'      => array(
							'type'        => 'string',
							'description' => 'New name.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'New block markup.',
						),
						'synced'     => array(
							'type'        => 'boolean',
							'description' => 'Switch between synced and unsynced.',
						),
						'categories' => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => 'Replaces the pattern\'s categories. Pass an empty list to remove them all.',
						),
						'status'     => array(
							'type'        => 'string',
							'description' => 'publish or draft.',
							'enum'        => array( 'publish', 'draft' ),
						),
					),
					'required'   => array( 'id' ),
				),
			),
		);
	}

	/**
	 * Tool: list_patterns.
	 *
	 * @since 1.5.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_patterns( array $args ) {
		$source = isset( $args['source'] ) ? sanitize_key( (string) $args['source'] ) : 'all';

		if ( ! in_array( $source, array( 'registered', 'user', 'all' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_source', __( 'Source must be registered, user, or all.', 'sokket-site-connector-for-mcp' ) );
		}

		$category   = isset( $args['category'] ) ? sanitize_title( (string) $args['category'] ) : '';
		$block_type = isset( $args['block_type'] ) ? sanitize_text_field( (string) $args['block_type'] ) : '';
		$search     = isset( $args['search'] ) ? strtolower( sanitize_text_field( (string) $args['search'] ) ) : '';
		$per_page   = isset( $args['per_page'] ) ? max( 1, min( 50, absint( $args['per_page'] ) ) ) : 20;
		$page       = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;

		$patterns = array();

		if ( 'user' !== $source ) {
			foreach ( \WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern ) {
				$patterns[] = self::describe_registered( $pattern, false );
			}
		}

		// A block_type filter only means something for registered patterns.
		if ( 'registered' !== $source && '' === $block_type ) {
			foreach ( self::user_pattern_posts() as $post ) {
				$patterns[] = self::describe_user( $post, false );
			}
		}

		$patterns = array_values(
			array_filter(
				$patterns,
				static function ( $pattern ) use ( $category, $block_type, $search ) {
					if ( '' !== $category && ! in_array( $category, $pattern['categories'], true ) ) {
						return false;
					}

					if ( '' !== $block_type && ! in_array( $block_type, isset( $pattern['block_types'] ) ? $pattern['block_types'] : array(), true ) ) {
						return false;
					}

					if ( '' === $search ) {
						return true;
					}

					$haystack = strtolower(
						implode(
							' ',
							array(
								$pattern['name'],
								$pattern['title'],
								isset( $pattern['description'] ) ? $pattern['description'] : '',
								isset( $pattern['keywords'] ) ? implode( ' ', $pattern['keywords'] ) : '',
							)
						)
					);

					return false !== strpos( $haystack, $search );
				}
			)
		);

		$total = count( $patterns );

		return array(
			'patterns'    => array_slice( $patterns, ( $page - 1 ) * $per_page, $per_page ),
			'total'       => $total,
			'page'        => $page,
			'total_pages' => (int) ceil( $total / $per_page ),
			'categories'  => self::category_index(),
		);
	}

	/**
	 * Tool: get_pattern.
	 *
	 * @since 1.5.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_pattern( array $args ) {
		$name = isset( $args['name'] ) ? trim( (string) $args['name'] ) : '';
		$id   = isset( $args['id'] ) ? absint( $args['id'] ) : 0;

		// The editor names user patterns core/block/<id>; accept that form too.
		if ( ! $id && preg_match( '#^core/block/(\d+)$#', $name, $matches ) ) {
			$id = (int) $matches[1];
		}

		if ( $id ) {
			$post = self::load_user_pattern( $id, 'read_post' );

			return is_wp_error( $post ) ? $post : self::describe_user( $post, true );
		}

		if ( '' === $name ) {
			return new \WP_Error( 'sokket_missing_pattern', __( 'Pass either a pattern name or a user pattern id.', 'sokket-site-connector-for-mcp' ) );
		}

		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( $name );

		if ( ! $pattern ) {
			return new \WP_Error(
				'sokket_pattern_not_found',
				__( 'No pattern is registered with that name. Call list_patterns to see what is available.', 'sokket-site-connector-for-mcp' )
			);
		}

		return self::describe_registered( $pattern, true );
	}

	/**
	 * Tool: create_pattern.
	 *
	 * @since 1.5.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function create_pattern( array $args ) {
		$type = get_post_type_object( self::POST_TYPE );

		// Core maps create_posts for patterns to publish_posts.
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			return new \WP_Error( 'sokket_pattern_forbidden', __( 'You are not allowed to create patterns.', 'sokket-site-connector-for-mcp' ) );
		}

		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		if ( '' === $title ) {
			return new \WP_Error( 'sokket_missing_title', __( 'A title is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$content = isset( $args['content'] ) ? BlockContent::sanitize( (string) $args['content'] ) : '';
		if ( '' === trim( $content ) ) {
			return new \WP_Error( 'sokket_missing_content', __( 'Pattern content is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$status = self::validate_status( isset( $args['status'] ) ? $args['status'] : 'publish' );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		// Resolve categories before writing anything, so a refusal leaves no orphan post.
		$terms = isset( $args['categories'] ) ? self::resolve_categories( $args['categories'] ) : array();
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$post_id = BlockContent::insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => $status,
				'post_author'  => get_current_user_id(),
			)
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$saved = self::apply_terms_and_sync( $post_id, $terms, ! empty( $args['synced'] ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$result            = self::describe_user( get_post( $post_id ), false );
		$result['created'] = true;

		return $result;
	}

	/**
	 * Tool: update_pattern.
	 *
	 * @since 1.5.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_pattern( array $args ) {
		$post = self::load_user_pattern( isset( $args['id'] ) ? absint( $args['id'] ) : 0, 'edit_post' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$update = array( 'ID' => $post->ID );

		if ( isset( $args['title'] ) ) {
			$title = sanitize_text_field( (string) $args['title'] );

			if ( '' === $title ) {
				return new \WP_Error( 'sokket_missing_title', __( 'The title cannot be empty.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['post_title'] = $title;
		}

		if ( isset( $args['content'] ) ) {
			$content = BlockContent::sanitize( (string) $args['content'] );

			if ( '' === trim( $content ) ) {
				return new \WP_Error( 'sokket_missing_content', __( 'Pattern content cannot be empty.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['post_content'] = $content;
		}

		if ( isset( $args['status'] ) && $args['status'] !== $post->post_status ) {
			$status = self::validate_status( $args['status'] );
			if ( is_wp_error( $status ) ) {
				return $status;
			}

			$update['post_status'] = $status;
		}

		$terms = null;
		if ( isset( $args['categories'] ) ) {
			$terms = self::resolve_categories( $args['categories'] );
			if ( is_wp_error( $terms ) ) {
				return $terms;
			}
		}

		$sync       = isset( $args['synced'] ) ? (bool) $args['synced'] : null;
		$was_synced = self::is_synced( $post );

		if ( count( $update ) < 2 && null === $terms && null === $sync ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide at least one field to update.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( count( $update ) > 1 ) {
			$result = BlockContent::update_post( $update );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$saved = self::apply_terms_and_sync( $post->ID, $terms, $sync );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$result            = self::describe_user( get_post( $post->ID ), false );
		$result['created'] = false;

		if ( true === $sync && ! $was_synced ) {
			$result['note'] = __( 'Now synced. Places that already copied this pattern\'s markup keep their copy; only new insertions use the shared reference.', 'sokket-site-connector-for-mcp' );
		} elseif ( false === $sync && $was_synced ) {
			$result['note'] = __( 'Now unsynced. Existing wp:block references to it still render it, but the inserter now copies the markup instead of adding a reference.', 'sokket-site-connector-for-mcp' );
		}

		return $result;
	}

	/**
	 * Set categories and the sync meta on a saved user pattern.
	 *
	 * Terms are set with wp_set_object_terms() rather than tax_input, which
	 * wp_insert_post() silently drops when the user cannot assign them.
	 *
	 * @since 1.5.0
	 *
	 * @param int        $post_id Pattern post id.
	 * @param int[]|null $terms   Term ids, or null to leave categories alone.
	 * @param bool|null  $synced  Sync mode, or null to leave it alone.
	 * @return true|\WP_Error
	 */
	private static function apply_terms_and_sync( $post_id, $terms, $synced ) {
		if ( null !== $terms ) {
			$set = wp_set_object_terms( $post_id, $terms, self::TAXONOMY, false );

			if ( is_wp_error( $set ) ) {
				return $set;
			}
		}

		if ( true === $synced ) {
			delete_post_meta( $post_id, self::SYNC_META );
		} elseif ( false === $synced ) {
			update_post_meta( $post_id, self::SYNC_META, 'unsynced' );
		}

		return true;
	}

	/**
	 * Load a user pattern and check a capability on it.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $id  Post id.
	 * @param string $cap Meta capability to check: read_post or edit_post.
	 * @return \WP_Post|\WP_Error
	 */
	private static function load_user_pattern( $id, $cap ) {
		$post = $id ? get_post( $id ) : null;

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'sokket_pattern_not_found', __( 'No user pattern exists with that id.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'trash' === $post->post_status ) {
			return new \WP_Error( 'sokket_pattern_trashed', __( 'That pattern is in the trash. Restore it with restore_post first.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( $cap, $post->ID ) ) {
			return new \WP_Error( 'sokket_pattern_forbidden', __( 'You are not allowed to access this pattern.', 'sokket-site-connector-for-mcp' ) );
		}

		return $post;
	}

	/**
	 * Resolve category names or slugs to term ids, creating missing ones.
	 *
	 * Validates the whole list first and only creates terms once every entry is
	 * known to be usable, so a refusal never leaves half the categories behind.
	 *
	 * @since 1.5.0
	 *
	 * @param mixed $categories Raw categories argument.
	 * @return int[]|\WP_Error
	 */
	private static function resolve_categories( $categories ) {
		if ( ! is_array( $categories ) ) {
			return new \WP_Error( 'sokket_invalid_categories', __( 'Categories must be a list of names or slugs.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( count( $categories ) > self::MAX_CATEGORIES ) {
			return new \WP_Error(
				'sokket_too_many_categories',
				sprintf(
					/* translators: %d: maximum number of categories. */
					__( 'A pattern can be given at most %d categories at once.', 'sokket-site-connector-for-mcp' ),
					self::MAX_CATEGORIES
				)
			);
		}

		$ids     = array();
		$missing = array();

		foreach ( $categories as $category ) {
			$category = is_scalar( $category ) ? sanitize_text_field( (string) $category ) : '';

			if ( '' === $category ) {
				return new \WP_Error( 'sokket_invalid_categories', __( 'Category names cannot be empty.', 'sokket-site-connector-for-mcp' ) );
			}

			$term = get_term_by( 'slug', sanitize_title( $category ), self::TAXONOMY );

			if ( ! $term ) {
				$term = get_term_by( 'name', $category, self::TAXONOMY );
			}

			if ( $term ) {
				$ids[] = (int) $term->term_id;
			} else {
				$missing[] = $category;
			}
		}

		if ( $missing ) {
			$taxonomy = get_taxonomy( self::TAXONOMY );

			if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
				return new \WP_Error(
					'sokket_category_forbidden',
					sprintf(
						/* translators: %s: comma separated list of category names. */
						__( 'These pattern categories do not exist and you are not allowed to create them: %s.', 'sokket-site-connector-for-mcp' ),
						implode( ', ', $missing )
					)
				);
			}

			foreach ( $missing as $name ) {
				$created = wp_insert_term( $name, self::TAXONOMY );

				if ( is_wp_error( $created ) ) {
					return $created;
				}

				$ids[] = (int) $created['term_id'];
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Validate a pattern status.
	 *
	 * @since 1.5.0
	 *
	 * @param mixed $status Raw status.
	 * @return string|\WP_Error
	 */
	private static function validate_status( $status ) {
		$status = sanitize_key( (string) $status );

		if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_status', __( 'Status must be publish or draft.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'publish' === $status ) {
			$type = get_post_type_object( self::POST_TYPE );

			if ( ! $type || ! current_user_can( $type->cap->publish_posts ) ) {
				return new \WP_Error( 'sokket_cannot_publish', __( 'You are not allowed to publish patterns.', 'sokket-site-connector-for-mcp' ) );
			}
		}

		return $status;
	}

	/**
	 * User pattern posts the current user may read.
	 *
	 * @since 1.5.0
	 * @return \WP_Post[]
	 */
	private static function user_pattern_posts() {
		$query = new \WP_Query(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => self::MAX_USER_PATTERNS,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => true,
			)
		);

		return array_values(
			array_filter(
				$query->posts,
				static function ( $post ) {
					return current_user_can( 'read_post', $post->ID );
				}
			)
		);
	}

	/**
	 * Whether a user pattern is synced.
	 *
	 * @since 1.5.0
	 *
	 * @param \WP_Post $post Pattern post.
	 * @return bool
	 */
	private static function is_synced( \WP_Post $post ) {
		return 'unsynced' !== get_post_meta( $post->ID, self::SYNC_META, true );
	}

	/**
	 * Response shape for a registered pattern.
	 *
	 * @since 1.5.0
	 *
	 * @param array $pattern      Registry entry.
	 * @param bool  $with_content Whether to include the markup.
	 * @return array
	 */
	private static function describe_registered( array $pattern, $with_content ) {
		$data = array(
			'name'           => (string) $pattern['name'],
			'title'          => isset( $pattern['title'] ) ? (string) $pattern['title'] : '',
			'description'    => isset( $pattern['description'] ) ? (string) $pattern['description'] : '',
			'source'         => 'registered',
			'categories'     => isset( $pattern['categories'] ) ? array_values( (array) $pattern['categories'] ) : array(),
			'keywords'       => isset( $pattern['keywords'] ) ? array_values( (array) $pattern['keywords'] ) : array(),
			'block_types'    => isset( $pattern['blockTypes'] ) ? array_values( (array) $pattern['blockTypes'] ) : array(),
			'template_types' => isset( $pattern['templateTypes'] ) ? array_values( (array) $pattern['templateTypes'] ) : array(),
			'post_types'     => isset( $pattern['postTypes'] ) ? array_values( (array) $pattern['postTypes'] ) : array(),
			'inserter'       => ! isset( $pattern['inserter'] ) || (bool) $pattern['inserter'],
			'reference'      => '<!-- wp:pattern ' . wp_json_encode( array( 'slug' => (string) $pattern['name'] ), JSON_UNESCAPED_SLASHES ) . ' /-->',
		);

		if ( $with_content ) {
			$data['content'] = isset( $pattern['content'] ) ? (string) $pattern['content'] : '';
		}

		return $data;
	}

	/**
	 * Response shape for a user pattern.
	 *
	 * @since 1.5.0
	 *
	 * @param \WP_Post $post         Pattern post.
	 * @param bool     $with_content Whether to include the markup.
	 * @return array
	 */
	private static function describe_user( \WP_Post $post, $with_content ) {
		$synced = self::is_synced( $post );
		$terms  = get_the_terms( $post->ID, self::TAXONOMY );

		$data = array(
			'id'          => (int) $post->ID,
			'name'        => 'core/block/' . $post->ID,
			'title'       => get_the_title( $post ),
			'source'      => 'user',
			'synced'      => $synced,
			'status'      => $post->post_status,
			'categories'  => is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'slug' ) ) : array(),
			'modified'    => $post->post_modified_gmt,
			'reference'   => $synced ? '<!-- wp:block {"ref":' . (int) $post->ID . '} /-->' : null,
			'insert_hint' => $synced
				? __( 'Insert the reference block; the pattern renders from this one shared copy.', 'sokket-site-connector-for-mcp' )
				: __( 'Unsynced: copy the markup from get_pattern into the page or template.', 'sokket-site-connector-for-mcp' ),
		);

		if ( $with_content ) {
			$data['content'] = $post->post_content;
		}

		return $data;
	}

	/**
	 * Every pattern category in use, registered and user-defined.
	 *
	 * @since 1.5.0
	 * @return array
	 */
	private static function category_index() {
		$registered = array();

		foreach ( \WP_Block_Pattern_Categories_Registry::get_instance()->get_all_registered() as $category ) {
			$registered[] = array(
				'slug'  => (string) $category['name'],
				'label' => isset( $category['label'] ) ? (string) $category['label'] : (string) $category['name'],
			);
		}

		$user  = array();
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'number'     => 200,
			)
		);

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$user[] = array(
					'slug'  => $term->slug,
					'label' => $term->name,
					'count' => (int) $term->count,
				);
			}
		}

		return array(
			'registered' => $registered,
			'user'       => $user,
		);
	}
}
