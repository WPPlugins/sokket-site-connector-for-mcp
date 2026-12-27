<?php
/**
 * OAuth tab: discovery status, registered clients, live connections.
 *
 * @package SOKKET
 *
 * @var string     $endpoint_url    MCP endpoint URL.
 * @var bool       $oauth_enabled   Whether OAuth authorization is offered.
 * @var array[]    $oauth_clients   Registered OAuth clients.
 * @var array[]    $oauth_grants    Active connections.
 * @var string     $oauth_metadata  Protected resource metadata URL.
 * @var string     $oauth_authorize Authorization endpoint URL.
 * @var array|bool $new_client      Just-created client, if any.
 * @var array|null $edit_client     Client whose permissions are being edited, if any.
 */

use SOKKET\Admin\Admin;

defined( 'ABSPATH' ) || exit;

if ( null !== $edit_client ) {
	require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/client-modes.php';
	return;
}
?>
<div class="sokket-section">
	<h2><?php esc_html_e( 'OAuth 2.1', 'sokket-site-connector-for-mcp' ); ?></h2>

	<p>
		<span class="sokket-status <?php echo $oauth_enabled ? 'sokket-status-on' : 'sokket-status-off'; ?>">
			<?php $oauth_enabled ? esc_html_e( 'Enabled', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'Disabled', 'sokket-site-connector-for-mcp' ); ?>
		</span>
	</p>

	<?php if ( ! $oauth_enabled ) : ?>
		<p>
			<?php
			printf(
				/* translators: %s: link to the General tab. */
				esc_html__( 'Turn OAuth on from the %s tab. Until then the discovery documents return 404 and connector interfaces cannot configure themselves.', 'sokket-site-connector-for-mcp' ),
				'<a href="' . esc_url(
					add_query_arg(
						array(
							'page' => \SOKKET\Admin\Admin::page_for_tab( 'general' ),
							'tab'  => 'general',
						),
						admin_url( 'admin.php' )
					)
				) . '">' . esc_html__( 'General', 'sokket-site-connector-for-mcp' ) . '</a>'
			);
			?>
		</p>
	<?php else : ?>
		<p><?php esc_html_e( 'Clients discover everything they need from the endpoint URL. Each connection is approved by a signed-in user, acts as that user, and can be revoked below.', 'sokket-site-connector-for-mcp' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Endpoint URL', 'sokket-site-connector-for-mcp' ); ?></th>
				<td><code id="sokket-oauth-endpoint" class="sokket-code"><?php echo esc_html( $endpoint_url ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-oauth-endpoint"><?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?></button>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Discovery document', 'sokket-site-connector-for-mcp' ); ?></th>
				<td><code id="sokket-oauth-metadata" class="sokket-code"><?php echo esc_html( $oauth_metadata ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-oauth-metadata"><?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?></button>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Authorization endpoint', 'sokket-site-connector-for-mcp' ); ?></th>
				<td><code id="sokket-oauth-authorize" class="sokket-code"><?php echo esc_html( $oauth_authorize ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-oauth-authorize"><?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?></button>
				</td>
			</tr>
		</table>
	<?php endif; ?>
</div>

<?php if ( is_array( $new_client ) && ! empty( $new_client['client_secret'] ) ) : ?>
	<div class="sokket-section sokket-new-token">
		<h2><?php esc_html_e( 'Client credentials', 'sokket-site-connector-for-mcp' ); ?></h2>
		<p><?php esc_html_e( 'Copy the secret now. It is stored only as a hash and cannot be shown again.', 'sokket-site-connector-for-mcp' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Client ID', 'sokket-site-connector-for-mcp' ); ?></th>
				<td><code id="sokket-new-client-id" class="sokket-code"><?php echo esc_html( $new_client['client_id'] ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-new-client-id"><?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?></button>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Client secret', 'sokket-site-connector-for-mcp' ); ?></th>
				<td><code id="sokket-new-client-secret" class="sokket-code"><?php echo esc_html( $new_client['client_secret'] ); ?></code>
					<button type="button" class="button sokket-copy" data-copy-target="sokket-new-client-secret"><?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?></button>
				</td>
			</tr>
		</table>
	</div>
<?php endif; ?>

<div class="sokket-section">
	<h2><?php esc_html_e( 'Active connections', 'sokket-site-connector-for-mcp' ); ?></h2>

	<?php if ( empty( $oauth_grants ) ) : ?>
		<p><?php esc_html_e( 'No client has been authorized yet.', 'sokket-site-connector-for-mcp' ); ?></p>
	<?php else : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Client', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'User', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Access', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Approved (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Last used', 'sokket-site-connector-for-mcp' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $oauth_grants as $sokket_grant ) : ?>
					<?php
					$sokket_user   = get_userdata( (int) $sokket_grant['user_id'] );
					$sokket_client = null;

					foreach ( $oauth_clients as $sokket_candidate ) {
						if ( $sokket_candidate['client_id'] === $sokket_grant['client_id'] ) {
							$sokket_client = $sokket_candidate;
							break;
						}
					}
					?>
					<tr>
						<td><?php echo esc_html( $sokket_client ? $sokket_client['client_name'] : $sokket_grant['client_id'] ); ?></td>
						<td><?php echo esc_html( $sokket_user ? $sokket_user->user_login : '—' ); ?></td>
						<td>
							<?php if ( ! empty( $sokket_grant['read_only'] ) ) : ?>
								<span class="sokket-badge"><?php esc_html_e( 'Read-only', 'sokket-site-connector-for-mcp' ); ?></span>
							<?php else : ?>
								<span class="sokket-badge sokket-badge-write"><?php esc_html_e( 'Full access', 'sokket-site-connector-for-mcp' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $sokket_grant['created_at'] ); ?></td>
						<td><?php echo esc_html( $sokket_grant['last_used_at'] ? $sokket_grant['last_used_at'] : '—' ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
								<?php wp_nonce_field( 'sokket_revoke_oauth_grant' ); ?>
								<input type="hidden" name="action" value="sokket_revoke_oauth_grant" />
								<input type="hidden" name="sokket_user" value="<?php echo esc_attr( $sokket_grant['user_id'] ); ?>" />
								<input type="hidden" name="sokket_client_id" value="<?php echo esc_attr( $sokket_grant['client_id'] ); ?>" />
								<button type="submit" class="button-link delete"><?php esc_html_e( 'Revoke', 'sokket-site-connector-for-mcp' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>

<div class="sokket-section">
	<h2><?php esc_html_e( 'Registered clients', 'sokket-site-connector-for-mcp' ); ?></h2>

	<p><?php esc_html_e( 'Clients that discover this site register themselves automatically. Add one by hand only for an interface that asks you to paste a client ID and secret.', 'sokket-site-connector-for-mcp' ); ?></p>

	<?php if ( ! empty( $oauth_clients ) ) : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Client ID', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Redirect URIs', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Origin', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Last used', 'sokket-site-connector-for-mcp' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $oauth_clients as $sokket_client_row ) : ?>
					<?php
					$sokket_uris = json_decode( (string) $sokket_client_row['redirect_uris'], true );
					$sokket_uris = is_array( $sokket_uris ) ? $sokket_uris : array();
					?>
					<tr>
						<td><strong><?php echo esc_html( $sokket_client_row['client_name'] ); ?></strong></td>
						<td><code><?php echo esc_html( $sokket_client_row['client_id'] ); ?></code></td>
						<td>
							<?php foreach ( $sokket_uris as $sokket_uri ) : ?>
								<code class="sokket-uri"><?php echo esc_html( $sokket_uri ); ?></code><br />
							<?php endforeach; ?>
						</td>
						<td>
							<?php if ( (int) $sokket_client_row['created_by'] > 0 ) : ?>
								<?php esc_html_e( 'Added by admin', 'sokket-site-connector-for-mcp' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'Self-registered', 'sokket-site-connector-for-mcp' ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $sokket_client_row['last_used_at'] ? $sokket_client_row['last_used_at'] : '—' ); ?></td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::CONNECTIONS_SLUG . '&tab=oauth&edit_client=' . (int) $sokket_client_row['id'] ) ); ?>"><?php esc_html_e( 'Permissions', 'sokket-site-connector-for-mcp' ); ?></a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
								<?php wp_nonce_field( 'sokket_delete_oauth_client' ); ?>
								<input type="hidden" name="action" value="sokket_delete_oauth_client" />
								<input type="hidden" name="sokket_client" value="<?php echo esc_attr( $sokket_client_row['id'] ); ?>" />
								<button type="submit" class="button-link delete"><?php esc_html_e( 'Delete', 'sokket-site-connector-for-mcp' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Add a client manually', 'sokket-site-connector-for-mcp' ); ?></h3>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_create_oauth_client' ); ?>
		<input type="hidden" name="action" value="sokket_create_oauth_client" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="sokket_client_name"><?php esc_html_e( 'Name', 'sokket-site-connector-for-mcp' ); ?></label>
				</th>
				<td>
					<input type="text" id="sokket_client_name" name="sokket_client_name" class="regular-text"
						placeholder="<?php esc_attr_e( 'e.g. Claude Desktop', 'sokket-site-connector-for-mcp' ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sokket_redirect_uris"><?php esc_html_e( 'Redirect URIs', 'sokket-site-connector-for-mcp' ); ?></label>
				</th>
				<td>
					<textarea id="sokket_redirect_uris" name="sokket_redirect_uris" rows="3" class="large-text code"
						placeholder="https://claude.ai/api/mcp/auth_callback"></textarea>
					<p class="description">
						<?php esc_html_e( 'One per line, matched exactly. HTTPS only, except on localhost.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Client secret', 'sokket-site-connector-for-mcp' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="sokket_confidential" value="1" />
						<?php esc_html_e( 'Issue a client secret', 'sokket-site-connector-for-mcp' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Only for interfaces that ask for one. Apps that cannot keep a secret should rely on PKCE instead.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Create client', 'sokket-site-connector-for-mcp' ) ); ?>
	</form>
</div>
