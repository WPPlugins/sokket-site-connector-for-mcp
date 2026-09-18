<?php
/**
 * Block-aware content sanitizing.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes post content without destroying block markup.
 *
 * Running wp_kses_post() over a whole post is the wrong shape for block
 * content. It treats the block delimiters as ordinary HTML comments and the
 * attribute JSON inside them as ordinary text, which produces two failures
 * that are invisible until someone opens the editor:
 *
 *  - Ampersands inside attribute JSON are entity-encoded, so a `content` or
 *    `url` attribute holding `a & b` comes back as `a &amp; b`. The attribute
 *    no longer matches the saved HTML and the editor reports "This block
 *    contains unexpected or invalid content."
 *  - Tags outside $allowedposttags are dropped from the block's inner HTML.
 *    `svg` and `iframe` are the ones that matter for design work: a Custom
 *    HTML block holding an inline icon is emptied.
 *
 * So this class parses first, filters only the parts that are really HTML,
 * and lets core re-serialize. Attributes are left alone because
 * serialize_block_attributes() already hex-escapes `<`, `>`, `&` and `--`
 * when writing them back, so they cannot break out of the comment or inject
 * markup into the document.
 *
 * @since 1.3.0
 */
final class BlockContent {

	/**
	 * URI schemes stripped from block attribute values.
	 *
	 * @since 1.3.0
	 * @var string[]
	 */
	const BAD_SCHEMES = array(
		'javascript:',
		'vbscript:',
		'livescript:',
		'mocha:',
		'data:text/html',
		'data:image/svg+xml',
		'data:application/',
	);

	/**
	 * Sanitize post content for storage.
	 *
	 * @since 1.3.0
	 *
	 * @param string $content Raw content from the tool caller.
	 * @return string Sanitized content.
	 */
	public static function sanitize( $content ) {
		$content = (string) $content;

		if ( '' === $content ) {
			return '';
		}

		/*
		 * Core parity: kses_init_filters() exempts users who can post
		 * unfiltered HTML, and the REST API follows it. A token is bound to a
		 * WordPress user, so honouring the capability here keeps a connected
		 * administrator's writes identical to what they would get from the
		 * block editor. Anyone without the capability is filtered below.
		 */
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $content;
		}

		// Classic content has no delimiters to protect; filter it as before.
		if ( ! has_blocks( $content ) ) {
			return wp_kses_post( $content );
		}

