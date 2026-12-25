<?php
/**
 * Shared tabbed-page shell.
 *
 * Renders the pill tab strip, the content card and the sidebar for both the
 * Settings and Connections screens. The individual tab views are unchanged and
 * simply required into the content area.
 *
 * @package SOKKET
 *
 * @var array       $tabs         Tab slugs => labels.
 * @var string      $current_tab  Active tab slug.
 * @var string      $page_slug    Admin page slug that owns these tabs.
 * @var string      $notice       Notice key from the redirect.
 * @var string      $endpoint_url MCP endpoint URL.
 * @var bool        $is_enabled   Whether the server is enabled.
 * @var array[]     $tools        Registered tool definitions.
 * @var array[]     $token_rows   Token table rows.
 * @var array[]     $audit_rows   Recent audit entries.
 * @var string      $new_token    One-time plaintext token, if just created.
 * @var array|null  $edit_token   Token row being edited, if any.
 */

defined( 'ABSPATH' ) || exit;

$sokket_notice = \SOKKET\Admin\Admin::notice_message( $notice );
?>
<div class="wrap sokket-app">
	<div class="sokket-notices"><hr class="wp-header-end"></div>

	<?php if ( null !== $sokket_notice ) : ?>
		<div class="notice notice-<?php echo esc_attr( $sokket_notice[1] ); ?> is-dismissible">
			<p><?php echo nl2br( esc_html( $sokket_notice[0] ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( count( $tabs ) > 1 ) : ?>
		<nav class="nav-tab-wrapper sokket-navbar">
			<?php foreach ( $tabs as $sokket_slug => $sokket_label ) : ?>
				<?php
				$sokket_tab_url = add_query_arg(
					array(
						'page' => $page_slug,
						'tab'  => $sokket_slug,
					),
					admin_url( 'admin.php' )
				);
				?>
				<a
					class="nav-tab <?php echo $sokket_slug === $current_tab ? 'nav-tab-active' : ''; ?>"
					href="<?php echo esc_url( $sokket_tab_url ); ?>"
				><?php echo esc_html( $sokket_label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<div class="sokket-main">
		<div class="sokket-content">
			<div class="sokket-settings">
				<?php require SOKKET_PLUGIN_DIR . 'includes/Admin/views/' . $current_tab . '.php'; ?>
			</div>
		</div>

		<?php
		/**
		 * Fires after the main page content (renders the shared sidebar).
		 *
		 * @since 1.1.0
		 */
		do_action( 'sokket_admin_page_after_content' );
		?>
	</div>
</div>
