<?php
/**
 * Admin header bar (shared shell).
 *
 * Rendered on `in_admin_header` for every plugin screen, so it sits above the
 * WordPress notice area rather than inside the page markup.
 *
 * @package SOKKET
 *
 * @var string $page Current admin page slug.
 */

defined( 'ABSPATH' ) || exit;

use SOKKET\Admin\Admin;
use SOKKET\Admin\Icons;

$sokket_svg = Icons::kses();
$sokket_nav = array(
	Admin::PAGE_SLUG        => __( 'Dashboard', 'sokket-site-connector-for-mcp' ),
	Admin::SETTINGS_SLUG    => __( 'Settings', 'sokket-site-connector-for-mcp' ),
	Admin::CONNECTIONS_SLUG => __( 'Connections', 'sokket-site-connector-for-mcp' ),
	Admin::APPROVALS_SLUG   => __( 'Approvals', 'sokket-site-connector-for-mcp' ),
	Admin::LOGS_SLUG        => __( 'Logs', 'sokket-site-connector-for-mcp' ),
);

/**
 * Filters the shared admin header navigation items.
 *
 * Lets add-ons register their own screens in the header.
 *
 * @since 1.1.0
 *
 * @param array<string,string> $sokket_nav Map of admin page slug => label.
 * @param string               $page       Current page slug.
 */
$sokket_nav = apply_filters( 'sokket_admin_header_nav', $sokket_nav, $page );
?>
<header class="sokket-header">
	<div class="sokket-header__inner">
		<div class="sokket-header__brand">
			<span class="sokket-header__logo" aria-hidden="true">
				<?php echo wp_kses( Icons::get( 'plug' ), $sokket_svg ); ?>
			</span>
			<span class="sokket-header__title-group">
				<span class="sokket-header__title"><?php esc_html_e( 'Sokket', 'sokket-site-connector-for-mcp' ); ?></span>
				<span class="sokket-header__version">v<?php echo esc_html( SOKKET_VERSION ); ?></span>
			</span>
		</div>

		<nav class="sokket-header__nav" aria-label="<?php esc_attr_e( 'Primary', 'sokket-site-connector-for-mcp' ); ?>">
			<?php foreach ( $sokket_nav as $sokket_slug => $sokket_label ) : ?>
				<a
					class="sokket-nav__item <?php echo $page === $sokket_slug ? 'is-active' : ''; ?>"
					href="<?php echo esc_url( admin_url( 'admin.php?page=' . $sokket_slug ) ); ?>"
				>
					<?php echo esc_html( $sokket_label ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="sokket-header__actions">
			<a class="sokket-header__support" href="https://wordpress.org/support/plugin/sokket-site-connector-for-mcp/" target="_blank" rel="noopener noreferrer">
				<?php echo wp_kses( Icons::get( 'help' ), $sokket_svg ); ?>
				<span><?php esc_html_e( 'Support', 'sokket-site-connector-for-mcp' ); ?></span>
			</a>
		</div>
	</div>
</header>
