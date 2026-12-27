<?php
/**
 * Classic Editor metabox integration.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides full DraftPin preview link and feedback management inside the Classic Editor.
 */
final class DraftPin_Metabox {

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
	 * Register metabox hook.
	 */
	public function init(): void {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ), 10, 2 );
	}

	/**
	 * Register DraftPin metabox on Classic Editor screens for enabled post types.
	 */
	public function register_metabox( string $post_type, $post ): void {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( ! $this->settings->is_post_type_enabled( $post_type ) ) {
			return;
		}
		if ( ! DraftPin_Helpers::current_user_can_manage_post( (int) $post->ID ) ) {
			return;
		}

		add_meta_box(
			'draftpin_metabox',
			__( 'DraftPin — Guest Preview & Feedback', 'draftpin' ),
			array( $this, 'render_metabox' ),
			$post_type,
			'normal',
			'default',
			array(
				'__back_compat_meta_box' => true,
			)
		);
	}

	/**
	 * Render Classic Editor metabox contents.
	 */
	public function render_metabox( WP_Post $post ): void {
		$post_id          = (int) $post->ID;
		$link             = $this->tokens->get_link_summary_for_post( $post_id );
		$feedback_items   = $this->feedback->get_for_post( $post_id, 'all', true );
		$counts           = $this->feedback->get_counts( $post_id );
		$is_previewable   = DraftPin_Helpers::is_post_previewable_status( (string) $post->post_status );
		$expiry_labels    = DraftPin_Helpers::get_expiration_labels();
		$allow_never      = (bool) $this->settings->get( 'allow_never_expire', 0 );
		$selected_expiry  = (string) ( $link['expires_option'] ?? $this->settings->get( 'default_expiration', '7d' ) );
		?>
		<div class="draftpin-metabox" data-draftpin-post-id="<?php echo esc_attr( (string) $post_id ); ?>">
			<?php if ( ! $is_previewable ) : ?>
				<p class="draftpin-notice-inline">
					<?php esc_html_e( 'This post is already published. DraftPin guest previews are available for draft, pending, scheduled, and private posts.', 'draftpin' ); ?>
				</p>
			<?php else : ?>
				<div class="draftpin-metabox-link">
					<div class="draftpin-metabox-row">
						<label for="dp-metabox-expiry"><strong><?php esc_html_e( 'Expiration:', 'draftpin' ); ?></strong></label>
						<select id="dp-metabox-expiry" class="draftpin-expiry-select">
							<?php foreach ( $expiry_labels as $key => $label ) : ?>
								<?php if ( 'never' === $key && ! $allow_never ) : ?>
									<?php continue; ?>
								<?php endif; ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected_expiry, $key ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button button-primary draftpin-btn-generate">
							<?php echo 'active' === ( $link['status'] ?? '' ) ? esc_html__( 'Regenerate Link', 'draftpin' ) : esc_html__( 'Generate Preview Link', 'draftpin' ); ?>
						</button>
						<button type="button" class="button draftpin-btn-revoke" <?php echo 'active' !== ( $link['status'] ?? '' ) ? 'hidden' : ''; ?>>
							<?php esc_html_e( 'Revoke Link', 'draftpin' ); ?>
						</button>
					</div>

					<div class="draftpin-generated-url" hidden>
						<input type="text" readonly class="regular-text draftpin-url-input" value="" />
						<button type="button" class="button draftpin-btn-copy"><?php esc_html_e( 'Copy Link', 'draftpin' ); ?></button>
						<p class="description"><?php esc_html_e( 'Copy this URL now. DraftPin stores only a cryptographic hash and cannot display raw tokens again after reload.', 'draftpin' ); ?></p>
					</div>

					<div class="draftpin-link-meta">
						<span>
							<?php esc_html_e( 'Status:', 'draftpin' ); ?>
							<strong class="draftpin-link-status-text"><?php echo esc_html( ucfirst( (string) ( $link['status'] ?? 'none' ) ) ); ?></strong>
						</span>
						<?php if ( ! empty( $link['created_label'] ) ) : ?>
							<span>&middot; <?php esc_html_e( 'Created:', 'draftpin' ); ?> <?php echo esc_html( (string) $link['created_label'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $link['expires_label'] ) ) : ?>
							<span>&middot; <?php esc_html_e( 'Expires:', 'draftpin' ); ?> <span class="draftpin-link-expires-text"><?php echo esc_html( (string) $link['expires_label'] ); ?></span></span>
						<?php endif; ?>
					</div>
					<div class="draftpin-metabox-message" aria-live="polite"></div>
				</div>
			<?php endif; ?>

			<hr class="draftpin-divider" />

			<div class="draftpin-metabox-feedback">
				<div class="draftpin-metabox-fb-header">
					<strong>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: total, 2: open, 3: resolved */
								__( 'Feedback (%1$d total · %2$d open · %3$d resolved)', 'draftpin' ),
								(int) $counts['total'],
								(int) $counts['open'],
								(int) $counts['resolved']
							)
						);
						?>
					</strong>
					<div class="draftpin-filter-buttons" role="group" aria-label="<?php esc_attr_e( 'Filter feedback', 'draftpin' ); ?>">
						<button type="button" class="button button-small is-active" data-dp-filter="all"><?php esc_html_e( 'All', 'draftpin' ); ?></button>
						<button type="button" class="button button-small" data-dp-filter="open"><?php esc_html_e( 'Open', 'draftpin' ); ?></button>
						<button type="button" class="button button-small" data-dp-filter="resolved"><?php esc_html_e( 'Resolved', 'draftpin' ); ?></button>
					</div>
				</div>

				<div class="draftpin-metabox-list">
					<?php if ( empty( $feedback_items ) ) : ?>
						<p class="description draftpin-empty-inline"><?php esc_html_e( 'No guest feedback has been submitted for this post yet.', 'draftpin' ); ?></p>
					<?php else : ?>
						<?php foreach ( $feedback_items as $item ) : ?>
							<?php $is_open = 'open' === $item['status']; ?>
							<div class="draftpin-fb-card" data-dp-feedback-id="<?php echo esc_attr( (string) $item['id'] ); ?>" data-dp-status="<?php echo esc_attr( (string) $item['status'] ); ?>">
								<div class="draftpin-fb-card-head">
									<span>
										<strong>#<?php echo esc_html( (string) $item['pin_number'] ); ?> &middot; <?php echo esc_html( (string) $item['reviewer_name'] ); ?></strong>
										<span class="draftpin-fb-meta"><?php echo esc_html( ucfirst( (string) $item['element_type'] ) . ' · ' . (string) $item['created_label'] ); ?></span>
									</span>
									<span class="draftpin-status-label draftpin-status-<?php echo esc_attr( (string) $item['status'] ); ?>">
										<?php echo $is_open ? esc_html__( 'Open', 'draftpin' ) : esc_html__( 'Resolved', 'draftpin' ); ?>
									</span>
								</div>
								<p class="draftpin-fb-message"><?php echo esc_html( (string) $item['feedback_message'] ); ?></p>
								<?php if ( ! empty( $item['content_excerpt'] ) ) : ?>
									<p class="draftpin-fb-excerpt">&ldquo;<?php echo esc_html( (string) $item['content_excerpt'] ); ?>&rdquo;</p>
								<?php endif; ?>

								<?php if ( ! empty( $item['replies'] ) ) : ?>
									<div class="draftpin-fb-replies">
										<?php foreach ( $item['replies'] as $reply ) : ?>
											<div class="draftpin-fb-reply">
												<strong><?php echo esc_html( (string) $reply['author_name'] ); ?>:</strong>
												<?php echo esc_html( (string) $reply['message'] ); ?>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>

								<div class="draftpin-fb-actions">
									<button type="button" class="button button-small draftpin-fb-toggle" data-dp-next-status="<?php echo $is_open ? 'resolved' : 'open'; ?>">
										<?php echo $is_open ? esc_html__( 'Mark Resolved', 'draftpin' ) : esc_html__( 'Reopen', 'draftpin' ); ?>
									</button>
									<button type="button" class="button button-small draftpin-fb-reply-toggle"><?php esc_html_e( 'Reply', 'draftpin' ); ?></button>
									<button type="button" class="button button-small draftpin-danger-link draftpin-fb-delete"><?php esc_html_e( 'Delete', 'draftpin' ); ?></button>
								</div>

								<div class="draftpin-reply-form" hidden>
									<textarea rows="2" class="large-text draftpin-reply-input" placeholder="<?php esc_attr_e( 'Add an internal note or reply…', 'draftpin' ); ?>"></textarea>
									<button type="button" class="button button-primary button-small draftpin-reply-submit"><?php esc_html_e( 'Save Reply', 'draftpin' ); ?></button>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
