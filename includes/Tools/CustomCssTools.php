<?php
/**
 * Custom CSS tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the site's additional CSS.
 *
 * WordPress keeps additional CSS in two places, and which one an admin can see
 * depends on the theme:
 *
 *  - Block themes: the Site Editor's "Additional CSS", stored as `styles.css`
 *    in the global styles user layer.
 *  - Classic themes: the Customizer's "Additional CSS", stored in a
 *    `custom_css` post per theme.
 *
 * Both render on the front end of a block theme (core folds the Customizer CSS
 * into the global stylesheet just before the global styles CSS), but only one
 * of them is editable from that theme's own admin screens. Writing to the other
 * would work and then be invisible to the person who has to maintain it, so the
 * default target follows the theme. An explicit target is still accepted.
 *
 * This is the escape hatch for what theme.json cannot express. Prefer
 * update_global_styles for anything that maps to a theme.json setting.
 *
 * @since 1.5.0
 */
final class CustomCssTools {

	/**
	 * Largest stylesheet the tool will store, in bytes.
	 *
	 * @since 1.5.0
	 * @var int
	 */
	const MAX_BYTES = 262144;

	/**
	 * Accepted targets.
	 *
	 * @since 1.5.0
	 * @var string[]
	 */
	const TARGETS = array( 'auto', 'global_styles', 'customizer' );

	/**
	 * Tool definitions.
	 *
	 * @since 1.5.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_custom_css',
				'description'  => 'Read the site\'s additional CSS from both places WordPress keeps it: the Site Editor\'s Additional CSS (global styles, used by block themes) and the Customizer\'s Additional CSS (used by classic themes). Reports which one this theme edits by default.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'styles',
				'callback'     => array( __CLASS__, 'get_custom_css' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			),
			array(
				'name'         => 'update_custom_css',
				'description'  => 'Replace or append to the site\'s additional CSS. By default it writes where the active theme\'s own admin screen edits it — the Site Editor on block themes, the Customizer on classic themes. Use it for what theme.json cannot express; prefer update_global_styles for colours, typography and spacing. The CSS must not contain a closing style tag.',
				'capability'   => 'edit_css',
				'is_write'     => true,
				'group'        => 'styles',
				'callback'     => array( __CLASS__, 'update_custom_css' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'css'    => array(
							'type'        => 'string',
							'description' => 'The CSS. An empty string with mode "replace" clears it.',
						),
						'mode'   => array(
							'type'        => 'string',
							'description' => '"replace" (default) overwrites the stored CSS; "append" adds to the end of it.',
							'enum'        => array( 'replace', 'append' ),
						),
						'target' => array(
							'type'        => 'string',
							'description' => '"auto" (default) follows the theme; "global_styles" or "customizer" forces one store.',
							'enum'        => self::TARGETS,
						),
					),
					'required'   => array( 'css' ),
				),
			),
		);
	}

	/**
	 * Tool: get_custom_css.
	 *
	 * @since 1.5.0
	 * @return array
	 */
	public static function get_custom_css() {
		$customizer_post = wp_get_custom_css_post();
		$customizer_css  = $customizer_post ? (string) $customizer_post->post_content : '';
		$global_css      = self::global_styles_css();

		return array(
			'theme'          => get_stylesheet(),
			'is_block_theme' => wp_is_block_theme(),
			'default_target' => self::default_target(),
			'global_styles'  => array(
				'css'    => $global_css,
				'length' => strlen( $global_css ),
			),
			'customizer'     => array(
				'css'     => $customizer_css,
				'length'  => strlen( $customizer_css ),
				'post_id' => $customizer_post ? (int) $customizer_post->ID : null,
			),
		);
	}

