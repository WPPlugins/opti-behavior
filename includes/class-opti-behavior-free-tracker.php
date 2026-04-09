<?php
/**
 * Plugin Install Tracker
 *
 * Lightweight tracker that sends anonymous install data with a 24-hour
 * heartbeat to confirm the plugin is still active. Works for both Free
 * and Pro versions - automatically detects which is active.
 *
 * Data collected:
 * - Site URL
 * - Admin email
 * - Plugin type (free or pro)
 * - Plugin version
 * - WordPress version
 * - PHP version
 *
 * @package Opti-Behavior
 * @since 1.0.9.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Opti_Behavior_Free_Tracker
 *
 * Handles anonymous installation tracking for Opti-Behavior.
 * Uses a 24-hour heartbeat mechanism to track active installations.
 * Works for both Free-only and Free+Pro setups.
 *
 * @since 1.0.9.6
 */
class Opti_Behavior_Free_Tracker {

	/**
	 * Option name for tracking the last heartbeat time.
	 *
	 * @var string
	 */
	const OPTION_LAST_HEARTBEAT = 'opti_behavior_tracker_last_heartbeat';

	/**
	 * Option name for tracking if initial registration was done.
	 *
	 * @var string
	 */
	const OPTION_TRACKED = 'opti_behavior_tracked';

	/**
	 * Heartbeat interval in seconds (24 hours).
	 *
	 * @var int
	 */
	const HEARTBEAT_INTERVAL = 86400; // 24 hours

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - private for singleton pattern.
	 *
	 * Always initializes regardless of whether Pro is active.
	 * The tracker handles both Free-only and Free+Pro setups.
	 */
	private function __construct() {
		// Initialize tracking on admin_init (only for logged-in admins)
		add_action( 'admin_init', array( $this, 'maybe_track' ) );

		// Schedule daily heartbeat cron
		add_action( 'opti_behavior_daily_heartbeat', array( $this, 'send_heartbeat' ) );

		// Register activation hook for scheduling
		register_activation_hook( OPTI_BEHAVIOR_HEATMAP, array( $this, 'schedule_heartbeat' ) );

		// Register deactivation hook to notify API
		register_deactivation_hook( OPTI_BEHAVIOR_HEATMAP, array( $this, 'send_deactivation' ) );
	}

	/**
	 * Initialize the tracker.
	 *
	 * @return self
	 */
	public static function init() {
		return self::get_instance();
	}

	/**
	 * Schedule the daily heartbeat cron job and send an immediate heartbeat.
	 *
	 * Called on plugin activation. Sends a heartbeat right away so the API
	 * knows the plugin is active (re-activates disabled status if needed).
	 *
	 * @return void
	 */
	public function schedule_heartbeat() {
		if ( ! wp_next_scheduled( 'opti_behavior_daily_heartbeat' ) ) {
			wp_schedule_event( time() + self::HEARTBEAT_INTERVAL, 'daily', 'opti_behavior_daily_heartbeat' );
		}

		// Send immediate heartbeat on activation to re-activate status in the API
		$this->send_heartbeat();
	}

	/**
	 * Maybe track the installation.
	 *
	 * Checks if tracking is needed based on:
	 * 1. First time install (never tracked before)
	 * 2. Heartbeat interval elapsed (24 hours since last heartbeat)
	 *
	 * @return void
	 */
	public function maybe_track() {
		// Only track for admins
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Do not track until the admin has accepted the welcome/consent screen.
		if ( ! get_option( 'opti_behavior_consent_accepted' ) ) {
			return;
		}

		// Check if we need to send a heartbeat
		$last_heartbeat = get_option( self::OPTION_LAST_HEARTBEAT, 0 );
		$time_since_last = time() - (int) $last_heartbeat;

		// Send heartbeat if:
		// 1. Never tracked before (last_heartbeat = 0)
		// 2. Heartbeat interval has elapsed
		if ( 0 === $last_heartbeat || $time_since_last >= self::HEARTBEAT_INTERVAL ) {
			$this->send_heartbeat();
		}

		// Ensure cron is scheduled — guard with wp_next_scheduled() to avoid
		// an unnecessary DB query on every admin page load.
		if ( ! wp_next_scheduled( 'opti_behavior_daily_heartbeat' ) ) {
			$this->schedule_heartbeat();
		}
	}

