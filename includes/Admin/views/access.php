<?php
/**
 * Access tab: token management.
 *
 * @package SOKKET
 *
 * @var array[]    $tools      Registered tool definitions.
 * @var array[]    $token_rows Token table rows.
 * @var string     $new_token  One-time plaintext token, if just created.
 * @var array|null $edit_token Token row being edited, if any.
 */

defined( 'ABSPATH' ) || exit;

use SOKKET\Admin\Admin;
use SOKKET\Auth\TokenManager;
?>

<?php if ( '' !== $new_token ) : ?>
	<div class="sokket-section sokket-new-token">
		<h2><?php esc_html_e( 'Your new token', 'sokket-site-connector-for-mcp' ); ?></h2>
		<p><?php esc_html_e( 'Copy it now. For security, it is stored only as a hash and cannot be shown again.', 'sokket-site-connector-for-mcp' ); ?></p>
		<p>
			<code id="sokket-new-token" class="sokket-code"><?php echo esc_html( $new_token ); ?></code>
			<button type="button" class="button button-primary sokket-copy" data-copy-target="sokket-new-token">
				<?php esc_html_e( 'Copy token', 'sokket-site-connector-for-mcp' ); ?>
			</button>
		</p>
	</div>
<?php endif; ?>

<?php if ( is_array( $edit_token ) ) : ?>
	<div class="sokket-section">
		<h2>
			<?php
			printf(
				/* translators: %s: token label. */
				esc_html__( 'Edit permissions: %s', 'sokket-site-connector-for-mcp' ),
				esc_html( $edit_token['label'] )
			);
			?>
		</h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'sokket_update_token' ); ?>
			<input type="hidden" name="action" value="sokket_update_token" />
			<input type="hidden" name="sokket_token_id" value="<?php echo esc_attr( $edit_token['id'] ); ?>" />

			<table class="form-table" role="presentation">
				<?php
				$sokket_checked_tools  = TokenManager::allowed_tools( $edit_token );
				$sokket_approval_tools = TokenManager::approval_tools( $edit_token );
				$sokket_read_only      = ! empty( $edit_token['read_only'] );
				require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/tool-checkboxes.php';
				?>
			</table>

			<?php
			submit_button( __( 'Update permissions', 'sokket-site-connector-for-mcp' ), 'primary', 'submit', false );
			$sokket_cancel_url = add_query_arg(
				array(
					'page' => Admin::page_for_tab( 'access' ),
					'tab'  => 'access',
				),
				admin_url( 'admin.php' )
			);
			?>
			<a class="button" href="<?php echo esc_url( $sokket_cancel_url ); ?>">
				<?php esc_html_e( 'Cancel', 'sokket-site-connector-for-mcp' ); ?>
			</a>
		</form>
	</div>
<?php else : ?>
	<div class="sokket-section">
		<h2><?php esc_html_e( 'Create token', 'sokket-site-connector-for-mcp' ); ?></h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'sokket_create_token' ); ?>
			<input type="hidden" name="action" value="sokket_create_token" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="sokket_label"><?php esc_html_e( 'Label', 'sokket-site-connector-for-mcp' ); ?></label>
					</th>
					<td>
						<input type="text" id="sokket_label" name="sokket_label" class="regular-text" required
							placeholder="<?php esc_attr_e( 'e.g. Claude Code on my laptop', 'sokket-site-connector-for-mcp' ); ?>" />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="sokket_user"><?php esc_html_e( 'Run as user', 'sokket-site-connector-for-mcp' ); ?></label>
					</th>
					<td>
						<?php
						// Core escapes the option labels and values it prints here.
						wp_dropdown_users(
							array(
								'name'     => 'sokket_user',
								'id'       => 'sokket_user',
								'selected' => get_current_user_id(),
								'echo'     => true,
							)
						);
						?>
						<p class="description">
							<?php esc_html_e( 'Every request with this token runs as this user and can never exceed their capabilities.', 'sokket-site-connector-for-mcp' ); ?>
						</p>
					</td>
				</tr>
				<?php
				// New tokens start with the read-only inspection tools checked, minus personal data.
				$sokket_checked_tools  = array();
				$sokket_approval_tools = array();
				foreach ( $tools as $sokket_tool_def ) {
					if ( empty( $sokket_tool_def['is_write'] ) && empty( $sokket_tool_def['sensitive'] ) ) {
						$sokket_checked_tools[] = $sokket_tool_def['name'];
					}
				}
				$sokket_read_only = true;
				require SOKKET_PLUGIN_DIR . 'includes/Admin/views/partials/tool-checkboxes.php';
				?>
			</table>

			<?php submit_button( __( 'Create token', 'sokket-site-connector-for-mcp' ) ); ?>
		</form>
	</div>
