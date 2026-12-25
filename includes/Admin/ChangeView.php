<?php
/**
 * Display helpers for the change history.
 *
 * @package SOKKET
 */

namespace SOKKET\Admin;

use SOKKET\History\Snapshot;
use SOKKET\Tools\HistoryTools;

defined( 'ABSPATH' ) || exit;

/**
 * Turns recorded changes into text for the Changes tab.
 *
 * @since 1.7.0
 */
final class ChangeView {

	/**
	 * Longest value shown, in characters.
	 */
	const MAX_LENGTH = 100000;

	/**
	 * URL of the Changes tab, or of one change.
	 *
	 * @since 1.7.0
	 *
	 * @param int $id Change id, 0 for the list.
	 * @return string
	 */
	public static function url( $id = 0 ) {
		$args = array(
			'page' => Admin::LOGS_SLUG,
			'tab'  => 'changes',
		);

		if ( $id ) {
			$args['change'] = $id;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Print the revert button of a change.
	 *
	 * @since 1.7.0
	 *
	 * @param int  $id    Change id.
	 * @param bool $force Whether it overwrites later edits.
	 * @param bool $small Whether to use the small button.
	 * @return void
	 */
	public static function revert_form( $id, $force = false, $small = false ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
			<?php wp_nonce_field( 'sokket_revert_change_' . $id, '_wpnonce', true ); ?>
			<input type="hidden" name="action" value="sokket_revert_change" />
			<input type="hidden" name="sokket_change" value="<?php echo esc_attr( (string) $id ); ?>" />
			<?php if ( $force ) : ?>
				<input type="hidden" name="sokket_force" value="1" />
			<?php endif; ?>
			<button type="submit" class="button <?php echo $small ? 'button-small' : 'button-primary'; ?>">
				<?php $force ? esc_html_e( 'Revert anyway', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'Revert', 'sokket-site-connector-for-mcp' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Name of a connection.
	 *
	 * @since 1.7.0
	 *
	 * @param string $key    Connection key.
	 * @param array  $labels Known names.
	 * @return string
	 */
	public static function connection( $key, array $labels ) {
		if ( 'admin' === $key ) {
			return __( 'WordPress admin', 'sokket-site-connector-for-mcp' );
		}

		return isset( $labels[ $key ] ) ? $labels[ $key ] : __( 'Deleted connection', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * Names of all connections, for the filter.
	 *
	 * @since 1.7.0
	 *
	 * @param array[] $tokens  Token rows.
	 * @param array[] $clients OAuth client rows.
	 * @param array[] $keys    Connection keys found in the history.
	 * @return array Connection key => name.
	 */
	public static function connection_labels( array $tokens, array $clients, array $keys ) {
		$names = wp_list_pluck( $clients, 'client_name', 'client_id' );
		$found = array();

		foreach ( $tokens as $token ) {
			$names[ 'token:' . $token['id'] ] = $token['label'];
		}

		foreach ( $keys as $key ) {
			list( $type, $id, $user_id ) = array_pad( explode( ':', $key, 3 ), 3, '' );

			if ( 'token' === $type ) {
				/* translators: %d: token id. */
				$found[ $key ] = isset( $names[ $key ] ) ? $names[ $key ] : sprintf( __( 'Deleted token #%d', 'sokket-site-connector-for-mcp' ), $id );
			} elseif ( 'oauth' === $type ) {
				$found[ $key ] = ( isset( $names[ $id ] ) ? $names[ $id ] : __( 'Deleted OAuth client', 'sokket-site-connector-for-mcp' ) ) . self::user( $user_id );
			} elseif ( 'app' === $type ) {
				$found[ $key ] = __( 'Application Password', 'sokket-site-connector-for-mcp' ) . self::user( $id );
			} else {
				$found[ $key ] = self::connection( $key, array() );
			}
		}

		return $found;
	}

	/**
	 * User name in brackets.
	 *
	 * @param string $user_id User id.
	 * @return string
	 */
	private static function user( $user_id ) {
		$user = get_userdata( (int) $user_id );

		return $user ? ' (' . $user->user_login . ')' : '';
	}

	/**
	 * One line about a change.
	 *
	 * @since 1.7.0
	 *
	 * @param array $change Change.
	 * @return string
	 */
	public static function summary( array $change ) {
		$lines = array_map( array( __CLASS__, 'describe' ), array_slice( $change['objects'], 0, 2 ) );
		$more  = count( $change['objects'] ) - count( $lines );

		if ( $more > 0 ) {
			/* translators: %d: number of further objects. */
			$lines[] = sprintf( _n( 'and %d more', 'and %d more', $more, 'sokket-site-connector-for-mcp' ), $more );
		}

		return implode( ', ', $lines );
	}

	/**
	 * What happened to one object, for example "Updated page: About #12".
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object.
	 * @return string
	 */
	public static function describe( array $item ) {
		$actions = array(
			/* translators: 1: kind of object, 2: name. */
			'created'  => __( 'Created %1$s: %2$s', 'sokket-site-connector-for-mcp' ),
			/* translators: 1: kind of object, 2: name. */
			'deleted'  => __( 'Deleted %1$s: %2$s', 'sokket-site-connector-for-mcp' ),
			/* translators: 1: kind of object, 2: name. */
			'trashed'  => __( 'Moved %1$s to the trash: %2$s', 'sokket-site-connector-for-mcp' ),
			/* translators: 1: kind of object, 2: name. */
			'restored' => __( 'Restored %1$s from the trash: %2$s', 'sokket-site-connector-for-mcp' ),
			/* translators: 1: kind of object, 2: name. */
			'updated'  => __( 'Updated %1$s: %2$s', 'sokket-site-connector-for-mcp' ),
		);

		$name = $item['label'];

		if ( 'option' !== $item['type'] && '#' . $item['id'] !== $name ) {
			$name .= ' #' . $item['id'];
		}

		return sprintf( $actions[ HistoryTools::action( $item ) ], self::kind( $item ), $name );
	}

	/**
	 * Readable kind of an object.
	 *
	 * @param array $item Recorded object.
	 * @return string
	 */
	private static function kind( array $item ) {
		if ( 'post' === $item['type'] ) {
			$type = get_post_type_object( $item['kind'] );

			return $type ? $type->labels->singular_name : $item['kind'];
		}

		if ( 'term' === $item['type'] ) {
			$taxonomy = get_taxonomy( $item['kind'] );

			return $taxonomy ? $taxonomy->labels->singular_name : $item['kind'];
		}

		$kinds = array(
			'option'       => __( 'setting', 'sokket-site-connector-for-mcp' ),
			'comment'      => __( 'comment', 'sokket-site-connector-for-mcp' ),
			'wc_attribute' => __( 'product attribute', 'sokket-site-connector-for-mcp' ),
		);

		return isset( $kinds[ $item['type'] ] ) ? $kinds[ $item['type'] ] : $item['type'];
	}

	/**
	 * What reverting does to an object the change created.
	 *
	 * @since 1.7.0
	 *
	 * @param array $item Recorded object.
	 * @return string
	 */
	public static function created_note( array $item ) {
		if ( 'attachment' === $item['kind'] ) {
			return __( 'Uploaded by this change. Reverting deletes the file for good.', 'sokket-site-connector-for-mcp' );
		}

		return in_array( $item['type'], array( 'post', 'comment' ), true ) && ! in_array( $item['kind'], Snapshot::DELETE_CREATED, true )
			? __( 'Created by this change. Reverting moves it to the trash.', 'sokket-site-connector-for-mcp' )
			: __( 'Created by this change. Reverting deletes it.', 'sokket-site-connector-for-mcp' );
	}

	/**
	 * Readable name of a field.
	 *
	 * @since 1.7.0
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	public static function field( $field ) {
		$names = array(
			'post_title'     => __( 'Title', 'sokket-site-connector-for-mcp' ),
			'post_content'   => __( 'Content', 'sokket-site-connector-for-mcp' ),
			'post_excerpt'   => __( 'Excerpt', 'sokket-site-connector-for-mcp' ),
			'post_status'    => __( 'Status', 'sokket-site-connector-for-mcp' ),
			'post_name'      => __( 'Slug', 'sokket-site-connector-for-mcp' ),
			'post_date'      => __( 'Date', 'sokket-site-connector-for-mcp' ),
			'post_date_gmt'  => __( 'Date (UTC)', 'sokket-site-connector-for-mcp' ),
			'post_author'    => __( 'Author', 'sokket-site-connector-for-mcp' ),
			'post_parent'    => __( 'Parent', 'sokket-site-connector-for-mcp' ),
			'post_password'  => __( 'Password', 'sokket-site-connector-for-mcp' ),
			'comment_status' => __( 'Comments allowed', 'sokket-site-connector-for-mcp' ),
			'menu_order'     => __( 'Order', 'sokket-site-connector-for-mcp' ),
			'name'           => __( 'Name', 'sokket-site-connector-for-mcp' ),
			'slug'           => __( 'Slug', 'sokket-site-connector-for-mcp' ),
			'description'    => __( 'Description', 'sokket-site-connector-for-mcp' ),
			'parent'         => __( 'Parent', 'sokket-site-connector-for-mcp' ),
			'status'         => __( 'Status', 'sokket-site-connector-for-mcp' ),
			'value'          => __( 'Value', 'sokket-site-connector-for-mcp' ),
			'deleted'        => __( 'it was deleted', 'sokket-site-connector-for-mcp' ),
			'exists'         => __( 'it exists again', 'sokket-site-connector-for-mcp' ),
		);

		if ( 0 === strpos( $field, 'terms:' ) ) {
			$taxonomy = get_taxonomy( substr( $field, 6 ) );

			return $taxonomy ? $taxonomy->labels->name : substr( $field, 6 );
		}

		if ( 0 === strpos( $field, 'meta:' ) ) {
			/* translators: %s: meta key. */
			return sprintf( __( 'Custom field %s', 'sokket-site-connector-for-mcp' ), substr( $field, 5 ) );
		}

		return isset( $names[ $field ] ) ? $names[ $field ] : $field;
	}

	/**
	 * Old and new value of a field, side by side.
	 *
	 * @since 1.7.0
	 *
	 * @param string $field Field name.
	 * @param mixed  $was   Old value.
	 * @param mixed  $now   New value.
	 * @return string HTML.
	 */
	public static function diff( $field, $was, $now ) {
		if ( 'post_password' === $field ) {
			return '<p>' . esc_html__( 'The password was changed.', 'sokket-site-connector-for-mcp' ) . '</p>';
		}

		$was = self::text( $field, $was );
		$now = self::text( $field, $now );

		if ( strlen( $was ) > self::MAX_LENGTH || strlen( $now ) > self::MAX_LENGTH ) {
			return '<p>' . esc_html__( 'Too long to compare here. Reverting still works.', 'sokket-site-connector-for-mcp' ) . '</p>';
		}

		$table = wp_text_diff(
			$was,
			$now,
			array(
				'show_split_view' => true,
				'title_left'      => __( 'Before', 'sokket-site-connector-for-mcp' ),
				'title_right'     => __( 'After', 'sokket-site-connector-for-mcp' ),
			)
		);

		return $table ? $table : '<p>' . esc_html__( 'Only spaces or line breaks changed.', 'sokket-site-connector-for-mcp' ) . '</p>';
	}

	/**
	 * Tags a diff table is made of.
	 *
	 * @since 1.7.0
	 * @return array
	 */
	public static function diff_tags() {
		$cell = array(
			'class'   => true,
			'colspan' => true,
			'scope'   => true,
		);

		return array(
			'table'    => array( 'class' => true ),
			'caption'  => array( 'class' => true ),
			'colgroup' => array(),
			'col'      => array( 'class' => true ),
			'thead'    => array(),
			'tbody'    => array(),
			'tr'       => array( 'class' => true ),
			'th'       => $cell,
			'td'       => $cell,
			'del'      => array(),
			'ins'      => array(),
			'p'        => array(),
			'span'     => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	/**
	 * A value as text.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Value.
	 * @return string
	 */
	private static function text( $field, $value ) {
		if ( null === $value ) {
			return '';
		}

		if ( 0 === strpos( $field, 'terms:' ) ) {
			$names = array();

			foreach ( (array) $value as $id ) {
				$term    = get_term( (int) $id );
				$names[] = $term instanceof \WP_Term ? $term->name : '#' . $id;
			}

			return implode( "\n", $names );
		}

		$lines = array();

		foreach ( (array) $value as $part ) {
			$json    = '{' === substr( (string) $part, 0, 1 ) ? json_decode( (string) $part, true ) : null;
			$lines[] = is_array( $json ) ? wp_json_encode( $json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $part;
		}

		return implode( "\n", $lines );
	}
}
