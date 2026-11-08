<?php
/**
 * Global styles and theme.json tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the resolved theme.json and writes the user layer of global styles.
 *
 * A block theme's design vocabulary -- its palette, spacing scale, font sizes
 * and families -- lives in theme.json, and block markup refers to it by preset
 * slug (`var:preset|color|accent-1`). Without a way to read that vocabulary an
 * agent has to guess slugs, and a guessed slug produces markup that saves
 * cleanly and then renders as nothing. get_theme_json exists so the slugs can
 * be looked up rather than invented, and it returns each preset's reference
 * forms alongside its value.
 *
 * Writes go to the user layer only -- the `wp_global_styles` post for the
 * active theme, which is what the Site Editor writes when someone changes a
 * colour in Styles. The theme's own theme.json file is never touched, so every
 * change here is reversible with reset_global_styles and uninstalling the
 * plugin leaves the theme exactly as it shipped.
 *
 * @since 1.3.0
 */
final class StyleTools {

	/**
	 * Preset groups: response key => array( settings path, CSS variable segment ).
	 *
	 * @since 1.3.0
	 * @var array<string,array>
	 */
	const PRESETS = array(
		'color'      => array( array( 'color', 'palette' ), 'color', 'defaultPalette' ),
		'gradient'   => array( array( 'color', 'gradients' ), 'gradient', 'defaultGradients' ),
		'spacing'    => array( array( 'spacing', 'spacingSizes' ), 'spacing', 'defaultSpacingSizes' ),
		'fontSize'   => array( array( 'typography', 'fontSizes' ), 'font-size', 'defaultFontSizes' ),
		'fontFamily' => array( array( 'typography', 'fontFamilies' ), 'font-family', null ),
	);

	/**
	 * Keys the caller may never set directly in the user layer.
	 *
	 * @since 1.3.0
	 * @var string[]
	 */
	const RESERVED = array( 'isGlobalStylesUserThemeJSON', 'version' );

