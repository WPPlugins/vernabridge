<?php
/**
 * Database installer and lifecycle hooks.
 *
 * @package Vernabridge
 */

namespace Vernabridge;

defined( 'ABSPATH' ) || exit;

/**
 * Creates custom tables and default settings.
 */
class Installer {

	/**
	 * Activation callback.
	 */
	public static function activate() {
		self::create_tables();
		Settings::ensure_defaults();
		update_option( 'vernabridge_db_version', VERNABRIDGE_DB_VERSION, false );
		Queue\Queue::schedule();
		set_transient( 'vernabridge_flush_rewrite', 1, MINUTE_IN_SECONDS );
	}

	/**
	 * Deactivation callback.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Queue\Queue::CRON_HOOK );
	}

	/**
	 * Runs table migrations when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'vernabridge_db_version' ) !== VERNABRIDGE_DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Returns a fully qualified table name.
	 *
	 * @param string $name Short name: translations, jobs, activity, cache.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'vernabridge_' . $name;
	}

	/**
	 * Creates or updates custom tables with dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = self::table( 'translations' );
		$j       = self::table( 'jobs' );
		$a       = self::table( 'activity' );
		$c       = self::table( 'cache' );

		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				object_type varchar(20) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				field varchar(191) NOT NULL,
				language varchar(12) NOT NULL,
				source_hash char(32) NOT NULL,
				source_text longtext NULL,
				translated longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'translated',
				is_manual tinyint(1) NOT NULL DEFAULT 0,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY object_field_lang (object_type,object_id,field,language),
				KEY lang_status (language,status),
				KEY object_lookup (object_type,object_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$j} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				object_type varchar(20) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				language varchar(12) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'queued',
				priority tinyint(3) unsigned NOT NULL DEFAULT 10,
				attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
				error text NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				available_at datetime NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status_available (status,available_at,priority),
				KEY object_lang (object_type,object_id,language)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$a} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				object_type varchar(20) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				language varchar(12) NOT NULL DEFAULT '',
				action varchar(30) NOT NULL,
				level varchar(10) NOT NULL DEFAULT 'info',
				message text NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY created (created_at),
				KEY level (level)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$c} (
				hash char(32) NOT NULL,
				language varchar(12) NOT NULL,
				translated longtext NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (hash)
			) {$charset};"
		);
	}
}
