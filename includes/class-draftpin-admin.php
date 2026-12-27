<?php
/**
 * WordPress admin menus, settings screens, and scoped asset loading.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the DraftPin admin menu hierarchy and handles Settings/Help views.
 */
final class DraftPin_Admin {

	/**
	 * Settings service.
	 *
	 * @var DraftPin_Settings
	 */
	private DraftPin_Settings $settings;

	/**
	 * Dashboard controller.
	 *
	 * @var DraftPin_Dashboard
	 */
	private DraftPin_Dashboard $dashboard;

	/**
	 * Registered screen hook suffixes.
	 *
	 * @var array<int, string>
	 */
	private array $screen_hooks = array();

	/**
	 * Constructor.
	 */
	public function __construct( DraftPin_Settings $settings, DraftPin_Dashboard $dashboard ) {
		$this->settings  = $settings;
		$this->dashboard = $dashboard;
	}

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_draftpin_feedback_action', array( $this->dashboard, 'handle_bulk_or_row_action' ) );
		add_filter( 'plugin_action_links_' . DRAFTPIN_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Add Settings shortcut on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=draftpin-settings' );
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( 'Settings', 'draftpin' ) )
		);
		return $links;
	}

	/**
	 * Register top-level DraftPin menu and submenus.
	 */
	public function register_menus(): void {
		$this->screen_hooks[] = (string) add_menu_page(
			__( 'DraftPin', 'draftpin' ),
			__( 'DraftPin', 'draftpin' ),
			'edit_posts',
			'draftpin',
			array( $this->dashboard, 'render_dashboard_page' ),
			'dashicons-location',
			58
		);

		$this->screen_hooks[] = (string) add_submenu_page(
			'draftpin',
			__( 'Dashboard', 'draftpin' ),
			__( 'Dashboard', 'draftpin' ),
			'edit_posts',
			'draftpin',
			array( $this->dashboard, 'render_dashboard_page' )
		);

		$this->screen_hooks[] = (string) add_submenu_page(
			'draftpin',
			__( 'All Feedback', 'draftpin' ),
			__( 'All Feedback', 'draftpin' ),
			'edit_posts',
			'draftpin-feedback',
			array( $this->dashboard, 'render_feedback_page' )
		);

		$this->screen_hooks[] = (string) add_submenu_page(
			'draftpin',
			__( 'Settings', 'draftpin' ),
			__( 'Settings', 'draftpin' ),
			'manage_options',
			'draftpin-settings',
			array( $this, 'render_settings_page' )
		);

		$this->screen_hooks[] = (string) add_submenu_page(
			'draftpin',
			__( 'Help & Documentation', 'draftpin' ),
			__( 'Help & Documentation', 'draftpin' ),
			'edit_posts',
			'draftpin-help',
			array( $this, 'render_help_page' )
		);
	}

	/**
	 * Load admin CSS/JS strictly on DraftPin screens and supported post editors.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		$is_draftpin_screen = in_array( $hook_suffix, $this->screen_hooks, true );
		$is_editor_screen   = in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_draftpin_screen && ! $is_editor_screen ) {
			return;
		}

		wp_enqueue_style(
			'draftpin-admin',
			DRAFTPIN_PLUGIN_URL . 'admin/css/draftpin-admin.css',
			array(),
			DRAFTPIN_VERSION
		);

		wp_enqueue_script(
			'draftpin-admin',
			DRAFTPIN_PLUGIN_URL . 'admin/js/draftpin-admin.js',
			array(),
			DRAFTPIN_VERSION,
			true
		);

		wp_localize_script(
			'draftpin-admin',
			'draftpinAdminConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( DRAFTPIN_REST_NAMESPACE ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'strings' => array(
					'copied'         => __( 'Link copied to clipboard.', 'draftpin' ),
					'confirmRevoke'  => __( 'Revoke this preview link? Anyone using it will immediately lose access. Existing feedback will be kept.', 'draftpin' ),
					'confirmDelete'  => __( 'Permanently delete this feedback item and its replies?', 'draftpin' ),
					'errorGeneric'   => __( 'Something went wrong. Please try again.', 'draftpin' ),
					'noLinkYet'      => __( 'No active link', 'draftpin' ),
				),
			)
		);
	}

	/**
	 * Render the Settings admin screen using the WordPress Settings API.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access DraftPin settings.', 'draftpin' ) );
		}

		$settings        = $this->settings->get_all();
		$expiry_labels   = DraftPin_Helpers::get_expiration_labels();
		$available_types = DraftPin_Helpers::get_available_post_types();
		$option_name     = DraftPin_Settings::OPTION_NAME;
		?>
		<div class="wrap draftpin-wrap">
			<div class="draftpin-page-header">
				<div>
					<h1><?php esc_html_e( 'DraftPin Settings', 'draftpin' ); ?></h1>
					<p class="draftpin-subtitle"><?php esc_html_e( 'Configure preview expiration defaults, guest feedback rules, rate limiting, and privacy retention.', 'draftpin' ); ?></p>
				</div>
			</div>

			<?php settings_errors(); ?>

			<form method="post" action="options.php" class="draftpin-settings-form">
				<?php settings_fields( 'draftpin_settings_group' ); ?>

				<div class="draftpin-panel">
					<h2><?php esc_html_e( 'Preview Settings', 'draftpin' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="dp-default-expiry"><?php esc_html_e( 'Default preview expiration', 'draftpin' ); ?></label></th>
							<td>
								<select id="dp-default-expiry" name="<?php echo esc_attr( $option_name ); ?>[default_expiration]">
									<?php foreach ( $expiry_labels as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) $settings['default_expiration'], $key ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Allow never-expiring links', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[allow_never_expire]" value="1" <?php checked( 1, (int) $settings['allow_never_expire'] ); ?> />
									<?php esc_html_e( 'Allow editors to generate preview links without an automatic expiration date.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Enabled post types', 'draftpin' ); ?></th>
							<td>
								<fieldset class="draftpin-checkbox-grid">
									<?php foreach ( $available_types as $slug => $type_obj ) : ?>
										<label>
											<input
												type="checkbox"
												name="<?php echo esc_attr( $option_name ); ?>[enabled_post_types][]"
												value="<?php echo esc_attr( $slug ); ?>"
												<?php checked( in_array( $slug, (array) $settings['enabled_post_types'], true ) ); ?>
											/>
											<?php echo esc_html( $type_obj->labels->name ); ?>
										</label>
									<?php endforeach; ?>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Default preview behavior', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[default_review_mode]" value="1" <?php checked( 1, (int) $settings['default_review_mode'] ); ?> />
									<?php esc_html_e( 'Enable Review Mode automatically when a guest opens a preview link.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</div>

				<div class="draftpin-panel">
					<h2><?php esc_html_e( 'Feedback Settings', 'draftpin' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Allow anonymous feedback', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[allow_anonymous_feedback]" value="1" <?php checked( 1, (int) $settings['allow_anonymous_feedback'] ); ?> />
									<?php esc_html_e( 'Let guests submit feedback without entering their name.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Require reviewer name', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[require_reviewer_name]" value="1" <?php checked( 1, (int) $settings['require_reviewer_name'] ); ?> />
									<?php esc_html_e( 'Require guests to provide a name before submitting feedback (overrides anonymous mode).', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="dp-max-length"><?php esc_html_e( 'Maximum feedback length', 'draftpin' ); ?></label></th>
							<td>
								<input type="number" id="dp-max-length" class="small-text" min="100" max="5000" name="<?php echo esc_attr( $option_name ); ?>[max_feedback_length]" value="<?php echo esc_attr( (string) $settings['max_feedback_length'] ); ?>" />
								<span class="description"><?php esc_html_e( 'characters (100–5,000)', 'draftpin' ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Email notifications', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[enable_email_notifications]" value="1" <?php checked( 1, (int) $settings['enable_email_notifications'] ); ?> />
									<?php esc_html_e( 'Email the post author via WordPress mail when new guest feedback arrives.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</div>

				<div class="draftpin-panel">
					<h2><?php esc_html_e( 'Security Settings', 'draftpin' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable rate limiting', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[enable_rate_limiting]" value="1" <?php checked( 1, (int) $settings['enable_rate_limiting'] ); ?> />
									<?php esc_html_e( 'Protect guest feedback endpoints using short-lived hashed IP limits.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="dp-rate-max"><?php esc_html_e( 'Max submissions per window', 'draftpin' ); ?></label></th>
							<td>
								<input type="number" id="dp-rate-max" class="small-text" min="1" max="200" name="<?php echo esc_attr( $option_name ); ?>[rate_limit_max_submissions]" value="<?php echo esc_attr( (string) $settings['rate_limit_max_submissions'] ); ?>" />
								<?php esc_html_e( 'submissions every', 'draftpin' ); ?>
								<input type="number" class="small-text" min="1" max="1440" name="<?php echo esc_attr( $option_name ); ?>[rate_limit_window_minutes]" value="<?php echo esc_attr( (string) $settings['rate_limit_window_minutes'] ); ?>" />
								<?php esc_html_e( 'minutes', 'draftpin' ); ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="dp-rate-interval"><?php esc_html_e( 'Minimum time between submissions', 'draftpin' ); ?></label></th>
							<td>
								<input type="number" id="dp-rate-interval" class="small-text" min="0" max="300" name="<?php echo esc_attr( $option_name ); ?>[rate_limit_min_interval_secs]" value="<?php echo esc_attr( (string) $settings['rate_limit_min_interval_secs'] ); ?>" />
								<span class="description"><?php esc_html_e( 'seconds', 'draftpin' ); ?></span>
							</td>
						</tr>
					</table>
				</div>

				<div class="draftpin-panel">
					<h2><?php esc_html_e( 'Privacy Settings', 'draftpin' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="dp-retention"><?php esc_html_e( 'Data retention period', 'draftpin' ); ?></label></th>
							<td>
								<input type="number" id="dp-retention" class="small-text" min="0" max="3650" name="<?php echo esc_attr( $option_name ); ?>[data_retention_days]" value="<?php echo esc_attr( (string) $settings['data_retention_days'] ); ?>" />
								<span class="description"><?php esc_html_e( 'days for resolved feedback (0 keeps records indefinitely).', 'draftpin' ); ?></span>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Uninstall cleanup', 'draftpin' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $option_name ); ?>[delete_data_on_uninstall]" value="1" <?php checked( 1, (int) $settings['delete_data_on_uninstall'] ); ?> />
									<?php esc_html_e( 'Delete all DraftPin preview links, feedback, replies, and settings when the plugin is uninstalled. Disabled by default.', 'draftpin' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Privacy summary', 'draftpin' ); ?></th>
							<td>
								<p class="description">
									<?php esc_html_e( 'All preview tokens and feedback stay strictly inside your local WordPress database. Raw access tokens are never stored. Rate limiting uses a daily-pruned HMAC hash of the visitor IP address without storing raw IP addresses.', 'draftpin' ); ?>
								</p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save Settings', 'draftpin' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render Help & Documentation screen.
	 */
	public function render_help_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'draftpin' ) );
		}
		?>
		<div class="wrap draftpin-wrap">
			<div class="draftpin-page-header">
				<div>
					<h1><?php esc_html_e( 'DraftPin Help & Documentation', 'draftpin' ); ?></h1>
					<p class="draftpin-subtitle"><?php esc_html_e( 'Share drafts. Pin feedback. Publish confidently.', 'draftpin' ); ?></p>
				</div>
			</div>

			<div class="draftpin-panel">
				<h2><?php esc_html_e( 'Quick Start Workflow', 'draftpin' ); ?></h2>
				<ol class="draftpin-doc-list">
					<li><?php esc_html_e( 'Open any draft, pending, scheduled, or private post in the Block Editor or Classic Editor.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Open the DraftPin sidebar (or DraftPin metabox in Classic Editor) and click Generate Preview Link.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Copy the secure preview URL immediately—DraftPin stores only an HMAC-SHA256 hash in your database.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Share the link with your client. They can click paragraphs, headings, images, buttons, and blocks to pin contextual feedback without creating an account.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Return to the post editor to inspect feedback, jump to the linked block, reply internally, and mark items resolved.', 'draftpin' ); ?></li>
				</ol>
			</div>

			<div class="draftpin-panel">
				<h2><?php esc_html_e( 'Security & Caching Notes', 'draftpin' ); ?></h2>
				<ul class="draftpin-doc-list">
					<li><?php esc_html_e( 'Preview tokens use 256 bits of cryptographic entropy from random_bytes(32) and are verified in constant time with hash_equals().', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Preview responses send private, no-store, no-cache headers, X-Robots-Tag noindex/nofollow, and define DONOTCACHEPAGE for caching plugins.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'If your hosting uses edge page caching (e.g., Varnish or CDN rules), exclude requests containing the draftpin_token query parameter.', 'draftpin' ); ?></li>
					<li><?php esc_html_e( 'Unpublished post content is never returned by public REST endpoints.', 'draftpin' ); ?></li>
				</ul>
			</div>
		</div>
		<?php
	}
}
