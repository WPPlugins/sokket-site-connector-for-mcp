<?php
/**
 * Admin page.
 *
 * @package SOKKET
 */

namespace SOKKET\Admin;

use SOKKET\Approvals\PendingStore;
use SOKKET\Audit\AuditLog;
use SOKKET\Auth\TokenManager;
use SOKKET\Auth\ToolModes;
use SOKKET\History\ChangeStore;
use SOKKET\History\Reverter;
use SOKKET\Integrations\Manager;
use SOKKET\OAuth\ClientRepository;
use SOKKET\OAuth\Discovery;
use SOKKET\OAuth\TokenRepository;
use SOKKET\Rest\Controller;
use SOKKET\Settings;
use SOKKET\Tools\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's admin screens: Dashboard, Settings and Connections.
 *
 * @since 1.0.0
 */
class Admin {

	const PAGE_SLUG = 'sokket-site-connector-for-mcp';

	/**
	 * Settings screen slug (General + Access tabs).
	 */
	const SETTINGS_SLUG = 'sokket-settings';

	/**
	 * Connections screen slug (OAuth + AI Clients tabs).
	 */
	const CONNECTIONS_SLUG = 'sokket-connections';

	/**
	 * Approvals page slug.
	 *
	 * @since 1.9.0
	 */
	const APPROVALS_SLUG = 'sokket-approvals';

	/**
	 * Logs page slug.
	 *
	 * @since 1.6.0
	 */
	const LOGS_SLUG = 'sokket-logs';

	/**
	 * Hook suffixes of the plugin's admin screens, filled in at registration.
	 *
	 * Captured from add_menu_page()/add_submenu_page() rather than built by
	 * hand: WordPress derives the submenu prefix from sanitize_title() of the
	 * *translated* parent menu title, so a hardcoded list breaks under
	 * non-English locales.
	 *
	 * @var string[]
	 */
	private static $screen_ids = array();

	/**
	 * Token manager.
	 *
	 * @var TokenManager
	 */
	private $tokens;

	/**
	 * Tool registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Audit log.
	 *
	 * @var AuditLog
	 */
	private $audit;

	/**
	 * OAuth client repository.
	 *
	 * @var ClientRepository
	 */
	private $oauth_clients;

	/**
	 * OAuth token repository.
	 *
	 * @var TokenRepository
	 */
	private $oauth_tokens;

	/**
	 * Change history.
	 *
	 * @var ChangeStore
	 */
	private $changes;

	/**
	 * Constructor.
	 *
	 * @param TokenManager     $tokens        Token manager.
	 * @param Registry         $registry      Tool registry.
	 * @param AuditLog         $audit         Audit log.
	 * @param ClientRepository $oauth_clients OAuth client repository.
	 * @param TokenRepository  $oauth_tokens  OAuth token repository.
	 * @param ChangeStore      $changes       Change history.
	 */
	public function __construct( TokenManager $tokens, Registry $registry, AuditLog $audit, ClientRepository $oauth_clients, TokenRepository $oauth_tokens, ChangeStore $changes ) {
		$this->tokens        = $tokens;
		$this->registry      = $registry;
		$this->audit         = $audit;
		$this->oauth_clients = $oauth_clients;
		$this->oauth_tokens  = $oauth_tokens;
		$this->changes       = $changes;
	}

