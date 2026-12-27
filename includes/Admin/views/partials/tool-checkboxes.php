<?php
/**
 * Shared tool allowlist + read-only fields for token forms.
 *
 * @package SOKKET
 *
 * @var array[] $tools                     Registered tool definitions.
 * @var array   $sokket_checked_tools      Tool names to pre-check.
 * @var array   $sokket_approval_tools     Checked tools that need approval.
 * @var bool    $sokket_read_only          Whether the read-only box is checked.
 */

use SOKKET\Auth\ToolModes;
use SOKKET\Tools\Registry;

defined( 'ABSPATH' ) || exit;

$sokket_group_labels = Registry::group_labels();
$sokket_grouped      = array();

foreach ( $tools as $sokket_tool ) {
	$sokket_group = isset( $sokket_tool['group'], $sokket_group_labels[ $sokket_tool['group'] ] )
		? $sokket_tool['group']
		: Registry::DEFAULT_GROUP;

	$sokket_grouped[ $sokket_group ][] = $sokket_tool;
}

// Render groups in the order the labels declare, not first-seen order.
$sokket_grouped = array_intersect_key(
	array_merge( array_fill_keys( array_keys( $sokket_group_labels ), null ), $sokket_grouped ),
	$sokket_grouped
);
?>
<tr>
	<th scope="row"><?php esc_html_e( 'Scope', 'sokket-site-connector-for-mcp' ); ?></th>
	<td>
		<label>
			<input type="checkbox" name="sokket_read_only" value="1" <?php checked( $sokket_read_only ); ?> />
			<?php esc_html_e( 'Read-only — block every write tool for this token, even if checked below', 'sokket-site-connector-for-mcp' ); ?>
		</label>
	</td>
</tr>
<tr>
	<th scope="row"><?php esc_html_e( 'Allowed tools', 'sokket-site-connector-for-mcp' ); ?></th>
	<td>
		<fieldset class="sokket-tools">
			<legend class="screen-reader-text"><?php esc_html_e( 'Allowed tools', 'sokket-site-connector-for-mcp' ); ?></legend>
			<?php foreach ( $sokket_grouped as $sokket_group => $sokket_group_tools ) : ?>
				<p class="sokket-tools__group"><?php echo esc_html( $sokket_group_labels[ $sokket_group ] ); ?></p>
				<?php foreach ( $sokket_group_tools as $sokket_tool ) : ?>
					<?php
					$sokket_on   = in_array( $sokket_tool['name'], $sokket_checked_tools, true );
					$sokket_asks = $sokket_on ? in_array( $sokket_tool['name'], $sokket_approval_tools, true ) : ToolModes::APPROVAL === ToolModes::default_for( $sokket_tool );
					?>
					<div class="sokket-tool">
					<label>
						<input
							type="checkbox"
							name="sokket_tools[]"
							value="<?php echo esc_attr( $sokket_tool['name'] ); ?>"
							<?php checked( $sokket_on ); ?>
						/>
						<code><?php echo esc_html( $sokket_tool['name'] ); ?></code>
						<?php if ( ! empty( $sokket_tool['is_destructive'] ) ) : ?>
							<span class="sokket-badge sokket-badge-destructive"><?php esc_html_e( 'delete', 'sokket-site-connector-for-mcp' ); ?></span>
						<?php elseif ( ! empty( $sokket_tool['is_write'] ) ) : ?>
							<span class="sokket-badge sokket-badge-write"><?php esc_html_e( 'write', 'sokket-site-connector-for-mcp' ); ?></span>
						<?php else : ?>
							<span class="sokket-badge sokket-badge-read"><?php esc_html_e( 'read', 'sokket-site-connector-for-mcp' ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $sokket_tool['sensitive'] ) ) : ?>
							<span class="sokket-badge sokket-badge-sensitive"><?php esc_html_e( 'personal data', 'sokket-site-connector-for-mcp' ); ?></span>
						<?php endif; ?>
					</label>
					<?php if ( ! empty( $sokket_tool['is_write'] ) ) : ?>
						<select class="sokket-tool__mode" name="sokket_modes[<?php echo esc_attr( $sokket_tool['name'] ); ?>]" aria-label="<?php /* translators: %s: tool name. */ echo esc_attr( sprintf( __( 'When %s is called', 'sokket-site-connector-for-mcp' ), $sokket_tool['name'] ) ); ?>">
							<option value="on" <?php selected( ! $sokket_asks ); ?>><?php esc_html_e( 'Runs right away', 'sokket-site-connector-for-mcp' ); ?></option>
							<option value="approval" <?php selected( $sokket_asks ); ?>><?php esc_html_e( 'Needs approval', 'sokket-site-connector-for-mcp' ); ?></option>
						</select>
					<?php endif; ?>
					<span class="description"><?php echo esc_html( $sokket_tool['description'] ); ?></span>
					</div>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</fieldset>
		<p class="description">
			<?php esc_html_e( 'Write tools and personal-data tools are off by default. A tool that needs approval only stores the call, until an administrator approves it under Sokket → Approvals. Every call is additionally checked against the WordPress capabilities of the bound user.', 'sokket-site-connector-for-mcp' ); ?>
		</p>
	</td>
</tr>
