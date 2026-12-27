<?php
/**
 * Access token storage.
 *
 * @package SOKKET
 */

namespace SOKKET\Auth;

use SOKKET\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, validates, and revokes bearer tokens.
 *
 * Only a SHA-256 hash of each token is stored. The plaintext token is
 * returned exactly once, at creation time. SHA-256 (rather than a salted
 * password hash) is used because the token is a 256-bit random secret,
 * which cannot be brute-forced from its hash, and a deterministic hash is
 * required for indexed lookup.
 *
 * @since 1.0.0
 */
class TokenManager {

	const TOKEN_PREFIX = 'sokket_';
	const CACHE_GROUP  = 'sokket';

	/**
	 * Create a new token.
	 *
	 * @since 1.0.0
	 *
	 * @param string $label         Human-readable label.
	 * @param int    $wp_user_id    Bound WordPress user id.
	 * @param array  $allowed_tools Tool names this token may call.
	 * @param bool   $read_only     Whether write tools are blocked for this token.
	 * @param array  $approval      Optional. Allowed tools that need approval for every call.
	 * @return array|\WP_Error Array with id, token (plaintext, shown once), prefix; or WP_Error.
	 */
	public function create( $label, $wp_user_id, array $allowed_tools, $read_only, array $approval = array() ) {
		global $wpdb;

		$wp_user_id = absint( $wp_user_id );
		if ( ! get_userdata( $wp_user_id ) ) {
			return new \WP_Error( 'sokket_invalid_user', __( 'The selected user does not exist.', 'sokket-site-connector-for-mcp' ) );
		}

		$raw_token = self::TOKEN_PREFIX . bin2hex( random_bytes( 32 ) );
		$prefix    = substr( $raw_token, 0, 15 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom token table; no core API exists.
		$result = $wpdb->insert(
			Installer::tokens_table(),
			array(
				'label'          => sanitize_text_field( $label ),
				'token_hash'     => hash( 'sha256', $raw_token ),
				'token_prefix'   => $prefix,
				'wp_user_id'     => $wp_user_id,
				'allowed_tools'  => self::encode_tools( $allowed_tools ),
				'approval_tools' => self::encode_tools( $approval ),
				'read_only'      => $read_only ? 1 : 0,
				'is_active'      => 1,
				'created_at'     => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( false === $result ) {
			return new \WP_Error( 'sokket_token_create_failed', __( 'Failed to create the token.', 'sokket-site-connector-for-mcp' ) );
		}

		return array(
			'id'     => (int) $wpdb->insert_id,
			'token'  => $raw_token,
			'prefix' => $prefix,
		);
	}

	/**
	 * Validate a plaintext token and return its row.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw_token Plaintext bearer token.
	 * @return array|false Token row on success, false otherwise.
	 */
	public function validate( $raw_token ) {
		global $wpdb;

		if ( ! is_string( $raw_token ) || 0 !== strpos( $raw_token, self::TOKEN_PREFIX ) ) {
			return false;
		}

		$hash      = hash( 'sha256', $raw_token );
		$cache_key = 'token_' . $hash;
		$row       = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false === $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; result cached below.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', Installer::tokens_table(), $hash ), ARRAY_A );

			if ( null === $row ) {
				return false;
			}

			wp_cache_set( $cache_key, $row, self::CACHE_GROUP, MINUTE_IN_SECONDS );
		}

		// Timing-safe confirmation of the stored hash.
		if ( ! is_array( $row ) || empty( $row['token_hash'] ) || ! hash_equals( $row['token_hash'], $hash ) ) {
			return false;
		}

		if ( empty( $row['is_active'] ) ) {
			return false;
		}

		return $row;
	}

	/**
	 * Record when a token was last used (throttled to every 5 minutes).
	 *
	 * @since 1.0.0
	 *
	 * @param int $token_id Token id.
	 * @return void
	 */
	public function touch( $token_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; throttled write.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_used_at = UTC_TIMESTAMP() WHERE id = %d AND (last_used_at IS NULL OR last_used_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE))',
				Installer::tokens_table(),
				absint( $token_id )
			)
		);
	}

	/**
	 * Get all tokens, newest first.
	 *
	 * @since 1.0.0
	 * @return array[]
	 */
	public function get_all() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; admin listing, small table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, label, token_prefix, wp_user_id, allowed_tools, approval_tools, read_only, is_active, last_used_at, created_at FROM %i ORDER BY id DESC LIMIT 200', Installer::tokens_table() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get one token row by id.
	 *
	 * @since 1.0.0
	 *
	 * @param int $token_id Token id.
	 * @return array|null
	 */
	public function get( $token_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; admin lookup.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Installer::tokens_table(), absint( $token_id ) ), ARRAY_A );
	}

	/**
	 * Update a token's permissions.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $token_id      Token id.
	 * @param array $allowed_tools Tool names this token may call.
	 * @param bool  $read_only     Whether write tools are blocked.
	 * @param array $approval      Optional. Allowed tools that need approval for every call.
	 * @return bool
	 */
	public function update_permissions( $token_id, array $allowed_tools, $read_only, array $approval = array() ) {
		global $wpdb;

		$this->flush_cache( $token_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; cache invalidated above.
		$updated = $wpdb->update(
			Installer::tokens_table(),
			array(
				'allowed_tools'  => self::encode_tools( $allowed_tools ),
				'approval_tools' => self::encode_tools( $approval ),
				'read_only'      => $read_only ? 1 : 0,
			),
			array( 'id' => absint( $token_id ) ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Revoke (deactivate) a token.
	 *
	 * @since 1.0.0
	 *
	 * @param int $token_id Token id.
	 * @return bool
	 */
	public function revoke( $token_id ) {
		global $wpdb;

		$this->flush_cache( $token_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; cache invalidated above.
		$updated = $wpdb->update(
			Installer::tokens_table(),
			array( 'is_active' => 0 ),
			array( 'id' => absint( $token_id ) ),
			array( '%d' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Delete a token row permanently.
	 *
	 * @since 1.0.0
	 *
	 * @param int $token_id Token id.
	 * @return bool
	 */
	public function delete( $token_id ) {
		global $wpdb;

		$this->flush_cache( $token_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; cache invalidated above.
		return false !== $wpdb->delete( Installer::tokens_table(), array( 'id' => absint( $token_id ) ), array( '%d' ) );
	}

	/**
	 * Count active tokens.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function count_active() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom token table; admin status display.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_active = 1', Installer::tokens_table() ) );
	}

	/**
	 * Decode a token row's allowed tools list.
	 *
	 * @since 1.0.0
	 *
	 * @param array $row Token row.
	 * @return array
	 */
	public static function allowed_tools( array $row ) {
		$tools = isset( $row['allowed_tools'] ) ? json_decode( (string) $row['allowed_tools'], true ) : array();

		return is_array( $tools ) ? $tools : array();
	}

	/**
	 * Decode the tools of a token row that need approval.
	 *
	 * @since 1.9.0
	 *
	 * @param array $row Token row.
	 * @return array
	 */
	public static function approval_tools( array $row ) {
		$tools = isset( $row['approval_tools'] ) ? json_decode( (string) $row['approval_tools'], true ) : array();

		return is_array( $tools ) ? $tools : array();
	}

	/**
	 * Encode a list of tool names.
	 *
	 * @param array $tools Tool names.
	 * @return string
	 */
	private static function encode_tools( array $tools ) {
		return (string) wp_json_encode( array_values( array_map( 'sanitize_key', $tools ) ) );
	}

	/**
	 * Drop the object-cache entry for a token.
	 *
	 * @since 1.0.0
	 *
	 * @param int $token_id Token id.
	 * @return void
	 */
	private function flush_cache( $token_id ) {
		$row = $this->get( $token_id );

		if ( $row && ! empty( $row['token_hash'] ) ) {
			wp_cache_delete( 'token_' . $row['token_hash'], self::CACHE_GROUP );
		}
	}
}