	/**
	 * Register admin hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SOKKET_PLUGIN_FILE ), array( $this, 'action_links' ) );
		add_action( 'in_admin_header', array( $this, 'render_header' ) );
		add_action( 'sokket_admin_page_after_content', array( $this, 'render_aside' ) );

		add_action( 'admin_post_sokket_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_sokket_save_integrations', array( $this, 'handle_save_integrations' ) );
		add_action( 'admin_post_sokket_save_alerts', array( $this, 'handle_save_alerts' ) );
		add_action( 'admin_post_sokket_create_token', array( $this, 'handle_create_token' ) );
		add_action( 'admin_post_sokket_update_token', array( $this, 'handle_update_token' ) );
		add_action( 'admin_post_sokket_revoke_token', array( $this, 'handle_revoke_token' ) );
		add_action( 'admin_post_sokket_delete_token', array( $this, 'handle_delete_token' ) );
		add_action( 'admin_post_sokket_clear_audit', array( $this, 'handle_clear_audit' ) );
		add_action( 'admin_post_sokket_revert_change', array( $this, 'handle_revert_change' ) );
		add_action( 'admin_post_sokket_revert_recent', array( $this, 'handle_revert_recent' ) );
		add_action( 'admin_post_sokket_create_oauth_client', array( $this, 'handle_create_oauth_client' ) );
		add_action( 'admin_post_sokket_update_oauth_client', array( $this, 'handle_update_oauth_client' ) );
		add_action( 'admin_post_sokket_delete_oauth_client', array( $this, 'handle_delete_oauth_client' ) );
		add_action( 'admin_post_sokket_revoke_oauth_grant', array( $this, 'handle_revoke_oauth_grant' ) );
	}

	/**
	 * Create an OAuth client by hand.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function handle_create_oauth_client() {
		$this->verify_request( 'sokket_create_oauth_client' );

		$name = $this->post_text( 'sokket_client_name' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above. One URI per line, so line breaks have to stay.
		$uris = isset( $_POST['sokket_redirect_uris'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sokket_redirect_uris'] ) ) : '';

		if ( '' === $name || '' === $uris ) {
			$this->redirect( 'oauth', 'oauth_client_invalid' );
		}

		$client = $this->oauth_clients->create(
			array(
				'client_name'   => $name,
				'redirect_uris' => array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $uris ) ) ),
				'confidential'  => $this->post_flag( 'sokket_confidential' ),
				'created_by'    => get_current_user_id(),
			)
		);

		if ( is_wp_error( $client ) ) {
			$this->redirect( 'oauth', 'oauth_client_invalid' );
		}

		// The secret is shown once, the same way manual tokens are.
		if ( ! empty( $client['client_secret'] ) ) {
			set_transient( 'sokket_new_client_' . get_current_user_id(), $client, 5 * MINUTE_IN_SECONDS );
		}

		$this->redirect( 'oauth', 'oauth_client_created' );
	}

	/**
	 * Save what an OAuth client may do with each write tool.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function handle_update_oauth_client() {
		$this->verify_request( 'sokket_update_oauth_client' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$posted = isset( $_POST['sokket_modes'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['sokket_modes'] ) ) : array();
		$modes  = array();

		foreach ( $this->registry->get_tools() as $name => $tool ) {
			if ( ! empty( $tool['is_write'] ) && isset( $posted[ $name ] ) ) {
				$modes[ $name ] = $posted[ $name ];
			}
		}

		$this->oauth_clients->update_modes( $this->post_int( 'sokket_client' ), $modes );

		$this->redirect( 'oauth', 'oauth_client_updated' );
	}

	/**
	 * Delete an OAuth client and everything it was granted.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function handle_delete_oauth_client() {
		$this->verify_request( 'sokket_delete_oauth_client' );

		$this->oauth_clients->delete( $this->post_int( 'sokket_client' ) );

		$this->redirect( 'oauth', 'oauth_client_deleted' );
	}

	/**
	 * Revoke every token behind one connection.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function handle_revoke_oauth_grant() {
		$this->verify_request( 'sokket_revoke_oauth_grant' );

		$user_id   = $this->post_int( 'sokket_user' );
		$client_id = $this->post_text( 'sokket_client_id' );

		if ( $user_id > 0 && '' !== $client_id ) {
			$this->oauth_tokens->revoke_for_user( $user_id, $client_id );
		}

		$this->redirect( 'oauth', 'oauth_grant_revoked' );
	}

	/**
	 * Prepend a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @since 1.4.1
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ),
			esc_html__( 'Settings', 'sokket-site-connector-for-mcp' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Register the top-level menu.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_menu() {
		$hooks = array();

		$hooks[] = add_menu_page(
			__( 'Sokket – Site Connector for MCP', 'sokket-site-connector-for-mcp' ),
			__( 'Sokket', 'sokket-site-connector-for-mcp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_dashboard_page' ),
			'dashicons-networking',
			80
		);

		$hooks[] = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Dashboard', 'sokket-site-connector-for-mcp' ),
			__( 'Dashboard', 'sokket-site-connector-for-mcp' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		$hooks[] = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Settings', 'sokket-site-connector-for-mcp' ),
			__( 'Settings', 'sokket-site-connector-for-mcp' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( $this, 'render_settings_page' )
		);

		$hooks[] = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Connections', 'sokket-site-connector-for-mcp' ),
			__( 'Connections', 'sokket-site-connector-for-mcp' ),
			'manage_options',
			self::CONNECTIONS_SLUG,
			array( $this, 'render_connections_page' )
		);

		$waiting = ApprovalsScreen::waiting();
		$hooks[] = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Approvals', 'sokket-site-connector-for-mcp' ),
			__( 'Approvals', 'sokket-site-connector-for-mcp' ) . ( $waiting ? ' <span class="awaiting-mod">' . number_format_i18n( $waiting ) . '</span>' : '' ),
			'manage_options',
			self::APPROVALS_SLUG,
			array( $this, 'render_approvals_page' )
		);

		// Last on purpose: a record to look back at, not a place to configure.
		$hooks[] = add_submenu_page(
			self::PAGE_SLUG,
			__( 'Logs', 'sokket-site-connector-for-mcp' ),
			__( 'Logs', 'sokket-site-connector-for-mcp' ),
			'manage_options',
			self::LOGS_SLUG,
			array( $this, 'render_logs_page' )
		);

		// add_submenu_page() returns false when the capability check fails.
		self::$screen_ids = array_values( array_unique( array_filter( $hooks ) ) );
	}

	/**
	 * Admin screen IDs that belong to the plugin.
	 *
	 * @since 1.1.0
	 * @return string[]
	 */
	public static function get_screen_ids() {
		/**
		 * Filters the admin screens treated as plugin screens.
		 *
		 * @since 1.1.0
		 *
		 * @param string[] $screen_ids Screen IDs / hook suffixes.
		 */
		return apply_filters( 'sokket_screen_ids', self::$screen_ids );
	}

