<?php
/**
 * Images inside post content.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Places an image block into an existing post.
 *
 * Works with any image in the Media Library: one uploaded with upload_media,
 * rendered from an image template, or already there. The block markup is
 * built from the attachment itself, so the id, size class, URL and alt text
 * always agree and the block opens in the editor without a validation
 * warning.
 *
 * The marker anchor is how an agent writes a whole article first and adds
 * the images afterwards: put a paragraph containing only `[[image:intro]]`
 * where an image belongs, then replace each marker once its image exists.
 *
 * @since 1.6.0
 */
final class ContentImages {

	/**
	 * Marker syntax: `[[image:key]]`.
	 */
	const MARKER = '/^\[\[image:([a-z0-9_-]{1,40})\]\]$/i';

	/**
	 * Tool definitions.
	 *
	 * @since 1.6.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'insert_image_block',
				'description'  => 'Insert an image from the Media Library into an existing post or page as a core/image block. Anchors: "start", "end", "after_block" (after the top-level block at index), "after_heading" (after the first heading containing the text), or "replace_marker" (replace a paragraph that contains only [[image:<marker>]], so you can write the article first with markers and drop each image in once it exists). Returns the inserted block markup.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'media',
				'callback'     => array( __CLASS__, 'insert_image_block' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'attachment_id', 'position' ),
					'properties' => array(
						'post_id'       => array(
							'type'        => 'integer',
							'description' => 'The post or page to insert the image into.',
						),
						'attachment_id' => array(
							'type'        => 'integer',
							'description' => 'The image attachment id.',
						),
						'position'      => array(
							'type' => 'string',
							'enum' => array( 'start', 'end', 'after_block', 'after_heading', 'replace_marker' ),
						),
						'index'         => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'For after_block: zero-based index among top-level blocks.',
						),
						'heading'       => array(
							'type'        => 'string',
							'description' => 'For after_heading: text the heading contains (case-insensitive).',
						),
						'marker'        => array(
							'type'        => 'string',
							'description' => 'For replace_marker: the key inside [[image:<key>]].',
						),
						'size'          => array(
							'type'        => 'string',
							'description' => 'Image size slug: thumbnail, medium, large or full. Default large.',
						),
						'align'         => array(
							'type' => 'string',
							'enum' => array( 'none', 'left', 'center', 'right', 'wide', 'full' ),
						),
						'caption'       => array(
							'type'        => 'string',
							'description' => 'Optional caption shown under the image.',
						),
						'alt'           => array(
							'type'        => 'string',
							'description' => 'Alt text for this placement. Defaults to the attachment alt text.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: insert_image_block.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function insert_image_block( array $args ) {
		$post_id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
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

		$markup = self::image_block(
			isset( $args['attachment_id'] ) ? absint( $args['attachment_id'] ) : 0,
			array(
				'size'    => isset( $args['size'] ) ? $args['size'] : 'large',
				'align'   => isset( $args['align'] ) ? $args['align'] : 'none',
				'caption' => isset( $args['caption'] ) ? $args['caption'] : '',
				'alt'     => isset( $args['alt'] ) ? $args['alt'] : null,
			)
		);

		if ( is_wp_error( $markup ) ) {
			return $markup;
		}

		$position = isset( $args['position'] ) ? (string) $args['position'] : '';
		$content  = self::insert( (string) $post->post_content, $markup, $position, $args );

		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$saved = BlockContent::update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => BlockContent::sanitize( $content ),
			)
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'id'            => $post->ID,
			'attachment_id' => absint( $args['attachment_id'] ),
			'position'      => $position,
			'block'         => $markup,
			'link'          => get_permalink( $post ),
		);
	}

	/**
	 * Markup of a core/image block for an attachment.
	 *
	 * Matches what the block editor saves, so the block validates on open.
	 *
	 * @since 1.6.0
	 *
	 * @param int   $attachment_id Image attachment id.
	 * @param array $options       `size`, `align`, `caption`, and `alt` (null for the attachment's own).
	 * @return string|\WP_Error
	 */
	public static function image_block( $attachment_id, array $options = array() ) {
		$attachment = $attachment_id ? get_post( $attachment_id ) : null;

		if ( ! $attachment || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment ) ) {
			return new \WP_Error( 'sokket_not_an_image', __( 'The attachment does not exist or is not an image.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'read_post', $attachment->ID ) ) {
			return new \WP_Error( 'sokket_attachment_forbidden', __( 'You are not allowed to use this attachment.', 'sokket-site-connector-for-mcp' ) );
		}

		$size  = isset( $options['size'] ) ? sanitize_key( (string) $options['size'] ) : 'large';
		$sizes = array_merge( get_intermediate_image_sizes(), array( 'full' ) );

		if ( ! in_array( $size, $sizes, true ) ) {
			$size = 'large';
		}

		$src = wp_get_attachment_image_src( $attachment->ID, $size );

		if ( ! $src ) {
			return new \WP_Error( 'sokket_not_an_image', __( 'The image file could not be found.', 'sokket-site-connector-for-mcp' ) );
		}

		$align   = isset( $options['align'] ) && in_array( $options['align'], array( 'left', 'center', 'right', 'wide', 'full' ), true ) ? $options['align'] : '';
		$alt     = isset( $options['alt'] ) && null !== $options['alt'] ? (string) $options['alt'] : (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
		$caption = isset( $options['caption'] ) ? trim( wp_strip_all_tags( (string) $options['caption'] ) ) : '';

		$attrs = array(
			'id'              => (int) $attachment->ID,
			'sizeSlug'        => $size,
			'linkDestination' => 'none',
		);

		if ( '' !== $align ) {
			$attrs['align'] = $align;
		}

		$classes = 'wp-block-image' . ( '' !== $align ? ' align' . $align : '' ) . ' size-' . $size;
		$figure  = '<figure class="' . esc_attr( $classes ) . '"><img src="' . esc_url( $src[0] ) . '" alt="' . esc_attr( sanitize_text_field( $alt ) ) . '" class="wp-image-' . (int) $attachment->ID . '"/>';

		if ( '' !== $caption ) {
			$figure .= '<figcaption class="wp-element-caption">' . esc_html( $caption ) . '</figcaption>';
		}

		$figure .= '</figure>';

		return '<!-- wp:image ' . serialize_block_attributes( $attrs ) . " -->\n" . $figure . "\n<!-- /wp:image -->";
	}

	/**
	 * Insert block markup into post content at an anchor.
	 *
	 * @param string $content  Current content.
	 * @param string $markup   Block markup to insert.
	 * @param string $position Anchor type.
	 * @param array  $args     Tool arguments (index, heading, marker).
	 * @return string|\WP_Error New content.
	 */
	private static function insert( $content, $markup, $position, array $args ) {
		$new = parse_blocks( $markup );
		$new = $new[0];

		if ( 'start' === $position || 'end' === $position ) {
			$content = trim( $content );

			if ( '' === $content ) {
				return $markup;
			}

			return 'start' === $position ? $markup . "\n\n" . $content : $content . "\n\n" . $markup;
		}

		if ( ! has_blocks( $content ) ) {
			return new \WP_Error( 'sokket_not_block_content', __( 'This post has classic (non-block) content, so only the "start" and "end" positions work.', 'sokket-site-connector-for-mcp' ) );
		}

		$blocks = parse_blocks( $content );

		switch ( $position ) {
			case 'after_block':
				$index = isset( $args['index'] ) ? absint( $args['index'] ) : -1;
				$seen  = -1;

				foreach ( $blocks as $i => $block ) {
					if ( null !== $block['blockName'] && ++$seen === $index ) {
						array_splice( $blocks, $i + 1, 0, array( self::separator(), $new ) );

						return serialize_blocks( $blocks );
					}
				}

				return new \WP_Error( 'sokket_anchor_not_found', __( 'There is no top-level block at that index.', 'sokket-site-connector-for-mcp' ) );

			case 'after_heading':
				$needle = isset( $args['heading'] ) ? trim( (string) $args['heading'] ) : '';

				if ( '' === $needle ) {
					return new \WP_Error( 'sokket_missing_anchor', __( 'Give the heading text to insert after.', 'sokket-site-connector-for-mcp' ) );
				}

				$match = function ( $block ) use ( $needle ) {
					return 'core/heading' === $block['blockName'] && false !== stripos( wp_strip_all_tags( (string) $block['innerHTML'] ), $needle );
				};

				$done = self::splice( $blocks, $match, $new, false );

				return $done ? serialize_blocks( $blocks ) : new \WP_Error( 'sokket_anchor_not_found', __( 'No heading contains that text.', 'sokket-site-connector-for-mcp' ) );

			case 'replace_marker':
				$key = isset( $args['marker'] ) ? strtolower( trim( (string) $args['marker'] ) ) : '';

				if ( '' === $key ) {
					return new \WP_Error( 'sokket_missing_anchor', __( 'Give the marker key, the part after "image:" in [[image:key]].', 'sokket-site-connector-for-mcp' ) );
				}

				$match = function ( $block ) use ( $key ) {
					return 'core/paragraph' === $block['blockName']
						&& preg_match( self::MARKER, trim( wp_strip_all_tags( (string) $block['innerHTML'] ) ), $found )
						&& strtolower( $found[1] ) === $key;
				};

				$done = self::splice( $blocks, $match, $new, true );

				return $done ? serialize_blocks( $blocks ) : new \WP_Error(
					'sokket_anchor_not_found',
					/* translators: %s: marker text. */
					sprintf( __( 'No paragraph contains only %s.', 'sokket-site-connector-for-mcp' ), '[[image:' . $key . ']]' )
				);
		}

		return new \WP_Error( 'sokket_invalid_position', __( 'Position must be start, end, after_block, after_heading or replace_marker.', 'sokket-site-connector-for-mcp' ) );
	}

	/**
	 * Insert after, or replace, the first block matching a test, at any depth.
	 *
	 * Nested inserts keep `innerContent` in step: each null in it stands for
	 * the next inner block, so a new block needs a new null after its
	 * neighbour's.
	 *
	 * @param array    $blocks  Blocks, changed in place.
	 * @param callable $test         Test.
	 * @param array    $block_to_add Parsed block to insert.
	 * @param bool     $replace Replace the match instead of inserting after it.
	 * @return bool Whether a block matched.
	 */
	private static function splice( array &$blocks, callable $test, array $block_to_add, $replace ) {
		foreach ( $blocks as $i => $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}

			if ( call_user_func( $test, $block ) ) {
				if ( $replace ) {
					$blocks[ $i ] = $block_to_add;
				} else {
					array_splice( $blocks, $i + 1, 0, array( self::separator(), $block_to_add ) );
				}

				return true;
			}

			if ( empty( $block['innerBlocks'] ) ) {
				continue;
			}

			$inner = $block['innerBlocks'];
			$count = count( $inner );

			if ( ! self::splice( $inner, $test, $block_to_add, $replace ) ) {
				continue;
			}

			// Top-level separators are freeform blocks; nested lists must hold real blocks only.
			$inner = array_values(
				array_filter(
					$inner,
					function ( $b ) {
						return null !== $b['blockName'];
					}
				)
			);

			if ( count( $inner ) > $count ) {
				// One block was added: find which and add its null placeholder after the previous one.
				$added = 0;
				foreach ( $inner as $k => $b ) {
					if ( ! isset( $block['innerBlocks'][ $k ] ) || $block['innerBlocks'][ $k ] !== $b ) {
						$added = $k;
						break;
					}
				}

				$block['innerContent'] = self::add_placeholder( $block['innerContent'], $added );
			}

			$block['innerBlocks'] = $inner;
			$blocks[ $i ]         = $block;

			return true;
		}

		return false;
	}

	/**
	 * Add a null placeholder to innerContent so it stands for inner block $index.
	 *
	 * @param array $inner_content innerContent.
	 * @param int   $index         Index of the new inner block.
	 * @return array
	 */
	private static function add_placeholder( array $inner_content, $index ) {
		$seen = -1;

		foreach ( $inner_content as $pos => $chunk ) {
			if ( null === $chunk && ++$seen === $index - 1 ) {
				array_splice( $inner_content, $pos + 1, 0, array( "\n\n", null ) );

				return $inner_content;
			}
		}

		// Index 0, or no previous block: put it before the first placeholder.
		foreach ( $inner_content as $pos => $chunk ) {
			if ( null === $chunk ) {
				array_splice( $inner_content, $pos, 0, array( null, "\n\n" ) );

				return $inner_content;
			}
		}

		$inner_content[] = null;

		return $inner_content;
	}

	/**
	 * A freeform block holding the blank line between two blocks.
	 *
	 * @return array
	 */
	private static function separator() {
		return array(
			'blockName'    => null,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => "\n\n",
			'innerContent' => array( "\n\n" ),
		);
	}
}
