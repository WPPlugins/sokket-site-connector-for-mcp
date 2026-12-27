<?php
/**
 * Tool-call audit log.
 *
 * @package SOKKET
 */

namespace SOKKET\Audit;

use SOKKET\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Records tool calls in a capped custom table.
 *
 * Tool arguments are deliberately not stored: they may contain post content
 * or other sensitive data that does not belong in a log.
 *
 * @since 1.0.0
 */
class AuditLog {

	/**
	 * Record one tool call.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $context   Request context from the Authenticator.
	 * @param string $tool_name Tool name.
	 * @param string $outcome   One of success, denied, error, pending, rejected.
	 * @param int    $object_id Optional. Post, attachment, term, or comment id
	 *                          the call acted on, so an upload or a moderation
	 *                          action can be traced without logging arguments.
	 * @return int Row id.
	 */
	public function record( array $context, $tool_name, $outcome, $object_id = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom audit table; no core API exists.
		$wpdb->insert(
			Installer::audit_table(),
			array(
				'token_id'   => isset( $context['token_id'] ) ? absint( $context['token_id'] ) : 0,
				'user_id'    => isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0,
				'tool_name'  => sanitize_key( $tool_name ),
				'outcome'    => in_array( $outcome, array( 'success', 'denied', 'error', 'pending', 'rejected' ), true ) ? $outcome : 'error',
				'object_id'  => absint( $object_id ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);

		$id = (int) $wpdb->insert_id;
		$this->prune();

		return $id;
	}

	/**
	 * Get the most recent entries.
	 *
	 * @since 1.0.0
	 *
	 * @param int $limit Number of rows.
	 * @return array[]
	 */
	public function get_recent( $limit = 20 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom audit table; admin listing.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, token_id, user_id, tool_name, outcome, object_id, created_at FROM %i ORDER BY id DESC LIMIT %d', Installer::audit_table(), absint( $limit ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete all entries.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function clear() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom audit table; explicit admin action.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Installer::audit_table() ) );
	}

	/**
	 * Keep the table capped at a maximum number of rows.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function prune() {
		global $wpdb;

		/**
		 * Filters the maximum number of audit log rows kept.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max_rows Maximum rows. Default 500.
		 */
		$max = max( 10, (int) apply_filters( 'sokket_audit_max_rows', 500 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom audit table; tiny capped table.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Installer::audit_table() ) );

		if ( $count <= $max ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom audit table; prune oldest rows past the cap.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY id ASC LIMIT %d', Installer::audit_table(), $count - $max ) );
	}
}
