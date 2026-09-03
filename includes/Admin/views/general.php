<?php
/**
 * General tab: server status, endpoint, activity log.
 *
 * @package SOKKET
 *
 * @var string  $endpoint_url  MCP endpoint URL.
 * @var bool    $is_enabled    Whether the server is enabled.
 * @var bool    $oauth_enabled Whether OAuth authorization is offered.
 * @var array[] $audit_rows    Recent audit entries.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'Server status', 'sokket-site-connector-for-mcp' ); ?></h2>

	<p>
		<span class="sokket-status <?php echo $is_enabled ? 'sokket-status-on' : 'sokket-status-off'; ?>">
			<?php $is_enabled ? esc_html_e( 'Enabled', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'Disabled', 'sokket-site-connector-for-mcp' ); ?>
		</span>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_save_settings' ); ?>
		<input type="hidden" name="action" value="sokket_save_settings" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="sokket_enabled"><?php esc_html_e( 'Enable MCP server', 'sokket-site-connector-for-mcp' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" id="sokket_enabled" name="sokket_enabled" value="1" <?php checked( $is_enabled ); ?> />
						<?php esc_html_e( 'Accept authenticated MCP connections on this site', 'sokket-site-connector-for-mcp' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'While disabled, every request to the endpoint is rejected before it is parsed.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sokket_oauth_enabled"><?php esc_html_e( 'Enable OAuth 2.1', 'sokket-site-connector-for-mcp' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" id="sokket_oauth_enabled" name="sokket_oauth_enabled" value="1" <?php checked( $oauth_enabled ); ?> />
						<?php esc_html_e( 'Let clients connect with the endpoint URL alone, approved by sign-in', 'sokket-site-connector-for-mcp' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Required by connector interfaces that have no field for a bearer token, such as Claude Desktop. Manually issued tokens keep working either way.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Endpoint URL', 'sokket-site-connector-for-mcp' ); ?></th>
				<td>
					<code id="sokket-endpoint" class="sokket-code"><?php echo esc_html( $endpoint_url ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-endpoint">
						<?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?>
					</button>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Test connection', 'sokket-site-connector-for-mcp' ); ?></th>
				<td>
					<button type="button" class="button" id="sokket-test" <?php disabled( ! $is_enabled ); ?>>
						<?php esc_html_e( 'Test connection', 'sokket-site-connector-for-mcp' ); ?>
					</button>
					<span id="sokket-test-result" role="status"></span>
					<p class="description">
						<?php esc_html_e( 'Sends an MCP handshake to your own endpoint from this browser and reports the result.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save changes', 'sokket-site-connector-for-mcp' ) ); ?>
	</form>
</div>

<div class="sokket-section">
	<h2><?php esc_html_e( 'Recent activity', 'sokket-site-connector-for-mcp' ); ?></h2>

	<?php if ( empty( $audit_rows ) ) : ?>
		<p><?php esc_html_e( 'No tool calls recorded yet.', 'sokket-site-connector-for-mcp' ); ?></p>
	<?php else : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'User', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Tool', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Outcome', 'sokket-site-connector-for-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $audit_rows as $sokket_row ) : ?>
					<?php $sokket_user = get_userdata( (int) $sokket_row['user_id'] ); ?>
					<tr>
						<td><?php echo esc_html( $sokket_row['created_at'] ); ?></td>
						<td><?php echo esc_html( $sokket_user ? $sokket_user->user_login : '—' ); ?></td>
						<td><code><?php echo esc_html( $sokket_row['tool_name'] ); ?></code></td>
						<td>
							<span class="sokket-outcome sokket-outcome-<?php echo esc_attr( $sokket_row['outcome'] ); ?>">
								<?php echo esc_html( $sokket_row['outcome'] ); ?>
							</span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
			<?php wp_nonce_field( 'sokket_clear_audit' ); ?>
			<input type="hidden" name="action" value="sokket_clear_audit" />
			<?php submit_button( __( 'Clear activity log', 'sokket-site-connector-for-mcp' ), 'delete', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</div>
