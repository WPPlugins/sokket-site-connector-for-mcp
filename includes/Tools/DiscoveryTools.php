<?php
/**
 * Block discovery, rendering, and validation tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an agent find out what blocks exist and check its own markup.
 *
 * Composing block markup blind is the remaining way to produce output that
 * saves cleanly and then renders as nothing: a block name that is not
 * registered, a misspelled attribute, or a core/column written outside a
 * core/columns. None of that raises an error on save, so these three tools
 * close the loop -- look up what exists, check the markup against the
 * registry, and render it to see the result.
 *
 * The registry is large: this site has 390 blocks registered, and dumping all
 * of them with their attribute schemas is roughly 380KB. So listing returns a
 * summary and pages, and full schemas come back only for blocks named
 * explicitly.
 *
 * @since 1.4.0
 */
final class DiscoveryTools {

	/**
	 * Largest rendered response before truncation, in characters.
	 *
	 * @since 1.4.0
	 */
	const RENDER_LIMIT = 100000;

	/**
	 * Blocks per page when full schemas are requested.
	 *
	 * @since 1.4.0
	 */
	const FULL_PAGE_MAX = 25;

	/**
	 * Attributes the editor adds that PHP never registers.
	 *
	 * A block's PHP schema is not the whole story. Block supports and editor
	 * side filters add attributes in JavaScript, and those never reach
	 * WP_Block_Type::$attributes -- core/heading declares `textAlign` under
	 * supports.typography, not as an attribute, yet every aligned heading in a
	 * default theme carries it. Reporting those as unknown would have an agent
	 * "fixing" markup that was correct, so they are skipped.
	 *
	 * @since 1.4.0
	 * @var string[]
	 */
	const EDITOR_ATTRIBUTES = array(
		'align',
		'area',
		'ariaLabel',
		'className',
		'fontFamily',
		'fontSize',
		'layout',
		'lock',
		'metadata',
		'shadow',
		'sizeSlug',
		'style',
		'textAlign',
		'verticalAlignment',
	);