	/**
	 * Tab registry, keyed by the admin page that owns each group.
	 *
	 * @since 1.1.0
	 * @return array<string,array<string,string>>
	 */
	public static function get_tab_map() {
		return array(
			self::SETTINGS_SLUG    => array(
				'general' => __( 'General', 'sokket-site-connector-for-mcp' ),
				'access'  => __( 'Access', 'sokket-site-connector-for-mcp' ),
			),
			self::CONNECTIONS_SLUG => array(
				'oauth'   => __( 'OAuth', 'sokket-site-connector-for-mcp' ),
				'clients' => __( 'Connect your AI client', 'sokket-site-connector-for-mcp' ),
			),
			self::APPROVALS_SLUG   => array(
				'approvals' => __( 'Approvals', 'sokket-site-connector-for-mcp' ),
			),
			self::LOGS_SLUG        => array(
				'logs'    => __( 'Activity', 'sokket-site-connector-for-mcp' ),
				'changes' => __( 'Changes', 'sokket-site-connector-for-mcp' ),
			),
		);
	}

	/**
	 * Which admin page owns a given tab.
	 *
	 * @since 1.1.0
	 *
	 * @param string $tab Tab slug.
	 * @return string Admin page slug.
	 */
	public static function page_for_tab( $tab ) {
		foreach ( self::get_tab_map() as $sokket_page => $sokket_tabs ) {
			if ( isset( $sokket_tabs[ $tab ] ) ) {
				return $sokket_page;
			}
		}

		return self::SETTINGS_SLUG;
	}

