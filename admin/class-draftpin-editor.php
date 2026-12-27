<?php
/**
 * Gutenberg block editor sidebar integration.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the DraftPin Gutenberg sidebar on supported block-editor screens.
 */
final class DraftPin_Editor {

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
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Enqueue the Gutenberg sidebar script only for enabled post types and authorized editors.
	 */
	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || empty( $screen->post_type ) || ! $this->settings->is_post_type_enabled( $screen->post_type ) ) {
			return;
		}

		global $post;
		$post_id = $post instanceof WP_Post ? (int) $post->ID : 0;
		if ( $post_id <= 0 || ! DraftPin_Helpers::current_user_can_manage_post( $post_id ) ) {
			return;
		}

		$deps = array(
			'wp-plugins',
			'wp-element',
			'wp-components',
			'wp-data',
			'wp-api-fetch',
			'wp-i18n',
			'wp-edit-post',
		);

		if ( wp_script_is( 'wp-editor', 'registered' ) ) {
			$deps[] = 'wp-editor';
		}

		wp_enqueue_script(
			'draftpin-editor',
			DRAFTPIN_PLUGIN_URL . 'admin/js/draftpin-editor.js',
			$deps,
			DRAFTPIN_VERSION,
			true
		);

		wp_set_script_translations( 'draftpin-editor', 'draftpin', DRAFTPIN_PLUGIN_DIR . 'languages' );

		wp_localize_script(
			'draftpin-editor',
			'draftpinEditorData',
			array(
				'postId'             => $post_id,
				'postStatus'         => get_post_status( $post_id ),
				'isPreviewable'      => DraftPin_Helpers::is_post_previewable_status( (string) get_post_status( $post_id ) ),
				'restBase'           => DRAFTPIN_REST_NAMESPACE,
				'allowNeverExpire'   => (bool) $this->settings->get( 'allow_never_expire', 0 ),
				'defaultExpiration'  => (string) $this->settings->get( 'default_expiration', '7d' ),
				'expirationLabels'   => DraftPin_Helpers::get_expiration_labels(),
				'initialLink'        => $this->tokens->get_link_summary_for_post( $post_id ),
				'initialFeedback'    => $this->feedback->get_for_post( $post_id, 'all', true ),
				'initialCounts'      => $this->feedback->get_counts( $post_id ),
			)
		);
	}
}
