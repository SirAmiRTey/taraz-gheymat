<?php
/**
 * Uninstall routine for TarazGheymat.
 *
 * Drops the custom history table, removes DB version option,
 * and cleans up any active job transients.
 *
 * @package SirAmirTey\TarazGheymat
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$table_name = $wpdb->prefix . 'tz_gheymat_history';

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS `{$table_name}`" );

delete_option( 'tz_gheymat_db_version' );

$job_like         = $wpdb->esc_like( '_transient_tz_gheymat_job_' ) . '%';
$job_timeout_like = $wpdb->esc_like( '_transient_timeout_tz_gheymat_job_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$job_like,
		$job_timeout_like
	)
);
