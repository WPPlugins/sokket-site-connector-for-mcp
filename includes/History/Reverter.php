<?php
/**
 * Reverts recorded changes.
 *
 * @package SOKKET
 */

namespace SOKKET\History;

use SOKKET\Audit\AuditLog;
use SOKKET\Integrations\NoOutbound;

defined( 'ABSPATH' ) || exit;

/**
 * Puts everything one tool call changed back, after checking that the current
 * user may do so and that nobody edited it since.
 *
 * @since 1.7.0
 */
final class Reverter {

	/**
	 * Most changes reverted in one batch.
	 */
	const BATCH = 100;

	/**
	 * Change store.
	 *
	 * @var ChangeStore
	 */
	private $changes;

	/**
	 * Changes reverted since the last take_reverted() call.
	 *
	 * @var int[]
	 */
	private static $reverted = array();

	/**
	 * Constructor.
	 *
	 * @param ChangeStore $changes Change store.
	 */
	public function __construct( ChangeStore $changes ) {
		$this->changes = $changes;
	}

	/**
	 * Whether the current user may see and revert a change.
	 *
	 * @since 1.7.0
	 *
	 * @param array $change Change from the store.
	 * @return bool
	 */
	public static function allowed( array $change ) {
		if ( ! current_user_can( $change['capability'] ) ) {
			return false;
		}

		foreach ( $change['objects'] as $item ) {
			if ( ! Snapshot::can_restore( $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Why a change can never be reverted, or an empty string.
	 *
	 * @since 1.7.0
	 *
	 * @param array $change Change from the store.
	 * @return string
	 */
	public static function blocker( array $change ) {
		foreach ( $change['objects'] as $item ) {
			// Files and attributes are gone for good.
			if ( null === $item['after'] && ( 'attachment' === $item['kind'] || 'wc_attribute' === $item['type'] ) ) {
				return 'attachment' === $item['kind']
					? __( 'The file was deleted and can’t be brought back.', 'sokket-site-connector-for-mcp' )
					: __( 'A deleted product attribute can’t be brought back.', 'sokket-site-connector-for-mcp' );
			}
		}

		return '';
	}

	/**
	 * Fields edited since a change was made, per object.
	 *
	 * @since 1.7.0
	 *
	 * @param array $change Change from the store.
	 * @return array<string,string[]> Object name => field names.
	 */
	public static function conflicts( array $change ) {
		$conflicts = array();

		foreach ( $change['objects'] as $item ) {
			$fields = Snapshot::conflicts( $item );

			if ( $fields ) {
				$conflicts[ $item['label'] . ' (' . $item['kind'] . ( 'option' === $item['type'] ? '' : ' #' . $item['id'] ) . ')' ] = $fields;
			}
		}

		return $conflicts;
	}

	/**
	 * Revert one change.
	 *
	 * @since 1.7.0
	 *
	 * @param int  $id    Change id.
	 * @param bool $force Revert although something was edited since.
	 * @return array|\WP_Error The change, or why it was refused.
	 */
	public function revert( $id, $force = false ) {
		$change = $this->changes->get( $id );

		if ( ! $change || ! self::allowed( $change ) ) {
			return new \WP_Error( 'sokket_change_not_found', __( 'Change not found, or you are not allowed to revert it.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( $change['reverted_at'] ) {
			return new \WP_Error( 'sokket_change_reverted', __( 'This change was already reverted.', 'sokket-site-connector-for-mcp' ) );
		}

		$blocker = self::blocker( $change );

		if ( '' !== $blocker ) {
			return new \WP_Error( 'sokket_change_final', $blocker );
		}

		foreach ( $change['objects'] as $item ) {
			if ( Snapshot::needs_unfiltered_html( $item ) ) {
				return new \WP_Error( 'sokket_change_unfiltered', __( 'The old content holds markup that your user is not allowed to write. Ask an administrator to revert this change.', 'sokket-site-connector-for-mcp' ) );
			}
		}

		$conflicts = self::conflicts( $change );

		if ( $conflicts && ( ! $force || self::is_gone( $conflicts ) ) ) {
			return new \WP_Error( 'sokket_change_conflict', self::conflict_message( $conflicts ), array( 'conflicts' => $conflicts ) );
		}

		$failed = array();

		foreach ( self::in_order( $change['objects'] ) as $item ) {
			$done = null;

			// Products go back through WooCommerce, so the outbound guard
			// applies. A refused request doesn't make the revert fail.
			NoOutbound::run(
				static function () use ( $item, &$done ) {
					$done = Snapshot::restore( $item );
				}
			);

			if ( is_wp_error( $done ) ) {
				$failed[] = $item['label'] . ': ' . $done->get_error_message();
			}
		}

		if ( $failed ) {
			return new \WP_Error(
				'sokket_revert_failed',
				/* translators: %s: list of objects with the reason. */
				sprintf( __( 'Some of this change could not be reverted. %s', 'sokket-site-connector-for-mcp' ), implode( ' ', $failed ) )
			);
		}

		$this->changes->mark( array( $change['id'] ), true );

		// Reverting a revert makes the original changes current again.
		if ( $change['reverts'] ) {
			$this->changes->mark( $change['reverts'], false );
		}

		self::$reverted[] = $change['id'];

		return $change;
	}

	/**
	 * Put objects in the order they must go back.
	 *
	 * Deleted objects come first, parents before their children, because the
	 * rest may point at them. Then the last thing that was changed goes first.
	 *
	 * @param array[] $objects Recorded objects.
	 * @return array[]
	 */
	private static function in_order( array $objects ) {
		$deleted = array();
		$changed = array();
		$ordered = array();

		foreach ( $objects as $item ) {
			if ( null === $item['after'] ) {
				$deleted[ $item['type'] . ':' . $item['id'] ] = $item;
			} else {
				array_unshift( $changed, $item );
			}
		}

		while ( $deleted ) {
			$waiting = count( $deleted );

			foreach ( $deleted as $key => $item ) {
				$field  = 'post' === $item['type'] ? 'post_parent' : 'parent';
				$parent = isset( $item['before'][ $field ] ) ? $item['before'][ $field ] : 0;

				if ( ! isset( $deleted[ $item['type'] . ':' . $parent ] ) ) {
					$ordered[] = $item;
					unset( $deleted[ $key ] );
				}
			}

			// Two objects that name each other as parent.
			if ( count( $deleted ) === $waiting ) {
				$ordered = array_merge( $ordered, array_values( $deleted ) );
				break;
			}
		}

		return array_merge( $ordered, $changed );
	}

	/**
	 * Revert everything a connection did, newest first.
	 *
	 * @since 1.7.0
	 *
	 * @param string $connection Connection key.
	 * @param int    $minutes    How far back.
	 * @return array{reverted:array[],refused:array[],more:bool}
	 */
	public function revert_recent( $connection, $minutes ) {
		$changes = $this->changes->query(
			array(
				'connection' => $connection,
				'since'      => gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $minutes ) * MINUTE_IN_SECONDS ),
				'open'       => true,
				'limit'      => self::BATCH + 1,
			)
		);

		$report = array(
			'reverted' => array(),
			'refused'  => array(),
			'more'     => count( $changes ) > self::BATCH,
		);

		foreach ( array_slice( $changes, 0, self::BATCH ) as $change ) {
			$done = $this->revert( $change['id'] );

			if ( is_wp_error( $done ) ) {
				$report['refused'][] = array(
					'id'     => $change['id'],
					'tool'   => $change['tool'],
					'reason' => $done->get_error_message(),
				);
			} else {
				$report['reverted'][] = array(
					'id'   => $change['id'],
					'tool' => $change['tool'],
				);
			}
		}

		return $report;
	}

	/**
	 * Run a revert from the admin: recorded and logged like a tool call.
	 *
	 * @since 1.7.0
	 *
	 * @param AuditLog $audit  Activity log.
	 * @param string   $tool   Name of the matching tool.
	 * @param callable $revert Function that reverts.
	 * @return mixed Its result.
	 */
	public function run_as_admin( AuditLog $audit, $tool, callable $revert ) {
		$context = array(
			'auth'     => 'admin',
			'user_id'  => get_current_user_id(),
			'token_id' => 0,
		);

		self::take_reverted();
		Recorder::start( $context );

		$result  = call_user_func( $revert );
		$objects = Recorder::finish();

		$audit_id = $audit->record( $context, $tool, is_wp_error( $result ) ? 'error' : 'success' );

		if ( $objects ) {
			$this->changes->add( $context, $tool, 'edit_posts', $audit_id, $objects, self::take_reverted() );
		}

		return $result;
	}

	/**
	 * Get and forget the changes reverted in this call.
	 *
	 * @since 1.7.0
	 * @return int[]
	 */
	public static function take_reverted() {
		$ids            = self::$reverted;
		self::$reverted = array();

		return $ids;
	}

	/**
	 * Whether an object is in a state that even a forced revert can't fix.
	 *
	 * @param array $conflicts Conflicts.
	 * @return bool
	 */
	private static function is_gone( array $conflicts ) {
		foreach ( $conflicts as $fields ) {
			if ( array_intersect( $fields, array( 'deleted', 'exists' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Explain a conflict.
	 *
	 * @param array $conflicts Conflicts.
	 * @return string
	 */
	private static function conflict_message( array $conflicts ) {
		$parts = array();

		foreach ( $conflicts as $name => $fields ) {
			if ( in_array( 'deleted', $fields, true ) ) {
				/* translators: %s: object name. */
				$parts[] = sprintf( __( '%s was deleted.', 'sokket-site-connector-for-mcp' ), $name );
			} elseif ( in_array( 'exists', $fields, true ) ) {
				/* translators: %s: object name. */
				$parts[] = sprintf( __( '%s exists again.', 'sokket-site-connector-for-mcp' ), $name );
			} else {
				/* translators: 1: object name, 2: comma separated field names. */
				$parts[] = sprintf( __( '%1$s was edited: %2$s.', 'sokket-site-connector-for-mcp' ), $name, implode( ', ', $fields ) );
			}
		}

		return __( 'Not reverted, because something changed since.', 'sokket-site-connector-for-mcp' ) . ' ' . implode( ' ', $parts );
	}
}