	/**
	 * Render the shared admin header.
	 *
	 * Hooked on `in_admin_header` so it appears above the notice area on every
	 * plugin screen.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function render_header() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::get_screen_ids(), true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, used to mark the active nav item.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		require SOKKET_PLUGIN_DIR . 'includes/Admin/views/header.php';
	}

	/**
	 * Render the shared admin sidebar.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function render_aside() {
		require SOKKET_PLUGIN_DIR . 'includes/Admin/views/aside.php';
	}

	/**
	 * Enqueue admin assets on our screens only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, self::get_screen_ids(), true ) ) {
			return;
		}

		wp_enqueue_style(
			'sokket-admin',
			SOKKET_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SOKKET_VERSION
		);
		wp_style_add_data( 'sokket-admin', 'rtl', 'replace' );

		wp_enqueue_script(
			'sokket-admin',
			SOKKET_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			SOKKET_VERSION,
			true
		);

		wp_localize_script(
			'sokket-admin',
			'sokketAdmin',
			array(
				'endpoint' => esc_url_raw( rest_url( Controller::REST_NAMESPACE . Controller::ROUTE ) ),
				'i18n'     => array(
					'copied'      => __( 'Copied!', 'sokket-site-connector-for-mcp' ),
					'copyFailed'  => __( 'Copy failed — select and copy manually.', 'sokket-site-connector-for-mcp' ),
					'testing'     => __( 'Testing…', 'sokket-site-connector-for-mcp' ),
					'testOk'      => __( 'Endpoint reachable. Authentication is enforced as expected.', 'sokket-site-connector-for-mcp' ),
					'testAuthOk'  => __( 'Endpoint reachable and responding to MCP requests.', 'sokket-site-connector-for-mcp' ),
					'testBlocked' => __( 'Endpoint did not return a JSON response. A security plugin, firewall, or permalink issue may be blocking the REST API.', 'sokket-site-connector-for-mcp' ),
					'testFailed'  => __( 'Could not reach the endpoint from your browser.', 'sokket-site-connector-for-mcp' ),
					'disabled'    => __( 'The server is disabled. Enable it and save first.', 'sokket-site-connector-for-mcp' ),
				),
			)
		);
	}

	/**
	 * Render the Dashboard page.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$endpoint_url  = rest_url( Controller::REST_NAMESPACE . Controller::ROUTE );
		$is_enabled    = Settings::is_enabled();
		$oauth_enabled = Settings::is_oauth_enabled();
		$tools         = $this->registry->get_tools();
		$token_rows    = $this->tokens->get_all();
		$oauth_grants  = $this->oauth_tokens->active_grants();
		$audit_rows    = $this->audit->get_recent( 10 );
		$waiting       = ApprovalsScreen::waiting();

		// Resolve client display names once so the view needs no repository access.
		$client_names = array();
		foreach ( $this->oauth_clients->all() as $sokket_client ) {
			$client_names[ $sokket_client['client_id'] ] = $sokket_client['client_name'];
		}

		require SOKKET_PLUGIN_DIR . 'includes/Admin/views/dashboard.php';
	}

	/**
	 * Render the Settings page (Connection + Access tabs).
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function render_settings_page() {
		$this->render_tabbed_page( self::SETTINGS_SLUG );
	}

	/**
	 * Render the Connections page (OAuth + AI Clients tabs).
	 *
	 * @since 1.1.0
	 * @return void
	 */
	public function render_connections_page() {
		$this->render_tabbed_page( self::CONNECTIONS_SLUG );
	}

	/**
	 * Render the Approvals page.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function render_approvals_page() {
		$this->render_tabbed_page( self::APPROVALS_SLUG );
	}

	/**
	 * Render the Logs page.
	 *
	 * @since 1.6.0
	 * @return void
	 */
	public function render_logs_page() {
		$this->render_tabbed_page( self::LOGS_SLUG );
	}