	/**
	 * Tool definitions.
	 *
	 * @since 1.4.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_block_types',
				'description'  => 'List the blocks registered on this site, including the ones a theme or plugin adds. Use it to find the right block name before writing markup, and to read a block\'s attribute schema so the attributes you set are ones it actually has. Returns a summary by default; pass names to get full attribute and supports schemas for specific blocks.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'blocks',
				'callback'     => array( __CLASS__, 'list_block_types' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'names'     => array(
							'type'        => 'array',
							'description' => 'Exact block names, for example ["core/group","core/cover"]. These come back with their full attribute and supports schemas. Up to 25.',
							'items'       => array( 'type' => 'string' ),
						),
						'namespace' => array(
							'type'        => 'string',
							'description' => 'Only blocks in this namespace, for example "core". The response always lists the available namespaces with their counts.',
						),
						'category'  => array(
							'type'        => 'string',
							'description' => 'Only blocks in this editor category, for example "design" or "text".',
						),
						'search'    => array(
							'type'        => 'string',
							'description' => 'Only blocks whose name or title contains this text.',
						),
						'detail'    => array(
							'type'        => 'string',
							'description' => '"summary" (default) returns name, title, category and whether the block is server-rendered. "full" adds the attribute and supports schemas and limits the page to 25.',
							'enum'        => array( 'summary', 'full' ),
						),
						'page'      => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'minimum'     => 1,
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-200). Default 50, or 25 when detail is "full".',
							'minimum'     => 1,
							'maximum'     => 200,
						),
					),
				),
			),
			array(
				'name'         => 'validate_block_markup',
				'description'  => 'Check block markup against the block registry before saving it. Reports blocks that are not registered, values that do not match an attribute\'s type or its allowed list, blocks used outside the parent they require, unbalanced block delimiters, and attribute names missing from the block\'s server-side schema. Errors mean the markup is wrong; warnings can be legitimate, because markup is often a fragment and some attributes are added by the editor rather than declared in PHP. Give it either markup or a template to check.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'blocks',
				'callback'     => array( __CLASS__, 'validate_block_markup' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'content' => array(
							'type'        => 'string',
							'description' => 'Block markup to check. Either this or a template reference is required.',
						),
						'id'      => array(
							'type'        => 'string',
							'description' => 'Check a stored template instead, by id in "theme//slug" form.',
						),
						'slug'    => array(
							'type'        => 'string',
							'description' => 'Check a stored template instead, by slug.',
						),
						'type'    => array(
							'type'        => 'string',
							'description' => 'Template post type when checking a template. Default "wp_template".',
							'enum'        => array( 'wp_template', 'wp_template_part' ),
						),
					),
				),
			),
			array(
				'name'         => 'render_block_template',
				'description'  => 'Render block markup or a stored template to HTML, so you can see what your own output actually produces instead of guessing. Most template blocks are server-rendered and show nothing useful without a post to render against, so pass post_id to render in the context of a real post or page.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'blocks',
				'callback'     => array( __CLASS__, 'render_block_template' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'content'    => array(
							'type'        => 'string',
							'description' => 'Block markup to render. Either this or a template reference is required.',
						),
						'id'         => array(
							'type'        => 'string',
							'description' => 'Render a stored template instead, by id in "theme//slug" form.',
						),
						'slug'       => array(
							'type'        => 'string',
							'description' => 'Render a stored template instead, by slug.',
						),
						'type'       => array(
							'type'        => 'string',
							'description' => 'Template post type when rendering a template. Default "wp_template".',
							'enum'        => array( 'wp_template', 'wp_template_part' ),
						),
						'post_id'    => array(
							'type'        => 'integer',
							'description' => 'Render in the context of this post or page, so blocks like post-title and post-content resolve.',
						),
						'max_length' => array(
							'type'        => 'integer',
							'description' => 'Truncate the HTML at this many characters (1-100000). Default 20000.',
							'minimum'     => 1,
							'maximum'     => self::RENDER_LIMIT,
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_block_types.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_block_types( array $args ) {
		$registry = \WP_Block_Type_Registry::get_instance();
		$all      = $registry->get_all_registered();

		$namespaces = array();
		foreach ( array_keys( $all ) as $name ) {
			$parts             = explode( '/', $name, 2 );
			$ns                = $parts[0];
			$namespaces[ $ns ] = isset( $namespaces[ $ns ] ) ? $namespaces[ $ns ] + 1 : 1;
		}
		ksort( $namespaces );

		// Explicit names short-circuit the filters and always come back full.
		if ( ! empty( $args['names'] ) ) {
			if ( ! is_array( $args['names'] ) ) {
				return new \WP_Error( 'sokket_invalid_names', __( 'The names argument must be an array of block names.', 'sokket-site-connector-for-mcp' ) );
			}

			$names   = array_slice( array_values( $args['names'] ), 0, self::FULL_PAGE_MAX );
			$blocks  = array();
			$unknown = array();

			foreach ( $names as $name ) {
				$name = trim( (string) $name );

				if ( isset( $all[ $name ] ) ) {
					$blocks[] = self::describe( $all[ $name ], true );
				} else {
					$unknown[] = $name;
				}
			}

			return array(
				'blocks'     => $blocks,
				'unknown'    => $unknown,
				'total'      => count( $blocks ),
				'namespaces' => $namespaces,
			);
		}

		$detail = isset( $args['detail'] ) ? sanitize_key( (string) $args['detail'] ) : 'summary';

		if ( ! in_array( $detail, array( 'summary', 'full' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_detail', __( 'Detail must be summary or full.', 'sokket-site-connector-for-mcp' ) );
		}

		$full      = ( 'full' === $detail );
		$namespace = isset( $args['namespace'] ) ? trim( (string) $args['namespace'] ) : '';
		$category  = isset( $args['category'] ) ? sanitize_key( (string) $args['category'] ) : '';
		$search    = isset( $args['search'] ) ? strtolower( trim( (string) $args['search'] ) ) : '';

		$matched = array();

		foreach ( $all as $name => $block ) {
			if ( '' !== $namespace && 0 !== strpos( $name, $namespace . '/' ) ) {
				continue;
			}

			if ( '' !== $category && $category !== (string) $block->category ) {
				continue;
			}

			if ( '' !== $search
				&& false === strpos( strtolower( $name ), $search )
				&& false === strpos( strtolower( (string) $block->title ), $search ) ) {
				continue;
			}

			$matched[] = $block;
		}

		$default_per = $full ? self::FULL_PAGE_MAX : 50;
		$per_page    = isset( $args['per_page'] ) ? absint( $args['per_page'] ) : $default_per;
		$per_page    = max( 1, min( $per_page, $full ? self::FULL_PAGE_MAX : 200 ) );
		$page        = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$total       = count( $matched );

		$blocks = array();
		foreach ( array_slice( $matched, ( $page - 1 ) * $per_page, $per_page ) as $block ) {
			$blocks[] = self::describe( $block, $full );
		}

		return array(
			'blocks'      => $blocks,
			'total'       => $total,
			'page'        => $page,
			'total_pages' => (int) ceil( $total / $per_page ),
			'detail'      => $detail,
			'namespaces'  => $namespaces,
		);
	}

	/**
	 * Tool: validate_block_markup.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function validate_block_markup( array $args ) {
		$content = self::resolve_content( $args );

		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$problems = self::delimiter_problems( $content );
		$counts   = array( 'blocks' => 0 );

		self::walk( parse_blocks( $content ), array(), $problems, $counts );

		$errors = 0;
		foreach ( $problems as $problem ) {
			if ( 'error' === $problem['severity'] ) {
				++$errors;
			}
		}

		return array(
			'valid'       => 0 === $errors,
			'blocks'      => $counts['blocks'],
			'error_count' => $errors,
			'problems'    => $problems,
		);
	}

	/**
	 * Tool: render_block_template.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function render_block_template( array $args ) {
		$content = self::resolve_content( $args );

		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$limit = isset( $args['max_length'] ) ? absint( $args['max_length'] ) : 20000;
		$limit = max( 1, min( $limit, self::RENDER_LIMIT ) );

		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$context = null;

		if ( $post_id ) {
			$context = get_post( $post_id );

			if ( ! $context ) {
				return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
			}

			if ( 'publish' !== $context->post_status && ! current_user_can( 'edit_post', $context->ID ) ) {
				return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to read that post.', 'sokket-site-connector-for-mcp' ) );
			}
		}

		/*
		 * Dynamic blocks read the global post, so it has to be set up -- and
		 * put back by hand afterwards. wp_reset_postdata() restores from the
		 * main query, not from whatever was in $GLOBALS['post'] before, so on
		 * its own it leaves this rendering context leaking into everything
		 * that runs later in the request.
		 */
		$previous = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;

