<?php
/**
 * Plugin Name: Opti-Behavior
 * Plugin URI:  https://optiuser.com/
 * Description: Transform your WordPress site with powerful analytics! Track user behavior with beautiful heatmaps and real-time insights. Boost conversions and optimize user experience with data-driven decisions.
 * Version:     1.0.8
 * Author:      OptiUser
 * Author URI:  https://optiuser.com/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: opti-behavior
 * Domain Path: /languages
 *
 * @package opti-behavior
 * @copyright 2025 OptiUser
 * @version 1.0.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check PHP version compatibility.
if ( version_compare( PHP_VERSION, '7.6', '<' ) ) {
	add_action( 'admin_notices', 'opti_behavior_php_version_notice' );
	/**
	 * Display admin notice for incompatible PHP version.
	 *
	 * Shows an error message when the server is running an incompatible PHP version
	 * and automatically deactivates the plugin.
	 *
	 * @since 1.0.4
	 */
	function opti_behavior_php_version_notice() {
		?>
		<div class="notice notice-error">
			<p>
				<?php
				printf(
					/* translators: 1: Required PHP version, 2: Current PHP version */
					esc_html__( 'Opti-Behavior requires PHP version %1$s or higher. You are running PHP version %2$s. Please upgrade PHP to activate this plugin.', 'opti-behavior' ),
					'7.4',
					esc_html( PHP_VERSION )
				);
				?>
			</p>
		</div>
		<?php
		// Deactivate the plugin.
		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
		}
	}
	return;
}

if ( ! function_exists( 'opti_behavior_heatmap_conflict' ) ) {
	/**
	 * Display error message when plugin conflict is detected.
	 *
	 * Terminates execution and displays a user-friendly error message
	 * when another version of the plugin is already active.
	 *
	 * @since 1.0.0
	 */
	function opti_behavior_heatmap_conflict() {
		die( esc_html__( 'Fail to activate. Another version of opti-behavior Heatmap is already active.', 'opti-behavior' ) );
	}
}

// Check for plugin conflicts.
if ( defined( 'OPTI_BEHAVIOR_HEATMAP' ) ) {
	if ( is_admin() ) {
		register_activation_hook( __FILE__, 'opti_behavior_heatmap_conflict' );
	}
	return;
} else {
	define( 'OPTI_BEHAVIOR_HEATMAP', __FILE__ );
}

// Define plugin constants.
define( 'OPTI_BEHAVIOR_HEATMAP_VERSION', '1.0.8' );
define( 'OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPTI_BEHAVIOR_HEATMAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR', OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'includes/' );
define( 'OPTI_BEHAVIOR_HEATMAP_ADMIN_DIR', OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'admin/' );
define( 'OPTI_BEHAVIOR_HEATMAP_PUBLIC_DIR', OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'public/' );
define( 'OPTI_BEHAVIOR_HEATMAP_ASSETS_URL', OPTI_BEHAVIOR_HEATMAP_PLUGIN_URL . 'assets/' );

/**
 * API Environment Configuration
 * Set the environment for API connections:
 * - 'local'  => Uses http://localhost/API/ for local development
 * - 'live'   => Uses https://api.optiuser.com/ for production (default)
 *
 * Change this value to switch between local and live API servers.
 */
if ( ! defined( 'OPTI_BEHAVIOR_ENVIRONMENT' ) ) {
	define( 'OPTI_BEHAVIOR_ENVIRONMENT', 'live' ); // Options: 'local' or 'live'
}

