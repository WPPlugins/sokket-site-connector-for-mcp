<?php
/**
 * Change history tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

use SOKKET\History\ChangeStore;
use SOKKET\History\Recorder;
use SOKKET\History\Reverter;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a connection see what tool calls changed, and undo it.
 *
 * A change is only listed for, and reverted by, a user who could make it by
 * hand. Values are never returned, only the names of the changed fields.
 *
 * @since 1.7.0
 */
class HistoryTools {

	/**
	 * Tool definitions.
	 *
	 * @since 1.7.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_changes',
				'group'        => 'history',
				'description'  => 'List what MCP tool calls changed on this site, newest first: the tool, the objects, which fields changed, and whether the change was reverted. Every write tool returns a change_id that appears here. Use it to find a change before revert_change.',
				'capability'   => 'edit_posts',
				'is_write'     => false,
				'callback'     => array( __CLASS__, 'list_changes' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'scope'       => array(
							'type'        => 'string',
							'description' => '"mine" (default) lists changes made by this connection; "all" lists every connection.',
							'enum'        => array( 'mine', 'all' ),
						),
						'tool'        => array(
							'type'        => 'string',
							'description' => 'Only changes made by this tool.',
						),
						'object_type' => array(
							'type'        => 'string',
							'description' => 'Only changes to one object; use with object_id. Pages, products, templates and media are all "post".',
							'enum'        => array( 'post', 'term', 'comment', 'option' ),
						),
						'object_id'   => array(
							'type'        => array( 'integer', 'string' ),
							'description' => 'Object id, or the option name.',
						),
						'since'       => array(
							'type'        => 'string',
							'description' => 'Only changes from this date and time on, UTC, for example 2027-01-15 09:00.',
						),
						'per_page'    => array(
							'type'        => 'integer',
							'description' => 'Results per page, 1 to 50. Default 20.',
							'minimum'     => 1,
							'maximum'     => 50,
						),
						'page'        => array(
							'type'        => 'integer',
							'description' => 'Page of results. Default 1.',
							'minimum'     => 1,
						),
					),
				),
			),
			array(
				'name'           => 'revert_change',
				'group'          => 'history',
				'description'    => 'Undo one earlier change by its change_id: old values come back, deleted items are restored, and items the change created are moved to the trash (uploaded files and template overrides are deleted). Refused when somebody edited the same fields since, unless force is true. The revert is recorded too, so it can be reverted.',
				'capability'     => 'edit_posts',
				'is_write'       => true,
				'is_destructive' => true,
				'callback'       => array( __CLASS__, 'revert_change' ),
				'input_schema'   => array(
					'type'       => 'object',
					'properties' => array(
						'change_id' => array(
							'type'        => 'integer',
							'description' => 'Change id, from list_changes or from the result of a write tool.',
						),
						'force'     => array(
							'type'        => 'boolean',
							'description' => 'Overwrite edits made since the change. Ask the person first. Default false.',
						),
					),
					'required'   => array( 'change_id' ),
				),
			),
			array(
				'name'           => 'revert_recent_changes',
				'group'          => 'history',
				'description'    => 'Undo everything this connection changed in the last minutes, newest first. Changes that somebody edited since are skipped and reported. Changes by other connections are never touched.',
				'capability'     => 'edit_posts',
				'is_write'       => true,
				'is_destructive' => true,
				'callback'       => array( __CLASS__, 'revert_recent_changes' ),
				'input_schema'   => array(
					'type'       => 'object',
					'properties' => array(
						'minutes' => array(
							'type'        => 'integer',
							'description' => 'How far back, 1 to 1440 minutes.',
							'minimum'     => 1,
							'maximum'     => 1440,
						),
					),
					'required'   => array( 'minutes' ),
				),
			),
		);
	}

	/**
	 * Tool: list_changes.
	 *
	 * @since 1.7.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_changes( array $args ) {
		$per_page = isset( $args['per_page'] ) ? min( 50, max( 1, (int) $args['per_page'] ) ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$mine     = ChangeStore::connection( Recorder::context() );
		$query    = array(
			'limit'  => $per_page + 1,
			'offset' => ( $page - 1 ) * $per_page,
		);

		if ( ! isset( $args['scope'] ) || 'all' !== $args['scope'] ) {
			$query['connection'] = $mine;
		}

		if ( isset( $args['tool'] ) ) {
			$query['tool'] = sanitize_key( (string) $args['tool'] );
		}

		if ( isset( $args['object_type'] ) || isset( $args['object_id'] ) ) {
			if ( empty( $args['object_type'] ) || empty( $args['object_id'] ) || ! is_scalar( $args['object_id'] ) ) {
				return new \WP_Error( 'sokket_invalid_object', __( 'Give object_type and object_id together.', 'sokket-site-connector-for-mcp' ) );
			}

			$query['object_type'] = sanitize_key( (string) $args['object_type'] );
			$query['object_id']   = sanitize_text_field( (string) $args['object_id'] );
		}

		if ( isset( $args['since'] ) && '' !== $args['since'] ) {
			$since = strtotime( (string) $args['since'] . ' UTC' );
			$since = $since ? $since : strtotime( (string) $args['since'] );

			if ( ! $since ) {
				return new \WP_Error( 'sokket_invalid_date', __( 'since is not a date that can be read.', 'sokket-site-connector-for-mcp' ) );
			}

			$query['since'] = gmdate( 'Y-m-d H:i:s', $since );
		}

		$rows    = ( new ChangeStore() )->query( $query );
		$changes = array();

		foreach ( array_slice( $rows, 0, $per_page ) as $change ) {
			if ( Reverter::allowed( $change ) ) {
				$changes[] = self::describe( $change, $mine );
			}
		}

		return array(
			'changes'  => $changes,
			'page'     => $page,
			'has_more' => count( $rows ) > $per_page,
		);
	}

	/**
	 * Tool: revert_change.
	 *
	 * @since 1.7.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function revert_change( array $args ) {
		$id     = isset( $args['change_id'] ) ? absint( $args['change_id'] ) : 0;
		$change = ( new Reverter( new ChangeStore() ) )->revert( $id, isset( $args['force'] ) && true === $args['force'] );

		if ( is_wp_error( $change ) ) {
			return $change;
		}

		return array(
			'reverted_change_id' => $change['id'],
			'tool'               => $change['tool'],
			'objects'            => self::describe_objects( $change ),
		);
	}

	/**
	 * Tool: revert_recent_changes.
	 *
	 * @since 1.7.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function revert_recent_changes( array $args ) {
		$minutes = isset( $args['minutes'] ) ? (int) $args['minutes'] : 0;

		if ( $minutes < 1 || $minutes > 1440 ) {
			return new \WP_Error( 'sokket_invalid_minutes', __( 'minutes must be between 1 and 1440.', 'sokket-site-connector-for-mcp' ) );
		}

		return ( new Reverter( new ChangeStore() ) )->revert_recent( ChangeStore::connection( Recorder::context() ), $minutes );
	}

	/**
	 * Response shape for one change.
	 *
	 * @param array  $change Change.
	 * @param string $mine   Key of the calling connection.
	 * @return array
	 */
	private static function describe( array $change, $mine ) {
		$user = get_userdata( $change['user_id'] );

		return array(
			'change_id'           => $change['id'],
			'date'                => $change['created_at'],
			'tool'                => $change['tool'],
			'user'                => $user ? $user->display_name : '',
			'by_this_connection'  => $mine === $change['connection'],
			'objects'             => self::describe_objects( $change ),
			'reverted_at'         => $change['reverted_at'],
			'reverted_change_ids' => $change['reverts'],
		);
	}

	/**
	 * Response shape for the objects of a change.
	 *
	 * @param array $change Change.
	 * @return array[]
	 */
	private static function describe_objects( array $change ) {
		$objects = array();

		foreach ( $change['objects'] as $item ) {
			$objects[] = array(
				'type'   => $item['type'],
				'id'     => $item['id'],
				'kind'   => $item['kind'],
				'name'   => $item['label'],
				'action' => self::action( $item ),
				'fields' => null === $item['before'] || null === $item['after'] ? array() : array_keys( $item['after'] ),
			);
		}

		return $objects;
	}

	/**
	 * What happened to an object.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object.
	 * @return string created, deleted, trashed, restored or updated.
	 */
	public static function action( array $item ) {
		if ( null === $item['before'] ) {
			return 'created';
		}

		if ( null === $item['after'] ) {
			return 'deleted';
		}

		$status = 'comment' === $item['type'] ? 'status' : 'post_status';

		if ( isset( $item['after'][ $status ] ) && 'trash' === $item['after'][ $status ] ) {
			return 'trashed';
		}

		return isset( $item['before'][ $status ] ) && 'trash' === $item['before'][ $status ] ? 'restored' : 'updated';
	}
}
