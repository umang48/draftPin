<?php
/**
 * WordPress REST API endpoints for DraftPin.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers authenticated editor/admin endpoints and token-verified guest endpoints.
 */
final class DraftPin_REST_API {

	/**
	 * Token manager service.
	 *
	 * @var DraftPin_Token_Manager
	 */
	private DraftPin_Token_Manager $tokens;

	/**
	 * Feedback service.
	 *
	 * @var DraftPin_Feedback
	 */
	private DraftPin_Feedback $feedback;

	/**
	 * Settings service.
	 *
	 * @var DraftPin_Settings
	 */
	private DraftPin_Settings $settings;

	/**
	 * Constructor.
	 */
	public function __construct( DraftPin_Token_Manager $tokens, DraftPin_Feedback $feedback, DraftPin_Settings $settings ) {
		$this->tokens   = $tokens;
		$this->feedback = $feedback;
		$this->settings = $settings;
	}

	/**
	 * Register REST API initialization hook.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register all REST routes under draftpin/v1.
	 */
	public function register_routes(): void {
		// Authenticated post link management.
		register_rest_route(
			DRAFTPIN_REST_NAMESPACE,
			'/posts/(?P<post_id>\d+)/link',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_post_link' ),
					'permission_callback' => array( $this, 'can_manage_post_from_request' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_or_regenerate_link' ),
					'permission_callback' => array( $this, 'can_manage_post_from_request' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_link_expiration' ),
					'permission_callback' => array( $this, 'can_manage_post_from_request' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'revoke_post_link' ),
					'permission_callback' => array( $this, 'can_manage_post_from_request' ),
				),
			)
		);

		// Authenticated post feedback listing.
		register_rest_route(
			DRAFTPIN_REST_NAMESPACE,
			'/posts/(?P<post_id>\d+)/feedback',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_post_feedback' ),
				'permission_callback' => array( $this, 'can_manage_post_from_request' ),
			)
		);

