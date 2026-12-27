<?php
/**
 * Guest preview routing, security headers, and block target annotation.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Intercepts valid/invalid DraftPin preview requests and serves the isolated preview experience.
 */
final class DraftPin_Preview {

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
	 * Whether the current request is an active DraftPin preview.
	 *
	 * @var bool
	 */
	private bool $is_preview_request = false;

	/**
	 * Active preview validation payload.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $current_context = null;

	/**
	 * Raw preview token for the active valid request (kept in memory only).
	 *
	 * @var string
	 */
	private string $current_raw_token = '';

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
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_preview_request' ), 0 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'exclude_from_sitemaps' ), 10, 2 );
		add_filter( 'redirect_canonical', array( $this, 'disable_canonical_redirect' ), 10, 1 );
	}

	/**
	 * Optional pretty rewrite support for plugin activation flush.
	 */
	public static function register_rewrite_rules(): void {
		add_rewrite_rule(
			'^draftpin-preview/([0-9]+)/([a-f0-9]{64})/?$',
			'index.php?draftpin_post=$matches[1]&' . DRAFTPIN_QUERY_VAR . '=$matches[2]',
			'top'
		);
	}

	/**
	 * Register DraftPin query vars.
	 *
	 * @param array<int, string> $vars Existing query vars.
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = DRAFTPIN_QUERY_VAR;
		$vars[] = 'draftpin_post';
		return $vars;
	}

	/**
	 * Whether the current request is a DraftPin guest preview.
	 */
	public function is_preview_request(): bool {
		return $this->is_preview_request;
	}

	/**
	 * Active preview context data.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_context(): ?array {
		return $this->current_context;
	}

	/**
	 * Active raw token string for REST submission header.
	 */
	public function get_raw_token(): string {
		return $this->current_raw_token;
	}

	/**
	 * Prevent canonical redirect from stripping preview query args or disclosing slug.
	 *
	 * @param string|false $redirect_url Redirect destination.
	 * @return string|false
	 */
	public function disable_canonical_redirect( $redirect_url ) {
		if ( get_query_var( DRAFTPIN_QUERY_VAR ) || isset( $_GET[ DRAFTPIN_QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Guard core sitemap output if somehow called during a preview context.
	 *
	 * @param mixed  $provider Sitemap provider.
	 * @param string $name     Provider name.
	 * @return mixed
	 */
	public function exclude_from_sitemaps( $provider, string $name ) {
		if ( $this->is_preview_request ) {
			return false;
		}
		return $provider;
	}

	/**
	 * Main interceptor executed on template_redirect.
	 */
	public function handle_preview_request(): void {
		$raw_token = '';
		if ( isset( $_GET[ DRAFTPIN_QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw_token = sanitize_text_field( wp_unslash( $_GET[ DRAFTPIN_QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( get_query_var( DRAFTPIN_QUERY_VAR ) ) {
			$raw_token = sanitize_text_field( (string) get_query_var( DRAFTPIN_QUERY_VAR ) );
		}

		if ( '' === $raw_token ) {
			return;
		}

		$post_id = 0;
		if ( isset( $_GET['draftpin_post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = absint( wp_unslash( $_GET['draftpin_post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( get_query_var( 'draftpin_post' ) ) {
			$post_id = absint( get_query_var( 'draftpin_post' ) );
		}

		$this->is_preview_request = true;
		$this->send_private_headers();

		// Signal caching plugins not to cache or minify this private preview response.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		if ( ! defined( 'DONOTCACHEDB' ) ) {
			define( 'DONOTCACHEDB', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}

		// Hide admin bar during guest preview for an authentic client view.
		add_filter( 'show_admin_bar', '__return_false', 999 );
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		add_filter(
			'wp_robots',
			static function ( array $robots ): array {
				$robots['noindex']   = true;
				$robots['nofollow']  = true;
				$robots['noarchive'] = true;
				$robots['nosnippet'] = true;
				return $robots;
			},
			999
		);

		$validation = $this->tokens->validate_token( $raw_token, $post_id, true );

		if ( empty( $validation['valid'] ) ) {
			status_header( 'revoked' === $validation['reason'] || 'expired' === $validation['reason'] ? 410 : 403 );
			$reason = (string) ( $validation['reason'] ?? 'invalid' );
			require DRAFTPIN_PLUGIN_DIR . 'public/templates/access-denied.php';
			exit;
		}

		$this->current_raw_token = $raw_token;
		$this->current_context   = array(
			'post'     => $validation['post'],
			'link'     => $validation['link'],
			'feedback' => $this->feedback->get_for_post( (int) $validation['post']->ID, 'all', false ),
			'settings' => array(
				'default_review_mode'      => (bool) $this->settings->get( 'default_review_mode', 1 ),
				'allow_anonymous_feedback' => (bool) $this->settings->get( 'allow_anonymous_feedback', 1 ),
				'require_reviewer_name'    => (bool) $this->settings->get( 'require_reviewer_name', 0 ),
				'max_feedback_length'      => (int) $this->settings->get( 'max_feedback_length', 1500 ),
			),
		);

		add_filter( 'render_block', array( $this, 'annotate_gutenberg_block' ), 10, 2 );

		status_header( 200 );
		$draftpin_preview = $this;
		require DRAFTPIN_PLUGIN_DIR . 'public/templates/preview.php';
		exit;
	}

	/**
	 * Send strict private, no-store, noindex, referrer-safe HTTP response headers.
	 */
	private function send_private_headers(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Vary: Cookie' );
	}

	/**
	 * Annotate rendered Gutenberg blocks with stable DraftPin identifiers for reliable feedback anchoring.
	 *
	 * @param string               $block_content Rendered block HTML.
	 * @param array<string, mixed> $block         Parsed block array.
	 */
	public function annotate_gutenberg_block( string $block_content, array $block ): string {
		if ( '' === trim( $block_content ) || empty( $block['blockName'] ) ) {
			return $block_content;
		}

		$block_name = (string) $block['blockName'];
		$signature  = md5( $block_name . '|' . wp_strip_all_tags( $block_content ) );
		$block_id   = DraftPin_Helpers::sanitize_block_identifier( 'dp-' . substr( str_replace( '/', '-', $block_name ), 0, 40 ) . '-' . substr( $signature, 0, 10 ) );

		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$processor = new WP_HTML_Tag_Processor( $block_content );
			if ( $processor->next_tag() ) {
				$processor->set_attribute( 'data-draftpin-block', $block_id );
				$processor->set_attribute( 'data-draftpin-block-name', $block_name );
				return $processor->get_updated_html();
			}
		}

		return $block_content;
	}
}
