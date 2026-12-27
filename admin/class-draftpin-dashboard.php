<?php
/**
 * Admin dashboard and All Feedback list screen.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the DraftPin Dashboard and All Feedback screens with search, filter, sort, and pagination.
 */
final class DraftPin_Dashboard {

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
	 * Handle nonce-protected status toggle and delete actions from the All Feedback table.
	 */
	public function handle_bulk_or_row_action(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'draftpin' ) );
		}

		$action      = isset( $_GET['dp_action'] ) ? sanitize_key( wp_unslash( $_GET['dp_action'] ) ) : '';
		$feedback_id = isset( $_GET['feedback_id'] ) ? absint( wp_unslash( $_GET['feedback_id'] ) ) : 0;

		if ( $feedback_id <= 0 || ! in_array( $action, array( 'resolve', 'reopen', 'delete' ), true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=draftpin-feedback' ) );
			exit;
		}

		check_admin_referer( 'draftpin_feedback_' . $action . '_' . $feedback_id );

		$item = $this->feedback->get_by_id( $feedback_id, false );
		if ( ! $item || ! DraftPin_Helpers::current_user_can_manage_post( (int) $item['post_id'] ) ) {
			wp_die( esc_html__( 'You do not have permission to modify this feedback item.', 'draftpin' ) );
		}

		if ( 'resolve' === $action ) {
			$this->feedback->update_status( $feedback_id, 'resolved' );
		} elseif ( 'reopen' === $action ) {
			$this->feedback->update_status( $feedback_id, 'open' );
		} elseif ( 'delete' === $action ) {
			$this->feedback->delete_feedback( $feedback_id );
		}

		$redirect_back = wp_get_referer() ?: admin_url( 'admin.php?page=draftpin-feedback' );
		$redirect_back = add_query_arg( 'dp_notice', $action, $redirect_back );
		wp_safe_redirect( $redirect_back );
		exit;
	}

	/**
	 * Render Dashboard overview screen.
	 */
	public function render_dashboard_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view the DraftPin dashboard.', 'draftpin' ) );
		}

		$link_counts     = $this->tokens->get_counts();
		$feedback_counts = $this->feedback->get_counts();
		$recent          = $this->feedback->query(
			array(
				'page'     => 1,
				'per_page' => 10,
				'orderby'  => 'created_at',
				'order'    => 'DESC',
			)
		);
		?>
		<div class="wrap draftpin-wrap">
			<div class="draftpin-page-header">
				<div>
					<h1><?php esc_html_e( 'DraftPin Dashboard', 'draftpin' ); ?></h1>
					<p class="draftpin-subtitle"><?php esc_html_e( 'Share drafts. Pin feedback. Publish confidently.', 'draftpin' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=draftpin-feedback' ) ); ?>">
					<?php esc_html_e( 'View All Feedback', 'draftpin' ); ?>
				</a>
			</div>

			<div class="draftpin-kpi-grid">
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Total preview links', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value"><?php echo esc_html( number_format_i18n( $link_counts['total'] ) ); ?></strong>
				</div>
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Active preview links', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value draftpin-text-primary"><?php echo esc_html( number_format_i18n( $link_counts['active'] ) ); ?></strong>
				</div>
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Expired preview links', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value draftpin-text-warning"><?php echo esc_html( number_format_i18n( $link_counts['expired'] ) ); ?></strong>
				</div>
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Total feedback', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value"><?php echo esc_html( number_format_i18n( $feedback_counts['total'] ) ); ?></strong>
				</div>
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Open feedback', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value draftpin-text-warning"><?php echo esc_html( number_format_i18n( $feedback_counts['open'] ) ); ?></strong>
				</div>
				<div class="draftpin-kpi-card">
					<span class="draftpin-kpi-label"><?php esc_html_e( 'Resolved feedback', 'draftpin' ); ?></span>
					<strong class="draftpin-kpi-value draftpin-text-success"><?php echo esc_html( number_format_i18n( $feedback_counts['resolved'] ) ); ?></strong>
				</div>
			</div>

			<div class="draftpin-panel">
				<div class="draftpin-panel-header">
					<h2><?php esc_html_e( 'Recent Feedback Activity', 'draftpin' ); ?></h2>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=draftpin-feedback' ) ); ?>"><?php esc_html_e( 'Browse all', 'draftpin' ); ?></a>
				</div>
				<?php $this->render_feedback_table( $recent['items'], true ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render All Feedback screen with filters, search, sorting, and pagination.
	 */
	public function render_feedback_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view DraftPin feedback.', 'draftpin' ) );
		}

		// Read-only table filters.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at';
		$order    = isset( $_GET['order'] ) && 'ASC' === strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		$notice   = isset( $_GET['dp_notice'] ) ? sanitize_key( wp_unslash( $_GET['dp_notice'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = $this->feedback->query(
			array(
				'status'   => $status,
				'search'   => $search,
				'page'     => $paged,
				'per_page' => 20,
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);

		$counts = $this->feedback->get_counts();
		?>
		<div class="wrap draftpin-wrap">
			<div class="draftpin-page-header">
				<div>
					<h1><?php esc_html_e( 'All Feedback', 'draftpin' ); ?></h1>
					<p class="draftpin-subtitle"><?php esc_html_e( 'Review, resolve, reopen, or permanently remove guest feedback across all drafts.', 'draftpin' ); ?></p>
				</div>
			</div>

			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						if ( 'resolve' === $notice ) {
							esc_html_e( 'Feedback marked as resolved.', 'draftpin' );
						} elseif ( 'reopen' === $notice ) {
							esc_html_e( 'Feedback reopened.', 'draftpin' );
						} elseif ( 'delete' === $notice ) {
							esc_html_e( 'Feedback deleted permanently.', 'draftpin' );
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="draftpin-toolbar">
				<ul class="subsubsub">
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=draftpin-feedback&status=all' ) ); ?>" class="<?php echo 'all' === $status ? 'current' : ''; ?>">
							<?php esc_html_e( 'All', 'draftpin' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?>)</span>
						</a> |
					</li>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=draftpin-feedback&status=open' ) ); ?>" class="<?php echo 'open' === $status ? 'current' : ''; ?>">
							<?php esc_html_e( 'Open', 'draftpin' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $counts['open'] ) ); ?>)</span>
						</a> |
					</li>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=draftpin-feedback&status=resolved' ) ); ?>" class="<?php echo 'resolved' === $status ? 'current' : ''; ?>">
							<?php esc_html_e( 'Resolved', 'draftpin' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $counts['resolved'] ) ); ?>)</span>
						</a>
					</li>
				</ul>

				<form method="get" class="draftpin-search-form">
					<input type="hidden" name="page" value="draftpin-feedback" />
					<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search feedback or post…', 'draftpin' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Search', 'draftpin' ); ?></button>
				</form>
			</div>

			<div class="draftpin-panel draftpin-panel-table">
				<?php $this->render_feedback_table( $result['items'], false, $orderby, $order ); ?>
			</div>

			<?php if ( $result['total_pages'] > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $result['total_pages'],
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a clean WordPress table of feedback rows.
	 *
	 * @param array<int, array<string, mixed>> $items   Feedback rows.
	 * @param bool                             $compact Compact mode for dashboard overview.
	 */
	private function render_feedback_table( array $items, bool $compact = false, string $orderby = 'created_at', string $order = 'DESC' ): void {
		if ( empty( $items ) ) {
			?>
			<div class="draftpin-empty-state">
				<p><?php esc_html_e( 'No feedback found yet. Generate a preview link from any unpublished post editor to invite guest reviewers.', 'draftpin' ); ?></p>
			</div>
			<?php
			return;
		}

		$next_order = 'ASC' === $order ? 'DESC' : 'ASC';
		?>
		<table class="wp-list-table widefat fixed striped draftpin-table">
			<thead>
				<tr>
					<th>
						<?php if ( $compact ) : ?>
							<?php esc_html_e( 'Post', 'draftpin' ); ?>
						<?php else : ?>
							<a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'post', 'order' => $next_order ) ) ); ?>"><?php esc_html_e( 'Post', 'draftpin' ); ?></a>
						<?php endif; ?>
					</th>
					<th>
						<?php if ( $compact ) : ?>
							<?php esc_html_e( 'Reviewer', 'draftpin' ); ?>
						<?php else : ?>
							<a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'reviewer', 'order' => $next_order ) ) ); ?>"><?php esc_html_e( 'Reviewer', 'draftpin' ); ?></a>
						<?php endif; ?>
					</th>
					<th><?php esc_html_e( 'Feedback', 'draftpin' ); ?></th>
					<th class="draftpin-col-status">
						<?php if ( $compact ) : ?>
							<?php esc_html_e( 'Status', 'draftpin' ); ?>
						<?php else : ?>
							<a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'status', 'order' => $next_order ) ) ); ?>"><?php esc_html_e( 'Status', 'draftpin' ); ?></a>
						<?php endif; ?>
					</th>
					<th class="draftpin-col-date">
						<?php if ( $compact ) : ?>
							<?php esc_html_e( 'Date', 'draftpin' ); ?>
						<?php else : ?>
							<a href="<?php echo esc_url( add_query_arg( array( 'orderby' => 'created_at', 'order' => $next_order ) ) ); ?>"><?php esc_html_e( 'Date', 'draftpin' ); ?></a>
						<?php endif; ?>
					</th>
					<th class="draftpin-col-action"><?php esc_html_e( 'Action', 'draftpin' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $item ) : ?>
					<?php
					$fid       = (int) $item['id'];
					$pid       = (int) $item['post_id'];
					$edit_url  = admin_url( 'post.php?post=' . $pid . '&action=edit' );
					$is_open   = 'open' === $item['status'];
					$can_edit  = DraftPin_Helpers::current_user_can_manage_post( $pid );
					$toggle_ac = $is_open ? 'resolve' : 'reopen';
					$toggle_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=draftpin_feedback_action&dp_action=' . $toggle_ac . '&feedback_id=' . $fid ),
						'draftpin_feedback_' . $toggle_ac . '_' . $fid
					);
					$delete_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=draftpin_feedback_action&dp_action=delete&feedback_id=' . $fid ),
						'draftpin_feedback_delete_' . $fid
					);
					?>
					<tr>
						<td>
							<a href="<?php echo esc_url( $edit_url ); ?>" class="draftpin-post-link">
								<strong><?php echo esc_html( (string) $item['post_title'] ); ?></strong>
							</a>
							<div class="draftpin-row-meta">
								<?php echo esc_html( sprintf( '#%d · %s', (int) $item['pin_number'], ucfirst( (string) $item['element_type'] ) ) ); ?>
							</div>
						</td>
						<td><?php echo esc_html( (string) $item['reviewer_name'] ); ?></td>
						<td>
							<div class="draftpin-message-preview"><?php echo esc_html( (string) $item['feedback_message'] ); ?></div>
							<?php if ( ! empty( $item['content_excerpt'] ) ) : ?>
								<div class="draftpin-row-excerpt">&ldquo;<?php echo esc_html( wp_trim_words( (string) $item['content_excerpt'], 14, '…' ) ); ?>&rdquo;</div>
							<?php endif; ?>
						</td>
						<td>
							<span class="draftpin-status-label draftpin-status-<?php echo esc_attr( (string) $item['status'] ); ?>">
								<?php echo $is_open ? esc_html__( 'Open', 'draftpin' ) : esc_html__( 'Resolved', 'draftpin' ); ?>
							</span>
						</td>
						<td class="draftpin-col-date"><?php echo esc_html( (string) $item['created_label'] ); ?></td>
						<td class="draftpin-col-action">
							<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Open Editor', 'draftpin' ); ?></a>
							<?php if ( $can_edit ) : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small">
									<?php echo $is_open ? esc_html__( 'Resolve', 'draftpin' ) : esc_html__( 'Reopen', 'draftpin' ); ?>
								</a>
								<?php if ( ! $compact ) : ?>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small draftpin-danger-link" data-draftpin-confirm="delete">
										<?php esc_html_e( 'Delete', 'draftpin' ); ?>
									</a>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
