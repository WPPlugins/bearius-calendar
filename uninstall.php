<?php
/**
 * Uninstall: removes settings, the date index and import data only when the
 * user enabled that option. Events and images are never deleted.
 *
 * @package BeariusCalendar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bcal_settings = get_option( 'bcal_settings', array() );

// Work files of imports (temporary, never needed without the plugin).
$bcal_uploads = wp_upload_dir( null, false );
if ( ! empty( $bcal_uploads['basedir'] ) ) {
	// The folder has a random name since 1.1.0 ("bcal-import-..."); older
	// versions used "bcal-import".
	$bcal_dirs = (array) glob( trailingslashit( $bcal_uploads['basedir'] ) . 'bcal-import*', GLOB_ONLYDIR );
	foreach ( $bcal_dirs as $bcal_dir ) {
		if ( ! $bcal_dir || ! preg_match( '/^bcal-import(-[a-z0-9]{20})?$/', basename( $bcal_dir ) ) ) {
			continue;
		}
		foreach ( (array) scandir( $bcal_dir ) as $bcal_file ) {
			if ( is_string( $bcal_file ) && is_file( $bcal_dir . '/' . $bcal_file ) ) {
				wp_delete_file( $bcal_dir . '/' . $bcal_file );
			}
		}
		@rmdir( $bcal_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}
}
delete_option( 'bcal_work_dir' );
delete_transient( 'bcal_ics_feed' );

if ( is_array( $bcal_settings ) && ! empty( $bcal_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcal_occurrences" ); // phpcs:ignore WordPress.DB
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bcal_import_log" ); // phpcs:ignore WordPress.DB
	foreach ( array( 'bcal_settings', 'bcal_db_version', 'bcal_flush_rewrite', 'bcal_settings_version', 'bcal_resync', 'bcal_import_sessions', 'bcal_feeds', 'bcal_import_lock', 'bcal_tec_converted', 'bcal_cf_converted' ) as $bcal_option ) {
		delete_option( $bcal_option );
	}
	// Cached event pages read by imports.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_bcal\\_pg\\_%' OR option_name LIKE '\\_transient\\_timeout\\_bcal\\_pg\\_%'" ); // phpcs:ignore WordPress.DB
	// Import markers on events (the events themselves stay).
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_bcalimp\\_%'" ); // phpcs:ignore WordPress.DB
}

foreach ( array( 'bcal_daily', 'bcal_resync_step', 'bcal_feeds_check', 'bcal_import_tick' ) as $bcal_hook ) {
	wp_clear_scheduled_hook( $bcal_hook );
}