		if ( $context ) {
			$GLOBALS['post'] = $context; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
			setup_postdata( $context );
		}

		$html = do_blocks( $content );

		if ( $context ) {
			if ( null === $previous ) {
				unset( $GLOBALS['post'] );
			} else {
				$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the caller's context.
			}

			wp_reset_postdata();
		}

		/*
		 * Scripts are stripped because this string is data for the caller to
		 * read, not markup being re-emitted. A block that enqueues behaviour
		 * would otherwise put script bodies in the middle of the response for
		 * no benefit.
		 */
		$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
		$html = (string) preg_replace( '#<script\b[^>]*/?>#i', '', $html );

		$length    = strlen( $html );
		$truncated = $length > $limit;

		return array(
			'html'      => $truncated ? substr( $html, 0, $limit ) : $html,
			'length'    => $length,
			'truncated' => $truncated,
			'post_id'   => $context ? (int) $context->ID : null,
		);
	}

	/**
	 * Resolve the markup to work on, from content or a template reference.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return string|\WP_Error
	 */
	private static function resolve_content( array $args ) {
		if ( isset( $args['content'] ) && '' !== $args['content'] ) {
			return (string) $args['content'];
		}

		$has_ref = ( isset( $args['id'] ) && '' !== $args['id'] ) || ( isset( $args['slug'] ) && '' !== $args['slug'] );

		if ( ! $has_ref ) {
			return new \WP_Error(
				'sokket_missing_content',
				__( 'Pass either content to work on, or a template id or slug.', 'sokket-site-connector-for-mcp' )
			);
		}

		$type = isset( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : 'wp_template';

		if ( ! in_array( $type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_template_type', __( 'Type must be wp_template or wp_template_part.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new \WP_Error( 'sokket_template_forbidden', __( 'You are not allowed to read templates.', 'sokket-site-connector-for-mcp' ) );
		}

		$id = isset( $args['id'] ) && '' !== $args['id']
			? (string) $args['id']
			: get_stylesheet() . '//' . sanitize_title( (string) $args['slug'] );

		$template = get_block_template( $id, $type );

		if ( ! $template ) {
			return new \WP_Error( 'sokket_template_not_found', __( 'No template exists with that id.', 'sokket-site-connector-for-mcp' ) );
		}

		return (string) $template->content;
	}

	/**
	 * Describe one block type.
	 *
	 * @since 1.4.0
	 *
	 * @param \WP_Block_Type $block Block type.
	 * @param bool           $full  Whether to include the schemas.
	 * @return array
	 */
	private static function describe( $block, $full ) {
		$data = array(
			'name'        => $block->name,
			'title'       => (string) $block->title,
			'category'    => $block->category,
			'description' => (string) $block->description,
			'dynamic'     => (bool) $block->render_callback,
		);

		if ( $block->parent ) {
			$data['parent'] = array_values( (array) $block->parent );
		}

		if ( $block->ancestor ) {
			$data['ancestor'] = array_values( (array) $block->ancestor );
		}

		if ( $block->allowed_blocks ) {
			$data['allowed_blocks'] = array_values( (array) $block->allowed_blocks );
		}

		if ( ! $full ) {
			return $data;
		}

		$attributes = array();

		foreach ( (array) $block->attributes as $key => $schema ) {
			$entry = array( 'type' => isset( $schema['type'] ) ? $schema['type'] : 'any' );

			foreach ( array( 'enum', 'default', 'source' ) as $extra ) {
				if ( isset( $schema[ $extra ] ) ) {
					$entry[ $extra ] = $schema[ $extra ];
				}
			}

			$attributes[ $key ] = $entry;
		}

		$data['attributes'] = $attributes;
		$data['supports']   = (array) $block->supports;

		return $data;
	}

	/**
	 * Walk a parsed block tree collecting problems.
	 *
	 * @since 1.4.0
	 *
	 * @param array[]  $blocks    Parsed blocks.
	 * @param string[] $ancestry Block names enclosing these blocks, outermost first.
	 * @param array[]  $problems  Collected problems, by reference.
	 * @param array    $counts    Running counts, by reference.
	 * @return void
	 */
	private static function walk( array $blocks, array $ancestry, array &$problems, array &$counts ) {
		$registry = \WP_Block_Type_Registry::get_instance();

		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : null;

			// Freeform content between blocks is classic HTML, not an error.
			if ( null === $name ) {
				continue;
			}

			++$counts['blocks'];

			$type = $registry->get_registered( $name );

			if ( ! $type ) {
				$problems[] = self::problem(
					$name,
					'unregistered_block',
					'error',
					__( 'No block of this name is registered on this site. It will render as nothing.', 'sokket-site-connector-for-mcp' )
				);

				continue;
			}

			self::check_placement( $name, $type, $ancestry, $problems );
			self::check_attributes( $name, $type, isset( $block['attrs'] ) ? (array) $block['attrs'] : array(), $problems );

			if ( ! empty( $block['innerBlocks'] ) ) {
				$child_ancestry   = $ancestry;
				$child_ancestry[] = $name;

				self::walk( $block['innerBlocks'], $child_ancestry, $problems, $counts );
			}
		}
	}

	/**
	 * Check a block's parent and ancestor constraints.
	 *
	 * @since 1.4.0
	 *
	 * @param string         $name     Block name.
	 * @param \WP_Block_Type $type     Block type.
	 * @param string[]       $ancestry Enclosing block names, outermost first.
	 * @param array[]        $problems Collected problems, by reference.
	 * @return void
	 */
	private static function check_placement( $name, $type, array $ancestry, array &$problems ) {
		/*
		 * Markup handed to this tool is usually a fragment -- a template part
		 * is rendered inside blocks that are not in its own content, and
		 * WooCommerce's add-to-cart parts are exactly that. So a block at the
		 * top of the fragment may well have its required parent supplied from
		 * outside, and that is reported as a warning rather than an error.
		 * A block nested under the wrong parent *inside* the fragment is
		 * unambiguous, and stays an error.
		 */
		if ( $type->parent ) {
			$parent   = end( $ancestry );
			$expected = array_values( (array) $type->parent );

			if ( ! $parent ) {
				$problems[] = self::problem(
					$name,
					'wrong_parent',
					'warning',
					sprintf(
						/* translators: %s: comma separated block names. */
						__( 'This block must be a direct child of %s. Nothing encloses it here, which is correct only if this markup is a fragment inserted inside that block.', 'sokket-site-connector-for-mcp' ),
						implode( ', ', $expected )
					)
				);
			} elseif ( ! in_array( $parent, $expected, true ) ) {
				$problems[] = self::problem(
					$name,
					'wrong_parent',
					'error',
					sprintf(
						/* translators: 1: comma separated block names, 2: the block found as the parent. */
						__( 'This block must be a direct child of %1$s, but here it sits inside %2$s.', 'sokket-site-connector-for-mcp' ),
						implode( ', ', $expected ),
						$parent
					)
				);
			}
		}

		if ( $type->ancestor ) {
			$expected = array_values( (array) $type->ancestor );

			if ( ! array_intersect( $expected, $ancestry ) ) {
				$problems[] = self::problem(
					$name,
					'missing_ancestor',
					'warning',
					sprintf(
						/* translators: %s: comma separated block names. */
						__( 'This block must appear somewhere inside %s, which is not visible in this markup. That is expected when the enclosing block comes from the template this fragment is used in.', 'sokket-site-connector-for-mcp' ),
						implode( ', ', $expected )
					)
				);
			}
		}
	}

	/**
	 * Check a block's attributes against its schema.
	 *
	 * @since 1.4.0
	 *
	 * @param string         $name     Block name.
	 * @param \WP_Block_Type $type     Block type.
	 * @param array          $attrs    Attributes as parsed.
	 * @param array[]        $problems Collected problems, by reference.
	 * @return void
	 */
	private static function check_attributes( $name, $type, array $attrs, array &$problems ) {
		$schema = (array) $type->attributes;

		/**
		 * Filters the attribute names skipped when checking against a schema.
		 *
		 * Anything the editor or a plugin adds in JavaScript is absent from the
		 * PHP schema, so listing it here stops it being reported as unknown.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $attributes Attribute names to skip.
		 * @param string   $name       Block being checked.
		 */
		$skip = (array) apply_filters( 'sokket_block_support_attributes', self::EDITOR_ATTRIBUTES, $name );

		foreach ( $attrs as $key => $value ) {
			if ( ! isset( $schema[ $key ] ) ) {
				/*
				 * Only the "is this attribute real" question is skipped here.
				 * An attribute that does have a schema is still checked below,
				 * even if its name is on the skip list -- `align` is both
				 * editor-managed and properly declared on most blocks, and its
				 * allowed values are worth verifying.
				 *
				 * Double underscore marks an internal attribute injected in JS.
				 */
				if ( in_array( $key, $skip, true ) || 0 === strpos( (string) $key, '__' ) ) {
					continue;
				}

				$problems[] = self::problem(
					$name,
					'unknown_attribute',
					'warning',
					sprintf(
						/* translators: %s: attribute name. */
						__( 'Attribute "%s" is not in this block\'s server-side schema. That is normal for attributes a plugin adds in the editor, so treat it as a prompt to check the spelling rather than a certain mistake.', 'sokket-site-connector-for-mcp' ),
						$key
					)
				);

				continue;
			}

			$expected = isset( $schema[ $key ]['type'] ) ? (array) $schema[ $key ]['type'] : array();

			if ( $expected && ! self::type_matches( $value, $expected ) ) {
				$problems[] = self::problem(
					$name,
					'wrong_attribute_type',
					'warning',
					sprintf(
						/* translators: 1: attribute name, 2: expected type, 3: type given. */
						__( 'Attribute "%1$s" should be %2$s but %3$s was given.', 'sokket-site-connector-for-mcp' ),
						$key,
						implode( ' or ', $expected ),
						gettype( $value )
					)
				);
			}

			if ( isset( $schema[ $key ]['enum'] ) && is_array( $schema[ $key ]['enum'] )
				&& ! in_array( $value, $schema[ $key ]['enum'], true ) ) {
				$problems[] = self::problem(
					$name,
					'value_not_allowed',
					'warning',
					sprintf(
						/* translators: 1: attribute name, 2: comma separated allowed values. */
						__( 'Attribute "%1$s" only accepts: %2$s.', 'sokket-site-connector-for-mcp' ),
						$key,
						implode( ', ', array_map( 'strval', $schema[ $key ]['enum'] ) )
					)
				);
			}
		}
	}

	/**
	 * Whether a value satisfies one of a set of JSON Schema types.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed    $value    Attribute value.
	 * @param string[] $expected Accepted types.
	 * @return bool
	 */
	private static function type_matches( $value, array $expected ) {
		foreach ( $expected as $type ) {
			switch ( $type ) {
				case 'string':
					if ( is_string( $value ) ) {
						return true;
					}
					break;
				case 'number':
					if ( is_int( $value ) || is_float( $value ) ) {
						return true;
					}
					break;
				case 'integer':
					if ( is_int( $value ) ) {
						return true;
					}
					break;
				case 'boolean':
					if ( is_bool( $value ) ) {
						return true;
					}
					break;
				case 'array':
					if ( is_array( $value ) && ( array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) ) ) {
						return true;
					}
					break;
				case 'object':
					if ( is_array( $value ) || is_object( $value ) ) {
						return true;
					}
					break;
				case 'null':
					if ( null === $value ) {
						return true;
					}
					break;
				default:
					return true;
			}
		}

		return false;
	}

	/**
	 * Report unbalanced block delimiters.
	 *
	 * Nothing here fails loudly: parse_blocks() never errors, so a missing
	 * closing comment turns into a silently different block tree. Counting the
	 * delimiters is the only way to see it.
	 *
	 * @since 1.4.0
	 *
	 * @param string $content Block markup.
	 * @return array[] Problems.
	 */
	private static function delimiter_problems( $content ) {
		$problems = array();

		/*
		 * The trailing slash gets its own capture group. Leaving it as part of
		 * the attribute capture does not work: that group is lazy, so `/?`
		 * consumes the slash first and the attributes never end with one.
		 */
		preg_match_all( '#<!--\s+wp:([a-z0-9-]+(?:/[a-z0-9-]+)?)(.*?)(/)?-->#is', $content, $opens, PREG_SET_ORDER );
		preg_match_all( '#<!--\s+/wp:([a-z0-9-]+(?:/[a-z0-9-]+)?)\s+-->#is', $content, $closes, PREG_SET_ORDER );

		$open_counts = array();

		foreach ( $opens as $match ) {
			// A self-closing delimiter needs no partner.
			if ( isset( $match[3] ) && '/' === $match[3] ) {
				continue;
			}

			$name                 = self::qualify( $match[1] );
			$open_counts[ $name ] = isset( $open_counts[ $name ] ) ? $open_counts[ $name ] + 1 : 1;
		}

		$close_counts = array();

		foreach ( $closes as $match ) {
			$name                  = self::qualify( $match[1] );
			$close_counts[ $name ] = isset( $close_counts[ $name ] ) ? $close_counts[ $name ] + 1 : 1;
		}

		foreach ( array_keys( $open_counts + $close_counts ) as $name ) {
			$opened = isset( $open_counts[ $name ] ) ? $open_counts[ $name ] : 0;
			$closed = isset( $close_counts[ $name ] ) ? $close_counts[ $name ] : 0;

			if ( $opened === $closed ) {
				continue;
			}

			$problems[] = self::problem(
				$name,
				'unbalanced_delimiters',
				'error',
				sprintf(
					/* translators: 1: number of opening comments, 2: number of closing comments. */
					__( 'Opened %1$d time(s) but closed %2$d time(s). Every block comment needs a matching closing comment unless it ends with "/-->".', 'sokket-site-connector-for-mcp' ),
					$opened,
					$closed
				)
			);
		}

		return $problems;
	}

	/**
	 * Add the implicit core/ namespace to a bare block name.
	 *
	 * @since 1.4.0
	 *
	 * @param string $name Name from a delimiter.
	 * @return string
	 */
	private static function qualify( $name ) {
		return false === strpos( $name, '/' ) ? 'core/' . $name : $name;
	}

	/**
	 * Build one problem entry.
	 *
	 * @since 1.4.0
	 *
	 * @param string $block    Block name.
	 * @param string $code     Machine-readable problem code.
	 * @param string $severity error or warning.
	 * @param string $message  Human readable explanation.
	 * @return array
	 */
	private static function problem( $block, $code, $severity, $message ) {
		return array(
			'block'    => $block,
			'code'     => $code,
			'severity' => $severity,
			'message'  => $message,
		);
	}
}
