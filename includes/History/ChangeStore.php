<?php
/**
 * Change history storage.
 *
 * @package SOKKET
 */

namespace SOKKET\History;

use SOKKET\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Stores what each tool call changed, one row per call.
 *
 * A row holds the old and new value of the fields that changed, never the
 * arguments of the call. The table is capped by age and by number of rows.
 *
 * @since 1.7.0
 */
final class ChangeStore {

	/**
	 * Largest record kept, in bytes.
	 */
	const MAX_BYTES = 8388608;

	/**
	 * Most rows kept.
	 *
	 * @since 1.7.0
	 * @return int Zero when the history is switched off.
	 */
	public static function max_rows() {
		/**
		 * Filters how many changes are kept. Return 0 to switch the history off.
		 *
		 * @since 1.7.0
		 *
		 * @param int $max_rows Maximum rows. Default 1000.
		 */
		return max( 0, (int) apply_filters( 'sokket_change_history_max_rows', 1000 ) );
	}

	/**
	 * How long a change is kept.
	 *
	 * @since 1.7.0
	 * @return int Days.
	 */
	public static function max_days() {
		/**
		 * Filters how many days a change is kept.
		 *
		 * @since 1.7.0
		 *
		 * @param int $days Days. Default 90.
		 */
		return max( 1, (int) apply_filters( 'sokket_change_history_max_days', 90 ) );
	}

	/**
	 * Key that identifies the connection behind a request.
	 *
	 * @since 1.7.0
	 *
	 * @param array $context Request context from the Authenticator.
	 * @return string "token:id", "oauth:client:user", "app:user" or "admin".
	 */
	public static function connection( array $context ) {
		$auth = isset( $context['auth'] ) ? $context['auth'] : '';

		if ( 'token' === $auth ) {
			return 'token:' . (int) $context['token_id'];
		}

		if ( 'oauth' === $auth ) {
			return 'oauth:' . sanitize_text_field( $context['client_id'] ) . ':' . (int) $context['user_id'];
		}

		return 'admin' === $auth ? 'admin' : 'app:' . ( isset( $context['user_id'] ) ? (int) $context['user_id'] : 0 );
	}

