<?php
/**
 * Core Class
 *
 * Main core class handling initialization and coordination.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core Class
 *
 * Handles plugin initialization and component coordination.
 *
 * @since 1.0.0
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
class Opti_Behavior_Heatmap_Core {

	const SLUG = 'opti-behavior';
	const PLAN = 'basic';

	const FROM_PC     = 0;
	const FROM_MOBILE = 1;

	const ACCESS_NAMES = array(
		self::FROM_PC     => 'pc',
		self::FROM_MOBILE => 'mobile',
	);

	const VIEW_WIDTH = array(
		self::FROM_PC     => 1250,
		self::FROM_MOBILE => 375,
	);

	const CLICK_PC         = 0x10; // 16
	const CLICK_MOBILE     = 0x11; // 17
	const BREAKAWAY_PC     = 0x20; // 32
	const BREAKAWAY_MOBILE = 0x21; // 33
	const ATTENTION_PC     = 0x30; // 48
	const ATTENTION_MOBILE = 0x31; // 49

	const EVENT_NAMES = array(
		'click_pc'         => self::CLICK_PC,
		'click_mobile'     => self::CLICK_MOBILE,
		'breakaway_pc'     => self::BREAKAWAY_PC,
		'breakaway_mobile' => self::BREAKAWAY_MOBILE,
		'attention_pc'     => self::ATTENTION_PC,
		'attention_mobile' => self::ATTENTION_MOBILE,
	);

	const LIST_PER_PAGE = 25;

	/**
	 * Singleton instance
	 *
	 * @var Opti_Behavior_Heatmap_Core
	 */
	private static $instance = null;

	/**
	 * Options handler
	 *
	 * @var Opti_Behavior_Heatmap_Options
	 */
	protected $options;

	/**
	 * Database handler
	 *
	 * @var Opti_Behavior_Heatmap_Database
	 */
	protected $database;

	/**
	 * Data protection handler
	 *
	 * @var Opti_Behavior_Heatmap_Data_Protection
	 */
	protected $data_protection;

	/**
	 * Debug manager
	 *
	 * @var Opti_Behavior_Heatmap_Debug_Manager
	 */
	protected $debug_manager;

	/**
	 * Session handler
	 *
	 * @var Opti_Behavior_Heatmap_Session
	 */
	protected $session;

	/**
	 * Analytics handler
	 *
	 * @var Opti_Behavior_Heatmap_Analytics
	 */
	protected $analytics;

	/**
	 * Frontend handler
	 *
	 * @var Opti_Behavior_Heatmap_Frontend
	 */
	protected $frontend;

	/**
	 * AJAX handler
	 *
	 * @var Opti_Behavior_Heatmap_Ajax_Handler
	 */
	protected $ajax;

	/**
	 * Bot tracker
	 *
	 * @var Opti_Behavior_Heatmap_Bot_Tracker
	 */
	protected $bot_tracker;

	/**
	 * Dashboard handler
	 *
	 * @var Opti_Behavior_Heatmap_Dashboard
	 */
	protected $dashboard;

	/**
	 * Post meta box handler
	 *
	 * @var Opti_Behavior_Heatmap_Post_Metabox
	 */
	protected $post_metabox;

	/**
	 * File storage handler
	 *
	 * @var Opti_Behavior_Heatmap_File_Storage
	 */
	protected $file_storage;

	/**
	 * Data archiver
	 *
	 * @var Opti_Behavior_Heatmap_Data_Archiver
	 */
	protected $data_archiver;

	/**
	 * Is debug mode
	 *
	 * @var bool
	 */
	public $is_debug = false;

	/**
	 * Accuracy ranges
	 *
	 * @var array
	 */
	protected $ar = array();

	/**
	 * Get singleton instance
	 *
	 * @return Opti_Behavior_Heatmap_Core
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->init_debug();
		$this->init_options();
		$this->init_components();
		$this->init_hooks();
		$this->set_accuracy_ranges();
	}

	/**
	 * Initialize debug mode.
	 *
	 * @since 1.0.0
	 */
	private function init_debug() {
		$this->is_debug = (bool) apply_filters( 'opti_behavior_heatmap_debug', false );
	}

	/**
	 * Initialize options.
	 *
	 * @since 1.0.0
	 */
	private function init_options() {
		$this->options = new Opti_Behavior_Heatmap_Options( null );
	}

	/**
	 * Initialize components.
	 *
	 * @since 1.0.0
	 */
	private function init_components() {
		// Debug manager (must be first for logging)
		$this->debug_manager = new Opti_Behavior_Heatmap_Debug_Manager( $this );
		$this->debug_manager->log( 'Opti-Behavior plugin initializing...', 'info', 'core' );

		// Core components
		$this->debug_manager->log( 'Initializing database component', 'debug', 'core' );
		$this->database  = new Opti_Behavior_Heatmap_Database( $this );

		$this->debug_manager->log( 'Initializing session component', 'debug', 'core' );
		$this->session   = new Opti_Behavior_Heatmap_Session( $this );

		$this->debug_manager->log( 'Initializing analytics component', 'debug', 'core' );
		$this->analytics = new Opti_Behavior_Heatmap_Analytics( $this );

		// Data protection system (must be initialized early)
		$this->debug_manager->log( 'Initializing data protection system', 'debug', 'core' );
		$this->data_protection = new Opti_Behavior_Heatmap_Data_Protection( $this );

		// File storage system (now available in free version too)
		if ( class_exists( 'Opti_Behavior_Heatmap_File_Storage' ) ) {
			$this->debug_manager->log( 'Initializing file storage', 'info', 'core' );
			$this->file_storage = new Opti_Behavior_Heatmap_File_Storage( $this->debug_manager );

			// Data archiver (requires file storage, Pro feature only)
			if ( opti_behavior_pro_active() && class_exists( 'Opti_Behavior_Heatmap_Data_Archiver' ) ) {
				$this->debug_manager->log( 'Pro version detected - initializing data archiver', 'debug', 'core' );
				$this->data_archiver = new Opti_Behavior_Heatmap_Data_Archiver( $this->file_storage );
				$this->data_archiver->init();
			}
		} else {
			$this->debug_manager->log( 'File storage class not found', 'warning', 'core' );
		}

		// Frontend components
		$this->debug_manager->log( 'Initializing frontend component', 'debug', 'core' );
		$this->frontend = new Opti_Behavior_Heatmap_Frontend( $this );

		// AJAX handler (needed for both frontend and admin)
		$this->debug_manager->log( 'Initializing AJAX handler', 'debug', 'core' );
		$this->ajax = new Opti_Behavior_Heatmap_Ajax_Handler( $this );

		// Bot tracker (server-side bot detection)
		$this->debug_manager->log( 'Initializing bot tracker', 'debug', 'core' );
		$this->bot_tracker = new Opti_Behavior_Heatmap_Bot_Tracker( $this );

		// Admin components
		if ( is_admin() ) {
			$this->debug_manager->log( 'Admin context detected - initializing admin components', 'debug', 'core' );
			$this->dashboard = new Opti_Behavior_Heatmap_Dashboard( $this );
			$this->post_metabox = new Opti_Behavior_Heatmap_Post_Metabox( $this );
		}

		$this->debug_manager->log( 'All components initialized successfully', 'info', 'core' );
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'opti_behavior_heatmap_cron_daily', array( $this, 'opti_behavior_heatmap_cron_daily' ) );
		add_filter( 'wp_is_mobile', array( $this, 'wp_is_mobile' ) );
	}

	/**
	 * Set accuracy ranges
	 */
	private function set_accuracy_ranges() {
		$this->ar = $this->get_ar();
	}

	/**
	 * Get accuracy ranges
	 *
	 * @return array
	 */
	public function get_ar() {
		return array(
			// PC accuracy ranges (index 0)
			array(
				1 => array( 600, 2560 ),  // Standard accuracy: very wide range
				2 => array( 700, 1920 ),  // High accuracy: common desktop range
			),
			// Mobile accuracy ranges (index 1)
			array(
				1 => array( 280, 768 ),   // Standard accuracy: all mobile devices
				2 => array( 320, 600 ),   // High accuracy: common mobile range
			),
		);
	}

	/**
	 * Admin init callback
	 */
	public function admin_init() {
		// Handle activation
		if ( is_admin() && in_array( get_option( 'Activated_Plugin' ), array( 'opti-behavior', 'opti_behavior_heatmap' ) ) ) {
			delete_option( 'Activated_Plugin' );
			$this->database->activation();
		}

		// Check for version updates
		$activated_ver = $this->options['activated_ver'] ? $this->options['activated_ver'] : '';
		if ( version_compare( $activated_ver, OPTI_BEHAVIOR_HEATMAP_VERSION, '<' ) || self::PLAN !== $this->options['activated_plan'] ) {
			$this->database->setup();
		}

			// Safety check: ensure new analytics tables exist (self-healing on admin)
			global $wpdb;
			$need_setup = false;
			$tables = array(
				"{$wpdb->prefix}optibehavior_referrers",
				"{$wpdb->prefix}optibehavior_outbound_clicks",
			);
			foreach ( $tables as $t ) {
				if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
					$need_setup = true;
					break;
				}
			}
			if ( $need_setup ) {
				$this->database->setup();
			}


		// Register scripts and styles
		$this->register_assets();
	}

	/**
	 * Register assets
	 */
	private function register_assets() {
		// Register debug script (must be first)
		wp_register_script(
			'opti-behavior-debug',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/opti-behavior-debug.js',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION,
			false
		);

		// Localize debug configuration
		wp_localize_script(
			'opti-behavior-debug',
			'optiBehaviorDebugConfig',
			$this->debug_manager->get_js_debug_config()
		);

		wp_register_script(
			'opti-behavior',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/opti-behavior-heatmap-simple.js',
			array( 'jquery', 'opti-behavior-debug' ),
			OPTI_BEHAVIOR_HEATMAP_VERSION,
			false
		);
		wp_register_style(
			'opti-behavior',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'css/style.css',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION
		);
	}

	/**
	 * Daily cron callback
	 */
	public function opti_behavior_heatmap_cron_daily() {
		$this->database->delete_old_data( $this->options['period'] );
		$this->database->cleanup_pages();
	}

	/**
	 * Filter wp_is_mobile
	 *
	 * @param bool $is_mobile Whether the request is from a mobile device.
	 * @return bool
	 */
	public function wp_is_mobile( $is_mobile ) {
		// Nonce verification not required - this filter only reads GET parameters for display purposes
		// The actual heatmap view is protected by capability checks in can_view()
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter for display mode
		$optibehavior = filter_input( INPUT_GET, 'opti-behavior', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter for display mode
		$mobile_view = isset( $_GET['mobile_view'] ) && sanitize_text_field( wp_unslash( $_GET['mobile_view'] ) ) == '1';
		return $is_mobile;
	}

	/**
	 * Option validation callback
	 *
	 * @param array $new_options New options.
	 * @param array $old_options Old options.
	 * @return array
	 */
	public function option_checker( $new_options, $old_options = null ) {
		// Simple validation - just return the options as-is for now
		// More complex validation can be added later
		return $new_options;
	}

	/**
	 * Get options
	 *
	 * @return Opti_Behavior_Heatmap_Options
	 */
	public function get_options() {
		return $this->options;
	}

	/**
	 * Get database handler
	 *
	 * @return Opti_Behavior_Heatmap_Database
	 */
	public function get_database() {
		return $this->database;
	}

	/**
	 * Get session handler
	 *
	 * @return Opti_Behavior_Heatmap_Session
	 */
	public function get_session() {
		return $this->session;
	}

	/**
	 * Get analytics handler
	 *
	 * @return Opti_Behavior_Heatmap_Analytics
	 */
	public function get_analytics() {
		return $this->analytics;
	}

	/**
	 * Get frontend handler
	 *
	 * @return Opti_Behavior_Heatmap_Frontend
	 */
	public function get_frontend() {
		return $this->frontend;
	}

	/**
	 * Get AJAX handler
	 *
	 * @return Opti_Behavior_Heatmap_Ajax_Handler
	 */
	public function get_ajax() {
		return $this->ajax;
	}

	/**
	 * Get dashboard handler
	 *
	 * @return Opti_Behavior_Heatmap_Dashboard
	 */
	public function get_dashboard() {
		return $this->dashboard;
	}

	/**
	 * Get data protection handler
	 *
	 * @return Opti_Behavior_Heatmap_Data_Protection
	 */
	public function get_data_protection() {
		return $this->data_protection;
	}

	/**
	 * Get debug manager
	 *
	 * @return Opti_Behavior_Heatmap_Debug_Manager
	 */
	public function get_debug_manager() {
		return $this->debug_manager;
	}

	/**
	 * Get file storage handler
	 *
	 * @return Opti_Behavior_Heatmap_File_Storage
	 */
	public function get_file_storage() {
		return $this->file_storage;
	}

	/**
	 * Get data archiver
	 *
	 * @return Opti_Behavior_Heatmap_Data_Archiver
	 */
	public function get_data_archiver() {
		return $this->data_archiver;
	}

	/**
	 * Check if user can view heatmaps
	 *
	 * @return bool
	 */
	public function can_view() {
		// Protect heatmap view: only administrators can view overlay via URL parameter
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET parameter check for heatmap overlay (permission check follows)
		if ( isset( $_GET['opti-behavior'] ) ) {
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			return current_user_can( 'manage_options' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Fallback: restrict general heatmap viewing to administrators as well
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check if user can modify settings
	 *
	 * @return bool
	 */
	public function can_settings() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check if user can report data
	 *
	 * @return bool
	 */
	public function can_report() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Static activation hook
	 */
	public static function activation() {
		$instance = self::get_instance();
		$instance->database->activation();
	}

	/**
	 * Static deactivation hook
	 */
	public static function deactivation() {
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_cron_daily' );
	}
}
