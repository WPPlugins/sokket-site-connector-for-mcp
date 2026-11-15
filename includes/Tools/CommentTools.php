<?php
/**
 * Comment moderation tools.
 *
 * @package SOKKET
 */

namespace SOKKET\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Reading the moderation queue, acting on comments, and replying.
 *
 * Every state change is reversible: comments can be held, spammed, or trashed,
 * but never permanently deleted. Comment content reaching an AI client is
 * untrusted text written by site visitors.
 *
 * @since 1.1.0
 */
final class CommentTools {

	/**
	 * Moderation actions and the comment status each one sets.
	 *
	 * @since 1.1.0
	 * @var array<string,string>
	 */
	const ACTIONS = array(
		'approve'   => 'approve',
		'unapprove' => 'hold',
		'spam'      => 'spam',
		'unspam'    => 'approve',
		'trash'     => 'trash',
		'untrash'   => 'hold',
	);

	/**
	 * Tool definitions.
	 *
	 * @since 1.1.0
	 * @return array[]
	 */
	public static function definitions() {
		return array(
			array(
				'name'         => 'list_comments',
				'description'  => 'List comments with their status, author, and content. Use status "hold" to review the pending moderation queue.',
				'capability'   => 'moderate_comments',
				'is_write'     => false,
				'group'        => 'comments',
				'callback'     => array( __CLASS__, 'list_comments' ),
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'status'   => array(
							'type'        => 'string',
							'description' => 'One of hold, approve, spam, trash, or all. Default "hold".',
						),
						'post_id'  => array(
							'type'        => 'integer',
							'description' => 'Only comments on this post.',
						),
						'search'   => array(
							'type'        => 'string',
							'description' => 'Filter by comment content or author.',
						),
						'per_page' => array(
							'type'        => 'integer',
							'description' => 'Results per page (1-50). Default 20.',
							'minimum'     => 1,
							'maximum'     => 50,
						),
						'page'     => array(
							'type'        => 'integer',
							'description' => 'Page number. Default 1.',
							'minimum'     => 1,
						),
					),
				),
			),
			array(
				'name'         => 'moderate_comment',
				'description'  => 'Change the moderation status of a comment: approve, unapprove, spam, unspam, trash, or untrash. Comments are never permanently deleted.',
				'capability'   => 'moderate_comments',
				'is_write'     => true,
				'group'        => 'comments',
				'callback'     => array( __CLASS__, 'moderate_comment' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id', 'action' ),
					'properties' => array(
						'comment_id' => array(
							'type'        => 'integer',
							'description' => 'The comment id.',
						),
						'action'     => array(
							'type'        => 'string',
							'description' => 'approve, unapprove, spam, unspam, trash, or untrash.',
							'enum'        => array( 'approve', 'unapprove', 'spam', 'unspam', 'trash', 'untrash' ),
						),
					),
				),
			),
			array(
				'name'         => 'reply_to_comment',
				'description'  => 'Post a reply to a comment as the WordPress user this connection is bound to.',
				'capability'   => 'moderate_comments',
				'is_write'     => true,
				'group'        => 'comments',
				'callback'     => array( __CLASS__, 'reply_to_comment' ),
				'input_schema' => array(
					'type'       => 'object',
					'required'   => array( 'comment_id', 'content' ),
					'properties' => array(
						'comment_id' => array(
							'type'        => 'integer',
							'description' => 'The comment being replied to.',
						),
						'content'    => array(
							'type'        => 'string',
							'description' => 'The reply text.',
						),
					),
				),
			),
		);
	}

	/**
	 * Tool: list_comments.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function list_comments( array $args ) {
		$status  = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'hold';
		$allowed = array( 'hold', 'approve', 'spam', 'trash', 'all' );

		if ( ! in_array( $status, $allowed, true ) ) {
			return new \WP_Error( 'sokket_invalid_comment_status', __( 'Status must be hold, approve, spam, trash, or all.', 'sokket-site-connector-for-mcp' ) );
		}

		$per_page = isset( $args['per_page'] ) ? max( 1, min( 50, absint( $args['per_page'] ) ) ) : 20;
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;

		$query_args = array(
			'status'       => $status,
			'number'       => $per_page,
			'paged'        => $page,
			'orderby'      => 'comment_date_gmt',
			'order'        => 'DESC',
			// Order notes and comments on private post types (orders, coupons) stay out.
			'type__not_in' => array( 'order_note', 'webhook_delivery', 'action_log' ),
			'post_type'    => array_values( array_diff( get_post_types(), PostTypePolicy::private_types() ) ),
		);

		if ( ! empty( $args['post_id'] ) ) {
			$query_args['post_id'] = absint( $args['post_id'] );
		}

		if ( isset( $args['search'] ) && '' !== $args['search'] ) {
			$query_args['search'] = sanitize_text_field( (string) $args['search'] );
		}

		$query    = new \WP_Comment_Query();
		$comments = $query->query( $query_args );

		$total = new \WP_Comment_Query();
		$total = $total->query(
			array_merge(
				$query_args,
				array(
					'number' => 0,
					'paged'  => 1,
					'count'  => true,
				)
			)
		);

		$result = array();
		foreach ( $comments as $comment ) {
			$result[] = self::describe( $comment );
		}

		return array(
			'comments' => $result,
			'status'   => $status,
			'total'    => (int) $total,
			'page'     => $page,
		);
	}

	/**
	 * Tool: moderate_comment.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function moderate_comment( array $args ) {
		$comment = self::require_comment( isset( $args['comment_id'] ) ? $args['comment_id'] : 0 );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}

		$action = isset( $args['action'] ) ? sanitize_key( (string) $args['action'] ) : '';

		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return new \WP_Error(
				'sokket_invalid_action',
				sprintf(
					/* translators: %s: comma separated list of valid moderation actions. */
					__( 'Action must be one of: %s.', 'sokket-site-connector-for-mcp' ),
					implode( ', ', array_keys( self::ACTIONS ) )
				)
			);
		}

		if ( 'trash' === $action ) {
			$done = wp_trash_comment( $comment->comment_ID );
		} elseif ( 'untrash' === $action ) {
			$done = wp_untrash_comment( $comment->comment_ID );
		} else {
			$done = wp_set_comment_status( $comment->comment_ID, self::ACTIONS[ $action ] );
		}

		if ( ! $done ) {
			return new \WP_Error( 'sokket_moderation_failed', __( 'The comment status could not be changed.', 'sokket-site-connector-for-mcp' ) );
		}

		$updated = get_comment( $comment->comment_ID );

		return array(
			'id'      => (int) $comment->comment_ID,
			'action'  => $action,
			'comment' => $updated ? self::describe( $updated ) : null,
		);
	}

	/**
	 * Tool: reply_to_comment.
	 *
	 * @since 1.1.0
	 *
	 * @param array $args Tool arguments.
	 * @return array|\WP_Error
	 */
	public static function reply_to_comment( array $args ) {
		$parent = self::require_comment( isset( $args['comment_id'] ) ? $args['comment_id'] : 0 );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}

		$content = isset( $args['content'] ) ? trim( wp_kses_post( (string) $args['content'] ) ) : '';
		if ( '' === $content ) {
			return new \WP_Error( 'sokket_missing_content', __( 'Reply content is required.', 'sokket-site-connector-for-mcp' ) );
		}

		if ( '1' !== (string) $parent->comment_approved ) {
			return new \WP_Error( 'sokket_parent_not_approved', __( 'Approve the comment before replying to it.', 'sokket-site-connector-for-mcp' ) );
		}

		$user = wp_get_current_user();

		$reply_id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $parent->comment_post_ID,
				'comment_parent'       => (int) $parent->comment_ID,
				'comment_content'      => $content,
				'comment_author'       => $user->display_name,
				'comment_author_email' => $user->user_email,
				'comment_author_url'   => $user->user_url,
				'user_id'              => $user->ID,
				'comment_approved'     => 1,
				'comment_type'         => 'comment',
			)
		);

		if ( ! $reply_id ) {
			return new \WP_Error( 'sokket_reply_failed', __( 'The reply could not be posted.', 'sokket-site-connector-for-mcp' ) );
		}

		$reply = get_comment( $reply_id );

		return array(
			'id'        => (int) $reply_id,
			'parent_id' => (int) $parent->comment_ID,
			'comment'   => $reply ? self::describe( $reply ) : null,
		);
	}

	/**
	 * Load a comment and confirm the connected user may moderate it.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $comment_id Raw comment id.
	 * @return \WP_Comment|\WP_Error
	 */
	private static function require_comment( $comment_id ) {
		$comment_id = absint( $comment_id );
		$comment    = $comment_id ? get_comment( $comment_id ) : null;

		if ( ! $comment ) {
			return new \WP_Error( 'sokket_comment_not_found', __( 'Comment not found.', 'sokket-site-connector-for-mcp' ) );
		}

		$policy = PostTypePolicy::check_read( get_post_type( (int) $comment->comment_post_ID ) );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}

		if ( ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
			return new \WP_Error( 'sokket_comment_forbidden', __( 'You are not allowed to moderate this comment.', 'sokket-site-connector-for-mcp' ) );
		}

		return $comment;
	}

	/**
	 * Build the response shape for one comment.
	 *
	 * @since 1.1.0
	 *
	 * @param \WP_Comment $comment Comment.
	 * @return array
	 */
	private static function describe( $comment ) {
		if ( ! $comment instanceof \WP_Comment ) {
			return array();
		}

		return array(
			'id'           => (int) $comment->comment_ID,
			'post_id'      => (int) $comment->comment_post_ID,
			'post_title'   => get_the_title( (int) $comment->comment_post_ID ),
			'parent_id'    => (int) $comment->comment_parent,
			'author'       => $comment->comment_author,
			'author_email' => $comment->comment_author_email,
			'author_url'   => $comment->comment_author_url,
			'user_id'      => (int) $comment->user_id,
			'status'       => wp_get_comment_status( $comment ),
			'type'         => $comment->comment_type,
			'date'         => $comment->comment_date_gmt,
			'content'      => $comment->comment_content,
			'link'         => get_comment_link( $comment ),
		);
	}
}
