<?php
/**
 * Consent Detector Class
 *
 * Detects which (if any) supported cookie consent plugin is active on the site.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent Detector Class
 *
 * Detects active cookie consent plugins via PHP class/function/constant checks.
 * Detection is performed purely via reflection — no WordPress options queries.
 *
 * Supported plugins:
 * - CookieBot
 * - Complianz
 * - CookieYes / Cookie Law Info
 * - GDPR Cookie Compliance (Moove)
 * - Cookie Notice by TFC
 * - Real Cookie Banner
 * - Borlabs Cookie
 * - WP DSGVO Tools
 *
 * @since 1.0.3
 */
class Opti_Behavior_Consent_Detector {

	/**
	 * Slug of the detected consent plugin, or null if none found.
	 *
	 * @since 1.0.3
	 * @var string|null
	 */
	private $detected_plugin = null;

	/**
	 * Human-readable label of the detected consent plugin, or empty string.
	 *
	 * @since 1.0.3
	 * @var string
	 */
	private $detected_plugin_label = '';

	/**
	 * Map of plugin slug → human-readable label.
	 *
	 * @since 1.0.3
	 * @var array<string, string>
	 */
	private static $labels = array(
		'cookiebot'          => 'CookieBot',
		'complianz'          => 'Complianz',
		'cookieyes'          => 'CookieYes / Cookie Law Info',
		'moove'              => 'GDPR Cookie Compliance (Moove)',
		'cookie-notice'      => 'Cookie Notice by TFC',
		'real-cookie-banner' => 'Real Cookie Banner',
		'borlabs'            => 'Borlabs Cookie',
		'wp-dsgvo'           => 'WP DSGVO Tools',
	);

	/**
	 * Constructor. Runs detection once and caches the result.
	 *
	 * @since 1.0.3
	 */
	public function __construct() {
		$this->detect();
	}

	/**
	 * Run detection in priority order and cache the first match.
	 *
	 * Detection order is chosen so that the most widely deployed plugins are
	 * checked first, minimising the number of checks on typical installs.
	 *
	 * @since 1.0.3
	 * @return void
	 */
	private function detect() {
		$checks = array(
			'cookiebot'          => array( $this, 'is_cookiebot_active' ),
			'complianz'          => array( $this, 'is_complianz_active' ),
			'cookieyes'          => array( $this, 'is_cookieyes_active' ),
			'moove'              => array( $this, 'is_moove_active' ),
			'cookie-notice'      => array( $this, 'is_cookie_notice_active' ),
			'real-cookie-banner' => array( $this, 'is_real_cookie_banner_active' ),
			'borlabs'            => array( $this, 'is_borlabs_active' ),
			'wp-dsgvo'           => array( $this, 'is_wp_dsgvo_active' ),
		);

		foreach ( $checks as $slug => $callback ) {
			if ( call_user_func( $callback ) ) {
				$this->detected_plugin       = $slug;
				$this->detected_plugin_label = self::$labels[ $slug ];
				return;
			}
		}
	}

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	/**
	 * Return the slug of the detected consent plugin, or null if none found.
	 *
	 * Possible return values:
	 * - null
	 * - 'cookiebot'
	 * - 'complianz'
	 * - 'cookieyes'
	 * - 'moove'
	 * - 'cookie-notice'
	 * - 'real-cookie-banner'
	 * - 'borlabs'
	 * - 'wp-dsgvo'
	 *
	 * @since 1.0.3
	 * @return string|null Plugin slug or null.
	 */
	public function get_detected_plugin() {
		return $this->detected_plugin;
	}

	/**
	 * Return the human-readable name of the detected consent plugin.
	 *
	 * Returns an empty string when no consent plugin is detected.
	 *
	 * @since 1.0.3
	 * @return string Human-readable plugin name, or empty string.
	 */
	public function get_detected_plugin_label() {
		return $this->detected_plugin_label;
	}

	/**
	 * Return true when at least one supported consent plugin is active.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	public function has_consent_plugin() {
		return null !== $this->detected_plugin;
	}

	// -------------------------------------------------------------------------
	// Per-plugin detection helpers
	// -------------------------------------------------------------------------

	/**
	 * Detect CookieBot (Usercentrics Cookiebot).
	 *
	 * Checks for the main plugin class introduced in CookieBot v3+.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_cookiebot_active() {
		return class_exists( 'CYBOT_A_Cookiebot' );
	}

	/**
	 * Detect Complianz GDPR/CCPA Cookie Consent.
	 *
	 * The plugin registers a helper function used throughout its codebase.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_complianz_active() {
		return function_exists( 'cmplz_get_cookie_category' );
	}

	/**
	 * Detect CookieYes / Cookie Law Info.
	 *
	 * The plugin may be active under either of two class names depending on the
	 * version installed, and may also define a plugin name constant.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_cookieyes_active() {
		return class_exists( 'Cookie_Law_Info' )
			|| class_exists( 'CookieYes\Lite\App' )
			|| defined( 'CLI_PLUGIN_NAME' );
	}

	/**
	 * Detect GDPR Cookie Compliance by Moove Agency.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_moove_active() {
		return class_exists( 'Moove_GDPR_Cookie_Compliance' );
	}

	/**
	 * Detect Cookie Notice & Compliance for GDPR/CCPA (TFC / hu-manity.co).
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_cookie_notice_active() {
		return class_exists( 'Cookie_Notice' );
	}

	/**
	 * Detect Real Cookie Banner (devowl.io).
	 *
	 * The plugin uses a namespaced core class in all versions.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_real_cookie_banner_active() {
		return class_exists( 'DevOwl\\RealCookieBanner\\Core' );
	}

	/**
	 * Detect Borlabs Cookie.
	 *
	 * Borlabs v3+ uses a namespaced class hierarchy. v2 used a global class.
	 * Both are checked to support legacy installs.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_borlabs_active() {
		return class_exists( 'BorlabsCookie\\System\\Cookie\\Stat' )
			|| class_exists( 'Borlabs_Cookie' );
	}

	/**
	 * Detect WP DSGVO Tools (formerly Borlabs v1 / wp-dsgvo-tools).
	 *
	 * This plugin registers a standalone global helper function.
	 *
	 * @since 1.0.3
	 * @return bool
	 */
	private function is_wp_dsgvo_active() {
		return function_exists( 'borlabs_cookie_status_helper' );
	}
}
