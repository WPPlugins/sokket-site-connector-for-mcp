<?php
/**
 * Dashboard page.
 *
 * The plugin landing screen: a hero with server status, the most recent tool
 * calls, the connections currently holding access, and the community / review
 * panels. The shared header and sidebar are injected via hooks.
 *
 * @package SOKKET
 *
 * @var string  $endpoint_url   MCP endpoint URL.
 * @var bool    $is_enabled     Whether the server is enabled.
 * @var bool    $oauth_enabled  Whether OAuth 2.1 is enabled.
 * @var array[] $tools          Registered tool definitions.
 * @var array[] $token_rows     Token rows.
 * @var array[] $oauth_grants   Active OAuth grants.
 * @var array[] $audit_rows     Most recent audit entries.
 * @var array   $client_names   Map of OAuth client_id => display name.
 * @var int     $waiting        Calls that wait for approval.
 */

defined( 'ABSPATH' ) || exit;

use SOKKET\Admin\Admin;
use SOKKET\Admin\Icons;

$sokket_svg  = Icons::kses();
$sokket_user = wp_get_current_user();

$sokket_settings_url    = admin_url( 'admin.php?page=' . Admin::SETTINGS_SLUG );
$sokket_connections_url = admin_url( 'admin.php?page=' . Admin::CONNECTIONS_SLUG );
$sokket_logs_url        = admin_url( 'admin.php?page=' . Admin::LOGS_SLUG );
$sokket_access_url      = add_query_arg( 'tab', 'access', $sokket_settings_url );
$sokket_oauth_url       = add_query_arg( 'tab', 'oauth', $sokket_connections_url );

$sokket_active_tokens = 0;
foreach ( $token_rows as $sokket_row ) {
	if ( ! empty( $sokket_row['is_active'] ) ) {
		++$sokket_active_tokens;
	}
}

