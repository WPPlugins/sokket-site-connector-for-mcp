<?php
/**
 * Tool permission checks.
 *
 * @package SOKKET
 */

namespace SOKKET\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a request context may call a given tool.
 *
 * Three independent gates must all pass:
 *  1. The token's tool allowlist (the `*` wildcard is scoped, see wildcard_covers()),
 *     or the write tools an OAuth client may use (see ToolModes).
 *  2. The token's read-only ceiling (write tools blocked on read-only tokens,
 *     deletion included).
 *  3. A real current_user_can() check against the tool's mapped capability.
 *
 * @since 1.0.0
 */
class PermissionGuard {

	/**
	 * Whether the context is allowed to call a tool.
	 *
	 * @since 1.0.0
	 *
	 * @param array $context Request context from the Authenticator.
	 * @param array $tool    Tool definition.
	 * @return true|\WP_Error True when allowed, WP_Error describing the denial otherwise.
	 */
	public function can_call( array $context, array $tool ) {
		if ( ! $this->tool_allowed( $context, $tool ) ) {
			return new \WP_Error(
				'sokket_tool_not_allowed',
				__( 'This token is not permitted to call this tool.', 'sokket-site-connector-for-mcp' )
			);
		}

		if ( ! current_user_can( $tool['capability'] ) ) {
			return new \WP_Error(
				'sokket_insufficient_capability',
				__( 'The connected user lacks the capability required by this tool.', 'sokket-site-connector-for-mcp' )
			);
		}

		return true;
	}

	/**
	 * Allowlist and read-only ceiling check (no capability check).
	 *
	 * Also used to filter tools/list so clients only see callable tools.
	 *
	 * @since 1.0.0
	 *
	 * @param array $context Request context.
	 * @param array $tool    Tool definition.
	 * @return bool
	 */
	public function tool_allowed( array $context, array $tool ) {
		$allowed = isset( $context['allowed_tools'] ) && is_array( $context['allowed_tools'] ) ? $context['allowed_tools'] : array();

		if ( ! in_array( $tool['name'], $allowed, true ) && ! ( in_array( '*', $allowed, true ) && self::wildcard_covers( $tool ) ) ) {
			return false;
		}

		if ( ! empty( $context['read_only'] ) && ! empty( $tool['is_write'] ) ) {
			return false;
		}

		if ( ToolModes::OFF === ToolModes::of( $context, $tool ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether the `*` wildcard reaches a tool.
	 *
	 * Application Passwords and full OAuth grants hold `*`. It covers this
	 * plugin's own tools and those of integrations the admin switched on, but
	 * never add-on tools (they need a token with the tool ticked by name), and
	 * personal-data tools only when Settings allows it.
	 *
	 * @since 1.6.0
	 *
	 * @param array $tool Tool definition.
	 * @return bool
	 */
	public static function wildcard_covers( array $tool ) {
		$origin = isset( $tool['origin'] ) ? $tool['origin'] : 'addon';

		if ( 'core' !== $origin && 'integration' !== $origin ) {
			return false;
		}

		return empty( $tool['sensitive'] ) || \SOKKET\Settings::sensitive_wildcard();
	}
}