	/**
	 * Tool: update_custom_css.
	 *
	 * @since 1.5.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_custom_css( array $args ) {
		if ( ! isset( $args['css'] ) || ! is_string( $args['css'] ) ) {
			return new \WP_Error( 'sokket_missing_css', __( 'The css argument is required and must be a string.', 'sokket-site-connector-for-mcp' ) );
		}

		$mode = isset( $args['mode'] ) ? sanitize_key( (string) $args['mode'] ) : 'replace';
		if ( ! in_array( $mode, array( 'replace', 'append' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_mode', __( 'Mode must be replace or append.', 'sokket-site-connector-for-mcp' ) );
		}

		$target = isset( $args['target'] ) ? sanitize_key( (string) $args['target'] ) : 'auto';
		if ( ! in_array( $target, self::TARGETS, true ) ) {
			return new \WP_Error( 'sokket_invalid_target', __( 'Target must be auto, global_styles, or customizer.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'auto' === $target ) {
			$target = self::default_target();
		}

		$incoming = str_replace( array( "\r\n", "\r" ), "\n", $args['css'] );
		$current  = 'global_styles' === $target ? self::global_styles_css() : wp_get_custom_css();

		if ( 'append' === $mode ) {
			if ( '' === trim( $incoming ) ) {
				return new \WP_Error( 'sokket_missing_css', __( 'There is nothing to append.', 'sokket-site-connector-for-mcp' ) );
			}

			$css = '' === trim( $current ) ? $incoming : rtrim( $current ) . "\n\n" . $incoming;
		} else {
			$css = $incoming;
		}

		if ( strlen( $css ) > self::MAX_BYTES ) {
			return new \WP_Error(
				'sokket_css_too_large',
				sprintf(
					/* translators: %d: maximum size in kilobytes. */
					__( 'The resulting CSS would be larger than %d KB.', 'sokket-site-connector-for-mcp' ),
					(int) ( self::MAX_BYTES / 1024 )
				)
			);
		}

		$valid = self::validate_css( $css );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		if ( 'global_styles' === $target ) {
			// null removes the key rather than storing an empty string.
			$saved = StyleTools::update_global_styles(
				array(
					'styles' => array( 'css' => '' === trim( $css ) ? null : $css ),
				)
			);

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			$stored = self::global_styles_css();
		} else {
			$saved = wp_update_custom_css_post( $css, array( 'stylesheet' => get_stylesheet() ) );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			$stored = wp_get_custom_css();
		}

		$result = array(
			'target'          => $target,
			'mode'            => $mode,
			'theme'           => get_stylesheet(),
			'length'          => strlen( $stored ),
			'previous_length' => strlen( $current ),
			'css'             => $stored,
		);

		if ( self::default_target() !== $target ) {
			$result['warning'] = 'customizer' === $target
				? __( 'Saved to the Customizer\'s Additional CSS. It renders, but this block theme\'s Site Editor will not show it.', 'sokket-site-connector-for-mcp' )
				: __( 'Saved to the global styles Additional CSS. This classic theme\'s Customizer will not show it.', 'sokket-site-connector-for-mcp' );
		}

		return $result;
	}

	/**
	 * Reject CSS that could close the STYLE element it is printed into.
	 *
	 * A port of the check core runs in WP_Customize_Custom_CSS_Setting::validate()
	 * and WP_REST_Global_Styles_Controller::validate_custom_css(): no `</style`
	 * followed by a tag-name terminator anywhere, and no trailing partial closing
	 * tag that a later stylesheet could complete once the two are concatenated.
	 * Ported rather than called because both originals are protected methods
	 * that need a Customizer manager or a controller instance.
	 *
	 * @since 1.5.0
	 *
	 * @param mixed $css CSS to check.
	 * @return true|\WP_Error
	 */
	public static function validate_css( $css ) {
		if ( ! is_string( $css ) ) {
			return new \WP_Error( 'sokket_invalid_css', __( 'CSS must be a string.', 'sokket-site-connector-for-mcp' ) );
		}

		$length = strlen( $css );

		for ( $at = strcspn( $css, '<' ); $at < $length; $at += strcspn( $css, '<', ++$at ) ) {
			$remaining = $length - $at;

			if ( 0 !== substr_compare( $css, '</style', $at, min( 7, $remaining ), true ) ) {
				continue;
			}

			if ( $remaining < 8 ) {
				return new \WP_Error(
					'sokket_invalid_css',
					sprintf(
						/* translators: %s: the offending end of the CSS. */
						__( 'The CSS must not end in "%s".', 'sokket-site-connector-for-mcp' ),
						substr( $css, $at )
					)
				);
			}

			if ( 1 === strspn( $css, " \t\f\r\n/>", $at + 7, 1 ) ) {
				return new \WP_Error(
					'sokket_invalid_css',
					sprintf(
						/* translators: %s: the offending fragment of the CSS. */
						__( 'The CSS must not contain "%s".', 'sokket-site-connector-for-mcp' ),
						substr( $css, $at, 8 )
					)
				);
			}
		}

		return true;
	}

	/**
	 * Where additional CSS goes for the active theme by default.
	 *
	 * @since 1.5.0
	 * @return string global_styles or customizer.
	 */
	private static function default_target() {
		return wp_is_block_theme() ? 'global_styles' : 'customizer';
	}

	/**
	 * Additional CSS stored in the global styles user layer.
	 *
	 * @since 1.5.0
	 * @return string
	 */
	private static function global_styles_css() {
		$config = StyleTools::user_config();

		return isset( $config['styles']['css'] ) && is_string( $config['styles']['css'] ) ? $config['styles']['css'] : '';
	}
}
