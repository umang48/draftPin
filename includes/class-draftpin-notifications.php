<?php
/**
 * Email notifications for new guest feedback.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dispatches optional local WordPress email notifications via wp_mail().
 */
final class DraftPin_Notifications {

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
	 * Notify the post author when a guest leaves feedback.
	 *
	 * @param array<string, mixed> $feedback Feedback record array.
	 */
	public function send_new_feedback_notification( WP_Post $post, array $feedback ): void {
		if ( ! $this->settings->get( 'enable_email_notifications', 1 ) ) {
			return;
		}

		$author = get_userdata( (int) $post->post_author );
		$to     = $author && is_email( $author->user_email ) ? $author->user_email : (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}

		$reviewer = ! empty( $feedback['reviewer_name'] ) ? (string) $feedback['reviewer_name'] : __( 'Anonymous reviewer', 'draftpin' );
		$post_title = wp_strip_all_tags( get_the_title( $post ) );
		$edit_link  = admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' );

		$subject = sprintf(
			/* translators: %s: Post title */
			__( '[DraftPin] New feedback on "%s"', 'draftpin' ),
			$post_title
		);

		$lines = array(
			__( 'You received new guest feedback on an unpublished draft in WordPress:', 'draftpin' ),
			'',
			sprintf(
				/* translators: %s: Post title */
				__( 'Post: %s', 'draftpin' ),
				$post_title
			),
			sprintf(
				/* translators: %s: Reviewer display name */
				__( 'Reviewer: %s', 'draftpin' ),
				$reviewer
			),
			sprintf(
				/* translators: %s: Element type label */
				__( 'Target element: %s', 'draftpin' ),
				(string) $feedback['element_type']
			),
		);

		if ( ! empty( $feedback['content_excerpt'] ) ) {
			$lines[] = sprintf(
				/* translators: %s: Selected content excerpt */
				__( 'Excerpt: "%s"', 'draftpin' ),
				(string) $feedback['content_excerpt']
			);
		}

		$lines[] = '';
		$lines[] = __( 'Feedback:', 'draftpin' );
		$lines[] = (string) $feedback['feedback_message'];
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: Edit post URL */
			__( 'Review in WordPress editor: %s', 'draftpin' ),
			$edit_link
		);

		$message = implode( "\n", $lines );
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		wp_mail( $to, $subject, $message, $headers );
	}
}
