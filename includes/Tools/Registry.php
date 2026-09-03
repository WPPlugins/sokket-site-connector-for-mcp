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
 *  - callback     (callable) function( array $args ): array|\WP_Error.
 *
 * @since 1.0.0
 */
class Registry {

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

		$definitions = CoreTools::definitions();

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
				if ( $this->is_valid( $definition ) && ! isset( $this->tools[ $definition['name'] ] ) ) {
					$this->tools[ $definition['name'] ] = $definition;
				}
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