	/**
	 * Store what a call changed.
	 *
	 * @since 1.7.0
	 *
	 * @param array   $context    Request context.
	 * @param string  $tool       Tool name.
	 * @param string  $capability Capability the tool needed.
	 * @param int     $audit_id   Row in the activity log.
	 * @param array[] $objects    Changed objects from the Recorder.
	 * @param int[]   $reverts    Changes this call reverted.
	 * @return int Change id, 0 when nothing was stored.
	 */
	public function add( array $context, $tool, $capability, $audit_id, array $objects, array $reverts = array() ) {
		global $wpdb;

		if ( ! $objects || ! self::max_rows() ) {
			return 0;
		}

		// Not wp_json_encode(): it repairs invalid text, and a repaired copy
		// could not be put back unchanged.
		$data = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			array(
				'capability' => (string) $capability,
				'reverts'    => array_map( 'intval', $reverts ),
				'objects'    => $objects,
				'approved'   => isset( $context['approved_by'] ) ? (int) $context['approved_by'] : 0,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( ! is_string( $data ) || strlen( $data ) > self::MAX_BYTES ) {
			return 0;
		}

		$keys = '';

		foreach ( $objects as $object ) {
			$keys .= '|' . $object['type'] . ':' . $object['id'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table; no core API exists.
		$done = $wpdb->insert(
			Installer::changes_table(),
			array(
				'audit_id'    => absint( $audit_id ),
				'connection'  => self::connection( $context ),
				'user_id'     => isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0,
				'tool_name'   => sanitize_key( $tool ),
				'object_keys' => $keys . '|',
				'is_revert'   => $reverts ? 1 : 0,
				'data'        => $data,
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $done ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;
		$this->prune();

		return $id;
	}

	/**
	 * Get one change.
	 *
	 * @since 1.7.0
	 *
	 * @param int $id Change id.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must be current.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Installer::changes_table(), absint( $id ) ), ARRAY_A );

		return $row ? self::prepare( $row ) : null;
	}

	/**
	 * Get changes, newest first.
	 *
	 * @since 1.7.0
	 *
	 * @param array $args {
	 *     Optional filters.
	 *
	 *     @type string $connection  Connection key.
	 *     @type string $tool        Tool name.
	 *     @type string $object_type Object type; needs object_id.
	 *     @type string $object_id   Object id, or option name.
	 *     @type string $since       UTC date and time.
	 *     @type bool   $open        Only changes that can still be reverted, reverts left out.
	 *     @type int    $limit       Rows. Default 20.
	 *     @type int    $offset      Offset.
	 * }
	 * @return array[]
	 */
	public function query( array $args = array() ) {
		global $wpdb;

		$where = $this->where( $args );
		$limit = isset( $args['limit'] ) ? absint( $args['limit'] ) : 20;
		$from  = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders -- Custom table; where() returns placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where[0]} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( array( Installer::changes_table() ), $where[1], array( $limit, $from ) ) ), ARRAY_A );

		return array_map( array( __CLASS__, 'prepare' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Count changes.
	 *
	 * @since 1.7.0
	 *
	 * @param array $args Filters, see query().
	 * @return int
	 */
	public function count( array $args = array() ) {
		global $wpdb;

		$where = $this->where( $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; where() returns placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where[0]}", array_merge( array( Installer::changes_table() ), $where[1] ) ) );
	}

	/**
	 * Connections that appear in the history.
	 *
	 * @since 1.7.0
	 * @return string[]
	 */
	public function connections() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; admin listing.
		return (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT connection FROM %i ORDER BY connection', Installer::changes_table() ) );
	}

	/**
	 * Build the WHERE clause of a query.
	 *
	 * @param array $args Filters.
	 * @return array array( SQL with placeholders, values ).
	 */
	private function where( array $args ) {
		global $wpdb;

		$sql    = array( '1 = 1' );
		$values = array();

		if ( ! empty( $args['connection'] ) ) {
			$sql[]    = 'connection = %s';
			$values[] = (string) $args['connection'];
		}

		if ( ! empty( $args['tool'] ) ) {
			$sql[]    = 'tool_name = %s';
			$values[] = sanitize_key( $args['tool'] );
		}

		if ( ! empty( $args['object_type'] ) && ! empty( $args['object_id'] ) ) {
			$sql[]    = 'object_keys LIKE %s';
			$values[] = '%' . $wpdb->esc_like( '|' . $args['object_type'] . ':' . $args['object_id'] . '|' ) . '%';
		}

		if ( ! empty( $args['since'] ) ) {
			$sql[]    = 'created_at >= %s';
			$values[] = (string) $args['since'];
		}

		if ( ! empty( $args['open'] ) ) {
			$sql[] = 'reverted_at IS NULL AND is_revert = 0';
		}

		return array( implode( ' AND ', $sql ), $values );
	}

	/**
	 * Change ids for rows of the activity log.
	 *
	 * @since 1.7.0
	 *
	 * @param int[] $audit_ids Activity log ids.
	 * @return array<int,int> Activity log id => change id.
	 */
	public function for_audit( array $audit_ids ) {
		global $wpdb;

		$audit_ids = array_filter( array_map( 'absint', $audit_ids ) );

		if ( ! $audit_ids ) {
			return array();
		}

		$in = implode( ',', array_fill( 0, count( $audit_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; $in holds placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, audit_id FROM %i WHERE audit_id IN ( {$in} )", array_merge( array( Installer::changes_table() ), $audit_ids ) ), ARRAY_A );

		return array_map( 'intval', wp_list_pluck( is_array( $rows ) ? $rows : array(), 'id', 'audit_id' ) );
	}

	/**
	 * Mark changes as reverted, or as open again.
	 *
	 * @since 1.7.0
	 *
	 * @param int[] $ids      Change ids.
	 * @param bool  $reverted Whether they are reverted now.
	 * @return void
	 */
	public function mark( array $ids, $reverted ) {
		global $wpdb;

		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
			$wpdb->update(
				Installer::changes_table(),
				array(
					'reverted_at' => $reverted ? current_time( 'mysql', true ) : null,
					'reverted_by' => $reverted ? get_current_user_id() : 0,
				),
				array( 'id' => absint( $id ) )
			);
		}
	}

	/**
	 * Delete the whole history.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	public function clear() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; explicit admin action.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Installer::changes_table() ) );
	}

	/**
	 * Keep the table within its limits.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	public function prune() {
		global $wpdb;

		$table = Installer::changes_table();
		$limit = gmdate( 'Y-m-d H:i:s', time() - self::max_days() * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; prune past the limits.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $limit ) );

		$over = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) - self::max_rows();

		if ( $over > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY id ASC LIMIT %d', $table, $over ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Decode a row.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function prepare( array $row ) {
		$data = json_decode( (string) $row['data'], true );
		$data = is_array( $data ) ? $data : array();

		return array(
			'id'          => (int) $row['id'],
			'audit_id'    => (int) $row['audit_id'],
			'connection'  => $row['connection'],
			'user_id'     => (int) $row['user_id'],
			'tool'        => $row['tool_name'],
			'capability'  => isset( $data['capability'] ) ? $data['capability'] : 'manage_options',
			'reverts'     => isset( $data['reverts'] ) ? $data['reverts'] : array(),
			'objects'     => isset( $data['objects'] ) ? $data['objects'] : array(),
			'approved_by' => isset( $data['approved'] ) ? (int) $data['approved'] : 0,
			'created_at'  => $row['created_at'],
			'reverted_at' => $row['reverted_at'],
			'reverted_by' => (int) $row['reverted_by'],
		);
	}
}
