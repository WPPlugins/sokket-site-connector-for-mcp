<?php
/**
 * Block template and template part tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the block templates a block theme is built from.
 *
 * A block theme ships most of its templates as files in `templates/` and
 * `parts/`, which are not posts, so list_posts cannot see them. WordPress only
 * creates a `wp_template` post when someone customizes one. These tools work
 * against get_block_templates(), so file-backed and customized templates are
 * both visible, and a write creates or updates the customization the same way
 * the Site Editor does.
 *
 * Writing a template is not the same as inserting a post. The row has to carry
 * the `wp_theme` term or WordPress will never resolve it, a template part also
 * needs its `wp_template_part_area` term, and overriding a file-backed
 * template has to record the origin it came from. That wiring is why these are
 * separate tools rather than create_post with a post_type argument.
 *
 * @since 1.3.0
 */
final class TemplateTools {

	/**
	 * Template post types this class accepts.
	 *
	 * @since 1.3.0
	 * @var string[]
	 */
	const TYPES = array( 'wp_template', 'wp_template_part' );

	/**
	 * Tool definitions.
	 *
	 * @since 1.3.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_block_templates',
				'description'  => 'List the block templates or template parts available to the active theme, including the ones that exist only as theme files and have never been customized. Use this before editing a template so you know its slug and whether it is theme-provided or already customized.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'templates',
				'callback'     => array( __CLASS__, 'list_block_templates' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'type'   => array(
							'type'        => 'string',
							'description' => 'wp_template for page templates, wp_template_part for header/footer style parts. Default "wp_template".',
							'enum'        => self::TYPES,
						),
						'area'   => array(
							'type'        => 'string',
							'description' => 'Only template parts in this area, for example "header" or "footer". Ignored for wp_template.',
						),
						'source' => array(
							'type'        => 'string',
							'description' => 'Only templates from this source: "theme" for untouched theme files, "plugin" for templates a plugin registers, "custom" for ones customized in the database. Default: all of them.',
							'enum'        => array( 'theme', 'plugin', 'custom' ),
						),
					),
				),
			),
			array(
				'name'         => 'get_block_template',
				'description'  => 'Get one block template or template part in full, including its block markup. Pass the original_file option to read the theme file version of a template that has been customized, which is what reverting it would restore.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'templates',
				'callback'     => array( __CLASS__, 'get_block_template' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'            => array(
							'type'        => 'string',
							'description' => 'Template id in "theme//slug" form, as returned by list_block_templates. Either this or slug is required.',
						),
						'slug'          => array(
							'type'        => 'string',
							'description' => 'Template slug, for example "index" or "header". Resolved against the active theme.',
						),
						'type'          => array(
							'type'        => 'string',
							'description' => 'Template post type. Default "wp_template".',
							'enum'        => self::TYPES,
						),
						'original_file' => array(
							'type'        => 'boolean',
							'description' => 'Read the theme file version, ignoring any customization. Default false.',
						),
					),
				),
			),
			array(
				'name'         => 'update_block_template',
				'description'  => 'Create or update a block template or template part. Editing a theme-provided template stores a customization that overrides the theme file; the original file is untouched and revert_block_template restores it. Content must be block markup.',
				'capability'   => 'edit_theme_options',
				'is_write'     => true,
				'group'        => 'templates',
				'callback'     => array( __CLASS__, 'update_block_template' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array(
							'type'        => 'string',
							'description' => 'Template id in "theme//slug" form. Either this or slug is required.',
						),
						'slug'        => array(
							'type'        => 'string',
							'description' => 'Template slug. Creates the template when nothing matches it yet.',
						),
						'type'        => array(
							'type'        => 'string',
							'description' => 'Template post type. Default "wp_template".',
							'enum'        => self::TYPES,
						),
						'content'     => array(
							'type'        => 'string',
							'description' => 'Block markup for the template.',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'Human readable title.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'What the template is for.',
						),
						'area'        => array(
							'type'        => 'string',
							'description' => 'Template part area: header, footer, sidebar, or uncategorized. Required when creating a wp_template_part; ignored for wp_template.',
						),
					),
				),
			),
			array(
				'name'           => 'revert_block_template',
				'description'    => 'Discard the customization of a block template so the theme file takes over again. Only works on templates that have a theme file behind them; a template with no theme file is deleted outright and cannot be restored except by recreating it.',
				'capability'     => 'edit_theme_options',
				'is_write'       => true,
				'is_destructive' => true,
				'group'          => 'templates',
				'callback'       => array( __CLASS__, 'revert_block_template' ),
				'input_schema'   => array(
					'type'       => 'object',
					'properties' => array(
						'id'        => array(
							'type'        => 'string',
							'description' => 'Template id in "theme//slug" form. Either this or slug is required.',
						),
						'slug'      => array(
							'type'        => 'string',
							'description' => 'Template slug.',
						),
						'type'      => array(
							'type'        => 'string',
							'description' => 'Template post type. Default "wp_template".',
							'enum'        => self::TYPES,
						),
						'permanent' => array(
							'type'        => 'boolean',
							'description' => 'Delete the customization permanently instead of moving it to the trash. Default false.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_block_templates.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_block_templates( array $args ) {
		$type = self::validate_type( isset( $args['type'] ) ? $args['type'] : 'wp_template' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$query = array();

		if ( 'wp_template_part' === $type && isset( $args['area'] ) && '' !== $args['area'] ) {
			$area = self::validate_area( $args['area'] );
			if ( is_wp_error( $area ) ) {
				return $area;
			}

			$query['area'] = $area;
		}

		$source = isset( $args['source'] ) ? sanitize_key( (string) $args['source'] ) : '';
		if ( '' !== $source && ! in_array( $source, array( 'theme', 'plugin', 'custom' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_source', __( 'Source must be theme, plugin, or custom.', 'sokket-site-connector-for-mcp' ) );
		}

		$templates = array();

		foreach ( get_block_templates( $query, $type ) as $template ) {
			if ( '' !== $source && $source !== $template->source ) {
				continue;
			}

			$templates[] = self::describe( $template, false );
		}

		return array(
			'templates' => $templates,
			'total'     => count( $templates ),
			'theme'     => get_stylesheet(),
		);
	}

	/**
	 * Tool: get_block_template.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_block_template( array $args ) {
		$type = self::validate_type( isset( $args['type'] ) ? $args['type'] : 'wp_template' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$id = self::resolve_id( $args, $type );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$template = empty( $args['original_file'] )
			? get_block_template( $id, $type )
			: get_block_file_template( $id, $type );

		if ( ! $template ) {
			return new \WP_Error(
				'sokket_template_not_found',
				__( 'No template exists with that id. Call list_block_templates to see what is available.', 'sokket-site-connector-for-mcp' )
			);
		}

		return self::describe( $template, true );
	}

	/**
	 * Tool: update_block_template.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_block_template( array $args ) {
		$type = self::validate_type( isset( $args['type'] ) ? $args['type'] : 'wp_template' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$id = self::resolve_id( $args, $type );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$slug     = substr( $id, strpos( $id, '//' ) + 2 );
		$template = get_block_template( $id, $type );
		$existing = ( $template && 'custom' === $template->source ) ? $template : null;

		if ( ! $template && ! isset( $args['content'] ) ) {
			return new \WP_Error(
				'sokket_missing_content',
				__( 'Content is required when creating a new template.', 'sokket-site-connector-for-mcp' )
			);
		}

		$area = '';
		if ( 'wp_template_part' === $type ) {
			if ( isset( $args['area'] ) && '' !== $args['area'] ) {
				$area = self::validate_area( $args['area'] );
				if ( is_wp_error( $area ) ) {
					return $area;
				}
			} elseif ( $template && $template->area ) {
				$area = $template->area;
			} else {
				$area = WP_TEMPLATE_PART_AREA_UNCATEGORIZED;
			}
		}

		$postarr = array(
			'post_type'   => $type,
			'post_name'   => $slug,
			'post_status' => 'publish',
		);

		if ( $existing ) {
			$postarr['ID'] = $existing->wp_id;
		}

		if ( isset( $args['content'] ) ) {
			$postarr['post_content'] = BlockContent::sanitize( (string) $args['content'] );
		} elseif ( $template ) {
			// Carrying a theme file's markup into the customization it becomes.
			$postarr['post_content'] = $template->content;
		}

		if ( isset( $args['title'] ) ) {
			$postarr['post_title'] = sanitize_text_field( (string) $args['title'] );
		} elseif ( ! $existing ) {
			$postarr['post_title'] = $template ? $template->title : $slug;
		}

		if ( isset( $args['description'] ) ) {
			$postarr['post_excerpt'] = sanitize_textarea_field( (string) $args['description'] );
		} elseif ( ! $existing && $template ) {
			$postarr['post_excerpt'] = $template->description;
		}

		$post_id = $existing
			? BlockContent::update_post( $postarr )
			: BlockContent::insert_post( $postarr );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		/*
		 * Terms are set explicitly rather than through tax_input, which
		 * wp_insert_post() silently drops when the acting user cannot assign
		 * terms in the taxonomy. A template without its wp_theme term is never
		 * resolved, and the failure is invisible until the front end renders
		 * the theme file instead.
		 */
		$theme = ( $template && $template->theme ) ? $template->theme : get_stylesheet();
		wp_set_post_terms( $post_id, array( $theme ), 'wp_theme', false );

