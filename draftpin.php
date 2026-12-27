<?php
/**
 * Plugin Name:       DraftPin
 * Plugin URI:        https://github.com/umangprajapati/draftpin
 * Description:       DraftPin lets you securely share unpublished WordPress posts and pages with clients through temporary preview links. Guests can click directly on content elements to leave contextual feedback without creating a WordPress account.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Umang Prajapati
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       draftpin
 * Domain Path:       /languages
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'DRAFTPIN_VERSION', '1.0.0' );
define( 'DRAFTPIN_DB_VERSION', '1.0.0' );
define( 'DRAFTPIN_PLUGIN_FILE', __FILE__ );
define( 'DRAFTPIN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'DRAFTPIN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'DRAFTPIN_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'DRAFTPIN_REST_NAMESPACE', 'draftpin/v1' );
define( 'DRAFTPIN_QUERY_VAR', 'draftpin_token' );

/**
 * Enforce minimum PHP version.
 */
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'DraftPin requires PHP 8.0 or higher. Please upgrade PHP to activate the plugin.', 'draftpin' )
			);
		}
	);
	return;
}

/**
 * Load core classes.
 */
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-helpers.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-database.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-activator.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-deactivator.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-settings.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-token-manager.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-notifications.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-feedback.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-preview.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-rest-api.php';
require_once DRAFTPIN_PLUGIN_DIR . 'includes/class-draftpin-admin.php';

require_once DRAFTPIN_PLUGIN_DIR . 'admin/class-draftpin-dashboard.php';
require_once DRAFTPIN_PLUGIN_DIR . 'admin/class-draftpin-editor.php';
require_once DRAFTPIN_PLUGIN_DIR . 'admin/class-draftpin-metabox.php';

require_once DRAFTPIN_PLUGIN_DIR . 'public/class-draftpin-public.php';

register_activation_hook( __FILE__, array( 'DraftPin_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DraftPin_Deactivator', 'deactivate' ) );

/**
 * Main plugin bootstrap class.
 */
final class DraftPin_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Settings service.
	 *
	 * @var DraftPin_Settings
	 */
	public DraftPin_Settings $settings;

	/**
	 * Token manager service.
	 *
	 * @var DraftPin_Token_Manager
	 */
	public DraftPin_Token_Manager $tokens;

	/**
	 * Feedback service.
	 *
	 * @var DraftPin_Feedback
	 */
	public DraftPin_Feedback $feedback;

	/**
	 * Preview handler service.
	 *
	 * @var DraftPin_Preview
	 */
	public DraftPin_Preview $preview;

	/**
	 * Retrieve singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings = new DraftPin_Settings();
		$this->tokens   = new DraftPin_Token_Manager( $this->settings );
		$notifications  = new DraftPin_Notifications( $this->settings );
		$this->feedback = new DraftPin_Feedback( $this->settings, $notifications );
		$this->preview  = new DraftPin_Preview( $this->tokens, $this->feedback, $this->settings );

		$this->register_hooks();
	}

	/**
	 * Register WordPress hooks.
	 */
	private function register_hooks(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade_database' ) );
		add_action( 'draftpin_daily_cleanup', array( $this, 'run_daily_cleanup' ) );

		$this->settings->init();
		$this->preview->init();

		$rest_api = new DraftPin_REST_API( $this->tokens, $this->feedback, $this->settings );
		$rest_api->init();

		$public = new DraftPin_Public( $this->preview );
		$public->init();

		if ( is_admin() ) {
			$dashboard = new DraftPin_Dashboard( $this->tokens, $this->feedback, $this->settings );
			$admin     = new DraftPin_Admin( $this->settings, $dashboard );
			$editor    = new DraftPin_Editor( $this->tokens, $this->feedback, $this->settings );
			$metabox   = new DraftPin_Metabox( $this->tokens, $this->feedback, $this->settings );

			$admin->init();
			$editor->init();
			$metabox->init();
		}
	}

	/**
	 * Load plugin translation files.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'draftpin',
			false,
			dirname( DRAFTPIN_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Check and run database migrations safely if plugin version changed.
	 */
	public function maybe_upgrade_database(): void {
		$installed = get_option( 'draftpin_db_version', '' );
		if ( DRAFTPIN_DB_VERSION !== $installed ) {
			DraftPin_Database::install();
		}
	}

	/**
	 * Scheduled cleanup task for expired links, rate limits, and optional retention.
	 */
	public function run_daily_cleanup(): void {
		$this->tokens->mark_expired_links();
		$this->feedback->cleanup_rate_limits();
		$this->feedback->purge_expired_retention_data();
	}
}

/**
 * Global accessor for the DraftPin plugin instance.
 */
function draftpin(): DraftPin_Plugin {
	return DraftPin_Plugin::instance();
}

draftpin();
