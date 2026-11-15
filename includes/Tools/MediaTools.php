<?php
/**
 * Media library tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Media library inspection and image upload.
 *
 * Uploads accept base64-encoded bytes only. The plugin never fetches a remote
 * URL, so these tools introduce no outbound HTTP request and no SSRF surface.
 * The stored file extension is always derived from the decoded bytes, never
 * from the caller-supplied filename, and the accepted media types are a
 * hard-coded raster image list that neither a site MIME filter nor the
 * unfiltered_upload capability can widen.
 *
 * @since 1.1.0
 */
final class MediaTools {

	/**
	 * Raster image types this plugin will ever write to disk.
	 *
	 * SVG is deliberately absent: it is XML, it can carry script, and an
	 * uploaded SVG is stored XSS against anyone who opens it.
	 *
	 * @since 1.1.0
	 * @var array<string,string> MIME type => file extension.
	 */
	const IMAGE_TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	/**
	 * Tool definitions.
	 *
	 * @since 1.1.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_media',
				'description'  => 'List media library attachments with id, title, URL, MIME type, and dimensions. Use this to find an existing image before uploading a new one.',
				'capability'   => 'upload_files',
				'is_write'     => false,
				'group'        => 'media',
				'callback'     => array( __CLASS__, 'list_media' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'search'    => array(
							'type'        => 'string',
							'description' => 'Filter by title, filename, or caption.',
						),
						'mime_type' => array(
							'type'        => 'string',
							'description' => 'Restrict to one MIME type, for example "image/png".',
						),
						'post_id'   => array(
							'type'        => 'integer',
							'description' => 'Only attachments uploaded to this post.',
						),
						'per_page'  => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-50). Default 20.',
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
				'name'         => 'upload_media',
				'description'  => 'Upload an image to the media library from base64-encoded bytes and return its attachment id and URL. Accepts JPEG, PNG, GIF, WebP, and AVIF only. Use the returned attachment id with set_featured_image, or the returned URL inside post content.',
				'capability'   => 'upload_files',
				'is_write'     => true,
				'group'        => 'media',
				'callback'     => array( __CLASS__, 'upload_media' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'filename', 'data' ),
					'properties' => array(
						'filename'    => array(
							'type'        => 'string',
							'description' => 'Desired file name, for example "sunset.jpg". The extension is corrected to match the actual image data.',
						),
						'data'        => array(
							'type'        => 'string',
							'description' => 'The image file contents, base64-encoded. A "data:image/...;base64," prefix is accepted and stripped.',
						),
						'title'       => array(
							'type'        => 'string',
							'description' => 'Attachment title. Defaults to the file name.',
						),
						'alt_text'    => array(
							'type'        => 'string',
							'description' => 'Alternative text for accessibility. Strongly recommended.',
						),
						'caption'     => array(
							'type'        => 'string',
							'description' => 'Attachment caption.',
						),
						'description' => array(
							'type'        => 'string',
							'description' => 'Attachment description.',
						),
						'post_id'     => array(
							'type'        => 'integer',
							'description' => 'Attach the upload to this post. Requires edit permission on that post.',
						),
					),
				),
			),
			array(
				'name'         => 'set_featured_image',
				'description'  => 'Set or clear the featured image (post thumbnail) of a post or page. Pass attachment_id 0 to remove the current featured image.',
				'capability'   => 'edit_posts',
				'is_write'     => true,
				'group'        => 'media',
				'callback'     => array( __CLASS__, 'set_featured_image' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'post_id', 'attachment_id' ),
					'properties' => array(
						'post_id'       => array(
							'type'        => 'integer',
							'description' => 'The post or page id.',
						),
						'attachment_id' => array(
							'type'        => 'integer',
							'description' => 'The image attachment id, or 0 to clear the featured image.',
							'minimum'     => 0,
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_media.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_media( array $args ) {
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 50, absint( $args['per_page'] ) ) ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;

		$query_args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( isset( $args['search'] ) && '' !== $args['search'] ) {
			$query_args['s'] = sanitize_text_field( (string) $args['search'] );
		}

		if ( isset( $args['mime_type'] ) && '' !== $args['mime_type'] ) {
			$mime = sanitize_mime_type( (string) $args['mime_type'] );

			if ( '' === $mime || ! in_array( $mime, get_allowed_mime_types(), true ) ) {
				return new \WP_Error( 'sokket_invalid_mime', __( 'Unknown MIME type filter.', 'sokket-site-connector-for-mcp' ) );
			}

			$query_args['post_mime_type'] = $mime;
		}

		if ( ! empty( $args['post_id'] ) ) {
			$query_args['post_parent'] = absint( $args['post_id'] );
		}

		$query = new \WP_Query( $query_args );
		$items = array();

		foreach ( $query->posts as $attachment ) {
			$items[] = self::describe( $attachment->ID );
		}

		return array(
			'media'       => $items,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
		);
	}

	/**
	 * Tool: upload_media.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function upload_media( array $args ) {
		$filename = isset( $args['filename'] ) ? sanitize_file_name( (string) $args['filename'] ) : '';
		if ( '' === $filename ) {
			return new \WP_Error( 'sokket_missing_filename', __( 'A file name is required.', 'sokket-site-connector-for-mcp' ) );
		}

		$parent = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		if ( $parent > 0 ) {
			if ( ! get_post( $parent ) ) {
				return new \WP_Error( 'sokket_post_not_found', __( 'Post not found.', 'sokket-site-connector-for-mcp' ) );
			}

			$policy = PostTypePolicy::check_read( get_post_type( $parent ) );
			if ( is_wp_error( $policy ) ) {
				return $policy;
			}

			if ( ! current_user_can( 'edit_post', $parent ) ) {
				return new \WP_Error( 'sokket_post_forbidden', __( 'You are not allowed to edit the post this upload would be attached to.', 'sokket-site-connector-for-mcp' ) );
			}
		}

		$bytes = self::decode( isset( $args['data'] ) ? $args['data'] : null );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}

		$size = strlen( $bytes );
		$max  = self::max_upload_size();

		if ( $size > $max ) {
			return new \WP_Error(
				'sokket_upload_too_large',
				sprintf(
					/* translators: %s: human readable maximum file size. */
					__( 'The image is larger than the %s upload limit.', 'sokket-site-connector-for-mcp' ),
					size_format( $max )
				)
			);
		}

		$budget = self::check_budget( $size );
		if ( is_wp_error( $budget ) ) {
			return $budget;
		}

		$mime = self::detect_image_mime( $bytes );
		if ( is_wp_error( $mime ) ) {
			return $mime;
		}

		// The stored extension always comes from the decoded bytes. This is the
		// defence that matters: a PHP payload named "cat.jpg" is written under
		// an image extension the web server will never execute.
		$filename = self::force_extension( $filename, self::IMAGE_TYPES[ $mime ] );

		$upload = wp_upload_bits( $filename, null, $bytes );

		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) ) {
			return new \WP_Error(
				'sokket_upload_failed',
				is_array( $upload ) && ! empty( $upload['error'] )
					? (string) $upload['error']
					: __( 'The upload could not be written.', 'sokket-site-connector-for-mcp' )
			);
		}

		$title = isset( $args['title'] ) && '' !== $args['title']
			? sanitize_text_field( (string) $args['title'] )
			: preg_replace( '/\.[^.]+$/', '', wp_basename( $upload['file'] ) );

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => $title,
				'post_content'   => isset( $args['description'] ) ? sanitize_textarea_field( (string) $args['description'] ) : '',
				'post_excerpt'   => isset( $args['caption'] ) ? sanitize_textarea_field( (string) $args['caption'] ) : '',
				'post_status'    => 'inherit',
				'post_author'    => get_current_user_id(),
				'guid'           => $upload['url'],
			),
			$upload['file'],
			$parent,
			true
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $upload['file'] );

			return $attachment_id;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

		if ( isset( $args['alt_text'] ) && '' !== $args['alt_text'] ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $args['alt_text'] ) );
		}

		self::record_upload( $size );

		return self::describe( (int) $attachment_id );
	}

	/**
	 * Tool: set_featured_image.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function set_featured_image( array $args ) {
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

		if ( ! post_type_supports( $post->post_type, 'thumbnail' ) ) {
			return new \WP_Error( 'sokket_no_thumbnail_support', __( 'This post type does not support featured images.', 'sokket-site-connector-for-mcp' ) );
		}

		$attachment_id = isset( $args['attachment_id'] ) ? absint( $args['attachment_id'] ) : 0;

		if ( 0 === $attachment_id ) {
			delete_post_thumbnail( $post->ID );

			return array(
				'id'             => $post->ID,
				'post_id'        => $post->ID,
				'attachment_id'  => 0,
				'featured_image' => null,
			);
		}

		$attachment = get_post( $attachment_id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return new \WP_Error( 'sokket_attachment_not_found', __( 'Attachment not found.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'sokket_not_an_image', __( 'The attachment is not an image.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! set_post_thumbnail( $post->ID, $attachment_id ) ) {
			return new \WP_Error( 'sokket_thumbnail_failed', __( 'The featured image could not be set.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'             => $post->ID,
			'post_id'        => $post->ID,
			'attachment_id'  => $attachment_id,
			'featured_image' => wp_get_attachment_url( $attachment_id ),
			'link'           => get_permalink( $post->ID ),
		);
	}

	/**
	 * Decode a base64 payload, tolerating a data URI prefix.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $data Raw argument value.
	 * @return string|\WP_Error Decoded bytes or error.
	 */
	private static function decode( $data ) {
		if ( ! is_string( $data ) || '' === $data ) {
			return new \WP_Error( 'sokket_missing_data', __( 'Base64-encoded image data is required.', 'sokket-site-connector-for-mcp' ) );
		}

		// Accept a "data:image/png;base64,AAAA..." URI as well as a bare payload.
		if ( 0 === strpos( $data, 'data:' ) ) {
			$comma = strpos( $data, ',' );

			if ( false === $comma ) {
				return new \WP_Error( 'sokket_invalid_data', __( 'The data URI is malformed.', 'sokket-site-connector-for-mcp' ) );
			}

			$data = substr( $data, $comma + 1 );
		}

		$data = preg_replace( '/\s+/', '', $data );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a caller-supplied image payload; the bytes are type-checked below.
		$bytes = base64_decode( $data, true );

		if ( false === $bytes || '' === $bytes ) {
			return new \WP_Error( 'sokket_invalid_data', __( 'The image data is not valid base64.', 'sokket-site-connector-for-mcp' ) );
		}

		return $bytes;
	}

	/**
	 * Determine the image type of a decoded buffer.
	 *
	 * The result is intersected with a hard-coded raster list, so neither a
	 * site MIME filter nor the unfiltered_upload capability can widen what
	 * this tool accepts.
	 *
	 * @since 1.1.0
	 *
	 * @param string $bytes Decoded file contents.
	 * @return string|\WP_Error MIME type or error.
	 */
	private static function detect_image_mime( $bytes ) {
		$mime = '';

		if ( function_exists( 'finfo_buffer' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );

			if ( false !== $finfo ) {
				$mime = (string) finfo_buffer( $finfo, $bytes );
				finfo_close( $finfo );
			}
		}

		if ( ! isset( self::IMAGE_TYPES[ $mime ] ) && function_exists( 'getimagesizefromstring' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Malformed data must fail into the error below, not warn.
			$info = @getimagesizefromstring( $bytes );

			if ( is_array( $info ) && ! empty( $info['mime'] ) ) {
				$mime = (string) $info['mime'];
			}
		}

		/**
		 * Filters the image MIME types the upload_media tool accepts.
		 *
		 * Values outside the plugin's raster image list are discarded: this
		 * filter can narrow the accepted set but never widen it, so SVG and
		 * other script-bearing formats cannot be enabled through it.
		 *
		 * @since 1.1.0
		 *
		 * @param string[] $mimes Allowed MIME types.
		 */
		$allowed = (array) apply_filters( 'sokket_allowed_upload_mimes', array_keys( self::IMAGE_TYPES ) );
		$allowed = array_values( array_intersect( $allowed, array_keys( self::IMAGE_TYPES ) ) );

		if ( ! in_array( $mime, $allowed, true ) ) {
			return new \WP_Error(
				'sokket_unsupported_image',
				sprintf(
					/* translators: %s: comma separated list of accepted MIME types. */
					__( 'Only image uploads are accepted (%s).', 'sokket-site-connector-for-mcp' ),
					implode( ', ', $allowed )
				)
			);
		}

		// The site may still forbid the type through its own MIME settings.
		if ( ! in_array( $mime, get_allowed_mime_types(), true ) ) {
			return new \WP_Error( 'sokket_mime_not_permitted', __( 'This site does not permit uploads of that image type.', 'sokket-site-connector-for-mcp' ) );
		}

		return $mime;
	}

	/**
	 * Replace a file name's extension with the one matching its real type.
	 *
	 * @since 1.1.0
	 *
	 * @param string $filename  Sanitized file name.
	 * @param string $extension Extension without a leading dot.
	 * @return string
	 */
	private static function force_extension( $filename, $extension ) {
		$base = (string) preg_replace( '/\.[^.]*$/', '', $filename );
		$base = trim( $base, '.' );

		if ( '' === $base ) {
			$base = 'image';
		}

		return $base . '.' . $extension;
	}

	/**
	 * Largest upload this tool will accept.
	 *
	 * @since 1.1.0
	 * @return int Bytes.
	 */
	private static function max_upload_size() {
		/**
		 * Filters the maximum size of a single upload_media call.
		 *
		 * The effective limit is also capped by the server's own upload limit.
		 *
		 * @since 1.1.0
		 *
		 * @param int $bytes Maximum bytes. Default 8 MB.
		 */
		$max = (int) apply_filters( 'sokket_max_upload_size', 8 * MB_IN_BYTES );

		return max( 1, min( $max, (int) wp_max_upload_size() ) );
	}

	/**
	 * Check the connected user's hourly upload budget.
	 *
	 * An agent that loops can otherwise fill the uploads directory faster than
	 * anyone will notice, which is the one failure mode a human uploader does
	 * not share.
	 *
	 * @since 1.1.0
	 *
	 * @param int $size Size of the pending upload in bytes.
	 * @return true|\WP_Error
	 */
	public static function check_budget( $size ) {
		/**
		 * Filters how many images one user may upload through MCP per hour.
		 *
		 * @since 1.1.0
		 *
		 * @param int $max_uploads Maximum uploads per hour. Default 20.
		 */
		$max_count = (int) apply_filters( 'sokket_max_uploads_per_hour', 20 );

		/**
		 * Filters how many bytes one user may upload through MCP per hour.
		 *
		 * @since 1.1.0
		 *
		 * @param int $max_bytes Maximum bytes per hour. Default 25 MB.
		 */
		$max_bytes = (int) apply_filters( 'sokket_max_upload_bytes_per_hour', 25 * MB_IN_BYTES );

		if ( $max_count < 1 && $max_bytes < 1 ) {
			return true;
		}

		$used = self::budget_used();

		if ( $max_count > 0 && $used['count'] >= $max_count ) {
			return new \WP_Error( 'sokket_upload_budget', __( 'The hourly upload limit for this user has been reached. Try again later.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( $max_bytes > 0 && ( $used['bytes'] + $size ) > $max_bytes ) {
			return new \WP_Error( 'sokket_upload_budget_bytes', __( 'The hourly upload size limit for this user has been reached. Try again later.', 'sokket-site-connector-for-mcp' ) );
		}

		return true;
	}

	/**
	 * Read the current hour's upload tally for the connected user.
	 *
	 * @since 1.1.0
	 * @return array Count and bytes used.
	 */
	private static function budget_used() {
		$used = get_transient( self::budget_key() );

		if ( ! is_array( $used ) ) {
			return array(
				'count' => 0,
				'bytes' => 0,
			);
		}

		return array(
			'count' => isset( $used['count'] ) ? (int) $used['count'] : 0,
			'bytes' => isset( $used['bytes'] ) ? (int) $used['bytes'] : 0,
		);
	}

	/**
	 * Add a completed upload to the hourly tally.
	 *
	 * @since 1.1.0
	 *
	 * @param int $size Uploaded bytes.
	 * @return void
	 */
	public static function record_upload( $size ) {
		$used = self::budget_used();

		set_transient(
			self::budget_key(),
			array(
				'count' => $used['count'] + 1,
				'bytes' => $used['bytes'] + (int) $size,
			),
			HOUR_IN_SECONDS
		);
	}

	/**
	 * Transient key holding the connected user's upload tally.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	private static function budget_key() {
		return 'sokket_upl_' . get_current_user_id();
	}

	/**
	 * Build the response shape for one attachment.
	 *
	 * @since 1.1.0
	 *
	 * @param int $attachment_id Attachment id.
	 * @return array
	 */
	public static function describe( $attachment_id ) {
		$attachment = get_post( $attachment_id );
		$metadata   = wp_get_attachment_metadata( $attachment_id );

		$sizes = array();
		if ( is_array( $metadata ) && ! empty( $metadata['sizes'] ) ) {
			foreach ( array_keys( $metadata['sizes'] ) as $size_name ) {
				$src = wp_get_attachment_image_src( $attachment_id, $size_name );

				if ( is_array( $src ) ) {
					$sizes[ $size_name ] = array(
						'url'    => $src[0],
						'width'  => (int) $src[1],
						'height' => (int) $src[2],
					);
				}
			}
		}

		return array(
			'id'        => (int) $attachment_id,
			'title'     => $attachment ? get_the_title( $attachment ) : '',
			'filename'  => wp_basename( (string) get_attached_file( $attachment_id ) ),
			'url'       => wp_get_attachment_url( $attachment_id ),
			'mime_type' => $attachment ? $attachment->post_mime_type : '',
			'alt_text'  => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'   => $attachment ? $attachment->post_excerpt : '',
			'width'     => is_array( $metadata ) && isset( $metadata['width'] ) ? (int) $metadata['width'] : null,
			'height'    => is_array( $metadata ) && isset( $metadata['height'] ) ? (int) $metadata['height'] : null,
			'post_id'   => $attachment ? (int) $attachment->post_parent : 0,
			'date'      => $attachment ? $attachment->post_date_gmt : '',
			'sizes'     => $sizes,
		);
	}
}
