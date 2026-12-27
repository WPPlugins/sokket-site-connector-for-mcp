<?php
/**
 * Plugin bootstrap.
 *
 * @package SOKKET
 */

namespace SOKKET;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin services together.
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Get the shared plugin instance.
	 *
	 * @since 1.0.0
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor; use instance().
	 */
	private function __construct() {}

	/**
	 * Register all hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Installer::maybe_upgrade();

		$token_manager = new Auth\TokenManager();
		$oauth_clients = new OAuth\ClientRepository();
		$oauth_tokens  = new OAuth\TokenRepository();
		$authenticator = new Auth\Authenticator( $token_manager, $oauth_tokens );
		$guard         = new Auth\PermissionGuard();
		$registry      = new Tools\Registry();
		$audit_log     = new Audit\AuditLog();
		$changes       = new History\ChangeStore();
		$pending       = new Approvals\PendingStore();
		$approvals     = new Approvals\Approvals( $pending, $registry, $guard, $audit_log, $authenticator );
		$server        = new Mcp\Server( $registry, $guard, $audit_log, $changes, $approvals );
		$controller    = new Rest\Controller( $server, $authenticator );

		add_action( 'rest_api_init', array( $controller, 'register_routes' ) );

		// OAuth 2.1 authorization server.
		$oauth_rest = new OAuth\RestEndpoints( $oauth_clients, $oauth_tokens );
		add_action( 'rest_api_init', array( $oauth_rest, 'register_routes' ) );

		$discovery = new OAuth\Discovery();
		$discovery->register();

		$consent = new OAuth\Consent( $oauth_clients, $oauth_tokens );
		$consent->register();

		add_action( 'sokket_oauth_cleanup', array( $oauth_tokens, 'cleanup' ) );
		add_action( 'sokket_oauth_cleanup', array( $changes, 'prune' ) );
		add_action( 'sokket_oauth_cleanup', array( $pending, 'prune' ) );
		if ( ! wp_next_scheduled( 'sokket_oauth_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sokket_oauth_cleanup' );
		}

		if ( is_admin() ) {
			$admin = new Admin\Admin( $token_manager, $registry, $audit_log, $oauth_clients, $oauth_tokens, $changes );
			$admin->init();

			$approvals_screen = new Admin\ApprovalsScreen( $pending, $approvals, $server );
			$approvals_screen->init();

			$notices = new Admin\Notices();
			$notices->init();
		}
	}
}
