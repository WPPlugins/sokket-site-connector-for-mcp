<?php
/**
 * Tool registry.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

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
 *  - callback     (callable) function( array $args ): array|\WP_Error.
 *
 * @since 1.0.0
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

		$definitions = array_merge(
			CoreTools::definitions(),
			MediaTools::definitions(),
			TaxonomyTools::definitions(),
			CommentTools::definitions(),
			SeoTools::definitions(),
			SettingsTools::definitions(),
			StyleTools::definitions(),
			DiscoveryTools::definitions(),
			NavigationTools::definitions(),
			TemplateTools::definitions()
		);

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
	 * known label — anything added through sokket_register_tools — fall into
	 * the trailing "Other" bucket.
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
	 * Human-readable labels for the built-in tool groups.
	 *
	 * @since 1.1.0
	 * @return array<string,string>
	 */
	public static function group_labels() {
		return array(
			'site'              => __( 'Site & diagnostics', 'sokket-site-connector-for-mcp' ),
			'content'           => __( 'Content', 'sokket-site-connector-for-mcp' ),
			'media'             => __( 'Media', 'sokket-site-connector-for-mcp' ),
			'templates'         => __( 'Templates & parts', 'sokket-site-connector-for-mcp' ),
			'styles'            => __( 'Global styles', 'sokket-site-connector-for-mcp' ),
			'blocks'            => __( 'Blocks & validation', 'sokket-site-connector-for-mcp' ),
			'navigation'        => __( 'Navigation menus', 'sokket-site-connector-for-mcp' ),
			'taxonomy'          => __( 'Taxonomies & terms', 'sokket-site-connector-for-mcp' ),
			'comments'          => __( 'Comments', 'sokket-site-connector-for-mcp' ),
			'seo'               => __( 'SEO', 'sokket-site-connector-for-mcp' ),
			self::DEFAULT_GROUP => __( 'Other', 'sokket-site-connector-for-mcp' ),
		);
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
