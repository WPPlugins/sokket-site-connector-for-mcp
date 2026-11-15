<?php
/**
 * Image previews for tool results.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a local image into an MCP image content block.
 *
 * Lets an agent see a template preview or the image it just rendered before
 * it puts it in a post. Only files inside the uploads directory are read, the
 * preview is downscaled, and nothing is fetched from a URL.
 *
 * @since 1.6.0
 */
final class ImagePreview {

	/**
	 * Longest edge of a preview, in pixels.
	 */
	const MAX_EDGE = 768;

	/**
	 * Image content block for an attachment.
	 *
	 * @since 1.6.0
	 *
	 * @param int $attachment_id Attachment id.
	 * @return array|null Content block, or null when no preview could be made.
	 */
	public static function for_attachment( $attachment_id ) {
		$file = get_attached_file( (int) $attachment_id );

		return $file ? self::for_file( $file ) : null;
	}

	/**
	 * Image content block for an uploads URL, such as a template's preview.
	 *
	 * The URL is mapped onto the uploads directory and never requested.
	 *
	 * @since 1.6.0
	 *
	 * @param string $url URL inside the uploads directory.
	 * @return array|null
	 */
	public static function for_upload_url( $url ) {
		$uploads = wp_upload_dir();
		$base    = set_url_scheme( (string) $uploads['baseurl'], 'https' );
		$url     = set_url_scheme( (string) $url, 'https' );

		if ( '' === $url || 0 !== strpos( $url, trailingslashit( $base ) ) ) {
			return null;
		}

		$relative = rawurldecode( (string) wp_parse_url( substr( $url, strlen( $base ) ), PHP_URL_PATH ) );

		return self::for_file( $uploads['basedir'] . $relative );
	}

	/**
	 * Image content block for a file in the uploads directory.
	 *
	 * @since 1.6.0
	 *
	 * @param string $path Absolute path.
	 * @return array|null
	 */
	public static function for_file( $path ) {
		$uploads = wp_upload_dir();
		$real    = $path ? realpath( $path ) : false;
		$base    = realpath( $uploads['basedir'] );

		if ( ! $real || ! $base || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) ) ) {
			return null;
		}

		$editor = wp_get_image_editor( $real );

		if ( is_wp_error( $editor ) ) {
			return null;
		}

		$size = $editor->get_size();

		if ( $size['width'] > self::MAX_EDGE || $size['height'] > self::MAX_EDGE ) {
			$editor->resize( self::MAX_EDGE, self::MAX_EDGE, false );
		}

		$editor->set_quality( 80 );

		// wp_tempnam() lives in an admin include that a REST request does not load.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$temp  = wp_tempnam( 'sokket-preview.jpg' );
		$saved = $editor->save( $temp . '.jpg', 'image/jpeg' );

		wp_delete_file( $temp );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a temporary file this method just wrote, never a URL.
		$bytes = file_get_contents( $saved['path'] );
		wp_delete_file( $saved['path'] );

		if ( false === $bytes || '' === $bytes ) {
			return null;
		}

		return array(
			'type'     => 'image',
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- MCP image content is base64 by specification.
			'data'     => base64_encode( $bytes ),
			'mimeType' => 'image/jpeg',
		);
	}
}
