<?php
/**
 * Taxonomy and term tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reading taxonomies, creating and editing terms, and assigning them to posts.
 *
 * Every taxonomy carries its own capability set, so the static capability on
 * each definition is only the outer gate: the callbacks additionally check the
 * requested taxonomy's own edit_terms / assign_terms capability.
 *
 * @since 1.1.0
 */
final class TaxonomyTools {

	/**
	 * Tool definitions.
	 *
	 * @since 1.1.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_taxonomies',
				'description'  => 'List the taxonomies registered on this site, which post types they apply to, and whether they are hierarchical.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'taxonomy',
				'callback'     => array( __CLASS__, 'list_taxonomies' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Only taxonomies attached to this post type.',
						),
					),
				),
			),
			array(
				'name'         => 'list_terms',
				'description'  => 'List the terms in a taxonomy with id, name, slug, parent, and post count.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'taxonomy',
				'callback'     => array( __CLASS__, 'list_terms' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy' ),
					'properties' => array(
						'taxonomy'   => array(
							'type'        => 'string',
							'description' => 'Taxonomy key, for example "category" or "post_tag".',
						),
						'search'     => array(
							'type'        => 'string',
							'description' => 'Filter terms by name.',
						),
						'parent'     => array(
							'type'        => 'integer',
							'description' => 'Only direct children of this term id.',
						),
						'hide_empty' => array(
							'type'        => 'boolean',
							'description' => 'Exclude terms with no posts. Default false.',
						),
						'per_page'   => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-100). Default 50.',
							'minimum'     => 1,
							'maximum'     => 100,
						),
						'page'       => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'minimum'     => 1,
						),
					),
				),
			),
			array(
				'name'         => 'create_term',
				'description'  => 'Create a new term in a taxonomy, for example a category or tag.',
				'capability'   => 'manage_categories',
				'is_write'     => true,
				'group'        => 'taxonomy',
				'callback'     => array( __CLASS__, 'create_term' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy', 'name' ),
					'properties' => array(
						'taxonomy'    => array(
							'type'        => 'string',
							'description' => 'Taxonomy key, for example "category" or "post_tag".',
						),
						'name'        => array(
							'type'        => 'string',
							'description' => 'The term name.',
						),
						'slug'        => array(
							'type'        => 'string',
							'description' => 'Optional slug. Generated from the name when omitted.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Optional term description.',
						),
						'parent'      => array(
							'type'        => 'integer',
							'description' => 'Parent term id, for hierarchical taxonomies only.',
						),
					),
				),
			),
			array(
				'name'         => 'update_term',
				'description'  => 'Rename an existing term or change its slug, description, or parent.',
				'capability'   => 'manage_categories',
				'is_write'     => true,
				'group'        => 'taxonomy',
				'callback'     => array( __CLASS__, 'update_term' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy', 'term_id' ),
					'properties' => array(
						'taxonomy'    => array(
							'type'        => 'string',
							'description' => 'Taxonomy key, for example "category" or "post_tag".',
						),
						'term_id'     => array(
							'type'        => 'integer',
							'description' => 'The term id.',
						),
						'name'        => array(
							'type'        => 'string',
							'description' => 'New term name.',
						),
						'slug'        => array(
							'type'        => 'string',
							'description' => 'New slug. Changing this changes the term archive URL.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'New term description.',
						),
						'parent'      => array(
							'type'        => 'integer',
							'description' => 'New parent term id, or 0 for no parent. Hierarchical taxonomies only.',
						),
					),
				),
			),
			array(
				'name'           => 'delete_term',
				'description'    => 'Delete a term from a taxonomy. Posts using the term are not deleted, they simply lose the assignment.',
				'capability'     => 'manage_categories',
				'is_write'       => true,
				'is_destructive' => true,
				'group'          => 'taxonomy',
				'callback'       => array( __CLASS__, 'delete_term' ),
				'input_schema'   => array(
					'type'       => 'object',
					'required'   => array( 'taxonomy', 'term_id' ),
					'properties' => array(
						'taxonomy' => array(
							'type'        => 'string',
							'description' => 'Taxonomy key, for example "category" or "post_tag".',
						),
						'term_id'  => array(
							'type'        => 'integer',
							'description' => 'The term id.',
						),
					),
				),
			),
			array(
				'name'         => 'assign_terms',
				'description'  => 'Assign existing terms to a post. Terms may be given as ids or as exact names or slugs; unknown terms are reported rather than created, so use create_term first when needed.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'taxonomy',
				'callback'     => array( __CLASS__, 'assign_terms' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'taxonomy', 'terms' ),
					'properties' => array(
						'post_id'  => array(
							'type'        => 'integer',
							'description' => 'The post id.',
						),
						'taxonomy' => array(
							'type'        => 'string',
							'description' => 'Taxonomy key, for example "category" or "post_tag".',
						),
						'terms'    => array(
							'type'        => 'array',
							'description' => 'Term ids, names, or slugs.',
							'items'       => array(
								'type' => array( 'string', 'integer' ),
							),
						),
						'append'   => array(
							'type'        => 'boolean',
							'description' => 'Add to the post\'s existing terms instead of replacing them. Default false.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_taxonomies.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_taxonomies( array $args ) {
		if ( isset( $args['post_type'] ) && '' !== $args['post_type'] ) {
			$post_type = sanitize_key( (string) $args['post_type'] );

			if ( ! get_post_type_object( $post_type ) ) {
				return new \WP_Error( 'sokket_invalid_post_type', __( 'Unknown post type.', 'sokket-site-connector-for-mcp' ) );
			}

			$taxonomies = get_object_taxonomies( $post_type, 'objects' );
		} else {
			$taxonomies = get_taxonomies( array(), 'objects' );
		}

		$result = array();

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				continue;
			}

			$result[] = array(
				'name'         => $taxonomy->name,
				'label'        => $taxonomy->label,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'public'       => (bool) $taxonomy->public,
				'post_types'   => array_values( (array) $taxonomy->object_type ),
				'can_create'   => current_user_can( $taxonomy->cap->edit_terms ),
			);
		}

		return array( 'taxonomies' => $result );
	}

	/**
	 * Tool: list_terms.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_terms( array $args ) {
		$taxonomy = self::validate_taxonomy( isset( $args['taxonomy'] ) ? $args['taxonomy'] : '', 'assign_terms' );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$per_page = isset( $args['per_page'] ) ? max( 1, min( 100, absint( $args['per_page'] ) ) ) : 50;
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;

		$query_args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => ! empty( $args['hide_empty'] ),
			'number'     => $per_page,
			'offset'     => ( $page - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( isset( $args['search'] ) && '' !== $args['search'] ) {
			$query_args['search'] = sanitize_text_field( (string) $args['search'] );
		}

		if ( isset( $args['parent'] ) ) {
			$query_args['parent'] = absint( $args['parent'] );
		}

		$terms = get_terms( $query_args );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$total = wp_count_terms(
			array_merge(
				$query_args,
				array(
					'number' => 0,
					'offset' => 0,
				)
			)
		);

		$result = array();
		foreach ( $terms as $term ) {
			$result[] = self::describe( $term );
		}

		return array(
			'terms'    => $result,
			'taxonomy' => $taxonomy,
			'total'    => is_wp_error( $total ) ? count( $result ) : (int) $total,
			'page'     => $page,
		);
	}

	/**
	 * Tool: create_term.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function create_term( array $args ) {
		$taxonomy = self::validate_taxonomy( isset( $args['taxonomy'] ) ? $args['taxonomy'] : '', 'edit_terms' );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$name = isset( $args['name'] ) ? sanitize_text_field( (string) $args['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'sokket_missing_term_name', __( 'A term name is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$term_args = array();

		if ( isset( $args['slug'] ) && '' !== $args['slug'] ) {
			$term_args['slug'] = sanitize_title( (string) $args['slug'] );
		}

		if ( isset( $args['description'] ) ) {
			$term_args['description'] = sanitize_textarea_field( (string) $args['description'] );
		}

		if ( ! empty( $args['parent'] ) ) {
			$taxonomy_object = get_taxonomy( $taxonomy );

			if ( ! $taxonomy_object->hierarchical ) {
				return new \WP_Error( 'sokket_taxonomy_not_hierarchical', __( 'This taxonomy does not support parent terms.', 'sokket-site-connector-for-mcp' ) );
			}

			$parent = get_term( absint( $args['parent'] ), $taxonomy );

			if ( ! $parent || is_wp_error( $parent ) ) {
				return new \WP_Error( 'sokket_parent_not_found', __( 'The parent term does not exist in this taxonomy.', 'sokket-site-connector-for-mcp' ) );
			}

			$term_args['parent'] = $parent->term_id;
		}

		$created = wp_insert_term( $name, $taxonomy, $term_args );
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$term = get_term( $created['term_id'], $taxonomy );

		return self::describe( $term );
	}

	/**
	 * Tool: update_term.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_term( array $args ) {
		$taxonomy = self::validate_taxonomy( isset( $args['taxonomy'] ) ? $args['taxonomy'] : '', 'edit_terms' );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$term = self::validate_term( isset( $args['term_id'] ) ? $args['term_id'] : 0, $taxonomy );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		// The taxonomy-wide gate above is the outer check; editing this
		// particular term is a separate capability.
		if ( ! current_user_can( 'edit_term', $term->term_id ) ) {
			return new \WP_Error( 'sokket_term_forbidden', __( 'You are not allowed to edit this term.', 'sokket-site-connector-for-mcp' ) );
		}

		$update = array();

		if ( isset( $args['name'] ) ) {
			$name = sanitize_text_field( (string) $args['name'] );

			if ( '' === $name ) {
				return new \WP_Error( 'sokket_missing_term_name', __( 'The term name cannot be empty.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['name'] = $name;
		}

		if ( isset( $args['slug'] ) ) {
			$slug = sanitize_title( (string) $args['slug'] );

			if ( '' === $slug ) {
				return new \WP_Error( 'sokket_invalid_slug', __( 'The slug is empty after sanitizing. Provide a slug with at least one alphanumeric character.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['slug'] = $slug;
		}

		if ( isset( $args['description'] ) ) {
			$update['description'] = sanitize_textarea_field( (string) $args['description'] );
		}

		if ( isset( $args['parent'] ) ) {
			$parent_id = absint( $args['parent'] );

			if ( $parent_id > 0 ) {
				$taxonomy_object = get_taxonomy( $taxonomy );

				if ( ! $taxonomy_object->hierarchical ) {
					return new \WP_Error( 'sokket_taxonomy_not_hierarchical', __( 'This taxonomy does not support parent terms.', 'sokket-site-connector-for-mcp' ) );
				}

				if ( $parent_id === (int) $term->term_id ) {
					return new \WP_Error( 'sokket_term_parent_self', __( 'A term cannot be its own parent.', 'sokket-site-connector-for-mcp' ) );
				}

				$parent = get_term( $parent_id, $taxonomy );

				if ( ! $parent || is_wp_error( $parent ) ) {
					return new \WP_Error( 'sokket_parent_not_found', __( 'The parent term does not exist in this taxonomy.', 'sokket-site-connector-for-mcp' ) );
				}

				// Reparenting a term under its own descendant orphans the branch.
				if ( in_array( (int) $term->term_id, get_ancestors( $parent_id, $taxonomy, 'taxonomy' ), true ) ) {
					return new \WP_Error( 'sokket_term_parent_descendant', __( 'The chosen parent is a descendant of this term.', 'sokket-site-connector-for-mcp' ) );
				}

				$update['parent'] = $parent_id;
			} else {
				$update['parent'] = 0;
			}
		}

		if ( empty( $update ) ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide at least one field to update.', 'sokket-site-connector-for-mcp' ) );
		}

		$updated = wp_update_term( $term->term_id, $taxonomy, $update );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return self::describe( get_term( $term->term_id, $taxonomy ) );
	}

	/**
	 * Tool: delete_term.
	 *
	 * @since 1.2.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function delete_term( array $args ) {
		$taxonomy = self::validate_taxonomy( isset( $args['taxonomy'] ) ? $args['taxonomy'] : '', 'delete_terms' );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		$term = self::validate_term( isset( $args['term_id'] ) ? $args['term_id'] : 0, $taxonomy );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		if ( ! current_user_can( 'delete_term', $term->term_id ) ) {
			return new \WP_Error( 'sokket_term_forbidden', __( 'You are not allowed to delete this term.', 'sokket-site-connector-for-mcp' ) );
		}

		// Read the assignments before the row goes away so the response can tell
		// the caller how much content just lost this term. $term->count only
		// counts published posts, so it under-reports drafts and pending posts
		// that are losing the term just the same.
		$objects  = get_objects_in_term( $term->term_id, $taxonomy );
		$affected = is_array( $objects ) ? count( $objects ) : 0;

		$deleted = wp_delete_term( $term->term_id, $taxonomy );

		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}

		if ( ! $deleted ) {
			return new \WP_Error( 'sokket_term_delete_failed', __( 'The term could not be deleted.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'                 => (int) $term->term_id,
			'name'               => $term->name,
			'taxonomy'           => $taxonomy,
			'deleted'            => true,
			'objects_unassigned' => $affected,
		);
	}

	/**
	 * Resolve and validate a term id within a taxonomy.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed  $term_id  Term id.
	 * @param string $taxonomy Validated taxonomy key.
	 * @return \WP_Term|\WP_Error
	 */
	private static function validate_term( $term_id, $taxonomy ) {
		$term_id = absint( $term_id );
		$term    = $term_id ? get_term( $term_id, $taxonomy ) : null;

		if ( ! $term || is_wp_error( $term ) ) {
			return new \WP_Error( 'sokket_term_not_found', __( 'The term does not exist in this taxonomy.', 'sokket-site-connector-for-mcp' ) );
		}

		return $term;
	}