if ( ! function_exists( 'opti_behavior_heatmap_uninstall' ) ) {
	/**
	 * Handle plugin uninstallation.
	 *
	 * Respects user preference for data deletion on uninstall.
	 * Only deletes data if user explicitly opted in via settings.
	 * Prevents data deletion if multiple instances of the plugin are installed.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	function opti_behavior_heatmap_uninstall() {
		$delete_on_uninstall = get_option( 'opti_behavior_delete_on_uninstall', false );

		if ( ! $delete_on_uninstall ) {
			return;
		}

		// Prevent data deletion if multiple plugin instances exist.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed = 0;
		foreach ( array_keys( get_plugins() ) as $plugin ) {
			if ( 'Opti-Behavior.php' !== basename( $plugin ) ) {
				continue;
			}
			++$installed;
			if ( 1 < $installed ) {
				return;
			}
		}

		global $wpdb;

		// Delete all plugin options.
		delete_option( 'opti_behavior_heatmap_option' );
		delete_option( 'opti_behavior_delete_on_uninstall' );
		delete_option( 'opti_behavior_heatmap_debug_settings' );
		delete_option( 'opti_behavior_heatmap_data_protection' );
		delete_option( 'opti_behavior_heatmap_last_integrity_check' );

		// Clear scheduled cron jobs.
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_cron_daily' );

		// Drop all database tables.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_pages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_visitors" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_pageviews" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_recordings" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_referrers" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_outbound_clicks" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

// Initialize autoloader.
require_once __DIR__ . '/includes/class-autoloader.php';
Opti_Behavior_Heatmap_Autoloader::init( __DIR__ );

// Register plugin hooks.
register_activation_hook( __FILE__, 'Opti_Behavior_Heatmap_Core::activation' );
register_deactivation_hook( __FILE__, 'Opti_Behavior_Heatmap_Core::deactivation' );
register_uninstall_hook( __FILE__, 'opti_behavior_heatmap_uninstall' );

/**
 * Override text domain loading to use custom locale for Opti-Behavior pages.
 *
 * @since 1.0.0
 */
add_filter(
	'override_load_textdomain',
	function( $override, $domain, $mofile ) {
		// Only apply to opti-behavior and opti-behavior-pro text domains
		if ( $domain !== 'opti-behavior' && $domain !== 'opti-behavior-pro' ) {
			return $override;
		}

		// Only apply on admin pages
		if ( ! is_admin() ) {
			return $override;
		}

		// Check if we're on an Opti-Behavior admin page
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET parameter used for page identification (read-only operation)
		$current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$opti_behavior_pages = array(
			'opti-behavior-analytics',
			'opti-behavior-heatmaps',
			'opti-behavior-heatmap-detail',
			'opti-behavior-settings',
			'opti-behavior-ai-insights',
		);

		// Add recordings page if PRO version is active
		if ( opti_behavior_pro_active() ) {
			$opti_behavior_pages[] = 'opti-behavior-recordings';
		}

		// Check if we're doing an AJAX request for Opti-Behavior
		$is_opti_behavior_ajax = false;
		if ( wp_doing_ajax() ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- POST parameter used for action identification only (read-only operation, nonce verified in actual AJAX handlers)
			$ajax_action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( strpos( $ajax_action, 'opti_behavior' ) === 0 || strpos( $ajax_action, 'optibehavior' ) === 0 ) {
				$is_opti_behavior_ajax = true;
			}
		}

		if ( ! in_array( $current_page, $opti_behavior_pages, true ) && ! $is_opti_behavior_ajax ) {
			return $override; // Return original for non-plugin pages
		}

		// Get the saved language preference
		$selected_language = get_option( 'opti_behavior_admin_language', 'en_US' );

		// Whitelist of allowed languages
		$allowed_languages = array( 'en_US', 'fr_FR' );

		// Validate against whitelist
		if ( ! in_array( $selected_language, $allowed_languages, true ) ) {
			$selected_language = 'en_US'; // Default to English if invalid
		}

		// If English is selected, prevent loading any translation file
		if ( $selected_language === 'en_US' ) {
			// Get debug manager if available
			if ( class_exists( 'Opti_Behavior_Heatmap_Core' ) ) {
				$core = Opti_Behavior_Heatmap_Core::get_instance();
				$debug_manager = $core->get_debug_manager();
				$debug_manager->log( 'English selected - preventing translation file load', 'debug', 'i18n' );
			}
			return true; // Tell WordPress we handled it (by not loading any translations)
		}

		// If a non-English language is selected, load the custom .mo file
		// Determine the plugin directory based on the domain
		if ( $domain === 'opti-behavior-pro' ) {
			$plugin_dir = dirname( __FILE__ ) . '/../opti-behavior-pro';
		} else {
			$plugin_dir = dirname( __FILE__ );
		}

		$custom_mofile = $plugin_dir . '/languages/' . $domain . '-' . $selected_language . '.mo';

		// Get debug manager if available
		if ( class_exists( 'Opti_Behavior_Heatmap_Core' ) ) {
			$core = Opti_Behavior_Heatmap_Core::get_instance();
			$debug_manager = $core->get_debug_manager();
			$debug_manager->log( 'Override load textdomain. Domain: ' . $domain . ', Original: ' . $mofile . ', Custom: ' . $custom_mofile . ' (exists: ' . ( file_exists( $custom_mofile ) ? 'yes' : 'no' ) . ')', 'debug', 'i18n' );
		}

		if ( file_exists( $custom_mofile ) ) {
			// Use WordPress's MO class to load the custom .mo file
			global $l10n;

			// Create a new MO object and load the custom .mo file
			$mo = new MO();
			if ( $mo->import_from_file( $custom_mofile ) ) {
				$l10n[ $domain ] = $mo;

				// Log success
				if ( class_exists( 'Opti_Behavior_Heatmap_Core' ) ) {
					$core = Opti_Behavior_Heatmap_Core::get_instance();
					$debug_manager = $core->get_debug_manager();
					$debug_manager->log( 'Successfully loaded custom .mo file for domain "' . $domain . '" with ' . count( $mo->entries ) . ' translations', 'info', 'i18n' );
				}

				return true; // Tell WordPress we handled the loading
			} else {
				// Log failure
				if ( class_exists( 'Opti_Behavior_Heatmap_Core' ) ) {
					$core = Opti_Behavior_Heatmap_Core::get_instance();
					$debug_manager = $core->get_debug_manager();
					$debug_manager->log( 'Failed to import .mo file for domain "' . $domain . '": ' . $custom_mofile, 'error', 'i18n' );
				}
			}
		}

		return $override; // Let WordPress handle the default loading
	},
	10,
	3
);

/**
 * Load plugin text domain for translations.
 *
 * @since 2.3.5
 */
/**
 * Note: load_plugin_textdomain() is no longer needed for plugins hosted on WordPress.org.
 * Since WordPress 4.6, translations are automatically loaded from translate.wordpress.org.
 * This hook is kept for backwards compatibility with older WordPress versions.
 */
add_action(
	'plugins_loaded',
	function() {
		// Translations are automatically loaded by WordPress for plugins on WordPress.org
		// load_plugin_textdomain() call removed per WordPress coding standards
	}
);

/**
 * Initialize plugin core and performance optimizer.
 *
 * @since 1.0.0
 */
add_action(
	'init',
	function() {
		$core = Opti_Behavior_Heatmap_Core::get_instance();

		// Initialize performance optimizer
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-performance-optimizer.php';

		// Initialize license manager
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-license-manager.php';

		// Initialize file storage
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-heatmap-file-storage.php';

		// Session recording is now a PRO feature
		// It will be initialized by opti-behavior-pro plugin if active
	}
);

/**
 * Check if Pro version is active.
 *
 * @since 1.0.0
 * @return bool True if Pro version is active, false otherwise.
 */
function opti_behavior_is_pro() {
	return apply_filters( 'opti_behavior_is_pro', false );
}

/**
 * Check if Pro plugin is active.
 *
 * @since 1.0.0
 * @return bool True if Pro plugin is active, false otherwise.
 */
function opti_behavior_pro_active() {
	return defined( 'OPTI_BEHAVIOR_PRO_VERSION' ) || apply_filters( 'opti_behavior_pro_active', false );
}

/**
 * Get session limit.
 *
 * Returns the maximum number of sessions allowed.
 *
 * @since 1.0.0
 * @return int Maximum number of sessions allowed.
 */
function opti_behavior_get_session_limit() {
	$limit = opti_behavior_pro_active() ? PHP_INT_MAX : 1000;
	return apply_filters( 'opti_behavior_session_limit', $limit );
}

/**
 * Get pages limit.
 *
 * Returns the maximum number of pages that can be tracked.
 *
 * @since 1.0.0
 * @return int Maximum number of pages allowed.
 */
function opti_behavior_get_pages_limit() {
	$limit = opti_behavior_pro_active() ? PHP_INT_MAX : 5;
	return apply_filters( 'opti_behavior_pages_limit', $limit );
}

/**
 * Get data retention days.
 *
 * Returns the number of days to retain analytics data.
 *
 * @since 1.0.0
 * @return int Number of days to retain data.
 */
function opti_behavior_get_retention_days() {
	$days = opti_behavior_pro_active() ? 730 : 7;
	return apply_filters( 'opti_behavior_retention_days', $days );
}

/**
 * Get recordings limit.
 *
 * Returns the maximum number of session recordings allowed.
 *
 * @since 1.0.0
 * @return int Maximum number of recordings allowed.
 */
function opti_behavior_get_recordings_limit() {
	$limit = opti_behavior_pro_active() ? PHP_INT_MAX : 10;
	return apply_filters( 'opti_behavior_recordings_limit', $limit );
}

/**
 * Get allowed heatmap types.
 *
 * Returns the array of heatmap types available.
 * Free version: click only, Pro version: click, attention, breakaway, scroll.
 *
 * @since 1.0.0
 * @return array Array of allowed heatmap types.
 */
function opti_behavior_get_heatmap_types() {
	$types = opti_behavior_pro_active() ? array( 'click', 'attention', 'breakaway', 'scroll' ) : array( 'click' );
	return apply_filters( 'opti_behavior_heatmap_types', $types );
}