		if ( 'wp_template_part' === $type ) {
			wp_set_post_terms( $post_id, array( $area ), 'wp_template_part_area', false );
		}

		// Records which theme file this customization replaced, as core does.
		if ( $template && 'custom' !== $template->source ) {
			update_post_meta( $post_id, 'origin', $template->source );
		}

		$saved = get_block_template( $id, $type );

		$result = $saved ? self::describe( $saved, false ) : array( 'id' => $id );

		$result['created']  = ! $existing;
		$result['overrode'] = ( $template && 'custom' !== $template->source ) ? $template->source : null;

		$warning = self::slug_warning( $slug, $type );
		if ( $warning ) {
			$result['warning'] = $warning;
		}

		return $result;
	}

	/**
	 * Tool: revert_block_template.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function revert_block_template( array $args ) {
		$type = self::validate_type( isset( $args['type'] ) ? $args['type'] : 'wp_template' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$id = self::resolve_id( $args, $type );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$template = get_block_template( $id, $type );

		if ( ! $template ) {
			return new \WP_Error( 'sokket_template_not_found', __( 'No template exists with that id.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'custom' !== $template->source || ! $template->wp_id ) {
			return new \WP_Error(
				'sokket_template_not_customized',
				__( 'That template comes straight from the theme and has nothing to revert.', 'sokket-site-connector-for-mcp' )
			);
		}

		if ( ! current_user_can( 'delete_post', $template->wp_id ) ) {
			return new \WP_Error( 'sokket_template_forbidden', __( 'You are not allowed to remove this customization.', 'sokket-site-connector-for-mcp' ) );
		}

		$permanent   = ! empty( $args['permanent'] );
		$has_file    = (bool) $template->has_theme_file;
		$was_post_id = (int) $template->wp_id;

		$result = $permanent ? wp_delete_post( $was_post_id, true ) : wp_trash_post( $was_post_id );

		if ( ! $result ) {
			return new \WP_Error( 'sokket_revert_failed', __( 'The customization could not be removed.', 'sokket-site-connector-for-mcp' ) );
		}

		$restored = get_block_template( $id, $type );

		return array(
			'id'               => $id,
			'permanent'        => $permanent,
			'deleted_post_id'  => $was_post_id,
			'had_theme_file'   => $has_file,
			'now_resolves_to'  => $restored ? $restored->source : null,
			'template_remains' => (bool) $restored,
		);
	}

	/**
	 * Build the response shape for one template.
	 *
	 * @since 1.3.0
	 *
	 * @param \WP_Block_Template $template     Template object.
	 * @param bool               $with_content Whether to include block markup.
	 * @return array
	 */
	private static function describe( $template, $with_content ) {
		$data = array(
			'id'             => $template->id,
			'slug'           => $template->slug,
			'type'           => $template->type,
			'title'          => $template->title,
			'description'    => $template->description,
			'theme'          => $template->theme,
			'source'         => $template->source,
			'has_theme_file' => (bool) $template->has_theme_file,
			'is_custom'      => (bool) $template->is_custom,
			'status'         => $template->status,
			'post_id'        => $template->wp_id ? (int) $template->wp_id : null,
		);

		if ( 'wp_template_part' === $template->type ) {
			$data['area'] = $template->area;
		}

		if ( $with_content ) {
			$data['content'] = $template->content;

			/*
			 * A navigation block points at a menu by post id and nothing in the
			 * markup says which menu that is. Resolving it here saves the
			 * caller from having to recognise the ref attribute and look it up.
			 */
			$referenced = self::referenced_navigation( $template->content );

			if ( $referenced ) {
				$data['referenced_navigation'] = $referenced;
			}
		}

		return $data;
	}

	/**
	 * Find the navigation menus a template's navigation blocks point at.
	 *
	 * @since 1.4.0
	 *
	 * @param string $content Block markup.
	 * @return array[] Menus referenced, each with id and title.
	 */
	private static function referenced_navigation( $content ) {
		if ( false === strpos( (string) $content, 'wp:navigation ' ) ) {
			return array();
		}

		$found = array();

		$walk = static function ( $blocks ) use ( &$walk, &$found ) {
			foreach ( $blocks as $block ) {
				if ( isset( $block['blockName'] ) && 'core/navigation' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ) {
					$ref  = (int) $block['attrs']['ref'];
					$menu = get_post( $ref );

					$found[ $ref ] = array(
						'id'     => $ref,
						'title'  => ( $menu && 'wp_navigation' === $menu->post_type ) ? $menu->post_title : null,
						'exists' => (bool) ( $menu && 'wp_navigation' === $menu->post_type ),
					);
				}

				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};

		$walk( parse_blocks( $content ) );

		return array_values( $found );
	}

	/**
	 * Validate a template post type.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $type Raw type value.
	 * @return string|\WP_Error
	 */
	private static function validate_type( $type ) {
		$type = sanitize_key( (string) $type );

		if ( ! in_array( $type, self::TYPES, true ) ) {
			return new \WP_Error(
				'sokket_invalid_template_type',
				__( 'Type must be wp_template or wp_template_part.', 'sokket-site-connector-for-mcp' )
			);
		}

		return $type;
	}

	/**
	 * Validate a template part area.
	 *
	 * Core's _filter_block_template_part_area() quietly downgrades anything it
	 * does not recognise to "uncategorized" and raises a PHP notice. An agent
	 * gets more out of being told the value was wrong, so this rejects instead.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $area Raw area value.
	 * @return string|\WP_Error
	 */
	private static function validate_area( $area ) {
		$area  = sanitize_key( (string) $area );
		$areas = wp_list_pluck( get_allowed_block_template_part_areas(), 'area' );

		if ( ! in_array( $area, $areas, true ) ) {
			return new \WP_Error(
				'sokket_invalid_template_area',
				sprintf(
					/* translators: %s: comma separated list of valid template part areas. */
					__( 'Area must be one of: %s.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', $areas )
				)
			);
		}

		return $area;
	}

	/**
	 * Resolve the "theme//slug" id from either an id or a slug argument.
	 *
	 * @since 1.3.0
	 *
	 * @param array  $args Tool arguments.
	 * @param string $type Validated template post type.
	 * @return string|\WP_Error
	 */
	private static function resolve_id( array $args, $type ) {
		if ( isset( $args['id'] ) && '' !== $args['id'] ) {
			$id = trim( (string) $args['id'] );

			if ( false === strpos( $id, '//' ) ) {
				return new \WP_Error(
					'sokket_invalid_template_id',
					__( 'A template id looks like "theme-slug//template-slug". Pass a slug argument instead if you only have the slug.', 'sokket-site-connector-for-mcp' )
				);
			}

			list( $theme, $slug ) = explode( '//', $id, 2 );
			$theme                = sanitize_text_field( $theme );
			$slug                 = sanitize_title( $slug );

			if ( '' === $theme || '' === $slug ) {
				return new \WP_Error( 'sokket_invalid_template_id', __( 'That template id is not usable.', 'sokket-site-connector-for-mcp' ) );
			}

			return $theme . '//' . $slug;
		}

		if ( isset( $args['slug'] ) && '' !== $args['slug'] ) {
			$slug = sanitize_title( (string) $args['slug'] );

			if ( '' === $slug ) {
				return new \WP_Error( 'sokket_invalid_slug', __( 'The slug is empty after sanitizing.', 'sokket-site-connector-for-mcp' ) );
			}

			return get_stylesheet() . '//' . $slug;
		}

		unset( $type );

		return new \WP_Error( 'sokket_missing_template_id', __( 'Pass either an id or a slug.', 'sokket-site-connector-for-mcp' ) );
	}

	/**
	 * Warn when a template slug will never be picked up by the hierarchy.
	 *
	 * Custom page templates and slugs like page-about are legitimate, so this
	 * is a note on the response rather than a refusal.
	 *
	 * @since 1.3.0
	 *
	 * @param string $slug Template slug.
	 * @param string $type Template post type.
	 * @return string Warning text, empty when the slug looks fine.
	 */
	private static function slug_warning( $slug, $type ) {
		if ( 'wp_template' !== $type ) {
			return '';
		}

		$known = array_keys( get_default_block_template_types() );

		if ( in_array( $slug, $known, true ) ) {
			return '';
		}

		// single-book, page-about, category-news and friends.
		if ( preg_match( '/^(single|page|archive|category|tag|taxonomy|author|attachment)-.+/', $slug ) ) {
			return '';
		}

		return sprintf(
			/* translators: %s: template slug. */
			__( 'Saved, but "%s" is not a slug the template hierarchy resolves on its own. It will only apply where a page or post selects it explicitly.', 'sokket-site-connector-for-mcp' ),
			$slug
		);
	}
}
