<?php
/**
 * Shared validation, sanitization, and formatting helpers.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utility helper methods used across DraftPin classes.
 */
final class DraftPin_Helpers {

	/**
	 * Allowed expiration keys and duration in seconds (null = never expires).
	 *
	 * @return array<string, int|null>
	 */
	public static function get_expiration_options(): array {
		return array(
			'24h'   => DAY_IN_SECONDS,
			'3d'    => 3 * DAY_IN_SECONDS,
			'7d'    => 7 * DAY_IN_SECONDS,
			'14d'   => 14 * DAY_IN_SECONDS,
			'30d'   => 30 * DAY_IN_SECONDS,
			'never' => null,
		);
	}

	/**
	 * Human-readable expiration option labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_expiration_labels(): array {
		return array(
			'24h'   => __( '24 hours', 'draftpin' ),
			'3d'    => __( '3 days', 'draftpin' ),
			'7d'    => __( '7 days', 'draftpin' ),
			'14d'   => __( '14 days', 'draftpin' ),
			'30d'   => __( '30 days', 'draftpin' ),
			'never' => __( 'Never expires', 'draftpin' ),
		);
	}

	/**
	 * Allowed feedback status values.
	 *
	 * @return array<int, string>
	 */
	public static function get_allowed_feedback_statuses(): array {
		return array( 'open', 'resolved' );
	}

	/**
	 * Allowed target element types.
	 *
	 * @return array<int, string>
	 */
	public static function get_allowed_element_types(): array {
		return array(
			'paragraph',
			'heading',
			'image',
			'button',
			'link',
			'list',
			'quote',
			'table',
			'block',
			'general',
		);
	}

	/**
	 * Allowed unpublished post statuses eligible for guest preview.
	 *
	 * @return array<int, string>
	 */
	public static function get_previewable_post_statuses(): array {
		return array( 'draft', 'pending', 'auto-draft', 'future', 'private' );
	}

	/**
	 * Check whether a post status is unpublished / eligible for DraftPin guest preview.
	 */
	public static function is_post_previewable_status( string $status ): bool {
		return in_array( $status, self::get_previewable_post_statuses(), true );
	}

	/**
	 * Check whether a user can manage DraftPin preview links and feedback for a given post.
	 */
	public static function current_user_can_manage_post( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Retrieve selectable public post types suitable for DraftPin.
	 *
	 * @return array<string, WP_Post_Type>
	 */
	public static function get_available_post_types(): array {
		$types = get_post_types(
			array(
				'show_ui' => true,
			),
			'objects'
		);

		$excluded = array( 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'revision', 'nav_menu_item' );
		foreach ( $excluded as $slug ) {
			unset( $types[ $slug ] );
		}

		return $types;
	}

	/**
	 * Sanitize a CSS selector fallback string without allowing script/style injection characters.
	 */
	public static function sanitize_selector( string $selector ): string {
		$selector = wp_strip_all_tags( $selector );
		$selector = preg_replace( '/[^a-zA-Z0-9\s\-_#.\[\]=\'":()>,+~*]/', '', $selector );
		return substr( trim( (string) $selector ), 0, 500 );
	}

	/**
	 * Sanitize a Gutenberg block identifier.
	 */
	public static function sanitize_block_identifier( string $identifier ): string {
		$identifier = sanitize_text_field( $identifier );
		$identifier = preg_replace( '/[^a-zA-Z0-9\-_:\/]/', '', $identifier );
		return substr( trim( (string) $identifier ), 0, 191 );
	}

	/**
	 * Generate a privacy-conscious HMAC hash of the visitor IP address for rate limiting.
	 */
	public static function get_client_ip_hash(): string {
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidate = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				$ip = $candidate;
			}
		}

		if ( '' === $ip ) {
			$ip = 'unknown';
		}

		return hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}

	/**
	 * Format a MySQL UTC datetime string for display using the site timezone.
	 */
	public static function format_datetime( ?string $utc_datetime ): string {
		if ( empty( $utc_datetime ) || '0000-00-00 00:00:00' === $utc_datetime ) {
			return '—';
		}

		$timestamp = strtotime( $utc_datetime . ' UTC' );
		if ( false === $timestamp ) {
			return '—';
		}

		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Current UTC datetime formatted for MySQL storage.
	 */
	public static function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Compute the expiration UTC datetime for a given expiration key.
	 */
	public static function compute_expires_at( string $expiration_key ): ?string {
		$options = self::get_expiration_options();
		if ( ! array_key_exists( $expiration_key, $options ) ) {
			$expiration_key = '7d';
		}
		$seconds = $options[ $expiration_key ];
		if ( null === $seconds ) {
			return null;
		}
		return gmdate( 'Y-m-d H:i:s', time() + $seconds );
	}

	/**
	 * Validate a raw guest preview token format before hashing and lookup.
	 */
	public static function is_valid_token_format( string $token ): bool {
		return 1 === preg_match( '/^[a-f0-9]{64}$/', $token );
	}
}
