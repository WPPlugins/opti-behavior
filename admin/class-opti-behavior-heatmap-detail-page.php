<?php
/**
 * Heatmap Detail Page
 *
 * Displays detailed heatmap analysis for a specific page with multiple visualization types.
 * Shows click maps, move maps, and scroll maps with device switching capabilities.
 *
 * @package OptiBehaviorPro
 * @since 1.5.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Skip loading if Pro version is active (Pro has its own enhanced version).
if ( defined( 'OPTI_BEHAVIOR_PRO_VERSION' ) ) {
	return;
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Class Opti_Behavior_Heatmap_Detail_Page
 *
 * Handles the heatmap detail admin page display and functionality.
 */
class Opti_Behavior_Heatmap_Detail_Page {

	/**
	 * Page ID being viewed.
	 *
	 * @var int
	 */
	private $page_id;

	/**
	 * Page data.
	 *
	 * @var array
	 */
	private $page_data;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_hidden_page' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Add hidden admin page (not in menu, accessible via direct URL).
	 */
	public function add_hidden_page() {
		add_submenu_page(
			'', // No parent = hidden page (empty string avoids PHP 8.1 null deprecation).
			__( 'Heatmap Details', 'opti-behavior' ),
			__( 'Heatmap Details', 'opti-behavior' ),
			'manage_options',
			'opti-behavior-heatmap-detail',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue page assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'admin_page_opti-behavior-heatmap-detail' !== $hook ) {
			return;
		}

		// Enqueue Lucide Icons JavaScript (bundled locally, MIT licensed)
		wp_enqueue_script(
			'lucide-icons',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/lucide.min.js',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION . '.' . time(),
			true
		);

		// Enqueue heatmap.js library from Free version (local file is more reliable than CDN).
		wp_enqueue_script(
			'heatmap-js',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/heatmap.min.js',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION,
			true
		);

		// Enqueue html2canvas library for heatmap image download.
		wp_enqueue_script(
			'html2canvas',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/html2canvas.min.js',
			array(),
			'1.4.1',
			true
		);

		// Enqueue detail page JS with cache busting.
		wp_enqueue_script(
			'opti-behavior-heatmap-detail',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'js/heatmap-detail.js',
			array( 'jquery', 'heatmap-js', 'lucide-icons', 'html2canvas' ),
			OPTI_BEHAVIOR_HEATMAP_VERSION . '.' . time(),
			true
		);

		// Get page data for URL.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading URL parameters for admin page display only.
		$page_data = $this->get_page_data( isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : 0 );

		// Localize script with data.
		wp_localize_script(
			'opti-behavior-heatmap-detail',
			'optiHeatmapDetail',
			array(
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'opti_heatmap_detail' ),
				'page_id'       => isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : 0,
				'device'        => isset( $_GET['device'] ) ? sanitize_text_field( wp_unslash( $_GET['device'] ) ) : 'desktop',
				'type'          => isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'click',
				'page_url'      => $page_data ? $page_data['url'] : '',
				'assets_url'    => OPTI_BEHAVIOR_HEATMAP_ASSETS_URL,
				'i18n'          => array(
					'loading'        => __( 'Loading heatmap data...', 'opti-behavior' ),
					'error'          => __( 'Failed to load heatmap data', 'opti-behavior' ),
					'no_data'        => __( 'No heatmap data available', 'opti-behavior' ),
					'processing'     => __( 'Processing recordings...', 'opti-behavior' ),
					'coming_soon'    => __( 'Will be available soon', 'opti-behavior' ),
					'downloading'    => __( 'Downloading...', 'opti-behavior' ),
					'download_error' => __( 'Failed to generate image', 'opti-behavior' ),
					'all_countries'  => __( 'All Countries', 'opti-behavior' ),
					'all_browsers'   => __( 'All Browsers', 'opti-behavior' ),
					'high'           => __( 'High', 'opti-behavior' ),
					'low'            => __( 'Low', 'opti-behavior' ),
				),
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Enqueue detail page CSS.
		wp_enqueue_style(
			'opti-behavior-heatmap-detail',
			OPTI_BEHAVIOR_HEATMAP_ASSETS_URL . 'css/heatmap-detail.css',
			array(),
			OPTI_BEHAVIOR_HEATMAP_VERSION . '.' . time()
		);
	}

	/**
	 * Render the heatmap detail page.
	 */
	public function render_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading URL parameters for admin page display only.
		// Get page ID from URL.
		$this->page_id = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : 0;

		if ( ! $this->page_id ) {
			$this->render_error( __( 'Invalid page ID', 'opti-behavior' ) );
			return;
		}

		// Get page data.
		$this->page_data = $this->get_page_data( $this->page_id );

		if ( ! $this->page_data ) {
			$this->render_error( __( 'Page not found', 'opti-behavior' ) );
			return;
		}

		// Get current view parameters.
		$current_device = isset( $_GET['device'] ) ? sanitize_text_field( wp_unslash( $_GET['device'] ) ) : 'desktop';
		$current_type   = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'click';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Get tooltips for heatmap detail page.
		$heatmap_tooltips = opti_behavior_get_heatmaps_tooltips();

		?>
		<div class="wrap opti-heatmap-detail-wrap">
			<?php $this->render_header( $current_device, $current_type ); ?>
			<?php if ( function_exists( 'opti_behavior_pro_sodium_banner' ) ) { opti_behavior_pro_sodium_banner(); } ?>
			<?php $this->render_filters_bar( $heatmap_tooltips ); ?>
			<?php $this->render_device_stats_bar( $current_device, $current_type, $heatmap_tooltips ); ?>
			<?php $this->render_heatmap_container( $current_type ); ?>
			<?php $this->render_stats_panel( $heatmap_tooltips ); ?>
		</div>
		<?php
	}

