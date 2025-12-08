<?php
/**
 * Dashboard Class
 *
 * Modern React-based dashboard for advanced analytics and session recording.
 *
 * @package opti-behavior
 * @copyright 2025 OptiUser
 * @version 1.0.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Load view helper functions.
require_once OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'views/dashboard-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'views/sessions-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_PLUGIN_DIR . 'views/heatmaps-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-sessions-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-heatmaps-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-dashboard-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-ajax-handlers.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-data-helpers.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-assets.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-exports.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-maintenance.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-settings-views.php';
require_once OPTI_BEHAVIOR_HEATMAP_INCLUDES_DIR . 'trait-opti-behavior-ai-insights-views.php';

/**
 * Dashboard Class
 *
 * Provides modern dashboard functionality with analytics and session recording.
 *
 * @since 1.0.0
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
class Opti_Behavior_Heatmap_Dashboard {
	use Opti_Behavior_Sessions_Views_Trait;
	use Opti_Behavior_Dashboard_Views_Trait;
	use Opti_Behavior_Heatmaps_Views_Trait;
	use Opti_Behavior_Ajax_Handlers_Trait;
	use Opti_Behavior_Data_Helpers_Trait;
	use Opti_Behavior_Assets_Trait;
	use Opti_Behavior_Settings_Views_Trait;
	use Opti_Behavior_Exports_Trait;
	use Opti_Behavior_Maintenance_Trait;
	use Opti_Behavior_AI_Insights_Views_Trait;



	/**
	 * opti-behavior Heatmap instance
	 *
	 * @var Opti_Behavior_Heatmap_Core
	 */
	private $heatmap;

	/**
	 * Constructor
	 *
	 * @param Opti_Behavior_Heatmap_Core $heatmap opti-behavior Heatmap instance.
	 */
	public function __construct( $heatmap ) {
		$this->heatmap = $heatmap;
		$this->init_hooks();
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		add_action( 'admin_menu', array( $this, 'add_dashboard_menu' ), 10 );
		add_action( 'admin_menu', array( $this, 'add_settings_menu' ), 15 );
		add_action( 'admin_menu', array( $this, 'add_ai_insights_menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_dashboard_assets' ) );
		add_filter( 'script_loader_tag', array( $this, 'filter_script_loader_tag' ), 10, 3 );
		add_action( 'wp_ajax_optibehavior_dashboard_data', array( $this, 'ajax_dashboard_data' ) );
		add_action( 'wp_ajax_optibehavior_session_data', array( $this, 'ajax_session_data' ) );
		add_action( 'wp_ajax_optibehavior_analytics_data', array( $this, 'ajax_analytics_data' ) );
		add_action( 'wp_ajax_optibehavior_top_users', array( $this, 'ajax_top_users' ) );
		add_action( 'wp_ajax_optibehavior_visitor_heatmap', array( $this, 'ajax_visitor_heatmap' ) );
		// Suppress third-party admin notices on opti-behavior Analytics admin pages only
		add_action( 'admin_head', array( $this, 'suppress_admin_notices' ), 1 );
		// Add custom menu icon CSS
		add_action( 'admin_head', array( $this, 'add_menu_icon_css' ) );
		// AJAX endpoint for Heatmaps table (sorting/pagination)
		add_action( 'wp_ajax_optibehavior_heatmaps_sessions', array( $this, 'ajax_heatmaps_sessions' ) );
		add_action( 'wp_ajax_optibehavior_heatmaps_table', array( $this, 'ajax_heatmaps_table' ) );
		// Debug log AJAX handlers
		add_action( 'wp_ajax_opti_behavior_get_debug_log', array( $this, 'ajax_get_debug_log' ) );
		add_action( 'admin_init', array( $this, 'handle_debug_log_download' ) );
		// Cleanup AJAX handlers
		add_action( 'wp_ajax_opti_behavior_cleanup_by_date', array( $this, 'ajax_cleanup_by_date' ) );
		add_action( 'wp_ajax_opti_behavior_cleanup_by_duration', array( $this, 'ajax_cleanup_by_duration' ) );
		add_action( 'wp_ajax_opti_behavior_cleanup_orphaned', array( $this, 'ajax_cleanup_orphaned' ) );
		// Maintenance AJAX handlers
		add_action( 'wp_ajax_opti_behavior_fix_android_os', array( $this, 'ajax_fix_android_os' ) );
		// Export handlers (admin-post)
		add_action( 'admin_post_opti_behavior_export', array( $this, 'handle_export' ) );
		// Throttled DB index enforcement for performance on admin pages
		add_action( 'admin_init', array( $this, 'maybe_ensure_db_indexes' ) );
		// Throttled referrers backfill (parse utm_source from entry_page) — only on our analytics screens
		add_action( 'load-toplevel_page_opti-behavior-analytics', array( $this, 'maybe_backfill_referrers' ) );
	}

		public function handle_export(){
			// Admin-post handler to stream CSV or SQL download
			if ( ! function_exists('current_user_can') || ! current_user_can('manage_options') ) { if (function_exists('status_header')) status_header(403); exit('Permission denied'); }
			if ( ! isset($_REQUEST['_wpnonce']) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'opti_behavior_export') ) { if (function_exists('status_header')) status_header(403); exit('Invalid nonce'); }
			$mode = isset($_REQUEST['mode']) ? sanitize_text_field( wp_unslash( $_REQUEST['mode'] ) ) : 'csv';
			// End all active output buffers to avoid stray output
			while (ob_get_level()) { ob_end_clean(); }
			if ( function_exists('nocache_headers') ) { nocache_headers(); }
			if ($mode === 'sql') { $this->export_analytics_sql(); } else { $this->export_analytics_csv(); }
			exit;
		}



		/**
		 * Suppress third-party admin notices on opti-behavior Analytics pages
		 */
		public function suppress_admin_notices() {
		return $this->suppress_admin_notices_impl();
	}


	/**
	 * Add dashboard menu
	 */
	public function add_dashboard_menu() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Use custom OB.ico icon
		$icon_url = plugins_url( 'assets/images/OB.ico', dirname( __FILE__ ) );

		add_menu_page(
			__( 'Opti-Behavior ', 'opti-behavior' ),
			__( 'Opti-Behavior ', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-analytics',
			array( $this, 'render_dashboard' ),
			$icon_url,
			30
		);

		add_submenu_page(
			'opti-behavior-analytics',
			__( 'Dashboard', 'opti-behavior' ),
			'📊 ' . __( 'Dashboard', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-analytics',
			array( $this, 'render_dashboard' )
		);

		add_submenu_page(
			'opti-behavior-analytics',
			__( 'Heatmaps', 'opti-behavior' ),
			'🔥 ' . __( 'Heatmaps', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-heatmaps',
			array( $this, 'render_heatmaps' )
		);

		// Session Recordings menu - always visible
		// If PRO is not active, shows upgrade page
		// If PRO is active, PRO plugin will override this with actual recordings page
		add_submenu_page(
			'opti-behavior-analytics',
			__( 'Session Recordings', 'opti-behavior' ),
			'🎬 ' . __( 'Recordings', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-recordings',
			array( $this, 'render_recordings_upgrade' )
		);

	}

	/**
	 * Add Settings menu
	 */
	public function add_settings_menu() {
		add_submenu_page(
			'opti-behavior-analytics',
			__( 'Settings', 'opti-behavior' ),
			'⚙️ ' . __( 'Settings', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Add AI Insights menu
	 */
	public function add_ai_insights_menu() {
		add_submenu_page(
			'opti-behavior-analytics',
			__( 'AI Insights', 'opti-behavior' ),
			'💡 ' . __( 'AI Insights', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-ai-insights',
			array( $this, 'render_ai_insights' )
		);
	}

	/**
	 * Enqueue dashboard assets
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_dashboard_assets( $hook_suffix ) {
		return $this->enqueue_dashboard_assets_impl( $hook_suffix );
	}


		/**
		 * Ensure critical scripts are not delayed by Cloudflare Rocket Loader
		 */
		public function filter_script_loader_tag( $tag, $handle, $src ) {
		return $this->filter_script_loader_tag_impl( $tag, $handle, $src );
	}

	/**
	 * Add custom CSS for menu icon sizing
	 * Note: This is now handled in enqueue_dashboard_assets_impl()
	 */
	public function add_menu_icon_css() {
		// Styles are now enqueued properly in trait-opti-behavior-assets.php
	}

	/**
	 * Get localized strings
	 *
	 * @return array
	 */
	private function get_localized_strings() {
		return array(
			'dashboard'        => __( 'Dashboard', 'opti-behavior' ),
			'sessions'         => __( 'Sessions', 'opti-behavior' ),
			'visitors'         => __( 'Visitors', 'opti-behavior' ),
			'pageviews'        => __( 'Page Views', 'opti-behavior' ),
			'bounceRate'       => __( 'Bounce Rate', 'opti-behavior' ),
			'avgSessionTime'   => __( 'Avg. Session Time', 'opti-behavior' ),
			'topPages'         => __( 'Top Pages', 'opti-behavior' ),
			'countries'        => __( 'Countries', 'opti-behavior' ),
			'browsers'         => __( 'Browsers', 'opti-behavior' ),
			'realTimeVisitors' => __( 'Real-time Visitors', 'opti-behavior' ),
			'sessionRecordings' => __( 'Session Recordings', 'opti-behavior' ),
			'duration'         => __( 'Duration', 'opti-behavior' ),
			'pages'            => __( 'Pages', 'opti-behavior' ),
			'country'          => __( 'Country', 'opti-behavior' ),
			'device'           => __( 'Device', 'opti-behavior' ),
			'browser'          => __( 'Browser', 'opti-behavior' ),
			'viewRecording'    => __( 'View Recording', 'opti-behavior' ),
			'today'            => __( 'Today', 'opti-behavior' ),
			'yesterday'        => __( 'Yesterday', 'opti-behavior' ),
			'last7Days'        => __( 'Last 7 Days', 'opti-behavior' ),
			'last30Days'       => __( 'Last 30 Days', 'opti-behavior' ),
			'thisMonth'        => __( 'This Month', 'opti-behavior' ),
			'lastMonth'        => __( 'Last Month', 'opti-behavior' ),
			'loading'          => __( 'Loading...', 'opti-behavior' ),
			'noData'           => __( 'No data available', 'opti-behavior' ),
			'error'            => __( 'Error loading data', 'opti-behavior' ),
			// Dashboard widget strings
			'newVisitors'      => __( 'New Visitors', 'opti-behavior' ),
			'returningVisitors' => __( 'Returning Visitors', 'opti-behavior' ),
			'totalVisitors'    => __( 'Total Visitors', 'opti-behavior' ),
			'loggedInVisitors' => __( 'Logged In Visitors', 'opti-behavior' ),
			'newRegistrations' => __( 'New Registrations', 'opti-behavior' ),
			'homePage'         => __( 'Home Page', 'opti-behavior' ),
			'posts'            => __( 'Posts', 'opti-behavior' ),
			// User intent
			'lowIntent'        => __( 'Low intent', 'opti-behavior' ),
			'mediumIntent'     => __( 'Medium intent', 'opti-behavior' ),
			'highIntent'       => __( 'High intent', 'opti-behavior' ),
			// Device types
			'desktop'          => __( 'Desktop', 'opti-behavior' ),
			'mobile'           => __( 'Mobile', 'opti-behavior' ),
			'tablet'           => __( 'Tablet', 'opti-behavior' ),
			'pc'               => __( 'PC', 'opti-behavior' ),
			// Operating systems
			'windows'          => __( 'Windows', 'opti-behavior' ),
			'chrome'           => __( 'Chrome', 'opti-behavior' ),
			// Empty state messages
			'noReferrerData'   => __( 'No referrer data available', 'opti-behavior' ),
			'noCountryData'    => __( 'No country data available', 'opti-behavior' ),
			'noScreenResolutionData' => __( 'No screen resolution data available', 'opti-behavior' ),
			'tryBroadeningDateRange' => __( 'Try broadening the date range or check back later.', 'opti-behavior' ),
		'noPageData'              => __( 'No page data available', 'opti-behavior' ),
		'noVisitorData'           => __( 'No visitor data available', 'opti-behavior' ),
		'noBrowserData'           => __( 'No browser data available', 'opti-behavior' ),
		'noDeviceData'            => __( 'No device data available', 'opti-behavior' ),
		'dataWillAppear'          => __( 'Data will appear as visitors interact with your site.', 'opti-behavior' ),
		'noDataYet'               => __( 'No data yet', 'opti-behavior' ),
		);
	}

	/**
	 * Get dashboard settings
	 *
	 * @return array
	 */
	private function get_dashboard_settings() {
		return array(
			'refreshInterval' => 30000, // 30 seconds
			'dateFormat'      => get_option( 'date_format' ),
			'timeFormat'      => get_option( 'time_format' ),
			'timezone'        => wp_timezone_string(),
			'currency'        => get_option( 'woocommerce_currency', 'USD' ),
		);
	}

	/**
	 * Render main dashboard
	 */
	public function render_dashboard() {
		// Determine initial filter from querystring
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET parameters for filtering dashboard view (read-only operation)
		$period = isset($_GET['period']) ? sanitize_text_field( wp_unslash( $_GET['period'] ) ) : 'last30days';
		$start_q = isset($_GET['start_date']) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : null;
		$end_q   = isset($_GET['end_date']) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// For async loading: only fetch stats and date range on initial load
		// Widgets will load their data via AJAX for better performance with large datasets
		$dashboard_data = $this->get_dashboard_stats_only($period, $start_q, $end_q);

		?>
		<div class="wrap opti-behavior-dashboard-page">
			<?php $this->render_dashboard_header($dashboard_data['date_range'], $period); ?>
			<?php $this->render_dashboard_stats($dashboard_data['stats'], $dashboard_data['changes']); ?>
			<?php $this->render_dashboard_content($dashboard_data); ?>
		</div>
		<?php
		// Add minimal dashboard data to existing opti_behaviorData object
		// Only stats, date_range, and changes are passed initially
		// Widget data will be loaded asynchronously via AJAX (see assets/js/dashboard.js)
		// Note: Dashboard styles and scripts are now in external CSS/JS files
		// enqueued via trait-opti-behavior-assets.php
		wp_add_inline_script( 'chart-js', '
			window.opti_behaviorData = window.opti_behaviorData || {};
			window.opti_behaviorData.dashboard = ' . wp_json_encode($dashboard_data) . ';
		', 'before' );
	}

	/**
	 * Render dashboard header
	 */

	/**
	 * Render dashboard stats
	 */

	/**
	 * Render dashboard content
	 */
	private function render_dashboard_content($dashboard_data) {

			// Delegate rendering to trait (refactor extraction)
			return $this->render_dashboard_content_view($dashboard_data);

		?>
		<div class="dashboard-content">
			<div class="dashboard-grid">
				<!-- Sessions Over Time Chart -->
				<div class="dashboard-widget chart-widget">
					<div class="widget-header">
						<h3 class="widget-title">
							<span class="widget-icon">📈</span>
							Traffic Overview
						</h3>
					</div>
					<div class="widget-content">
						<canvas id="sessions-chart" width="400" height="200"></canvas>
					</div>
				</div>


				<!-- Browsers Widget -->
				<div class="dashboard-widget browsers-widget">
					<div class="widget-header">
						<h3 class="widget-title"><span class="widget-icon">🧭</span> Browsers</h3>
					</div>
					<div class="widget-content compact">
						<canvas id="browsers-chart"></canvas>
					</div>
				</div>
					<!-- Device Types Widget -->
					<div class="dashboard-widget device-widget">
						<div class="widget-header">
							<h3 class="widget-title"><span class="widget-icon">📱</span> Device Types</h3>
						</div>
						<div class="widget-content compact">
							<canvas id="device-types-pie"></canvas>
						</div>
					</div>


				<!-- Operating Systems Widget -->
				<div class="dashboard-widget os-widget">
					<div class="widget-header">
						<h3 class="widget-title"><span class="widget-icon">💻</span> Operating Systems</h3>
					</div>
					<div class="widget-content compact">
						<canvas id="os-chart"></canvas>
					</div>





				</div>

					<!-- Top Engaged Users (bottom-right) -->
					<?php $optibehavior_tu_nonce = wp_create_nonce('optibehavior_top_users'); $optibehavior_tu_ajax = admin_url('admin-ajax.php'); ?>
					<div class="dashboard-widget top-users-widget">
						<div class="widget-header">
							<h3 class="widget-title"><span class="widget-icon">👤</span> <?php echo esc_html__('Top Engaged Users','opti-behavior'); ?></h3>
						</div>
						<div class="widget-content">
							<div class="optibehavior-table-wrap">
								<table class="widefat striped">
									<thead>
									<tr>
										<th>#</th>
										<th><?php echo esc_html__('Visitor','opti-behavior'); ?></th>
										<th title="<?php echo esc_attr__('Average sessions per active day', 'opti-behavior'); ?>"><?php esc_html_e('Daily Freq', 'opti-behavior'); ?></th>
										<th title="<?php echo esc_attr__('Average time per session', 'opti-behavior'); ?>"><?php esc_html_e('Avg Session', 'opti-behavior'); ?></th>
										<th><?php echo esc_html__('Total Time','opti-behavior'); ?></th>
										<th><?php echo esc_html__('Sessions','opti-behavior'); ?></th>
										<th title="<?php echo esc_attr__('Pages per session', 'opti-behavior'); ?>"><?php esc_html_e('Pages/Sess', 'opti-behavior'); ?></th>
										<th><?php echo esc_html__('Country','opti-behavior'); ?></th>
										<th><?php echo esc_html__('Last Seen','opti-behavior'); ?></th>
									</tr>
									</thead>
									<tbody id="optibehavior-tu2-body">
										<tr><td colspan="9">
											<div class="optibehavior-loading-state">
												<span class="spinner is-active"></span>
												<span><?php echo esc_html__('Loading top users…','opti-behavior'); ?></span>
											</div>
										</td></tr>
									</tbody>
								</table>
							</div>
						</div>
					</div>
					<!-- Note: Top users loading script is now properly enqueued via wp_add_inline_script() in get_dashboard_scripts() method -->
					<?php ?>


				<!-- Top Countries Widget -->
				<div class="dashboard-widget countries-widget">
					<div class="widget-header">
						<h3 class="widget-title"><span class="widget-icon">🌍</span> Top Countries</h3>
					</div>
					<div class="widget-content compact">
						<canvas id="countries-chart"></canvas>
					</div>
				</div>

				<!-- Real-time Visitors -->
				<div class="dashboard-widget realtime-widget">
					<div class="widget-header">
						<h3 class="widget-title">
							<span class="live-badge" aria-label="<?php echo esc_attr__('Live', 'opti-behavior'); ?>"><span class="live-dot" aria-hidden="true"></span><?php esc_html_e('Live', 'opti-behavior'); ?></span>
							<?php esc_html_e('Real-time Visitors', 'opti-behavior'); ?>
							<span class="visitor-count"><?php echo count($dashboard_data['realtime']['active_visitors']); ?></span>
						</h3>
					</div>
					<div class="widget-content">
						<div class="realtime-visitors" id="realtime-visitors">
							<?php foreach ($dashboard_data['realtime']['active_visitors'] as $visitor): ?>
							<div class="visitor-item grid">
								<span class="visitor-datetime"><?php echo esc_html($visitor['visited_at'] ?? ''); ?><?php if(!empty($visitor['time_ago'])): ?> - <span class="ago"><?php echo esc_html($visitor['time_ago']); ?></span><?php endif; ?></span>
								<span class="visitor-flag-country"><span class="visitor-flag"><?php echo $visitor['flag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span> <span class="visitor-location"><?php echo esc_html($visitor['country']); ?></span></span>
								<span class="visitor-pageblock"><span class="visitor-title"><?php echo esc_html($visitor['page_title'] ?? ''); ?></span><a class="visitor-url" href="<?php echo esc_url($visitor['current_url'] ?? ''); ?>" target="_blank" rel="noopener"><?php echo esc_html($visitor['current_url'] ?? ''); ?></a></span>
								<span class="visitor-ip-col"><span class="visitor-ip-pill"><?php $ip_raw = isset($visitor['ip']) ? (string)$visitor['ip'] : ''; $ip_raw = trim($ip_raw); if ($ip_raw === '') { echo '-'; } else if (strpos($ip_raw, ':') !== false) { $start = substr($ip_raw, 0, 7); $end = substr($ip_raw, -7); echo esc_html($start . '…' . $end); } else { echo esc_html($ip_raw); } ?></span></span>
							</div>
							<?php endforeach; ?>

							<?php if (empty($dashboard_data['realtime']['active_visitors'])): ?>
							<div class="optibehavior-empty-state is-visible">
								<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M16 11a4 4 0 1 0-8 0'/><path d='M3 21a7 7 0 0 1 18 0'/></svg>
								<div class="optibehavior-empty-title"><?php esc_html_e('No active visitors right now', 'opti-behavior'); ?></div>
								<div class="optibehavior-empty-sub"><?php esc_html_e('Traffic updates in real-time.', 'opti-behavior'); ?></div>
							</div>
							<?php endif; ?>
						</div>
					</div>
				</div>

					<!-- Real-time Visitor Map -->
					<div class="dashboard-widget realtime-map-widget">
						<div class="widget-header">
							<h3 class="widget-title"><span class="widget-icon">🗺️</span> Real-time Visitor Map</h3>
						</div>
						<div class="widget-content">
							<div id="realtime-map" class="realtime-map" aria-label="<?php echo esc_attr__('Interactive world map of live visitors', 'opti-behavior'); ?>"></div>
						</div>
					</div>

						<?php
						// Realtime map styles are now enqueued in trait-opti-behavior-assets.php
						// Realtime map initialization script is now in get_dashboard_scripts_impl()
						?>
						<!-- Note: Realtime map initialization script is now properly enqueued via wp_add_inline_script() in get_dashboard_scripts_impl() method -->
						<?php  ?>



				<!-- Top Pages -->
				<div class="dashboard-widget pages-widget">
					<div class="widget-header">
						<h3 class="widget-title">
							<span class="widget-icon" aria-hidden="true">
								<svg class="widget-icon-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4f46e5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><path d="M14 2v6h6"></path></svg>
							</span>
							Top Pages
						</h3>
					</div>
					<div class="widget-content">
						<div class="top-pages">
							<?php if (empty($dashboard_data['charts']['top_pages'])): ?>
								<div class="optibehavior-empty-state is-visible">
									<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M4 3h14a2 2 0 0 1 2 2v14l-4-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z'/></svg>
									<div class="optibehavior-empty-title"><?php esc_html_e('No page views yet', 'opti-behavior'); ?></div>
									<div class="optibehavior-empty-sub"><?php esc_html_e('Once visitors view pages, you’ll see them here.', 'opti-behavior'); ?></div>
								</div>
							<?php else: ?>
							<?php foreach ($dashboard_data['charts']['top_pages'] as $page): ?>
							<div class="page-item">
								<div class="page-info">
									<div class="page-title"><?php echo esc_html($page['title']); ?></div>
									<div class="page-url" title="<?php echo esc_attr($page['url']); ?>"><?php $u=$page['url']; if(strlen($u)>80){$keep=79; $left=(int)ceil($keep/2); $right=(int)floor($keep/2); $u=substr($u,0,$left).'…'.substr($u,-$right);} echo esc_html($u); ?></div>
								</div>
								<div class="page-stats">
									<span class="page-views"><?php echo esc_html($page['views']); ?></span>
									<a class="optibehavior-heatmap-btn" target="_blank" href="<?php echo esc_url($page['pc_heatmap']); ?>" aria-label="<?php
										// translators: %s: page title
										echo esc_attr( sprintf( __('Open PC heatmap for %s', 'opti-behavior'), $page['title'] ) ); ?>">🖥️ PC</a>
									<a class="optibehavior-heatmap-btn alt" target="_blank" href="<?php echo esc_url($page['mobile_heatmap']); ?>" aria-label="<?php
										// translators: %s: page title
										echo esc_attr( sprintf( __('Open Mobile heatmap for %s', 'opti-behavior'), $page['title'] ) ); ?>">📱 Mobile</a>
								</div>
							</div>
							<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>

					<!-- Top Referrers -->
					<div class="dashboard-widget referrers-widget">
						<div class="widget-header">
							<h3 class="widget-title"><span class="widget-icon">🔗</span> Top Referrers</h3>
						</div>
						<div class="widget-content compact">
							<canvas id="referrers-chart"></canvas>
						</div>
					</div>






			</div>
		</div>
		<?php
	}

	/**
	 * Render sessions page
	 */
	public function render_sessions() {
		echo '<div class="wrap opti-behavior-sessions-modern">';
		$this->render_sessions_header();
		$this->render_sessions_content();
		echo '</div>';
	}

	/**
	 * Render sessions page header
	 */

	/**
	 * Render sessions page content
	 */

	/**
	 * Render sessions table
	 */
	private function render_sessions_table() {
		// Get sample session data (in a real implementation, this would come from the database)
		$sessions = $this->get_sample_sessions_data();
		?>
		<div class="sessions-table-container">
			<table class="sessions-table">
				<thead>
					<tr>
						<th class="col-select">
							<input type="checkbox" id="select-all-sessions">
						</th>
						<th class="col-recording"><?php esc_html_e('Recording ID & Date', 'opti-behavior'); ?></th>
						<th class="col-duration"><?php esc_html_e('Duration (mm:ss)', 'opti-behavior'); ?></th>
						<th class="col-alarming"><?php esc_html_e('Alarming Be...', 'opti-behavior'); ?></th>
						<th class="col-pages"><?php esc_html_e('Visited Pages', 'opti-behavior'); ?></th>
						<th class="col-visitor"><?php esc_html_e('Visitor Details', 'opti-behavior'); ?></th>
						<th class="col-referrer"><?php esc_html_e('Referrer', 'opti-behavior'); ?></th>
						<th class="col-details"><?php esc_html_e('Recording Details', 'opti-behavior'); ?></th>
						<th class="col-actions"><?php esc_html_e('Actions', 'opti-behavior'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($sessions as $session): ?>
					<tr class="session-row">
						<td class="col-select">
							<input type="checkbox" class="session-checkbox" value="<?php echo esc_attr($session['id']); ?>">
						</td>
						<td class="col-recording">
							<div class="recording-info">
								<span class="recording-icon">📹</span>
								<div class="recording-details">
									<div class="recording-id"><?php echo esc_html($session['id']); ?></div>
									<div class="recording-date"><?php echo esc_html($session['date']); ?></div>
								</div>
							</div>
						</td>
						<td class="col-duration">
							<span class="duration-time"><?php echo esc_html($session['duration']); ?></span>
						</td>
						<td class="col-alarming">
							<div class="alarming-behavior">
								<span class="alarming-icon">⚠️</span>
								<span class="alarming-count"><?php echo esc_html($session['alarming_count']); ?></span>
							</div>
						</td>
						<td class="col-pages">
							<div class="visited-pages">
								<span class="pages-icon">📄</span>
								<span class="pages-count"><?php echo esc_html($session['pages_count']); ?></span>
								<div class="pages-list">
									<?php foreach ($session['pages'] as $page): ?>
										<div class="page-item">
											<span class="page-icon">🌐</span>
											<span class="page-url"><?php echo esc_html($page); ?></span>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
						</td>
						<td class="col-visitor">
							<div class="visitor-info">
								<div class="visitor-status">
									<span class="visitor-type"><?php echo esc_html($session['visitor_type']); ?></span>
									<span class="visitor-country"><?php echo esc_html($session['country']); ?></span>
								</div>
								<div class="visitor-flag">
									<span class="flag-icon"><?php echo $session['flag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								</div>
							</div>
						</td>
						<td class="col-referrer">
							<div class="referrer-info">
								<span class="referrer-icon">🔗</span>
								<span class="referrer-text"><?php echo esc_html($session['referrer']); ?></span>
							</div>
						</td>
						<td class="col-details">
							<div class="recording-details-actions">
								<button class="details-btn" title="<?php echo esc_attr__('View Details', 'opti-behavior'); ?>">
									<span class="details-icon">📊</span>
								</button>
								<button class="download-btn" title="<?php echo esc_attr__('Download', 'opti-behavior'); ?>">
									<span class="download-icon">💾</span>
								</button>
								<button class="share-btn" title="<?php echo esc_attr__('Share', 'opti-behavior'); ?>">
									<span class="share-icon">🔗</span>
								</button>
							</div>
						</td>
						<td class="col-actions">
							<div class="action-buttons">
								<button class="play-btn" title="<?php echo esc_attr__('Play Recording', 'opti-behavior'); ?>">
									<span class="play-icon">▶️</span>
								</button>
								<button class="more-btn" title="<?php echo esc_attr__('More Options', 'opti-behavior'); ?>">
									<span class="more-icon">⋯</span>
								</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}


	/**
	 * Render modern heatmaps page
	 */
	public function render_heatmaps() {
		echo '<div class="wrap opti-behavior-heatmaps-modern">';
		$this->render_heatmaps_header();
		$this->render_heatmaps_stats();
		$this->render_heatmaps_content();
		echo '</div>';

		// Note: Heatmaps page scripts are now enqueued from external file assets/js/heatmaps.js
		// Enqueuing is handled in includes/trait-opti-behavior-assets.php (lines 87-94)
	}

	/**
	 * Render recordings upgrade page
	 * Shows promotional page when PRO is not active
	 * If PRO is active, this will be overridden by the PRO plugin
	 */
	public function render_recordings_upgrade() {
		// If PRO is active, this shouldn't be called (PRO plugin overrides the menu).
		// To avoid duplicate headers when both callbacks are attached, bail out silently.
		if ( opti_behavior_pro_active() ) {
			return;
		}

		// Show upgrade/promotional page
		$template_path = plugin_dir_path( dirname( __FILE__ ) ) . 'admin/recordings-upgrade-page.php';

		// Template path validation
		$debug_manager = $this->heatmap->get_debug_manager();
		$debug_manager->log( 'Template path: ' . $template_path, 'debug', 'recordings' );
		$debug_manager->log( 'Template exists: ' . ( file_exists( $template_path ) ? 'YES' : 'NO' ), 'debug', 'recordings' );

		if ( file_exists( $template_path ) ) {
			require_once $template_path;
		} else {
			echo '<div class="wrap"><h1>' . esc_html__( 'Session Recordings', 'opti-behavior' ) . '</h1>';
			echo '<p>' . esc_html__( 'Template file not found.', 'opti-behavior' ) . '</p></div>';
		}
	}

	/**
	 * Render heatmaps page header
	 */

	/**
	 * Render heatmaps statistics section
	 */

	/**
	 * Render heatmaps content section
	 */

	/**
	 * Render simplified heatmap table
	 */
	private function render_simplified_heatmap_table() {
		// Handle delete action
		if (!empty($_POST['optibehavior_delete_page_id'])) {
			$del_id = intval( wp_unslash( $_POST['optibehavior_delete_page_id'] ) );
			if (isset($_POST['_wpnonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'optibehavior_delete_heatmap_' . $del_id)) {
				$this->heatmap->get_database()->delete_data(array($del_id));
				echo '<div class="notice notice-success"><p>' . esc_html__('Heatmap data deleted.', 'opti-behavior') . '</p></div>';
			}
		}

			// Performance: render shell only; populate via AJAX
			?>
			<div class="simplified-heatmap-table" data-optibehavior-table>
				<div class="table-skeleton">
					<span class="spinner"></span>
					<span><?php esc_html_e('Loading analytics data...', 'opti-behavior'); ?></span>
				</div>
			</div>
		<?php
		// Inline styles moved to assets/css/dashboard.css for WordPress compliance
		// Heatmap table styles are now in dashboard.css
		// Note: Heatmaps page scripts are now properly enqueued via wp_add_inline_script() in render_heatmaps() method
	}

	/**
	 * AJAX: Heatmaps table HTML (sorting + pagination)
	 */
	public function ajax_heatmaps_table() {
		return $this->ajax_heatmaps_table_impl();
	}

		/**
		 * Render only the inner table + compact pagination
		 */
		private function render_heatmap_table_inner( $args ) {
			$per_page = isset($args['per_page']) ? $args['per_page'] : 10;
			$orderby = isset($args['orderby']) ? $args['orderby'] : 'last_updated';
			$order   = isset($args['order']) ? $args['order'] : 'desc';
			$page    = isset($args['page']) ? $args['page'] : 1;
			$period  = isset($args['period']) ? $args['period'] : 'last30days';
			$start   = isset($args['start']) ? $args['start'] : '';
			$end     = isset($args['end']) ? $args['end'] : '';

			// Date range resolution for efficient queries
			if ($period === 'custom' && !empty($start) && !empty($end)) {
				$start_date = $start . ' 00:00:00';
				$end_date   = $end   . ' 23:59:59';
			} else {
				$range = $this->get_date_range($period);
				$start_date = $range['start'];
				$end_date   = $range['end'];
			}

			// Optimized: fetch only the current page from DB (no full-scan)
				// Debug log for AJAX parameters


			$allowed = array('interactions','sessions','last_updated');
			if (!in_array($orderby,$allowed,true)) { $orderby='last_updated'; }
			list($heatmaps, $total) = $this->get_heatmap_rows_paged($orderby, $order, (int)$page, (int)$per_page, $start_date, $end_date);
			// Fallback: if filtered date range yields zero, show all-time so table is not empty
			if ($total === 0 && $start_date && $end_date) {
				list($heatmaps, $total) = $this->get_heatmap_rows_paged($orderby, $order, (int)$page, (int)$per_page, null, null);
			}
			$pages = max(1,(int)ceil($total/$per_page));
			$page = min($page,$pages);
			$offset = ($page-1)*$per_page;

			$qs = function($p) use($orderby,$order){ return esc_attr( http_build_query( array_merge(['orderby'=>$orderby,'order'=>$order],$p) ) ); };
			$toggle = function($col) use ($order){ return $order==='asc'?'desc':'asc'; };
			$arrow = function($col) use ($orderby,$order){ if($orderby!==$col) return ''; return $order==='asc'?'↑':'↓'; };
			?>
			<div class="simplified-heatmap-table" data-optibehavior-table>
				<table class="heatmap-table heatmaps-modern-table">
					<thead>
						<tr>
							<th><?php esc_html_e('Page', 'opti-behavior'); ?></th>
							<?php $current = function($col) use ($orderby,$order){ return $orderby===$col ? $order : ''; }; ?>
							<th><a href="#" data-sort="interactions" data-order="<?php echo esc_attr($toggle('interactions')); ?>" data-current="<?php echo esc_attr($current('interactions')); ?>" data-active="<?php echo ($orderby==='interactions')?'1':'0'; ?>"><?php esc_html_e('Interactions', 'opti-behavior'); ?> <?php echo esc_html($arrow('interactions')); ?></a></th>
							<th><a href="#" data-sort="sessions" data-order="<?php echo esc_attr($toggle('sessions')); ?>" data-current="<?php echo esc_attr($current('sessions')); ?>" data-active="<?php echo ($orderby==='sessions')?'1':'0'; ?>"><?php esc_html_e('Sessions', 'opti-behavior'); ?> <?php echo esc_html($arrow('sessions')); ?></a></th>
							<th><?php esc_html_e('Device Split', 'opti-behavior'); ?></th>
							<th><a href="#" data-sort="last_updated" data-order="<?php echo esc_attr($toggle('last_updated')); ?>" data-current="<?php echo esc_attr($current('last_updated')); ?>" data-active="<?php echo ($orderby==='last_updated')?'1':'0'; ?>"><?php esc_html_e('Last Updated', 'opti-behavior'); ?> <?php echo esc_html($arrow('last_updated')); ?></a></th>
							<th><?php esc_html_e('Actions', 'opti-behavior'); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($heatmaps as $heatmap): $heatmap = (array) $heatmap; ?>
						<tr class="heatmap-row heatmap-table-row" data-page-id="<?php echo intval($heatmap['id']); ?>">
							<td class="page-info">
								<?php if ( opti_behavior_pro_active() ): ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=opti-behavior-heatmap-detail&page_id=' . intval($heatmap['id']) ) ); ?>" class="page-title-link" title="<?php echo esc_attr__( 'View detailed heatmap analysis', 'opti-behavior' ); ?>">
										<div class="page-title" title="<?php echo esc_attr($heatmap['title']); ?>"><?php echo esc_html($heatmap['title']); ?></div>
									</a>
								<?php else: ?>
									<div class="page-title" title="<?php echo esc_attr($heatmap['title']); ?>"><?php echo esc_html($heatmap['title']); ?></div>
								<?php endif; ?>
								<a href="<?php echo esc_url($heatmap['url']); ?>" target="_blank" rel="noopener noreferrer" class="page-url heatmap-page-url" title="<?php echo esc_attr($heatmap['url']); ?>"><?php echo esc_html($heatmap['url']); ?></a>
							</td>

							<td class="interactions-count"><strong><?php echo esc_html($heatmap['interactions']); ?></strong></td>
							<td class="sessions-count"><strong><?php echo esc_html($heatmap['sessions']); ?></strong></td>
							<td class="device-info"><span class="mobile-percentage"><?php echo esc_html($heatmap['mobile_percentage']); ?>% <i data-lucide="smartphone" style="width:14px;height:14px;vertical-align:middle;"></i> / <?php echo esc_html(100 - intval($heatmap['mobile_percentage'])); ?>% <i data-lucide="monitor" style="width:14px;height:14px;vertical-align:middle;"></i></span></td>
							<td class="last-updated"><?php echo esc_html($heatmap['last_updated']); ?></td>
							<td class="actions">
								<a href="<?php echo esc_url($heatmap['view_pc_url']); ?>" class="button button-primary button-small optibehavior-btn optibehavior-btn-desktop heatmap-action-btn" target="_blank" title="<?php echo esc_attr__('Open desktop heatmap', 'opti-behavior'); ?>"><i data-lucide="monitor" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"></i> <?php
									// translators: %s: number of desktop views
									printf( esc_html__('Desktop (%s)', 'opti-behavior'), esc_html(number_format($heatmap['views_pc'])) ); ?></a>
								<a href="<?php echo esc_url($heatmap['view_mobile_url']); ?>" class="button button-secondary button-small optibehavior-btn optibehavior-btn-mobile heatmap-action-btn" target="_blank" title="<?php echo esc_attr__('Open mobile heatmap', 'opti-behavior'); ?>" onclick="openMobileSimulator(this.href); return false;"><i data-lucide="smartphone" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"></i> <?php
									// translators: %s: number of mobile views
									printf( esc_html__('Mobile (%s)', 'opti-behavior'), esc_html(number_format($heatmap['views_mobile'])) ); ?></a>
							</td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if (empty($heatmaps)): ?><div class="no-heatmaps"><p><?php esc_html_e('No heatmaps available.', 'opti-behavior'); ?></p></div><?php endif; ?>

				<?php
				// Compact pagination window with ellipses
				$window = 5; $half = floor($window/2);
				$start = max(1, $page - $half); $end = min($pages, $start + $window - 1); $start = max(1, $end - $window + 1);
				?>
				<div class="table-pagination table-pagination--center" data-total-pages="<?php echo esc_attr($pages); ?>" data-orderby="<?php echo esc_attr($orderby); ?>" data-order="<?php echo esc_attr($order); ?>">
					<div class="entries-info"><?php
						// translators: %1$s: start range, %2$s: end range, %3$s: total items, %4$s: current page, %5$s: total pages
						printf( esc_html__('Showing %1$s–%2$s of %3$s · Page %4$s / %5$s', 'opti-behavior'), esc_html($total ? ($offset+1) : 0), esc_html(min($offset + $per_page, $total)), esc_html($total), esc_html($page), esc_html($pages) ); ?></div>
					<div class="pagination-controls" data-paging>
						<button class="pagination-btn" data-first <?php disabled($page<=1); ?>><?php esc_html_e('First', 'opti-behavior'); ?></button>
						<button class="pagination-btn" data-prev <?php disabled($page<=1); ?>>‹ <?php esc_html_e('Prev', 'opti-behavior'); ?></button>
						<?php if ($start > 1): ?><span class="pagination-ellipsis">…</span><?php endif; ?>
						<?php for($i=$start;$i<=$end;$i++): ?>
							<?php if ($i===$page): ?>
								<span class="pagination-current"><?php echo esc_html($i); ?></span>
							<?php else: ?>
								<a href="#" class="pagination-btn" data-page="<?php echo esc_attr($i); ?>"><?php echo esc_html($i); ?></a>
							<?php endif; ?>
						<?php endfor; ?>

					<!-- Note: Sessions lazy load script is now properly enqueued via wp_add_inline_script() in render_heatmaps() method -->
					<?php /* Removed duplicate inline script - already in get_heatmaps_page_scripts() as optibehaviorUpdateSessionsCounts */ ?>

						<?php if ($end < $pages): ?><span class="pagination-ellipsis">…</span><?php endif; ?>
						<button class="pagination-btn" data-next <?php disabled($page>=$pages); ?>><?php esc_html_e('Next', 'opti-behavior'); ?> ›</button>
						<button class="pagination-btn" data-last <?php disabled($page>=$pages); ?>><?php esc_html_e('Last', 'opti-behavior'); ?></button>
					</div>
				</div>

		</div>
		<?php
	}



	/**
	 * Get heatmap statistics from database or file storage
	 */
	private function get_heatmap_statistics() {
		global $wpdb;

		// Get date ranges for calculations
		$today = gmdate('Y-m-d');
		$week_ago = gmdate('Y-m-d', strtotime('-7 days'));
		$two_weeks_ago = gmdate('Y-m-d', strtotime('-14 days'));
		$month_ago = gmdate('Y-m-d', strtotime('-30 days'));

		// Check storage mode
		$file_storage = $this->heatmap->get_file_storage();
		$storage_settings = $file_storage ? $file_storage->get_settings() : array( 'storage_mode' => 'database' );

		// Always use file storage if it exists and has data
		// Force file storage detection based on actual data availability
		$use_file_storage = false;
		if ( $file_storage ) {
			$test_data = $file_storage->get_pages_with_heatmap_data();
			$use_file_storage = ! empty( $test_data );
		}

		if ( $use_file_storage ) {
			// Get statistics from file storage
			$pages_data = $file_storage->get_pages_with_heatmap_data();

			// Total heatmaps (unique pages with events)
			$total_heatmaps = count( $pages_data );
		} else {
			// Total heatmaps (pages with events) from database
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix, event numbers are hardcoded integers
			$total_heatmaps = $wpdb->get_var(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17, 32, 33, 48, 49)"
			);
		}

		// Heatmaps growth (this week vs all time)
		// Compare: How many NEW pages got heatmaps this week
		if ( $use_file_storage ) {
			// Get this week's heatmaps from file storage
			$pages_data_this_week = $file_storage->get_pages_with_heatmap_data();

			// Filter pages that have events from this week
			$week_ago_timestamp = strtotime( $week_ago );
			$this_week_heatmaps = 0;
			foreach ( $pages_data_this_week as $page_data ) {
				if ( isset( $page_data['last_event_time'] ) && strtotime( $page_data['last_event_time'] ) >= $week_ago_timestamp ) {
					$this_week_heatmaps++;
				}
			}
		} else {
			// Get this week's heatmaps from database
			$this_week_heatmaps = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17, 32, 33, 48, 49)
				AND insert_at >= %s",
				$week_ago
			));
		}

		// Calculate: (this week count / all-time count) * 100
		// Shows what % of all-time heatmaps were created this week
		// Example: 5 this week / 13 all-time = 38% (meaning 38% of all heatmaps are from this week)
		$heatmaps_growth = $total_heatmaps > 0 ?
			round(($this_week_heatmaps / $total_heatmaps) * 100) : 0;

		// Total clicks (click events only)
		if ( $use_file_storage ) {
			// Get total clicks from file storage
			// Retrieve pages data again to ensure we have all the data
			$all_pages_data = $file_storage->get_pages_with_heatmap_data();
			$total_clicks = 0;
			foreach ( $all_pages_data as $page_data ) {
				$total_clicks += ( $page_data['click_pc'] + $page_data['click_mobile'] );
			}
		} else{
			// Get total clicks from database
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix, event numbers are hardcoded integers
			$total_clicks = $wpdb->get_var(
				"SELECT COUNT(*)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17)"
			);
		}

		// Clicks growth (this week vs all time)
		if ( $use_file_storage ) {
			// Get this week's clicks from file storage
			$this_week_clicks = $file_storage->get_total_clicks( $week_ago, gmdate('Y-m-d') );
		} else {
			// Get this week's clicks from database
			$this_week_clicks = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17)
				AND insert_at >= %s",
				$week_ago
			));
		}

		// Calculate: (this week clicks / all-time clicks) * 100
		// Shows what % of all-time clicks happened this week
		// Example: 50 this week / 200 all-time = 25% (meaning 25% of all clicks are from this week)
		$clicks_growth = $total_clicks > 0 ?
			round(($this_week_clicks / $total_clicks) * 100) : 0;

		// Mobile percentage - Count PAGES with mobile heatmaps vs total pages (not individual events)
		// This should match the data shown in the heatmap table

		// Mobile percentage calculation uses the same file storage check

		if ( $use_file_storage ) {
			// File storage mode - get page counts from file storage
			$pages_data = $file_storage->get_pages_with_heatmap_data();
			$total_pages = count( $pages_data );
			$mobile_pages = 0;

			foreach ( $pages_data as $page_data ) {
				$mobile_interactions = ( $page_data['click_mobile'] + $page_data['breakaway_mobile'] + $page_data['attention_mobile'] );
				$total_interactions = ( $page_data['click_pc'] + $page_data['click_mobile'] + $page_data['breakaway_pc'] + $page_data['breakaway_mobile'] + $page_data['attention_pc'] + $page_data['attention_mobile'] );

				// Count this page as "mobile" if it has any mobile interactions
				if ( $mobile_interactions > 0 ) {
					$mobile_pages++;
				}
			}

			$mobile_percentage = $total_pages > 0 ? round( ( $mobile_pages / $total_pages ) * 100 ) : 0;
		} else {
			// Database mode - count pages with mobile heatmap data
			// A page has "mobile heatmap" if it has any mobile events (17, 33, 49)
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix
			$mobile_pages = $wpdb->get_var(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (17, 33, 49)"
			);

			// Total pages with any heatmap events
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix
			$total_pages = $wpdb->get_var(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17, 32, 33, 48, 49)"
			);

			$mobile_percentage = $total_pages > 0 ? round( ( $mobile_pages / $total_pages ) * 100 ) : 0;
		}

		// Mobile change - compare THIS WEEK vs ALL TIME mobile page percentage
		// This shows how this week's mobile traffic compares to the overall average
		// Calculate this week's mobile percentage
		if ( $use_file_storage ) {
			// Get this week's mobile pages from file storage
			$pages_data_this_week = $file_storage->get_pages_with_heatmap_data();

			// Filter pages that have events from this week
			$week_ago_timestamp = strtotime( $week_ago );
			$this_week_mobile_pages = 0;
			$this_week_total_pages = 0;

			foreach ( $pages_data_this_week as $page_data ) {
				if ( isset( $page_data['last_event_time'] ) && strtotime( $page_data['last_event_time'] ) >= $week_ago_timestamp ) {
					$this_week_total_pages++;
					$mobile_interactions = ( $page_data['click_mobile'] + $page_data['breakaway_mobile'] + $page_data['attention_mobile'] );
					if ( $mobile_interactions > 0 ) {
						$this_week_mobile_pages++;
					}
				}
			}

			$this_week_mobile_pct = $this_week_total_pages > 0 ? round( ( $this_week_mobile_pages / $this_week_total_pages ) * 100 ) : 0;
		} else {
			// Get this week's mobile pages from database
			$this_week_mobile_pages = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (17, 33, 49)
				AND insert_at >= %s",
				$week_ago
			));

			$this_week_total_pages = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT page_id2)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17, 32, 33, 48, 49)
				AND insert_at >= %s",
				$week_ago
			));

			$this_week_mobile_pct = $this_week_total_pages > 0 ? round( ( $this_week_mobile_pages / $this_week_total_pages ) * 100 ) : 0;
		}

		// Calculate the change: this week's mobile % compared to all-time mobile %
		// Positive means this week has MORE mobile traffic than overall average
		// Negative means this week has LESS mobile traffic than overall average
		$mobile_change = $this_week_mobile_pct - $mobile_percentage;

		// Average time on page - calculate total duration divided by total page views
		// This gives the true average time spent per page view across all sessions
		$avg_time = $wpdb->get_var(
			"SELECT ROUND(SUM(duration) / SUM(page_views))
			FROM {$wpdb->prefix}optibehavior_sessions
			WHERE duration > 0 AND page_views > 0"
		);
		$avg_time = $avg_time ? intval($avg_time) : 0;

		// Time improvement (this week vs all time average)
		$this_week_avg_time = $wpdb->get_var( $wpdb->prepare(
			"SELECT ROUND(SUM(duration) / SUM(page_views))
			FROM {$wpdb->prefix}optibehavior_sessions
			WHERE duration > 0 AND page_views > 0
			AND start_time >= %s",
			$week_ago
		));

		// Compare this week's avg time to all-time avg time
		$time_improvement = ($avg_time > 0 && $this_week_avg_time > 0) ?
			round((($this_week_avg_time - $avg_time) / $avg_time) * 100) : 0;

		// Hottest page (page with most clicks)
		if ( $use_file_storage ) {
			// Get hottest page from file storage
			$pages_data = $file_storage->get_pages_with_heatmap_data();

			// Find page with most clicks
			$hottest_page_id = null;
			$max_clicks = 0;

			foreach ( $pages_data as $page_data ) {
				$page_clicks = $page_data['click_pc'] + $page_data['click_mobile'];
				if ( $page_clicks > $max_clicks ) {
					$max_clicks = $page_clicks;
					$hottest_page_id = $page_data['page_id'];
				}
			}

			// Get page title from database
			if ( $hottest_page_id ) {
				$hottest_page = $wpdb->get_row( $wpdb->prepare(
					"SELECT title, url
					FROM {$wpdb->prefix}optibehavior_pages
					WHERE id = %d",
					$hottest_page_id
				) );

				$hottest_page_clicks = $max_clicks;
				$hottest_page_name = $hottest_page ? $hottest_page->title : 'No data';
			} else {
				$hottest_page_clicks = 0;
				$hottest_page_name = 'No data';
			}
		} else {
			// Get hottest page from database
			$hottest_page = $wpdb->get_row(
				"SELECT p.title, p.url, COUNT(*) as clicks
				FROM {$wpdb->prefix}optibehavior_events e
				LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2 = p.id
				WHERE e.event IN (16, 17)
				GROUP BY e.page_id2
				ORDER BY clicks DESC
				LIMIT 1"
			);

			$hottest_page_clicks = $hottest_page ? $hottest_page->clicks : 0;
			$hottest_page_name = $hottest_page ? $hottest_page->title : 'No data';
		}

		// Click-through Rate (CTR) - all time
		// CTR = (total clicks / total pageviews) * 100
		// This shows what % of pageviews resulted in a click

		// Use already calculated total_clicks value (which handles both storage modes)
		$total_ctr_clicks = $total_clicks;

		$total_pageviews = $wpdb->get_var(
			"SELECT COUNT(*)
			FROM {$wpdb->prefix}optibehavior_pageviews"
		);

		$conversion_rate = $total_pageviews > 0 ?
			round(($total_ctr_clicks / $total_pageviews) * 100, 1) : 0;

		// CTR improvement (this week vs all time)
		if ( $use_file_storage ) {
			// Get this week's clicks from file storage
			$this_week_ctr_clicks = $file_storage->get_total_clicks( $week_ago, gmdate('Y-m-d') );
		} else {
			// Get this week's clicks from database
			$this_week_ctr_clicks = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*)
				FROM {$wpdb->prefix}optibehavior_events
				WHERE event IN (16, 17)
				AND insert_at >= %s",
				$week_ago
			));
		}

		$this_week_views = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*)
			FROM {$wpdb->prefix}optibehavior_pageviews
			WHERE view_time >= %s",
			$week_ago
		));

		$this_week_ctr = $this_week_views > 0 ?
			round(($this_week_ctr_clicks / $this_week_views) * 100, 1) : 0;

		// Compare this week's CTR to all-time CTR
		$ctr_improvement = $conversion_rate > 0 ?
			round((($this_week_ctr - $conversion_rate) / $conversion_rate) * 100) : 0;

		return array(
			'total_heatmaps' => intval($total_heatmaps),
			'heatmaps_growth' => intval($heatmaps_growth),
			'total_clicks' => intval($total_clicks),
			'clicks_growth' => intval($clicks_growth),
			'mobile_percentage' => intval($mobile_percentage),
			'mobile_change' => intval($mobile_change),
			'avg_time' => intval($avg_time),
			'time_improvement' => intval($time_improvement),
			'hottest_page_clicks' => intval($hottest_page_clicks),
			'hottest_page_name' => $hottest_page_name,
			'conversion_rate' => floatval($conversion_rate),
			'ctr_improvement' => intval($ctr_improvement)
		);
	}

	/**
	 * Get enhanced heatmap data from database or file storage
	 */
	private function get_enhanced_heatmap_data() {
		global $wpdb;

		// Check storage mode
		$file_storage = $this->heatmap->get_file_storage();
		$storage_settings = $file_storage ? $file_storage->get_settings() : array( 'storage_mode' => 'database' );

		if ( $storage_settings['storage_mode'] === 'file' && $file_storage ) {
			// Get pages with heatmap data from file storage
			$pages_data = $file_storage->get_pages_with_heatmap_data();

			// Convert to objects for compatibility with database results
			$results = array();
			foreach ( $pages_data as $page_data ) {

				// Get page info from database
				$page_info = $wpdb->get_row( $wpdb->prepare(
					"SELECT id, title, url, update_at
					FROM {$wpdb->prefix}optibehavior_pages
					WHERE id = %d",
					$page_data['page_id']
				) );

				if ( $page_info ) {
					$obj = new stdClass();
					$obj->id = $page_info->id;
					$obj->title = $page_info->title;
					$obj->url = $page_info->url;
					$obj->update_at = $page_info->update_at;
					$obj->click_pc = $page_data['click_pc'];
					$obj->click_mobile = $page_data['click_mobile'];
					$obj->breakaway_pc = $page_data['breakaway_pc'];
					$obj->breakaway_mobile = $page_data['breakaway_mobile'];
					$obj->attention_pc = $page_data['attention_pc'];
					$obj->attention_mobile = $page_data['attention_mobile'];
					$obj->last_event_time = $page_data['last_event_time'];
					$results[] = $obj;
				}
			}

			// Sort by last event time descending
			usort( $results, function( $a, $b ) {
				return strtotime( $b->last_event_time ) - strtotime( $a->last_event_time );
			});
		} else {
			// Get pages with heatmap data from database
			$query = "SELECT
				p.id,
				p.title,
				p.url,
				p.update_at,
				COUNT(CASE WHEN e.event = 16 THEN 1 END) as click_pc,
				COUNT(CASE WHEN e.event = 17 THEN 1 END) as click_mobile,
				COUNT(CASE WHEN e.event = 32 THEN 1 END) as breakaway_pc,
				COUNT(CASE WHEN e.event = 33 THEN 1 END) as breakaway_mobile,
				COUNT(CASE WHEN e.event = 48 THEN 1 END) as attention_pc,
				COUNT(CASE WHEN e.event = 49 THEN 1 END) as attention_mobile,
				MAX(e.insert_at) as last_event_time
			FROM {$wpdb->prefix}optibehavior_pages p
			LEFT JOIN {$wpdb->prefix}optibehavior_events e ON p.id = e.page_id2
			WHERE e.event IN (16, 17, 32, 33, 48, 49)
			GROUP BY p.id
			HAVING (click_pc + click_mobile + breakaway_pc + breakaway_mobile + attention_pc + attention_mobile) > 0
			ORDER BY last_event_time DESC";

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query with no user input, no dynamic parameters
			$results = $wpdb->get_results( $query );
		}

		$heatmaps = array();
		$thumbnail_placeholder = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEyMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZjBmMGYwIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxNCIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZHk9Ii4zZW0iPkhFQVRNQVA8L3RleHQ+PC9zdmc+';

		foreach ($results as $row) {
			// Get session count for this page URL using pageviews table
			$session_count = $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(DISTINCT pv.session_id)
				FROM {$wpdb->prefix}optibehavior_pageviews pv
				WHERE pv.url = %s OR pv.url LIKE %s",
				$row->url,
				$row->url . '%'
			));

			// If no pageviews data, try sessions table with entry_page/exit_page
			if (!$session_count) {
				$session_count = $wpdb->get_var($wpdb->prepare(
					"SELECT COUNT(DISTINCT id)
					FROM {$wpdb->prefix}optibehavior_sessions
					WHERE entry_page = %s OR exit_page = %s OR entry_page LIKE %s OR exit_page LIKE %s",
					$row->url,
					$row->url,
					$row->url . '%',
					$row->url . '%'
				));
			}

			$session_count = $session_count ? intval($session_count) : 0;
			// Calculate total interactions
			$total_interactions = $row->click_pc + $row->click_mobile +
								$row->breakaway_pc + $row->breakaway_mobile +
								$row->attention_pc + $row->attention_mobile;

			// Determine primary heatmap type based on highest count
			$type = 'click';
			$type_icon = '👆';
			$max_count = max($row->click_pc + $row->click_mobile,
							$row->breakaway_pc + $row->breakaway_mobile,
							$row->attention_pc + $row->attention_mobile);

			if ($max_count == ($row->breakaway_pc + $row->breakaway_mobile)) {
				$type = 'scroll';
				$type_icon = '📜';
			} elseif ($max_count == ($row->attention_pc + $row->attention_mobile)) {
				$type = 'attention';
				$type_icon = '👁️';
			}

			// Calculate mobile percentage
			$mobile_interactions = $row->click_mobile + $row->breakaway_mobile + $row->attention_mobile;
			$mobile_percentage = $total_interactions > 0 ?
				round(($mobile_interactions / $total_interactions) * 100) : 0;

			// Calculate time since last update
			$last_updated = $this->time_elapsed_string($row->last_event_time);

			// Determine status based on recent activity
			$hours_since_update = (time() - strtotime($row->last_event_time)) / 3600;
			$status = 'active';
			$status_icon = '🟢';

			if ($hours_since_update > 168) { // 1 week
				$status = 'inactive';
				$status_icon = '🔴';
			} elseif ($hours_since_update > 24) { // 1 day
				$status = 'processing';
				$status_icon = '🟡';
			}

			// Generate proper heatmap view URL based on actual data
			$event_name = 'click_pc'; // Default to PC clicks
			$has_mixed_devices = false;

			// Determine the correct event type and check for mixed device data
			if ($type === 'click') {
				$has_pc = $row->click_pc > 0;
				$has_mobile = $row->click_mobile > 0;
				$has_mixed_devices = $has_pc && $has_mobile;

				if ($has_mobile && !$has_pc) {
					$event_name = 'click_mobile';
				} else {
					// Default to PC view for mixed devices or PC-only
					$event_name = 'click_pc';
				}
			} elseif ($type === 'scroll') {
				$has_pc = $row->breakaway_pc > 0;
				$has_mobile = $row->breakaway_mobile > 0;
				$has_mixed_devices = $has_pc && $has_mobile;

				if ($has_mobile && !$has_pc) {
					$event_name = 'breakaway_mobile';
				} else {
					// Default to PC view for mixed devices or PC-only
					$event_name = 'breakaway_pc';
				}
			} elseif ($type === 'attention') {
				$has_pc = $row->attention_pc > 0;
				$has_mobile = $row->attention_mobile > 0;
				$has_mixed_devices = $has_pc && $has_mobile;

				if ($has_mobile && !$has_pc) {
					$event_name = 'attention_mobile';
				} else {
					// Default to PC view for mixed devices or PC-only
					$event_name = 'attention_pc';
				}
			}

			// Create proper heatmap URL that opens the page with overlay
			$page_url = $row->url;
			$param = (false === strpos($page_url, '?')) ? '?' : '&';
			$param .= 'opti-behavior=' . $event_name . '-' . $row->id;

			// Insert query string
			if (false === strpos($page_url, '#')) {
				$view_url = $page_url . $param;
			} else {
				$s = explode('#', $page_url, 2);
				$view_url = $s[0] . $param . '#' . $s[1];
			}

			// Create PC-only and Mobile-only URLs
			$pc_param = (false === strpos($page_url, '?')) ? '?' : '&';
			$pc_param .= 'opti-behavior=' . $type . '_pc-' . $row->id;

			// Mobile URLs include viewport simulation parameters for accurate display
			$mobile_param = (false === strpos($page_url, '?')) ? '?' : '&';
			$mobile_param .= 'opti-behavior=' . $type . '_mobile-' . $row->id . '&mobile_view=1&vw=375&vh=667';

			// Generate PC and Mobile URLs
			if (false === strpos($page_url, '#')) {
				$view_pc_url = $page_url . $pc_param;
				$view_mobile_url = $page_url . $mobile_param;
			} else {
				$s = explode('#', $page_url, 2);
				$view_pc_url = $s[0] . $pc_param . '#' . $s[1];
				$view_mobile_url = $s[0] . $mobile_param . '#' . $s[1];
			}

			// Clean up title and URL for display
			$title = $row->title ? $row->title : 'Untitled Page';
			$url = $row->url;

			// Truncate long titles
			if (strlen($title) > 50) {
				$title = substr($title, 0, 47) . '...';
			}

			$heatmaps[] = array(
				'id' => $row->id,
				'title' => $title,
				'url' => $url,
				'type' => $type,
				'type_icon' => $type_icon,
				'interactions' => $total_interactions,
				'sessions' => $session_count,
				'device_split' => $mobile_percentage . '%',
					'mobile_percentage' => intval($mobile_percentage),

			);
			// close previous function properly
		}

			// Return compiled rows for dashboard
			return $heatmaps;
		}



		/**
		 * Optimized paginated fetch for heatmap rows
		 * Returns array( $rows, $total ) where $rows are already mapped to UI fields
		 */
		private function get_heatmap_rows_paged($orderby, $order, $page, $per_page, $start_date = null, $end_date = null) {
			global $wpdb;

			// Check storage mode
			$file_storage = $this->heatmap->get_file_storage();
			$storage_settings = $file_storage ? $file_storage->get_settings() : array( 'storage_mode' => 'database' );

			if ( $storage_settings['storage_mode'] === 'file' && $file_storage ) {
				// Use file storage implementation
				return $this->get_heatmap_rows_paged_from_files( $orderby, $order, $page, $per_page, $start_date, $end_date );
			}

			// Database storage implementation (original code)
			$order = strtolower($order) === 'asc' ? 'ASC' : 'DESC';
			$offset = max(0, ($page - 1) * $per_page);
			$allowed_map = array(
				'interactions' => 'interactions',
				'sessions'     => 'COALESCE(s.sessions,0)',
				'last_updated' => 'last_event_time'
			);
			$order_by_sql = isset($allowed_map[$orderby]) ? $allowed_map[$orderby] : 'last_event_time';

			// Validate offset and per_page are integers
			$offset = absint($offset);
			$per_page = absint($per_page);

			// Total distinct pages with heatmap events (fast count) with optional date range
			if ($start_date && $end_date) {
				$total = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(DISTINCT page_id2) FROM {$wpdb->prefix}optibehavior_events e WHERE e.event IN (16,17,32,33,48,49) AND e.insert_at BETWEEN %s AND %s",
					$start_date, $end_date
				));
			} else {
				$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT page_id2) FROM {$wpdb->prefix}optibehavior_events WHERE event IN (16,17,32,33,48,49)" );
			}
			if ($total === 0) { return array(array(), 0); }

				// Disabled preselect path; use unified aggregated query for all orderings
				if (false && $order_by_sql === 'last_event_time') {
					// Build query safely with ORDER validated above
					$events_table = $wpdb->prefix . 'optibehavior_events';
					$id_params = array();

					// Build base query
					$ids_sql_base = "SELECT e.page_id2 AS id, MAX(e.insert_at) AS last_event_time FROM {$events_table} e WHERE e.event IN (16,17,32,33,48,49)";

					// Add date filter if needed
					$date_clause = '';
					if ($start_date && $end_date) {
						$date_clause = " AND e.insert_at BETWEEN %s AND %s";
						$id_params[] = $start_date;
						$id_params[] = $end_date;
					}

					// Complete query with ORDER BY clause (already validated)
					$ids_sql = $ids_sql_base . $date_clause . " GROUP BY e.page_id2 ORDER BY last_event_time " . $order . " LIMIT %d OFFSET %d";
					$id_params[] = $per_page;
					$id_params[] = $offset;

					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is prefixed safely, ORDER is validated, all user inputs are properly parameterized
					$ids = $wpdb->get_results( $wpdb->prepare($ids_sql, $id_params) );
					if (!$ids) { return array(array(), $total); }
					$selected_ids = array_map(function($o){ return (int)$o->id; }, $ids);
					$placeholders = implode(',', array_fill(0, count($selected_ids), '%d'));

					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic SQL with proper prepare
					$pages_map = array(); $p_sql = "SELECT id, url, title FROM {$wpdb->prefix}optibehavior_pages WHERE id IN ($placeholders)"; $p_rows = $wpdb->get_results( $wpdb->prepare($p_sql, $selected_ids) ); foreach ($p_rows as $p) { $pages_map[(int)$p->id] = $p; }

					// Build aggregation query
					$agg_params = $selected_ids;
					$a_sql_base = "SELECT e.page_id2 AS id, SUM(CASE WHEN e.event = 16 THEN 1 ELSE 0 END) AS click_pc, SUM(CASE WHEN e.event = 17 THEN 1 ELSE 0 END) AS click_mobile, SUM(CASE WHEN e.event = 32 THEN 1 ELSE 0 END) AS breakaway_pc, SUM(CASE WHEN e.event = 33 THEN 1 ELSE 0 END) AS breakaway_mobile, SUM(CASE WHEN e.event = 48 THEN 1 ELSE 0 END) AS attention_pc, SUM(CASE WHEN e.event = 49 THEN 1 ELSE 0 END) AS attention_mobile FROM {$events_table} e WHERE e.event IN (16,17,32,33,48,49) AND e.page_id2 IN ($placeholders)";

					// Add date filter if needed
					$a_date_clause = '';
					if ($start_date && $end_date) {
						$a_date_clause = " AND e.insert_at BETWEEN %s AND %s";
						$agg_params[] = $start_date;
						$agg_params[] = $end_date;
					}

					// Complete aggregation query
					$a_sql = $a_sql_base . $a_date_clause . " GROUP BY e.page_id2";
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query built with table name variable and placeholders, all user inputs properly parameterized
					$agg_rows = $wpdb->get_results( $wpdb->prepare($a_sql, $agg_params) );
					$agg_map = array();
					foreach ($agg_rows as $r) {
						$agg_map[(int)$r->id] = $r;
					}

					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL with proper prepare
					$results = array(); foreach ($ids as $o) { $id = (int)$o->id; $page = isset($pages_map[$id]) ? $pages_map[$id] : null; $a = isset($agg_map[$id]) ? $agg_map[$id] : null; if (!$page || !$a) { continue; } $session_sql = "SELECT COUNT(DISTINCT pv.session_id) FROM {$wpdb->prefix}optibehavior_pageviews pv WHERE pv.url LIKE CONCAT(%s, '%%')" . ($start_date && $end_date ? " AND pv.view_time BETWEEN %s AND %s" : ""); $s_params = array($page->url); if ($start_date && $end_date) { $s_params[] = $start_date; $s_params[] = $end_date; } $sessions = (int)$wpdb->get_var( $wpdb->prepare($session_sql, $s_params) ); $results[] = (object) array('id'=>$id,'title'=>$page->title,'url'=>$page->url,'click_pc'=>(int)$a->click_pc,'click_mobile'=>(int)$a->click_mobile,'breakaway_pc'=>(int)$a->breakaway_pc,'breakaway_mobile'=>(int)$a->breakaway_mobile,'attention_pc'=>(int)$a->attention_pc,'attention_mobile'=>(int)$a->attention_mobile,'last_event_time'=>$o->last_event_time,'sessions'=>$sessions); }

					// Normalize to associative rows expected by the renderer
					$rows = array();
					$thumbnail_placeholder = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEyMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZjBmMGYwIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxNCIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZHk9Ii4zZW0iPkhFQVRNQVA8L3RleHQ+PC9zdmc+';
					// Build base rows first; sessions will be updated via lazy AJAX after render
				foreach ($results as $row) {
						$click_pc = (int)$row->click_pc; $click_mobile = (int)$row->click_mobile;
						$break_pc = (int)$row->breakaway_pc; $break_mobile = (int)$row->breakaway_mobile;
						$att_pc = (int)$row->attention_pc; $att_mobile = (int)$row->attention_mobile;
						$total_interactions = $click_pc + $click_mobile + $break_pc + $break_mobile + $att_pc + $att_mobile;
						$type = 'click';
						$max_bucket = max($click_pc + $click_mobile, $break_pc + $break_mobile, $att_pc + $att_mobile);
						if ($max_bucket === ($break_pc + $break_mobile)) { $type='scroll'; }
						elseif ($max_bucket === ($att_pc + $att_mobile)) { $type='attention'; }
						$mobile_interactions = $click_mobile + $break_mobile + $att_mobile;
						$mobile_percentage = $total_interactions > 0 ? round(($mobile_interactions / $total_interactions) * 100) : 0;
						$last_updated = $this->time_elapsed_string($row->last_event_time);
						$page_url = $row->url; $id = (int)$row->id;
						$param_sep = (false === strpos($page_url, '?')) ? '?' : '&';
						$pc_url         = $page_url . $param_sep . 'opti-behavior=' . $type . '_pc-' . $id;
						$view_url       = $pc_url; // Use PC URL instead of mixed URL
						$mobile_url     = $page_url . $param_sep . 'opti-behavior=' . $type . '_mobile-' . $id . '&mobile_view=1&vw=375&vh=667';
						$rows[] = array(
							'id' => $id,
							'title' => $row->title ?: 'Untitled Page',
							'url' => $row->url,
							'interactions' => (int)$total_interactions,
							'sessions' => isset($row->sessions) ? (int)$row->sessions : 0,
							'mobile_percentage' => (int)$mobile_percentage,
							'last_updated' => $last_updated,
							'views_total' => (int)($click_pc + $click_mobile),
							'views_pc' => (int)$click_pc,
							'views_mobile' => (int)$click_mobile,
							'last_event_time' => (int)strtotime($row->last_event_time),
							'view_url' => $view_url,
							'view_pc_url' => $pc_url,
							'view_mobile_url' => $mobile_url,
							'thumbnail' => $thumbnail_placeholder,
						);
					}
					return array($rows, $total);


						// Note: Do not return early; normalize to associative array rows below
					}

				// Fallback path for other orderings



			// else branch begins
				$pages_table = $wpdb->prefix . 'optibehavior_pages';
				$events_table = $wpdb->prefix . 'optibehavior_events';
				$pageviews_table = $wpdb->prefix . 'optibehavior_pageviews';
				// Aggregated current slice with sessions via subquery (leverages url index)
				$date_filter_events = ($start_date && $end_date) ? " AND e.insert_at BETWEEN %s AND %s" : '';
				$date_filter_pv     = ($start_date && $end_date) ? " WHERE pv.view_time BETWEEN %s AND %s" : '';
				// Always include sessions in the query, not just when ordering by sessions
			$select_sessions = ", COALESCE(s.sessions,0) AS sessions";
				$join_sessions = " LEFT JOIN (SELECT pv.page_id, COUNT(DISTINCT pv.session_id) AS sessions FROM {$pageviews_table} pv{$date_filter_pv} GROUP BY pv.page_id) s ON s.page_id = p.id";
				$sql =
				"SELECT p.id, p.title, p.url,
					SUM(CASE WHEN e.event = 16 THEN 1 ELSE 0 END) AS click_pc,
					SUM(CASE WHEN e.event = 17 THEN 1 ELSE 0 END) AS click_mobile,
					SUM(CASE WHEN e.event = 32 THEN 1 ELSE 0 END) AS breakaway_pc,
					SUM(CASE WHEN e.event = 33 THEN 1 ELSE 0 END) AS breakaway_mobile,
					SUM(CASE WHEN e.event = 48 THEN 1 ELSE 0 END) AS attention_pc,
					SUM(CASE WHEN e.event = 49 THEN 1 ELSE 0 END) AS attention_mobile,
					SUM(CASE WHEN e.event IN (16,17,32,33,48,49) THEN 1 ELSE 0 END) AS interactions,
					MAX(e.insert_at) AS last_event_time{$select_sessions}
				FROM {$pages_table} p
				JOIN {$events_table} e ON p.id = e.page_id2 AND e.event IN (16,17,32,33,48,49)" . $date_filter_events . "{$join_sessions}
				GROUP BY p.id
				HAVING interactions > 0
				ORDER BY {$order_by_sql} {$order}
				LIMIT %d OFFSET %d";
			$params = array();
			if ($start_date && $end_date) { $params[] = $start_date; $params[] = $end_date; }
			// Always add date params for sessions join when date filter is active (since we always join now)
			if ($start_date && $end_date) { $params[] = $start_date; $params[] = $end_date; }
			$params[] = $per_page; $params[] = $offset;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are prefixed safely, ORDER BY/direction are validated, all user inputs properly parameterized
			$results = $wpdb->get_results( $wpdb->prepare($sql, $params) );

			$rows = array();
			$thumbnail_placeholder = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjEyMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZjBmMGYwIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxNCIgZmlsbD0iIzk5OSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZHk9Ii4zZW0iPkhFQVRNQVA8L3RleHQ+PC9zdmc+';
			foreach ($results as $row) {
					$click_pc = (int)$row->click_pc; $click_mobile = (int)$row->click_mobile;
					$break_pc = (int)$row->breakaway_pc; $break_mobile = (int)$row->breakaway_mobile;
					$att_pc = (int)$row->attention_pc; $att_mobile = (int)$row->attention_mobile;
					$total_interactions = $click_pc + $click_mobile + $break_pc + $break_mobile + $att_pc + $att_mobile;
					$type = 'click'; $max_bucket = max($click_pc + $click_mobile, $break_pc + $break_mobile, $att_pc + $att_mobile);
					if ($max_bucket === ($break_pc + $break_mobile)) { $type='scroll'; }
					elseif ($max_bucket === ($att_pc + $att_mobile)) { $type='attention'; }
					$mobile_interactions = $click_mobile + $break_mobile + $att_mobile;
					$mobile_percentage = $total_interactions > 0 ? round(($mobile_interactions / $total_interactions) * 100) : 0;
					$last_updated = $this->time_elapsed_string($row->last_event_time);
					$page_url = $row->url; $id = (int)$row->id;
					$param_sep = (false === strpos($page_url, '?')) ? '?' : '&';
					$pc_url         = $page_url . $param_sep . 'opti-behavior=' . $type . '_pc-' . $id;
					$view_url       = $pc_url; // Use PC URL instead of mixed URL
					$mobile_url     = $page_url . $param_sep . 'opti-behavior=' . $type . '_mobile-' . $id . '&mobile_view=1&vw=375&vh=667';
					$rows[] = array(
						'id' => $id,
						'title' => $row->title ?: 'Untitled Page',
						'url' => $row->url,
						'interactions' => (int)$total_interactions,
						'sessions' => isset($row->sessions) ? (int)$row->sessions : 0,
						'mobile_percentage' => (int)$mobile_percentage,
						'last_updated' => $last_updated,
						'views_total' => (int)($click_pc + $click_mobile),
						'views_pc' => (int)$click_pc,
						'views_mobile' => (int)$click_mobile,
						'last_event_time' => (int)strtotime($row->last_event_time),
						'view_url' => $view_url,
						'view_pc_url' => $pc_url,
						'view_mobile_url' => $mobile_url,
						'thumbnail' => $thumbnail_placeholder,
					);
				}
				return array($rows, $total);

		}

		/**
		 * Get heatmap rows from file storage with pagination and sorting
		 *
		 * @param string $orderby Column to order by
		 * @param string $order ASC or DESC
		 * @param int $page Current page number
		 * @param int $per_page Items per page
		 * @param string|null $start_date Start date filter
		 * @param string|null $end_date End date filter
		 * @return array Array of [rows, total]
		 */
		private function get_heatmap_rows_paged_from_files($orderby, $order, $page, $per_page, $start_date = null, $end_date = null) {
			global $wpdb;

			$file_storage = $this->heatmap->get_file_storage();
			if ( ! $file_storage ) {
				return array( array(), 0 );
			}

			// Get all pages with heatmap data from file storage
			$pages_data = $file_storage->get_pages_with_heatmap_data();

			if ( empty( $pages_data ) ) {
				return array( array(), 0 );
			}

			// Filter by date range if provided
			if ( $start_date && $end_date ) {
				$start_timestamp = strtotime( $start_date );
				$end_timestamp = strtotime( $end_date );
				$pages_data = array_filter( $pages_data, function( $page ) use ( $start_timestamp, $end_timestamp ) {
					if ( empty( $page['last_event_time'] ) ) {
						return false;
					}
					$event_time = strtotime( $page['last_event_time'] );
					return $event_time >= $start_timestamp && $event_time <= $end_timestamp;
				});
			}

			$total = count( $pages_data );
			if ( $total === 0 ) {
				return array( array(), 0 );
			}

			// If sorting by sessions, we need to fetch sessions data first
			$sessions_map_for_sort = array();
			if ( $orderby === 'sessions' ) {
				// Get all page IDs
				$all_page_ids = array_map( function( $page ) {
					return $page['page_id'];
				}, $pages_data );

				// Fetch sessions for all pages before sorting
				$sessions_map_for_sort = $this->batch_sessions_counts_by_page( $all_page_ids, $start_date, $end_date );

				// Add sessions data to pages_data array
				foreach ( $pages_data as &$page_data ) {
					$page_data['sessions'] = isset( $sessions_map_for_sort[ $page_data['page_id'] ] ) ? (int)$sessions_map_for_sort[ $page_data['page_id'] ] : 0;
				}
				unset( $page_data ); // Break reference
			}

			// Sort based on orderby parameter
			$order_lower = strtolower( $order );
			$is_asc = ( $order_lower === 'asc' );

			usort( $pages_data, function( $a, $b ) use ( $orderby, $is_asc ) {
				$val_a = 0;
				$val_b = 0;

				switch ( $orderby ) {
					case 'interactions':
					// Sum all interaction types
					$val_a = ( $a['click_pc'] + $a['click_mobile'] + $a['breakaway_pc'] + $a['breakaway_mobile'] + $a['attention_pc'] + $a['attention_mobile'] );
					$val_b = ( $b['click_pc'] + $b['click_mobile'] + $b['breakaway_pc'] + $b['breakaway_mobile'] + $b['attention_pc'] + $b['attention_mobile'] );
					break;
				case 'sessions':
					$val_a = isset( $a['sessions'] ) ? (int)$a['sessions'] : 0;
					$val_b = isset( $b['sessions'] ) ? (int)$b['sessions'] : 0;
					break;
				case 'clicks':
						$val_a = ( $a['click_pc'] + $a['click_mobile'] );
						$val_b = ( $b['click_pc'] + $b['click_mobile'] );
						break;
					case 'last_updated':
					default:
						// Sort by last event time
						$val_a = ! empty( $a['last_event_time'] ) ? strtotime( $a['last_event_time'] ) : 0;
						$val_b = ! empty( $b['last_event_time'] ) ? strtotime( $b['last_event_time'] ) : 0;
						break;
				}

				if ( $val_a === $val_b ) {
					return 0;
				}

				if ( $is_asc ) {
					return ( $val_a < $val_b ) ? -1 : 1;
				} else {
					return ( $val_a > $val_b ) ? -1 : 1;
				}
			});

			// Implement pagination
			$offset = max( 0, ( $page - 1 ) * $per_page );
			$pages_data_paged = array_slice( $pages_data, $offset, $per_page );

			// Get page IDs for database queries
			$page_ids = array_map( function( $page ) {
				return $page['page_id'];
			}, $pages_data_paged );

			// Query database for page info (title, url)
			$pages_table = $wpdb->prefix . 'optibehavior_pages';
			$placeholders = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );

			// Build query string using sprintf to avoid interpolation warnings
			$query_string = "SELECT id, title, url FROM {$pages_table} WHERE id IN ({$placeholders})";

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query string built with table prefix and placeholders, all IDs are properly parameterized
			$page_info_results = $wpdb->get_results( $wpdb->prepare( $query_string, $page_ids ), 'OBJECT_K' );

			// Query database for session counts
			$sessions_map = $this->batch_sessions_counts_by_page( $page_ids, $start_date, $end_date );

			// Format rows for the UI
			$rows = array();
			foreach ( $pages_data_paged as $page_data ) {
				$page_id = $page_data['page_id'];

				// Get page info from database
				if ( ! isset( $page_info_results[ $page_id ] ) ) {
					continue;
				}

				$page_info = $page_info_results[ $page_id ];
				$title = $page_info->title ? $page_info->title : 'Untitled Page';
				$url = $page_info->url;

				// Truncate long titles
				if ( strlen( $title ) > 50 ) {
					$title = substr( $title, 0, 47 ) . '...';
				}

				// Calculate totals
				$click_pc = intval( $page_data['click_pc'] );
				$click_mobile = intval( $page_data['click_mobile'] );
				$breakaway_pc = intval( $page_data['breakaway_pc'] );
				$breakaway_mobile = intval( $page_data['breakaway_mobile'] );
				$attention_pc = intval( $page_data['attention_pc'] );
				$attention_mobile = intval( $page_data['attention_mobile'] );

				$total_clicks = $click_pc + $click_mobile;
				$total_breakaway = $breakaway_pc + $breakaway_mobile;
				$total_attention = $attention_pc + $attention_mobile;

				// Determine primary type
				$max_count = max( $total_clicks, $total_breakaway, $total_attention );
				$type = 'click';
				$type_icon = '🖱️';

				if ( $max_count === $total_breakaway ) {
					$type = 'scroll';
					$type_icon = '📜';
				} elseif ( $max_count === $total_attention ) {
					$type = 'attention';
					$type_icon = '👁️';
				}

				// Calculate mobile percentage
				$total_events = $click_pc + $click_mobile + $breakaway_pc + $breakaway_mobile + $attention_pc + $attention_mobile;
				$mobile_events = $click_mobile + $breakaway_mobile + $attention_mobile;
				$mobile_percentage = $total_events > 0 ? round( ( $mobile_events / $total_events ) * 100 ) : 0;

				// Determine status based on last event time
				$status = 'active';
				$status_icon = '🟢';

				if ( ! empty( $page_data['last_event_time'] ) ) {
					$hours_since_update = ( time() - strtotime( $page_data['last_event_time'] ) ) / 3600;

					if ( $hours_since_update > 168 ) { // 7 days
						$status = 'inactive';
						$status_icon = '🔴';
					} elseif ( $hours_since_update > 24 ) { // 1 day
						$status = 'processing';
						$status_icon = '🟡';
					}
				}

				// Generate proper heatmap view URL
				$event_name = 'click_pc';

				if ( $type === 'click' ) {
					$has_pc = $click_pc > 0;
					$has_mobile = $click_mobile > 0;

					if ( $has_mobile && ! $has_pc ) {
						$event_name = 'click_mobile';
					} else {
						$event_name = 'click_pc';
					}
				} elseif ( $type === 'scroll' ) {
					$has_pc = $breakaway_pc > 0;
					$has_mobile = $breakaway_mobile > 0;

					if ( $has_mobile && ! $has_pc ) {
						$event_name = 'breakaway_mobile';
					} else {
						$event_name = 'breakaway_pc';
					}
				} elseif ( $type === 'attention' ) {
					$has_pc = $attention_pc > 0;
					$has_mobile = $attention_mobile > 0;

					if ( $has_mobile && ! $has_pc ) {
						$event_name = 'attention_mobile';
					} else {
						$event_name = 'attention_pc';
					}
				}

				// Create proper heatmap URL
				$page_url = $url;
				$param = '?opti_behavior_heatmap=' . $event_name;

				if ( false === strpos( $page_url, '#' ) ) {
					$view_url = $page_url . $param;
				} else {
					$s = explode( '#', $page_url, 2 );
					$view_url = $s[0] . $param . '#' . $s[1];
				}

				// Create PC-only and Mobile-only URLs
				$pc_param = '?opti_behavior_heatmap=' . ( $type === 'scroll' ? 'breakaway_pc' : ( $type === 'attention' ? 'attention_pc' : 'click_pc' ) );
				$mobile_param = '?opti_behavior_heatmap=' . ( $type === 'scroll' ? 'breakaway_mobile' : ( $type === 'attention' ? 'attention_mobile' : 'click_mobile' ) );

				if ( false === strpos( $page_url, '#' ) ) {
					$view_pc_url = $page_url . $pc_param;
					$view_mobile_url = $page_url . $mobile_param;
				} else {
					$s = explode( '#', $page_url, 2 );
					$view_pc_url = $s[0] . $pc_param . '#' . $s[1];
					$view_mobile_url = $s[0] . $mobile_param . '#' . $s[1];
				}

				// Get session count
				$session_count = isset( $sessions_map[ $page_id ] ) ? intval( $sessions_map[ $page_id ] ) : 0;

				// Format last updated time
				$last_updated = 'Never';
				if ( ! empty( $page_data['last_event_time'] ) ) {
					$timestamp = strtotime( $page_data['last_event_time'] );
					if ( $timestamp !== false ) {
						$last_updated = $this->time_ago( $timestamp );
					}
				}

				// Placeholder thumbnail
				$thumbnail_placeholder = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" width="100" height="60" viewBox="0 0 100 60"%3E%3Crect fill="%23f3f4f6" width="100" height="60"/%3E%3Ctext x="50" y="30" font-family="Arial" font-size="12" fill="%239ca3af" text-anchor="middle" dominant-baseline="middle"%3EPreview%3C/text%3E%3C/svg%3E';

				$rows[] = array(
					'id' => $page_id,  // Use 'id' to match template expectations
				'page_id' => $page_id,
					'title' => $title,
					'url' => $url,
					'type' => $type,
					'type_icon' => $type_icon,
					'clicks' => $total_clicks,
					'interactions' => $total_clicks + $total_breakaway + $total_attention, // Sum ALL interaction types
					'sessions' => $session_count,
					'status' => $status,
					'status_icon' => $status_icon,
					'last_updated' => $last_updated,
					'mobile_percentage' => $mobile_percentage,
					'views_pc' => $click_pc, // PC views (click count)
					'views_mobile' => $click_mobile, // Mobile views (click count)
					'view_url' => $view_url,
					'view_pc_url' => $view_pc_url,
					'view_mobile_url' => $view_mobile_url,
					'thumbnail' => $thumbnail_placeholder,
				);
			}

			return array( $rows, $total );
		}

		private function batch_sessions_counts_by_page($page_ids, $start_date=null, $end_date=null){
			return $this->batch_sessions_counts_by_page_impl($page_ids, $start_date, $end_date);
		}

		public function ajax_heatmaps_sessions(){
			return $this->ajax_heatmaps_sessions_impl();
		}



		private function batch_sessions_counts($urls, $start_date=null, $end_date=null){
			global $wpdb;
			if (empty($urls)) {
				return array();
			}

			// Use esc_sql() for table name to satisfy WordPress Plugin Check
			$pv_table = esc_sql( $wpdb->prefix . 'optibehavior_pageviews' );
			$map = array();

			// Process each URL individually to avoid SQL injection from dynamic WHERE clause
			// This is safer than using implode() on WHERE clauses
			foreach ($urls as $url) {
				if ($start_date && $end_date) {
					// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$count = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(DISTINCT pv.session_id)
							FROM {$pv_table} pv
							WHERE pv.url LIKE CONCAT(%s, '%%')
							AND pv.view_time BETWEEN %s AND %s",
							$url,
							$start_date,
							$end_date
						)
					);
					// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				} else {
					// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$count = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT COUNT(DISTINCT pv.session_id)
							FROM {$pv_table} pv
							WHERE pv.url LIKE CONCAT(%s, '%%')",
							$url
						)
					);
					// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				}

				// Extract base URL (without query string)
				$base_url = strtok($url, '?');
				$map[$base_url] = (int)$count;
			}

			return $map;
		}



	/**
	 * Get heatmap insights from database
	 */
	private function get_heatmap_insights() {
		global $wpdb;

		$week_ago = gmdate('Y-m-d', strtotime('-7 days'));
		$two_weeks_ago = gmdate('Y-m-d', strtotime('-14 days'));

		// Top performing pages by pageviews (more reliable than clicks)
		// Try pageviews first
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query with prepare
		$top_pages_query = "SELECT
			COALESCE(NULLIF(pv.title, ''), 'Untitled Page') as title,
			pv.url,
			COUNT(DISTINCT pv.session_id) as views,
			COUNT(DISTINCT CASE WHEN pv.view_time >= %s THEN pv.session_id END) as recent_views,
			COUNT(DISTINCT CASE WHEN pv.view_time BETWEEN %s AND %s THEN pv.session_id END) as previous_views
		FROM {$wpdb->prefix}optibehavior_pageviews pv
		WHERE pv.view_time IS NOT NULL AND pv.url IS NOT NULL AND pv.url != ''
		GROUP BY pv.url
		ORDER BY views DESC
		LIMIT 5";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query with prepare
		$top_pages_results = $wpdb->get_results( $wpdb->prepare(
			$top_pages_query, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query variable
			$week_ago,
			$two_weeks_ago,
			$week_ago
		));

		// If no pageviews data, fallback to events data
		if ( empty( $top_pages_results ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query
			$top_pages_query_fallback = "SELECT
				COALESCE(NULLIF(p.title, ''), 'Untitled Page') as title,
				p.url,
				COUNT(*) as views,
				0 as recent_views,
				0 as previous_views
			FROM {$wpdb->prefix}optibehavior_events e
			JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2 = p.id
			WHERE p.url IS NOT NULL AND p.url != ''
			GROUP BY p.url
			ORDER BY views DESC
			LIMIT 5";

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query
			$top_pages_results = $wpdb->get_results( $top_pages_query_fallback );
		}

		// Get click data from file storage for all pages
		$file_storage = $this->heatmap->get_file_storage();
		$clicks_map = array();

		if ( $file_storage ) {
			$pages_with_heatmap_data = $file_storage->get_pages_with_heatmap_data();
			foreach ( $pages_with_heatmap_data as $heatmap_page ) {
				$clicks_map[ $heatmap_page['url'] ] = intval( $heatmap_page['click_pc'] ) + intval( $heatmap_page['click_mobile'] );
			}
		}

		$top_pages = array();
		foreach ($top_pages_results as $page) {
			// Calculate trend
			$trend = 'neutral';
			$trend_icon = '➡️';
			$change = 0;

			if ($page->previous_views > 0) {
				$change = round((($page->recent_views - $page->previous_views) / $page->previous_views) * 100);
				if ($change > 0) {
					$trend = 'positive';
					$trend_icon = '📈';
				} elseif ($change < 0) {
					$trend = 'negative';
					$trend_icon = '📉';
				}
			} elseif ($page->recent_views > 0) {
				$trend = 'positive';
				$trend_icon = '📈';
				$change = 100;
			}

			$title = $page->title ? $page->title : 'Untitled Page';
			if (strlen($title) > 30) {
				$title = substr($title, 0, 27) . '...';
			}

			// Get actual click count from heatmap file storage
			$clicks = isset( $clicks_map[ $page->url ] ) ? $clicks_map[ $page->url ] : 0;

			$top_pages[] = array(
				'title' => $title,
				'url' => $page->url,
				'clicks' => $clicks,
				'trend' => $trend,
				'trend_icon' => $trend_icon,
				'change' => abs($change)
			);
		}

		// Device breakdown from visitor data
		$device_query = "SELECT
			v.device_type,
			COUNT(DISTINCT s.id) as sessions
		FROM {$wpdb->prefix}optibehavior_sessions s
		LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
		WHERE v.device_type IS NOT NULL
		GROUP BY v.device_type
		ORDER BY sessions DESC";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query, no user input
		$device_results = $wpdb->get_results($device_query);
		$total_sessions = array_sum(array_column($device_results, 'sessions'));

		$devices = array();
		foreach ($device_results as $device) {
			$percentage = $total_sessions > 0 ?
				round(($device->sessions / $total_sessions) * 100) : 0;

			$icon = '🖥️'; // Default desktop
			$name = ucfirst($device->device_type);

			if (strtolower($device->device_type) === 'mobile') {
				$icon = '📱';
			} elseif (strtolower($device->device_type) === 'tablet') {
				$icon = '📱';
			}

			$devices[] = array(
				'name' => $name,
				'icon' => $icon,
				'percentage' => $percentage
			);
		}

		// Peak activity time (hour with most events)
		$peak_time_query = "SELECT
			HOUR(insert_at) as hour,
			COUNT(*) as events
		FROM {$wpdb->prefix}optibehavior_events
		WHERE event IN (16, 17, 32, 33, 48, 49)
		AND insert_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
		GROUP BY HOUR(insert_at)
		ORDER BY events DESC
		LIMIT 1";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query, no user input
		$peak_result = $wpdb->get_row($peak_time_query);
		$peak_time = $peak_result ?
			gmdate('g:i A', mktime($peak_result->hour, 0, 0)) : 'No data';

		// Average intensity (events per page)
		$intensity_query = "SELECT
			AVG(event_count) as avg_intensity
		FROM (
			SELECT page_id2, COUNT(*) as event_count
			FROM {$wpdb->prefix}optibehavior_events
			WHERE event IN (16, 17, 32, 33, 48, 49)
			GROUP BY page_id2
		) as page_events";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static query, no user input
		$intensity_result = $wpdb->get_var($intensity_query);
		$avg_intensity = $intensity_result ? round($intensity_result, 1) : 0;

		return array(
			'top_pages' => $top_pages,
			'devices' => $devices,
			'peak_time' => $peak_time,
			'avg_intensity' => $avg_intensity
		);
	}

	/**
	 * Get total heatmaps count from database
	 */
	private function get_total_heatmaps() {
		global $wpdb;

		$count = $wpdb->get_var(
			"SELECT COUNT(DISTINCT page_id2)
			FROM {$wpdb->prefix}optibehavior_events
			WHERE event IN (16, 17, 32, 33, 48, 49)"
		);

		return intval($count);
	}

	/**
	 * Helper method to calculate time elapsed string
	 */
	private function time_elapsed_string($datetime) {
		$time = time() - strtotime($datetime);

		if ($time < 60) {
			return 'just now';
		} elseif ($time < 3600) {
			$minutes = floor($time / 60);
			return $minutes . 'm ago';
		} elseif ($time < 86400) {
			$hours = floor($time / 3600);
			return $hours . 'h ago';
		} elseif ($time < 2592000) {
			$days = floor($time / 86400);
			return $days . 'd ago';
		} else {
			$months = floor($time / 2592000);
			return $months . 'mo ago';
		}
	}



	/**
	 * Render heatmap list table
	 */
	private function render_heatmap_list() {
		if ( ! class_exists( 'opti_behavior_Heatmap_List' ) ) {
			require_once OPTI_BEHAVIOR_HEATMAP_ADMIN_DIR . 'class-opti-behavior-heatmap-list.php';
		}

		$table = new Opti_Behavior_Heatmap_List( $this->heatmap );

		// Handle bulk actions
		if ( isset( $_POST['action'] ) && $_POST['action'] !== '-1' ) {
			check_admin_referer( 'bulk-' . $table->_args['plural'] );
			$action = sanitize_text_field( wp_unslash( $_POST['action'] ) );
			// Unslash first, then sanitize with intval
			$ids = isset( $_POST['id'] ) ? array_map( 'intval', wp_unslash( $_POST['id'] ) ) : array();

			if ( $action === 'delete' && ! empty( $ids ) ) {
				foreach ( $ids as $id ) {
					$this->heatmap->get_database()->delete_data( array( $id ) );
				}
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Selected heatmap data deleted.', 'opti-behavior' ) . '</p></div>';
			}
		}

		echo '<form method="post">';
		$table->prepare_items();
		$table->search_box( __( 'Search page', 'opti-behavior' ), 'search_page' );
		$table->display();
		echo '</form>';

		// Note: Mobile simulator script is now enqueued from external file assets/js/mobile-simulator.js
		// Enqueuing is handled in includes/trait-opti-behavior-assets.php (lines 79-86)
	}

	/**
	 * AJAX handler for dashboard data
	 */
	public function ajax_dashboard_data() {
		return $this->ajax_dashboard_data_impl();
	}

	/**
	 * AJAX handler for session data
	 */
	public function ajax_session_data() {
		return $this->ajax_session_data_impl();
	}

	/**
	 * AJAX handler for analytics data
	 */
	public function ajax_analytics_data() {
		return $this->ajax_analytics_data_impl();
	}

	/**
	 * AJAX handler for Top Engaged Users widget
	 */
	public function ajax_top_users() {
		return $this->ajax_top_users_impl();
	}

	/**
	 * AJAX handler for Visitor Heatmap widget
	 */
	public function ajax_visitor_heatmap() {
		return $this->ajax_visitor_heatmap_impl();
	}

	/**
	 * Get screen resolution data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_screen_resolution_data( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					CASE
						WHEN v.screen_width IS NULL OR v.screen_height IS NULL THEN NULL
						WHEN v.screen_width = 0 OR v.screen_height = 0 THEN NULL
						ELSE CONCAT(v.screen_width, 'x', v.screen_height)
					END AS resolution,
					COUNT(DISTINCT s.id) AS count
				FROM {$wpdb->prefix}optibehavior_sessions s
				LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
				WHERE s.start_time BETWEEN %s AND %s
				GROUP BY resolution
				HAVING resolution IS NOT NULL
				ORDER BY count DESC
				LIMIT 10",
				$start_date,
				$end_date
			)
		);

		// Process results and filter out invalid entries
		$map = array();
		foreach ( $results as $row ) {
			$label = isset( $row->resolution ) ? trim( (string) $row->resolution ) : '';
			// Skip empty or null entries
			if ( $label === '' || $label === 'NULL' ) {
				continue;
			}
			if ( ! isset( $map[ $label ] ) ) {
				$map[ $label ] = 0;
			}
			$map[ $label ] += intval( $row->count );
		}
		$data = array();
		foreach ( $map as $label => $count ) {
			$data[] = array(
				'resolution' => $label,
				'count'      => $count,
			);
		}

		return $data;
	}

	/**
	 * Get dashboard data
	 *
	 * @param string $period Time period.
	 * @return array
	 */
	private function get_dashboard_data( $period, $start_override = null, $end_override = null ) {
		return $this->get_dashboard_data_impl($period, $start_override, $end_override);
	}

	/**
	 * Get dashboard stats only (for fast initial page load)
	 *
	 * @param string $period Time period.
	 * @param string|null $start_override Optional start date override.
	 * @param string|null $end_override Optional end date override.
	 * @return array Minimal dashboard data with stats only.
	 */
	private function get_dashboard_stats_only( $period, $start_override = null, $end_override = null ) {
		return $this->get_dashboard_stats_only_impl($period, $start_override, $end_override);
	}

	/**
	 * Get session data
	 *
	 * @param int   $page Current page.
	 * @param int   $per_page Items per page.
	 * @param array $filters Filters.
	 * @return array
	 */
	private function get_session_data( $page, $per_page, $filters ) {
		return $this->get_session_data_impl($page, $per_page, $filters);
	}

	/**
	 * Get analytics data
	 *
	 * @param string $type Analytics type.
	 * @param string $period Time period.
	 * @return array
	 */
	private function get_analytics_data( $type, $period ) {
		return $this->get_analytics_data_impl($type, $period);
	}

	/**
	 * Get date range for period
	 *
	 * @param string $period Period string.
	 * @return array
	 */
	private function get_date_range( $period ) {
		return $this->get_date_range_impl($period);
	}

	/**
	 * Get sessions count
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return int
	 */
	private function get_sessions_count( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s",
			$start_date,
			$end_date
		) ) );
	}

	/**
	 * Get visitors count
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return int
	 */
	private function get_visitors_count( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT visitor_id) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s",
			$start_date,
			$end_date
		) ) );
	}

	/**
	 * Get pageviews count
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return int
	 */
	private function get_pageviews_count( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_pageviews WHERE view_time BETWEEN %s AND %s",
			$start_date,
			$end_date
		) ) );
	}

	/**
	 * Get bounce rate
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return float
	 */
	private function get_bounce_rate( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total_sessions = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s",
			$start_date,
			$end_date
		) );

		if ( ! $total_sessions ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$bounce_sessions = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s AND is_bounce = 1",
			$start_date,
			$end_date
		) );

		return round( ( $bounce_sessions / $total_sessions ) * 100, 2 );
	}

	/**
	 * Get average session time
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return int
	 */
	private function get_avg_session_time( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$avg_duration = $wpdb->get_var( $wpdb->prepare(
			"SELECT AVG(duration) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s AND duration > 0",
			$start_date,
			$end_date
		) );

		return intval( $avg_duration );
	}

		/**
		 * Get average scroll depth (percentage across pageviews)
		 *
		 * @param string $start_date Start date.
		 * @param string $end_date   End date.
		 * @return float
		 */
		private function get_avg_scroll_depth( $start_date, $end_date ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$avg = $wpdb->get_var( $wpdb->prepare(
				"SELECT AVG(scroll_depth) FROM {$wpdb->prefix}optibehavior_pageviews WHERE view_time BETWEEN %s AND %s",
				$start_date,
				$end_date
			) );
			return $avg !== null ? round( floatval( $avg ), 1 ) : 0;

	}

	/**
	 * Get sessions chart data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_sessions_chart_data( $start_date, $end_date ) {
		global $wpdb;

		// 1) Aggregate daily sessions and unique visitors from sessions table
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$s_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(start_time) as d,
			        COUNT(*) as sessions,
			        COUNT(DISTINCT visitor_id) as visitors
			FROM {$wpdb->prefix}optibehavior_sessions
			WHERE start_time BETWEEN %s AND %s
			GROUP BY DATE(start_time)
			ORDER BY d",
			$start_date,
			$end_date
		) );

		// 2) Aggregate daily page views from pageviews table (aligns with stat card logic)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pv_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(view_time) as d, COUNT(*) as pageviews
			FROM {$wpdb->prefix}optibehavior_pageviews
			WHERE view_time BETWEEN %s AND %s
			GROUP BY DATE(view_time)
			ORDER BY d",
			$start_date,
			$end_date
		) );

		// Build maps for fast merge
		$map = array();
		foreach ( $s_rows as $r ) {
			$map[$r->d] = array(
				'date'     => $r->d,
				'sessions' => intval( $r->sessions ),
				'visitors' => intval( $r->visitors ),
				'pageviews'=> 0,
			);
		}
		foreach ( $pv_rows as $r ) {
			if ( ! isset( $map[$r->d] ) ) {
				$map[$r->d] = array(
					'date'     => $r->d,
					'sessions' => 0,
					'visitors' => 0,
					'pageviews'=> intval( $r->pageviews ),
				);
			} else {
				$map[$r->d]['pageviews'] = intval( $r->pageviews );
			}
		}

		// Return sorted by date
		ksort( $map );
		return array_values( $map );
	}

	/**
	 * Get device types data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
		private function get_device_types_data( $start_date, $end_date ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT
					CASE
						WHEN v.device_type IS NULL OR TRIM(v.device_type) = '' THEN NULL
						WHEN LOWER(TRIM(v.device_type)) IN ('unknown','undefined','other') THEN NULL
						WHEN LOWER(TRIM(v.device_type)) IN ('mobile','phone','smartphone') THEN 'Mobile'
						WHEN LOWER(TRIM(v.device_type)) IN ('tablet','ipad') THEN 'Tablet'
						WHEN LOWER(TRIM(v.device_type)) IN ('desktop','pc','computer','laptop') THEN 'Desktop'
						ELSE NULL
					END AS device,
					COUNT(DISTINCT s.id) AS count
				FROM {$wpdb->prefix}optibehavior_sessions s
				LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
				WHERE s.start_time BETWEEN %s AND %s
				GROUP BY device
				HAVING device IS NOT NULL
				ORDER BY count DESC",
				$start_date,
				$end_date
			) );

			// Ensure exactly three categories and stable ordering
			$map = array( 'Desktop' => 0, 'Mobile' => 0, 'Tablet' => 0 );
			foreach ( $results as $row ) {
				$label = isset( $row->device ) ? trim( (string) $row->device ) : '';
				if ( $label !== '' && isset( $map[ $label ] ) ) {
					$map[ $label ] += intval( $row->count );
				}
			}

			$data = array();
			foreach ( array('Desktop','Mobile','Tablet') as $label ) {
				// Only include items with actual data (count > 0)
				if ( $map[$label] > 0 ) {
					$data[] = array( 'name' => $label, 'count' => $map[$label] );
				}
			}
			return $data;
		}


	/**
	 * Get top pages data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_top_pages_data( $start_date, $end_date ) {
		global $wpdb;

		// Get file storage instance
		$file_storage = $this->heatmap->get_file_storage();
		$use_file_storage = false;
		$results = array();

		// Try file storage first (user confirmed data is only in files)
		if ( $file_storage ) {
			$pages_data = $file_storage->get_pages_with_heatmap_data();

			if ( ! empty( $pages_data ) ) {
				$use_file_storage = true;

				// Get page IDs from file storage
				$page_ids = array();
				foreach ( $pages_data as $page_data ) {
					$page_ids[] = intval( $page_data['page_id'] );
				}

				// Fetch page metadata from database
				if ( ! empty( $page_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );
					$query = "SELECT id as page_id, url, title
						FROM {$wpdb->prefix}optibehavior_pages
						WHERE id IN ($placeholders)";
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dynamic placeholders are built safely with array_fill and implode, table prefix is from wpdb
					$pages_info = $wpdb->get_results(
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query variable with dynamic placeholders
						$wpdb->prepare(
							$query,
							...$page_ids
						),
						OBJECT_K
					);
				} else {
					$pages_info = array();
				}

				// Convert file storage data to expected format
				foreach ( $pages_data as $page_data ) {
					$page_id = intval( $page_data['page_id'] );

					// Skip pages without database metadata
					if ( ! isset( $pages_info[ $page_id ] ) ) {
						continue;
					}

					$result = new stdClass();
					$result->page_id = $page_id;
					$result->url = $pages_info[ $page_id ]->url;
					$result->title = $pages_info[ $page_id ]->title;

					// Calculate total interactions (all event types)
					$result->interactions = intval( $page_data['click_pc'] ) +
											intval( $page_data['click_mobile'] ) +
											intval( $page_data['breakaway_pc'] ) +
											intval( $page_data['breakaway_mobile'] ) +
											intval( $page_data['attention_pc'] ) +
											intval( $page_data['attention_mobile'] );

					$results[] = $result;
				}

				// Sort by interactions descending and limit to top 5
				usort( $results, function( $a, $b ) {
					return $b->interactions - $a->interactions;
				} );
				$results = array_slice( $results, 0, 5 );
			}
		}

		// Fall back to database if file storage didn't return data
		if ( empty( $results ) ) {
			// Try to get data from events first (heatmap interactions).
			// Get all-time data (no date filter) to match heatmaps list behavior
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$results = $wpdb->get_results(
				"SELECT p.id as page_id, p.url, p.title, COUNT(*) as interactions
				FROM {$wpdb->prefix}optibehavior_events e
				LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2 = p.id
				WHERE e.event IN (16,17,32,33,48,49)
				GROUP BY p.id
				ORDER BY interactions DESC
				LIMIT 5"
			);
		}

		// If no events data, fall back to pageviews table (page views).
		if ( empty( $results ) ) {
			// Get top pages from pageviews table (page views).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.id as page_id, p.url, p.title, COUNT(*) as interactions
					FROM {$wpdb->prefix}optibehavior_pageviews pv
					LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON pv.page_id = p.id
					WHERE pv.view_time BETWEEN %s AND %s
					GROUP BY p.id
					ORDER BY interactions DESC
					LIMIT 5",
					$start_date,
					$end_date
				)
			);

			// If still empty, try without date filter to check if there's ANY data.
			if ( empty( $results ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$results = $wpdb->get_results(
					"SELECT p.id as page_id, p.url, p.title, COUNT(*) as interactions
					FROM {$wpdb->prefix}optibehavior_pageviews pv
					LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON pv.page_id = p.id
					GROUP BY p.id
					ORDER BY interactions DESC
					LIMIT 5"
				);
			}
		}

		// Final fallback: try events table without date filter if we still have no results.
		// Use all events, not just specific types, to ensure we capture all data.
		if ( empty( $results ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$results = $wpdb->get_results(
				"SELECT p.id as page_id, p.url, p.title, COUNT(*) as interactions
				FROM {$wpdb->prefix}optibehavior_events e
				LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2 = p.id
				WHERE p.id IS NOT NULL
				GROUP BY p.id
				ORDER BY interactions DESC
				LIMIT 5"
			);
		}

		if ( empty( $results ) ) {
			return array();
		}

		// Compute previous period window for trend comparison.
		$duration   = max( 1, strtotime( $end_date ) - strtotime( $start_date ) + 1 );
		$prev_end   = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - 1 );
		$prev_start = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - $duration );

		// Collect page IDs for secondary queries.
		$page_ids = array();
		foreach ( $results as $row ) {
			$page_ids[] = intval( $row->page_id );
		}
		$page_ids = array_values( array_unique( $page_ids ) );

		$click_stats           = array();
		$views_previous_stats  = array();
		$total_clicks_current  = 0;
		$sessions_map          = array();

		if ( ! empty( $page_ids ) ) {
			// Get per-page session counts for current period (heatmap sessions per page).
			$sessions_map = $this->batch_sessions_counts_by_page( $page_ids, $start_date, $end_date );

			if ( $use_file_storage ) {
				// Get click data from file storage
				$pages_with_data = $file_storage->get_pages_with_heatmap_data();
				foreach ( $pages_with_data as $page_data ) {
					$page_id = $page_data['page_id'];
					if ( in_array( $page_id, $page_ids ) ) {
						$current = intval( $page_data['click_pc'] ) + intval( $page_data['click_mobile'] );
						$previous = 0; // No previous period comparison available in file storage yet
						$click_stats[ $page_id ] = array(
							'current'  => $current,
							'previous' => $previous,
						);
						$total_clicks_current += $current;
					}
				}
			} else {
				$placeholders = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );

				// Get click counts (events 16,17) for current and previous periods for the same pages.
				// Try page_id2 first, then fall back to page_id for compatibility
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$sql = "
					SELECT COALESCE(e.page_id2, e.page_id) AS page_id,
						COUNT(*) AS current_clicks
					FROM {$wpdb->prefix}optibehavior_events e
					WHERE e.event IN (16,17)
						AND (e.page_id2 IN ( $placeholders ) OR e.page_id IN ( $placeholders ))
					GROUP BY COALESCE(e.page_id2, e.page_id)
				";

				// No date params needed for all-time click count
				$params   = array_merge( $page_ids, $page_ids );

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
				foreach ( $rows as $row ) {
					$page_id  = intval( $row->page_id );
					$current   = intval( $row->current_clicks );
					$previous  = 0; // No previous period comparison for all-time clicks
					$click_stats[ $page_id ] = array(
						'current'  => $current,
						'previous' => $previous,
					);
					$total_clicks_current += $current;
				}
			}

			// Get interactions for previous period for trend on heatmap views.
			// Try page_id2 first, then fall back to page_id for compatibility
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$sql_prev = "
				SELECT COALESCE(e.page_id2, e.page_id) AS page_id,
					COUNT(*) AS previous_views
				FROM {$wpdb->prefix}optibehavior_events e
				WHERE e.insert_at BETWEEN %s AND %s
					AND e.event IN (16,17,32,33,48,49)
					AND (e.page_id2 IN ( $placeholders ) OR e.page_id IN ( $placeholders ))
				GROUP BY COALESCE(e.page_id2, e.page_id)
			";

			$params_prev   = array( $prev_start, $prev_end );
			$params_prev   = array_merge( $params_prev, $page_ids, $page_ids );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows_prev = $wpdb->get_results( $wpdb->prepare( $sql_prev, $params_prev ) );
			foreach ( $rows_prev as $row_prev ) {
				$page_id_prev = intval( $row_prev->page_id );
				$views_previous_stats[ $page_id_prev ] = intval( $row_prev->previous_views );
			}
		}

		$data  = array();
		$total = 0;
		foreach ( $results as $row ) {
			$total += intval( $row->interactions );
		}

		foreach ( $results as $row ) {
			$page_id2 = intval( $row->page_id );
			$pc_url   = $page_id2 ? $row->url . ( ( strpos( $row->url, '?' ) === false ? '?' : '&' ) . 'opti-behavior=click_pc-' . $page_id2 ) : '';
			$mb_url   = $page_id2 ? $row->url . ( ( strpos( $row->url, '?' ) === false ? '?' : '&' ) . 'opti-behavior=click_mobile-' . $page_id2 . '&mobile_view=1&vw=375&vh=667' ) : '';
			$views    = intval( $row->interactions );
			$percentage = $total > 0 ? round( ( $views / $total ) * 100 ) : 0;
			$sessions = isset( $sessions_map[ $page_id2 ] ) ? intval( $sessions_map[ $page_id2 ] ) : 0;

			$views_previous = isset( $views_previous_stats[ $page_id2 ] ) ? intval( $views_previous_stats[ $page_id2 ] ) : 0;

			if ( $views_previous <= 0 ) {
				$views_change = $views > 0 ? 100 : 0;
			} else {
				$views_change = round( ( ( $views - $views_previous ) / $views_previous ) * 100 );
			}

			if ( $views_change > 0 ) {
				$views_trend = 'up';
			} elseif ( $views_change < 0 ) {
				$views_trend = 'down';
			} else {
				$views_trend = 'neutral';
			}

			$click_current  = isset( $click_stats[ $page_id2 ] ) ? intval( $click_stats[ $page_id2 ]['current'] ) : 0;
			$click_previous = isset( $click_stats[ $page_id2 ] ) ? intval( $click_stats[ $page_id2 ]['previous'] ) : 0;

			if ( $click_previous <= 0 ) {
				$click_change = $click_current > 0 ? 100 : 0;
			} else {
				$click_change = round( ( ( $click_current - $click_previous ) / $click_previous ) * 100 );
			}

			if ( $click_change > 0 ) {
				$click_trend = 'up';
			} elseif ( $click_change < 0 ) {
				$click_trend = 'down';
			} else {
				$click_trend = 'neutral';
			}

			$click_share = $total_clicks_current > 0 ? round( ( $click_current / $total_clicks_current ) * 100 ) : 0;

			$data[] = array(
				'url'               => $row->url,
				'title'             => $row->title ?: 'Untitled',
				'views'             => $views,
				'sessions'          => $sessions,
				'percentage'        => $percentage,
				'views_change'      => $views_change,
				'views_trend'       => $views_trend,
				'pc_heatmap'        => $pc_url,
				'mobile_heatmap'    => $mb_url,
				'clicks'            => $click_current,
				'clicks_percentage' => $click_share,
				'clicks_change'     => $click_change,
				'clicks_trend'      => $click_trend,
			);
		}

		return $data;
	}

	/**
	 * Get countries data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_countries_data( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT UPPER(COALESCE(NULLIF(TRIM(v.country),''), '')) AS country,
			        v.country_name,
			        COUNT(DISTINCT s.id) AS count
			FROM {$wpdb->prefix}optibehavior_sessions s
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			WHERE s.start_time BETWEEN %s AND %s
			  AND COALESCE(NULLIF(TRIM(v.country),''),'UN') <> 'UN'
			GROUP BY country, v.country_name
			ORDER BY count DESC
			LIMIT 10",
			$start_date,
			$end_date
		) );

		$data = array();
		foreach ( $results as $row ) {
			$code = strtoupper( $row->country ?: '' );
			$name = $row->country_name ?: ( $code ? $this->get_country_name( $code ) : 'Global' );
			if ( ! $name ) { $name = 'Global'; }
			$data[] = array(
				'country' => $code ?: 'Global',
				'country_name' => $name,
				'count' => intval( $row->count ),
			);
		}

		return $data;
	}

	/**
	 * Get browsers data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_browsers_data( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Normalize browser names in SQL to avoid duplicate "Unknown" (NULL/empty/variant casing)
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CASE
					WHEN v.browser IS NULL OR TRIM(v.browser) = '' THEN 'Unknown'
					WHEN LOWER(v.browser) IN ('unknown','undefined','other') THEN 'Unknown'
					ELSE v.browser
				END AS browser,
				COUNT(DISTINCT s.id) AS count
			FROM {$wpdb->prefix}optibehavior_sessions s
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			WHERE s.start_time BETWEEN %s AND %s
			GROUP BY browser
			HAVING browser <> 'Unknown'
			ORDER BY count DESC
			LIMIT 10",
			$start_date,
			$end_date
		) );

		$data = array();
		foreach ( $results as $row ) {
			$data[] = array(
				'browser' => $row->browser ?: 'Unknown',
				'count' => intval( $row->count ),
			);
		}

		return $data;
	}

	/**
	 * Extract main domain from a hostname (removes subdomains)
	 * Examples: api.pfbaza.website -> pfbaza.website, www.example.com -> example.com
	 *
	 * @param string $hostname The hostname to extract from.
	 * @return string The main domain.
	 */
	private function extract_main_domain( $hostname ) {
		if ( empty( $hostname ) ) {
			return '';
		}

		// Remove 'www.' prefix if present
		$hostname = preg_replace( '/^www\./i', '', $hostname );

		// Split by dots
		$parts = explode( '.', $hostname );
		$count = count( $parts );

		// If only 2 parts (e.g., example.com), return as-is
		if ( $count <= 2 ) {
			return $hostname;
		}

		// Known two-part TLDs (e.g., .co.uk, .com.au)
		$two_part_tlds = array( 'co.uk', 'com.au', 'co.za', 'co.nz', 'com.br', 'co.in', 'co.jp' );
		$last_two = $parts[ $count - 2 ] . '.' . $parts[ $count - 1 ];

		if ( in_array( $last_two, $two_part_tlds, true ) ) {
			// Return domain.co.uk format (3 parts)
			if ( $count >= 3 ) {
				return $parts[ $count - 3 ] . '.' . $parts[ $count - 2 ] . '.' . $parts[ $count - 1 ];
			}
			return $hostname;
		}

		// Standard TLD: return last 2 parts (domain.tld)
		return $parts[ $count - 2 ] . '.' . $parts[ $count - 1 ];
	}

	/**
	 * Get top referrers data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_referrers_data( $start_date, $end_date ) {
		global $wpdb;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Fallback for HTTP_HOST, sanitized by wp_parse_url
		$site_host = function_exists('home_url') ? wp_parse_url( home_url(), PHP_URL_HOST ) : ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' );

		// Pull sessions in the range. We fetch referrer, entry_page (for UTM/click ids), and basic counts.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.referrer AS raw_ref, s.utm_source AS raw_utm, s.utm_medium AS raw_med, s.entry_page AS entry_url, COUNT(*) AS cnt
			 FROM {$wpdb->prefix}optibehavior_sessions s
			 WHERE s.start_time BETWEEN %s AND %s
			 GROUP BY s.referrer, s.utm_source, s.utm_medium, s.entry_page",
			$start_date, $end_date
		) );

		$agg = array();

		// Known classifiers
		$search_map = array(
			'google.' => 'Google', 'bing.com' => 'Bing', 'duckduckgo.com' => 'DuckDuckGo',
			'yahoo.' => 'Yahoo', 'yandex.' => 'Yandex', 'baidu.' => 'Baidu', 'naver.com' => 'Naver',
			'ecosia.org' => 'Ecosia', 'startpage.com' => 'Startpage', 'qwant.com' => 'Qwant'
		);
		$social_map = array(
			'facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'instagram.com' => 'Instagram',
			'twitter.com' => 'Twitter/X', 'x.com' => 'Twitter/X', 't.co' => 'Twitter/X',
			'linkedin.com' => 'LinkedIn', 'pinterest.' => 'Pinterest', 'reddit.com' => 'Reddit',
			'tiktok.com' => 'TikTok', 'snapchat.com' => 'Snapchat', 'youtube.com' => 'YouTube'
		);
		$paid_click_ids = array('gclid','msclkid','fbclid','twclid','ttclid','yclid','gbraid','wbraid','mc_eid');

		foreach ( (array)$rows as $r ) {
			$ref = is_string($r->raw_ref) ? trim($r->raw_ref) : '';
			$utm = is_string($r->raw_utm) ? trim($r->raw_utm) : '';
			$med = is_string($r->raw_med) ? trim($r->raw_med) : '';
			$entry = is_string($r->entry_url) ? trim($r->entry_url) : '';
			$host = '';
			if ($ref !== '') { $host = wp_parse_url($ref, PHP_URL_HOST) ?: ''; }
			// Same-site referrer => direct
			if ($host && $site_host && stripos($host, $site_host) !== false) { $host = ''; }

			// Inspect entry_page query for click IDs and UTM
			$qs = $entry ? wp_parse_url($entry, PHP_URL_QUERY) : '';
			$params = array();
			if ($qs) { parse_str($qs, $params); }
			$has_click_id = false;
			foreach ($paid_click_ids as $cid) { if (!empty($params[$cid])) { $has_click_id = true; break; } }

			$label = 'Direct / None';

			if ($host !== '') {
				// Classify by known search/social domains first
				$classified = false;
				foreach ($search_map as $needle => $name) { if (stripos($host, $needle) !== false) { $label = $name; $classified = true; break; } }
				if (!$classified) {
					foreach ($social_map as $needle => $name) { if (stripos($host, $needle) !== false) { $label = $name; $classified = true; break; } }
				}
				if (!$classified) { $label = $host; }
			} else {
				// No referrer; check click IDs and UTM
				if ($has_click_id) {
					if (!empty($params['gclid']))      { $label = 'Google Ads'; }
					elseif (!empty($params['msclkid'])) { $label = 'Microsoft Ads'; }
					elseif (!empty($params['fbclid']))  { $label = 'Facebook Ads'; }
					elseif (!empty($params['twclid']))  { $label = 'Twitter Ads'; }
					elseif (!empty($params['ttclid']))  { $label = 'TikTok Ads'; }
					else { $label = 'Paid Ads'; }
				} elseif ($utm !== '' || $med !== '') {
					// Prefer utm_source; fall back to utm_medium to categorize
					$src = $utm !== '' ? $utm : $med;
					// normalize some common values
					$src_l = strtolower($src);
					if (in_array($src_l, array('cpc','ppc','paid','paid_search'))) { $label = 'Paid Search'; }
					elseif (in_array($src_l, array('email','newsletter'))) { $label = 'Email'; }
					elseif (in_array($src_l, array('social','social_media'))) { $label = 'Social'; }
					else { $label = $src; }
				} else {
					$label = 'Direct / None';
				}
			}

			$agg[$label] = ($agg[$label] ?? 0) + intval($r->cnt);
		}

		arsort($agg);
		$out = array();
		foreach ( array_slice(array_keys($agg), 0, 10) as $k ) {
			// Extract domain for favicon
			$domain = '';
			$favicon_url = '';

			// Try to extract domain from referrer label
			if ( $k !== 'Direct / None' && $k !== 'Paid Ads' && $k !== 'Paid Search' && $k !== 'Email' && $k !== 'Social' ) {
				// Check if it's a known service (e.g., "Google", "Facebook")
				$known_domains = array(
					'Google' => 'google.com',
					'Bing' => 'bing.com',
					'DuckDuckGo' => 'duckduckgo.com',
					'Yahoo' => 'yahoo.com',
					'Yandex' => 'yandex.com',
					'Baidu' => 'baidu.com',
					'Naver' => 'naver.com',
					'Ecosia' => 'ecosia.org',
					'Startpage' => 'startpage.com',
					'Qwant' => 'qwant.com',
					'Facebook' => 'facebook.com',
					'Instagram' => 'instagram.com',
					'Twitter/X' => 'twitter.com',
					'LinkedIn' => 'linkedin.com',
					'Pinterest' => 'pinterest.com',
					'Reddit' => 'reddit.com',
					'TikTok' => 'tiktok.com',
					'Snapchat' => 'snapchat.com',
					'YouTube' => 'youtube.com',
					'Google Ads' => 'google.com',
					'Microsoft Ads' => 'bing.com',
					'Facebook Ads' => 'facebook.com',
					'Twitter Ads' => 'twitter.com',
					'TikTok Ads' => 'tiktok.com',
				);

				if ( isset( $known_domains[ $k ] ) ) {
					$domain = $known_domains[ $k ];
				} else {
					// It's a domain or subdomain (e.g., "api.pfbaza.website")
					// Extract main domain for favicon (api.pfbaza.website -> pfbaza.website)
					$domain = $this->extract_main_domain( $k );
				}

				// Build favicon URL using the main domain
				if ( $domain ) {
					$favicon_url = 'https://' . $domain . '/favicon.ico';
				}
			}

			$out[] = array(
				'referrer' => $k,
				'count' => intval($agg[$k]),
				'domain' => $domain,
				'favicon_url' => $favicon_url
			);
		}
		return $out;
	}

	/**
	 * Get operating systems data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @return array
	 */
	private function get_operating_systems_data( $start_date, $end_date ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery -- Static LIKE patterns with no user input
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CASE
					WHEN v.os IS NULL OR TRIM(v.os) = '' THEN NULL
					WHEN LOWER(TRIM(v.os)) IN ('unknown','undefined','other','') THEN NULL
					WHEN LOWER(TRIM(v.os)) IN ('mac os','macos','os x','mac os x','macintosh') OR LOWER(TRIM(v.os)) LIKE 'mac%%' THEN 'macOS'
					WHEN LOWER(TRIM(v.os)) IN ('ios','iphone os','ipados') OR LOWER(TRIM(v.os)) LIKE 'ios%%' THEN 'iOS'
					WHEN LOWER(TRIM(v.os)) LIKE 'windows%%' OR LOWER(TRIM(v.os)) LIKE 'win %%' OR LOWER(TRIM(v.os)) LIKE 'win10%%' OR LOWER(TRIM(v.os)) LIKE 'win11%%' THEN 'Windows'
					WHEN LOWER(TRIM(v.os)) LIKE 'android%%' THEN 'Android'
					WHEN LOWER(TRIM(v.os)) IN ('ubuntu','debian','fedora','centos','red hat','suse','freebsd','openbsd','netbsd') OR LOWER(TRIM(v.os)) LIKE 'linux%%' THEN 'Linux'
					WHEN LOWER(TRIM(v.os)) IN ('chromeos','chrome os','cros') THEN 'Chrome OS'
					ELSE NULL
				END AS os,
				COUNT(DISTINCT s.id) AS count
			FROM {$wpdb->prefix}optibehavior_sessions s
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			WHERE s.start_time BETWEEN %s AND %s
			GROUP BY os
			HAVING os IS NOT NULL
			ORDER BY count DESC
			LIMIT 10",
			$start_date,
			$end_date
		) );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery

		// Process results and filter out Unknown/NULL entries completely
		$map = array();
		foreach ( $results as $row ) {
			$label = isset( $row->os ) ? trim( (string) $row->os ) : '';
			// Skip empty, null, or unknown entries completely
			if ( $label === '' || $label === 'Unknown' || $label === 'NULL' ) {
				continue;
			}
			if ( ! isset( $map[ $label ] ) ) { $map[ $label ] = 0; }
			$map[ $label ] += intval( $row->count );
		}
		$data = array();
		foreach ( $map as $label => $count ) {
			$data[] = array( 'os' => $label, 'count' => $count );
		}

		return $data;
	}



	/**
	 * Get active visitors
	 *
	 * @return int
	 */
	private function get_active_visitors() {
		global $wpdb;

		// Consider visitors active if they had activity in the last 10 minutes
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 600 );

		// Get active visitors with their details
		// Use a subquery to get the LATEST pageview for each session
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT
				s.id as session_id,
				s.visitor_id,
				s.entry_page,
				s.start_time,
				s.end_time,
				s.ip AS ip,
				COALESCE(NULLIF(TRIM(v.country),''), 'UN') AS country,
				v.country_name,
				v.device_type,
				COALESCE(latest_pv.url, s.entry_page) as current_page,
				COALESCE(latest_pv.title, p.title, 'Unknown Page') as page_title,
				COALESCE(latest_pv.view_time, s.end_time, s.start_time) as last_activity
			FROM {$wpdb->prefix}optibehavior_sessions s
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			LEFT JOIN (
				SELECT pv1.session_id, pv1.url, pv1.title, pv1.view_time
				FROM {$wpdb->prefix}optibehavior_pageviews pv1
				INNER JOIN (
					SELECT session_id, MAX(view_time) as max_view_time
					FROM {$wpdb->prefix}optibehavior_pageviews
					GROUP BY session_id
				) pv2 ON pv1.session_id = pv2.session_id AND pv1.view_time = pv2.max_view_time
			) latest_pv ON s.id = latest_pv.session_id
			LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON p.url = s.entry_page OR p.url2 = s.entry_page
			WHERE COALESCE(latest_pv.view_time, s.end_time, s.start_time) > %s
			ORDER BY last_activity DESC
			LIMIT 20",
			$cutoff
		) );

		// Generate flag emoji dynamically from ISO country code (fallback to globe)
		// This avoids missing flags like ZA (South Africa), etc.
		$country_flag = function(string $code) {
			$code = strtoupper(trim($code));
			if (preg_match('/^[A-Z]{2}$/', $code)) {
				$base = 127397; // regional indicator base
				$chars = str_split($code);
				$emoji = '';
				foreach ($chars as $ch) { $emoji .= mb_convert_encoding('&#' . ($base + ord($ch)) . ';', 'UTF-8', 'HTML-ENTITIES'); }
				return $emoji;
			}
			return '🌍';
		};

		$visitors = array();
		foreach ( $results as $row ) {
			$last_activity = strtotime($row->end_time ?: $row->start_time);
			$time_ago = $this->time_ago($last_activity);

			// Get page title with proper fallback logic
			$page_title = $row->page_title;
			$current_page = (string) $row->current_page;

			// If we still have "Unknown Page", try to extract a meaningful title from the URL
			if ( empty( $page_title ) || $page_title === 'Unknown Page' ) {
				if ( ! empty( $current_page ) ) {
					// Parse the URL to get a readable title
					$parsed_url = wp_parse_url( $current_page );
					$path = isset( $parsed_url['path'] ) ? trim( $parsed_url['path'], '/' ) : '';

					if ( empty( $path ) ) {
						$page_title = 'Homepage';
					} else {
						// Get the last segment of the path
						$segments = explode( '/', $path );
						$last_segment = end( $segments );

						// Convert slug to readable title
						$page_title = ucwords( str_replace( array( '-', '_' ), ' ', $last_segment ) );

						// If still empty, use a generic title
						if ( empty( $page_title ) ) {
							$page_title = 'Page';
						}
					}
				} else {
					$page_title = 'Unknown Page';
				}
			}

			$country_code = strtoupper($row->country ?: 'UN');
			$country_name = $row->country_name ?: ($country_code !== 'UN' ? $this->get_country_name($country_code) : 'Unknown');
			$visitors[] = array(
				'session_id'   => $row->session_id,
				'country'      => $country_name,
				'country_code' => $country_code,
				'flag'         => $country_flag($country_code),
				'page_title'   => $page_title,
				'current_url'  => $current_page,
				'visited_at'   => date_i18n('j-M H:i', $last_activity),
				'time_ago'     => $time_ago,
				'ip'           => (string) ($row->ip ?? ''),
				'device_type'  => $row->device_type ?: 'Desktop'
			);
		}

		return $visitors;
	}

	/**
	 * Get time ago string
	 */
	private function time_ago($timestamp) {
		$time_diff = time() - $timestamp;

		if ($time_diff < 60) {
			return 'just now';
		} elseif ($time_diff < 3600) {
			$minutes = floor($time_diff / 60);
			return $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
		} elseif ($time_diff < 86400) {
			$hours = floor($time_diff / 3600);
			return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
		} else {
			$days = floor($time_diff / 86400);
			return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
		}
	}

	/**
	 * Get country name from country code
	 */
	private function get_country_name($country_code) {
		$country_code = strtoupper(trim((string)$country_code));
		$countries = array('AF'=>'Afghanistan','AX'=>'Åland Islands','AL'=>'Albania','DZ'=>'Algeria','AS'=>'American Samoa','AD'=>'Andorra','AO'=>'Angola','AI'=>'Anguilla','AQ'=>'Antarctica','AG'=>'Antigua and Barbuda','AR'=>'Argentina','AM'=>'Armenia','AW'=>'Aruba','AU'=>'Australia','AT'=>'Austria','AZ'=>'Azerbaijan','BS'=>'Bahamas','BH'=>'Bahrain','BD'=>'Bangladesh','BB'=>'Barbados','BY'=>'Belarus','BE'=>'Belgium','BZ'=>'Belize','BJ'=>'Benin','BM'=>'Bermuda','BT'=>'Bhutan','BO'=>'Bolivia','BQ'=>'Bonaire, Sint Eustatius and Saba','BA'=>'Bosnia and Herzegovina','BW'=>'Botswana','BV'=>'Bouvet Island','BR'=>'Brazil','IO'=>'British Indian Ocean Territory','BN'=>'Brunei','BG'=>'Bulgaria','BF'=>'Burkina Faso','BI'=>'Burundi','CV'=>'Cabo Verde','KH'=>'Cambodia','CM'=>'Cameroon','CA'=>'Canada','KY'=>'Cayman Islands','CF'=>'Central African Republic','TD'=>'Chad','CL'=>'Chile','CN'=>'China','CX'=>'Christmas Island','CC'=>'Cocos (Keeling) Islands','CO'=>'Colombia','KM'=>'Comoros','CG'=>'Congo','CD'=>'Congo, Democratic Republic of the','CK'=>'Cook Islands','CR'=>'Costa Rica','CI'=>'Côte d’Ivoire','HR'=>'Croatia','CU'=>'Cuba','CW'=>'Curaçao','CY'=>'Cyprus','CZ'=>'Czech Republic','DK'=>'Denmark','DJ'=>'Djibouti','DM'=>'Dominica','DO'=>'Dominican Republic','EC'=>'Ecuador','EG'=>'Egypt','SV'=>'El Salvador','GQ'=>'Equatorial Guinea','ER'=>'Eritrea','EE'=>'Estonia','SZ'=>'Eswatini','ET'=>'Ethiopia','FK'=>'Falkland Islands','FO'=>'Faroe Islands','FJ'=>'Fiji','FI'=>'Finland','FR'=>'France','GF'=>'French Guiana','PF'=>'French Polynesia','TF'=>'French Southern Territories','GA'=>'Gabon','GM'=>'Gambia','GE'=>'Georgia','DE'=>'Germany','GH'=>'Ghana','GI'=>'Gibraltar','GR'=>'Greece','GL'=>'Greenland','GD'=>'Grenada','GP'=>'Guadeloupe','GU'=>'Guam','GT'=>'Guatemala','GG'=>'Guernsey','GN'=>'Guinea','GW'=>'Guinea-Bissau','GY'=>'Guyana','HT'=>'Haiti','HM'=>'Heard Island and McDonald Islands','VA'=>'Holy See','HN'=>'Honduras','HK'=>'Hong Kong','HU'=>'Hungary','IS'=>'Iceland','IN'=>'India','ID'=>'Indonesia','IR'=>'Iran','IQ'=>'Iraq','IE'=>'Ireland','IM'=>'Isle of Man','IL'=>'Israel','IT'=>'Italy','JM'=>'Jamaica','JP'=>'Japan','JE'=>'Jersey','JO'=>'Jordan','KZ'=>'Kazakhstan','KE'=>'Kenya','KI'=>'Kiribati','KP'=>'North Korea','KR'=>'South Korea','KW'=>'Kuwait','KG'=>'Kyrgyzstan','LA'=>'Laos','LV'=>'Latvia','LB'=>'Lebanon','LS'=>'Lesotho','LR'=>'Liberia','LY'=>'Libya','LI'=>'Liechtenstein','LT'=>'Lithuania','LU'=>'Luxembourg','MO'=>'Macao','MG'=>'Madagascar','MW'=>'Malawi','MY'=>'Malaysia','MV'=>'Maldives','ML'=>'Mali','MT'=>'Malta','MH'=>'Marshall Islands','MQ'=>'Martinique','MR'=>'Mauritania','MU'=>'Mauritius','YT'=>'Mayotte','MX'=>'Mexico','FM'=>'Micronesia','MD'=>'Moldova','MC'=>'Monaco','MN'=>'Mongolia','ME'=>'Montenegro','MS'=>'Montserrat','MA'=>'Morocco','MZ'=>'Mozambique','MM'=>'Myanmar','NA'=>'Namibia','NR'=>'Nauru','NP'=>'Nepal','NL'=>'Netherlands','NC'=>'New Caledonia','NZ'=>'New Zealand','NI'=>'Nicaragua','NE'=>'Niger','NG'=>'Nigeria','NU'=>'Niue','NF'=>'Norfolk Island','MK'=>'North Macedonia','MP'=>'Northern Mariana Islands','NO'=>'Norway','OM'=>'Oman','PK'=>'Pakistan','PW'=>'Palau','PS'=>'Palestine, State of','PA'=>'Panama','PG'=>'Papua New Guinea','PY'=>'Paraguay','PE'=>'Peru','PH'=>'Philippines','PN'=>'Pitcairn','PL'=>'Poland','PT'=>'Portugal','PR'=>'Puerto Rico','QA'=>'Qatar','RE'=>'Réunion','RO'=>'Romania','RU'=>'Russia','RW'=>'Rwanda','BL'=>'Saint Barthélemy','SH'=>'Saint Helena, Ascension and Tristan da Cunha','KN'=>'Saint Kitts and Nevis','LC'=>'Saint Lucia','MF'=>'Saint Martin','PM'=>'Saint Pierre and Miquelon','VC'=>'Saint Vincent and the Grenadines','WS'=>'Samoa','SM'=>'San Marino','ST'=>'São Tomé and Príncipe','SA'=>'Saudi Arabia','SN'=>'Senegal','RS'=>'Serbia','SC'=>'Seychelles','SL'=>'Sierra Leone','SG'=>'Singapore','SX'=>'Sint Maarten','SK'=>'Slovakia','SI'=>'Slovenia','SB'=>'Solomon Islands','SO'=>'Somalia','ZA'=>'South Africa','GS'=>'South Georgia and the South Sandwich Islands','SS'=>'South Sudan','ES'=>'Spain','LK'=>'Sri Lanka','SD'=>'Sudan','SR'=>'Suriname','SJ'=>'Svalbard and Jan Mayen','SE'=>'Sweden','CH'=>'Switzerland','SY'=>'Syria','TW'=>'Taiwan','TJ'=>'Tajikistan','TZ'=>'Tanzania','TH'=>'Thailand','TL'=>'Timor-Leste','TG'=>'Togo','TK'=>'Tokelau','TO'=>'Tonga','TT'=>'Trinidad and Tobago','TN'=>'Tunisia','TR'=>'Türkiye','TM'=>'Turkmenistan','TC'=>'Turks and Caicos Islands','TV'=>'Tuvalu','UG'=>'Uganda','UA'=>'Ukraine','AE'=>'United Arab Emirates','GB'=>'United Kingdom','US'=>'United States','UM'=>'U.S. Outlying Islands','UY'=>'Uruguay','UZ'=>'Uzbekistan','VU'=>'Vanuatu','VE'=>'Venezuela','VN'=>'Vietnam','VG'=>'British Virgin Islands','VI'=>'U.S. Virgin Islands','WF'=>'Wallis and Futuna','EH'=>'Western Sahara','YE'=>'Yemen','ZM'=>'Zambia','ZW'=>'Zimbabwe');

		// Fallback: if code not in map, show the code itself (never "Unknown")
		return $countries[$country_code] ?? ($country_code ?: 'Other');
	}

	/**
	 * Get recent sessions
	 *
	 * @param int $limit Number of sessions to return.
	 * @return array
	 */
	private function get_recent_sessions( $limit = 10 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				s.id,
				s.start_time,
				s.entry_page,
				v.device_type,
				v.country_name
			FROM {$wpdb->prefix}optibehavior_sessions s
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			ORDER BY s.start_time DESC
			LIMIT %d",
			$limit
		) );

		$data = array();
		foreach ( $results as $row ) {
			$data[] = array(
				'id' => $row->id,
				'start_time' => $row->start_time,
				'entry_page' => $row->entry_page,
				'device_type' => $row->device_type,
				'country_name' => $row->country_name,
			);
		}

		return $data;
	}

	/**
	 * Get funnel data
	 *
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_funnel_data( $date_range ) {
		// Placeholder for funnel analysis
		return array(
			'steps' => array(),
			'conversion_rate' => 0,
		);
	}

	/**
	 * Get user journey data
	 *
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_user_journey_data( $date_range ) {
		// Placeholder for user journey analysis
		return array(
			'paths' => array(),
			'common_flows' => array(),
		);
	}

	/**
	 * Get conversion data
	 *
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_conversion_data( $date_range ) {
		// Placeholder for conversion analysis
		return array(
			'goals' => array(),
			'conversion_rate' => 0,
		);
	}

	/**
	 * Get retention data
	 *
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_retention_data( $date_range ) {
		// Placeholder for retention analysis
		return array(
			'cohorts' => array(),
			'retention_rate' => 0,
		);
	}

	/**
	 * Get overview analytics
	 *
	 * @param array $date_range Date range.
	 * @return array
	 */
	private function get_overview_analytics( $date_range ) {
		return array(
			'summary' => $this->get_dashboard_data( 'last30days' ),
			'trends' => array(),
		);
	}

	/**
	 * Get modern CSS styles for sessions page
	 */
	private function get_sessions_modern_css() {
		return '';
	}

	/**
	 * Get modern CSS styles for heatmaps page
	 */
	private function get_heatmaps_modern_css() {
		return '';
	}

	/**
	 * Render modern settings page
	 */
	public function render_settings() {
		return $this->render_settings_impl();
	}

	/**
	 * Render settings page header
	 */
	private function render_settings_header() {
		return $this->render_settings_header_impl();
	}

	/**
	 * Render settings content
	 */
	private function render_settings_content($settings) {
		return $this->render_settings_content_impl($settings);
	}

	/**
	 * Get current settings from database
	 */
	private function get_current_settings() {
		return $this->get_current_settings_impl();
	}

	/**
	 * Handle settings form submission
	 */
	private function delete_all_analytics_data() {
		return $this->delete_all_analytics_data_impl();
	}

	private function delete_logs_in_date_range($start, $end){
		return $this->delete_logs_in_date_range_impl($start, $end);
	}

	private function export_analytics_csv(){
		return $this->export_analytics_csv_impl();
	}

	private function export_analytics_sql(){
		return $this->export_analytics_sql_impl();
	}

	private function handle_settings_save() {
		return $this->handle_settings_save_impl();
	}

	/**
	 * Get CSS styles for settings page
	 */
	private function get_settings_styles() {
		return '';
	}

	/**
	 * Get settings scripts
	 *
	 * NOTE: JavaScript code has been moved to external file: assets/js/settings.js
	 * The external file is enqueued in includes/trait-opti-behavior-assets.php (lines 109-125)
	 */
	private function get_settings_scripts() {
		// All JavaScript code has been moved to assets/js/settings.js

		return "";
	}

	/**
	 * Get dashboard styles
	 */
	private function get_dashboard_styles() {
		return '';
	}

	/**
	 * Get dashboard scripts
	 *
	 * NOTE: JavaScript code has been moved to external file: assets/js/dashboard.js
	 * The external file is enqueued in includes/trait-opti-behavior-assets.php
	 * Dashboard data is passed via wp_add_inline_script() at line 290-293
	 */
	private function get_dashboard_scripts($dashboard_data) {
		// All JavaScript code has been moved to assets/js/dashboard.js
		return "";
	}

	/**
	 * Get heatmaps page scripts
	 *
	 * NOTE: JavaScript code has been moved to external file: assets/js/heatmaps.js
	 * The external file is enqueued in includes/trait-opti-behavior-assets.php (lines 87-94)
	 */
	private function get_heatmaps_page_scripts() {
		// All JavaScript code has been moved to assets/js/heatmaps.js
		return "";
	}

	/**
	 * Get mobile simulator script for heatmap viewer
	 *
	 * NOTE: JavaScript code has been moved to external file: assets/js/mobile-simulator.js
	 * The external file is enqueued in includes/trait-opti-behavior-assets.php (lines 79-86)
	 */
	private function get_mobile_simulator_script() {
		// All JavaScript code has been moved to assets/js/mobile-simulator.js
		return "";
	}

		/**
		 * Conditionally ensure helpful DB indexes for performance, at most once per day
		 */
		public function maybe_ensure_db_indexes(){
			return $this->maybe_ensure_db_indexes_impl();
		}

		/**
		 * Create missing DB indexes used by dashboard queries
		 */
		private function ensure_db_indexes(){
			return $this->ensure_db_indexes_impl();
		}

		/**
		 * Conditionally backfill referrers (utm_source) from entry_page for recent sessions
		 * Runs at most once per day and only for admins
		 */
		public function maybe_backfill_referrers(){
			return $this->maybe_backfill_referrers_impl();
		}

		private function backfill_referrers_from_entry_page($days = 30, $limit = 2000){
			return $this->backfill_referrers_from_entry_page_impl($days, $limit);
		}

		/**
		 * AJAX handler: Cleanup recordings by date
		 */
		public function ajax_cleanup_by_date() {
			return $this->ajax_cleanup_by_date_impl();
		}

		/**
		 * AJAX handler: Cleanup recordings by duration
		 */
		public function ajax_cleanup_by_duration() {
			return $this->ajax_cleanup_by_duration_impl();
		}

		/**
		 * AJAX handler: Cleanup orphaned recording files
		 */
		public function ajax_cleanup_orphaned() {
			return $this->ajax_cleanup_orphaned_files_impl();
		}

		/**
		 * AJAX handler to get debug log contents
		 */
		public function ajax_get_debug_log() {
			// Verify nonce
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'opti_behavior_view_log' ) ) {
				wp_send_json_error( 'Security check failed' );
			}

			// Check permissions
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( 'Insufficient permissions' );
			}

			$debug_manager = $this->heatmap->get_debug_manager();
			$log_contents = $debug_manager->get_log_contents( 500 ); // Last 500 lines

			wp_send_json_success( array( 'log_content' => $log_contents ) );
		}

		/**
		 * Handle debug log download
		 */
		public function handle_debug_log_download() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET parameter check for download action (permission check follows)
			// Check if download is requested
			if ( ! isset( $_GET['opti_behavior_download_log'] ) ) {
				return;
			}

			// Check permissions
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( 'Insufficient permissions' );
			}

			// Check we're on the settings page
			if ( ! isset( $_GET['page'] ) || sanitize_text_field( wp_unslash( $_GET['page'] ) ) !== 'opti-behavior-settings' ) {
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				return;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			$debug_manager = $this->heatmap->get_debug_manager();
			$log_file = $debug_manager->get_log_file_path();

			if ( ! file_exists( $log_file ) ) {
				wp_die( 'Log file not found' );
			}

			// Set headers for download
			header( 'Content-Type: text/plain' );
			header( 'Content-Disposition: attachment; filename="opti-behavior-heatmap-debug-' . gmdate( 'Y-m-d-H-i-s' ) . '.log"' );
			header( 'Content-Length: ' . filesize( $log_file ) );

			// Output file contents using WP_Filesystem
			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- File output for download
			echo $wp_filesystem->get_contents( $log_file );
			exit;
		}

}
