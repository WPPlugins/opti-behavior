<?php
/**
 * Autoloader Class
 *
 * Handles automatic loading of plugin classes.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autoloader Class
 *
 * Provides PSR-4 style autoloading for plugin classes.
 *
 * @since 1.0.0
 */
class Opti_Behavior_Heatmap_Autoloader {

	/**
	 * Plugin directory path.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private static $plugin_dir;

	/**
	 * Class map for faster loading.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $class_map = array(
		'Opti_Behavior_Heatmap_Core'            => 'includes/class-opti-behavior-heatmap-core.php',
		'Opti_Behavior_Heatmap_Options'         => 'includes/class-opti-behavior-heatmap-options.php',
		'Opti_Behavior_Heatmap_Database'        => 'includes/class-opti-behavior-heatmap-database.php',
		'Opti_Behavior_Heatmap_Session'         => 'includes/class-opti-behavior-heatmap-session.php',
		'Opti_Behavior_Heatmap_Analytics'       => 'includes/class-opti-behavior-heatmap-analytics.php',
		'Opti_Behavior_Heatmap_Data_Protection' => 'includes/class-opti-behavior-heatmap-data-protection.php',
		'Opti_Behavior_Heatmap_Debug_Manager'   => 'includes/class-opti-behavior-heatmap-debug-manager.php',
		'Opti_Behavior_Heatmap_Dashboard'       => 'admin/class-opti-behavior-heatmap-dashboard.php',
		'Opti_Behavior_Heatmap_List'            => 'admin/class-opti-behavior-heatmap-list.php',
		'Opti_Behavior_Heatmap_Ajax_Handler'    => 'admin/class-opti-behavior-heatmap-ajax-handler.php',
		'Opti_Behavior_Heatmap_Admin_Settings'  => 'admin/class-opti-behavior-heatmap-admin-settings.php',
		'Opti_Behavior_Heatmap_Post_Metabox'    => 'admin/class-opti-behavior-heatmap-post-metabox.php',
		'Opti_Behavior_Heatmap_Frontend'        => 'public/class-opti-behavior-heatmap-frontend.php',
		// Report scheduling classes
		'Opti_Behavior_Report_Scheduler'        => 'includes/class-opti-behavior-report-scheduler.php',
		'Opti_Behavior_Report_Generator'        => 'includes/class-opti-behavior-report-generator.php',
		'Opti_Behavior_Report_Mailer'           => 'includes/class-opti-behavior-report-mailer.php',
	);

	/**
	 * Initialize the autoloader.
	 *
	 * @since 1.0.0
	 * @param string $plugin_dir Plugin directory path.
	 */
	public static function init( $plugin_dir ) {
		self::$plugin_dir = $plugin_dir;
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload classes.
	 *
	 * Attempts to load classes using the class map first,
	 * then falls back to convention-based loading.
	 *
	 * @since 1.0.0
	 * @param string $class_name Class name to load.
	 */
	public static function autoload( $class_name ) {
		// Handle both Opti_Behavior_Heatmap_* and Opti_Behavior_Report_* classes
		if ( strpos( $class_name, 'Opti_Behavior_Heatmap_' ) !== 0 && strpos( $class_name, 'Opti_Behavior_Report_' ) !== 0 ) {
			return;
		}

		// These classes exist in BOTH Free and Pro plugins with the same class name.
		// They must NOT be autoloaded — they are loaded explicitly by the Free Core
		// constructor (when Pro is inactive) or by the Pro Core (when Pro is active).
		// Without this exclusion, Pro's class_exists() checks trigger this autoloader,
		// which loads the Free version, preventing Pro from loading its own version.
		$shared_classes = array(
			'Opti_Behavior_Heatmap_Ajax',
			'Opti_Behavior_Heatmap_Detail_Page',
			'Opti_Behavior_Heatmap_Parser',
			'Opti_Behavior_Heatmap_Cache',
		);
		if ( in_array( $class_name, $shared_classes, true ) ) {
			return;
		}

		if ( isset( self::$class_map[ $class_name ] ) ) {
			$file_path = self::$plugin_dir . '/' . self::$class_map[ $class_name ];
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
				return;
			}
		}

		$file_name = 'class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';

		$directories = array(
			'includes',
			'admin',
			'public',
		);

		foreach ( $directories as $dir ) {
			$file_path = self::$plugin_dir . '/' . $dir . '/' . $file_name;
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
				return;
			}
		}
	}

	/**
	 * Get plugin directory.
	 *
	 * @since 1.0.0
	 * @return string Plugin directory path.
	 */
	public static function get_plugin_dir() {
		return self::$plugin_dir;
	}
}