$sokket_hero_stats = array(
	array(
		'value' => number_format_i18n( $sokket_active_tokens ),
		'label' => __( 'Active tokens', 'sokket-site-connector-for-mcp' ),
	),
	array(
		'value' => number_format_i18n( count( $oauth_grants ) ),
		'label' => __( 'OAuth connections', 'sokket-site-connector-for-mcp' ),
	),
	array(
		'value' => number_format_i18n( count( $tools ) ),
		'label' => __( 'Tools available', 'sokket-site-connector-for-mcp' ),
	),
	array(
		'value' => number_format_i18n( $waiting ),
		'label' => __( 'Waiting for approval', 'sokket-site-connector-for-mcp' ),
		'url'   => \SOKKET\Approvals\Approvals::url(),
	),
);
?>
<div class="wrap sokket-app">
	<div class="sokket-notices"><hr class="wp-header-end"></div>
	<div class="sokket-main">
		<div class="sokket-content">

			<section class="sokket-hero">
				<div class="sokket-hero__content">
					<span class="sokket-hero__eyebrow">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: user display name. */
								__( '👋 Hello %s', 'sokket-site-connector-for-mcp' ),
								$sokket_user->display_name
							)
						);
						?>
					</span>
					<h1 class="sokket-hero__title"><?php esc_html_e( 'Welcome to Sokket', 'sokket-site-connector-for-mcp' ); ?></h1>
					<p class="sokket-hero__text"><?php esc_html_e( 'Your site is its own MCP server. Connect Claude, ChatGPT, Cursor or any MCP client straight to WordPress — with the tools and permissions you decide, and no data ever sent to an AI vendor by this plugin.', 'sokket-site-connector-for-mcp' ); ?></p>
					<div class="sokket-hero__actions">
						<a class="sokket-btn sokket-btn--light" href="<?php echo esc_url( $sokket_oauth_url ); ?>">
							<?php echo wp_kses( Icons::get( 'link' ), $sokket_svg ); ?>
							<span><?php esc_html_e( 'Connect a client', 'sokket-site-connector-for-mcp' ); ?></span>
						</a>
						<a class="sokket-btn sokket-btn--ghost-light" href="<?php echo esc_url( $sokket_settings_url ); ?>">
							<?php echo wp_kses( Icons::get( 'settings' ), $sokket_svg ); ?>
							<span><?php esc_html_e( 'Settings', 'sokket-site-connector-for-mcp' ); ?></span>
						</a>
					</div>
				</div>
				<div class="sokket-hero__stats">
					<?php foreach ( $sokket_hero_stats as $sokket_stat ) : ?>
						<div class="sokket-stat">
							<span class="sokket-stat__value"><?php echo esc_html( $sokket_stat['value'] ); ?></span>
							<?php if ( isset( $sokket_stat['url'] ) ) : ?>
								<a class="sokket-stat__label" href="<?php echo esc_url( $sokket_stat['url'] ); ?>"><?php echo esc_html( $sokket_stat['label'] ); ?></a>
							<?php else : ?>
								<span class="sokket-stat__label"><?php echo esc_html( $sokket_stat['label'] ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="sokket-section">
				<div class="sokket-section__head">
					<div>
						<h2 class="sokket-section__title"><?php esc_html_e( 'Server Status', 'sokket-site-connector-for-mcp' ); ?></h2>
						<p class="sokket-section__desc"><?php esc_html_e( 'Where MCP clients reach this site, and how they are allowed to authenticate.', 'sokket-site-connector-for-mcp' ); ?></p>
					</div>
					<a class="sokket-link" href="<?php echo esc_url( $sokket_settings_url ); ?>">
						<?php esc_html_e( 'Configure', 'sokket-site-connector-for-mcp' ); ?>
						<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
					</a>
				</div>

				<div class="sokket-panel sokket-status-grid">
					<div class="sokket-status-item">
						<span class="sokket-status-item__label"><?php esc_html_e( 'MCP server', 'sokket-site-connector-for-mcp' ); ?></span>
						<span class="sokket-status <?php echo $is_enabled ? 'sokket-status-on' : 'sokket-status-off'; ?>">
							<?php $is_enabled ? esc_html_e( 'Enabled', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'Disabled', 'sokket-site-connector-for-mcp' ); ?>
						</span>
					</div>
					<div class="sokket-status-item">
						<span class="sokket-status-item__label"><?php esc_html_e( 'OAuth 2.1', 'sokket-site-connector-for-mcp' ); ?></span>
						<span class="sokket-status <?php echo $oauth_enabled ? 'sokket-status-on' : 'sokket-status-off'; ?>">
							<?php $oauth_enabled ? esc_html_e( 'Enabled', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'Disabled', 'sokket-site-connector-for-mcp' ); ?>
						</span>
					</div>
					<div class="sokket-status-item sokket-status-item--wide">
						<span class="sokket-status-item__label"><?php esc_html_e( 'Endpoint URL', 'sokket-site-connector-for-mcp' ); ?></span>
						<span class="sokket-copy-row">
							<code id="sokket-dashboard-endpoint" class="sokket-code"><?php echo esc_html( $endpoint_url ); ?></code>
							<button type="button" class="button sokket-copy" data-copy-target="sokket-dashboard-endpoint">
								<?php esc_html_e( 'Copy', 'sokket-site-connector-for-mcp' ); ?>
							</button>
						</span>
					</div>
				</div>
			</section>

			<section class="sokket-section">
				<div class="sokket-section__head">
					<div>
						<h2 class="sokket-section__title"><?php esc_html_e( 'Integrations', 'sokket-site-connector-for-mcp' ); ?></h2>
						<p class="sokket-section__desc"><?php esc_html_e( 'Tools for the plugins active on this site, on by default.', 'sokket-site-connector-for-mcp' ); ?></p>
					</div>
					<a class="sokket-link" href="<?php echo esc_url( $sokket_settings_url . '#sokket-integrations' ); ?>">
						<?php esc_html_e( 'Manage', 'sokket-site-connector-for-mcp' ); ?>
						<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
					</a>
				</div>

				<div class="sokket-panel sokket-status-grid">
					<?php $sokket_present = \SOKKET\Integrations\Manager::present(); ?>
					<?php if ( empty( $sokket_present ) ) : ?>
						<div class="sokket-status-item sokket-status-item--wide">
							<span class="sokket-status-item__label"><?php esc_html_e( 'No supported plugin is active. Image Generator, WooCommerce, SEO plugins and plugins that publish WordPress abilities add tools here when active.', 'sokket-site-connector-for-mcp' ); ?></span>
						</div>
					<?php endif; ?>
					<?php foreach ( $sokket_present as $sokket_integration ) : ?>
						<?php $sokket_on = $sokket_integration->is_enabled(); ?>
						<div class="sokket-status-item">
							<span class="sokket-status-item__label"><?php echo esc_html( $sokket_integration->label() ); ?></span>
							<span class="sokket-status <?php echo $sokket_on ? 'sokket-status-on' : 'sokket-status-off'; ?>" title="<?php echo esc_attr( $sokket_integration->state_message() ); ?>">
								<?php
								if ( $sokket_on ) {
									esc_html_e( 'Active', 'sokket-site-connector-for-mcp' );
								} elseif ( $sokket_integration->is_available() ) {
									esc_html_e( 'Off', 'sokket-site-connector-for-mcp' );
								} else {
									esc_html_e( 'Needs update', 'sokket-site-connector-for-mcp' );
								}
								?>
							</span>
						</div>
					<?php endforeach; ?>
				</div>
			</section>


			<div class="sokket-grid-2">
				<section class="sokket-panel">
					<div class="sokket-section__head">
						<h2 class="sokket-section__title"><?php esc_html_e( 'Recent Activity', 'sokket-site-connector-for-mcp' ); ?></h2>
						<a class="sokket-link" href="<?php echo esc_url( $sokket_logs_url ); ?>">
							<?php esc_html_e( 'View all', 'sokket-site-connector-for-mcp' ); ?>
							<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
						</a>
					</div>

					<?php if ( empty( $audit_rows ) ) : ?>
						<p class="sokket-empty"><?php esc_html_e( 'No tool calls recorded yet. Once a client connects and runs a tool, it will show up here.', 'sokket-site-connector-for-mcp' ); ?></p>
					<?php else : ?>
						<ul class="sokket-feed">
							<?php foreach ( $audit_rows as $sokket_row ) : ?>
								<?php $sokket_row_user = get_userdata( (int) $sokket_row['user_id'] ); ?>
								<li class="sokket-feed__item">
									<span class="sokket-feed__icon sokket-feed__icon--<?php echo esc_attr( $sokket_row['outcome'] ); ?>">
										<?php echo wp_kses( Icons::get( 'tool' ), $sokket_svg ); ?>
									</span>
									<span class="sokket-feed__body">
										<code class="sokket-feed__tool"><?php echo esc_html( $sokket_row['tool_name'] ); ?></code>
										<span class="sokket-feed__meta">
											<?php if ( ! empty( $sokket_row['object_id'] ) ) : ?>
												<?php echo esc_html( '#' . (int) $sokket_row['object_id'] ); ?>
												&middot;
											<?php endif; ?>
											<?php echo esc_html( $sokket_row_user ? $sokket_row_user->user_login : '—' ); ?>
											&middot;
											<?php echo esc_html( $sokket_row['created_at'] ); ?> <?php esc_html_e( 'UTC', 'sokket-site-connector-for-mcp' ); ?>
										</span>
									</span>
									<span class="sokket-outcome sokket-outcome-<?php echo esc_attr( $sokket_row['outcome'] ); ?>">
										<?php echo esc_html( $sokket_row['outcome'] ); ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>

				<section class="sokket-panel">
					<div class="sokket-section__head">
						<h2 class="sokket-section__title"><?php esc_html_e( 'Active Connections', 'sokket-site-connector-for-mcp' ); ?></h2>
						<a class="sokket-link" href="<?php echo esc_url( $sokket_oauth_url ); ?>">
							<?php esc_html_e( 'Manage', 'sokket-site-connector-for-mcp' ); ?>
							<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
						</a>
					</div>

					<?php if ( empty( $oauth_grants ) && 0 === $sokket_active_tokens ) : ?>
						<p class="sokket-empty">
							<?php esc_html_e( 'Nothing is connected yet.', 'sokket-site-connector-for-mcp' ); ?>
							<a href="<?php echo esc_url( $sokket_access_url ); ?>"><?php esc_html_e( 'Create a token', 'sokket-site-connector-for-mcp' ); ?></a>
							<?php esc_html_e( 'or enable OAuth to let a client sign in.', 'sokket-site-connector-for-mcp' ); ?>
						</p>
					<?php else : ?>
						<ul class="sokket-feed">
							<?php foreach ( $oauth_grants as $sokket_grant ) : ?>
								<?php
								$sokket_grant_user  = get_userdata( (int) $sokket_grant['user_id'] );
								$sokket_client_name = isset( $client_names[ $sokket_grant['client_id'] ] )
									? $client_names[ $sokket_grant['client_id'] ]
									: $sokket_grant['client_id'];
								?>
								<li class="sokket-feed__item">
									<span class="sokket-feed__icon sokket-feed__icon--oauth">
										<?php echo wp_kses( Icons::get( 'link' ), $sokket_svg ); ?>
									</span>
									<span class="sokket-feed__body">
										<span class="sokket-feed__tool"><?php echo esc_html( $sokket_client_name ); ?></span>
										<span class="sokket-feed__meta">
											<?php echo esc_html( $sokket_grant_user ? $sokket_grant_user->user_login : '—' ); ?>
											&middot;
											<?php esc_html_e( 'OAuth', 'sokket-site-connector-for-mcp' ); ?>
										</span>
									</span>
									<span class="sokket-badge <?php echo empty( $sokket_grant['read_only'] ) ? 'sokket-badge-write' : 'sokket-badge-read'; ?>">
										<?php empty( $sokket_grant['read_only'] ) ? esc_html_e( 'read-write', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'read-only', 'sokket-site-connector-for-mcp' ); ?>
									</span>
								</li>
							<?php endforeach; ?>

							<?php foreach ( $token_rows as $sokket_row ) : ?>
								<?php
								if ( empty( $sokket_row['is_active'] ) ) {
									continue;
								}
								$sokket_row_user = get_userdata( (int) $sokket_row['wp_user_id'] );
								?>
								<li class="sokket-feed__item">
									<span class="sokket-feed__icon sokket-feed__icon--token">
										<?php echo wp_kses( Icons::get( 'key' ), $sokket_svg ); ?>
									</span>
									<span class="sokket-feed__body">
										<span class="sokket-feed__tool"><?php echo esc_html( $sokket_row['label'] ); ?></span>
										<span class="sokket-feed__meta">
											<?php echo esc_html( $sokket_row_user ? $sokket_row_user->user_login : '—' ); ?>
											&middot;
											<?php esc_html_e( 'Token', 'sokket-site-connector-for-mcp' ); ?>
										</span>
									</span>
									<span class="sokket-badge <?php echo empty( $sokket_row['read_only'] ) ? 'sokket-badge-write' : 'sokket-badge-read'; ?>">
										<?php empty( $sokket_row['read_only'] ) ? esc_html_e( 'read-write', 'sokket-site-connector-for-mcp' ) : esc_html_e( 'read-only', 'sokket-site-connector-for-mcp' ); ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</div>

			<div class="sokket-grid-2">
				<section class="sokket-panel sokket-community">
					<h2 class="sokket-section__title"><?php esc_html_e( 'Join Our Community', 'sokket-site-connector-for-mcp' ); ?></h2>
					<p class="sokket-section__desc"><?php esc_html_e( 'Get the latest updates, tutorials and news. Have a question or want to say hi? Come join us!', 'sokket-site-connector-for-mcp' ); ?></p>
					<div class="sokket-community__links">
						<a href="https://www.facebook.com/BeautifulPlugins/" class="sokket-community-link" target="_blank" rel="noopener noreferrer">
							<span class="sokket-community-link__icon sokket-community-link__icon--fb">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M24 12.07C24 5.4 18.63 0 12 0S0 5.4 0 12.07c0 6.02 4.39 11.02 10.13 11.93v-8.44H7.08v-3.49h3.05V9.41c0-3.02 1.79-4.69 4.53-4.69 1.31 0 2.68.24 2.68.24v2.97h-1.51c-1.49 0-1.96.93-1.96 1.89v2.25h3.33l-.53 3.49h-2.8V24C19.61 23.09 24 18.09 24 12.07z"/></svg>
							</span>
							<span><?php esc_html_e( 'Facebook', 'sokket-site-connector-for-mcp' ); ?></span>
						</a>
						<a href="https://www.linkedin.com/company/beautifulplugins/" class="sokket-community-link" target="_blank" rel="noopener noreferrer">
							<span class="sokket-community-link__icon sokket-community-link__icon--li">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M22.23 0H1.77C.79 0 0 .77 0 1.72v20.56C0 23.23.79 24 1.77 24h20.46c.98 0 1.77-.77 1.77-1.72V1.72C24 .77 23.21 0 22.23 0zM7.12 20.45H3.56V9h3.56v11.45zM5.34 7.59c-1.14 0-2.06-.93-2.06-2.08a2.07 2.07 0 1 1 4.13 0c0 1.15-.92 2.08-2.07 2.08zm15.11 12.86h-3.55v-5.57c0-1.33-.03-3.04-1.85-3.04-1.85 0-2.13 1.44-2.13 2.93v5.68h-3.55V9h3.41v1.56h.05c.48-.91 1.66-1.87 3.42-1.87 3.65 0 4.32 2.4 4.32 5.52v6z"/></svg>
							</span>
							<span><?php esc_html_e( 'LinkedIn', 'sokket-site-connector-for-mcp' ); ?></span>
						</a>
						<a href="https://www.youtube.com/@BeautifulPlugins" class="sokket-community-link" target="_blank" rel="noopener noreferrer">
							<span class="sokket-community-link__icon sokket-community-link__icon--yt">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M23.5 6.2a3.02 3.02 0 0 0-2.12-2.14C19.5 3.55 12 3.55 12 3.55s-7.5 0-9.38.51A3.02 3.02 0 0 0 .5 6.2 31.5 31.5 0 0 0 0 12a31.5 31.5 0 0 0 .5 5.8 3.02 3.02 0 0 0 2.12 2.14C4.5 20.45 12 20.45 12 20.45s7.5 0 9.38-.51a3.02 3.02 0 0 0 2.12-2.14A31.5 31.5 0 0 0 24 12a31.5 31.5 0 0 0-.5-5.8zM9.6 15.57V8.43L15.82 12 9.6 15.57z"/></svg>
							</span>
							<span><?php esc_html_e( 'YouTube', 'sokket-site-connector-for-mcp' ); ?></span>
						</a>
					</div>
				</section>

				<section class="sokket-panel sokket-rate">
					<h2 class="sokket-section__title"><?php esc_html_e( 'Enjoying the plugin?', 'sokket-site-connector-for-mcp' ); ?></h2>
					<div class="sokket-section__head">
						<div class="sokket-stars" role="img" aria-label="<?php esc_attr_e( '5 out of 5 stars', 'sokket-site-connector-for-mcp' ); ?>">
							<?php for ( $sokket_i = 0; $sokket_i < 5; $sokket_i++ ) : ?>
								<svg width="22" height="22" viewBox="0 0 20 20" fill="#f59e0b" xmlns="http://www.w3.org/2000/svg"><path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.07 3.29c.13.41.52.69.95.69h3.46c.97 0 1.37 1.24.59 1.81l-2.8 2.03c-.35.26-.5.71-.36 1.12l1.07 3.3c.3.92-.75 1.68-1.54 1.11l-2.8-2.03a1 1 0 0 0-1.17 0l-2.8 2.03c-.79.57-1.84-.19-1.54-1.11l1.07-3.3c.13-.41-.01-.86-.36-1.12l-2.8-2.03c-.78-.57-.38-1.81.59-1.81h3.46c.43 0 .82-.28.95-.69l1.07-3.29z"/></svg>
							<?php endfor; ?>
						</div>
						<a class="sokket-btn sokket-btn--primary" href="https://wordpress.org/support/plugin/sokket-site-connector-for-mcp/reviews/#new-post" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Leave a Review', 'sokket-site-connector-for-mcp' ); ?>
							<?php echo wp_kses( Icons::get( 'arrow-right' ), $sokket_svg ); ?>
						</a>
					</div>
					<p class="sokket-section__desc"><?php esc_html_e( 'A 5-star review takes a minute and helps us grow and keep improving the plugin. Thank you!', 'sokket-site-connector-for-mcp' ); ?></p>
				</section>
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
