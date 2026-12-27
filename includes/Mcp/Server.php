<?php
/**
 * MCP server core.
 *
 * @package SOKKET
 */

namespace SOKKET\Mcp;

use SOKKET\Approvals\Approvals;
use SOKKET\Audit\AuditLog;
use SOKKET\Auth\PermissionGuard;
use SOKKET\Auth\ToolModes;
use SOKKET\History\ChangeStore;
use SOKKET\History\Recorder;
use SOKKET\History\Reverter;
use SOKKET\Rest\JsonRpc;
use SOKKET\Tools\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Dispatches JSON-RPC messages to MCP method handlers.
 *
 * @since 1.0.0
 */
class Server {

	const SERVER_NAME = 'sokket-site-connector-for-mcp';

	/**
	 * Supported protocol versions, newest first.
	 */
	const SUPPORTED_PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26' );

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
	 * Audit log.
	 *
	 * @var AuditLog
	 */
	private $audit;

	/**
	 * Change history.
	 *
	 * @var ChangeStore
	 */
	private $changes;

	/**
	 * Calls that wait for approval.
	 *
	 * @var Approvals
	 */
	private $approvals;

	/**
	 * Protocol version negotiated by the last initialize call.
	 *
	 * @var string
	 */
	private $negotiated_version = '';

	/**
	 * Constructor.
	 *
	 * @param Registry        $registry  Tool registry.
	 * @param PermissionGuard $guard     Permission guard.
	 * @param AuditLog        $audit     Audit log.
	 * @param ChangeStore     $changes   Change history.
	 * @param Approvals       $approvals Calls that wait for approval.
	 */
	public function __construct( Registry $registry, PermissionGuard $guard, AuditLog $audit, ChangeStore $changes, Approvals $approvals ) {
		$this->registry  = $registry;
		$this->guard     = $guard;
		$this->audit     = $audit;
		$this->changes   = $changes;
		$this->approvals = $approvals;
	}

	/**
	 * Get the protocol version negotiated by the last initialize call.
	 *
	 * @since 1.0.0
	 * @return string Empty string when initialize has not run in this request.
	 */
	public function get_negotiated_version() {
		return $this->negotiated_version;
	}

	/**
	 * Handle one normalized JSON-RPC message.
	 *
	 * @since 1.0.0
	 *
	 * @param array $message Normalized message from JsonRpc::parse().
	 * @param array $context Authenticated request context.
	 * @return array|null JSON-RPC response object, or null for notifications.
	 */
	public function handle( array $message, array $context ) {
		$is_notification = JsonRpc::is_notification( $message );
		$id              = $is_notification ? null : $message['id'];
		$method          = $message['method'];
		$params          = $message['params'];

		// Notifications receive no response; only the initialized/cancelled
		// no-ops are recognized.
		if ( $is_notification ) {
			return null;
		}

		switch ( $method ) {
			case 'initialize':
				return $this->handle_initialize( $id, $params );

			case 'ping':
				return JsonRpc::success( $id, new \stdClass() );

			case 'tools/list':
				return $this->handle_tools_list( $id, $context );

			case 'tools/call':
				return $this->handle_tools_call( $id, $params, $context );

			default:
				return JsonRpc::error( $id, JsonRpc::METHOD_NOT_FOUND, 'Method not found: ' . $method );
		}
	}

	/**
	 * Handle the initialize handshake.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $id     Request id.
	 * @param array $params Request params.
	 * @return array
	 */
	private function handle_initialize( $id, array $params ) {
		$requested = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';

		// Per spec: echo a supported requested version, otherwise reply with
		// the latest version this server supports.
		$this->negotiated_version = in_array( $requested, self::SUPPORTED_PROTOCOL_VERSIONS, true )
			? $requested
			: self::SUPPORTED_PROTOCOL_VERSIONS[0];

		return JsonRpc::success(
			$id,
			array(
				'protocolVersion' => $this->negotiated_version,
				'capabilities'    => array(
					'tools' => array( 'listChanged' => false ),
				),
				'serverInfo'      => array(
					'name'    => self::SERVER_NAME,
					'title'   => 'Sokket – Site Connector for MCP',
					'version' => SOKKET_VERSION,
				),
			)
		);
	}

	/**
	 * Handle tools/list.
	 *
	 * Only tools the token allows and the user has capability for are listed.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $id      Request id.
	 * @param array $context Request context.
	 * @return array
	 */
	private function handle_tools_list( $id, array $context ) {
		$tools = array();

		foreach ( $this->registry->get_tools() as $tool ) {
			if ( ! $this->guard->tool_allowed( $context, $tool ) ) {
				continue;
			}

			if ( ! current_user_can( $tool['capability'] ) ) {
				continue;
			}

			$tools[] = array(
				'name'        => $tool['name'],
				'description' => $tool['description'] . ( ToolModes::APPROVAL === ToolModes::of( $context, $tool ) ? ' ' . __( '(Needs approval: a call is stored until a person approves it in WordPress. You get a pending_id for get_pending_action.)', 'sokket-site-connector-for-mcp' ) : '' ),
				'inputSchema' => empty( $tool['input_schema'] )
					? array(
						'type'       => 'object',
						'properties' => new \stdClass(),
					)
					: $tool['input_schema'],
				'annotations' => array(
					'readOnlyHint'    => empty( $tool['is_write'] ),
					'destructiveHint' => ! empty( $tool['is_destructive'] ),
				),
			);
		}

		return JsonRpc::success( $id, array( 'tools' => $tools ) );
	}

