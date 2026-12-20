<?php
/**
 * Removes all Vernabridge data when the plugin is deleted.
 *
 * @package Vernabridge
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'translations', 'jobs', 'activity', 'cache' ) as $vernabridge_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'vernabridge_' . $vernabridge_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SchemaChange
}

delete_option( 'vernabridge_settings' );
delete_option( 'vernabridge_db_version' );
delete_option( 'vernabridge_queue_lock' );
delete_option( 'vernabridge_working_model' );
delete_transient( 'vernabridge_ai_status' );
delete_transient( 'vernabridge_bad_models' );
delete_transient( 'vernabridge_flush_rewrite' );
wp_clear_scheduled_hook( 'vernabridge_process_queue' );
wp_clear_scheduled_hook( 'vernabridge_daily' );
