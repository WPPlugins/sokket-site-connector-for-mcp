<?php
/**
 * Uninstall routine: remove all plugin data.
 *
 * @package SOKKET
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Drop the plugin tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-off removal of this plugin's own tables and options on uninstall; table names are plugin-controlled.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_tokens" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_audit_log" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_changes" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_pending" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_oauth_clients" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_oauth_codes" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sokket_oauth_tokens" );

// Remove the scheduled OAuth cleanup.
wp_clear_scheduled_hook( 'sokket_oauth_cleanup' );

// Delete options.
delete_option( 'sokket_settings' );
delete_option( 'sokket_version' );

// Delete the hidden-notice state of every user.
delete_metadata( 'user', 0, '_sokket_notices', '', true );

// Delete transients (sessions, rate limits, one-time token display).
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_sokket_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_sokket_' ) . '%'
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

wp_cache_flush();
