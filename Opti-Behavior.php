<?php
/**
 * Plugin Name: Opti-Behavior – Self-Hosted Heatmaps, Session Recording & Analytics (Hotjar Alternative)
 * Plugin URI:  https://optiuser.com/
 * Description: Self-hosted heatmaps, click tracking, session recordings & visitor analytics for WordPress. GDPR-ready, no session limits, zero data sharing. The privacy-first Hotjar & Google Analytics alternative.
 * Version:     1.2.3
 * Author:      OptiUser
 * Author URI:  https://optiuser.com/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: opti-behavior
 * Domain Path: /languages
 *
 * @package opti-behavior
 * @copyright 2025 OptiUser
 * @version 1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check PHP version compatibility.
if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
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
define( 'OPTI_BEHAVIOR_HEATMAP_VERSION', '1.2.3' );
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
		delete_option( 'opti_behavior_db_version' );
		delete_option( 'opti_behavior_db_optimization_status' );
		delete_option( 'opti_behavior_file_storage_settings' );
		delete_option( 'opti_behavior_heatmap_migration_status' );
		delete_option( 'opti_behavior_heatmap_migration_complete' );
		delete_option( 'opti_behavior_master_secret' );
		delete_option( 'opti_behavior_auto_cleanup_settings' );
		delete_option( 'opti_behavior_cleanup_logs' );
		delete_option( 'opti_behavior_admin_language' );
		delete_option( 'opti_behavior_traffic_settings' );
		delete_option( 'opti_behavior_intent_rules' );
		delete_option( 'opti_behavior_form_analytics_settings' );
		// Free tracker options
		delete_option( 'opti_behavior_tracker_last_heartbeat' );
		delete_option( 'opti_behavior_tracked' );

		// Clear all scheduled cron jobs.
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_cron_daily' );
		wp_clear_scheduled_hook( 'opti_behavior_aggregate_daily_stats' );
		wp_clear_scheduled_hook( 'opti_behavior_send_scheduled_reports' );
		wp_clear_scheduled_hook( 'opti_behavior_scheduled_smart_cleanup' );
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_migration_batch' );
		wp_clear_scheduled_hook( 'opti_behavior_daily_heartbeat' );

		// Drop all database tables.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_events" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_pages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_sessions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_visitors" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_pageviews" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_recordings" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_session_pages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_referrers" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_outbound_clicks" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_bot_visits" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_report_schedules" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_report_logs" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_heatmap_pages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_daily_stats" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_errors" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_error_types" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_friction" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_performance" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_broken_links" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_journey_groups" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opti_behavior_funnels" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opti_behavior_funnel_tracking" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_form_interactions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}optibehavior_form_submissions" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Delete file storage directory (heatmaps, session recordings, events, etc.)
		$upload_dir = wp_upload_dir();
		$opti_behavior_data_dir = trailingslashit( $upload_dir['basedir'] ) . 'opti-behavior-data/';
		if ( file_exists( $opti_behavior_data_dir ) ) {
			opti_behavior_delete_directory( $opti_behavior_data_dir );
		}

		// Delete legacy recordings directory.
		$legacy_dir = WP_CONTENT_DIR . '/opti-behavior-recordings';
		if ( file_exists( $legacy_dir ) ) {
			opti_behavior_delete_directory( $legacy_dir );
		}

		// Clean up transients.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%_transient_opti_behavior_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%_transient_timeout_opti_behavior_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Recursively delete a directory and all its contents.
	 *
	 * @param string $dir Directory path to delete.
	 * @return bool True on success, false on failure.
	 */
	function opti_behavior_delete_directory( $dir ) {
		if ( ! file_exists( $dir ) ) {
			return true;
		}

		if ( ! is_dir( $dir ) ) {
			wp_delete_file( $dir );
			return ! file_exists( $dir );
		}

		foreach ( scandir( $dir ) as $item ) {
			if ( $item === '.' || $item === '..' ) {
				continue;
			}

			if ( ! opti_behavior_delete_directory( $dir . DIRECTORY_SEPARATOR . $item ) ) {
				return false;
			}
		}

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem->rmdir( $dir );
	}
}

