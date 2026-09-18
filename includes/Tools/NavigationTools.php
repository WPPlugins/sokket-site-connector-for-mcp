<?php
/**
 * Block theme navigation menu tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the navigation menus a block theme uses.
 *
 * A block theme's menus are `wp_navigation` posts whose content is a list of
 * navigation-link and navigation-submenu blocks, and a template points at one
 * by post id: `<!-- wp:navigation {"ref":1077} /-->`. Both halves of that are
 * awkward to work with as raw markup, so these tools read a menu as a nested
 * list of items and take one back in the same shape.
 *
 * The part worth doing carefully is the link itself. A navigation link to a
 * page carries three values that have to agree -- `kind` ("post-type"), `type`
 * ("page") and `id` -- alongside the `url`. Get one wrong and nothing
 * complains: the menu saves, renders, and quietly sends visitors to a 404. So
 * a caller names what it wants to link to, and this class resolves the object
 * and derives every one of those values from it, refusing anything that does
 * not exist.
 *
 * @since 1.4.0
 */
final class NavigationTools {

	/**
	 * Largest number of items accepted in one write.
	 *
	 * @since 1.4.0
	 */
	const MAX_ITEMS = 200;

	/**
	 * Deepest submenu nesting accepted.
	 *
	 * @since 1.4.0
	 */
	const MAX_DEPTH = 5;

