<?php
/**
 * Approval mode of write tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a connection may run a write tool right away, only after a
 * person approved the call, or not at all.
 *
 * A bearer token lists the tools that need approval next to its allowlist. An
 * OAuth client holds one mode per write tool. Connections made before 1.9.0
 * have neither, and keep working as they did.
 *
 * @since 1.9.0
 */
final class ToolModes {

	const OFF      = 'off';
	const ON       = 'on';
	const APPROVAL = 'approval';

	/**
	 * Mode of a tool for a connection.
	 *
	 * @since 1.9.0
	 *
	 * @param array $context Request context from the Authenticator.
	 * @param array $tool    Tool definition.
	 * @return string One of the constants.
	 */
	public static function of( array $context, array $tool ) {
		if ( empty( $tool['is_write'] ) ) {
			return self::ON;
		}

		if ( isset( $context['tool_modes'] ) && is_array( $context['tool_modes'] ) ) {
			return isset( $context['tool_modes'][ $tool['name'] ] ) ? $context['tool_modes'][ $tool['name'] ] : self::default_for( $tool );
		}

		$approval = isset( $context['approval_tools'] ) ? (array) $context['approval_tools'] : array();

		return in_array( $tool['name'], $approval, true ) ? self::APPROVAL : self::ON;
	}

	/**
	 * Mode of a write tool nobody chose a mode for.
	 *
	 * @since 1.9.0
	 *
	 * @param array $tool Tool definition.
	 * @return string
	 */
	public static function default_for( array $tool ) {
		return ! empty( $tool['is_write'] ) && ( ! empty( $tool['is_destructive'] ) || ! empty( $tool['sensitive'] ) ) ? self::APPROVAL : self::ON;
	}

	/**
	 * Decode the modes stored with an OAuth client.
	 *
	 * @since 1.9.0
	 *
	 * @param array $client Client row.
	 * @return array|null Tool name => mode, null for a client registered before 1.9.0.
	 */
	public static function of_client( array $client ) {
		$modes = isset( $client['tool_modes'] ) ? json_decode( (string) $client['tool_modes'], true ) : null;

		return is_array( $modes ) ? self::sanitize( $modes ) : null;
	}

	/**
	 * Keep valid modes only.
	 *
	 * @since 1.9.0
	 *
	 * @param array $modes Tool name => mode.
	 * @return array
	 */
	public static function sanitize( array $modes ) {
		$clean = array();

		foreach ( $modes as $name => $mode ) {
			if ( in_array( $mode, array( self::OFF, self::ON, self::APPROVAL ), true ) ) {
				$clean[ sanitize_key( (string) $name ) ] = $mode;
			}
		}

		return $clean;
	}
}
