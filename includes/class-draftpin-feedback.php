<?php
/**
 * Feedback CRUD, replies, rate limiting, and retention service.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages guest feedback items, internal replies, and rate-limit protections.
 */
final class DraftPin_Feedback {

	/**
	 * Settings service.
	 *
	 * @var DraftPin_Settings
	 */
	private DraftPin_Settings $settings;

	/**
	 * Notifications service.
	 *
	 * @var DraftPin_Notifications
	 */
	private DraftPin_Notifications $notifications;

	/**
	 * Constructor.
	 */
	public function __construct( DraftPin_Settings $settings, DraftPin_Notifications $notifications ) {
		$this->settings      = $settings;
		$this->notifications = $notifications;
	}

	/**
	 * Validate guest rate limit before accepting a new submission.
	 *
	 * @return true|WP_Error
	 */
	public function check_and_record_rate_limit( int $link_id ) {
		if ( ! $this->settings->get( 'enable_rate_limiting', 1 ) ) {
			return true;
		}

		global $wpdb;
		$table          = DraftPin_Database::rate_limits_table();
		$ip_hash        = DraftPin_Helpers::get_client_ip_hash();
		$now_ts         = time();
		$now            = gmdate( 'Y-m-d H:i:s', $now_ts );
		$window_seconds = max( 60, (int) $this->settings->get( 'rate_limit_window_minutes', 15 ) * MINUTE_IN_SECONDS );
		$max_submits    = max( 1, (int) $this->settings->get( 'rate_limit_max_submissions', 15 ) );
		$min_interval   = max( 0, (int) $this->settings->get( 'rate_limit_min_interval_secs', 5 ) );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, window_start, last_submit_at, submission_count FROM `{$table}` WHERE ip_hash = %s AND link_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ip_hash,
				$link_id
			)
		);

		if ( ! is_object( $row ) ) {
			$wpdb->insert(
				$table,
				array(
					'ip_hash'          => $ip_hash,
					'link_id'          => $link_id,
					'window_start'     => $now,
					'last_submit_at'   => $now,
					'submission_count' => 1,
				),
				array( '%s', '%d', '%s', '%s', '%d' )
			);
			return true;
		}

		$window_start_ts = strtotime( (string) $row->window_start . ' UTC' );
		$last_submit_ts  = strtotime( (string) $row->last_submit_at . ' UTC' );

		if ( $min_interval > 0 && false !== $last_submit_ts && ( $now_ts - $last_submit_ts ) < $min_interval ) {
			$wait = $min_interval - ( $now_ts - $last_submit_ts );
			return new WP_Error(
				'draftpin_rate_limited_interval',
				sprintf(
					/* translators: %d: seconds to wait */
					__( 'Please wait %d seconds before submitting another feedback note.', 'draftpin' ),
					$wait
				),
				array( 'status' => 429 )
			);
		}

		if ( false === $window_start_ts || ( $now_ts - $window_start_ts ) >= $window_seconds ) {
			$wpdb->update(
				$table,
				array(
					'window_start'     => $now,
					'last_submit_at'   => $now,
					'submission_count' => 1,
				),
				array( 'id' => (int) $row->id ),
				array( '%s', '%s', '%d' ),
				array( '%d' )
			);
			return true;
		}

		if ( (int) $row->submission_count >= $max_submits ) {
			return new WP_Error(
				'draftpin_rate_limited_window',
				__( 'You have reached the feedback submission limit. Please try again later.', 'draftpin' ),
				array( 'status' => 429 )
			);
		}

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET submission_count = submission_count + 1, last_submit_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				(int) $row->id
			)
		);

		return true;
	}

	/**
	 * Create a new guest feedback record.
	 *
	 * @param array<string, mixed> $payload Sanitized input candidate.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_feedback( WP_Post $post, int $preview_link_id, array $payload ) {
		global $wpdb;

		$rate_check = $this->check_and_record_rate_limit( $preview_link_id );
		if ( is_wp_error( $rate_check ) ) {
			return $rate_check;
		}

		$require_name    = (bool) $this->settings->get( 'require_reviewer_name', 0 );
		$allow_anonymous = (bool) $this->settings->get( 'allow_anonymous_feedback', 1 );
		$max_length      = (int) $this->settings->get( 'max_feedback_length', 1500 );

		$reviewer_name = isset( $payload['reviewer_name'] ) ? sanitize_text_field( (string) $payload['reviewer_name'] ) : '';
		$reviewer_name = substr( trim( $reviewer_name ), 0, 120 );

		if ( ( $require_name || ! $allow_anonymous ) && '' === $reviewer_name ) {
			return new WP_Error(
				'draftpin_reviewer_required',
				__( 'Please enter your name before submitting feedback.', 'draftpin' ),
				array( 'status' => 400 )
			);
		}

		$message = isset( $payload['feedback_message'] ) ? sanitize_textarea_field( (string) $payload['feedback_message'] ) : '';
		$message = trim( $message );
		if ( '' === $message ) {
			return new WP_Error(
				'draftpin_empty_feedback',
				__( 'Please enter a feedback message.', 'draftpin' ),
				array( 'status' => 400 )
			);
		}

		$msg_length = function_exists( 'mb_strlen' ) ? mb_strlen( $message ) : strlen( $message );
		if ( $msg_length > $max_length ) {
			return new WP_Error(
				'draftpin_feedback_too_long',
				sprintf(
					/* translators: %d: max characters */
					__( 'Feedback must be %d characters or fewer.', 'draftpin' ),
					$max_length
				),
				array( 'status' => 400 )
			);
		}

		$allowed_types = DraftPin_Helpers::get_allowed_element_types();
		$element_type  = isset( $payload['element_type'] ) ? sanitize_key( (string) $payload['element_type'] ) : 'general';
		if ( ! in_array( $element_type, $allowed_types, true ) ) {
			$element_type = 'general';
		}

		$element_selector = isset( $payload['element_selector'] ) ? DraftPin_Helpers::sanitize_selector( (string) $payload['element_selector'] ) : '';
		$block_identifier = isset( $payload['block_identifier'] ) ? DraftPin_Helpers::sanitize_block_identifier( (string) $payload['block_identifier'] ) : '';
		$content_excerpt  = isset( $payload['content_excerpt'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $payload['content_excerpt'] ) ) : '';
		$content_excerpt  = substr( trim( $content_excerpt ), 0, 500 );

		// Strip any token query string before saving page_url so raw preview tokens are never persisted in feedback.
		$page_url = isset( $payload['page_url'] ) ? esc_url_raw( (string) $payload['page_url'] ) : '';
		if ( '' !== $page_url ) {
			$page_url = remove_query_arg( array( DRAFTPIN_QUERY_VAR ), $page_url );
			$page_url = substr( $page_url, 0, 500 );
		} else {
			$page_url = get_permalink( $post ) ?: home_url( '/' );
		}

		$table   = DraftPin_Database::feedback_table();
		$max_pin = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(pin_number) FROM `{$table}` WHERE post_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(int) $post->ID
			)
		);
		$pin_number = $max_pin + 1;
		$now        = DraftPin_Helpers::now_utc();

		$inserted = $wpdb->insert(
			$table,
			array(
				'post_id'          => (int) $post->ID,
				'preview_link_id'  => $preview_link_id,
				'pin_number'       => $pin_number,
				'reviewer_name'    => $reviewer_name,
				'feedback_message' => $message,
				'element_type'     => $element_type,
				'element_selector' => $element_selector,
				'block_identifier' => $block_identifier,
				'content_excerpt'  => $content_excerpt,
				'page_url'         => $page_url,
				'status'           => 'open',
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'draftpin_db_error', __( 'Unable to save feedback.', 'draftpin' ), array( 'status' => 500 ) );
		}

		$feedback_id = (int) $wpdb->insert_id;
		$record      = $this->get_by_id( $feedback_id, true );

		if ( is_array( $record ) ) {
			$this->notifications->send_new_feedback_notification( $post, $record );
			return $record;
		}

		return array( 'id' => $feedback_id );
	}

	/**
	 * Fetch a single feedback row formatted as array.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_by_id( int $feedback_id, bool $include_replies = true ): ?array {
		global $wpdb;
		$table = DraftPin_Database::feedback_table();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$feedback_id
			)
		);

		if ( ! is_object( $row ) ) {
			return null;
		}

		$replies = $include_replies ? $this->get_replies( $feedback_id ) : array();
		return $this->format_row( $row, $replies );
	}

	/**
	 * Retrieve feedback list for a specific post.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_for_post( int $post_id, string $status = 'all', bool $include_replies = true ): array {
		global $wpdb;
		$table = DraftPin_Database::feedback_table();

		if ( in_array( $status, DraftPin_Helpers::get_allowed_feedback_statuses(), true ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE post_id = %d AND status = %s ORDER BY pin_number ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_id,
					$status
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE post_id = %d ORDER BY pin_number ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_id
				)
			);
		}

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		$reply_map = array();
		if ( $include_replies ) {
			$ids       = array_map( static fn( object $r ): int => (int) $r->id, $rows );
			$reply_map = $this->get_replies_for_feedback_ids( $ids );
		}

		$formatted = array();
		foreach ( $rows as $row ) {
			$fid         = (int) $row->id;
			$formatted[] = $this->format_row( $row, $reply_map[ $fid ] ?? array() );
		}

		return $formatted;
	}

	/**
	 * Retrieve paginated, searchable, filterable feedback across all posts for the admin dashboard.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table = DraftPin_Database::feedback_table();

		$status   = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'all';
		$search   = isset( $args['search'] ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$post_id  = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 100, absint( $args['per_page'] ) ) ) : 20;
		$orderby  = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'created_at';
		$order    = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$allowed_orderby = array(
			'created_at' => 'f.created_at',
			'status'     => 'f.status',
			'reviewer'   => 'f.reviewer_name',
			'post'       => 'p.post_title',
		);
		$order_sql = $allowed_orderby[ $orderby ] ?? 'f.created_at';

		$where  = array( '1=1' );
		$params = array();

		if ( in_array( $status, DraftPin_Helpers::get_allowed_feedback_statuses(), true ) ) {
			$where[]  = 'f.status = %s';
			$params[] = $status;
		}

		if ( $post_id > 0 ) {
			$where[]  = 'f.post_id = %d';
			$params[] = $post_id;
		}

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(f.feedback_message LIKE %s OR f.reviewer_name LIKE %s OR f.content_excerpt LIKE %s OR p.post_title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$posts_tbl = $wpdb->posts;

		$count_sql = "SELECT COUNT(*) FROM `{$table}` f LEFT JOIN `{$posts_tbl}` p ON p.ID = f.post_id WHERE {$where_sql}";
		if ( ! empty( $params ) ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		}

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT f.*, p.post_title, p.post_type, p.post_status
					 FROM `{$table}` f
					 LEFT JOIN `{$posts_tbl}` p ON p.ID = f.post_id
					 WHERE {$where_sql}
					 ORDER BY {$order_sql} {$order}, f.id DESC
					 LIMIT %d OFFSET %d";

		$query_params   = $params;
		$query_params[] = $per_page;
		$query_params[] = $offset;

		$rows = $wpdb->get_results( $wpdb->prepare( $data_sql, $query_params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$item                = $this->format_row( $row, array() );
				$item['post_title']  = ! empty( $row->post_title ) ? (string) $row->post_title : __( '(No title)', 'draftpin' );
				$item['post_type']   = (string) ( $row->post_type ?? '' );
				$item['post_status'] = (string) ( $row->post_status ?? '' );
				$items[]             = $item;
			}
		}

		return array(
			'items'       => $items,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Update status ('open' or 'resolved') for a feedback item.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_status( int $feedback_id, string $status ) {
		global $wpdb;

		if ( ! in_array( $status, DraftPin_Helpers::get_allowed_feedback_statuses(), true ) ) {
			return new WP_Error( 'draftpin_invalid_status', __( 'Invalid feedback status.', 'draftpin' ), array( 'status' => 400 ) );
		}

		$existing = $this->get_by_id( $feedback_id, false );
		if ( ! $existing ) {
			return new WP_Error( 'draftpin_feedback_not_found', __( 'Feedback item not found.', 'draftpin' ), array( 'status' => 404 ) );
		}

		$table = DraftPin_Database::feedback_table();
		$wpdb->update(
			$table,
			array(
				'status'     => $status,
				'updated_at' => DraftPin_Helpers::now_utc(),
			),
			array( 'id' => $feedback_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return $this->get_by_id( $feedback_id, true );
	}

	/**
	 * Permanently delete a feedback item and its replies.
	 */
	public function delete_feedback( int $feedback_id ): bool {
		global $wpdb;
		$feedback_table = DraftPin_Database::feedback_table();
		$replies_table  = DraftPin_Database::replies_table();

		$wpdb->delete( $replies_table, array( 'feedback_id' => $feedback_id ), array( '%d' ) );
		$deleted = $wpdb->delete( $feedback_table, array( 'id' => $feedback_id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Add an internal author/editor reply to a feedback item.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function add_reply( int $feedback_id, int $user_id, string $message ) {
		global $wpdb;

		$clean_message = trim( sanitize_textarea_field( $message ) );
		if ( '' === $clean_message ) {
			return new WP_Error( 'draftpin_empty_reply', __( 'Reply message cannot be empty.', 'draftpin' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $clean_message ) > 2000 ) {
			return new WP_Error( 'draftpin_reply_too_long', __( 'Reply must be 2,000 characters or fewer.', 'draftpin' ), array( 'status' => 400 ) );
		}

		$existing = $this->get_by_id( $feedback_id, false );
		if ( ! $existing ) {
			return new WP_Error( 'draftpin_feedback_not_found', __( 'Feedback item not found.', 'draftpin' ), array( 'status' => 404 ) );
		}

		$table    = DraftPin_Database::replies_table();
		$now      = DraftPin_Helpers::now_utc();
		$inserted = $wpdb->insert(
			$table,
			array(
				'feedback_id' => $feedback_id,
				'user_id'     => $user_id,
				'message'     => $clean_message,
				'created_at'  => $now,
			),
			array( '%d', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'draftpin_db_error', __( 'Unable to save reply.', 'draftpin' ), array( 'status' => 500 ) );
		}

		$user = get_userdata( $user_id );

		return array(
			'id'            => (int) $wpdb->insert_id,
			'feedback_id'   => $feedback_id,
			'user_id'       => $user_id,
			'author_name'   => $user ? (string) $user->display_name : __( 'Editor', 'draftpin' ),
			'message'       => $clean_message,
			'created_at'    => $now,
			'created_label' => DraftPin_Helpers::format_datetime( $now ),
		);
	}

	/**
	 * Fetch replies for a single feedback item.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_replies( int $feedback_id ): array {
		$map = $this->get_replies_for_feedback_ids( array( $feedback_id ) );
		return $map[ $feedback_id ] ?? array();
	}

	/**
	 * Batch-fetch replies keyed by feedback ID to avoid N+1 queries.
	 *
	 * @param array<int, int> $feedback_ids Feedback IDs.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private function get_replies_for_feedback_ids( array $feedback_ids ): array {
		global $wpdb;
		if ( empty( $feedback_ids ) ) {
			return array();
		}

		$ids          = array_values( array_unique( array_map( 'absint', $feedback_ids ) ) );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table        = DraftPin_Database::replies_table();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, feedback_id, user_id, message, created_at FROM `{$table}` WHERE feedback_id IN ({$placeholders}) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ids
			)
		);

		$map        = array();
		$user_cache = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$uid = (int) $row->user_id;
				if ( ! isset( $user_cache[ $uid ] ) ) {
					$user               = get_userdata( $uid );
					$user_cache[ $uid ] = $user ? (string) $user->display_name : __( 'Editor', 'draftpin' );
				}
				$fid          = (int) $row->feedback_id;
				$map[ $fid ][] = array(
					'id'            => (int) $row->id,
					'feedback_id'   => $fid,
					'user_id'       => $uid,
					'author_name'   => $user_cache[ $uid ],
					'message'       => (string) $row->message,
					'created_at'    => (string) $row->created_at,
					'created_label' => DraftPin_Helpers::format_datetime( (string) $row->created_at ),
				);
			}
		}

		return $map;
	}

	/**
	 * Aggregate feedback counts globally or for a single post.
	 *
	 * @return array<string, int>
	 */
	public function get_counts( int $post_id = 0 ): array {
		global $wpdb;
		$table = DraftPin_Database::feedback_table();

		if ( $post_id > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT status, COUNT(*) AS total FROM `{$table}` WHERE post_id = %d GROUP BY status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_id
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT status, COUNT(*) AS total FROM `{$table}` GROUP BY status" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			);
		}

		$counts = array(
			'total'    => 0,
			'open'     => 0,
			'resolved' => 0,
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

	/**
	 * Remove stale rate-limit records older than 24 hours.
	 */
	public function cleanup_rate_limits(): void {
		global $wpdb;
		$table  = DraftPin_Database::rate_limits_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `{$table}` WHERE window_start < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);
	}

	/**
	 * Optionally purge resolved feedback older than the configured retention period.
	 */
	public function purge_expired_retention_data(): void {
		$days = (int) $this->settings->get( 'data_retention_days', 90 );
		if ( $days <= 0 ) {
			return;
		}

		global $wpdb;
		$feedback_table = DraftPin_Database::feedback_table();
		$replies_table  = DraftPin_Database::replies_table();
		$cutoff         = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM `{$feedback_table}` WHERE status = 'resolved' AND updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		if ( ! is_array( $ids ) || empty( $ids ) ) {
			return;
		}

		$clean_ids    = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `{$replies_table}` WHERE feedback_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$clean_ids
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `{$feedback_table}` WHERE id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$clean_ids
			)
		);
	}

	/**
	 * Normalize a database row into an API-ready array.
	 *
	 * @param array<int, array<string, mixed>> $replies Replies array.
	 * @return array<string, mixed>
	 */
	private function format_row( object $row, array $replies ): array {
		return array(
			'id'               => (int) $row->id,
			'post_id'          => (int) $row->post_id,
			'preview_link_id'  => (int) $row->preview_link_id,
			'pin_number'       => (int) $row->pin_number,
			'reviewer_name'    => '' !== (string) $row->reviewer_name ? (string) $row->reviewer_name : __( 'Anonymous', 'draftpin' ),
			'feedback_message' => (string) $row->feedback_message,
			'element_type'     => (string) $row->element_type,
			'element_selector' => (string) $row->element_selector,
			'block_identifier' => (string) $row->block_identifier,
			'content_excerpt'  => (string) $row->content_excerpt,
			'page_url'         => (string) $row->page_url,
			'status'           => (string) $row->status,
			'created_at'       => (string) $row->created_at,
			'updated_at'       => (string) $row->updated_at,
			'created_label'    => DraftPin_Helpers::format_datetime( (string) $row->created_at ),
			'replies'          => $replies,
		);
	}
}
