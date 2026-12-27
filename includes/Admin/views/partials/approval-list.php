<?php
/**
 * Calls that wait for a decision.
 *
 * @package SOKKET
 *
 * @var array[] $calls             Waiting calls, oldest first.
 * @var int     $total             Number of waiting calls.
 * @var array   $connection_labels Connection key => name.
 */

use SOKKET\Admin\ChangeView;
use SOKKET\Approvals\Approvals;

defined( 'ABSPATH' ) || exit;
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'Approvals', 'sokket-site-connector-for-mcp' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Calls of tools you set to “Needs approval”. Nothing changes until you approve. A waiting call is stored with everything the agent sent, so that you can check it, and deleted as soon as you decide or when it expires.', 'sokket-site-connector-for-mcp' ); ?>
	</p>

	<?php if ( empty( $calls ) ) : ?>
		<p><?php esc_html_e( 'Nothing is waiting for you.', 'sokket-site-connector-for-mcp' ); ?></p>
		<p>
			<?php
			printf(
				/* translators: 1: link to Settings → Access, 2: link to Connections → OAuth. */
				esc_html__( 'Choose which tools need approval for each token under %1$s, and for each OAuth client under %2$s.', 'sokket-site-connector-for-mcp' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=sokket-settings&tab=access' ) ) . '">' . esc_html__( 'Settings → Access', 'sokket-site-connector-for-mcp' ) . '</a>',
				'<a href="' . esc_url( admin_url( 'admin.php?page=sokket-connections&tab=oauth' ) ) . '">' . esc_html__( 'Connections → OAuth', 'sokket-site-connector-for-mcp' ) . '</a>'
			);
			?>
		</p>
	<?php else : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Tool', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Asked (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Connection', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Runs as', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Expires (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'sokket-site-connector-for-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $calls as $sokket_call ) : ?>
					<?php $sokket_user = get_userdata( $sokket_call['user_id'] ); ?>
					<tr>
						<td><a href="<?php echo esc_url( Approvals::url( $sokket_call['id'] ) ); ?>"><code><?php echo esc_html( $sokket_call['tool'] ); ?></code></a></td>
						<td><?php echo esc_html( $sokket_call['created_at'] ); ?></td>
						<td><?php echo esc_html( ChangeView::connection( $sokket_call['connection'], $connection_labels ) ); ?></td>
						<td><?php echo esc_html( $sokket_user ? $sokket_user->user_login : '—' ); ?></td>
						<td><?php echo esc_html( $sokket_call['expires_at'] ); ?></td>
						<td><a class="button button-small" href="<?php echo esc_url( Approvals::url( $sokket_call['id'] ) ); ?>"><?php esc_html_e( 'Review', 'sokket-site-connector-for-mcp' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $total > count( $calls ) ) : ?>
			<p class="description">
				<?php
				/* translators: 1: number of calls shown, 2: number of waiting calls. */
				echo esc_html( sprintf( __( 'The oldest %1$d of %2$d waiting calls are shown.', 'sokket-site-connector-for-mcp' ), count( $calls ), $total ) );
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</div>
