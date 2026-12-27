<?php
/**
 * Tool registry.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

use SOKKET\Integrations\Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the core tool definitions and the sokket_register_tools extension seam.
 *
 * A tool definition is an array with these keys:
 *
 *  - name         (string)   Unique key, lowercase letters, digits, underscores.
 *  - description  (string)   Shown to the AI client.
 *  - input_schema (array)    JSON Schema for the arguments object. Optional.
 *  - capability   (string)   WordPress capability checked via current_user_can().
 *  - is_write     (bool)     True when the tool changes site data.
 *  - is_destructive (bool)   True when the tool removes content. Optional;
 *                            defaults to false. Implies is_write, sends the MCP
 *                            destructiveHint annotation, and shows a "delete"
 *                            badge in the token allowlist.
 *  - group        (string)   Admin grouping key. Optional; defaults to "other".
 *  - sensitive    (bool)     True when the tool returns personal data (orders,
 *                            customers). Optional; defaults to false. Never
 *                            pre-checked in the allowlist and not reached through
 *                            a full-access grant unless Settings allows it.
 *  - callback     (callable) function( array $args ): array|\WP_Error.
 *
 *  - validate     (callable) function( array $args ): true|\WP_Error. Optional.
 *                            Checks the arguments without changing anything,
 *                            before a call is stored for approval.
 *
 * Every definition also gets an `origin`, set here and never taken from the
 * definition itself: `core` for this plugin's own tools, `integration` for
 * tools of an enabled integration, and `addon` for tools added through the
 * sokket_register_tools filter. The `*` wildcard held by Application Passwords
 * and full OAuth grants matches core and integration tools only, so an add-on
 * never becomes remotely callable without an admin ticking its tools.
 *
 * @since 1.0.0
 * @since 1.6.0 Added `sensitive` and `origin`.
 * @since 1.9.0 Added `validate`.
 */
class Registry {

	/**
	 * Group key used for tools that do not declare one.
	 */
	const DEFAULT_GROUP = 'other';

	/**
	 * Validated tool definitions, keyed by name.
	 *
	 * @var array[]|null
	 */
	private $tools = null;

	/**
	 * Get all registered tools.
	 *
	 * @since 1.0.0
	 * @return array[] Tool definitions keyed by name.
	 */
	public function get_tools() {
		if ( null !== $this->tools ) {
			return $this->tools;
		}

		$core = array_merge(
			CoreTools::definitions(),
			MediaTools::definitions(),
			ContentImages::definitions(),
			TaxonomyTools::definitions(),
			CommentTools::definitions(),
			SettingsTools::definitions(),
			StyleTools::definitions(),
			DiscoveryTools::definitions(),
			NavigationTools::definitions(),
			TemplateTools::definitions(),
			PatternTools::definitions(),
			CustomCssTools::definitions(),
			HistoryTools::definitions(),
			ApprovalTools::definitions()
		);

		$integration = Manager::definitions();
		$origins     = array_merge(
			array_fill_keys( wp_list_pluck( $integration, 'name' ), 'integration' ),
			array_fill_keys( wp_list_pluck( $core, 'name' ), 'core' )
		);

		$definitions = array_merge( $core, $integration );

		/**
		 * Filters the registered MCP tools.
		 *
		 * Add-on plugins can register additional tools here. See the Registry
		 * class docblock for the definition shape. Invalid definitions are
		 * silently discarded.
		 *
		 * @since 1.0.0
		 *
		 * @param array[] $definitions Tool definition arrays.
		 */
		$definitions = apply_filters( 'sokket_register_tools', $definitions );

		$this->tools = array();

		if ( is_array( $definitions ) ) {
			foreach ( $definitions as $definition ) {
				if ( ! $this->is_valid( $definition ) || isset( $this->tools[ $definition['name'] ] ) ) {
					continue;
				}

				$definition['group'] = isset( $definition['group'] ) && is_string( $definition['group'] ) && '' !== $definition['group']
					? sanitize_key( $definition['group'] )
					: self::DEFAULT_GROUP;

				$definition['origin']    = isset( $origins[ $definition['name'] ] ) ? $origins[ $definition['name'] ] : 'addon';
				$definition['sensitive'] = ! empty( $definition['sensitive'] );

				// Implies write, so read-only always blocks deletion.
				$definition['is_destructive'] = ! empty( $definition['is_destructive'] );

				if ( $definition['is_destructive'] ) {
					$definition['is_write'] = true;
				}

				$this->tools[ $definition['name'] ] = $definition;
			}
		}

		return $this->tools;
	}

