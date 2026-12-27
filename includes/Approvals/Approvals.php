<?php
/**
 * Calls that wait for a person's approval.
 *
 * @package SOKKET
 */

namespace SOKKET\Approvals;

use SOKKET\Admin\Admin;
use SOKKET\Audit\AuditLog;
use SOKKET\Auth\Authenticator;
use SOKKET\Auth\PermissionGuard;
use SOKKET\History\ChangeStore;
use SOKKET\Mcp\Server;
use SOKKET\Tools\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Takes calls in, and runs or drops them once a person decided.
 *
 * An approved call runs as the user it was made for, through the connection it
 * came from. All permission gates are checked again at that moment, so a call
 * from a revoked token, or of a user who lost a role, can't run any more.
 *
 * @since 1.9.0
 */
final class Approvals {

	/**
	 * Storage.
	 *
	 * @var PendingStore
	 */
	private $store;

	/**
	 * Tool registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Permission guard.
	 *
	 * @var PermissionGuard
	 */
	private $guard;

	/**
	 * Activity log.
	 *
	 * @var AuditLog
	 */
	private $audit;

	/**
	 * Authenticator, which knows what a connection may do.
	 *
	 * @var Authenticator
	 */
	private $authenticator;

	/**
	 * Constructor.
	 *
	 * @param PendingStore    $store         Storage.
	 * @param Registry        $registry      Tool registry.
	 * @param PermissionGuard $guard         Permission guard.
	 * @param AuditLog        $audit         Activity log.
	 * @param Authenticator   $authenticator Authenticator.
	 */
	public function __construct( PendingStore $store, Registry $registry, PermissionGuard $guard, AuditLog $audit, Authenticator $authenticator ) {
		$this->store         = $store;
		$this->registry      = $registry;
		$this->guard         = $guard;
		$this->audit         = $audit;
		$this->authenticator = $authenticator;
	}

	/**
	 * Address of the Approvals screen, or of one waiting call.
	 *
	 * @since 1.9.0
	 *
	 * @param int $id Id, 0 for the list.
	 * @return string
	 */
	public static function url( $id = 0 ) {
		$url = admin_url( 'admin.php?page=' . Admin::APPROVALS_SLUG );

		return $id ? add_query_arg( 'pending', $id, $url ) : $url;
	}

	/**
	 * Check a call and store it for approval.
	 *
	 * The caller has already passed the permission gates.
	 *
	 * @since 1.9.0
	 *
	 * @param array $context Request context.
	 * @param array $tool    Tool definition.
	 * @param array $args    Arguments.
	 * @return array|\WP_Error What the agent is told.
	 */
	public function request( array $context, array $tool, array $args ) {
		$valid = Rehearsal::check( $tool, $args );

		if ( ! is_wp_error( $valid ) ) {
			$valid = Preview::check_target( $tool, $args );
		}

		$call = is_wp_error( $valid ) ? $valid : $this->store->add( ChangeStore::connection( $context ), (int) $context['user_id'], $tool['name'], $args );

		if ( is_wp_error( $call ) ) {
			$this->audit->record( $context, $tool['name'], 'error' );

			return $call;
		}

		if ( $call['is_new'] ) {
			$this->audit->record( $context, $tool['name'], 'pending' );
			Alerts::send( $call, $this->store->count() );
		}

		return array(
			'status'     => 'pending_approval',
			'pending_id' => $call['id'],
			'review_url' => self::url( $call['id'] ),
			'expires_at' => $call['expires_at'] . ' UTC',
			'message'    => __( 'Nothing has changed yet. A person has to approve this call in WordPress first. Give them the review_url, and use get_pending_action to see what they decided. Do not repeat the call.', 'sokket-site-connector-for-mcp' ),
		);
	}

	/**
	 * Why a waiting call can't run, or null when it can.
	 *
	 * Must be called as the user the call runs as.
	 *
	 * @since 1.9.0
	 *
	 * @param array      $call    Waiting call.
	 * @param array|null $context Set to the request context of the connection.
	 * @return \WP_Error|null
	 */
	private function blocker( array $call, &$context = null ) {
		$tool = $this->registry->get_tool( $call['tool'] );

		if ( ! $tool ) {
			return new \WP_Error( 'sokket_tool_missing', __( 'The tool is no longer available. The plugin that provides it may be inactive.', 'sokket-site-connector-for-mcp' ) );
		}

		$context = $this->authenticator->context_for( $call['connection'] );

		if ( ! $context || (int) $context['user_id'] !== $call['user_id'] || get_current_user_id() !== $call['user_id'] ) {
			return new \WP_Error( 'sokket_connection_gone', __( 'The connection was revoked, or its user no longer exists.', 'sokket-site-connector-for-mcp' ) );
		}

		$allowed = $this->guard->can_call( $context, $tool );

		return is_wp_error( $allowed ) ? $allowed : null;
	}

