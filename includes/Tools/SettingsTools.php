<?php
/**
 * Site settings read and write tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes fixed allowlists of WordPress options.
 *
 * The option keys are hard-coded here. A caller can never name an option, so
 * no amount of argument crafting reaches an arbitrary row of the options table
 * — which is what keeps these tools out of Pro territory.
 *
 * The two allowlists are deliberately different sizes. Reading a setting tells
 * an agent about the site; writing one changes how the site behaves for every
 * visitor, and a handful of options can take a site off the internet or hand it
 * to a stranger. Those are named in WRITE_DENIED and subtracted after the
 * filter runs, so they stay closed even on a site that widens the allowlist.
 *
 * @since 1.1.0
 */
final class SettingsTools {

	/**
	 * Options that can never be written, whatever the allowlist filter says.
	 *
	 * The read allowlist can afford to be generous; the write one cannot. Each
	 * of these is excluded for a specific reason rather than out of caution,
	 * and the exclusion is enforced after the filter runs so a site cannot
	 * accidentally open one up:
	 *
	 *  - siteurl, home            A wrong value locks every user, including the
	 *                             administrator, out of the site entirely, and
	 *                             the fix is editing the database by hand.
	 *  - admin_email              Owns password recovery. Changing it is the
	 *                             first step of taking the site over.
	 *  - users_can_register       Together these turn an open registration form
	 *  - default_role             into an administrator factory.
	 *  - permalink_structure      Silently 404s every URL the site has ever
	 *                             published, and every inbound link to them.
	 *
	 * @since 1.4.0
	 * @var string[]
	 */
	const WRITE_DENIED = array(
		'siteurl',
		'home',
		'admin_email',
		'users_can_register',
		'default_role',
		'permalink_structure',
	);

	/**
	 * Options whose change affects URL routing.
	 *
	 * @since 1.4.0
	 * @var string[]
	 */
	const STRUCTURAL = array( 'show_on_front', 'page_on_front', 'page_for_posts' );

	/**
	 * Tool definitions.
	 *
	 * @since 1.1.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'update_site_settings',
				'description'  => 'Change a small, fixed set of WordPress settings: the site title and tagline, what the front page shows, how many posts a page lists, and the date, time and timezone formats. Use it to point the front page at a page you have built. Settings that could lock you out of the site or break every existing URL cannot be written at all.',
				'capability'   => 'manage_options',
				'is_write'     => true,
				'group'        => 'site',
				'callback'     => array( __CLASS__, 'update_site_settings' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'blogname'        => array(
							'type'        => 'string',
							'description' => 'Site title.',
						),
						'blogdescription' => array(
							'type'        => 'string',
							'description' => 'Tagline.',
						),
						'show_on_front'   => array(
							'type'        => 'string',
							'description' => 'What the front page shows: "posts" for the latest posts, or "page" for a static page. Set page_on_front as well when using "page".',
							'enum'        => array( 'posts', 'page' ),
						),
						'page_on_front'   => array(
							'type'        => 'integer',
							'description' => 'Id of the published page to use as the front page. Only takes effect when show_on_front is "page".',
						),
						'page_for_posts'  => array(
							'type'        => 'integer',
							'description' => 'Id of the published page that lists posts. Must not be the same page as page_on_front. Pass 0 to clear it.',
						),
						'posts_per_page'  => array(
							'type'        => 'integer',
							'description' => 'How many posts a listing shows (1-1000).',
							'minimum'     => 1,
							'maximum'     => 1000,
						),
						'date_format'     => array(
							'type'        => 'string',
							'description' => 'PHP date format string, for example "F j, Y".',
						),
						'time_format'     => array(
							'type'        => 'string',
							'description' => 'PHP time format string, for example "g:i a".',
						),
						'start_of_week'   => array(
							'type'        => 'integer',
							'description' => 'First day of the week, 0 for Sunday through 6 for Saturday.',
							'minimum'     => 0,
							'maximum'     => 6,
						),
						'timezone_string' => array(
							'type'        => 'string',
							'description' => 'Timezone identifier such as "Europe/London" or "Asia/Dhaka". UTC offsets like "UTC+6" are not accepted; use the identifier for the place.',
						),
					),
				),
			),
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

	/**
	 * The options this tool may write.
	 *
	 * Deliberately much narrower than the read allowlist: reading a setting
	 * tells an agent about the site, writing one changes how the site behaves
	 * for everybody.
	 *
	 * @since 1.4.0
	 * @since 1.7.0 Public, so that the change history covers the same options.
	 * @return string[]
	 */
	public static function write_allowlist() {
		$allowlist = array(
			'blogname',
			'blogdescription',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'posts_per_page',
			'date_format',
			'time_format',
			'start_of_week',
			'timezone_string',
		);

		/**
		 * Filters the WordPress options the update_site_settings tool may write.
		 *
		 * Adding an option here lets any connection allowed to call the tool
		 * change it. The WRITE_DENIED list is subtracted afterwards and cannot
		 * be re-opened through this filter.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $allowlist Option names.
		 */
		$allowlist = (array) apply_filters( 'sokket_settings_write_allowlist', $allowlist );

		return array_values( array_diff( $allowlist, self::WRITE_DENIED ) );
	}