	/**
	 * Tool definitions.
	 *
	 * @since 1.3.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_theme_json',
				'description'  => 'Read the active theme\'s resolved theme.json: the colour palette, gradients, spacing scale, font sizes and font families, the layout widths, and which blocks and elements the theme styles. Call this before writing block markup or global styles so you use the theme\'s real preset slugs instead of guessing them. Each preset comes back with the exact strings to reference it from a block attribute and from CSS.',
				'capability'   => 'edit_theme_options',
				'is_write'     => false,
				'group'        => 'styles',
				'callback'     => array( __CLASS__, 'get_theme_json' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'origin'  => array(
							'type'        => 'string',
							'description' => 'Which layer to read: "merged" (default, what the site actually uses), "default" for WordPress core only, "theme" for core plus the theme file, or "user" for only the customizations stored in the database.',
							'enum'        => array( 'merged', 'default', 'theme', 'user' ),
						),
						'section' => array(
							'type'        => 'string',
							'description' => 'Limit the response to one section: presets, settings, styles, or user. Default: all of them.',
							'enum'        => array( 'presets', 'settings', 'styles', 'user', 'all' ),
						),
					),
				),
			),
			array(
				'name'         => 'update_global_styles',
				'description'  => 'Change the site\'s global styles: colours, typography, spacing and per-block styling. Writes the user layer only, the same place the Site Editor saves to, leaving the theme files untouched. By default the given settings and styles are merged into what is already there, so you can change one value without resending the whole document; pass null as a value to remove a key.',
				'capability'   => 'edit_theme_options',
				'is_write'     => true,
				'group'        => 'styles',
				'callback'     => array( __CLASS__, 'update_global_styles' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => array(
							'type'        => 'object',
							'description' => 'theme.json "settings" fragment, for example {"color":{"palette":[{"slug":"brand","name":"Brand","color":"#ff0055"}]}}. A preset list replaces the existing list for that preset.',
						),
						'styles'   => array(
							'type'        => 'object',
							'description' => 'theme.json "styles" fragment, for example {"color":{"background":"var:preset|color|base"},"blocks":{"core/button":{"color":{"background":"var:preset|color|brand"}}}}.',
						),
						'merge'    => array(
							'type'        => 'boolean',
							'description' => 'Merge into the existing user layer. Default true. Set false to replace the user layer outright with what you pass.',
						),
					),
				),
			),
			array(
				'name'           => 'reset_global_styles',
				'description'    => 'Discard the site\'s global style customizations so the theme\'s own theme.json takes over again. This is the undo for update_global_styles. Optionally reset only the settings half or only the styles half.',
				'capability'     => 'edit_theme_options',
				'is_write'       => true,
				'is_destructive' => true,
				'group'          => 'styles',
				'callback'       => array( __CLASS__, 'reset_global_styles' ),
				'input_schema'   => array(
					'type'       => 'object',
					'properties' => array(
						'section' => array(
							'type'        => 'string',
							'description' => 'Reset only "settings" or only "styles". Default "all".',
							'enum'        => array( 'settings', 'styles', 'all' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: get_theme_json.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_theme_json( array $args ) {
		$origin = isset( $args['origin'] ) ? sanitize_key( (string) $args['origin'] ) : 'merged';

		if ( ! in_array( $origin, array( 'merged', 'default', 'theme', 'user' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_origin', __( 'Origin must be merged, default, theme, or user.', 'sokket-site-connector-for-mcp' ) );
		}

		$section = isset( $args['section'] ) ? sanitize_key( (string) $args['section'] ) : 'all';

		if ( ! in_array( $section, array( 'presets', 'settings', 'styles', 'user', 'all' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_section', __( 'Section must be presets, settings, styles, user, or all.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( 'user' === $origin ) {
			$data = \WP_Theme_JSON_Resolver::get_user_data()->get_raw_data();
		} else {
			// get_merged_data() merges up to and including the origin named.
			$layer = ( 'merged' === $origin ) ? 'custom' : $origin;
			$data  = \WP_Theme_JSON_Resolver::get_merged_data( $layer )->get_raw_data();
		}

		$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		$styles   = isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array();

		$result = array(
			'theme'   => get_stylesheet(),
			'origin'  => $origin,
			'version' => isset( $data['version'] ) ? (int) $data['version'] : \WP_Theme_JSON::LATEST_SCHEMA,
		);

		if ( in_array( $section, array( 'presets', 'all' ), true ) ) {
			$result['presets'] = self::presets( $settings );
		}

		if ( in_array( $section, array( 'settings', 'all' ), true ) ) {
			$result['settings'] = self::settings_summary( $settings );
		}

		if ( in_array( $section, array( 'styles', 'all' ), true ) ) {
			$result['styles'] = self::styles_summary( $styles );
		}

		if ( in_array( $section, array( 'user', 'all' ), true ) ) {
			$result['user_layer'] = self::user_config();
		}

		return $result;
	}

	/**
	 * Tool: update_global_styles.
	 *
	 * Core's wp_filter_global_styles_post() runs remove_insecure_properties()
	 * on the way into the database for any user who cannot post unfiltered
	 * HTML, exactly as it does for the Site Editor. It is deliberately not
	 * duplicated here: doing so would make a token bound to an administrator
	 * more restricted than that same administrator using the Site Editor, and
	 * the plugin's permission model is that a token acts as its user.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_global_styles( array $args ) {
		$has_settings = isset( $args['settings'] );
		$has_styles   = isset( $args['styles'] );

		if ( ! $has_settings && ! $has_styles ) {
			return new \WP_Error( 'sokket_nothing_to_update', __( 'Provide a settings fragment, a styles fragment, or both.', 'sokket-site-connector-for-mcp' ) );
		}

		foreach ( array( 'settings', 'styles' ) as $key ) {
			if ( isset( $args[ $key ] ) && ! is_array( $args[ $key ] ) ) {
				return new \WP_Error(
					'sokket_invalid_fragment',
					sprintf(
						/* translators: %s: the argument name, settings or styles. */
						__( 'The %s argument must be an object.', 'sokket-site-connector-for-mcp' ),
						$key
					)
				);
			}
		}

		if ( $has_styles ) {
			$css_valid = self::validate_fragment_css( $args['styles'] );

			if ( is_wp_error( $css_valid ) ) {
				return $css_valid;
			}
		}

		$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

		if ( ! $post_id ) {
			return new \WP_Error( 'sokket_no_global_styles_post', __( 'This theme has no global styles record and one could not be created.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'sokket_global_styles_forbidden', __( 'You are not allowed to edit this site\'s global styles.', 'sokket-site-connector-for-mcp' ) );
		}

		$merge   = ! isset( $args['merge'] ) || (bool) $args['merge'];
		$current = $merge ? self::user_config() : array();

		foreach ( array( 'settings', 'styles' ) as $key ) {
			if ( ! isset( $args[ $key ] ) ) {
				continue;
			}

			$fragment = self::strip_reserved( (array) $args[ $key ] );
			$existing = isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array();

			$current[ $key ] = $merge ? self::merge_deep( $existing, $fragment ) : $fragment;
		}

		// Drop halves that merged down to nothing rather than storing empties.
		foreach ( array( 'settings', 'styles' ) as $key ) {
			if ( isset( $current[ $key ] ) && array() === $current[ $key ] ) {
				unset( $current[ $key ] );
			}
		}

		$saved = self::write_user_config( $current, $post_id );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'post_id'    => (int) $post_id,
			'theme'      => get_stylesheet(),
			'merged'     => $merge,
			'user_layer' => self::user_config(),
			'presets'    => self::presets( (array) wp_get_global_settings() ),
		);
	}

	/**
	 * Tool: reset_global_styles.
	 *
	 * @since 1.3.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function reset_global_styles( array $args ) {
		$section = isset( $args['section'] ) ? sanitize_key( (string) $args['section'] ) : 'all';

		if ( ! in_array( $section, array( 'settings', 'styles', 'all' ), true ) ) {
			return new \WP_Error( 'sokket_invalid_section', __( 'Section must be settings, styles, or all.', 'sokket-site-connector-for-mcp' ) );
		}

		$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

		if ( ! $post_id ) {
			return new \WP_Error( 'sokket_no_global_styles_post', __( 'This theme has no global styles record.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'sokket_global_styles_forbidden', __( 'You are not allowed to edit this site\'s global styles.', 'sokket-site-connector-for-mcp' ) );
		}

		$before = self::user_config();
		$config = array();

		if ( 'all' !== $section ) {
			$keep = ( 'settings' === $section ) ? 'styles' : 'settings';

			if ( isset( $before[ $keep ] ) ) {
				$config[ $keep ] = $before[ $keep ];
			}
		}

		$saved = self::write_user_config( $config, $post_id );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'post_id'     => (int) $post_id,
			'theme'       => get_stylesheet(),
			'reset'       => $section,
			'had_changes' => ! empty( $before ),
			'user_layer'  => self::user_config(),
		);
	}

	/**
	 * Read the user layer config, without the wrapper keys.
	 *
	 * @since 1.3.0
	 * @since 1.5.0 Public, so CustomCssTools can read the stored Additional CSS.
	 * @return array
	 */
	public static function user_config() {
		$post_id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();

		if ( ! $post_id ) {
			return array();
		}

		$decoded = json_decode( get_post_field( 'post_content', $post_id, 'raw' ), true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return array();
		}

		unset( $decoded['isGlobalStylesUserThemeJSON'], $decoded['version'] );

		return $decoded;
	}

	/**
	 * Check every `css` string in a styles fragment.
	 *
	 * Core's global styles REST endpoint refuses a `styles.css` that could close
	 * the STYLE element it is printed into. This applies the same check, and to
	 * per-block and per-element `css` too, since those land in the same
	 * stylesheet. A null value is a removal and always passes.
	 *
	 * @since 1.5.0
	 *
	 * @param array $styles Styles fragment from the caller.
	 * @return true|\WP_Error
	 */
	private static function validate_fragment_css( array $styles ) {
		foreach ( $styles as $key => $value ) {
			if ( 'css' === $key && null !== $value ) {
				$valid = CustomCssTools::validate_css( $value );

				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
			} elseif ( is_array( $value ) ) {
				$valid = self::validate_fragment_css( $value );

				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
			}
		}

		return true;
	}

	/**
	 * Write the user layer config and clear the caches that would hide it.
	 *
	 * @since 1.3.0
	 *
	 * @param array $config  Config without the wrapper keys.
	 * @param int   $post_id Global styles post ID.
	 * @return true|\WP_Error
	 */
	private static function write_user_config( array $config, $post_id ) {
		$config['isGlobalStylesUserThemeJSON'] = true;
		$config['version']                     = \WP_Theme_JSON::LATEST_SCHEMA;

		/*
		 * The <, > and & escaping is what lets this JSON survive the kses
		 * filter that still runs at priority 10 on content_save_pre, and it is
		 * what core writes too. wp_slash() is needed because wp_update_post()
		 * unslashes, the same trap BlockContent::insert_post() documents.
		 */
		$encoded = wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );

		if ( false === $encoded ) {
			return new \WP_Error( 'sokket_encode_failed', __( 'That configuration could not be encoded as JSON.', 'sokket-site-connector-for-mcp' ) );
		}

		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $encoded,
				)
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/*
		 * Without this the write lands in the database but every later read,
		 * and the generated stylesheet, keep serving the old merged data -- so
		 * the change looks like it silently did nothing.
		 *
		 * clean_cached_data() alone is not enough: it resets the resolver's
		 * statics but leaves the `theme_json` object cache group holding the
		 * merged settings and the compiled stylesheet. wp_clean_theme_json_cache()
		 * clears both, and is what core calls after its own global styles writes.
		 */
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		} else {
			\WP_Theme_JSON_Resolver::clean_cached_data();
		}

		return true;
	}

	/**
	 * Flatten every preset group, resolving origin precedence.
	 *
	 * WordPress keys presets by origin (default, theme, custom) and a theme can
	 * switch the default set off. The agent wants the effective list, so this
	 * applies the same precedence the editor does and reports where each preset
	 * came from.
	 *
	 * @since 1.3.0
	 *
	 * @param array $settings Settings array from a theme.json layer.
	 * @return array
	 */
	private static function presets( array $settings ) {
		$out = array();

		foreach ( self::PRESETS as $key => $spec ) {
			list( $path, $css_segment, $default_flag ) = $spec;

			$node = $settings;
			foreach ( $path as $step ) {
				$node = isset( $node[ $step ] ) && is_array( $node[ $step ] ) ? $node[ $step ] : array();
			}

			if ( ! $node ) {
				continue;
			}

			$defaults_on = true;
			if ( $default_flag ) {
				$group       = isset( $settings[ $path[0] ] ) && is_array( $settings[ $path[0] ] ) ? $settings[ $path[0] ] : array();
				$defaults_on = ! isset( $group[ $default_flag ] ) || false !== $group[ $default_flag ];
			}

			// A flat list means the layer was read on its own, not merged.
			$origins = isset( $node[0] ) ? array( 'theme' => $node ) : $node;
			$flat    = array();

			foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
				if ( ! isset( $origins[ $origin ] ) || ! is_array( $origins[ $origin ] ) ) {
					continue;
				}

				if ( 'default' === $origin && ! $defaults_on ) {
					continue;
				}

				foreach ( $origins[ $origin ] as $preset ) {
					if ( ! is_array( $preset ) || empty( $preset['slug'] ) ) {
						continue;
					}

					$slug          = (string) $preset['slug'];
					$flat[ $slug ] = self::describe_preset( $preset, $slug, $key, $css_segment, $origin );
				}
			}

			if ( $flat ) {
				$out[ $key ] = array_values( $flat );
			}
		}

		return $out;
	}

	/**
	 * Describe one preset with the strings needed to reference it.
	 *
	 * @since 1.3.0
	 *
	 * @param array  $preset      Raw preset.
	 * @param string $slug        Preset slug.
	 * @param string $group       Preset group key.
	 * @param string $css_segment CSS custom property segment.
	 * @param string $origin      Origin the preset came from.
	 * @return array
	 */
	private static function describe_preset( array $preset, $slug, $group, $css_segment, $origin ) {
		$value = '';
		foreach ( array( 'color', 'gradient', 'size', 'fontFamily' ) as $candidate ) {
			if ( isset( $preset[ $candidate ] ) ) {
				$value = $preset[ $candidate ];
				break;
			}
		}

		$data = array(
			'slug'   => $slug,
			'name'   => isset( $preset['name'] ) ? (string) $preset['name'] : $slug,
			'value'  => $value,
			'origin' => 'custom' === $origin ? 'user' : $origin,
			// What a block attribute holds, and what CSS resolves it to.
			'preset' => 'var:preset|' . $css_segment . '|' . $slug,
			'css'    => 'var(--wp--preset--' . $css_segment . '--' . $slug . ')',
		);

		if ( 'color' === $group ) {
			$data['classes'] = array(
				'text'       => 'has-' . $slug . '-color',
				'background' => 'has-' . $slug . '-background-color',
			);
		}

		return $data;
	}

	/**
	 * The settings an agent needs beyond the preset lists.
	 *
	 * @since 1.3.0
	 *
	 * @param array $settings Settings array.
	 * @return array
	 */
	private static function settings_summary( array $settings ) {
		$layout = isset( $settings['layout'] ) && is_array( $settings['layout'] ) ? $settings['layout'] : array();

		return array(
			'layout'                        => array(
				'contentSize' => isset( $layout['contentSize'] ) ? $layout['contentSize'] : null,
				'wideSize'    => isset( $layout['wideSize'] ) ? $layout['wideSize'] : null,
			),
			'appearanceTools'               => ! empty( $settings['appearanceTools'] ),
			'useRootPaddingAwareAlignments' => ! empty( $settings['useRootPaddingAwareAlignments'] ),
			// Whether arbitrary values are allowed beside the presets.
			'allows_custom'                 => array(
				'color'    => ! isset( $settings['color']['custom'] ) || false !== $settings['color']['custom'],
				'gradient' => ! isset( $settings['color']['customGradient'] ) || false !== $settings['color']['customGradient'],
				'fontSize' => ! isset( $settings['typography']['customFontSize'] ) || false !== $settings['typography']['customFontSize'],
				'spacing'  => ! isset( $settings['spacing']['customSpacingSize'] ) || false !== $settings['spacing']['customSpacingSize'],
			),
			'styled_block_settings'         => isset( $settings['blocks'] ) && is_array( $settings['blocks'] )
				? array_keys( $settings['blocks'] )
				: array(),
		);
	}

	/**
	 * Which parts of the styles tree carry something, without dumping it all.
	 *
	 * @since 1.3.0
	 *
	 * @param array $styles Styles array.
	 * @return array
	 */
	private static function styles_summary( array $styles ) {
		return array(
			'top_level' => array_values( array_diff( array_keys( $styles ), array( 'blocks', 'elements' ) ) ),
			'elements'  => isset( $styles['elements'] ) && is_array( $styles['elements'] ) ? array_keys( $styles['elements'] ) : array(),
			'blocks'    => isset( $styles['blocks'] ) && is_array( $styles['blocks'] ) ? array_keys( $styles['blocks'] ) : array(),
			'has_css'   => isset( $styles['css'] ) && '' !== $styles['css'],
		);
	}

	/**
	 * Merge an incoming fragment into existing config.
	 *
	 * Maps merge key by key so a caller can change one value without resending
	 * the document. Lists -- preset arrays especially -- replace wholesale,
	 * because merging them index by index would silently splice two palettes
	 * together. A null value removes the key.
	 *
	 * @since 1.3.0
	 *
	 * @param array $base     Existing config.
	 * @param array $incoming Fragment to apply.
	 * @return array
	 */
	private static function merge_deep( array $base, array $incoming ) {
		foreach ( $incoming as $key => $value ) {
			if ( null === $value ) {
				unset( $base[ $key ] );
				continue;
			}

			if ( is_array( $value ) && self::is_map( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && self::is_map( $base[ $key ] ) ) {
				$base[ $key ] = self::merge_deep( $base[ $key ], $value );
				continue;
			}

			$base[ $key ] = $value;
		}

		return $base;
	}

	/**
	 * Whether an array is a map rather than a list.
	 *
	 * @since 1.3.0
	 *
	 * @param array $value Array to test.
	 * @return bool
	 */
	private static function is_map( array $value ) {
		if ( array() === $value ) {
			return true;
		}

		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Remove keys the caller is not allowed to set.
	 *
	 * @since 1.3.0
	 *
	 * @param array $fragment Incoming fragment.
	 * @return array
	 */
	private static function strip_reserved( array $fragment ) {
		foreach ( self::RESERVED as $key ) {
			unset( $fragment[ $key ] );
		}

		return $fragment;
	}
}
