<?php
/**
 * Database schema installer and upgrade handler.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages DraftPin custom database tables using dbDelta().
 */
final class DraftPin_Database {

	/**
	 * Get preview links table name.
	 */
	public static function links_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'draftpin_links';
	}

	/**
	 * Get feedback table name.
	 */
	public static function feedback_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'draftpin_feedback';
	}

	/**
	 * Get replies table name.
	 */
	public static function replies_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'draftpin_replies';
	}

	/**
	 * Get rate limits table name.
	 */
	public static function rate_limits_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'draftpin_rate_limits';
	}

	/**
	 * Create or upgrade all DraftPin tables safely via dbDelta().
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$links_table     = self::links_table();
		$feedback_table  = self::feedback_table();
		$replies_table   = self::replies_table();
		$rates_table     = self::rate_limits_table();

		$sql_links = "CREATE TABLE {$links_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			expires_option varchar(20) NOT NULL DEFAULT '7d',
			created_by bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			expires_at datetime NULL DEFAULT NULL,
			revoked_at datetime NULL DEFAULT NULL,
			last_accessed_at datetime NULL DEFAULT NULL,
			access_count bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY post_status (post_id, status),
			KEY status_expires (status, expires_at)
		) {$charset_collate};";

		$sql_feedback = "CREATE TABLE {$feedback_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			preview_link_id bigint(20) unsigned NOT NULL,
			pin_number int(10) unsigned NOT NULL DEFAULT 1,
			reviewer_name varchar(120) NOT NULL DEFAULT '',
			feedback_message text NOT NULL,
			element_type varchar(40) NOT NULL DEFAULT 'general',
			element_selector varchar(500) NOT NULL DEFAULT '',
			block_identifier varchar(191) NOT NULL DEFAULT '',
			content_excerpt varchar(500) NOT NULL DEFAULT '',
			page_url varchar(500) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'open',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_status (post_id, status),
			KEY preview_link_id (preview_link_id),
			KEY status_created (status, created_at),
			KEY block_identifier (block_identifier)
		) {$charset_collate};";

		$sql_replies = "CREATE TABLE {$replies_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			feedback_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			message text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY feedback_id (feedback_id)
		) {$charset_collate};";

		$sql_rates = "CREATE TABLE {$rates_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ip_hash char(64) NOT NULL,
			link_id bigint(20) unsigned NOT NULL DEFAULT 0,
			window_start datetime NOT NULL,
			last_submit_at datetime NOT NULL,
			submission_count int(10) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			UNIQUE KEY ip_link (ip_hash, link_id),
			KEY window_start (window_start)
		) {$charset_collate};";

		dbDelta( $sql_links );
		dbDelta( $sql_feedback );
		dbDelta( $sql_replies );
		dbDelta( $sql_rates );

		update_option( 'draftpin_db_version', DRAFTPIN_DB_VERSION, false );
	}

	/**
	 * Drop all DraftPin custom tables (used only by uninstall.php when opted in).
	 */
	public static function drop_all(): void {
		global $wpdb;

		$tables = array(
			self::replies_table(),
			self::feedback_table(),
			self::rate_limits_table(),
			self::links_table(),
		);

		foreach ( $tables as $table ) {
			// Table names come exclusively from internal static helpers with $wpdb->prefix.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
	}
}
