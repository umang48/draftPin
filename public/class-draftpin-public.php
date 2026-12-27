<?php
/**
 * Public asset enqueue scoped strictly to active DraftPin preview requests.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues guest preview styles and scripts only when rendering a DraftPin preview.
 */
final class DraftPin_Public {

	/**
	 * Preview controller instance.
	 *
	 * @var DraftPin_Preview
	 */
	private DraftPin_Preview $preview;

	/**
	 * Constructor.
	 */
	public function __construct( DraftPin_Preview $preview ) {
		$this->preview = $preview;
	}

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_preview_assets' ) );
	}

	/**
	 * Enqueue DraftPin CSS and JS strictly on DraftPin guest preview responses.
	 */
	public function enqueue_preview_assets(): void {
		if ( ! $this->preview->is_preview_request() ) {
			return;
		}

		$context = $this->preview->get_context();
		if ( null === $context || empty( $context['post'] ) ) {
			return;
		}

		wp_enqueue_style(
			'draftpin-public',
			DRAFTPIN_PLUGIN_URL . 'public/css/draftpin-public.css',
			array(),
			DRAFTPIN_VERSION
		);

		wp_enqueue_script(
			'draftpin-feedback',
			DRAFTPIN_PLUGIN_URL . 'public/js/draftpin-feedback.js',
			array(),
			DRAFTPIN_VERSION,
			true
		);

		$post = $context['post'];
		$public_feedback = array_map(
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
			(array) $context['feedback']
		);

		wp_localize_script(
			'draftpin-feedback',
			'draftpinPreviewData',
			array(
				'postId'          => (int) $post->ID,
				'token'           => $this->preview->get_raw_token(),
				'restUrl'         => esc_url_raw( rest_url( DRAFTPIN_REST_NAMESPACE . '/guest/feedback' ) ),
				'initialFeedback' => $public_feedback,
				'settings'        => $context['settings'],
				'cleanPageUrl'    => esc_url_raw( remove_query_arg( array( DRAFTPIN_QUERY_VAR ), get_permalink( $post ) ?: home_url( '/' ) ) ),
			)
		);
	}
}
