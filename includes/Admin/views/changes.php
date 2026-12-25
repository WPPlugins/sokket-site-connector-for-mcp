<?php
/**
 * Changes tab: what tool calls changed, with revert.
 *
 * @package SOKKET
 *
 * @var array[]    $change_rows       Changes on this page, newest first.
 * @var int        $change_total      Number of changes for the filter.
 * @var int        $change_page       Current page.
 * @var int        $change_per_page   Changes per page.
 * @var array|null $change            The change being viewed, if any.
 * @var string     $change_connection Connection filter.
 * @var array      $connection_labels Connection key => name.
 */

use SOKKET\Admin\ChangeView;
use SOKKET\History\ChangeStore;

defined( 'ABSPATH' ) || exit;

if ( null !== $change ) {
	require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/change-detail.php';
	return;
}

$sokket_periods = array(
	60    => __( 'the last hour', 'sokket-site-connector-for-mcp' ),
	1440  => __( 'the last 24 hours', 'sokket-site-connector-for-mcp' ),
	10080 => __( 'the last 7 days', 'sokket-site-connector-for-mcp' ),
);
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'Changes', 'sokket-site-connector-for-mcp' ); ?></h2>
	<p class="description">
		<?php
		printf(
			/* translators: 1: number of changes, 2: number of days. */
			esc_html__( 'What each tool call changed on your site. Old and new values stay in your own database, so changes can be reverted. The newest %1$d changes are kept, for up to %2$d days.', 'sokket-site-connector-for-mcp' ),
			(int) ChangeStore::max_rows(),
			(int) ChangeStore::max_days()
		);
		?>
	</p>

	<?php if ( empty( $change_rows ) && '' === $change_connection ) : ?>
		<p><?php esc_html_e( 'No changes recorded yet. They appear here as soon as a connected agent changes something.', 'sokket-site-connector-for-mcp' ); ?></p>
	<?php else : ?>
		<div class="sokket-changes-bar">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
				<input type="hidden" name="tab" value="changes" />
				<label class="screen-reader-text" for="sokket-connection"><?php esc_html_e( 'Connection', 'sokket-site-connector-for-mcp' ); ?></label>
				<select id="sokket-connection" name="connection">
					<option value=""><?php esc_html_e( 'All connections', 'sokket-site-connector-for-mcp' ); ?></option>
					<?php foreach ( $connection_labels as $sokket_key => $sokket_label ) : ?>
						<option value="<?php echo esc_attr( $sokket_key ); ?>" <?php selected( $change_connection, $sokket_key ); ?>><?php echo esc_html( $sokket_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'sokket-site-connector-for-mcp' ); ?></button>
			</form>

			<?php if ( '' !== $change_connection ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'sokket_revert_recent' ); ?>
					<input type="hidden" name="action" value="sokket_revert_recent" />
					<input type="hidden" name="sokket_connection" value="<?php echo esc_attr( $change_connection ); ?>" />
					<label for="sokket-minutes"><?php esc_html_e( 'Revert everything this connection did in', 'sokket-site-connector-for-mcp' ); ?></label>
					<select id="sokket-minutes" name="sokket_minutes">
						<?php foreach ( $sokket_periods as $sokket_minutes => $sokket_label ) : ?>
							<option value="<?php echo esc_attr( (string) $sokket_minutes ); ?>"><?php echo esc_html( $sokket_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Revert all', 'sokket-site-connector-for-mcp' ); ?></button>
				</form>
			<?php endif; ?>
		</div>

		<?php if ( empty( $change_rows ) ) : ?>
			<p><?php esc_html_e( 'This connection has not changed anything.', 'sokket-site-connector-for-mcp' ); ?></p>
		<?php else : ?>
			<table class="widefat striped sokket-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
						<th><?php esc_html_e( 'Connection', 'sokket-site-connector-for-mcp' ); ?></th>
						<th><?php esc_html_e( 'Tool', 'sokket-site-connector-for-mcp' ); ?></th>
						<th><?php esc_html_e( 'What changed', 'sokket-site-connector-for-mcp' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'sokket-site-connector-for-mcp' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $change_rows as $sokket_change ) : ?>
						<tr>
							<td><?php echo esc_html( $sokket_change['created_at'] ); ?></td>
							<td><?php echo esc_html( ChangeView::connection( $sokket_change['connection'], $connection_labels ) ); ?></td>
							<td><code><?php echo esc_html( $sokket_change['tool'] ); ?></code></td>
							<td><?php echo esc_html( ChangeView::summary( $sokket_change ) ); ?></td>
							<td class="sokket-change-actions">
								<a class="button button-small" href="<?php echo esc_url( ChangeView::url( $sokket_change['id'] ) ); ?>"><?php esc_html_e( 'View changes', 'sokket-site-connector-for-mcp' ); ?></a>
								<?php if ( $sokket_change['reverted_at'] ) : ?>
									<span class="sokket-badge"><?php esc_html_e( 'Reverted', 'sokket-site-connector-for-mcp' ); ?></span>
								<?php else : ?>
									<?php ChangeView::revert_form( $sokket_change['id'], false, true ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$sokket_links = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $change_page,
					'total'   => (int) ceil( $change_total / $change_per_page ),
				)
			);

			if ( $sokket_links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $sokket_links ) . '</div></div>';
			}
			?>
		<?php endif; ?>
	<?php endif; ?>
</div>
