<?php
/**
 * Admin sidebar (shared shell).
 *
 * Every link here is a hardcoded constant. The plugin never calls out to any
 * remote service, so this list is deliberately static rather than fetched.
 *
 * @package SOKKET
 */

defined( 'ABSPATH' ) || exit;

use SOKKET\Admin\Icons;

$sokket_svg = Icons::kses();

$sokket_plugins = array(
	array(
		'title' => __( 'AI Content Writer', 'sokket-site-connector-for-mcp' ),
		'desc'  => __( 'Automatic Content Generator and Auto Poster', 'sokket-site-connector-for-mcp' ),
		'url'   => 'https://wordpress.org/plugins/ai-content-writer/',
	),
	array(
		'title' => __( 'Bloqra Blocks', 'sokket-site-connector-for-mcp' ),
		'desc'  => __( 'Gutenberg Blocks & Page Builder for Block Editor', 'sokket-site-connector-for-mcp' ),
		'url'   => 'https://wordpress.org/plugins/bloqra/',
	),
	array(
		'title' => __( 'Send Emails', 'sokket-site-connector-for-mcp' ),
		'desc'  => __( 'Newsletters, Automation & Email Marketing for WordPress', 'sokket-site-connector-for-mcp' ),
		'url'   => 'https://wordpress.org/plugins/send-emails/',
	),
	// Cross-promotion for the image generation plugin.
	array(
		'title' => __( 'Image Generator', 'sokket-site-connector-for-mcp' ),
		'desc'  => __( 'Automatic Image Generator for WordPress', 'sokket-site-connector-for-mcp' ),
		'url'   => 'https://wordpress.org/plugins/ai-image-generator/',
	),
	array(
		'title' => __( 'UTM Manager', 'sokket-site-connector-for-mcp' ),
		'desc'  => __( 'UTM Tracking, Lead Attribution & Campaign Analytics', 'sokket-site-connector-for-mcp' ),
		'url'   => 'https://wordpress.org/plugins/utm-manager/',
	),
);
?>
<aside class="sokket-aside">
	<?php
	/**
	 * Fires before the sidebar content.
	 *
	 * @since 1.1.0
	 */
	do_action( 'sokket_before_sidebar_content' );
	?>

	<div class="sokket-card">
		<div class="sokket-card__icon"><?php echo wp_kses( Icons::get( 'help' ), $sokket_svg ); ?></div>
		<h4 class="sokket-card__title"><?php esc_html_e( 'Support &amp; Documentation', 'sokket-site-connector-for-mcp' ); ?></h4>
		<p><?php esc_html_e( 'Stuck connecting a client, or unsure which tools to allow? Browse the docs or reach out — we are happy to help.', 'sokket-site-connector-for-mcp' ); ?></p>
		<div class="sokket-card__links">
			<a href="https://wordpress.org/support/plugin/sokket-site-connector-for-mcp/" target="_blank" rel="noopener noreferrer" class="sokket-link"><?php esc_html_e( 'Get Support', 'sokket-site-connector-for-mcp' ); ?> <?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?></a>
			<a href="https://beautifulplugins.com/docs/sokket-site-connector-for-mcp/" target="_blank" rel="noopener noreferrer" class="sokket-link"><?php esc_html_e( 'Read the Docs', 'sokket-site-connector-for-mcp' ); ?> <?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?></a>
		</div>
	</div>

	<div class="sokket-card">
		<div class="sokket-card__icon"><?php echo wp_kses( Icons::get( 'box' ), $sokket_svg ); ?></div>
		<h4 class="sokket-card__title"><?php esc_html_e( 'Popular plugins you may choose', 'sokket-site-connector-for-mcp' ); ?></h4>
		<ul class="sokket-plugins">
			<?php foreach ( $sokket_plugins as $sokket_plugin ) : ?>
				<li class="sokket-plugins__item">
					<a class="sokket-plugins__link" href="<?php echo esc_url( $sokket_plugin['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="sokket-plugins__text">
							<span class="sokket-plugins__name"><?php echo esc_html( $sokket_plugin['title'] ); ?></span>
							<span class="sokket-plugins__desc"><?php echo esc_html( $sokket_plugin['desc'] ); ?></span>
						</span>
						<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

	<?php
	/**
	 * Fires after the sidebar content.
	 *
	 * @since 1.1.0
	 */
	do_action( 'sokket_after_sidebar_content' );
	?>
</aside>