	/**
	 * Handle tools/call.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $id      Request id.
	 * @param array $params  Request params.
	 * @param array $context Request context.
	 * @return array
	 */
	private function handle_tools_call( $id, array $params, array $context ) {
		$name = isset( $params['name'] ) && is_string( $params['name'] ) ? sanitize_key( $params['name'] ) : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		$tool = $this->registry->get_tool( $name );
		if ( null === $tool ) {
			return JsonRpc::error( $id, JsonRpc::INVALID_PARAMS, 'Unknown tool: ' . $name );
		}

		$allowed = $this->guard->can_call( $context, $tool );
		if ( is_wp_error( $allowed ) ) {
			$this->audit->record( $context, $name, 'denied' );

			return JsonRpc::error( $id, JsonRpc::FORBIDDEN, $allowed->get_error_message() );
		}

		if ( ToolModes::APPROVAL === ToolModes::of( $context, $tool ) ) {
			$result = $this->approvals->request( $context, $tool, $args );
		} else {
			$result = $this->run_tool( $context, $tool, $args )['result'];
		}

		if ( is_wp_error( $result ) ) {
			return JsonRpc::success(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $result->get_error_message(),
						),
					),
					'isError' => true,
				)
			);
		}

		// A tool may attach images (a template preview, a rendered image) so the
		// agent can see what it made. They travel beside the JSON, not inside it.
		$media = array();

		if ( is_array( $result ) && array_key_exists( '_content', $result ) ) {
			$media = self::media_blocks( $result['_content'] );
			unset( $result['_content'] );
		}

		return JsonRpc::success(
			$id,
			array(
				'content' => array_merge(
					array(
						array(
							'type' => 'text',
							'text' => (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
						),
					),
					$media
				),
				'isError' => false,
			)
		);
	}

	/**
	 * Run a tool, log the call and record what it changed.
	 *
	 * The permission gates must have been checked for the context.
	 *
	 * @since 1.9.0
	 *
	 * @param array $context Request context.
	 * @param array $tool    Tool definition.
	 * @param array $args    Arguments.
	 * @return array{result:mixed,change_id:int} Result of the tool, or a WP_Error, and the recorded change.
	 */
	public function run_tool( array $context, array $tool, array $args ) {
		$name     = $tool['name'];
		$is_write = ! empty( $tool['is_write'] );
		Reverter::take_reverted();
		Recorder::start( $context, $is_write );

		try {
			$result = call_user_func( $tool['callback'], $args );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'sokket_tool_exception', __( 'The tool failed with an internal error.', 'sokket-site-connector-for-mcp' ) );
		}

		$objects = $this->finish_recording();

		if ( is_wp_error( $result ) ) {
			$audit_id = $this->audit->record( $context, $name, 'error' );

			// A call can fail halfway. What it did change can still be reverted.
			$change_id = $this->changes->add( $context, $name, $tool['capability'], $audit_id, (array) $objects, Reverter::take_reverted() );

			return compact( 'result', 'change_id' );
		}

		// Tools that act on a single object return its id, which the audit log
		// records so an upload or moderation action can be traced. Arguments
		// are still never stored.
		$object_id = isset( $result['id'] ) && is_numeric( $result['id'] ) ? (int) $result['id'] : 0;

		$audit_id  = $this->audit->record( $context, $name, 'success', $object_id );
		$change_id = $this->changes->add( $context, $name, $tool['capability'], $audit_id, (array) $objects, Reverter::take_reverted() );

		if ( $change_id && is_array( $result ) ) {
			$result['change_id'] = $change_id;
		} elseif ( $is_write && is_array( $result ) && array() !== $objects && ChangeStore::max_rows() ) {
			$result['change_note'] = __( 'This change was too large to record, so it can’t be reverted from Sokket.', 'sokket-site-connector-for-mcp' );
		}

		return compact( 'result', 'change_id' );
	}

	/**
	 * Stop recording the running call.
	 *
	 * A problem here must never turn a finished write into an error.
	 *
	 * @since 1.7.0
	 * @return array[]|null Changed objects, null when they could not be recorded.
	 */
	private function finish_recording() {
		try {
			return Recorder::finish();
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Image content blocks a tool returned under `_content`.
	 *
	 * Only well-formed raster image blocks pass, at most four per result and
	 * about 1 MB of base64 in total, so a tool cannot turn a result into a
	 * file transfer.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $blocks Blocks returned by the tool.
	 * @return array[]
	 */
	private static function media_blocks( $blocks ) {
		$clean  = array();
		$budget = 1400000;

		foreach ( is_array( $blocks ) ? $blocks : array() as $block ) {
			if ( count( $clean ) >= 4 || ! is_array( $block ) || ! isset( $block['type'], $block['data'], $block['mimeType'] ) || 'image' !== $block['type'] ) {
				continue;
			}

			$data = (string) $block['data'];

			if ( ! in_array( $block['mimeType'], array( 'image/png', 'image/jpeg', 'image/webp', 'image/gif' ), true ) || strlen( $data ) > $budget || ! preg_match( '#^[A-Za-z0-9+/]+={0,2}$#', $data ) ) {
				continue;
			}

			$budget -= strlen( $data );
			$clean[] = array(
				'type'     => 'image',
				'data'     => $data,
				'mimeType' => $block['mimeType'],
			);
		}

		return $clean;
	}
}