	/**
	 * Tool: update_site_settings.
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function update_site_settings( array $args ) {
		$allowlist = self::write_allowlist();
		$requested = array_intersect_key( $args, array_flip( $allowlist ) );

		$rejected = array_values( array_diff( array_keys( $args ), $allowlist ) );

		if ( ! $requested ) {
			return new \WP_Error(
				'sokket_nothing_to_update',
				sprintf(
					/* translators: %s: comma separated list of writable option names. */
					__( 'Provide at least one writable setting. These can be written: %s.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', $allowlist )
				)
			);
		}

		// Validate everything before writing anything, so a bad value in the middle of a batch cannot leave the settings half applied.
		$clean = array();

		foreach ( $requested as $option => $value ) {
			$result = self::validate_option( $option, $value );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$clean[ $option ] = $result;
		}

		$check = self::validate_front_page( $clean );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$updated    = array();
		$unchanged  = array();
		$structural = false;

		foreach ( $clean as $option => $value ) {
			$before = get_option( $option );

			// Loose comparison: options come back from the database as strings.
			if ( (string) $before === (string) $value ) {
				$unchanged[] = $option;
				continue;
			}

			update_option( $option, $value );

			$updated[ $option ] = array(
				'from' => $before,
				'to'   => get_option( $option ),
			);

			if ( in_array( $option, self::STRUCTURAL, true ) ) {
				$structural = true;
			}
		}

		/*
		 * Core flushes the rewrite rules when page_on_front changes, but it
		 * does so from update_home_siteurl(), hooked in
		 * wp-admin/includes/admin-filters.php -- a file a REST request never
		 * loads. Without this the option changes and the routing does not.
		 */
		if ( $structural ) {
			flush_rewrite_rules( false );
		}

		$response = array(
			'updated'               => $updated,
			'unchanged'             => $unchanged,
			'flushed_rewrite_rules' => $structural,
		);

		if ( $rejected ) {
			$response['ignored'] = $rejected;
		}

		$warning = self::front_page_warning( $clean );

		if ( $warning ) {
			$response['warning'] = $warning;
		}

		return $response;
	}

	/**
	 * Validate and normalize one option value.
	 *
	 * @since 1.4.0
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Raw value.
	 * @return mixed|\WP_Error
	 */
	private static function validate_option( $option, $value ) {
		switch ( $option ) {
			case 'blogname':
			case 'blogdescription':
				return sanitize_text_field( (string) $value );

			case 'show_on_front':
				$value = sanitize_key( (string) $value );

				if ( ! in_array( $value, array( 'posts', 'page' ), true ) ) {
					return new \WP_Error( 'sokket_invalid_show_on_front', __( 'show_on_front must be "posts" or "page".', 'sokket-site-connector-for-mcp' ) );
				}

				return $value;

			case 'page_on_front':
			case 'page_for_posts':
				return self::validate_page_option( $option, $value );

			case 'posts_per_page':
				$value = (int) $value;

				if ( $value < 1 || $value > 1000 ) {
					return new \WP_Error( 'sokket_invalid_posts_per_page', __( 'posts_per_page must be between 1 and 1000.', 'sokket-site-connector-for-mcp' ) );
				}

				return $value;

			case 'date_format':
			case 'time_format':
				$value = sanitize_text_field( (string) $value );

				if ( '' === trim( $value ) ) {
					return new \WP_Error(
						'sokket_invalid_format',
						sprintf(
							/* translators: %s: the option name. */
							__( '%s cannot be empty.', 'sokket-site-connector-for-mcp' ),
							$option
						)
					);
				}

				return $value;

			case 'start_of_week':
				$value = (int) $value;

				if ( $value < 0 || $value > 6 ) {
					return new \WP_Error( 'sokket_invalid_start_of_week', __( 'start_of_week must be 0 (Sunday) through 6 (Saturday).', 'sokket-site-connector-for-mcp' ) );
				}

				return $value;

			case 'timezone_string':
				$value = trim( (string) $value );

				if ( '' === $value ) {
					return new \WP_Error( 'sokket_invalid_timezone', __( 'timezone_string cannot be empty.', 'sokket-site-connector-for-mcp' ) );
				}

				/*
				 * The admin accepts "UTC+6" here and quietly converts it into
				 * gmt_offset while blanking timezone_string. Rather than write
				 * a second option the caller did not name, this asks for the
				 * identifier, which is what a site wants anyway: it carries
				 * daylight saving, and a fixed offset does not.
				 */
				if ( preg_match( '/^UTC[+-]?/i', $value ) ) {
					return new \WP_Error(
						'sokket_invalid_timezone',
						__( 'Use a timezone identifier such as "Europe/London", not a UTC offset. An identifier follows daylight saving; an offset does not.', 'sokket-site-connector-for-mcp' )
					);
				}

				if ( ! in_array( $value, timezone_identifiers_list( \DateTimeZone::ALL_WITH_BC ), true ) ) {
					return new \WP_Error(
						'sokket_invalid_timezone',
						sprintf(
							/* translators: %s: the value given. */
							__( '"%s" is not a timezone identifier PHP knows about.', 'sokket-site-connector-for-mcp' ),
							$value
						)
					);
				}

				return $value;
		}

		// Reached only for an option added through the allowlist filter.
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Validate a page id destined for page_on_front or page_for_posts.
	 *
	 * @since 1.4.0
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Raw value.
	 * @return int|\WP_Error
	 */
	private static function validate_page_option( $option, $value ) {
		$page_id = absint( $value );

		// Zero is how WordPress records "no page chosen".
		if ( 0 === $page_id ) {
			return 0;
		}

		$page = get_post( $page_id );

		if ( ! $page || 'page' !== $page->post_type ) {
			return new \WP_Error(
				'sokket_page_not_found',
				sprintf(
					/* translators: 1: option name, 2: page id. */
					__( '%1$s must be the id of a page, and %2$d is not one.', 'sokket-site-connector-for-mcp' ),
					$option,
					$page_id
				)
			);
		}

		/*
		 * A draft front page renders as nothing for visitors while looking
		 * correct in the admin, so this is refused rather than warned about.
		 */
		if ( 'publish' !== $page->post_status ) {
			return new \WP_Error(
				'sokket_page_not_published',
				sprintf(
					/* translators: 1: option name, 2: page id, 3: current status. */
					__( '%1$s points at page %2$d, which is %3$s rather than published. Visitors would see nothing.', 'sokket-site-connector-for-mcp' ),
					$option,
					$page_id,
					$page->post_status
				)
			);
		}

		return $page_id;
	}

	/**
	 * Refuse a front page and posts page that are the same page.
	 *
	 * @since 1.4.0
	 *
	 * @param array $clean Validated values for this call.
	 * @return true|\WP_Error
	 */
	private static function validate_front_page( array $clean ) {
		$front = array_key_exists( 'page_on_front', $clean ) ? (int) $clean['page_on_front'] : (int) get_option( 'page_on_front' );
		$posts = array_key_exists( 'page_for_posts', $clean ) ? (int) $clean['page_for_posts'] : (int) get_option( 'page_for_posts' );

		if ( $front && $front === $posts ) {
			return new \WP_Error(
				'sokket_same_page',
				__( 'The front page and the posts page cannot be the same page. WordPress would show the posts listing for both.', 'sokket-site-connector-for-mcp' )
			);
		}

		return true;
	}

	/**
	 * Note a front page setting that will not take effect on its own.
	 *
	 * @since 1.4.0
	 *
	 * @param array $clean Validated values for this call.
	 * @return string Warning text, empty when there is nothing to say.
	 */
	private static function front_page_warning( array $clean ) {
		$show = array_key_exists( 'show_on_front', $clean ) ? $clean['show_on_front'] : get_option( 'show_on_front' );

		if ( ! empty( $clean['page_on_front'] ) && 'page' !== $show ) {
			return __( 'page_on_front was set, but show_on_front is "posts", so the front page still lists posts. Set show_on_front to "page" for it to take effect.', 'sokket-site-connector-for-mcp' );
		}

		if ( 'page' === $show ) {
			$front = array_key_exists( 'page_on_front', $clean ) ? (int) $clean['page_on_front'] : (int) get_option( 'page_on_front' );

			if ( ! $front ) {
				return __( 'show_on_front is "page" but no page_on_front is set, so WordPress falls back to listing posts.', 'sokket-site-connector-for-mcp' );
			}
		}

		return '';
	}
}