	/**
	 * Render a tabbed admin page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $page_slug Admin page slug that owns the tabs.
	 * @return void
	 */
	private function render_tabbed_page( $page_slug ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab_map     = self::get_tab_map();
		$tabs        = $tab_map[ $page_slug ];
		$default_tab = (string) array_key_first( $tabs );

		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default_tab; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		if ( ! isset( $tabs[ $current_tab ] ) ) {
			$current_tab = $default_tab;
		}

		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice key, mapped to a fixed message list.

		// Data used by the views.
		$endpoint_url = rest_url( Controller::REST_NAMESPACE . Controller::ROUTE );
		$is_enabled   = Settings::is_enabled();
		$tools        = $this->registry->get_tools();
		$token_rows   = $this->tokens->get_all();
		$audit_rows   = $this->audit->get_recent( self::LOGS_SLUG === $page_slug ? 200 : 20 );
		$new_token    = $this->pull_new_token();
		$edit_token   = null;

		// OAuth tab data.
		$oauth_enabled   = Settings::is_oauth_enabled();
		$oauth_clients   = $this->oauth_clients->all();
		$oauth_grants    = $this->oauth_tokens->active_grants();
		$oauth_metadata  = home_url( '/.well-known/oauth-protected-resource' );
		$oauth_authorize = Discovery::authorize_url();
		$new_client      = get_transient( 'sokket_new_client_' . get_current_user_id() );

		if ( $new_client ) {
			delete_transient( 'sokket_new_client_' . get_current_user_id() );
		}

		$change_ids = array();
		$change     = null;

		if ( self::APPROVALS_SLUG === $page_slug ) {
			$connection_labels = ChangeView::connection_labels( $token_rows, $oauth_clients, wp_list_pluck( ( new PendingStore() )->all( ApprovalsScreen::PER_PAGE ), 'connection' ) );
		}

		if ( self::LOGS_SLUG === $page_slug ) {
			$change_ids        = 'logs' === $current_tab ? $this->changes->for_audit( wp_list_pluck( $audit_rows, 'id' ) ) : array();
			$connection_labels = ChangeView::connection_labels( $token_rows, $oauth_clients, $this->changes->connections() );
			$change_per_page   = 20;

			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
			$change_page       = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
			$change_connection = isset( $_GET['connection'] ) ? sanitize_text_field( wp_unslash( $_GET['connection'] ) ) : '';
			$change            = isset( $_GET['change'] ) ? $this->changes->get( absint( wp_unslash( $_GET['change'] ) ) ) : null;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			$change_connection = isset( $connection_labels[ $change_connection ] ) ? $change_connection : '';
			$change_filter     = array( 'connection' => $change_connection );
			$change_total      = 'changes' === $current_tab ? $this->changes->count( $change_filter ) : 0;
			$change_rows       = $change_total ? $this->changes->query(
				$change_filter + array(
					'limit'  => $change_per_page,
					'offset' => ( $change_page - 1 ) * $change_per_page,
				)
			) : array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection of which token's permissions form to show.
		$edit_token_id = isset( $_GET['edit_token'] ) ? absint( wp_unslash( $_GET['edit_token'] ) ) : 0;
		if ( $edit_token_id > 0 ) {
			$edit_token = $this->tokens->get( $edit_token_id );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection of which client's permissions form to show.
		$edit_client_id = isset( $_GET['edit_client'] ) ? absint( wp_unslash( $_GET['edit_client'] ) ) : 0;
		$edit_client    = null;

		foreach ( $edit_client_id ? $oauth_clients : array() as $oauth_client ) {
			$edit_client = (int) $oauth_client['id'] === $edit_client_id ? $oauth_client : $edit_client;
		}

		require SOKKET_PLUGIN_DIR . 'includes/Admin/views/page.php';
	}

	/**
	 * Save the General tab settings.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_save_settings() {
		$this->verify_request( 'sokket_save_settings' );

		Settings::save(
			array(
				'enabled'       => $this->post_flag( 'sokket_enabled' ),
				'oauth_enabled' => $this->post_flag( 'sokket_oauth_enabled' ),
			)
		);

		$this->redirect( 'general', 'settings_saved' );
	}

	/**
	 * Save the integration switches.
	 *
	 * @since 1.6.0
	 * @return void
	 */
	public function handle_save_integrations() {
		$this->verify_request( 'sokket_save_integrations' );

		$choices = array();

		foreach ( Manager::all() as $integration ) {
			if ( $integration->is_available() ) {
				$choices[ $integration->id() ] = $this->post_flag( 'sokket_integration_' . $integration->id() );
			}
		}

		// Keep the choices of integrations whose plugin is inactive right now.
		$stored = Settings::all();
		$stored = is_array( $stored['integrations'] ) ? $stored['integrations'] : array();

		Settings::save(
			array(
				'integrations'       => array_merge( $stored, $choices ),
				'sensitive_wildcard' => $this->post_flag( 'sokket_sensitive_wildcard' ),
			)
		);

		$this->redirect( 'general', 'integrations_saved' );
	}

	/**
	 * Save who gets an email when a call waits for approval.
	 *
	 * @since 1.9.0
	 * @return void
	 */
	public function handle_save_alerts() {
		$this->verify_request( 'sokket_save_alerts' );

		$email = $this->post_flag( 'sokket_approval_mail' ) ? sanitize_email( $this->post_text( 'sokket_approval_email' ) ) : '';

		if ( '' === $email && $this->post_flag( 'sokket_approval_mail' ) ) {
			$this->redirect( 'general', 'email_invalid' );
		}

		Settings::save( array( 'approval_email' => $email ) );

		$this->redirect( 'general', 'settings_saved' );
	}

	/**
	 * Create a token.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_create_token() {
		$this->verify_request( 'sokket_create_token' );

		$label   = $this->post_text( 'sokket_label' );
		$user_id = $this->post_int( 'sokket_user' );

		if ( '' === $label || $user_id < 1 ) {
			$this->redirect( 'access', 'token_invalid' );
		}

		list( $allowed, $approval ) = $this->read_tools_from_post();

		$result = $this->tokens->create( $label, $user_id, $allowed, $this->post_flag( 'sokket_read_only' ), $approval );

		if ( is_wp_error( $result ) ) {
			$this->redirect( 'access', 'token_failed' );
		}

		// Hold the plaintext for a single display on the next page load.
		set_transient( 'sokket_new_token_' . get_current_user_id(), $result['token'], 2 * MINUTE_IN_SECONDS );

		$this->redirect( 'access', 'token_created' );
	}

	/**
	 * Update a token's permissions.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_update_token() {
		$this->verify_request( 'sokket_update_token' );

		$token_id = $this->post_int( 'sokket_token_id' );

		if ( $token_id < 1 || ! $this->tokens->get( $token_id ) ) {
			$this->redirect( 'access', 'token_missing' );
		}

		list( $allowed, $approval ) = $this->read_tools_from_post();

		$this->tokens->update_permissions( $token_id, $allowed, $this->post_flag( 'sokket_read_only' ), $approval );

		$this->redirect( 'access', 'token_updated' );
	}

	/**
	 * Revoke a token.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_revoke_token() {
		$this->verify_request( 'sokket_revoke_token' );

		$this->tokens->revoke( $this->post_int( 'sokket_token_id' ) );

		$this->redirect( 'access', 'token_revoked' );
	}

	/**
	 * Delete a token permanently.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_delete_token() {
		$this->verify_request( 'sokket_delete_token' );

		$this->tokens->delete( $this->post_int( 'sokket_token_id' ) );

		$this->redirect( 'access', 'token_deleted' );
	}

	/**
	 * Clear the audit log.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_clear_audit() {
		$this->verify_request( 'sokket_clear_audit' );

		$this->audit->clear();
		$this->changes->clear();

		$this->redirect( 'logs', 'audit_cleared' );
	}

	/**
	 * Revert one change.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	public function handle_revert_change() {
		$id = $this->post_int( 'sokket_change' );
		$this->verify_request( 'sokket_revert_change_' . $id );

		$reverter = new Reverter( $this->changes );
		$force    = $this->post_flag( 'sokket_force' );
		$result   = $reverter->run_as_admin(
			$this->audit,
			'revert_change',
			static function () use ( $reverter, $id, $force ) {
				return $reverter->revert( $id, $force );
			}
		);

		if ( is_wp_error( $result ) ) {
			self::hold_message( $result->get_error_message(), 'error' );
		}

		$this->redirect( 'changes', is_wp_error( $result ) ? 'held' : 'change_reverted', array( 'change' => $id ) );
	}

	/**
	 * Revert everything one connection did in a period.
	 *
	 * @since 1.7.0
	 * @return void
	 */
	public function handle_revert_recent() {
		$this->verify_request( 'sokket_revert_recent' );

		$connection = $this->post_text( 'sokket_connection' );
		$minutes    = min( 10080, $this->post_int( 'sokket_minutes' ) );
		$reverter   = new Reverter( $this->changes );
		$report     = $reverter->run_as_admin(
			$this->audit,
			'revert_recent_changes',
			static function () use ( $reverter, $connection, $minutes ) {
				return $reverter->revert_recent( $connection, $minutes );
			}
		);

		$count   = count( $report['reverted'] );
		$message = $count
			/* translators: %d: number of changes. */
			? sprintf( _n( '%d change reverted.', '%d changes reverted.', $count, 'sokket-site-connector-for-mcp' ), $count )
			: __( 'Nothing was reverted.', 'sokket-site-connector-for-mcp' );

		foreach ( $report['refused'] as $refused ) {
			$message .= "\n" . sprintf(
				/* translators: 1: change id, 2: reason. */
				__( 'Change #%1$d was skipped. %2$s', 'sokket-site-connector-for-mcp' ),
				$refused['id'],
				$refused['reason']
			);
		}

		if ( $report['more'] ) {
			$message .= "\n" . __( 'There are more changes in this period. Run it again to continue.', 'sokket-site-connector-for-mcp' );
		}

		self::hold_message( $message, $report['refused'] ? 'warning' : 'success' );
		$this->redirect( 'changes', 'held', array( 'connection' => rawurlencode( $connection ) ) );
	}

	/**
	 * Keep a message for the next page load.
	 *
	 * @since 1.7.0
	 *
	 * @param string $message Message.
	 * @param string $type    Notice type.
	 * @return void
	 */
	public static function hold_message( $message, $type ) {
		set_transient( 'sokket_message_' . get_current_user_id(), array( $message, $type ), 2 * MINUTE_IN_SECONDS );
	}

	/**
	 * Map a notice key to its message and type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $notice Notice key.
	 * @return array|null Array with message and type, or null.
	 */
	public static function notice_message( $notice ) {
		if ( 'held' === $notice ) {
			$key  = 'sokket_message_' . get_current_user_id();
			$held = get_transient( $key );
			delete_transient( $key );

			return is_array( $held ) ? $held : null;
		}

		$notices = array(
			'settings_saved'       => array( __( 'Settings saved.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'integrations_saved'   => array( __( 'Integrations saved. Existing bearer tokens get new tools only when you tick them on Settings → Access.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'email_invalid'        => array( __( 'Enter a valid email address for the approval emails.', 'sokket-site-connector-for-mcp' ), 'error' ),
			'token_created'        => array( __( 'Token created. Copy it now — it will not be shown again.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'token_updated'        => array( __( 'Token permissions updated.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'token_revoked'        => array( __( 'Token revoked.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'token_deleted'        => array( __( 'Token deleted.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'token_invalid'        => array( __( 'A label and a user are required to create a token.', 'sokket-site-connector-for-mcp' ), 'error' ),
			'token_failed'         => array( __( 'The token could not be created.', 'sokket-site-connector-for-mcp' ), 'error' ),
			'token_missing'        => array( __( 'That token no longer exists.', 'sokket-site-connector-for-mcp' ), 'error' ),
			'audit_cleared'        => array( __( 'Logs and change history cleared.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'change_reverted'      => array( __( 'Change reverted.', 'sokket-site-connector-for-mcp' ), 'success' ),

			'oauth_client_created' => array( __( 'OAuth client created.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'oauth_client_updated' => array( __( 'Client permissions updated.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'oauth_client_deleted' => array( __( 'OAuth client deleted, along with every connection it held.', 'sokket-site-connector-for-mcp' ), 'success' ),
			'oauth_client_invalid' => array( __( 'A name and at least one valid redirect URI are required. Plaintext HTTP is only allowed on localhost.', 'sokket-site-connector-for-mcp' ), 'error' ),
			'oauth_grant_revoked'  => array( __( 'Connection revoked. The client must be authorized again.', 'sokket-site-connector-for-mcp' ), 'success' ),
		);

		return isset( $notices[ $notice ] ) ? $notices[ $notice ] : null;
	}

	/**
	 * Nonce and capability check for admin-post handlers.
	 *
	 * @since 1.0.0
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function verify_request( $action ) {
		check_admin_referer( $action );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'sokket-site-connector-for-mcp' ) );
		}
	}

	/**
	 * Read the checked tools from a submitted form.
	 *
	 * @since 1.0.0
	 * @return array[] Names of the allowed tools, and of those that need approval.
	 */
	private function read_tools_from_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request() before this runs.
		$raw = isset( $_POST['sokket_tools'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['sokket_tools'] ) ) : array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request() before this runs.
		$modes    = isset( $_POST['sokket_modes'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['sokket_modes'] ) ) : array();
		$tools    = $this->registry->get_tools();
		$allowed  = array_values( array_intersect( $raw, array_keys( $tools ) ) );
		$approval = array();

		foreach ( $allowed as $name ) {
			if ( ! empty( $tools[ $name ]['is_write'] ) && ToolModes::ON !== ( isset( $modes[ $name ] ) ? $modes[ $name ] : ToolModes::default_for( $tools[ $name ] ) ) ) {
				$approval[] = $name;
			}
		}

		// Without it the agent could not find out what was decided.
		if ( $approval && ! in_array( 'get_pending_action', $allowed, true ) ) {
			$allowed[] = 'get_pending_action';
		}

		return array( $allowed, $approval );
	}

	/**
	 * Read a sanitized text field from the verified form submission.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key POST field name.
	 * @return string
	 */
	private function post_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request() before this runs.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Read a non-negative integer from the verified form submission.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key POST field name.
	 * @return int
	 */
	private function post_int( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request() before this runs.
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0;
	}

	/**
	 * Whether a checkbox was checked in the verified form submission.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key POST field name.
	 * @return bool
	 */
	private function post_flag( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in verify_request() before this runs.
		return isset( $_POST[ $key ] );
	}

	/**
	 * Fetch and delete the one-time plaintext token for display.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private function pull_new_token() {
		$key   = 'sokket_new_token_' . get_current_user_id();
		$token = get_transient( $key );

		if ( false === $token ) {
			return '';
		}

		delete_transient( $key );

		return (string) $token;
	}

	/**
	 * Redirect back to the admin page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $tab    Target tab.
	 * @param string $notice Notice key.
	 * @param array  $args   Optional. Further query arguments.
	 * @return void
	 */
	private function redirect( $tab, $notice, array $args = array() ) {
		wp_safe_redirect(
			add_query_arg(
				$args + array(
					'page'   => self::page_for_tab( $tab ),
					'tab'    => $tab,
					'notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
