<?php
/**
 * General tab: server status, endpoint, integrations.
 *
 * @package SOKKET
 *
 * @var string  $endpoint_url  MCP endpoint URL.
 * @var bool    $is_enabled    Whether the server is enabled.
 * @var bool    $oauth_enabled Whether OAuth authorization is offered.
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

<div class="sokket-section" id="sokket-integrations">
	<h2><?php esc_html_e( 'Integrations', 'sokket-site-connector-for-mcp' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Extra tools for the plugins active on this site, on by default. Activate a supported plugin (Image Generator, WooCommerce, an SEO plugin, or any plugin that publishes WordPress abilities) and it appears here. Integrations never contact external services: any outbound request made during a tool call is blocked.', 'sokket-site-connector-for-mcp' ); ?>
	</p>

	<?php $sokket_present = \SOKKET\Integrations\Manager::present(); ?>
	<?php if ( empty( $sokket_present ) ) : ?>
		<p><em><?php esc_html_e( 'No supported plugin is active on this site.', 'sokket-site-connector-for-mcp' ); ?></em></p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_save_integrations' ); ?>
		<input type="hidden" name="action" value="sokket_save_integrations" />

		<table class="sokket-integrations" role="presentation">
			<?php foreach ( $sokket_present as $sokket_integration ) : ?>
				<?php
				$sokket_available = $sokket_integration->is_available();
				$sokket_count     = $sokket_available ? count( (array) $sokket_integration->definitions() ) : 0;
				$sokket_field     = 'sokket_integration_' . $sokket_integration->id();
				?>
				<tr>
					<td style="width: 2em;">
						<input type="checkbox" id="<?php echo esc_attr( $sokket_field ); ?>" name="<?php echo esc_attr( $sokket_field ); ?>" value="1" <?php checked( $sokket_integration->is_enabled() ); ?> <?php disabled( ! $sokket_available ); ?> />
					</td>
					<td>
						<label for="<?php echo esc_attr( $sokket_field ); ?>"><strong><?php echo esc_html( $sokket_integration->label() ); ?></strong></label>
						<?php if ( $sokket_count ) : ?>
							<span class="sokket-badge sokket-badge-read">
								<?php
								/* translators: %d: number of tools. */
								echo esc_html( sprintf( _n( 'Adds %d tool', 'Adds %d tools', $sokket_count, 'sokket-site-connector-for-mcp' ), $sokket_count ) );
								?>
							</span>
						<?php endif; ?>
						<span class="description"><?php echo esc_html( $sokket_integration->description() ); ?></span>
						<span class="description"><em><?php echo esc_html( $sokket_integration->state_message() ); ?></em></span>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Personal data', 'sokket-site-connector-for-mcp' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="sokket_sensitive_wildcard" value="1" <?php checked( \SOKKET\Settings::sensitive_wildcard() ); ?> />
						<?php esc_html_e( 'Let OAuth connections and Application Passwords use tools marked “personal data” (such as WooCommerce orders)', 'sokket-site-connector-for-mcp' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Off: those tools are only reachable with a bearer token that has them ticked by name on the Access tab.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save integrations', 'sokket-site-connector-for-mcp' ) ); ?>
	</form>
</div>

<div class="sokket-section" id="sokket-alerts">
	<h2><?php esc_html_e( 'Approval alerts', 'sokket-site-connector-for-mcp' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Waiting calls are always shown on the WordPress dashboard and on every Sokket screen.', 'sokket-site-connector-for-mcp' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_save_alerts' ); ?>
		<input type="hidden" name="action" value="sokket_save_alerts" />
		<?php $sokket_email = \SOKKET\Settings::approval_email(); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Email', 'sokket-site-connector-for-mcp' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="sokket_approval_mail" value="1" <?php checked( '' !== $sokket_email ); ?> />
						<?php esc_html_e( 'Send an email when a call waits for approval', 'sokket-site-connector-for-mcp' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sokket_approval_email"><?php esc_html_e( 'Send it to', 'sokket-site-connector-for-mcp' ); ?></label></th>
				<td>
					<input type="email" id="sokket_approval_email" name="sokket_approval_email" class="regular-text" value="<?php echo esc_attr( '' !== $sokket_email ? $sokket_email : (string) get_option( 'admin_email' ) ); ?>" />
					<p class="description">
						<?php esc_html_e( 'Sent by your own site. It names the tool and links to the review screen, without the content of the call. Several calls in a row send one email.', 'sokket-site-connector-for-mcp' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save alerts', 'sokket-site-connector-for-mcp' ) ); ?>
	</form>
</div>