	/**
	 * Tool: assign_terms.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function assign_terms( array $args ) {
		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post ) {
			return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( $post->post_type );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to edit this post.', 'sokket-site-connector-for-mcp' ) );
		}

		$taxonomy = self::validate_taxonomy( isset( $args['taxonomy'] ) ? $args['taxonomy'] : '', 'assign_terms' );
		if ( is_wp_error( $taxonomy ) ) {
			return $taxonomy;
		}

		if ( ! in_array( $taxonomy, get_object_taxonomies( $post->post_type ), true ) ) {
			return new \WP_Error( 'sokket_taxonomy_not_supported', __( 'This taxonomy does not apply to that post type.', 'sokket-site-connector-for-mcp' ) );
		}

		$requested = isset( $args['terms'] ) && is_array( $args['terms'] ) ? $args['terms'] : array();
		if ( empty( $requested ) ) {
			return new \WP_Error( 'sokket_missing_terms', __( 'At least one term is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$term_ids = array();
		$unknown  = array();

		foreach ( $requested as $value ) {
			$term = self::resolve_term( $value, $taxonomy );

			if ( null === $term ) {
				$unknown[] = is_scalar( $value ) ? (string) $value : '';
				continue;
			}

			$term_ids[] = $term->term_id;
		}

		if ( ! empty( $unknown ) ) {
			return new \WP_Error(
				'sokket_terms_not_found',
				sprintf(
					/* translators: %s: comma separated list of term names that could not be found. */
					__( 'These terms do not exist in this taxonomy: %s. Create them with create_term first.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', array_map( 'sanitize_text_field', $unknown ) )
				)
			);
		}

		$assigned = wp_set_object_terms( $post->ID, array_values( array_unique( $term_ids ) ), $taxonomy, ! empty( $args['append'] ) );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}

		$current = wp_get_object_terms( $post->ID, $taxonomy );

		return array(
			'id'       => $post->ID,
			'post_id'  => $post->ID,
			'taxonomy' => $taxonomy,
			'terms'    => is_wp_error( $current ) ? array() : array_map( array( __CLASS__, 'describe' ), $current ),
		);
	}

	/**
	 * Validate a taxonomy key against registration and a required capability.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed  $taxonomy Raw taxonomy value.
	 * @param string $cap_key  Capability key on the taxonomy object.
	 * @return string|\WP_Error Sanitized taxonomy key or error.
	 */
	private static function validate_taxonomy( $taxonomy, $cap_key ) {
		$taxonomy = sanitize_key( (string) $taxonomy );
		$object   = $taxonomy ? get_taxonomy( $taxonomy ) : false;

		if ( ! $object ) {
			return new \WP_Error( 'sokket_invalid_taxonomy', __( 'Unknown taxonomy.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( $object->cap->$cap_key ) ) {
			return new \WP_Error( 'sokket_taxonomy_forbidden', __( 'You are not allowed to work with terms in this taxonomy.', 'sokket-site-connector-for-mcp' ) );
		}

		return $taxonomy;
	}

	/**
	 * Resolve a term reference given as an id, slug, or exact name.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed  $value    Term id, slug, or name.
	 * @param string $taxonomy Taxonomy key.
	 * @return \WP_Term|null
	 */
	private static function resolve_term( $value, $taxonomy ) {
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			$term = get_term( (int) $value, $taxonomy );

			return ( $term && ! is_wp_error( $term ) ) ? $term : null;
		}

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}

		$value = sanitize_text_field( $value );

		$term = get_term_by( 'slug', sanitize_title( $value ), $taxonomy );
		if ( $term instanceof \WP_Term ) {
			return $term;
		}

		$term = get_term_by( 'name', $value, $taxonomy );

		return $term instanceof \WP_Term ? $term : null;
	}

	/**
	 * Build the response shape for one term.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	private static function describe( $term ) {
		if ( ! $term instanceof \WP_Term ) {
			return array();
		}

		return array(
			'id'          => (int) $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'taxonomy'    => $term->taxonomy,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
			'count'       => (int) $term->count,
		);
	}
}