	/**
	 * Run something as the user of a waiting call.
	 *
	 * @param array    $call     Waiting call.
	 * @param callable $callback Callback.
	 * @return mixed Its result.
	 */
	private function as_user( array $call, callable $callback ) {
		$reviewer = get_current_user_id();
		wp_set_current_user( $call['user_id'] );

		try {
			return call_user_func( $callback );
		} finally {
			wp_set_current_user( $reviewer );
		}
	}

	/**
	 * Why a waiting call can't be approved.
	 *
	 * @since 1.9.0
	 *
	 * @param array $call Waiting call.
	 * @return string Empty when it can.
	 */
	public function refusal( array $call ) {
		$error = $this->as_user(
			$call,
			function () use ( $call ) {
				return $this->blocker( $call );
			}
		);

		return $error ? $error->get_error_message() : '';
	}

	/**
	 * Tool of a waiting call.
	 *
	 * @since 1.9.0
	 *
	 * @param array $call Waiting call.
	 * @return array|null Null when it is not registered any more.
	 */
	public function tool( array $call ) {
		return $this->registry->get_tool( $call['tool'] );
	}

	/**
	 * What a waiting call would do.
	 *
	 * @since 1.9.0
	 *
	 * @param array $call Waiting call.
	 * @return array See Preview::build().
	 */
	public function preview( array $call ) {
		return Preview::build( $this->tool( $call ), $call );
	}

	/**
	 * Run a call after a person approved it.
	 *
	 * @since 1.9.0
	 *
	 * @param int    $id     Id.
	 * @param string $seen   Fingerprint of what the reviewer saw.
	 * @param string $note   Note for the agent.
	 * @param Server $server Server that runs the tool.
	 * @return array|\WP_Error Outcome, or why nothing ran.
	 */
	public function approve( $id, $seen, $note, Server $server ) {
		$call = $this->store->get( $id );

		if ( ! $call ) {
			return self::gone();
		}

		if ( ! hash_equals( $this->preview( $call )['fingerprint'], (string) $seen ) ) {
			return new \WP_Error( 'sokket_pending_changed', __( 'Something changed since you opened this page. Look at it again before you approve.', 'sokket-site-connector-for-mcp' ) );
		}

		$reviewer = get_current_user_id();

		return $this->as_user(
			$call,
			function () use ( $call, $note, $server, $reviewer ) {
				$context = null;
				$blocked = $this->blocker( $call, $context );

				if ( $blocked ) {
					return $blocked;
				}

				// From here on nobody else can run or reject it.
				if ( ! $this->store->remove( $call['id'] ) ) {
					return self::gone();
				}

				$outcome = array(
					'connection' => $call['connection'],
					'tool'       => $call['tool'],
					'status'     => 'running',
					'note'       => $note,
				);

				$this->store->save_outcome( $call['id'], $outcome );

				$ran = $server->run_tool( array( 'approved_by' => $reviewer ) + $context, $this->registry->get_tool( $call['tool'] ), $call['arguments'] );

				$outcome['status']    = is_wp_error( $ran['result'] ) ? 'failed' : 'approved';
				$outcome['error']     = is_wp_error( $ran['result'] ) ? $ran['result']->get_error_message() : '';
				$outcome['change_id'] = $ran['change_id'];
				$outcome['result']    = is_array( $ran['result'] ) ? self::pointers( $ran['result'] ) : array();

				$this->store->save_outcome( $call['id'], $outcome );

				return $outcome;
			}
		);
	}

	/**
	 * Drop a call.
	 *
	 * @since 1.9.0
	 *
	 * @param int    $id   Id.
	 * @param string $note Note for the agent.
	 * @return true|\WP_Error
	 */
	public function reject( $id, $note ) {
		$call = $this->store->get( $id );

		if ( ! $call || ! $this->store->remove( $call['id'] ) ) {
			return self::gone();
		}

		$token = 0 === strpos( $call['connection'], 'token:' ) ? (int) substr( $call['connection'], 6 ) : 0;

		$this->audit->record(
			array(
				'user_id'  => $call['user_id'],
				'token_id' => $token,
			),
			$call['tool'],
			'rejected'
		);

		$this->store->save_outcome(
			$call['id'],
			array(
				'connection' => $call['connection'],
				'tool'       => $call['tool'],
				'status'     => 'rejected',
				'note'       => $note,
			)
		);

		return true;
	}

	/**
	 * Error for a call that is not waiting any more.
	 *
	 * @return \WP_Error
	 */
	private static function gone() {
		return new \WP_Error( 'sokket_pending_gone', __( 'This call is no longer waiting. Somebody decided on it already, or it expired.', 'sokket-site-connector-for-mcp' ) );
	}

	/**
	 * Ids and links of a result, so that the agent can go on from it.
	 *
	 * The rest is left out: a result often repeats the arguments.
	 *
	 * @param array $result Tool result.
	 * @return array
	 */
	private static function pointers( array $result ) {
		return array_filter(
			$result,
			static function ( $value, $key ) {
				return is_scalar( $value ) && preg_match( '/(^|_)(id|link|url|status)$/', (string) $key );
			},
			ARRAY_FILTER_USE_BOTH
		);
	}
}
