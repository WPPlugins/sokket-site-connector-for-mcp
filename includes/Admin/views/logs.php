<?php
/**
 * Logs page: the audit log of tool calls.
 *
 * @package SOKKET
 *
 * @var array[] $audit_rows Recent audit entries, newest first.
 * @var array[] $token_rows Token table rows, for labelling the connection.
 * @var array   $change_ids Activity log id => change id.
 */

defined( 'ABSPATH' ) || exit;

$sokket_token_labels = array();

foreach ( $token_rows as $sokket_token_row ) {
	$sokket_token_labels[ (int) $sokket_token_row['id'] ] = $sokket_token_row['label'];
}

/** This filter is documented in includes/Audit/AuditLog.php */
$sokket_max_rows = max( 10, (int) apply_filters( 'sokket_audit_max_rows', 500 ) );
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'Activity', 'sokket-site-connector-for-mcp' ); ?></h2>
	<p class="description">
		<?php
		printf(
			/* translators: %d: number of entries kept. */
			esc_html__( 'Every tool call made over MCP: who made it, which tool, the outcome, and the object it acted on. Tool arguments are never stored in this log. The newest %d entries are kept.', 'sokket-site-connector-for-mcp' ),
			(int) $sokket_max_rows
		);
		?>
	</p>

	<?php if ( empty( $audit_rows ) ) : ?>
		<p><?php esc_html_e( 'No tool calls recorded yet.', 'sokket-site-connector-for-mcp' ); ?></p>
	<?php else : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'User', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Connection', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Tool', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Outcome', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Object', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Changes', 'sokket-site-connector-for-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $audit_rows as $sokket_row ) : ?>
					<?php
					$sokket_user      = get_userdata( (int) $sokket_row['user_id'] );
					$sokket_token_id  = (int) $sokket_row['token_id'];
					$sokket_object_id = (int) $sokket_row['object_id'];
					$sokket_edit_link = $sokket_object_id ? get_edit_post_link( $sokket_object_id, 'raw' ) : '';
					?>
					<tr>
						<td><?php echo esc_html( $sokket_row['created_at'] ); ?></td>
						<td><?php echo esc_html( $sokket_user ? $sokket_user->user_login : '—' ); ?></td>
						<td>
							<?php
							if ( $sokket_token_id && isset( $sokket_token_labels[ $sokket_token_id ] ) ) {
								echo esc_html( $sokket_token_labels[ $sokket_token_id ] );
							} elseif ( $sokket_token_id ) {
								/* translators: %d: token id. */
								echo esc_html( sprintf( __( 'Deleted token #%d', 'sokket-site-connector-for-mcp' ), $sokket_token_id ) );
							} else {
								esc_html_e( 'OAuth or Application Password', 'sokket-site-connector-for-mcp' );
							}
							?>
						</td>
						<td><code><?php echo esc_html( $sokket_row['tool_name'] ); ?></code></td>
						<td>
							<span class="sokket-outcome sokket-outcome-<?php echo esc_attr( $sokket_row['outcome'] ); ?>">
								<?php echo esc_html( $sokket_row['outcome'] ); ?>
							</span>
						</td>
						<td>
							<?php if ( $sokket_edit_link ) : ?>
								<a href="<?php echo esc_url( $sokket_edit_link ); ?>">#<?php echo esc_html( (string) $sokket_object_id ); ?></a>
							<?php elseif ( $sokket_object_id ) : ?>
								#<?php echo esc_html( (string) $sokket_object_id ); ?>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
						<td>
							<?php if ( isset( $change_ids[ (int) $sokket_row['id'] ] ) ) : ?>
								<a href="<?php echo esc_url( \SOKKET\Admin\ChangeView::url( $change_ids[ (int) $sokket_row['id'] ] ) ); ?>"><?php esc_html_e( 'View or revert', 'sokket-site-connector-for-mcp' ); ?></a>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
			<?php wp_nonce_field( 'sokket_clear_audit' ); ?>
			<input type="hidden" name="action" value="sokket_clear_audit" />
			<?php submit_button( __( 'Clear logs', 'sokket-site-connector-for-mcp' ), 'delete', 'submit', false ); ?>
			<span class="description"><?php esc_html_e( 'This also clears the change history, so earlier changes can no longer be reverted.', 'sokket-site-connector-for-mcp' ); ?></span>
		</form>
	<?php endif; ?>
</div>