	/**
	 * Tool definitions.
	 *
	 * @since 1.4.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_navigation_menus',
				'description'  => 'List the navigation menus on this site, each with its items as a nested list rather than raw block markup. Templates refer to a menu by its id, so use this to find which menu a template\'s navigation block points at before changing it.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'navigation',
				'callback'     => array( __CLASS__, 'list_navigation_menus' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Return only this menu.',
						),
					),
				),
			),
			array(
				'name'         => 'create_navigation_menu',
				'description'  => 'Create a navigation menu from a list of items and return its id, which you then set as the "ref" attribute of a navigation block in a template. Items are given as objects, not block markup; each link is resolved against the real page, post, or term so it cannot point at something that does not exist.',
				'capability'   => 'edit_theme_options',
				'is_write'     => true,
				'group'        => 'navigation',
				'callback'     => array( __CLASS__, 'create_navigation_menu' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'title', 'items' ),
					'properties' => array(
						'title' => array(
							'type'        => 'string',
							'description' => 'Name for the menu, shown in the editor.',
						),
						'items' => self::items_schema(),
					),
				),
			),
			array(
				'name'         => 'update_navigation_menu',
				'description'  => 'Replace the items of an existing navigation menu, or rename it. The items you pass replace the whole menu, so read it with list_navigation_menus first and send back the full list with your changes applied.',
				'capability'   => 'edit_theme_options',
				'is_write'     => true,
				'group'        => 'navigation',
				'callback'     => array( __CLASS__, 'update_navigation_menu' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'    => array(
							'type'        => 'integer',
							'description' => 'The menu post id, from list_navigation_menus.',
						),
						'title' => array(
							'type'        => 'string',
							'description' => 'New name for the menu.',
						),
						'items' => self::items_schema(),
					),
				),
			),
		);
	}

	/**
	 * JSON Schema for a list of menu items.
	 *
	 * @since 1.4.0
	 * @return array
	 */
	private static function items_schema() {
		return array(
			'type'        => 'array',
			'description' => 'The menu items, in order. Each item is either a link to something on the site ({"type":"page","id":12}), a custom URL ({"label":"Docs","url":"https://example.com"}), the automatic page list ({"type":"page_list"}), or a submenu (any item with a "children" array). Give "type" a post type like "page" or "post", or a taxonomy like "category" or "tag", together with the object\'s "id". The label defaults to the linked object\'s own title.',
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'label'         => array(
						'type'        => 'string',
						'description' => 'Link text. Defaults to the title of the linked object.',
					),
					'type'          => array(
						'type'        => 'string',
						'description' => 'A post type ("page", "post", …), a taxonomy ("category", "tag", …), "custom" for a plain URL, or "page_list" for the automatic list of pages.',
					),
					'id'            => array(
						'type'        => 'integer',
						'description' => 'Id of the post or term to link to. Required unless the item is a custom URL, a page list, or a submenu with no destination.',
					),
					'url'           => array(
						'type'        => 'string',
						'description' => 'Destination for a custom link. Ignored when an id resolves the destination.',
					),
					'description'   => array(
						'type'        => 'string',
						'description' => 'Optional description, shown by some themes.',
					),
					'opensInNewTab' => array(
						'type'        => 'boolean',
						'description' => 'Open the link in a new tab.',
					),
					'children'      => array(
						'type'        => 'array',
						'description' => 'Nested items. An item with children becomes a submenu.',
						'items'       => array( 'type' => 'object' ),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_navigation_menus.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_navigation_menus( array $args ) {
		$query = array(
			'post_type'      => 'wp_navigation',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( ! empty( $args['id'] ) ) {
			$query['p'] = absint( $args['id'] );
		}

		$menus = array();

		foreach ( get_posts( $query ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$menus[] = array(
				'id'     => (int) $post->ID,
				'title'  => $post->post_title,
				'slug'   => $post->post_name,
				'status' => $post->post_status,
				'items'  => self::read_items( parse_blocks( $post->post_content ) ),
			);
		}

		if ( ! empty( $args['id'] ) && ! $menus ) {
			return new \WP_Error( 'sokket_menu_not_found', __( 'No navigation menu with that id.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'menus' => $menus,
			'total' => count( $menus ),
		);
	}

	/**
	 * Tool: create_navigation_menu.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function create_navigation_menu( array $args ) {
		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';

		if ( '' === $title ) {
			return new \WP_Error( 'sokket_missing_title', __( 'A title is required.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! isset( $args['items'] ) || ! is_array( $args['items'] ) ) {
			return new \WP_Error( 'sokket_missing_items', __( 'Provide the menu items as an array.', 'sokket-site-connector-for-mcp' ) );
		}

		$content = self::build_items( $args['items'], 1 );

		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$post_id = BlockContent::insert_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_title'   => $title,
				'post_content' => BlockContent::sanitize( $content ),
				'post_status'  => 'publish',
			)
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return self::describe( get_post( $post_id ), true );
	}

	/**
	 * Tool: update_navigation_menu.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_navigation_menu( array $args ) {
		$menu_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$post    = $menu_id ? get_post( $menu_id ) : null;

		if ( ! $post || 'wp_navigation' !== $post->post_type ) {
			return new \WP_Error( 'sokket_menu_not_found', __( 'No navigation menu with that id.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error( 'sokket_menu_forbidden', __( 'You are not allowed to edit this navigation menu.', 'sokket-site-connector-for-mcp' ) );
		}

		$update = array( 'ID' => $post->ID );

		if ( isset( $args['title'] ) ) {
			$title = sanitize_text_field( (string) $args['title'] );

			if ( '' === $title ) {
				return new \WP_Error( 'sokket_missing_title', __( 'The title cannot be empty.', 'sokket-site-connector-for-mcp' ) );
			}

			$update['post_title'] = $title;
		}

		if ( isset( $args['items'] ) ) {
			if ( ! is_array( $args['items'] ) ) {
				return new \WP_Error( 'sokket_missing_items', __( 'Provide the menu items as an array.', 'sokket-site-connector-for-mcp' ) );
			}

			$content = self::build_items( $args['items'], 1 );

			if ( is_wp_error( $content ) ) {
				return $content;
			}

			$update['post_content'] = BlockContent::sanitize( $content );
		}

		if ( count( $update ) < 2 ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide a title, items, or both.', 'sokket-site-connector-for-mcp' ) );
		}

		$result = BlockContent::update_post( $update );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::describe( get_post( $post->ID ), false );
	}

	/**
	 * Build the response for one menu.
	 *
	 * @since 1.4.0
	 *
	 * @param \WP_Post $post    Menu post.
	 * @param bool     $created Whether it was just created.
	 * @return array
	 */
	private static function describe( \WP_Post $post, $created ) {
		return array(
			'id'      => (int) $post->ID,
			'title'   => $post->post_title,
			'slug'    => $post->post_name,
			'status'  => $post->post_status,
			'items'   => self::read_items( parse_blocks( $post->post_content ) ),
			'created' => (bool) $created,
			'ref'     => (int) $post->ID,
		);
	}

	/**
	 * Turn parsed navigation blocks into a nested item list.
	 *
	 * @since 1.4.0
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[]
	 */
	private static function read_items( array $blocks ) {
		$items = array();

		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

			if ( 'core/page-list' === $name ) {
				$items[] = array( 'type' => 'page_list' );
				continue;
			}

			if ( 'core/navigation-link' !== $name && 'core/navigation-submenu' !== $name ) {
				continue;
			}

			$attrs = isset( $block['attrs'] ) ? (array) $block['attrs'] : array();

			$item = array(
				'label' => isset( $attrs['label'] ) ? $attrs['label'] : '',
				'type'  => isset( $attrs['type'] ) ? $attrs['type'] : 'custom',
				'kind'  => isset( $attrs['kind'] ) ? $attrs['kind'] : 'custom',
				'url'   => isset( $attrs['url'] ) ? $attrs['url'] : '',
			);

			if ( isset( $attrs['id'] ) ) {
				$item['id'] = (int) $attrs['id'];
			}

			if ( ! empty( $attrs['description'] ) ) {
				$item['description'] = $attrs['description'];
			}

			if ( ! empty( $attrs['opensInNewTab'] ) ) {
				$item['opensInNewTab'] = true;
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$item['children'] = self::read_items( $block['innerBlocks'] );
			}

			$items[] = $item;
		}

		return $items;
	}

	/**
	 * Serialize a list of item definitions to navigation block markup.
	 *
	 * @since 1.4.0
	 *
	 * @param array $items Item definitions.
	 * @param int   $depth Current nesting depth, starting at 1.
	 * @return string|\WP_Error
	 */
	private static function build_items( array $items, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			return new \WP_Error(
				'sokket_menu_too_deep',
				sprintf(
					/* translators: %d: maximum nesting depth. */
					__( 'Submenus are nested more than %d levels deep.', 'sokket-site-connector-for-mcp' ),
					self::MAX_DEPTH
				)
			);
		}

		if ( count( $items ) > self::MAX_ITEMS ) {
			return new \WP_Error(
				'sokket_menu_too_large',
				sprintf(
					/* translators: %d: maximum number of items. */
					__( 'A menu level cannot hold more than %d items.', 'sokket-site-connector-for-mcp' ),
					self::MAX_ITEMS
				)
			);
		}

		$markup = '';

		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				return new \WP_Error(
					'sokket_invalid_menu_item',
					sprintf(
						/* translators: %d: item position. */
						__( 'Menu item %d is not an object.', 'sokket-site-connector-for-mcp' ),
						$index + 1
					)
				);
			}

			$built = self::build_item( $item, $index, $depth );

			if ( is_wp_error( $built ) ) {
				return $built;
			}

			$markup .= $built;
		}

		return $markup;
	}

	/**
	 * Serialize one item, resolving whatever it points at.
	 *
	 * @since 1.4.0
	 *
	 * @param array $item  Item definition.
	 * @param int   $index Position, for error messages.
	 * @param int   $depth Current nesting depth.
	 * @return string|\WP_Error
	 */
	private static function build_item( array $item, $index, $depth ) {
		$position = $index + 1;
		$type     = isset( $item['type'] ) ? sanitize_key( (string) $item['type'] ) : '';

		if ( 'page_list' === $type ) {
			return serialize_block(
				array(
					'blockName'    => 'core/page-list',
					'attrs'        => array(),
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				)
			);
		}

		$children = isset( $item['children'] ) && is_array( $item['children'] ) ? $item['children'] : array();
		$attrs    = self::resolve_destination( $item, $type, $position, ! empty( $children ) );

		if ( is_wp_error( $attrs ) ) {
			return $attrs;
		}

		if ( isset( $item['label'] ) && '' !== $item['label'] ) {
			$attrs['label'] = sanitize_text_field( (string) $item['label'] );
		}

		if ( empty( $attrs['label'] ) ) {
			return new \WP_Error(
				'sokket_menu_item_no_label',
				sprintf(
					/* translators: %d: item position. */
					__( 'Menu item %d has no label and none could be taken from what it links to.', 'sokket-site-connector-for-mcp' ),
					$position
				)
			);
		}

		if ( ! empty( $item['description'] ) ) {
			$attrs['description'] = sanitize_text_field( (string) $item['description'] );
		}

		if ( ! empty( $item['opensInNewTab'] ) ) {
			$attrs['opensInNewTab'] = true;
		}

		if ( ! $children ) {
			return serialize_block(
				array(
					'blockName'    => 'core/navigation-link',
					'attrs'        => $attrs,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				)
			);
		}

		$inner = self::build_items( $children, $depth + 1 );

		if ( is_wp_error( $inner ) ) {
			return $inner;
		}

		/*
		 * serialize_block() rebuilds from innerContent, and a null entry is
		 * where an inner block goes. The children are already serialized, so
		 * they are passed through as one chunk with no inner blocks of their own
		 */
		return serialize_block(
			array(
				'blockName'    => 'core/navigation-submenu',
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => $inner,
				'innerContent' => array( $inner ),
			)
		);
	}

	/**
	 * Work out the kind, type, id and url for one item.
	 *
	 * This is the whole point of the tool. A link to a page needs `kind`,
	 * `type`, `id` and `url` to agree, and nothing in WordPress complains when
	 * they do not -- the menu saves and renders and the link 404s. So the
	 * caller names the target and everything else is derived from the object.
	 *
	 * @since 1.4.0
	 *
	 * @param array  $item        Item definition.
	 * @param string $type        Sanitized type value.
	 * @param int    $position    Position, for error messages.
	 * @param bool   $is_submenu  Whether the item has children.
	 * @return array|\WP_Error Attributes for the block.
	 */
	private static function resolve_destination( array $item, $type, $position, $is_submenu ) {
		$id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;

		// A submenu heading is allowed to be a label with nowhere to go.
		if ( '' === $type && ! $id && empty( $item['url'] ) && $is_submenu ) {
			return array(
				'label' => '',
				'type'  => 'custom',
				'kind'  => 'custom',
				'url'   => '#',
			);
		}

		if ( 'custom' === $type || ( '' === $type && ! $id ) ) {
			$url = isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '';

			if ( '' === $url ) {
				return new \WP_Error(
					'sokket_menu_item_no_url',
					sprintf(
						/* translators: %d: item position. */
						__( 'Menu item %d is a custom link but has no usable url.', 'sokket-site-connector-for-mcp' ),
						$position
					)
				);
			}

			return array(
				'label' => '',
				'type'  => 'custom',
				'kind'  => 'custom',
				'url'   => $url,
			);
		}

		if ( ! $id ) {
			return new \WP_Error(
				'sokket_menu_item_no_id',
				sprintf(
					/* translators: 1: item position, 2: the type given. */
					__( 'Menu item %1$d links to a %2$s but gives no id.', 'sokket-site-connector-for-mcp' ),
					$position,
					$type
				)
			);
		}

		if ( post_type_exists( $type ) ) {
			$post = get_post( $id );

			if ( ! $post || $post->post_type !== $type ) {
				return new \WP_Error(
					'sokket_menu_item_not_found',
					sprintf(
						/* translators: 1: item position, 2: post type, 3: id. */
						__( 'Menu item %1$d points at %2$s %3$d, which does not exist. The link would 404.', 'sokket-site-connector-for-mcp' ),
						$position,
						$type,
						$id
					)
				);
			}

			return array(
				'label' => $post->post_title,
				'type'  => $type,
				'kind'  => 'post-type',
				'id'    => (int) $post->ID,
				'url'   => (string) get_permalink( $post ),
			);
		}

		// Core writes "tag" rather than the post_tag taxonomy name.
		$taxonomy = ( 'tag' === $type ) ? 'post_tag' : $type;

		if ( taxonomy_exists( $taxonomy ) ) {
			$term = get_term( $id, $taxonomy );

			if ( ! $term || is_wp_error( $term ) ) {
				return new \WP_Error(
					'sokket_menu_item_not_found',
					sprintf(
						/* translators: 1: item position, 2: taxonomy, 3: id. */
						__( 'Menu item %1$d points at %2$s term %3$d, which does not exist. The link would 404.', 'sokket-site-connector-for-mcp' ),
						$position,
						$taxonomy,
						$id
					)
				);
			}

			$link = get_term_link( $term );

			return array(
				'label' => $term->name,
				'type'  => $type,
				'kind'  => 'taxonomy',
				'id'    => (int) $term->term_id,
				'url'   => is_wp_error( $link ) ? '' : (string) $link,
			);
		}

		return new \WP_Error(
			'sokket_menu_item_unknown_type',
			sprintf(
				/* translators: 1: item position, 2: the type given. */
				__( 'Menu item %1$d has type "%2$s", which is neither a post type nor a taxonomy on this site.', 'sokket-site-connector-for-mcp' ),
				$position,
				$type
			)
		);
	}
}