<?php endif; ?>

<div class="sokket-section">
	<h2><?php esc_html_e( 'Tokens', 'sokket-site-connector-for-mcp' ); ?></h2>

	<?php if ( empty( $token_rows ) ) : ?>
		<p><?php esc_html_e( 'No tokens yet. Create one above to connect an AI client.', 'sokket-site-connector-for-mcp' ); ?></p>
	<?php else : ?>
		<table class="widefat striped sokket-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Label', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Token', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'User', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Scope', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Created (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Last used (UTC)', 'sokket-site-connector-for-mcp' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'sokket-site-connector-for-mcp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $token_rows as $sokket_row ) : ?>
					<?php
					$sokket_user    = get_userdata( (int) $sokket_row['wp_user_id'] );
					$sokket_active  = ! empty( $sokket_row['is_active'] );
					$sokket_allowed = TokenManager::allowed_tools( $sokket_row );
					?>
					<tr class="<?php echo $sokket_active ? '' : 'sokket-token-revoked'; ?>">
						<td><?php echo esc_html( $sokket_row['label'] ); ?></td>
						<td><code><?php echo esc_html( $sokket_row['token_prefix'] ); ?>…</code></td>
						<td><?php echo esc_html( $sokket_user ? $sokket_user->user_login : '—' ); ?></td>
						<td>
							<?php if ( ! $sokket_active ) : ?>
								<span class="sokket-badge"><?php esc_html_e( 'revoked', 'sokket-site-connector-for-mcp' ); ?></span>
							<?php else : ?>
								<span class="sokket-badge <?php echo empty( $sokket_row['read_only'] ) ? 'sokket-badge-write' : 'sokket-badge-read'; ?>">
									<?php empty( $sokket_row['read_only'] ) ? esc_html_e( 'read-write', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'read-only', 'sokket-site-connector-for-mcp' ); ?>
								</span>
								<?php
								printf(
									/* translators: %d: number of allowed tools. */
									esc_html( _n( '%d tool', '%d tools', count( $sokket_allowed ), 'sokket-site-connector-for-mcp' ) ),
									(int) count( $sokket_allowed )
								);

								$sokket_asking = empty( $sokket_row['read_only'] ) ? count( TokenManager::approval_tools( $sokket_row ) ) : 0;
								if ( $sokket_asking ) {
									/* translators: %d: number of tools. */
									echo esc_html( ', ' . sprintf( _n( '%d needs approval', '%d need approval', $sokket_asking, 'sokket-site-connector-for-mcp' ), $sokket_asking ) );
								}
								?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $sokket_row['created_at'] ); ?></td>
						<td><?php echo esc_html( $sokket_row['last_used_at'] ? $sokket_row['last_used_at'] : '—' ); ?></td>
						<td>
							<?php if ( $sokket_active ) : ?>
								<?php
								$sokket_edit_url = add_query_arg(
									array(
										'page'       => Admin::page_for_tab( 'access' ),
										'tab'        => 'access',
										'edit_token' => (int) $sokket_row['id'],
									),
									admin_url( 'admin.php' )
								);
								?>
								<a class="button button-small" href="<?php echo esc_url( $sokket_edit_url ); ?>">
									<?php esc_html_e( 'Edit', 'sokket-site-connector-for-mcp' ); ?>
								</a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
									<?php wp_nonce_field( 'sokket_revoke_token' ); ?>
									<input type="hidden" name="action" value="sokket_revoke_token" />
									<input type="hidden" name="sokket_token_id" value="<?php echo esc_attr( $sokket_row['id'] ); ?>" />
									<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'sokket-site-connector-for-mcp' ); ?></button>
								</form>
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sokket-inline-form">
									<?php wp_nonce_field( 'sokket_delete_token' ); ?>
									<input type="hidden" name="action" value="sokket_delete_token" />
									<input type="hidden" name="sokket_token_id" value="<?php echo esc_attr( $sokket_row['id'] ); ?>" />
									<button type="submit" class="button button-small"><?php esc_html_e( 'Delete', 'sokket-site-connector-for-mcp' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'WordPress Application Passwords also work as an alternative: they authenticate with the user’s full capabilities and all tools enabled, and their calls never wait for approval.', 'sokket-site-connector-for-mcp' ); ?>
	</p>
</div>
