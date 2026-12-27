<?php
/**
 * Plugin activation routine.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin activation tasks safely and idempotently.
 */
final class DraftPin_Activator {

	/**
	 * Execute activation tasks.
	 */
	public static function activate(): void {
		DraftPin_Database::install();

		if ( false === get_option( DraftPin_Settings::OPTION_NAME, false ) ) {
			add_option( DraftPin_Settings::OPTION_NAME, DraftPin_Settings::get_defaults(), '', false );
		}

		if ( ! wp_next_scheduled( 'draftpin_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'draftpin_daily_cleanup' );
		}

		DraftPin_Preview::register_rewrite_rules();
		flush_rewrite_rules();
	}
}