	/**
	 * Render page header with breadcrumb and controls.
	 *
	 * @param string $current_device Current device filter.
	 * @param string $current_type Current heatmap type.
	 */
	private function render_header( $current_device, $current_type ) {
		$back_url = admin_url( 'admin.php?page=opti-behavior-heatmaps' );

		// Try to get the WordPress post ID from the page URL for edit link
		$edit_url = '';
		$wp_post_id = url_to_postid( $this->page_data['url'] );
		if ( $wp_post_id > 0 && current_user_can( 'edit_post', $wp_post_id ) ) {
			$edit_url = admin_url( 'post.php?post=' . $wp_post_id . '&action=edit' );
		}
		?>
		<div class="opti-heatmap-header">
			<div class="opti-heatmap-breadcrumb">
				<a href="<?php echo esc_url( $back_url ); ?>" class="back-link">
					<i data-lucide="arrow-left"></i>
					<?php esc_html_e( 'Back to Heatmaps', 'opti-behavior' ); ?>
				</a>
			</div>
			<div class="opti-heatmap-title">
				<h1>
					<?php echo esc_html( $this->page_data['title'] ); ?>
					<span class="recordings-count" data-count="0">
						(<span class="count-num">0</span> <?php esc_html_e( 'sessions', 'opti-behavior' ); ?>)
					</span>
				</h1>
				<div class="page-url">
					<a href="<?php echo esc_url( $this->page_data['url'] ); ?>" target="_blank" rel="noopener">
						<?php echo esc_html( $this->page_data['url'] ); ?>
						<i data-lucide="external-link"></i>
					</a>
					<?php if ( ! empty( $edit_url ) ) : ?>
						<a href="<?php echo esc_url( $edit_url ); ?>" class="edit-page-link" title="<?php esc_attr_e( 'Edit page', 'opti-behavior' ); ?>">
							<i data-lucide="pencil"></i>
							<?php esc_html_e( 'Edit Page', 'opti-behavior' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<div class="opti-heatmap-actions">
				<button type="button" class="button button-secondary" id="download-heatmap" disabled title="<?php esc_attr_e( 'Download heatmap as image', 'opti-behavior' ); ?>">
					<i data-lucide="image-down"></i>
					<?php esc_html_e( 'Download', 'opti-behavior' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Render filters bar with date range, country, browser, and visitor type filters.
	 * Country and Browser support multi-select with checkboxes.
	 *
	 * @param array $heatmap_tooltips Tooltips array.
	 */
	private function render_filters_bar( $heatmap_tooltips = array() ) {
		// Get available filter options from database.
		$filter_options = $this->get_filter_options( $this->page_id );
		?>
		<div class="opti-heatmap-filters-bar">
			<div class="filters-label">
				<i data-lucide="filter"></i>
				<span><?php esc_html_e( 'Filters:', 'opti-behavior' ); ?></span>
			</div>
			<div class="filters-controls">
				<!-- Date Range Filter (single select) -->
				<div class="filter-group">
					<label for="filter-date-range"><?php esc_html_e( 'DATE RANGE', 'opti-behavior' ); ?> <?php if ( ! empty( $heatmap_tooltips['filter_date_range'] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips['filter_date_range']['title'], $heatmap_tooltips['filter_date_range']['content'], $heatmap_tooltips['filter_date_range']['simple'], '', array( 'position' => 'bottom' ) ); } ?></label>
					<select id="filter-date-range" class="filter-select" data-filter="date_range">
						<option value="all" selected><?php esc_html_e( 'All time', 'opti-behavior' ); ?></option>
						<option value="today"><?php esc_html_e( 'Today', 'opti-behavior' ); ?></option>
						<option value="yesterday"><?php esc_html_e( 'Yesterday', 'opti-behavior' ); ?></option>
						<option value="last7days"><?php esc_html_e( 'Last 7 days', 'opti-behavior' ); ?></option>
						<option value="last30days"><?php esc_html_e( 'Last 30 days', 'opti-behavior' ); ?></option>
					</select>
				</div>

				<!-- Country Filter (multi-select) - populated asynchronously from filenames -->
				<div class="filter-group filter-multiselect">
					<label><?php esc_html_e( 'COUNTRY', 'opti-behavior' ); ?> <?php if ( ! empty( $heatmap_tooltips['filter_country'] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips['filter_country']['title'], $heatmap_tooltips['filter_country']['content'], $heatmap_tooltips['filter_country']['simple'], '', array( 'position' => 'bottom' ) ); } ?></label>
					<div class="multiselect-dropdown loading" id="filter-country-dropdown" data-filter="country">
						<div class="multiselect-trigger">
							<span class="multiselect-label"><?php esc_html_e( 'Loading...', 'opti-behavior' ); ?></span>
							<i data-lucide="chevron-down" class="dropdown-arrow"></i>
						</div>
						<div class="multiselect-menu">
							<div class="multiselect-search">
								<input type="text" placeholder="<?php esc_attr_e( 'Search countries...', 'opti-behavior' ); ?>" class="multiselect-search-input" />
							</div>
							<div class="multiselect-options">
								<!-- Options populated asynchronously by JavaScript -->
								<div class="multiselect-loading">
									<span class="loading-spinner-small"></span>
									<?php esc_html_e( 'Loading countries...', 'opti-behavior' ); ?>
								</div>
							</div>
							<div class="multiselect-actions">
								<button type="button" class="multiselect-clear"><?php esc_html_e( 'Clear', 'opti-behavior' ); ?></button>
								<button type="button" class="multiselect-apply"><?php esc_html_e( 'Apply', 'opti-behavior' ); ?></button>
							</div>
						</div>
					</div>
				</div>

				<!-- Browser Filter (multi-select) - populated asynchronously from filenames -->
				<div class="filter-group filter-multiselect">
					<label><?php esc_html_e( 'BROWSER', 'opti-behavior' ); ?> <?php if ( ! empty( $heatmap_tooltips['filter_browser'] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips['filter_browser']['title'], $heatmap_tooltips['filter_browser']['content'], $heatmap_tooltips['filter_browser']['simple'], '', array( 'position' => 'bottom' ) ); } ?></label>
					<div class="multiselect-dropdown loading" id="filter-browser-dropdown" data-filter="browser">
						<div class="multiselect-trigger">
							<span class="multiselect-label"><?php esc_html_e( 'Loading...', 'opti-behavior' ); ?></span>
							<i data-lucide="chevron-down" class="dropdown-arrow"></i>
						</div>
						<div class="multiselect-menu">
							<div class="multiselect-search">
								<input type="text" placeholder="<?php esc_attr_e( 'Search browsers...', 'opti-behavior' ); ?>" class="multiselect-search-input" />
							</div>
							<div class="multiselect-options">
								<!-- Options populated asynchronously by JavaScript -->
								<div class="multiselect-loading">
									<span class="loading-spinner-small"></span>
									<?php esc_html_e( 'Loading browsers...', 'opti-behavior' ); ?>
								</div>
							</div>
							<div class="multiselect-actions">
								<button type="button" class="multiselect-clear"><?php esc_html_e( 'Clear', 'opti-behavior' ); ?></button>
								<button type="button" class="multiselect-apply"><?php esc_html_e( 'Apply', 'opti-behavior' ); ?></button>
							</div>
						</div>
					</div>
				</div>

				<!-- Visitor Type Filter (single select) -->
				<div class="filter-group">
					<label for="filter-visitor-type"><?php esc_html_e( 'VISITOR TYPE', 'opti-behavior' ); ?> <?php if ( ! empty( $heatmap_tooltips['filter_visitor_type'] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips['filter_visitor_type']['title'], $heatmap_tooltips['filter_visitor_type']['content'], $heatmap_tooltips['filter_visitor_type']['simple'], '', array( 'position' => 'bottom' ) ); } ?></label>
					<select id="filter-visitor-type" class="filter-select" data-filter="visitor_type">
						<option value=""><?php esc_html_e( 'All Visitors', 'opti-behavior' ); ?></option>
						<option value="logged_in"><?php esc_html_e( 'Logged In Users', 'opti-behavior' ); ?></option>
						<option value="guest" selected><?php esc_html_e( 'Guest Visitors', 'opti-behavior' ); ?></option>
					</select>
				</div>

				<!-- Reset Filters Button -->
				<button type="button" class="button filter-reset-btn" id="reset-filters" title="<?php esc_attr_e( 'Reset all filters', 'opti-behavior' ); ?>">
					<i data-lucide="x"></i>
					<?php esc_html_e( 'Reset', 'opti-behavior' ); ?>
				</button>

				<!-- Refresh Heatmap Button -->
				<button type="button" class="button filter-reset-btn" id="refresh-heatmap" title="<?php esc_attr_e( 'Refresh heatmap data', 'opti-behavior' ); ?>">
					<i data-lucide="refresh-cw"></i>
					<?php esc_html_e( 'Refresh', 'opti-behavior' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Get available filter options from database for this page.
	 *
	 * @param int $page_id Page ID.
	 * @return array Filter options.
	 */
	private function get_filter_options( $page_id ) {
		global $wpdb;

		$options = array(
			'countries' => array(),
			'browsers'  => array(),
		);

		// Get unique countries from session_pages for this page.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix; analytics queries.
		$countries = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT sp.country, sp.country_name
				FROM {$wpdb->prefix}optibehavior_session_pages sp
				WHERE sp.page_id = %d
				AND sp.country IS NOT NULL
				AND sp.country != ''
				ORDER BY sp.country_name ASC",
				$page_id
			)
		);

		foreach ( $countries as $row ) {
			if ( ! empty( $row->country ) ) {
				$options['countries'][ $row->country ] = ! empty( $row->country_name ) ? $row->country_name : $row->country;
			}
		}

		// Get unique browsers from session_pages for this page.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix; analytics queries.
		$browsers = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT sp.browser
				FROM {$wpdb->prefix}optibehavior_session_pages sp
				WHERE sp.page_id = %d
				AND sp.browser IS NOT NULL
				AND sp.browser != ''
				ORDER BY sp.browser ASC",
				$page_id
			)
		);

		$options['browsers'] = array_filter( $browsers );

		return $options;
	}

	/**
	 * Render device switcher and stats bar with type tabs.
	 *
	 * @param string $current_device Current device filter.
	 * @param string $current_type Current heatmap type.
	 * @param array  $heatmap_tooltips Tooltips array.
	 */
	private function render_device_stats_bar( $current_device, $current_type = 'click', $heatmap_tooltips = array() ) {
		// Check if Pro version is active
		$is_pro = defined( 'OPTI_BEHAVIOR_PRO_VERSION' );

		$types = array(
			'click'  => array(
				'label' => __( 'Click Heatmap', 'opti-behavior' ),
				'icon'  => 'mouse-pointer-click',
				'pro'   => false,
				'title' => __( 'Shows where visitors click on your page. Hot spots (red/orange) indicate popular areas, cool spots (blue/green) show less clicked areas.', 'opti-behavior' ),
			),
			'move'   => array(
				'label' => __( 'Move Heatmap', 'opti-behavior' ),
				'icon'  => 'move',
				'pro'   => true,
				'title' => __( 'Tracks mouse movement patterns. Mouse movement often follows eye movement, helping you understand what visitors look at.', 'opti-behavior' ),
			),
			'attention' => array(
				'label' => __( 'Attention Heatmap', 'opti-behavior' ),
				'icon'  => 'eye',
				'pro'   => true,
				'title' => __( 'Combines scroll depth and time spent to show which parts of your page get the most attention from visitors.', 'opti-behavior' ),
			),
			'scroll' => array(
				'label' => __( 'Scroll Heatmap', 'opti-behavior' ),
				'icon'  => 'mouse',
				'pro'   => true,
				'title' => __( 'Shows how far down the page visitors scroll. Use this to ensure important content is placed where most visitors will see it.', 'opti-behavior' ),
			),
		);
		?>
		<div class="opti-device-stats-bar">
			<div class="device-type-controls">
				<div class="device-switcher">
					<button type="button" class="device-btn <?php echo 'desktop' === $current_device ? 'active' : ''; ?>" data-device="desktop" title="<?php esc_attr_e( 'Desktop', 'opti-behavior' ); ?>">
						<i data-lucide="monitor"></i>
						<span class="device-count" data-device="desktop">0</span>
					</button>
					<button type="button" class="device-btn <?php echo 'mobile' === $current_device ? 'active' : ''; ?>" data-device="mobile" title="<?php esc_attr_e( 'Mobile', 'opti-behavior' ); ?>">
						<i data-lucide="smartphone"></i>
						<span class="device-count" data-device="mobile">0</span>
					</button>
					<button type="button" class="device-btn <?php echo 'tablet' === $current_device ? 'active' : ''; ?>" data-device="tablet" title="<?php esc_attr_e( 'Tablet', 'opti-behavior' ); ?>">
						<i data-lucide="tablet-smartphone"></i>
						<span class="device-count" data-device="tablet">0</span>
					</button>
				</div>
				<div class="opti-heatmap-tabs">
					<?php foreach ( $types as $type => $config ) : ?>
						<?php
						$is_pro_feature = $config['pro'];
						$disabled = $is_pro_feature && ! $is_pro;
						$classes = array( 'heatmap-tab' );
						if ( $type === $current_type ) {
							$classes[] = 'active';
						}
						if ( $disabled ) {
							$classes[] = 'disabled pro-only';
						}
						$tooltip_key = 'type_' . $type;
						?>
						<button type="button" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-type="<?php echo esc_attr( $type ); ?>">
							<i data-lucide="<?php echo esc_attr( $config['icon'] ); ?>"></i>
							<?php echo esc_html( $config['label'] ); ?>
							<?php if ( $is_pro_feature && ! $is_pro ) : ?>
								<span class="pro-badge">PRO</span>
								<span class="pro-tooltip"><?php echo esc_html( $config['title'] ); ?> <a href="https://optiuser.com/" target="_blank"><?php esc_html_e( 'Upgrade to PRO', 'opti-behavior' ); ?> &rarr;</a></span>
							<?php endif; ?>
							<?php if ( ! $disabled && ! empty( $heatmap_tooltips[ $tooltip_key ] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips[ $tooltip_key ]['title'], $heatmap_tooltips[ $tooltip_key ]['content'], $heatmap_tooltips[ $tooltip_key ]['simple'], '', array( 'class' => 'ob-tooltip-xs' ) ); } ?>
						</button>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="quick-stats">
				<div class="stat-item">
					<i data-lucide="eye" class="stat-icon"></i>
					<span class="stat-label"><?php esc_html_e( 'Views', 'opti-behavior' ); ?>:</span>
					<span class="stat-value" id="stat-views">-</span>
				</div>
				<div class="stat-item stat-clicks-item">
					<i data-lucide="mouse-pointer-click" class="stat-icon"></i>
					<span class="stat-label"><?php esc_html_e( 'Clicks', 'opti-behavior' ); ?>:</span>
					<span class="stat-value" id="stat-clicks">-</span>
				</div>
				<div class="stat-item stat-move-item" style="display: none;">
					<i data-lucide="move" class="stat-icon"></i>
					<span class="stat-label"><?php esc_html_e( 'Moves', 'opti-behavior' ); ?>:</span>
					<span class="stat-value" id="stat-moves">-</span>
				</div>
				<div class="stat-item stat-scroll-item" style="display: none;">
					<i data-lucide="mouse" class="stat-icon"></i>
					<span class="stat-label"><?php esc_html_e( 'Scrolls', 'opti-behavior' ); ?>:</span>
					<span class="stat-value" id="stat-scrolls">-</span>
				</div>
				<div class="stat-item">
					<i data-lucide="clock" class="stat-icon"></i>
					<span class="stat-label"><?php esc_html_e( 'Avg Time', 'opti-behavior' ); ?>:</span>
					<span class="stat-value" id="stat-avg-time">-</span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render heatmap type tabs.
	 *
	 * @param string $current_type Current heatmap type.
	 */
	private function render_type_tabs( $current_type ) {
		$is_pro = function_exists( 'opti_behavior_pro_active' ) && opti_behavior_pro_active();

		$types = array(
			'click'  => array(
				'label' => __( 'Click Heatmap', 'opti-behavior' ),
				'pro'   => false,
			),
			'move'   => array(
				'label' => __( 'Move Heatmap', 'opti-behavior' ),
				'pro'   => true,
			),
			'scroll' => array(
				'label' => __( 'Scroll Heatmap', 'opti-behavior' ),
				'pro'   => true,
			),
		);
		?>
		<div class="opti-heatmap-tabs">
			<?php foreach ( $types as $type => $config ) : ?>
				<?php
				$disabled = $config['pro'] && ! $is_pro;
				$classes = array( 'heatmap-tab' );
				if ( $type === $current_type ) {
					$classes[] = 'active';
				}
				if ( $disabled ) {
					$classes[] = 'disabled pro-only';
				}
				?>
				<button
					type="button"
					class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
					data-type="<?php echo esc_attr( $type ); ?>"
					<?php echo $disabled ? 'disabled' : ''; ?>
					<?php echo $disabled ? 'title="' . esc_attr__( 'Available in Pro version', 'opti-behavior' ) . '"' : ''; ?>
				>
					<?php echo esc_html( $config['label'] ); ?>
					<?php if ( $config['pro'] && ! $is_pro ) : ?>
						<span class="pro-badge">PRO</span>
					<?php endif; ?>
				</button>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render heatmap container with loading state.
	 *
	 * @param string $current_type Current heatmap type.
	 */
	private function render_heatmap_container( $current_type ) {
		// Check if Pro version is active
		$is_pro = defined( 'OPTI_BEHAVIOR_PRO_VERSION' );
		$is_pro_feature = in_array( $current_type, array( 'move', 'scroll' ), true );
		$show_pro_message = $is_pro_feature && ! $is_pro;
		?>
		<div class="opti-heatmap-main-container">
			<div class="heatmap-canvas-wrapper">
				<?php if ( $show_pro_message ) : ?>
					<div class="heatmap-pro-feature-notice">
						<i data-lucide="lock"></i>
						<h3><?php esc_html_e( 'Pro Feature', 'opti-behavior' ); ?></h3>
						<p>
							<?php
							printf(
								/* translators: %s: feature name */
								esc_html__( '%s is available in the Pro version. Upgrade to unlock advanced heatmap features.', 'opti-behavior' ),
								'<strong>' . esc_html( ucfirst( $current_type ) . ' Heatmap' ) . '</strong>'
							);
							?>
						</p>
					</div>
				<?php else : ?>
					<div class="heatmap-loading">
						<div class="loading-spinner"></div>
						<p><?php esc_html_e( 'Loading heatmap data...', 'opti-behavior' ); ?></p>
					</div>
					<div id="heatmap-container" class="heatmap-container" data-type="<?php echo esc_attr( $current_type ); ?>">
						<!-- Heatmap will be rendered here by JavaScript -->
					</div>
					<div class="heatmap-no-data" style="display: none;">
						<i data-lucide="circle-alert"></i>
						<p><?php esc_html_e( 'No heatmap data available for this page and device combination.', 'opti-behavior' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render statistics panel.
	 *
	 * @param array $heatmap_tooltips Tooltips array.
	 */
	private function render_stats_panel( $heatmap_tooltips = array() ) {
		?>
		<div class="opti-stats-panel">
			<div class="stats-panel-inner">
				<div class="stats-header">
					<div class="stats-title-group">
						<div class="stats-title">
							<i data-lucide="sparkles" class="ai-icon"></i>
							<h2><?php esc_html_e( 'AI Insights', 'opti-behavior' ); ?></h2>
							<span class="stats-badge"><?php esc_html_e( 'Beta', 'opti-behavior' ); ?></span>
							<?php if ( ! empty( $heatmap_tooltips['ai_insights'] ) ) { opti_behavior_tooltip_e( $heatmap_tooltips['ai_insights']['title'], $heatmap_tooltips['ai_insights']['content'], $heatmap_tooltips['ai_insights']['simple'], '', array( 'position' => 'left' ) ); } ?>
						</div>
						<p class="stats-subtitle"><?php esc_html_e( 'Top Clicked Elements', 'opti-behavior' ); ?></p>
					</div>
					<div class="view-toggle">
						<button type="button" class="view-btn active" data-view="simple">
							<?php esc_html_e( 'Simple', 'opti-behavior' ); ?>
						</button>
						<button type="button" class="view-btn" data-view="detailed">
							<?php esc_html_e( 'Detailed', 'opti-behavior' ); ?>
						</button>
					</div>
				</div>
				<div class="stats-content">
					<div class="stats-loading" style="display: none;">
						<div class="loading-spinner"></div>
						<p><?php esc_html_e( 'Loading statistics...', 'opti-behavior' ); ?></p>
					</div>
					<div id="top-elements-list" class="top-elements-list">
						<div class="opti-behavior-coming-soon">
							<i data-lucide="clock" class="coming-soon-icon"></i>
							<p><?php esc_html_e( 'Will be available soon', 'opti-behavior' ); ?></p>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render error message.
	 *
	 * @param string $message Error message.
	 */
	private function render_error( $message ) {
		?>
		<div class="wrap">
			<div class="notice notice-error">
				<p><?php echo esc_html( $message ); ?></p>
			</div>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=opti-behavior-heatmaps' ) ); ?>" class="button">
					<?php esc_html_e( 'Back to Heatmaps', 'opti-behavior' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Get page data from database.
	 *
	 * @param int $page_id Page ID.
	 * @return array|false Page data or false if not found.
	 */
	private function get_page_data( $page_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'optibehavior_pages';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix; analytics queries.
		$page = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, url, title FROM {$table} WHERE id = %d",
				$page_id
			),
			ARRAY_A
		);

		return $page ? $page : false;
	}
}

// Note: Do NOT auto-instantiate here.
// The class is instantiated explicitly by Opti_Behavior_Heatmap_Core (line 323)
// or by OptiBehavior_Pro_Core (line 103) depending on which plugin is active.
// Auto-instantiation here would create a DUPLICATE instance causing the heatmap
// to render twice on the detail page.
