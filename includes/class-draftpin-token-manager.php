<?php
/**
 * Cryptographic preview token manager.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates, hashes, verifies, rotates, and revokes guest preview tokens.
 */
final class DraftPin_Token_Manager {

	/**
	 * Settings service.
	 *
	 * @var DraftPin_Settings
	 */
	private DraftPin_Settings $settings;

	/**
	 * Constructor.
	 */
	public function __construct( DraftPin_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hash a raw preview token with HMAC-SHA256 using the WordPress auth salt.
	 */
	public function hash_token( string $raw_token ): string {
		return hash_hmac( 'sha256', $raw_token, wp_salt( 'auth' ) );
	}

	/**
	 * Build the full guest preview URL for a given raw token and post ID.
	 */
	public function build_preview_url( int $post_id, string $raw_token ): string {
		$base_url = home_url( '/' );
		return add_query_arg(
			array(
				'draftpin_post'  => $post_id,
				DRAFTPIN_QUERY_VAR => $raw_token,
			),
			$base_url
		);
	}

	/**
	 * Create a new preview link for a post, revoking any previously active links for that post.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_link( int $post_id, int $user_id, ?string $expiration_option = null ) {
		global $wpdb;

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'draftpin_post_not_found', __( 'Post not found.', 'draftpin' ), array( 'status' => 404 ) );
		}

		if ( ! $this->settings->is_post_type_enabled( $post->post_type ) ) {
			return new WP_Error( 'draftpin_post_type_disabled', __( 'DraftPin is not enabled for this post type.', 'draftpin' ), array( 'status' => 403 ) );
		}

		if ( ! DraftPin_Helpers::is_post_previewable_status( $post->post_status ) ) {
			return new WP_Error(
				'draftpin_post_already_published',
				__( 'Only unpublished posts (draft, pending, scheduled, or private) can use DraftPin guest preview links.', 'draftpin' ),
				array( 'status' => 400 )
			);
		}

		$allowed_expiries = array_keys( DraftPin_Helpers::get_expiration_options() );
		$expiry_key       = null !== $expiration_option ? sanitize_key( $expiration_option ) : (string) $this->settings->get( 'default_expiration', '7d' );
		if ( ! in_array( $expiry_key, $allowed_expiries, true ) ) {
			$expiry_key = '7d';
		}
		if ( 'never' === $expiry_key && ! $this->settings->get( 'allow_never_expire', 0 ) ) {
			return new WP_Error(
				'draftpin_never_expire_disabled',
				__( 'Never-expiring links are disabled in DraftPin settings.', 'draftpin' ),
				array( 'status' => 403 )
			);
		}

		try {
			$raw_token = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return new WP_Error( 'draftpin_entropy_error', __( 'Unable to generate a secure preview token.', 'draftpin' ), array( 'status' => 500 ) );
		}

		$token_hash = $this->hash_token( $raw_token );
		$now        = DraftPin_Helpers::now_utc();
		$expires_at = DraftPin_Helpers::compute_expires_at( $expiry_key );

		// Revoke any existing active links for this post so only one active token exists at a time.
		$this->revoke_links_for_post( $post_id );

		$table    = DraftPin_Database::links_table();
		$insert_data = array(
			'post_id'        => $post_id,
			'token_hash'     => $token_hash,
			'status'         => 'active',
			'expires_option' => $expiry_key,
			'created_by'     => $user_id,
			'created_at'     => $now,
			'access_count'   => 0,
		);
		$insert_formats = array( '%d', '%s', '%s', '%s', '%d', '%s', '%d' );

		if ( null !== $expires_at ) {
			$insert_data['expires_at'] = $expires_at;
			$insert_formats[]          = '%s';
		}

		$inserted = $wpdb->insert( $table, $insert_data, $insert_formats );

		if ( false === $inserted ) {
			return new WP_Error( 'draftpin_db_error', __( 'Could not save preview link.', 'draftpin' ), array( 'status' => 500 ) );
		}

		$link_id = (int) $wpdb->insert_id;

		return array(
			'id'             => $link_id,
			'post_id'        => $post_id,
			'status'         => 'active',
			'expires_option' => $expiry_key,
			'created_at'     => $now,
			'created_label'  => DraftPin_Helpers::format_datetime( $now ),
			'expires_at'     => $expires_at,
			'expires_label'  => null === $expires_at ? __( 'Never expires', 'draftpin' ) : DraftPin_Helpers::format_datetime( $expires_at ),
			'revoked_at'     => null,
			'preview_url'    => $this->build_preview_url( $post_id, $raw_token ),
		);
	}

	/**
	 * Update expiration on the active link for a post without exposing or changing the raw token.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_expiration( int $post_id, string $expiration_option ) {
		global $wpdb;

		$allowed_expiries = array_keys( DraftPin_Helpers::get_expiration_options() );
		$expiry_key       = sanitize_key( $expiration_option );
		if ( ! in_array( $expiry_key, $allowed_expiries, true ) ) {
			return new WP_Error( 'draftpin_invalid_expiry', __( 'Invalid expiration option.', 'draftpin' ), array( 'status' => 400 ) );
		}
		if ( 'never' === $expiry_key && ! $this->settings->get( 'allow_never_expire', 0 ) ) {
			return new WP_Error( 'draftpin_never_expire_disabled', __( 'Never-expiring links are disabled in DraftPin settings.', 'draftpin' ), array( 'status' => 403 ) );
		}

		$active = $this->get_active_link_for_post( $post_id );
		if ( ! $active ) {
			return new WP_Error( 'draftpin_no_active_link', __( 'No active preview link found for this post.', 'draftpin' ), array( 'status' => 404 ) );
		}

		$expires_at = DraftPin_Helpers::compute_expires_at( $expiry_key );
		$table      = DraftPin_Database::links_table();

		$wpdb->update(
			$table,
			array(
				'expires_option' => $expiry_key,
				'expires_at'     => $expires_at,
			),
			array( 'id' => (int) $active->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return $this->get_link_summary_for_post( $post_id );
	}

	/**
	 * Revoke all active preview links for a given post.
	 */
	public function revoke_links_for_post( int $post_id ): int {
		global $wpdb;
		$table = DraftPin_Database::links_table();
		$now   = DraftPin_Helpers::now_utc();

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET status = 'revoked', revoked_at = %s WHERE post_id = %d AND status = 'active'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				$post_id
			)
		);

