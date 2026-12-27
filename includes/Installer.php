<?php
/**
 * Activation, upgrade, and deactivation routines.
 *
 * @package SOKKET
 */

namespace SOKKET;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the plugin tables and default options.
 *
 * @since 1.0.0
 */
final class Installer {

	const VERSION_OPTION = 'sokket_version';

	/**
	 * Tokens table name (with prefix).
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function tokens_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_tokens';
	}

	/**
	 * Audit log table name (with prefix).
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function audit_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_audit_log';
	}

	/**
	 * Change history table name (with prefix).
	 *
	 * @since 1.7.0
	 * @return string
	 */
	public static function changes_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_changes';
	}

	/**
	 * Table of calls that wait for approval (with prefix).
	 *
	 * @since 1.9.0
	 * @return string
	 */
	public static function pending_table() {
		global $wpdb;

		return $wpdb->prefix . 'sokket_pending';
	}

	/**
	 * Activation callback: create tables and defaults.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function activate() {
		self::create_tables();

		// The server ships disabled; the admin must switch it on explicitly.
		if ( false === get_option( Settings::OPTION, false ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}

		update_option( self::VERSION_OPTION, SOKKET_VERSION );
	}

	/**
	 * Run upgrade routines when the stored version is stale.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) === SOKKET_VERSION ) {
			return;
		}

		self::create_tables();
		update_option( self::VERSION_OPTION, SOKKET_VERSION );
	}

	/**
	 * Deactivation callback: clear plugin transients.
	 *
	 * Tokens, settings, and the audit log are preserved; uninstall.php
	 * removes those when the plugin is deleted.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function deactivate() {
		global $wpdb;

		wp_clear_scheduled_hook( 'sokket_oauth_cleanup' );

		// Remove volatile session and rate-limit transients only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup of this plugin's own transients on deactivation.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_sokket_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_sokket_' ) . '%'
			)
		);
	}

	/**
	 * Create or update the plugin tables via dbDelta().
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		$charset_collate    = $wpdb->get_charset_collate();
		$tokens_table       = self::tokens_table();
		$audit_table        = self::audit_table();
		$changes_table      = self::changes_table();
		$pending_table      = self::pending_table();
		$clients_table      = OAuth\ClientRepository::table();
		$codes_table        = OAuth\TokenRepository::codes_table();
		$oauth_tokens_table = OAuth\TokenRepository::tokens_table();

		$sql = "CREATE TABLE {$tokens_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(190) NOT NULL,
			token_hash char(64) NOT NULL,
			token_prefix varchar(20) NOT NULL,
			wp_user_id bigint(20) unsigned NOT NULL,
			allowed_tools longtext NULL,
			approval_tools longtext NULL,
			read_only tinyint(1) NOT NULL DEFAULT 1,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			last_used_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY wp_user_id (wp_user_id),
			KEY is_active (is_active)
		) {$charset_collate};
		CREATE TABLE {$audit_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tool_name varchar(190) NOT NULL,
			outcome varchar(20) NOT NULL DEFAULT 'success',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY token_id (token_id),
			KEY created_at (created_at)
		) {$charset_collate};
		CREATE TABLE {$changes_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			audit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			connection varchar(100) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tool_name varchar(190) NOT NULL,
			object_keys longtext NULL,
			is_revert tinyint(1) NOT NULL DEFAULT 0,
			data longtext NULL,
			created_at datetime NOT NULL,
			reverted_at datetime NULL DEFAULT NULL,
			reverted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY audit_id (audit_id),
			KEY connection (connection),
			KEY created_at (created_at)
		) {$charset_collate};
		CREATE TABLE {$pending_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			connection varchar(100) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tool_name varchar(190) NOT NULL,
			arguments longtext NULL,
			call_hash char(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY connection (connection),
			KEY call_hash (call_hash),
			KEY expires_at (expires_at)
		) {$charset_collate};
		CREATE TABLE {$clients_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id varchar(64) NOT NULL,
			client_secret_hash varchar(64) NOT NULL DEFAULT '',
			client_name varchar(190) NOT NULL,
			redirect_uris longtext NULL,
			tool_modes longtext NULL,
			is_confidential tinyint(1) NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			last_used_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY client_id (client_id),
			KEY created_at (created_at)
		) {$charset_collate};
		CREATE TABLE {$codes_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			code_hash char(64) NOT NULL,
			client_id varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			redirect_uri text NOT NULL,
			code_challenge varchar(190) NOT NULL,
			code_challenge_method varchar(10) NOT NULL DEFAULT 'S256',
			scope varchar(190) NOT NULL DEFAULT '',
			read_only tinyint(1) NOT NULL DEFAULT 1,
			resource text NULL,
			is_used tinyint(1) NOT NULL DEFAULT 0,
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code_hash (code_hash),
			KEY client_id (client_id),
			KEY expires_at (expires_at)
		) {$charset_collate};
		CREATE TABLE {$oauth_tokens_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			token_type varchar(10) NOT NULL,
			client_id varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			scope varchar(190) NOT NULL DEFAULT '',
			read_only tinyint(1) NOT NULL DEFAULT 1,
			code_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_revoked tinyint(1) NOT NULL DEFAULT 0,
			last_used_at datetime NULL DEFAULT NULL,
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY client_user (client_id,user_id),
			KEY code_id (code_id),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