		return serialize_blocks( self::filter_blocks( parse_blocks( $content ) ) );
	}

	/**
	 * Insert a post whose content this class has already sanitized.
	 *
	 * Data given to wp_insert_post() is documented as slashed, and it unslashes
	 * before writing, so everything built from sanitized (unslashed) values has
	 * to be slashed back on the way in. Without it every backslash is eaten,
	 * including the unicode escapes serialize_block_attributes() writes for a
	 * literal double hyphen -- so one CSS custom property in a block attribute
	 * was enough to corrupt the block.
	 *
	 * @since 1.3.0
	 *
	 * @param array $postarr Post array for wp_insert_post().
	 * @return int|\WP_Error Post ID or error.
	 */
	public static function insert_post( array $postarr ) {
		$suspended = self::suspend_core_kses();

		try {
			return wp_insert_post( wp_slash( $postarr ), true );
		} finally {
			self::restore_core_kses( $suspended );
		}
	}

	/**
	 * Update a post whose content this class has already sanitized.
	 *
	 * @since 1.3.0
	 *
	 * @param array $postarr Post array for wp_update_post().
	 * @return int|\WP_Error Post ID or error.
	 */
	public static function update_post( array $postarr ) {
		$suspended = self::suspend_core_kses();

		try {
			return wp_update_post( wp_slash( $postarr ), true );
		} finally {
			self::restore_core_kses( $suspended );
		}
	}

	/**
	 * Take core's whole-post kses filter off the save path.
	 *
	 * Core hooks wp_filter_post_kses() to content_save_pre for anyone who
	 * cannot post unfiltered HTML. That filter is the thing this class exists
	 * to avoid, so leaving it in place would re-corrupt content sanitize() has
	 * already cleaned, and only for the users the careful path was written for.
	 * It goes straight back on once the save returns.
	 *
	 * @since 1.3.0
	 * @return bool Whether the filter was removed.
	 */
	private static function suspend_core_kses() {
		if ( ! has_filter( 'content_save_pre', 'wp_filter_post_kses' ) ) {
			return false;
		}

		remove_filter( 'content_save_pre', 'wp_filter_post_kses' );
		remove_filter( 'content_filtered_save_pre', 'wp_filter_post_kses' );

		return true;
	}

	/**
	 * Put core's kses filter back.
	 *
	 * @since 1.3.0
	 *
	 * @param bool $suspended Return value of suspend_core_kses().
	 * @return void
	 */
	private static function restore_core_kses( $suspended ) {
		if ( ! $suspended ) {
			return;
		}

		add_filter( 'content_save_pre', 'wp_filter_post_kses' );
		add_filter( 'content_filtered_save_pre', 'wp_filter_post_kses' );
	}

	/**
	 * Filter a parsed block tree in place.
	 *
	 * @since 1.3.0
	 *
	 * @param array[] $blocks Parsed blocks.
	 * @return array[] Filtered blocks.
	 */
	private static function filter_blocks( array $blocks ) {
		foreach ( $blocks as $index => $block ) {
			$name    = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$allowed = self::allowed_html( $name );

			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$block['attrs'] = self::filter_attributes( $block['attrs'] );
			}

			/*
			 * serialize_block() rebuilds output from innerContent alone, so
			 * that is the array that has to be clean. Each string chunk is a
			 * complete run of markup between inner blocks -- parse_blocks()
			 * never splits inside a tag -- so filtering chunk by chunk is
			 * safe even though a chunk on its own is unbalanced HTML.
			 */
			if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
				foreach ( $block['innerContent'] as $chunk_index => $chunk ) {
					if ( is_string( $chunk ) ) {
						$block['innerContent'][ $chunk_index ] = wp_kses( $chunk, $allowed );
					}
				}
			}

			// Kept in step with innerContent for anything that reads it back.
			if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
				$block['innerHTML'] = wp_kses( $block['innerHTML'], $allowed );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::filter_blocks( $block['innerBlocks'] );
			}

			$blocks[ $index ] = $block;
		}

		return $blocks;
	}

	/**
	 * Strip dangerous URI schemes out of block attribute values.
	 *
	 * Attributes are not HTML and must not be run through kses, but a value
	 * can still reach the page through a block's own render callback. Only
	 * values that actually open with a scheme from BAD_SCHEMES are touched,
	 * which leaves WordPress's own preset syntax (`var:preset|color|base`)
	 * and CSS values (`var(--wp--preset--color--base)`) byte-identical.
	 *
	 * @since 1.3.0
	 *
	 * @param mixed $value Attribute value, at any depth.
	 * @return mixed Filtered value.
	 */
	private static function filter_attributes( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::filter_attributes( $item );
			}

			return $value;
		}

		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		// Whitespace and control characters are how these get past a check.
		$probe = strtolower( preg_replace( '/[\s\x00-\x1f\x7f]+/', '', $value ) );

		foreach ( self::BAD_SCHEMES as $scheme ) {
			if ( 0 === strpos( $probe, $scheme ) ) {
				return '';
			}
		}

		return $value;
	}

	/**
	 * The HTML allowed inside a block's inner markup.
	 *
	 * Starts from the post allowlist and adds what block markup legitimately
	 * needs: inline SVG for icon and logo markup, and real form controls for
	 * blocks that save their own markup rather than rendering on the server.
	 *
	 * @since 1.3.0
	 *
	 * @param string $block_name Block name, empty for freeform content.
	 * @return array[] Allowed tags and attributes.
	 */
	private static function allowed_html( $block_name ) {
		static $cache = null;

		if ( null === $cache ) {
			$cache = array_merge( wp_kses_allowed_html( 'post' ), self::extra_html() );
		}

		/**
		 * Filters the HTML allowed inside block inner markup.
		 *
		 * Applies only to callers who cannot post unfiltered HTML. Adding a
		 * tag here exposes it to every such connection, so treat it the way
		 * you would treat wp_kses_allowed_html.
		 *
		 * @since 1.3.0
		 *
		 * @param array[] $allowed    Allowed tags and attributes.
		 * @param string  $block_name Block being filtered, empty for freeform.
		 */
		return (array) apply_filters( 'sokket_allowed_block_html', $cache, $block_name );
	}

	/**
	 * Tags added on top of the post allowlist.
	 *
	 * Event handler attributes are deliberately absent -- kses drops any
	 * attribute that is not listed, so `onclick` and friends cannot survive.
	 * `iframe` is deliberately absent too: embeds belong in core/embed, which
	 * stores a URL and renders the frame itself.
	 *
	 * @since 1.3.0
	 * @return array[]
	 */
	private static function extra_html() {
		$global = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'role'        => true,
			'aria-hidden' => true,
			'aria-label'  => true,
		);

		$shape = array_merge(
			$global,
			array(
				'fill'         => true,
				'fill-rule'    => true,
				'clip-rule'    => true,
				'stroke'       => true,
				'stroke-width' => true,
				'opacity'      => true,
				'transform'    => true,
			)
		);

		return array(
			// Inline SVG, for icon and logo markup.
			'svg'      => array_merge(
				$shape,
				array(
					'xmlns'               => true,
					'viewbox'             => true,
					'width'               => true,
					'height'              => true,
					'focusable'           => true,
					'preserveaspectratio' => true,
				)
			),
			'g'        => $shape,
			'defs'     => $global,
			'title'    => $global,
			'desc'     => $global,
			'path'     => array_merge( $shape, array( 'd' => true ) ),
			'circle'   => array_merge(
				$shape,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'ellipse'  => array_merge(
				$shape,
				array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				)
			),
			'rect'     => array_merge(
				$shape,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
					'ry'     => true,
				)
			),
			'line'     => array_merge(
				$shape,
				array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				)
			),
			'polygon'  => array_merge( $shape, array( 'points' => true ) ),
			'polyline' => array_merge( $shape, array( 'points' => true ) ),

			// Form controls, for blocks that save their own markup.
			'form'     => array_merge(
				$global,
				array(
					'action'     => true,
					'method'     => true,
					'novalidate' => true,
				)
			),
			'input'    => array_merge(
				$global,
				array(
					'type'         => true,
					'name'         => true,
					'value'        => true,
					'placeholder'  => true,
					'required'     => true,
					'checked'      => true,
					'disabled'     => true,
					'readonly'     => true,
					'min'          => true,
					'max'          => true,
					'step'         => true,
					'size'         => true,
					'maxlength'    => true,
					'pattern'      => true,
					'autocomplete' => true,
				)
			),
			'select'   => array_merge(
				$global,
				array(
					'name'     => true,
					'required' => true,
					'multiple' => true,
					'disabled' => true,
				)
			),
			'option'   => array_merge(
				$global,
				array(
					'value'    => true,
					'selected' => true,
					'disabled' => true,
				)
			),
			'optgroup' => array_merge(
				$global,
				array(
					'label'    => true,
					'disabled' => true,
				)
			),
		);
	}
}
