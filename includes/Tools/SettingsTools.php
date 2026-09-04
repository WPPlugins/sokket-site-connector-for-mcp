<?php
/**
 * Site settings read tool.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a fixed allowlist of WordPress options.
 *
 * The option keys are hard-coded here. A caller can never name an option to
 * read, so no amount of argument crafting reaches an arbitrary row of the
 * options table — which is what keeps this tool out of Pro territory.
 *
 * @since 1.1.0
 */
final class SettingsTools {

	/**
	 * Tool definitions.
	 *
	 * @since 1.1.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_site_settings',
				'description'  => 'Read the site\'s general, writing, reading, discussion, and permalink settings. Returns a fixed set of WordPress options; arbitrary options cannot be read.',
				'capability'   => 'manage_options',
				'is_write'     => false,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'get_site_settings' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'group' => array(
							'type'        => 'string',
							'description' => 'Return only one group: general, writing, reading, discussion, or permalinks. Default: all groups.',
							'enum'        => array( 'general', 'writing', 'reading', 'discussion', 'permalinks' ),
						),
					),
				),
			),
		);
	}

	/**
	 * The readable options, grouped the way the WordPress admin groups them.
	 *
	 * @since 1.1.0
	 * @return array<string,string[]> Group name => option names.
	 */
	private static function allowlist() {
		$allowlist = array(
			'general'    => array(
				'blogname',
				'blogdescription',
				'siteurl',
				'home',
				'admin_email',
				'users_can_register',
				'default_role',
				'timezone_string',
				'gmt_offset',
				'date_format',
				'time_format',
				'start_of_week',
				'WPLANG',
			),
			'writing'    => array(
				'default_category',
				'default_post_format',
				'use_smilies',
			),
			'reading'    => array(
				'show_on_front',
				'page_on_front',
				'page_for_posts',
				'posts_per_page',
				'posts_per_rss',
				'rss_use_excerpt',
				'blog_public',
			),
			'discussion' => array(
				'default_comment_status',
				'default_ping_status',
				'comments_notify',
				'moderation_notify',
				'comment_moderation',
				'comment_registration',
				'close_comments_for_old_posts',
				'close_comments_days_old',
				'thread_comments',
				'thread_comments_depth',
				'page_comments',
				'comments_per_page',
				'comment_previously_approved',
				'show_avatars',
			),
			'permalinks' => array(
				'permalink_structure',
				'category_base',
				'tag_base',
			),
		);

		/**
		 * Filters the WordPress options the get_site_settings tool may read.
		 *
		 * Keys are group names, values are arrays of option names. Adding an
		 * option here exposes it to any connection allowed to call the tool.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string[]> $allowlist Group name => option names.
		 */
		return (array) apply_filters( 'sokket_settings_read_allowlist', $allowlist );
	}

	/**
	 * Tool: get_site_settings.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_site_settings( array $args ) {
		$allowlist = self::allowlist();

		if ( isset( $args['group'] ) && '' !== $args['group'] ) {
			$group = sanitize_key( (string) $args['group'] );

			if ( ! isset( $allowlist[ $group ] ) ) {
				return new \WP_Error(
					'sokket_invalid_settings_group',
					sprintf(
						/* translators: %s: comma separated list of valid setting group names. */
						__( 'Group must be one of: %s.', 'sokket-site-connector-for-mcp' ),
						implode( ', ', array_keys( $allowlist ) )
					)
				);
			}

			$allowlist = array( $group => $allowlist[ $group ] );
		}

		$settings = array();

		foreach ( $allowlist as $group => $options ) {
			$values = array();

			foreach ( (array) $options as $option ) {
				if ( ! is_string( $option ) || '' === $option ) {
					continue;
				}

				$values[ $option ] = get_option( $option );
			}

			$settings[ sanitize_key( $group ) ] = $values;
		}

		return array( 'settings' => $settings );
	}
}
