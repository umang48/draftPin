<?php
/**
 * WordPress Settings API integration and typed option accessors.
 *
 * @package DraftPin
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages DraftPin plugin settings.
 */
final class DraftPin_Settings {

	/**
	 * Option name in wp_options.
	 */
	public const OPTION_NAME = 'draftpin_settings';

	/**
	 * Register WordPress hooks.
	 */
	public function init(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Default settings values.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'default_expiration'           => '7d',
			'allow_never_expire'           => 0,
			'enabled_post_types'           => array( 'post', 'page' ),
			'default_review_mode'          => 1,
			'allow_anonymous_feedback'     => 1,
			'require_reviewer_name'        => 0,
			'max_feedback_length'          => 1500,
			'enable_email_notifications'   => 1,
			'enable_rate_limiting'         => 1,
			'rate_limit_max_submissions'   => 15,
			'rate_limit_window_minutes'    => 15,
			'rate_limit_min_interval_secs' => 5,
			'data_retention_days'          => 90,
			'delete_data_on_uninstall'     => 0,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		$stored = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::get_defaults() );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param mixed $fallback Fallback value.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $fallback;
	}

	/**
	 * Check if a post type is enabled for DraftPin.
	 */
	public function is_post_type_enabled( string $post_type ): bool {
		$enabled = $this->get( 'enabled_post_types', array( 'post', 'page' ) );
		return is_array( $enabled ) && in_array( $post_type, $enabled, true );
	}

	/**
	 * Register settings using the WordPress Settings API.
	 */
	public function register_settings(): void {
		register_setting(
			'draftpin_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Sanitize settings payload before saving.
	 *
	 * @param mixed $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! is_array( $input ) ) {
			return self::get_defaults();
		}

		$defaults          = self::get_defaults();
		$allowed_expiries  = array_keys( DraftPin_Helpers::get_expiration_options() );
		$available_types   = array_keys( DraftPin_Helpers::get_available_post_types() );
		$default_expiry    = isset( $input['default_expiration'] ) ? sanitize_key( (string) $input['default_expiration'] ) : (string) $defaults['default_expiration'];
		$allow_never       = ! empty( $input['allow_never_expire'] ) ? 1 : 0;

		if ( ! in_array( $default_expiry, $allowed_expiries, true ) ) {
			$default_expiry = '7d';
		}
		if ( 'never' === $default_expiry && ! $allow_never ) {
			$default_expiry = '7d';
		}

		$enabled_post_types = array();
		if ( isset( $input['enabled_post_types'] ) && is_array( $input['enabled_post_types'] ) ) {
			foreach ( $input['enabled_post_types'] as $type ) {
				$clean_type = sanitize_key( (string) $type );
				if ( in_array( $clean_type, $available_types, true ) ) {
					$enabled_post_types[] = $clean_type;
				}
			}
		}
		if ( empty( $enabled_post_types ) ) {
			$enabled_post_types = array( 'post', 'page' );
		}

		$require_name    = ! empty( $input['require_reviewer_name'] ) ? 1 : 0;
		$allow_anonymous = ! empty( $input['allow_anonymous_feedback'] ) ? 1 : 0;
		if ( $require_name ) {
			$allow_anonymous = 0;
		}

		$max_length = isset( $input['max_feedback_length'] ) ? absint( $input['max_feedback_length'] ) : 1500;
		$max_length = max( 100, min( 5000, $max_length ) );

		$rate_max = isset( $input['rate_limit_max_submissions'] ) ? absint( $input['rate_limit_max_submissions'] ) : 15;
		$rate_max = max( 1, min( 200, $rate_max ) );

		$rate_window = isset( $input['rate_limit_window_minutes'] ) ? absint( $input['rate_limit_window_minutes'] ) : 15;
		$rate_window = max( 1, min( 1440, $rate_window ) );

		$min_interval = isset( $input['rate_limit_min_interval_secs'] ) ? absint( $input['rate_limit_min_interval_secs'] ) : 5;
		$min_interval = max( 0, min( 300, $min_interval ) );

		$retention = isset( $input['data_retention_days'] ) ? absint( $input['data_retention_days'] ) : 90;
		$retention = min( 3650, $retention );

		return array(
			'default_expiration'           => $default_expiry,
			'allow_never_expire'           => $allow_never,
			'enabled_post_types'           => array_values( array_unique( $enabled_post_types ) ),
			'default_review_mode'          => ! empty( $input['default_review_mode'] ) ? 1 : 0,
			'allow_anonymous_feedback'     => $allow_anonymous,
			'require_reviewer_name'        => $require_name,
			'max_feedback_length'          => $max_length,
			'enable_email_notifications'   => ! empty( $input['enable_email_notifications'] ) ? 1 : 0,
			'enable_rate_limiting'         => ! empty( $input['enable_rate_limiting'] ) ? 1 : 0,
			'rate_limit_max_submissions'   => $rate_max,
			'rate_limit_window_minutes'    => $rate_window,
			'rate_limit_min_interval_secs' => $min_interval,
			'data_retention_days'          => $retention,
			'delete_data_on_uninstall'     => ! empty( $input['delete_data_on_uninstall'] ) ? 1 : 0,
		);
	}
}