	/**
	 * Send a heartbeat/tracking request to the API.
	 *
	 * Automatically detects whether Pro is active and sets plugin_type accordingly.
	 * Always sends both free_plugin_version and pro_plugin_version independently
	 * so the API can track each plugin's version separately.
	 *
	 * @return bool True if successful, false otherwise.
	 */
	public function send_heartbeat() {
		// Respect admin consent — do not transmit any data until accepted.
		if ( ! get_option( 'opti_behavior_consent_accepted' ) ) {
			return false;
		}

		$api_url = $this->get_api_url();

		// Detect plugin type: if Pro is active, report as 'pro'.
		// Defensive guard: if Pro was active within the last 24 hours but is temporarily
		// unavailable (e.g. cron context, memory limit), keep reporting 'pro' to prevent
		// a transient free heartbeat from downgrading the API installation record and
		// blocking recording encryption.
		$is_pro_active = defined( 'OPTI_BEHAVIOR_PRO_VERSION' );
		if ( $is_pro_active ) {
			$plugin_type = 'pro';
		} else {
			$pro_last_active = (int) get_option( 'opti_behavior_pro_last_active', 0 );
			$plugin_type     = ( $pro_last_active > 0 && ( time() - $pro_last_active ) < DAY_IN_SECONDS )
				? 'pro'
				: 'free';
		}

		// Free version is always available (this IS the free plugin)
		$free_version = defined( 'OPTI_BEHAVIOR_HEATMAP_VERSION' ) ? OPTI_BEHAVIOR_HEATMAP_VERSION : '1.0.0';

		// Pro version only if Pro add-on is active
		$pro_version = $is_pro_active ? OPTI_BEHAVIOR_PRO_VERSION : null;

		// Legacy plugin_version field (kept for backward compatibility)
		$plugin_version = $is_pro_active ? OPTI_BEHAVIOR_PRO_VERSION : $free_version;

		// Prepare tracking data
		$data = array(
			'site_url'            => get_site_url(),
			'plugin_type'         => $plugin_type,
			'plugin_version'      => $plugin_version,
			'free_plugin_version' => $free_version,
			'pro_plugin_version'  => $pro_version,
			'wp_version'          => get_bloginfo( 'version' ),
			'php_version'         => PHP_VERSION,
			'admin_email'         => get_option( 'admin_email' ),
		);

		// Send tracking request
		$response = wp_remote_post(
			$api_url . 'track-install',
			array(
				'body'        => wp_json_encode( $data ),
				'headers'     => array(
					'Content-Type' => 'application/json',
				),
				'timeout'     => 15,
				'sslverify'   => true,
				'blocking'    => true,
			)
		);

		// Check for errors
		if ( is_wp_error( $response ) ) {
			// Log error but don't expose it to user
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging only when WP_DEBUG is on.
				error_log( '[Opti-Behavior Tracker] Tracking error: ' . $response->get_error_message() );
			}
			return false;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );

		// Handle success
		if ( 200 === $response_code ) {
			// Update last heartbeat time
			update_option( self::OPTION_LAST_HEARTBEAT, time() );
			update_option( self::OPTION_TRACKED, true );
			return true;
		}

		// Handle rate limiting - still update timestamp to avoid hammering
		if ( 429 === $response_code ) {
			// Rate limited - try again next interval
			update_option( self::OPTION_LAST_HEARTBEAT, time() );
			return false;
		}

		// Log other errors
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging only when WP_DEBUG is on.
			error_log( '[Opti-Behavior Tracker] Tracking failed with code ' . $response_code . ': ' . $response_body );
		}
		return false;
	}

	/**
	 * Send a deactivation notification to the API.
	 *
	 * Called when the plugin is deactivated via register_deactivation_hook.
	 * Notifies the API so the site status is marked as disabled immediately
	 * instead of waiting for the 48h staleness check.
	 *
	 * @return bool True if successful, false otherwise.
	 */
	public function send_deactivation() {
		// Only notify the API if consent was given (i.e., we previously sent heartbeats).
		if ( ! get_option( 'opti_behavior_consent_accepted' ) ) {
			delete_option( self::OPTION_LAST_HEARTBEAT );
			wp_clear_scheduled_hook( 'opti_behavior_daily_heartbeat' );
			return false;
		}

		$api_url = $this->get_api_url();

		$data = array(
			'site_url' => get_site_url(),
		);

		$response = wp_remote_post(
			$api_url . 'track-deactivate',
			array(
				'body'      => wp_json_encode( $data ),
				'headers'   => array(
					'Content-Type' => 'application/json',
				),
				'timeout'   => 10,
				'sslverify' => true,
				'blocking'  => true,
			)
		);

		// Reset heartbeat timer so re-activation triggers an immediate heartbeat
		delete_option( self::OPTION_LAST_HEARTBEAT );

		// Clear the scheduled cron (will be re-scheduled on activation)
		wp_clear_scheduled_hook( 'opti_behavior_daily_heartbeat' );

		if ( is_wp_error( $response ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging only when WP_DEBUG is on.
				error_log( '[Opti-Behavior Tracker] Deactivation notification error: ' . $response->get_error_message() );
			}
			return false;
		}

		$response_code = wp_remote_retrieve_response_code( $response );

		if ( 200 === $response_code ) {
			return true;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging only when WP_DEBUG is on.
			error_log( '[Opti-Behavior Tracker] Deactivation notification failed with code ' . $response_code );
		}
		return false;
	}

	/**
	 * Get the API URL based on environment setting.
	 *
	 * @return string API base URL with trailing slash.
	 */
	private function get_api_url() {
		return 'https://api.optiuser.com/';
	}

	/**
	 * Clear tracking data on uninstall.
	 *
	 * @return void
	 */
	public static function uninstall() {
		delete_option( self::OPTION_LAST_HEARTBEAT );
		delete_option( self::OPTION_TRACKED );
		wp_clear_scheduled_hook( 'opti_behavior_daily_heartbeat' );
	}
}
