<?php
/**
 * Uninstall routine for DraftPin.
 * Preserves all user data by default unless the administrator explicitly opts in.
 *
 * @package DraftPin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$draftpin_settings = get_option( 'draftpin_settings', array() );
$draftpin_delete   = is_array( $draftpin_settings ) && ! empty( $draftpin_settings['delete_data_on_uninstall'] );

wp_clear_scheduled_hook( 'draftpin_daily_cleanup' );

if ( ! $draftpin_delete ) {
	return;
}

global $wpdb;

$draftpin_tables = array(
	$wpdb->prefix . 'draftpin_replies',
	$wpdb->prefix . 'draftpin_feedback',
	$wpdb->prefix . 'draftpin_rate_limits',
	$wpdb->prefix . 'draftpin_links',
);

foreach ( $draftpin_tables as $draftpin_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$draftpin_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
}

delete_option( 'draftpin_settings' );
delete_option( 'draftpin_db_version' );
