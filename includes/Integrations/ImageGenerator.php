<?php
/**
 * Image Generator integration.
 *
 * @package SOKKET
 */

namespace SOKKET\Integrations;

use SOKKET\Tools\ContentImages;
use SOKKET\Tools\ImagePreview;
use SOKKET\Tools\MediaTools;
use SOKKET\Tools\PostTypePolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Renders images from the admin's own Image Generator templates.
 *
 * The admin designs templates in Image Generator's Template Studio (canvas,
 * text layers with merge tags such as `{title}`, shapes, logos). These tools
 * let an agent pick a template, fill its text and render it into the Media
 * Library, as a featured image or an image inside the post.
 *
 * Only Image Generator's integration API (`aimg_render_template()` and
 * friends, AIMG_API_VERSION 1) is used. That API draws locally with GD and
 * refuses templates with stock-photo or AI layers, so the plugin's AI and
 * stock-photo features are never reached from here. Every call also runs
 * inside NoOutbound::run().
 *
 * @since 1.6.0
 */
final class ImageGenerator extends Integration {

	/**
	 * Image Generator integration API version required.
	 */
	const API_VERSION = 1;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'image-generator';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return 'Image Generator';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Render on-brand images from your image templates, for featured images and images inside posts. Templates are drawn on this server; no online service is used.', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_version() {
		return defined( 'AIMG_VERSION' ) ? (string) AIMG_VERSION : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function unmet_requirement() {
		if ( ! defined( 'AIMG_API_VERSION' ) || (int) AIMG_API_VERSION < self::API_VERSION || ! function_exists( 'aimg_render_template' ) ) {
			return __( 'This version of Image Generator has no integration API (added in Image Generator 1.9.0). Update Image Generator.', 'sokket-site-connector-for-mcp' );
		}

		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group_labels() {
		return array( 'images' => __( 'Image templates', 'sokket-site-connector-for-mcp' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function definitions() {
		return array(
			array(
				'name'        => 'list_image_templates',
				'description' => 'List the image templates designed in Image Generator: size, aspect (landscape/square/portrait), the merge tags their text uses (e.g. title, excerpt, custom_field:price), whether it is the default, and a preview URL. Use it to pick a template before render_image_template: a 1200x630 landscape one for featured images, another for images inside the article. Templates with remote_layers: true need an online service and cannot be rendered here.',
				'capability'  => 'edit_posts',
				'is_write'    => false,
				'group'       => 'images',
				'callback'    => array( __CLASS__, 'list_image_templates' ),
			),
			array(
				'name'         => 'get_image_template',
				'description'  => 'Get one image template with its text layers: the text with merge tags, the box it must fit in, and the line limit, so you know how much text fits before rendering. include_preview: true also returns the template preview as an image you can look at.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'group'        => 'images',
				'callback'     => array( __CLASS__, 'get_image_template' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'              => array(
							'type'        => 'integer',
							'description' => 'Template id from list_image_templates.',
						),
						'include_preview' => array(
							'type'        => 'boolean',
							'description' => 'Return the preview image too. Default false.',
						),
					),
				),
			),
			array(
				'name'         => 'render_image_template',
				'description'  => 'Render an image template into the Media Library and return the new image: attachment id, URL, size, and ready-to-paste core/image block markup. tags fill the template text (e.g. {"title": "Step 2: Water daily", "excerpt": "Ten minutes is enough"}); tags you leave out come from post_id when given. set_featured: true makes it the featured image of post_id. To put it inside a post, paste the returned block into create_post/update_post content, or call insert_image_block. include_image: true returns the rendered image so you can check it.',
				'capability'   => 'upload_files',
				'is_write'     => true,
				'group'        => 'images',
				'callback'     => array( __CLASS__, 'render_image_template' ),
				// Writes the image file before the database, so it can't be rehearsed.
				'validate'     => '__return_true',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'template_id'   => array(
							'type'        => 'integer',
							'description' => 'Template id. Omit or 0 for the default template (else a random published one).',
						),
						'post_id'       => array(
							'type'        => 'integer',
							'description' => 'The post the image is for. Supplies tag values you do not give, and becomes the attachment parent.',
						),
						'tags'          => array(
							'type'                 => 'object',
							'description'          => 'Merge-tag values, name => text. Names are a-z and _, or custom_field:key. At most 50, 500 characters each.',
							'additionalProperties' => array( 'type' => 'string' ),
						),
						'alt'           => array(
							'type'        => 'string',
							'description' => 'Alt text describing the image. Defaults to the title tag, then the post title.',
						),
						'title'         => array(
							'type'        => 'string',
							'description' => 'Media Library title. Defaults to the alt text.',
						),
						'caption'       => array(
							'type'        => 'string',
							'description' => 'Media Library caption.',
						),
						'set_featured'  => array(
							'type'        => 'boolean',
							'description' => 'Set the image as the featured image of post_id. Default false.',
						),
						'size'          => array(
							'type'        => 'string',
							'description' => 'Image size slug for the returned block markup. Default large.',
						),
						'include_image' => array(
							'type'        => 'boolean',
							'description' => 'Return the rendered image so you can look at it. Default false.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_image_templates.
	 *
	 * @since 1.6.0
	 * @return array|\WP_Error
	 */
	public static function list_image_templates() {
		$summaries = NoOutbound::run( 'aimg_get_template_summaries' );

		if ( is_wp_error( $summaries ) ) {
			return $summaries;
		}

		$templates = array();

		foreach ( (array) $summaries as $summary ) {
			if ( ! is_array( $summary ) ) {
				continue;
			}

			unset( $summary['text_layers'] );
			$templates[] = $summary;
		}

		return array(
			'templates' => $templates,
			'total'     => count( $templates ),
		);
	}

	/**
	 * Tool: get_image_template.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_image_template( array $args ) {
		$id      = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$summary = NoOutbound::run(
			function () use ( $id ) {
				return aimg_get_template_summary( $id );
			}
		);

		if ( is_wp_error( $summary ) ) {
			return $summary;
		}

		if ( ! empty( $args['include_preview'] ) && ! empty( $summary['preview_url'] ) ) {
			$preview = ImagePreview::for_upload_url( $summary['preview_url'] );

			if ( $preview ) {
				$summary['_content'] = array( $preview );
			}
		}

		return $summary;
	}

	/**
	 * Tool: render_image_template.
	 *
	 * @since 1.6.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function render_image_template( array $args ) {
		$post_id  = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$featured = ! empty( $args['set_featured'] );

		if ( $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
			}

			$policy = PostTypePolicy::check_read( $post->post_type );
			if ( is_wp_error( $policy ) ) {
				return $policy;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to edit the post this image is for.', 'sokket-site-connector-for-mcp' ) );
			}
		} elseif ( $featured ) {
			return new \WP_Error( 'sokket_missing_post', __( 'set_featured needs post_id.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( isset( $args['tags'] ) && ! is_array( $args['tags'] ) ) {
			return new \WP_Error( 'sokket_invalid_tags', __( 'tags must be an object of name => text.', 'sokket-site-connector-for-mcp' ) );
		}

		// Count against the same hourly budget as uploads before spending CPU on GD.
		$budget = MediaTools::check_budget( 0 );
		if ( is_wp_error( $budget ) ) {
			return $budget;
		}

		$tags     = isset( $args['tags'] ) ? $args['tags'] : array();
		$template = isset( $args['template_id'] ) ? absint( $args['template_id'] ) : 0;

		$rendered = NoOutbound::run(
			function () use ( $template, $post_id, $tags ) {
				return aimg_render_template(
					$template,
					array(
						'post_id' => $post_id,
						'tags'    => $tags,
					)
				);
			}
		);

		if ( is_wp_error( $rendered ) ) {
			return $rendered;
		}

		$size = (int) filesize( $rendered['path'] );

		$budget = MediaTools::check_budget( $size );
		if ( is_wp_error( $budget ) ) {
			wp_delete_file( $rendered['path'] );

			return $budget;
		}

		$alt = isset( $args['alt'] ) ? sanitize_text_field( (string) $args['alt'] ) : '';

		if ( '' === $alt && isset( $tags['title'] ) && is_scalar( $tags['title'] ) ) {
			$alt = sanitize_text_field( (string) $tags['title'] );
		}

		if ( '' === $alt && $post_id ) {
			$alt = sanitize_text_field( get_the_title( $post_id ) );
		}

		$title = isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : $alt;
		$path  = $rendered['path'];

		$attachment_id = NoOutbound::run(
			function () use ( $path, $title, $alt, $args, $post_id, $rendered ) {
				return aimg_import_rendered_image(
					$path,
					array(
						'title'       => $title,
						'alt'         => $alt,
						'caption'     => isset( $args['caption'] ) ? (string) $args['caption'] : '',
						'parent'      => $post_id,
						'template_id' => (int) $rendered['template_id'],
						'source'      => 'sokket',
					)
				);
			}
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $path );

			return $attachment_id;
		}

		MediaTools::record_upload( $size );

		$result = MediaTools::describe( (int) $attachment_id );

		$result['template_id']  = (int) $rendered['template_id'];
		$result['set_featured'] = false;

		if ( $featured ) {
			$result['set_featured'] = (bool) set_post_thumbnail( $post_id, (int) $attachment_id );
		}

		$block = ContentImages::image_block( (int) $attachment_id, array( 'size' => isset( $args['size'] ) ? $args['size'] : 'large' ) );

		if ( ! is_wp_error( $block ) ) {
			$result['block'] = $block;
		}

		// The big sizes list is noise here; the block and URL are what get used.
		unset( $result['sizes'] );

		if ( ! empty( $args['include_image'] ) ) {
			$preview = ImagePreview::for_attachment( (int) $attachment_id );

			if ( $preview ) {
				$result['_content'] = array( $preview );
			}
		}

		return $result;
	}
}