		return is_int( $updated ) ? $updated : 0;
	}

	/**
	 * Retrieve the current active link row for a post, if any (without raw token).
	 */
	public function get_active_link_for_post( int $post_id ): ?object {
		global $wpdb;
		$table = DraftPin_Database::links_table();
		$this->mark_expired_links();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, post_id, status, expires_option, created_by, created_at, expires_at, revoked_at, last_accessed_at, access_count
				 FROM `{$table}`
				 WHERE post_id = %d AND status = 'active'
				 ORDER BY id DESC
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_id
			)
		);

		return is_object( $row ) ? $row : null;
	}

	/**
	 * Retrieve the latest link summary (active, expired, or revoked) for editor display.
	 *
	 * @return array<string, mixed>
	 */
	public function get_link_summary_for_post( int $post_id ): array {
		global $wpdb;
		$table = DraftPin_Database::links_table();
		$this->mark_expired_links();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, post_id, status, expires_option, created_by, created_at, expires_at, revoked_at, last_accessed_at, access_count
				 FROM `{$table}`
				 WHERE post_id = %d
				 ORDER BY id DESC
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_id
			)
		);

		if ( ! is_object( $row ) ) {
			return array(
				'exists'         => false,
				'status'         => 'none',
				'expires_option' => (string) $this->settings->get( 'default_expiration', '7d' ),
			);
		}

		return array(
			'exists'         => true,
			'id'             => (int) $row->id,
			'post_id'        => (int) $row->post_id,
			'status'         => (string) $row->status,
			'expires_option' => (string) $row->expires_option,
			'created_at'     => (string) $row->created_at,
			'created_label'  => DraftPin_Helpers::format_datetime( (string) $row->created_at ),
			'expires_at'     => $row->expires_at,
			'expires_label'  => null === $row->expires_at ? __( 'Never expires', 'draftpin' ) : DraftPin_Helpers::format_datetime( (string) $row->expires_at ),
			'revoked_at'     => $row->revoked_at,
			'revoked_label'  => $row->revoked_at ? DraftPin_Helpers::format_datetime( (string) $row->revoked_at ) : null,
			'access_count'   => (int) $row->access_count,
		);
	}

	/**
	 * Validate a raw guest preview token against a specific post ID using hash_equals().
	 *
	 * @return array<string, mixed> Validation result with 'valid', 'reason', 'link', and 'post'.
	 */
	public function validate_token( string $raw_token, int $expected_post_id = 0, bool $increment_access = false ): array {
		global $wpdb;

		if ( ! DraftPin_Helpers::is_valid_token_format( $raw_token ) ) {
			return array(
				'valid'  => false,
				'reason' => 'invalid',
			);
		}

		$candidate_hash = $this->hash_token( $raw_token );
		$table          = DraftPin_Database::links_table();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, post_id, token_hash, status, expires_option, created_at, expires_at, revoked_at, access_count
				 FROM `{$table}`
				 WHERE token_hash = %s
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$candidate_hash
			)
		);

		if ( ! is_object( $row ) || ! hash_equals( (string) $row->token_hash, $candidate_hash ) ) {
			return array(
				'valid'  => false,
				'reason' => 'invalid',
			);
		}

		if ( $expected_post_id > 0 && (int) $row->post_id !== $expected_post_id ) {
			return array(
				'valid'  => false,
				'reason' => 'mismatch',
			);
		}

		if ( 'revoked' === $row->status ) {
			return array(
				'valid'  => false,
				'reason' => 'revoked',
			);
		}

		if ( null !== $row->expires_at && strtotime( (string) $row->expires_at . ' UTC' ) <= time() ) {
			$wpdb->update(
				$table,
				array( 'status' => 'expired' ),
				array( 'id' => (int) $row->id ),
				array( '%s' ),
				array( '%d' )
			);
			return array(
				'valid'  => false,
				'reason' => 'expired',
			);
		}

		if ( 'active' !== $row->status ) {
			return array(
				'valid'  => false,
				'reason' => 'invalid',
			);
		}

		$post = get_post( (int) $row->post_id );
		if ( ! $post ) {
			return array(
				'valid'  => false,
				'reason' => 'not_found',
			);
		}

		if ( ! $this->settings->is_post_type_enabled( $post->post_type ) ) {
			return array(
				'valid'  => false,
				'reason' => 'disabled',
			);
		}

		if ( ! DraftPin_Helpers::is_post_previewable_status( $post->post_status ) ) {
			return array(
				'valid'  => false,
				'reason' => 'published',
				'post'   => $post,
			);
		}

		if ( $increment_access ) {
			$now = DraftPin_Helpers::now_utc();
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$table}` SET access_count = access_count + 1, last_accessed_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					(int) $row->id
				)
			);
		}

		return array(
			'valid'  => true,
			'reason' => 'ok',
			'link'   => $row,
			'post'   => $post,
		);
	}

	/**
	 * Transition overdue active links to 'expired' status.
	 */
	public function mark_expired_links(): void {
		global $wpdb;
		$table = DraftPin_Database::links_table();
		$now   = DraftPin_Helpers::now_utc();

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET status = 'expired' WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);
	}

	/**
	 * Aggregate link counts for the admin dashboard.
	 *
	 * @return array<string, int>
	 */
	public function get_counts(): array {
		global $wpdb;
		$table = DraftPin_Database::links_table();
		$this->mark_expired_links();

		$rows = $wpdb->get_results(
			"SELECT status, COUNT(*) AS total FROM `{$table}` GROUP BY status" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		);

		$counts = array(
			'total'   => 0,
			'active'  => 0,
			'expired' => 0,
			'revoked' => 0,
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$status = (string) $row->status;
				$total  = (int) $row->total;
				$counts['total'] += $total;
				if ( isset( $counts[ $status ] ) ) {
					$counts[ $status ] = $total;
				}
			}
		}

		return $counts;
	}
}