		// Authenticated feedback item updates and deletion.
		register_rest_route(
			DRAFTPIN_REST_NAMESPACE,
			'/feedback/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_feedback_status' ),
					'permission_callback' => array( $this, 'can_manage_feedback_from_request' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_feedback_item' ),
					'permission_callback' => array( $this, 'can_manage_feedback_from_request' ),
				),
			)
		);

		// Authenticated replies.
		register_rest_route(
			DRAFTPIN_REST_NAMESPACE,
			'/feedback/(?P<id>\d+)/replies',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_feedback_reply' ),
				'permission_callback' => array( $this, 'can_manage_feedback_from_request' ),
			)
		);

		// Guest token-authorized feedback endpoints (never expose unpublished post body here).
		register_rest_route(
			DRAFTPIN_REST_NAMESPACE,
			'/guest/feedback',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'guest_get_feedback' ),
					'permission_callback' => array( $this, 'verify_guest_token_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'guest_submit_feedback' ),
					'permission_callback' => array( $this, 'verify_guest_token_permission' ),
				),
			)
		);
	}

	/**
	 * Verify authenticated user capability to manage a given post.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_post_from_request( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'draftpin_unauthorized', __( 'Authentication required.', 'draftpin' ), array( 'status' => 401 ) );
		}

		$post_id = absint( $request->get_param( 'post_id' ) );
		if ( ! DraftPin_Helpers::current_user_can_manage_post( $post_id ) ) {
			return new WP_Error( 'draftpin_forbidden', __( 'You do not have permission to manage DraftPin for this post.', 'draftpin' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Verify authenticated user capability for a feedback item's owning post.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage_feedback_from_request( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'draftpin_unauthorized', __( 'Authentication required.', 'draftpin' ), array( 'status' => 401 ) );
		}

		$feedback_id = absint( $request->get_param( 'id' ) );
		$item        = $this->feedback->get_by_id( $feedback_id, false );
		if ( ! $item ) {
			return new WP_Error( 'draftpin_not_found', __( 'Feedback item not found.', 'draftpin' ), array( 'status' => 404 ) );
		}

		if ( ! DraftPin_Helpers::current_user_can_manage_post( (int) $item['post_id'] ) ) {
			return new WP_Error( 'draftpin_forbidden', __( 'You do not have permission to modify this feedback.', 'draftpin' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Verify a guest request carries a valid, non-expired, non-revoked DraftPin preview token.
	 *
	 * @return true|WP_Error
	 */
	public function verify_guest_token_permission( WP_REST_Request $request ) {
		$raw_token = $this->extract_guest_token( $request );
		$post_id   = absint( $request->get_param( 'post_id' ) );

		if ( '' === $raw_token ) {
			return new WP_Error( 'draftpin_missing_token', __( 'Preview token is required.', 'draftpin' ), array( 'status' => 403 ) );
		}

		$validation = $this->tokens->validate_token( $raw_token, $post_id, false );
		if ( empty( $validation['valid'] ) ) {
			return new WP_Error( 'draftpin_invalid_token', __( 'This preview link is invalid, expired, or has been revoked.', 'draftpin' ), array( 'status' => 403 ) );
		}

		$request->set_param( '_draftpin_validated', $validation );
		return true;
	}

	/**
	 * Extract guest token from custom header or request parameter.
	 */
	private function extract_guest_token( WP_REST_Request $request ): string {
		$header_token = $request->get_header( 'X-DraftPin-Token' );
		if ( is_string( $header_token ) && '' !== trim( $header_token ) ) {
			return sanitize_text_field( trim( $header_token ) );
		}

		$param_token = $request->get_param( 'token' );
		if ( is_string( $param_token ) && '' !== trim( $param_token ) ) {
			return sanitize_text_field( trim( $param_token ) );
		}

		return '';
	}

	/**
	 * GET /posts/{post_id}/link
	 */
	public function get_post_link( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$summary = $this->tokens->get_link_summary_for_post( $post_id );
		return new WP_REST_Response(
			array(
				'link'               => $summary,
				'allow_never_expire' => (bool) $this->settings->get( 'allow_never_expire', 0 ),
			),
			200
		);
	}

	/**
	 * POST /posts/{post_id}/link
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_or_regenerate_link( WP_REST_Request $request ) {
		$post_id           = absint( $request->get_param( 'post_id' ) );
		$expiration_option = $request->get_param( 'expires_option' );
		$expiry            = is_string( $expiration_option ) ? sanitize_key( $expiration_option ) : null;

		$result = $this->tokens->create_link( $post_id, get_current_user_id(), $expiry );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'link'    => array_merge( array( 'exists' => true ), $result ),
				'message' => __( 'Secure preview link generated. Copy it now — raw tokens are never stored in the database.', 'draftpin' ),
			),
			201
		);
	}

	/**
	 * PATCH/PUT /posts/{post_id}/link
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_link_expiration( WP_REST_Request $request ) {
		$post_id           = absint( $request->get_param( 'post_id' ) );
		$expiration_option = sanitize_key( (string) $request->get_param( 'expires_option' ) );

		$result = $this->tokens->update_expiration( $post_id, $expiration_option );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'link' => $result ), 200 );
	}

	/**
	 * DELETE /posts/{post_id}/link
	 */
	public function revoke_post_link( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$revoked = $this->tokens->revoke_links_for_post( $post_id );

		return new WP_REST_Response(
			array(
				'revoked_count' => $revoked,
				'link'          => $this->tokens->get_link_summary_for_post( $post_id ),
				'message'       => __( 'Preview link revoked immediately. Existing feedback remains intact.', 'draftpin' ),
			),
			200
		);
	}

	/**
	 * GET /posts/{post_id}/feedback
	 */
	public function get_post_feedback( WP_REST_Request $request ): WP_REST_Response {
		$post_id = absint( $request->get_param( 'post_id' ) );
		$status  = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( '' === $status ) {
			$status = 'all';
		}

		return new WP_REST_Response(
			array(
				'items'  => $this->feedback->get_for_post( $post_id, $status, true ),
				'counts' => $this->feedback->get_counts( $post_id ),
			),
			200
		);
	}

	/**
	 * PATCH/PUT /feedback/{id}
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_feedback_status( WP_REST_Request $request ) {
		$feedback_id = absint( $request->get_param( 'id' ) );
		$status      = sanitize_key( (string) $request->get_param( 'status' ) );

		$updated = $this->feedback->update_status( $feedback_id, $status );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return new WP_REST_Response(
			array(
				'item'   => $updated,
				'counts' => $this->feedback->get_counts( (int) $updated['post_id'] ),
			),
			200
		);
	}

	/**
	 * DELETE /feedback/{id}
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_feedback_item( WP_REST_Request $request ) {
		$feedback_id = absint( $request->get_param( 'id' ) );
		$existing    = $this->feedback->get_by_id( $feedback_id, false );
		if ( ! $existing ) {
			return new WP_Error( 'draftpin_not_found', __( 'Feedback item not found.', 'draftpin' ), array( 'status' => 404 ) );
		}

		$post_id = (int) $existing['post_id'];
		$this->feedback->delete_feedback( $feedback_id );

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'counts'  => $this->feedback->get_counts( $post_id ),
			),
			200
		);
	}

	/**
	 * POST /feedback/{id}/replies
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_feedback_reply( WP_REST_Request $request ) {
		$feedback_id = absint( $request->get_param( 'id' ) );
		$message     = (string) $request->get_param( 'message' );

		$reply = $this->feedback->add_reply( $feedback_id, get_current_user_id(), $message );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		return new WP_REST_Response( array( 'reply' => $reply ), 201 );
	}

	/**
	 * GET /guest/feedback
	 */
	public function guest_get_feedback( WP_REST_Request $request ): WP_REST_Response {
		$validation = $request->get_param( '_draftpin_validated' );
		$post       = $validation['post'];
		$items      = $this->feedback->get_for_post( (int) $post->ID, 'all', false );

		// Strip internal editor metadata from guest responses.
		$public_items = array_map(
			static function ( array $item ): array {
				return array(
					'id'               => $item['id'],
					'pin_number'       => $item['pin_number'],
					'reviewer_name'    => $item['reviewer_name'],
					'feedback_message' => $item['feedback_message'],
					'element_type'     => $item['element_type'],
					'element_selector' => $item['element_selector'],
					'block_identifier' => $item['block_identifier'],
					'content_excerpt'  => $item['content_excerpt'],
					'status'           => $item['status'],
					'created_label'    => $item['created_label'],
				);
			},
			$items
		);

		return new WP_REST_Response(
			array(
				'items'  => $public_items,
				'counts' => $this->feedback->get_counts( (int) $post->ID ),
			),
			200
		);
	}

	/**
	 * POST /guest/feedback
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function guest_submit_feedback( WP_REST_Request $request ) {
		$validation = $request->get_param( '_draftpin_validated' );
		$post       = $validation['post'];
		$link       = $validation['link'];

		$payload = array(
			'reviewer_name'    => (string) $request->get_param( 'reviewer_name' ),
			'feedback_message' => (string) $request->get_param( 'feedback_message' ),
			'element_type'     => (string) $request->get_param( 'element_type' ),
			'element_selector' => (string) $request->get_param( 'element_selector' ),
			'block_identifier' => (string) $request->get_param( 'block_identifier' ),
			'content_excerpt'  => (string) $request->get_param( 'content_excerpt' ),
			'page_url'         => (string) $request->get_param( 'page_url' ),
		);

		$result = $this->feedback->create_feedback( $post, (int) $link->id, $payload );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'item'    => array(
					'id'               => $result['id'],
					'pin_number'       => $result['pin_number'],
					'reviewer_name'    => $result['reviewer_name'],
					'feedback_message' => $result['feedback_message'],
					'element_type'     => $result['element_type'],
					'element_selector' => $result['element_selector'],
					'block_identifier' => $result['block_identifier'],
					'content_excerpt'  => $result['content_excerpt'],
					'status'           => $result['status'],
					'created_label'    => $result['created_label'],
				),
				'counts'  => $this->feedback->get_counts( (int) $post->ID ),
				'message' => __( 'Thank you! Your feedback has been shared with the author.', 'draftpin' ),
			),
			201
		);
	}
}
