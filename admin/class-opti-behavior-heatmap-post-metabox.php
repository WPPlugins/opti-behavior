<?php
/**
 * Post Metabox Class
 *
 * Handles the heatmap analytics meta box on post/page edit screens.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Post Metabox Class
 *
 * Provides analytics meta box for post/page editor screens.
 *
 * @since 1.0.0
 */
class Opti_Behavior_Heatmap_Post_Metabox {

	/**
	 * Core instance.
	 *
	 * @since 1.0.0
	 * @var Opti_Behavior_Heatmap_Core
	 */
	private $core;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param Opti_Behavior_Heatmap_Core $core Core instance.
	 */
	public function __construct( $core ) {
		$this->core = $core;
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 *
	 * @since 1.0.0
	 */
	private function init_hooks() {
		add_action( 'add_meta_boxes', array( $this, 'add_editor_analytics_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_metabox_assets' ) );
		add_action( 'wp_ajax_optibehavior_post_analytics', array( $this, 'ajax_post_analytics' ) );
		add_action( 'wp_ajax_optibehavior_post_timeseries', array( $this, 'ajax_post_timeseries' ) );
		add_action( 'wp_ajax_optibehavior_post_referrers', array( $this, 'ajax_post_referrers' ) );
		add_action( 'wp_ajax_optibehavior_post_outbound_clicks', array( $this, 'ajax_post_outbound_clicks' ) );
	}

	/**
	 * Register heatmap analytics meta box.
	 *
	 * @since 1.0.0
	 */
	public function add_editor_analytics_box() {
		if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		add_meta_box(
			'optibehavior_editor_analytics',
			'<i data-lucide="flame" style="width:16px;height:16px;vertical-align:middle;margin-right:4px;"></i>' . __( 'Heatmap Analytics', 'opti-behavior' ),
			array( $this, 'render_editor_analytics_box' ),
			array( 'post', 'page' ),
			'normal',
			'default'
		);
	}

	/**
	 * Enqueue metabox assets.
	 *
	 * @since 1.0.0
	 * @global WP_Post $post Current post object.
	 * @param string   $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_metabox_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		global $post;
		if ( ! $post ) {
			return;
		}

		// Enqueue Lucide Icons (bundled locally, MIT licensed)
		wp_enqueue_script(
			'lucide-icons',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/lucide.min.js',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION,
			true
		);

		// Initialize Lucide Icons after page load
		wp_add_inline_script(
			'lucide-icons',
			'document.addEventListener("DOMContentLoaded", function() {
				if (typeof lucide !== "undefined") {
					lucide.createIcons();
				}
			});'
		);

		wp_enqueue_script(
			'chart-js',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/chart.umd.min.js',
			array(),
			'4.4.0',
			true
		);

		wp_enqueue_script(
			'opti-behavior-metabox-analytics',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/metabox-analytics.js',
			array( 'chart-js', 'jquery' ),
			OPTI_BEHAVIOR_HEATMAP_VERSION,
			true
		);

		// Localize script data for metabox analytics
		$nonce = wp_create_nonce( 'optibehavior_post_analytics_' . $post->ID );
		wp_localize_script(
			'opti-behavior-metabox-analytics',
			'optiBehaviorMetaboxData',
			array(
				'postId'   => $post->ID,
				'nonce'    => $nonce,
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'postDate' => get_the_date( 'c', $post->ID ),
				'i18n'     => array(
					'desktop' => __( 'Desktop', 'opti-behavior' ),
					'mobile'  => __( 'Mobile', 'opti-behavior' ),
				),
			)
		);

		// Enqueue metabox styles from external file
		wp_enqueue_style(
			'opti-behavior-metabox',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'css/metabox.css',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION
		);
	}

	/**
	 * Get metabox styles
	 *
	 * NOTE: CSS code has been moved to external file: assets/css/metabox.css
	 * The external file is enqueued in this class (lines 118-123)
	 */
	private function get_metabox_styles() {
		// All CSS code has been moved to assets/css/metabox.css
		// Returning empty string - the external file handles all metabox styling
		return '';
	}

	/**
	 * Render the meta box UI (loads data via AJAX)
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_editor_analytics_box( $post ) {
		$nonce = wp_create_nonce( 'optibehavior_post_analytics_' . $post->ID );
		?>
		<!-- Note: Metabox styles are loaded from external file: assets/css/metabox.css -->
		<!-- 3-Column Analytics Layout -->
		<div class="optibehavior-analytics-container" data-post-id="<?php echo esc_attr( $post->ID ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<div class="optibehavior-analytics-grid">
				<!-- Column 1: Entry Sources -->
				<div class="optibehavior-analytics-column optibehavior-entry-column">
					<div class="optibehavior-column-header">
						<div class="optibehavior-column-icon"><i data-lucide="link" style="width:18px;height:18px;"></i></div>
						<h3 class="optibehavior-column-title"><?php echo esc_html__( 'Entry Sources', 'opti-behavior' ); ?></h3>
						<div class="optibehavior-column-subtitle"><?php echo esc_html__( 'How visitors arrive', 'opti-behavior' ); ?></div>
					</div>
					<div class="optibehavior-column-content">
						<div id="optibehavior-referrers-content">
							<div id="optibehavior-referrers-loading" class="optibehavior-loading"><?php echo esc_html__( 'Loading referrer data...', 'opti-behavior' ); ?></div>
							<div id="optibehavior-referrers-list" class="optibehavior-scroll-area"></div>
							<div id="optibehavior-referrers-empty" class="optibehavior-empty"><?php echo esc_html__( 'No referrer data available for this page.', 'opti-behavior' ); ?></div>
						</div>
					</div>
				</div>

				<!-- Column 2: Visitor Behavior -->
				<div class="optibehavior-analytics-column optibehavior-behavior-column">
					<div class="optibehavior-column-header">
						<div class="optibehavior-column-icon"><i data-lucide="bar-chart-3" style="width:18px;height:18px;"></i></div>
						<h3 class="optibehavior-column-title"><?php echo esc_html__( 'Visitor Behavior', 'opti-behavior' ); ?></h3>
						<div class="optibehavior-column-subtitle"><?php echo esc_html__( 'On-page analytics', 'opti-behavior' ); ?></div>
					</div>
					<div class="optibehavior-column-content">
						<div class="optibehavior-behavior-stats">
							<div class="optibehavior-behavior-stat">
								<div class="optibehavior-behavior-label"><?php echo esc_html__( 'Avg Time on Page', 'opti-behavior' ); ?></div>
								<div class="optibehavior-behavior-value" id="optibehavior-avg">—</div>
							</div>
							<div class="optibehavior-behavior-stat">
								<div class="optibehavior-behavior-label"><?php echo esc_html__( 'Total Interactions', 'opti-behavior' ); ?></div>
								<div class="optibehavior-behavior-value" id="optibehavior-int">—</div>
							</div>
							<div class="optibehavior-behavior-stat">
								<div class="optibehavior-behavior-label"><?php echo esc_html__( 'Device Split', 'opti-behavior' ); ?></div>
								<div class="optibehavior-behavior-value" id="optibehavior-split">—</div>
							</div>
							<div class="optibehavior-behavior-stat">
								<div class="optibehavior-behavior-label"><?php echo esc_html__( 'Last Updated', 'opti-behavior' ); ?></div>
								<div class="optibehavior-behavior-value" id="optibehavior-upd">—</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Column 3: Exit Behavior -->
				<div class="optibehavior-analytics-column optibehavior-exit-column">
					<div class="optibehavior-column-header">
						<div class="optibehavior-column-icon"><i data-lucide="external-link" style="width:18px;height:18px;"></i></div>
						<h3 class="optibehavior-column-title"><?php echo esc_html__( 'Exit Behavior', 'opti-behavior' ); ?></h3>
						<div class="optibehavior-column-subtitle"><?php echo esc_html__( 'Where visitors go', 'opti-behavior' ); ?></div>
					</div>
					<div class="optibehavior-column-content">
						<div id="optibehavior-outbound-content">
							<div id="optibehavior-outbound-loading" class="optibehavior-loading"><?php echo esc_html__( 'Loading outbound click data...', 'opti-behavior' ); ?></div>
							<div id="optibehavior-outbound-list" class="optibehavior-scroll-area"></div>
							<div id="optibehavior-outbound-empty" class="optibehavior-empty"><?php echo esc_html__( 'No outbound clicks recorded for this page.', 'opti-behavior' ); ?></div>
						</div>
					</div>
				</div>
			</div>

			<!-- Controls Row -->
			<div class="optibehavior-controls-row">
				<div class="optibehavior-heatmap-controls">
					<div class="optibehavior-heatmap-links">
						<a id="optibehavior-view-pc" class="optibehavior-heatmap-link" target="_blank"><i data-lucide="monitor" style="width:16px;height:16px;vertical-align:middle;"></i> <span><?php echo esc_html__( 'PC', 'opti-behavior' ); ?></span></a>
						<a id="optibehavior-view-mob" class="optibehavior-heatmap-link" target="_blank"><i data-lucide="smartphone" style="width:16px;height:16px;vertical-align:middle;"></i> <span><?php echo esc_html__( 'Mobile', 'opti-behavior' ); ?></span></a>
					</div>
					<div class="optibehavior-time-filters">
						<a data-range="24h" class="optibehavior-time-filter active"><?php echo esc_html__( 'Last 24 Hours', 'opti-behavior' ); ?></a>
						<a data-range="7d" class="optibehavior-time-filter"><?php echo esc_html__( 'Last 7 Days', 'opti-behavior' ); ?></a>
						<a data-range="30d" class="optibehavior-time-filter"><?php echo esc_html__( 'Last 30 Days', 'opti-behavior' ); ?></a>
						<a data-range="90d" class="optibehavior-time-filter"><?php echo esc_html__( 'Last 3 Months', 'opti-behavior' ); ?></a>
						<a data-range="all" class="optibehavior-time-filter"><?php echo esc_html__( 'All Time', 'opti-behavior' ); ?></a>
					</div>
				</div>
				<canvas id="optibehavior-chart" height="110"></canvas>
				<div id="optibehavior-empty" class="optibehavior-empty"><?php echo esc_html__( 'No heatmap data yet for this page.', 'opti-behavior' ); ?></div>
			</div>
		</div>
		<?php
		// Note: Metabox analytics script is now properly enqueued via wp_enqueue_script() in enqueue_metabox_assets() method
		// Script data is localized via wp_localize_script() in enqueue_metabox_assets() method
	}

	/**
	 * AJAX handler for editor analytics box
	 */
	public function ajax_post_analytics() {
		if ( ! isset( $_POST['post_id'] ) ) {
			wp_send_json_error();
		}

		$post_id = intval( $_POST['post_id'] );
		check_ajax_referer( 'optibehavior_post_analytics_' . $post_id, 'nonce' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error();
		}

		global $wpdb;
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			wp_send_json_error();
		}

		// Get PC clicks
		$pc = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events e JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id WHERE e.event=16 AND (p.url=%s OR p.url LIKE %s)",
			$url, $url . '%' ) ) );

		// Get mobile clicks
		$mb = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events e JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id WHERE e.event=17 AND (p.url=%s OR p.url LIKE %s)",
			$url, $url . '%' ) ) );

		$total = $pc + $mb;

		// Get average time on page - try multiple approaches
		$avg_time = 0;

		// First try: get directly from pageviews table where time_on_page > 0 (most accurate)
		$avg_time = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT AVG(time_on_page) FROM {$wpdb->prefix}optibehavior_pageviews
			 WHERE (url=%s OR url LIKE %s) AND time_on_page > 0",
			$url, $url . '%' ) ) );

		// Second try: calculate from session timestamps for sessions with missing duration
		if ( $avg_time <= 0 ) {
			$avg_time = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT AVG(dur) FROM (
					SELECT GREATEST(30, TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, NOW()))) AS dur
					FROM {$wpdb->prefix}optibehavior_sessions s
					JOIN {$wpdb->prefix}optibehavior_pageviews pv ON s.id = pv.session_id
					WHERE (pv.url=%s OR pv.url LIKE %s) AND s.start_time IS NOT NULL
					AND TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, NOW())) BETWEEN 5 AND 7200
				) t",
				$url, $url . '%' ) ) );
		}

		// Third try: estimate from events time span per session (less accurate but better than 0)
		if ( $avg_time <= 0 ) {
			$avg_time = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT AVG(dur) FROM (
					SELECT GREATEST(30, TIMESTAMPDIFF(SECOND, MIN(e.insert_at), MAX(e.insert_at))) AS dur
					FROM {$wpdb->prefix}optibehavior_events e
					JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
					WHERE (p.url=%s OR p.url LIKE %s) AND e.session_id IS NOT NULL
					GROUP BY e.session_id
					HAVING COUNT(e.id) > 1
				) t",
				$url, $url . '%' ) ) );
		}

		// If still no data, provide a reasonable default for pages with interactions
		if ( $avg_time <= 0 && $total > 0 ) {
			$avg_time = 45; // Default 45 seconds for pages with clicks but no time data
		}

		// Get last updated timestamp
		$last_updated = $wpdb->get_var( $wpdb->prepare(
			"SELECT MAX(e.insert_at) FROM {$wpdb->prefix}optibehavior_events e JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id WHERE p.url=%s OR p.url LIKE %s",
			$url, $url . '%' ) );

		$mobile_pct = $total > 0 ? round( ( $mb / $total ) * 100 ) : 0;

		// Get page ID for heatmap viewing URLs using the analytics class method
		$analytics = $this->core->get_analytics();
		$page_id2 = $analytics->get_or_create_page_id( $url, get_the_title( $post_id ) );
		$pc_url = $page_id2 ? $url . ( ( strpos( $url, '?' ) === false ? '?' : '&' ) . 'opti-behavior=click_pc-' . $page_id2 ) : '';
		$mb_url = $page_id2 ? $url . ( ( strpos( $url, '?' ) === false ? '?' : '&' ) . 'opti-behavior=click_mobile-' . $page_id2 . '&mobile_view=1&vw=375&vh=667' ) : '';

		wp_send_json_success( array(
			'total_interactions' => $total,
			'pc_clicks' => $pc,
			'mobile_clicks' => $mb,
			'avg_time' => $avg_time,
			'mobile_pct' => $mobile_pct,
			'last_updated' => $last_updated,
			'view_pc_url' => $pc_url,
			'view_mobile_url' => $mb_url,
		) );
	}

	/**
	 * AJAX provider for timeseries data (interactions over time)
	 */
	public function ajax_post_timeseries() {
		if ( ! isset( $_POST['post_id'] ) ) {
			wp_send_json_error();
		}

		$post_id = intval( $_POST['post_id'] );
		check_ajax_referer( 'optibehavior_post_analytics_' . $post_id, 'nonce' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error();
		}

		global $wpdb;
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			wp_send_json_error();
		}

		$range = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : '7d';
		$start = null;
		$group_format = '%Y-%m-%d';

		switch ( $range ) {
			case '24h':
				$start = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 24 * 3600 );
				$group_format = '%Y-%m-%d %H:00:00';
				break;
			case '7d':
				$start = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 7 * 86400 );
				break;
			case '30d':
				$start = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 30 * 86400 );
				break;
			case '90d':
				$start = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 90 * 86400 );
				break;
			case 'all':
			default:
				$start = '1970-01-01 00:00:00';
		}

		// Get page_id2 for this URL
		$page_id2 = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}optibehavior_pages WHERE url=%s LIMIT 1",
			$url
		) ) );

		if ( ! $page_id2 ) {
			// Try to find by URL pattern
			$page_id2 = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT e.page_id2 FROM {$wpdb->prefix}optibehavior_events e
				 JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
				 WHERE (p.url=%s OR p.url LIKE %s)
				 GROUP BY e.page_id2
				 ORDER BY COUNT(*) DESC
				 LIMIT 1",
				$url, $url . '%'
			) ) );
		}

		// Build SQL based on group format to avoid variable interpolation
		if ( $page_id2 > 0 ) {
			if ( $group_format === '%Y-%m-%d %H:00:00' ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT DATE_FORMAT(e.insert_at, '%%Y-%%m-%%d %%H:00:00') AS bucket,
							SUM(CASE WHEN e.event=16 THEN 1 ELSE 0 END) AS pc,
							SUM(CASE WHEN e.event=17 THEN 1 ELSE 0 END) AS mobile
						 FROM {$wpdb->prefix}optibehavior_events e
						 WHERE e.page_id2=%d AND e.insert_at >= %s
						 GROUP BY bucket
						 ORDER BY bucket ASC",
						$page_id2, $start
					),
					ARRAY_A
				);
			} else {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT DATE_FORMAT(e.insert_at, '%%Y-%%m-%%d') AS bucket,
							SUM(CASE WHEN e.event=16 THEN 1 ELSE 0 END) AS pc,
							SUM(CASE WHEN e.event=17 THEN 1 ELSE 0 END) AS mobile
						 FROM {$wpdb->prefix}optibehavior_events e
						 WHERE e.page_id2=%d AND e.insert_at >= %s
						 GROUP BY bucket
						 ORDER BY bucket ASC",
						$page_id2, $start
					),
					ARRAY_A
				);
			}
		} else {
			if ( $group_format === '%Y-%m-%d %H:00:00' ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT DATE_FORMAT(e.insert_at, '%%Y-%%m-%%d %%H:00:00') AS bucket,
							SUM(CASE WHEN e.event=16 THEN 1 ELSE 0 END) AS pc,
							SUM(CASE WHEN e.event=17 THEN 1 ELSE 0 END) AS mobile
						 FROM {$wpdb->prefix}optibehavior_events e
						 JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
						 WHERE (p.url=%s OR p.url LIKE %s) AND e.insert_at >= %s
						 GROUP BY bucket
					 ORDER BY bucket ASC",
					$url, $url . '%', $start
				),
				ARRAY_A
			);
			} else {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT DATE_FORMAT(e.insert_at, '%%Y-%%m-%%d') AS bucket,
							SUM(CASE WHEN e.event=16 THEN 1 ELSE 0 END) AS pc,
							SUM(CASE WHEN e.event=17 THEN 1 ELSE 0 END) AS mobile
						 FROM {$wpdb->prefix}optibehavior_events e
						 JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
						 WHERE (p.url=%s OR p.url LIKE %s) AND e.insert_at >= %s
						 GROUP BY bucket
					 ORDER BY bucket ASC",
					$url, $url . '%', $start
				),
				ARRAY_A
			);
			}
		}
		$labels = array();
		$pc = array();
		$mobile = array();

		foreach ( $rows as $r ) {
			$labels[] = $r['bucket'];
			$pc[] = intval( $r['pc'] );
			$mobile[] = intval( $r['mobile'] );
		}

		wp_send_json_success( array(
			'labels' => $labels,
			'pc' => $pc,
			'mobile' => $mobile,
			'group' => $group_format
		) );
	}

	/**
	 * AJAX handler for post referrers data
	 */
	public function ajax_post_referrers() {
		if ( ! isset( $_POST['post_id'] ) ) {
			wp_send_json_error();
		}

		$post_id = intval( $_POST['post_id'] );
		check_ajax_referer( 'optibehavior_post_analytics_' . $post_id, 'nonce' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error();
		}

		global $wpdb;
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			wp_send_json_error();
		}

		// Resolve page_id robustly (handle normalized URL2 and slight URL variations)
		$page_id = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}optibehavior_pages WHERE url=%s LIMIT 1",
			$url
		) ) );

		if ( ! $page_id ) {
			// Try matching by normalized url2
			$database = $this->core->get_database();
			$options  = $this->core->get_options();
			$query_filter    = $database->make_url_filter( true );
			$fragment_filter = $options['keep_url_hash'];
			$url2 = $database->rebuild_url( $url, $query_filter, $fragment_filter );

			$page_id = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}optibehavior_pages WHERE url2=%s LIMIT 1",
				$url2
			) ) );
		}

		if ( ! $page_id ) {
			// Fallback: infer most active page_id2 for this URL pattern
			$page_id = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT e.page_id2 FROM {$wpdb->prefix}optibehavior_events e
				 JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
				 WHERE (p.url=%s OR p.url LIKE %s)
				 GROUP BY e.page_id2
				 ORDER BY COUNT(*) DESC
				 LIMIT 1",
				$url, $url . '%'
			) ) );
		}

		if ( ! $page_id ) {
			wp_send_json_success( array() );
		}

		$session = $this->core->get_session();
		$referrers = $session->get_page_referrers( $page_id, 10 );

		wp_send_json_success( $referrers );
	}

	/**
	 * AJAX handler for post outbound clicks data
	 */
	public function ajax_post_outbound_clicks() {
		if ( ! isset( $_POST['post_id'] ) ) {
			wp_send_json_error();
		}

		$post_id = intval( $_POST['post_id'] );
		check_ajax_referer( 'optibehavior_post_analytics_' . $post_id, 'nonce' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error();
		}

		global $wpdb;
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			wp_send_json_error();
		}

		// Resolve page_id robustly (handle normalized URL2 and slight URL variations)
		$page_id = intval( $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}optibehavior_pages WHERE url=%s LIMIT 1",
			$url
		) ) );

		if ( ! $page_id ) {
			// Try matching by normalized url2
			$database = $this->core->get_database();
			$options  = $this->core->get_options();
			$query_filter    = $database->make_url_filter( true );
			$fragment_filter = $options['keep_url_hash'];
			$url2 = $database->rebuild_url( $url, $query_filter, $fragment_filter );

			$page_id = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}optibehavior_pages WHERE url2=%s LIMIT 1",
				$url2
			) ) );
		}

		if ( ! $page_id ) {
			// Fallback: infer most active page_id2 for this URL pattern
			$page_id = intval( $wpdb->get_var( $wpdb->prepare(
				"SELECT e.page_id2 FROM {$wpdb->prefix}optibehavior_events e
				 JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2=p.id
				 WHERE (p.url=%s OR p.url LIKE %s)
				 GROUP BY e.page_id2
				 ORDER BY COUNT(*) DESC
				 LIMIT 1",
				$url, $url . '%'
			) ) );
		}

		if ( ! $page_id ) {
			wp_send_json_success( array() );
		}

		$session = $this->core->get_session();
		$outbound_clicks = $session->get_page_outbound_clicks( $page_id, 10 );

		// Ensure Exit Behavior total equals Entry Sources by adding synthetic "Left page" for any deficit
		try {
			$referrers = $session->get_page_referrers( $page_id, 1000 );
			$ref_total = 0;
			if ( is_array( $referrers ) ) {
				foreach ( $referrers as $r ) {
					$ref_total += isset( $r['count'] ) ? intval( $r['count'] ) : 0;
				}
			}
			$exit_total = 0;
			if ( is_array( $outbound_clicks ) ) {
				foreach ( $outbound_clicks as $o ) {
					$exit_total += isset( $o['count'] ) ? intval( $o['count'] ) : 0;
				}
			}
			$deficit = $ref_total - $exit_total;
			if ( $deficit > 0 ) {
				$merged = false;
				if ( is_array( $outbound_clicks ) ) {
					foreach ( $outbound_clicks as $idx => $o ) {
						if ( isset( $o['click_type'] ) && $o['click_type'] === 'left' ) {
							$outbound_clicks[ $idx ]['count'] = intval( $outbound_clicks[ $idx ]['count'] ) + $deficit;
							$merged = true;
							break;
						}
					}
				}
				if ( ! $merged ) {
					$outbound_clicks[] = array(
						'target_url'  => 'Left page',
						'click_type'  => 'left',
						'element_tag' => null,
						'element_text'=> null,
						'count'       => $deficit,
						'last_click'  => current_time( 'mysql' ),
					);
				}
			}
		} catch ( \Throwable $e ) {
			// Fail open; show raw outbound clicks if balancing fails
		}

		// Collapse duplicates (same click_type + target_url) to avoid multiple "Left page" rows
		if ( is_array( $outbound_clicks ) ) {
			$collapsed = array();
			foreach ( $outbound_clicks as $o ) {
				$ctype = isset( $o['click_type'] ) ? (string) $o['click_type'] : '';
				$turl  = isset( $o['target_url'] ) ? (string) $o['target_url'] : '';
				$key   = $ctype . '|' . $turl;
				if ( ! isset( $collapsed[ $key ] ) ) {
					$collapsed[ $key ] = $o;
					$collapsed[ $key ]['count'] = intval( $o['count'] ?? 0 );
				} else {
					$collapsed[ $key ]['count'] += intval( $o['count'] ?? 0 );
					// Keep the most recent timestamp if available
					if ( isset( $o['last_click'] ) && isset( $collapsed[ $key ]['last_click'] ) ) {
						$collapsed[ $key ]['last_click'] = max( $collapsed[ $key ]['last_click'], $o['last_click'] );
					}
				}
			}
			$outbound_clicks = array_values( $collapsed );
			// Sort by count desc then last_click desc if present
			usort( $outbound_clicks, function ( $a, $b ) {
				$ca = intval( $a['count'] ?? 0 );
				$cb = intval( $b['count'] ?? 0 );
				if ( $ca === $cb ) {
					$la = isset( $a['last_click'] ) ? strtotime( $a['last_click'] ) : 0;
					$lb = isset( $b['last_click'] ) ? strtotime( $b['last_click'] ) : 0;
					return $lb <=> $la;
				}
				return $cb <=> $ca;
			} );
		}

		wp_send_json_success( $outbound_clicks );
	}
}
