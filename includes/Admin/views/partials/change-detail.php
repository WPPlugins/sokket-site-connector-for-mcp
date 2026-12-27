<?php
/**
 * One change: every field before and after, with revert.
 *
 * @package SOKKET
 *
 * @var array $change            The change being viewed.
 * @var array $connection_labels Connection key => name.
 */

use SOKKET\Admin\ChangeView;
use SOKKET\History\Reverter;

defined( 'ABSPATH' ) || exit;

$sokket_user      = get_userdata( $change['user_id'] );
$sokket_blocker   = Reverter::blocker( $change );
$sokket_conflicts = $change['reverted_at'] || '' !== $sokket_blocker ? array() : Reverter::conflicts( $change );
$sokket_final     = false;

foreach ( $sokket_conflicts as $sokket_fields ) {
	$sokket_final = $sokket_final || array_intersect( $sokket_fields, array( 'deleted', 'exists' ) );
}
?>
<div class="sokket-section">
	<p><a href="<?php echo esc_url( ChangeView::url() ); ?>">&larr; <?php esc_html_e( 'All changes', 'sokket-site-connector-for-mcp' ); ?></a></p>
	<h2>
		<?php
		/* translators: %d: change id. */
		echo esc_html( sprintf( __( 'Change #%d', 'sokket-site-connector-for-mcp' ), $change['id'] ) );
		?>
	</h2>
	<p class="description">
		<?php
		printf(
			/* translators: 1: tool name, 2: connection name, 3: user name, 4: date and time. */
			esc_html__( '%1$s, called through %2$s as %3$s on %4$s UTC.', 'sokket-site-connector-for-mcp' ),
			'<code>' . esc_html( $change['tool'] ) . '</code>',
			esc_html( ChangeView::connection( $change['connection'], $connection_labels ) ),
			esc_html( $sokket_user ? $sokket_user->user_login : '—' ),
			esc_html( $change['created_at'] )
		);

		$sokket_approver = $change['approved_by'] ? get_userdata( $change['approved_by'] ) : null;

		if ( $sokket_approver ) {
			/* translators: %s: user name. */
			echo ' ' . esc_html( sprintf( __( 'Approved by %s.', 'sokket-site-connector-for-mcp' ), $sokket_approver->user_login ) );
		}
		?>
	</p>

	<?php if ( $change['reverted_at'] ) : ?>
		<?php $sokket_by = get_userdata( $change['reverted_by'] ); ?>
		<p>
			<span class="sokket-badge"><?php esc_html_e( 'Reverted', 'sokket-site-connector-for-mcp' ); ?></span>
			<?php
			/* translators: 1: date and time, 2: user name. */
			echo esc_html( sprintf( __( 'On %1$s UTC by %2$s.', 'sokket-site-connector-for-mcp' ), $change['reverted_at'], $sokket_by ? $sokket_by->user_login : '—' ) );
			?>
		</p>
	<?php elseif ( '' !== $sokket_blocker ) : ?>
		<p><?php echo esc_html( $sokket_blocker ); ?></p>
	<?php elseif ( $sokket_conflicts ) : ?>
		<div class="sokket-conflict">
			<p>
				<strong><?php esc_html_e( 'Something was edited after this change:', 'sokket-site-connector-for-mcp' ); ?></strong>
			</p>
			<ul>
				<?php foreach ( $sokket_conflicts as $sokket_name => $sokket_fields ) : ?>
					<li><?php echo esc_html( $sokket_name . ': ' . implode( ', ', array_map( array( ChangeView::class, 'field' ), $sokket_fields ) ) ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $sokket_final ) : ?>
				<p><?php esc_html_e( 'This change can no longer be reverted.', 'sokket-site-connector-for-mcp' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Reverting overwrites those edits with the old values shown below.', 'sokket-site-connector-for-mcp' ); ?></p>
				<?php ChangeView::revert_form( $change['id'], true ); ?>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<?php ChangeView::revert_form( $change['id'] ); ?>
	<?php endif; ?>
</div>

<?php foreach ( $change['objects'] as $sokket_item ) : ?>
	<div class="sokket-section sokket-change">
		<h3>
			<?php echo esc_html( ChangeView::describe( $sokket_item ) ); ?>
			<?php $sokket_link = 'post' === $sokket_item['type'] ? get_edit_post_link( $sokket_item['id'], 'raw' ) : ''; ?>
			<?php if ( $sokket_link ) : ?>
				<a class="sokket-change__edit" href="<?php echo esc_url( $sokket_link ); ?>"><?php esc_html_e( 'Edit', 'sokket-site-connector-for-mcp' ); ?></a>
			<?php endif; ?>
		</h3>

		<?php if ( null === $sokket_item['before'] ) : ?>
			<p><?php echo esc_html( ChangeView::created_note( $sokket_item ) ); ?></p>
		<?php elseif ( null === $sokket_item['after'] ) : ?>
			<p>
				<?php esc_html_e( 'Deleted. Reverting brings it back with its old id.', 'sokket-site-connector-for-mcp' ); ?>
				<?php if ( 'post' === $sokket_item['type'] ) : ?>
					<?php esc_html_e( 'Its comments and revisions are not kept.', 'sokket-site-connector-for-mcp' ); ?>
				<?php endif; ?>
			</p>
		<?php else : ?>
			<?php foreach ( $sokket_item['after'] as $sokket_field => $sokket_new ) : ?>
				<h4><?php echo esc_html( ChangeView::field( $sokket_field ) ); ?></h4>
				<div class="sokket-diff">
					<?php echo wp_kses( ChangeView::diff( $sokket_field, $sokket_item['before'][ $sokket_field ], $sokket_new ), ChangeView::diff_tags() ); ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
<?php endforeach; ?>
