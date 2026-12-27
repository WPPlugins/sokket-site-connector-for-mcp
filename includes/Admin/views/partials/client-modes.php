<?php
/**
 * What an OAuth client may do with each write tool.
 *
 * @package SOKKET
 *
 * @var array   $edit_client Client row.
 * @var array[] $tools       Registered tool definitions.
 */

use SOKKET\Admin\Admin;
use SOKKET\Auth\PermissionGuard;
use SOKKET\Auth\ToolModes;
use SOKKET\Tools\Registry;

defined( 'ABSPATH' ) || exit;

$sokket_group_labels = Registry::group_labels();
$sokket_context      = array( 'tool_modes' => ToolModes::of_client( $edit_client ) );
$sokket_last_group   = '';
$sokket_mode_labels  = array(
	ToolModes::ON       => __( 'Runs right away', 'sokket-site-connector-for-mcp' ),
	ToolModes::APPROVAL => __( 'Needs approval', 'sokket-site-connector-for-mcp' ),
	ToolModes::OFF      => __( 'Off', 'sokket-site-connector-for-mcp' ),
);
?>
<div class="sokket-section">
	<h2>
		<?php
		/* translators: %s: client name. */
		echo esc_html( sprintf( __( 'Permissions: %s', 'sokket-site-connector-for-mcp' ), $edit_client['client_name'] ) );
		?>
	</h2>
	<p><?php esc_html_e( 'What this client may do when somebody gives it full access. A tool that needs approval only stores the call, until an administrator approves it under Sokket → Approvals. Connections with read-only access can’t use any of these tools.', 'sokket-site-connector-for-mcp' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'sokket_update_oauth_client' ); ?>
		<input type="hidden" name="action" value="sokket_update_oauth_client" />
		<input type="hidden" name="sokket_client" value="<?php echo esc_attr( (string) $edit_client['id'] ); ?>" />

		<div class="sokket-tools">
			<?php foreach ( $tools as $sokket_tool ) : ?>
				<?php
				if ( empty( $sokket_tool['is_write'] ) || ! PermissionGuard::wildcard_covers( $sokket_tool ) ) {
					continue;
				}

				$sokket_group = isset( $sokket_group_labels[ $sokket_tool['group'] ] ) ? $sokket_tool['group'] : Registry::DEFAULT_GROUP;
				$sokket_mode  = ToolModes::of( $sokket_context, $sokket_tool );
				?>
				<?php if ( $sokket_group !== $sokket_last_group ) : ?>
					<p class="sokket-tools__group"><?php echo esc_html( $sokket_group_labels[ $sokket_group ] ); ?></p>
					<?php $sokket_last_group = $sokket_group; ?>
				<?php endif; ?>
				<div class="sokket-tool sokket-tool--mode">
					<label for="<?php echo esc_attr( 'sokket-mode-' . $sokket_tool['name'] ); ?>"><code><?php echo esc_html( $sokket_tool['name'] ); ?></code></label>
					<?php if ( ! empty( $sokket_tool['is_destructive'] ) ) : ?>
						<span class="sokket-badge sokket-badge-destructive"><?php esc_html_e( 'delete', 'sokket-site-connector-for-mcp' ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $sokket_tool['sensitive'] ) ) : ?>
						<span class="sokket-badge sokket-badge-sensitive"><?php esc_html_e( 'personal data', 'sokket-site-connector-for-mcp' ); ?></span>
					<?php endif; ?>
					<select class="sokket-tool__mode" id="<?php echo esc_attr( 'sokket-mode-' . $sokket_tool['name'] ); ?>" name="sokket_modes[<?php echo esc_attr( $sokket_tool['name'] ); ?>]">
						<?php foreach ( $sokket_mode_labels as $sokket_value => $sokket_label ) : ?>
							<option value="<?php echo esc_attr( $sokket_value ); ?>" <?php selected( $sokket_mode, $sokket_value ); ?>><?php echo esc_html( $sokket_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endforeach; ?>
		</div>

		<?php submit_button( __( 'Update permissions', 'sokket-site-connector-for-mcp' ), 'primary', 'submit', false ); ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::CONNECTIONS_SLUG . '&tab=oauth' ) ); ?>"><?php esc_html_e( 'Cancel', 'sokket-site-connector-for-mcp' ); ?></a>
	</form>
</div>
