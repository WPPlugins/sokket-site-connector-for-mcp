<?php
/**
 * Storage of calls that wait for approval.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

use SOKKET\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each waiting call with its arguments.
 *
 * This is the only place arguments are stored, because the reviewer has to see
 * them. The row is deleted as soon as somebody decides, or when it expires.
 * What stays for the agent to read is the outcome, without the arguments.
 *
 * @since 1.9.0
 */
final class PendingStore {

	/**
	 * Largest arguments kept, in bytes.
	 */
	const MAX_BYTES = 8388608;

	/**
	 * How long a call waits, in seconds.
	 *
	 * @since 1.9.0
	 * @return int
	 */
	public static function lifetime() {
		/**
		 * Filters how many hours a call waits for approval before it expires.
		 *
		 * @since 1.9.0
		 *
		 * @param int $hours Hours. Default 72.
		 */
		return max( 1, (int) apply_filters( 'sokket_approval_expiry_hours', 72 ) ) * HOUR_IN_SECONDS;
	}

	/**
	 * Store a call. The same call by the same connection is stored once.
	 *
	 * @since 1.9.0
	 *
	 * @param string $connection Connection key.
	 * @param int    $user_id    User the call runs as.
	 * @param string $tool       Tool name.
	 * @param array  $args       Arguments.
	 * @return array|\WP_Error The stored call; `is_new` tells whether it was added now.
	 */
	public function add( $connection, $user_id, $tool, array $args ) {
		global $wpdb;

		// Not wp_json_encode(): it repairs invalid text, and the reviewer has to approve exactly what will run.
		$json = json_encode( $args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_BYTES ) {
			return new \WP_Error( 'sokket_pending_too_large', __( 'This call is too large to wait for approval.', 'sokket-site-connector-for-mcp' ) );
		}

		$hash = hash( 'sha256', $connection . '|' . $user_id . '|' . $tool . '|' . $json );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must be current.
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE call_hash = %s AND expires_at > %s', Installer::pending_table(), $hash, gmdate( 'Y-m-d H:i:s' ) ) );

		if ( $known ) {
			return array( 'is_new' => false ) + $this->get( $known );
		}

		/**
		 * Filters how many calls one connection may have waiting for approval.
		 *
		 * @since 1.9.0
		 *
		 * @param int $max Calls. Default 50.
		 */
		$max = max( 1, (int) apply_filters( 'sokket_max_pending_actions', 50 ) );

		if ( $this->count( $connection ) >= $max ) {
			return new \WP_Error( 'sokket_too_many_pending', __( 'Too many calls of this connection already wait for approval. Ask the site administrator to review them first.', 'sokket-site-connector-for-mcp' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; no core API exists.
		$done = $wpdb->insert(
			Installer::pending_table(),
			array(
				'connection' => $connection,
				'user_id'    => absint( $user_id ),
				'tool_name'  => sanitize_key( $tool ),
				'arguments'  => $json,
				'call_hash'  => $hash,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::lifetime() ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		$row = $done ? $this->get( (int) $wpdb->insert_id ) : null;

		if ( ! $row ) {
			return new \WP_Error( 'sokket_pending_failed', __( 'The call could not be stored for approval.', 'sokket-site-connector-for-mcp' ) );
		}

		// Older databases can hand out the id of a deleted row again after a restart.
		delete_transient( self::outcome_key( $row['id'] ) );

		return array( 'is_new' => true ) + $row;
	}

	/**
	 * Get a waiting call.
	 *
	 * @since 1.9.0
	 *
	 * @param int $id Id.
	 * @return array|null Null when it was decided or has expired.
	 */
	public function get( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must be current.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND expires_at > %s', Installer::pending_table(), absint( $id ), gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A );

		return $row ? self::prepare( $row ) : null;
	}

	/**
	 * Waiting calls, oldest first.
	 *
	 * @since 1.9.0
	 *
	 * @param int $limit  Rows.
	 * @param int $offset Offset.
	 * @return array[] Without the arguments, which can be large.
	 */
	public function all( $limit = 50, $offset = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must be current.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, connection, user_id, tool_name, created_at, expires_at FROM %i WHERE expires_at > %s ORDER BY id LIMIT %d OFFSET %d', Installer::pending_table(), gmdate( 'Y-m-d H:i:s' ), absint( $limit ), absint( $offset ) ), ARRAY_A );

		return array_map( array( __CLASS__, 'prepare' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Count waiting calls.
	 *
	 * @since 1.9.0
	 *
	 * @param string $connection Optional. Only calls of this connection.
	 * @return int
	 */
	public function count( $connection = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must be current.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE expires_at > %s AND ( %s = %s OR connection = %s )', Installer::pending_table(), gmdate( 'Y-m-d H:i:s' ), $connection, '', $connection ) );
	}

	/**
	 * Delete a call. Only one of two reviewers who decide at once gets true.
	 *
	 * @since 1.9.0
	 *
	 * @param int $id Id.
	 * @return bool Whether this request deleted it.
	 */
	public function remove( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return 1 === $wpdb->delete( Installer::pending_table(), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Delete expired calls.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function prune() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; scheduled cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %s', Installer::pending_table(), gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Remember how a call ended, for the agent that asks.
	 *
	 * @since 1.9.0
	 *
	 * @param int   $id      Id.
	 * @param array $outcome Outcome, never the arguments.
	 * @return void
	 */
	public function save_outcome( $id, array $outcome ) {
		set_transient( self::outcome_key( $id ), $outcome, self::lifetime() );
	}

	/**
	 * How a call ended.
	 *
	 * @since 1.9.0
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function outcome( $id ) {
		$outcome = get_transient( self::outcome_key( $id ) );

		return is_array( $outcome ) ? $outcome : null;
	}

	/**
	 * Transient that holds an outcome.
	 *
	 * @param int $id Id.
	 * @return string
	 */
	private static function outcome_key( $id ) {
		return 'sokket_outcome_' . absint( $id );
	}

	/**
	 * Decode a row.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function prepare( array $row ) {
		$args = isset( $row['arguments'] ) ? json_decode( $row['arguments'], true ) : null;

		return array(
			'id'         => (int) $row['id'],
			'connection' => $row['connection'],
			'user_id'    => (int) $row['user_id'],
			'tool'       => $row['tool_name'],
			'arguments'  => is_array( $args ) ? $args : array(),
			'created_at' => $row['created_at'],
			'expires_at' => $row['expires_at'],
		);
	}
}
