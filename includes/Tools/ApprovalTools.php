<?php
/**
 * Approval tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

use SOKKET\Approvals\Approvals;
use SOKKET\Approvals\PendingStore;
use SOKKET\History\ChangeStore;
use SOKKET\History\Recorder;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a connection see what became of a call that needed approval.
 *
 * @since 1.9.0
 */
class ApprovalTools {

	/**
	 * Tool definitions.
	 *
	 * @since 1.9.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'get_pending_action',
				'group'        => 'history',
				'description'  => 'See what became of a call that needed a person\'s approval: pending_approval, approved (it ran; change_id can be reverted), failed (approved, but the tool returned an error) or rejected, with the reviewer\'s note. Use the pending_id from the result of that call. Only calls made by this connection are shown. People can take hours to decide, so ask the user rather than polling in a loop.',
				'capability'   => 'read',
				'is_write'     => false,
				'callback'     => array( __CLASS__, 'get_pending_action' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'pending_id' => array(
							'type'        => 'integer',
							'description' => 'Id from the result of the call that waits for approval.',
						),
					),
					'required'   => array( 'pending_id' ),
				),
			),
		);
	}

	/**
	 * Tool: get_pending_action.
	 *
	 * @since 1.9.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function get_pending_action( array $args ) {
		$id    = isset( $args['pending_id'] ) ? absint( $args['pending_id'] ) : 0;
		$mine  = ChangeStore::connection( Recorder::context() );
		$store = new PendingStore();
		$call  = $store->get( $id );

		if ( $call && $call['connection'] === $mine ) {
			return array(
				'pending_id' => $id,
				'tool'       => $call['tool'],
				'status'     => 'pending_approval',
				'review_url' => Approvals::url( $id ),
				'expires_at' => $call['expires_at'] . ' UTC',
			);
		}

		$outcome = $call ? null : $store->outcome( $id );

		if ( ! $outcome || $outcome['connection'] !== $mine ) {
			return new \WP_Error( 'sokket_pending_not_found', __( 'No such call. It may have expired without a decision, in which case nothing was changed.', 'sokket-site-connector-for-mcp' ) );
		}

		unset( $outcome['connection'] );

		return array( 'pending_id' => $id ) + array_filter( $outcome );
	}
}