	/**
	 * Forget the built tool list, e.g. after integration settings change.
	 *
	 * @since 1.6.0
	 * @return void
	 */
	public function reset() {
		$this->tools = null;
	}

	/**
	 * Get one tool by name.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Tool name.
	 * @return array|null
	 */
	public function get_tool( $name ) {
		$tools = $this->get_tools();

		return isset( $tools[ $name ] ) ? $tools[ $name ] : null;
	}

	/**
	 * Get all tools bucketed by group, in label order.
	 *
	 * Groups with no registered tools are omitted. Tools whose group has no
	 * label — an add-on group not added through sokket_tool_group_labels —
	 * fall into the trailing "Other" bucket.
	 *
	 * @since 1.1.0
	 * @return array[] Group key => array( label, tools ).
	 */
	public function get_grouped() {
		$labels  = self::group_labels();
		$grouped = array();

		foreach ( $this->get_tools() as $tool ) {
			$group = isset( $labels[ $tool['group'] ] ) ? $tool['group'] : self::DEFAULT_GROUP;

			if ( ! isset( $grouped[ $group ] ) ) {
				$grouped[ $group ] = array(
					'label' => $labels[ $group ],
					'tools' => array(),
				);
			}

			$grouped[ $group ]['tools'][] = $tool;
		}

		// Preserve the declared label order rather than first-seen order.
		return array_intersect_key( array_merge( array_fill_keys( array_keys( $labels ), null ), $grouped ), $grouped );
	}

	/**
	 * Human-readable labels for the tool groups, in display order.
	 *
	 * @since 1.1.0
	 * @since 1.5.0 Filterable through sokket_tool_group_labels.
	 * @return array<string,string>
	 */
	public static function group_labels() {
		$core = array(
			'site'       => __( 'Site & diagnostics', 'sokket-site-connector-for-mcp' ),
			'content'    => __( 'Content', 'sokket-site-connector-for-mcp' ),
			'media'      => __( 'Media', 'sokket-site-connector-for-mcp' ),
			'templates'  => __( 'Templates & parts', 'sokket-site-connector-for-mcp' ),
			'patterns'   => __( 'Patterns', 'sokket-site-connector-for-mcp' ),
			'styles'     => __( 'Global styles & CSS', 'sokket-site-connector-for-mcp' ),
			'blocks'     => __( 'Blocks & validation', 'sokket-site-connector-for-mcp' ),
			'navigation' => __( 'Navigation menus', 'sokket-site-connector-for-mcp' ),
			'taxonomy'   => __( 'Taxonomies & terms', 'sokket-site-connector-for-mcp' ),
			'comments'   => __( 'Comments', 'sokket-site-connector-for-mcp' ),
			'seo'        => __( 'SEO', 'sokket-site-connector-for-mcp' ),
			'history'    => __( 'Change history', 'sokket-site-connector-for-mcp' ),
		);

		// Integration groups sit between the built-in ones and add-on groups.
		$core += Manager::group_labels();

		/**
		 * Filters the tool group labels shown in the token allowlist.
		 *
		 * Add-ons registering tools with their own `group` key add a label
		 * here so their tools get a heading of their own instead of landing
		 * in "Other". Order is display order. Built-in groups can be
		 * relabelled but not removed, and "Other" is always last.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string,string> $labels Group key => label.
		 */
		$filtered = apply_filters( 'sokket_tool_group_labels', $core );

		$labels = array();

		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $key => $label ) {
				$key = sanitize_key( (string) $key );

				if ( '' !== $key && self::DEFAULT_GROUP !== $key && is_string( $label ) && '' !== $label ) {
					$labels[ $key ] = $label;
				}
			}
		}

		// A filter that drops a built-in group must not orphan its tools.
		$labels += $core;

		$labels[ self::DEFAULT_GROUP ] = __( 'Other', 'sokket-site-connector-for-mcp' );

		return $labels;
	}

	/**
	 * Validate a tool definition.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $definition Candidate definition.
	 * @return bool
	 */
	private function is_valid( $definition ) {
		return is_array( $definition )
			&& ! empty( $definition['name'] )
			&& is_string( $definition['name'] )
			&& 1 === preg_match( '/^[a-z0-9_]{1,64}$/', $definition['name'] )
			&& ! empty( $definition['description'] )
			&& is_string( $definition['description'] )
			&& ! empty( $definition['capability'] )
			&& is_string( $definition['capability'] )
			&& isset( $definition['is_write'] )
			&& is_bool( $definition['is_write'] )
			&& isset( $definition['callback'] )
			&& is_callable( $definition['callback'] )
			&& ( ! isset( $definition['input_schema'] ) || is_array( $definition['input_schema'] ) );
	}
}