// Initialize autoloader.
require_once __DIR__ . '/includes/class-autoloader.php';
Opti_Behavior_Heatmap_Autoloader::init( __DIR__ );

// Load tooltip helper functions.
require_once __DIR__ . '/includes/tooltip-helper.php';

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
			'opti-behavior-funnels',
		);

		// Add PRO pages if PRO version is active
		if ( opti_behavior_pro_active() ) {
			$opti_behavior_pages[] = 'opti-behavior-recordings';
			$opti_behavior_pages[] = 'opti-behavior-errors';
			$opti_behavior_pages[] = 'opti-behavior-user-journey';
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
		$allowed_languages = array( 'en_US', 'fr_FR', 'de_DE', 'es_ES', 'pt_BR', 'it_IT' );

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
 * Force reload translations BEFORE admin menus are registered.
 * This must run on admin_menu with priority 1 (before menus at priority 10+).
 *
 * @since 2.3.6
 */
add_action(
	'admin_menu',
	function() {
		// Get the saved language preference
		$selected_language = get_option( 'opti_behavior_admin_language', 'en_US' );

		// If English, no need to reload
		if ( $selected_language === 'en_US' ) {
			return;
		}

		// Whitelist of allowed languages
		$allowed_languages = array( 'en_US', 'fr_FR', 'de_DE', 'es_ES', 'pt_BR', 'it_IT' );
		if ( ! in_array( $selected_language, $allowed_languages, true ) ) {
			return;
		}

		// Force reload translations for both domains
		global $l10n;

		// Reload opti-behavior translations
		$free_mofile = dirname( __FILE__ ) . '/languages/opti-behavior-' . $selected_language . '.mo';
		if ( file_exists( $free_mofile ) ) {
			$mo = new MO();
			if ( $mo->import_from_file( $free_mofile ) ) {
				$l10n['opti-behavior'] = $mo;
			}
		}

		// Reload opti-behavior-pro translations if PRO is active
		if ( opti_behavior_pro_active() ) {
			$pro_mofile = dirname( __FILE__ ) . '/../opti-behavior-pro/languages/opti-behavior-pro-' . $selected_language . '.mo';
			if ( file_exists( $pro_mofile ) ) {
				$mo = new MO();
				if ( $mo->import_from_file( $pro_mofile ) ) {
					$l10n['opti-behavior-pro'] = $mo;
				}
			}
		}
	},
	1 // Run BEFORE menus are registered (priority 10+)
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

		// License manager is now in Pro plugin (opti-behavior-pro)
		// It will be loaded by the Pro plugin if active

		// Manifest manager is now in Pro plugin (opti-behavior-pro)
		// It will be loaded by the Pro plugin if active
		// Free plugin has unlimited features - no need for limit checking

		// Initialize file storage
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-heatmap-file-storage.php';

		// Initialize plugin tracker (works for both Free-only and Free+Pro setups)
		// Sends installation data with 24h heartbeat, auto-detects plugin type
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-free-tracker.php';
		Opti_Behavior_Free_Tracker::init();

		// Initialize broadcast banner manager (API-driven in-plugin messages)
		require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'class-opti-behavior-broadcast.php';
		Opti_Behavior_Broadcast::init();

		// Session recording is now a PRO feature
		// It will be initialized by opti-behavior-pro plugin if active
	}
);

/**
 * Check if Pro plugin files are present.
 * This checks if the Pro plugin code exists, but features are gated by the signed manifest.
 *
 * @since 1.0.0
 * @return bool True if Pro plugin is active, false otherwise.
 */
if ( ! function_exists( 'opti_behavior_pro_active' ) ) {
	function opti_behavior_pro_active() {
		return defined( 'OPTI_BEHAVIOR_PRO_VERSION' );
	}
}

/**
 * Add custom cron intervals for scheduled reports.
 *
 * @since 1.1.0
 * @param array $schedules Existing schedules.
 * @return array Modified schedules.
 */
add_filter(
	'cron_schedules',
	function( $schedules ) {
		if ( ! isset( $schedules['every_fifteen_minutes'] ) ) {
			$schedules['every_fifteen_minutes'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 15 Minutes', 'opti-behavior' ),
			);
		}
		return $schedules;
	}
);
