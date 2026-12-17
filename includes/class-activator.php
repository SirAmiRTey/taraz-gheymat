<?php
/**
 * Plugin activation and database schema management.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 *
 * Handles table creation and automatic schema upgrades (including ZIP replacements).
 */
class Activator {

	/**
	 * Database schema version option key.
	 *
	 * @var string
	 */
	const DB_VERSION_OPTION = 'tz_gheymat_db_version';

	/**
	 * Target database schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Table name suffix (without $wpdb->prefix).
	 *
	 * @var string
	 */
	const TABLE_SUFFIX = 'tz_gheymat_history';

	/**
	 * Get full prefixed history table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Plugin activation hook callback.
	 *
	 * @return void
	 */
	public static function activate() {
		self::maybe_upgrade( true );
	}

	/**
	 * Ensure the custom database table exists and is up to date.
	 *
	 * Called on both plugin activation and admin_init so manual ZIP replacement
	 * automatically creates or upgrades the schema.
	 *
	 * @param bool $force Force dbDelta execution regardless of stored version.
	 * @return void
	 */
	public static function maybe_upgrade( $force = false ) {
		$installed_version = get_option( self::DB_VERSION_OPTION, '' );

		if ( ! $force && self::DB_VERSION === $installed_version && self::table_exists() ) {
			return;
		}

		self::create_or_update_tables();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Check whether the history table currently exists in the database.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;

		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
		);

		return ( $found === $table_name );
	}

	/**
	 * Execute dbDelta to create or upgrade the history table.
	 *
	 * @return void
	 */
	private static function create_or_update_tables() {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			batch_uid VARCHAR(36) NOT NULL,
			operation_type VARCHAR(32) NOT NULL DEFAULT 'bulk',
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			user_display VARCHAR(120) NOT NULL DEFAULT '',
			rule_summary VARCHAR(255) NOT NULL DEFAULT '',
			rule_payload LONGTEXT NOT NULL,
			affected_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
			skipped_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
			items_json LONGTEXT NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'in_progress',
			created_at DATETIME NOT NULL,
			reverted_at DATETIME NULL DEFAULT NULL,
			reverted_by BIGINT(20) UNSIGNED NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY batch_uid (batch_uid),
			KEY status_created (status, created_at),
			KEY user_id (user_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
