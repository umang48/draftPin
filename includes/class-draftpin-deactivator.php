<?php
/**
 * Plugin deactivation routine.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin deactivation tasks without deleting user data.
 */
final class DraftPin_Deactivator {

	/**
	 * Execute deactivation tasks.
	 */
	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( 'draftpin_daily_cleanup' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'draftpin_daily_cleanup' );
		}

		flush_rewrite_rules();
	}
}
