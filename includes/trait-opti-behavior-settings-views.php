<?php
/**
 * Settings Views Trait
 *
 * Extracts the settings page rendering and persistence logic from the dashboard class,
 * preserving the public method signatures via wrapper delegations in the class.
 *
 * @package opti-behavior
 * @version 1.0.3 - Added PRO restriction for Individual Display option
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings Views Trait
 *
 * Provides settings page rendering methods.
 *
 * @since 1.0.0
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
if ( ! trait_exists( 'opti_behavior_Settings_Views_Trait' ) ) {
	trait Opti_Behavior_Settings_Views_Trait {
		/**
		 * Render settings page implementation.
		 *
		 * @since 1.0.0
		 */
		private function render_settings_impl() {
            // Handle form submission
            if (isset($_POST['opti_behavior_settings_submit'])) {
                $this->handle_settings_save_impl();
            }
            // Handle Debug Settings Save
            if (isset($_POST['opti_behavior_debug_settings_submit'])) {
                if (!isset($_POST['opti_behavior_debug_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_debug_nonce'] ) ), 'opti_behavior_debug_settings')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->handle_debug_settings_save_impl();
            }
            // Handle Clear Debug Log
            if (isset($_POST['opti_behavior_clear_debug_log'])) {
                if (!isset($_POST['opti_behavior_clear_log_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_clear_log_nonce'] ) ), 'opti_behavior_clear_log')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->handle_clear_debug_log_impl();
            }
            // Handle Manual Data Recovery
            if (isset($_POST['opti_behavior_manual_recovery'])) {
                if (!isset($_POST['opti_behavior_recovery_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_recovery_nonce'] ) ), 'opti_behavior_manual_recovery')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->handle_manual_recovery_impl();
            }
            // Handle Danger Zone: Delete All Analytics Data
            if (isset($_POST['opti_behavior_delete_all_data'])) {
                if (!isset($_POST['opti_behavior_delete_all_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_delete_all_nonce'] ) ), 'opti_behavior_delete_all')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->delete_all_analytics_data();
                add_settings_error( 'opti_behavior_settings', 'data-deleted', esc_html__( 'All analytics data has been permanently deleted.', 'opti-behavior' ), 'success' );
                set_transient( 'settings_errors', get_settings_errors(), 30 );
            }
            // Handle Delete Logs in Date Range
            if (isset($_POST['opti_behavior_delete_range'])) {
                if (!isset($_POST['opti_behavior_delete_range_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_delete_range_nonce'] ) ), 'opti_behavior_delete_range')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $start = sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) );
                $end   = sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) );
                $this->delete_logs_in_date_range($start, $end);
                add_settings_error( 'opti_behavior_settings', 'range-deleted', esc_html__( 'Analytics data in the selected date range has been deleted.', 'opti-behavior' ), 'success' );
                set_transient( 'settings_errors', get_settings_errors(), 30 );
            }
            // Handle Traffic Classification Settings Save
            if (isset($_POST['opti_behavior_traffic_settings_submit'])) {
                $this->handle_traffic_settings_save_impl();
            }
            // Handle User Intent Rules Settings Save
            if (isset($_POST['opti_behavior_intent_rules_submit'])) {
                $this->handle_intent_rules_save_impl();
            }
            // Handle Uninstall Settings Save
            if (isset($_POST['save_uninstall_settings'])) {
                if (!isset($_POST['opti_behavior_uninstall_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_uninstall_nonce'] ) ), 'opti_behavior_uninstall_settings')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $delete_on_uninstall = isset($_POST['delete_on_uninstall']) ? true : false;
                update_option('opti_behavior_delete_on_uninstall', $delete_on_uninstall);
                add_settings_error('opti_behavior_settings', 'settings_updated', esc_html__( 'Uninstall settings saved successfully.', 'opti-behavior' ), 'success');
            }
            // Handle File Storage Settings Save
            if (isset($_POST['opti_behavior_file_storage_submit'])) {
                if (!isset($_POST['opti_behavior_file_storage_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_file_storage_nonce'] ) ), 'opti_behavior_file_storage_settings')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->handle_file_storage_settings_save_impl();
            }
            // Handle Language Settings Save
            if (isset($_POST['opti_behavior_language_submit'])) {
                if (!isset($_POST['opti_behavior_language_nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_language_nonce'] ) ), 'opti_behavior_language_settings')) { wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) ); }
                if (!current_user_can('manage_options')) { wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) ); }
                $this->handle_language_settings_save_impl();
            }

            // Get current settings
            $settings = $this->get_current_settings_impl();
            ?>
            <div class="wrap opti-behavior-settings-page">
                <?php $this->render_settings_header_impl(); ?>
                <?php
                // Display settings errors (for add_settings_error() calls)
                // Note: WordPress automatically displays admin_notices on admin pages
                settings_errors('opti_behavior_settings');
                ?>
                <?php $this->render_settings_content_impl($settings); ?>
            </div>
            <?php
            // Note: Settings page styles and scripts are enqueued in enqueue_dashboard_assets_impl()
        }

        /**
         * Impl: settings page header
         */
        private function render_settings_header_impl() {
            ?>
            <div class="settings-header">
                <div class="settings-title-section">
                    <h1 class="settings-title"><i data-lucide="settings"></i> <?php esc_html_e( 'Settings', 'opti-behavior' ); ?></h1>
                    <div class="settings-subtitle">
                        <span class="subtitle-text"><?php esc_html_e( 'Configure opti-behavior: Heatmap, tracking, Data and display options', 'opti-behavior' ); ?></span>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Impl: settings content
         */
        private function render_settings_content_impl($settings) {
            // Get active tab from URL or default to first tab (dashboard-settings)
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET parameter used for tab navigation (read-only operation)
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash not needed for sanitize_text_field
            $active_tab = isset($_GET['settings_tab']) ? sanitize_text_field($_GET['settings_tab']) : 'dashboard-settings';
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            // phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
            ?>
            <div class="settings-content">
                <div class="opti-behavior-settings-container">
                    <!-- Vertical Tab Navigation -->
                    <div class="settings-tab-nav">
                        <a href="?page=opti-behavior-settings&settings_tab=dashboard-settings"
                           class="settings-tab-link <?php echo $active_tab === 'dashboard-settings' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="bar-chart-3"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Dashboard Settings', 'opti-behavior' ); ?></span>
                        </a>
                        <a href="?page=opti-behavior-settings&settings_tab=data-collection"
                           class="settings-tab-link <?php echo $active_tab === 'data-collection' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="flame"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Heatmap Settings', 'opti-behavior' ); ?></span>
                        </a>
                        <?php if ( opti_behavior_pro_active() ) : ?>
                        <a href="?page=opti-behavior-settings&settings_tab=recordings"
                           class="settings-tab-link <?php echo $active_tab === 'recordings' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="video"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Session Recordings', 'opti-behavior' ); ?></span>
                        </a>
                        <?php endif; ?>
                        <?php if ( opti_behavior_pro_active() ) : ?>
                        <a href="?page=opti-behavior-settings&settings_tab=license"
                           class="settings-tab-link <?php echo $active_tab === 'license' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="key"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'License & Quota', 'opti-behavior' ); ?></span>
                        </a>
                        <?php endif; ?>
                        <a href="?page=opti-behavior-settings&settings_tab=data-protection"
                           class="settings-tab-link <?php echo $active_tab === 'data-protection' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="shield"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Data Protection', 'opti-behavior' ); ?></span>
                        </a>
                        <a href="?page=opti-behavior-settings&settings_tab=language"
                           class="settings-tab-link <?php echo $active_tab === 'language' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="languages"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Language', 'opti-behavior' ); ?></span>
                        </a>
                        <a href="?page=opti-behavior-settings&settings_tab=debug-logging"
                           class="settings-tab-link <?php echo $active_tab === 'debug-logging' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="bug"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Debug & Logging', 'opti-behavior' ); ?></span>
                        </a>
                        <a href="?page=opti-behavior-settings&settings_tab=danger-zone"
                           class="settings-tab-link <?php echo $active_tab === 'danger-zone' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="alert-triangle"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Danger Zone', 'opti-behavior' ); ?></span>
                        </a>
                        <a href="?page=opti-behavior-settings&settings_tab=uninstall"
                           class="settings-tab-link <?php echo $active_tab === 'uninstall' ? 'active' : ''; ?>">
                            <span class="tab-icon"><i data-lucide="trash-2"></i></span>
                            <span class="tab-label"><?php esc_html_e( 'Uninstall Settings', 'opti-behavior' ); ?></span>
                        </a>
                    </div>

                    <!-- Tab Content Area -->
                    <div class="settings-tab-content">
                        <?php
                        // Render active tab content
                        switch ($active_tab) {
                            case 'dashboard-settings':
                                $this->render_dashboard_settings_tab();
                                break;
                            case 'data-collection':
                                $this->render_data_collection_tab($settings);
                                break;
                            case 'recordings':
                                if ( opti_behavior_pro_active() ) {
                                    /**
                                     * Allow Pro plugin to render the Session Recordings settings tab.
                                     *
                                     * @since 1.0.0
                                     */
                                    do_action( 'opti_behavior_render_recordings_settings_tab' );
                                } else {
                                    $this->render_dashboard_settings_tab();
                                }
                                break;
                            case 'license':
                                if ( opti_behavior_pro_active() ) {
                                    /**
                                     * Allow Pro plugin to render the License & Quota settings tab.
                                     *
                                     * @since 1.0.0
                                     */
                                    do_action( 'opti_behavior_render_license_quota_tab' );
                                } else {
                                    $this->render_dashboard_settings_tab();
                                }
                                break;
                            case 'data-protection':
                                $this->render_data_protection_tab();
                                break;
                            case 'language':
                                $this->render_language_tab();
                                break;
                            case 'debug-logging':
                                $this->render_debug_logging_tab();
                                break;
                            case 'danger-zone':
                                $this->render_danger_zone_tab();
                                break;
                            case 'uninstall':
                                $this->render_uninstall_tab();
                                break;
                            default:
                                $this->render_dashboard_settings_tab();
                        }
                        ?>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Render Data Collection Tab
         */
        private function render_data_collection_tab($settings) {
            ?>
            <form method="post" action="" class="opti-behavior-settings-form">
                <?php wp_nonce_field('opti_behavior_settings_save', 'opti_behavior_settings_nonce'); ?>

                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="flame"></i></span>
                            <?php esc_html_e( 'Heatmap Settings', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Configure how heatmap data is collected, tracked, and displayed', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Tracking Accuracy', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Controls which screen sizes are tracked for heatmap data', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="accuracy" value="high" <?php checked($settings['accuracy'], 'high'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'High Accuracy', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'PC: 700-1920px | Mobile: 320-600px', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="accuracy" value="standard" <?php checked($settings['accuracy'], 'standard'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Standard', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'PC: 600-2560px | Mobile: 280-768px', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Non-Singular Pages', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Track category pages, archives, and other non-singular pages', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="non_singular" value="report"
                                               <?php checked($settings['non_singular'], 'report'); ?>>
                                        <span class="radio-label">
                                            <?php esc_html_e( 'Track All Pages', 'opti-behavior' ); ?>
                                        </span>
                                        <span class="radio-description"><?php esc_html_e( 'Include category and archive pages', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="non_singular" value="no_report" <?php checked($settings['non_singular'], 'no_report'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Posts & Pages Only', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Track only individual posts and pages', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Ajax Delay Time', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Delay before sending tracking data to server', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="input-with-suffix">
                                    <input type="number" name="ajax_delay" value="<?php echo esc_attr($settings['ajax_delay']); ?>" min="1000" max="10000" step="500" class="number-input">
                                    <span class="input-suffix"><?php esc_html_e( 'ms', 'opti-behavior' ); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Drawing Points Limit', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Maximum number of data points to display on heatmaps', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="unlimited" <?php checked($settings['drawing_points'], 'unlimited'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Unlimited', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Show all data points', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="10000" <?php checked($settings['drawing_points'], '10000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '10,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'High detail, good performance', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="3000" <?php checked($settings['drawing_points'], '3000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '3,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Balanced detail and speed', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="1000" <?php checked($settings['drawing_points'], '1000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '1,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Fast loading, basic detail', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Count Bar Display', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Show interaction count information on heatmaps', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="toggle-switch">
                                    <input type="checkbox" name="count_bar" value="show" <?php checked($settings['count_bar'], 'show'); ?> id="count_bar_toggle">
                                    <label for="count_bar_toggle" class="toggle-label">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'URL Hash Handling', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'How to handle URLs with hash fragments (#section)', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="url_hash" value="integrated" <?php checked($settings['url_hash'], 'integrated'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Integrated Display', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Combine data from all hash variations', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="url_hash" value="individual"
                                               <?php checked($settings['url_hash'], 'individual'); ?>>
                                        <span class="radio-label">
                                            <?php esc_html_e( 'Individual Display', 'opti-behavior' ); ?>
                                        </span>
                                        <span class="radio-description"><?php esc_html_e( 'Separate data for each hash variation', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Save Button -->
                    <div class="settings-actions">
                        <button type="submit" name="opti_behavior_settings_submit" class="btn-save">
                            <span class="btn-icon">💾</span>
                            <?php esc_html_e( 'Save Settings', 'opti-behavior' ); ?>
                        </button>
                        <div class="save-status" id="save-status"></div>
                    </div>
                </div>
            </form>
            <?php
        }

        /**
         * Render Display Options Tab
         */
        private function render_display_options_tab($settings) {
            ?>
            <form method="post" action="" class="opti-behavior-settings-form">
                <?php wp_nonce_field('opti_behavior_settings_save', 'opti_behavior_settings_nonce'); ?>

                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon">🎨</span>
                            <?php esc_html_e( 'Display Options', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Customize how heatmaps are displayed and rendered', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Drawing Points Limit', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Maximum number of data points to display on heatmaps', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="unlimited" <?php checked($settings['drawing_points'], 'unlimited'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Unlimited', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Show all data points', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="10000" <?php checked($settings['drawing_points'], '10000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '10,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'High detail, good performance', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="3000" <?php checked($settings['drawing_points'], '3000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '3,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Balanced detail and speed', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="drawing_points" value="1000" <?php checked($settings['drawing_points'], '1000'); ?>>
                                        <span class="radio-label"><?php esc_html_e( '1,000 Points', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Fast loading, basic detail', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Count Bar Display', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Show interaction count information on heatmaps', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="toggle-switch">
                                    <input type="checkbox" name="count_bar" value="show" <?php checked($settings['count_bar'], 'show'); ?> id="count_bar_toggle">
                                    <label for="count_bar_toggle" class="toggle-label">
                                        <span class="toggle-slider"></span>
                                        <span class="toggle-text"><?php esc_html_e( 'Show count bar', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'URL Hash Handling', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'How to handle URLs with hash fragments (#section)', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="url_hash" value="integrated" <?php checked($settings['url_hash'], 'integrated'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Integrated Display', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Combine data from all hash variations', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="url_hash" value="individual"
                                               <?php checked($settings['url_hash'], 'individual'); ?>>
                                        <span class="radio-label">
                                            <?php esc_html_e( 'Individual Display', 'opti-behavior' ); ?>
                                        </span>
                                        <span class="radio-description"><?php esc_html_e( 'Separate data for each hash variation', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Save Button -->
                    <div class="settings-actions">
                        <button type="submit" name="opti_behavior_settings_submit" class="btn-save">
                            <span class="btn-icon">💾</span>
                            <?php esc_html_e( 'Save Settings', 'opti-behavior' ); ?>
                        </button>
                        <div class="save-status" id="save-status"></div>
                    </div>
                </div>
            </form>
            <?php
        }

        /**
         * Render Data Protection Tab
         */
        private function render_data_protection_tab() {
            $this->render_data_protection_status_impl();
        }

        /**
         * Render Debug Logging Tab
         */
        private function render_debug_logging_tab() {
            $this->render_debug_settings_impl();
        }

        /**
         * Render Danger Zone Tab
         */
        private function render_danger_zone_tab() {
            ?>

            <div class="opti-behavior-settings-form opti-behavior-settings-form-danger">
                <div class="settings-section settings-section-danger">
                    <div class="section-header">
                        <h3 class="section-title section-title-danger">
                            <span class="section-icon"><i data-lucide="alert-triangle"></i></span>
                            <?php esc_html_e( 'Danger Zone - Data Reset', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description">
                            <?php esc_html_e( 'Permanently delete analytics data from your database. These actions cannot be undone.', 'opti-behavior' ); ?>
                        </p>
                    </div>

                    <div class="danger-warning-box">
                        <p class="danger-warning-text"><strong><i data-lucide="alert-triangle"></i> <?php esc_html_e( 'Warning:', 'opti-behavior' ); ?></strong> <?php esc_html_e( 'This will permanently delete ALL analytics data from your database. This cannot be undone.', 'opti-behavior' ); ?></p>
                        <ul class="danger-warning-list">
                            <li><?php esc_html_e( 'All user interaction records (events)', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All sessions and pageview logs', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All visitor/device/geography analytics', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All stored page mappings', 'opti-behavior' ); ?></li>
                        </ul>
                    </div>

                    <div class="danger-action-group">
                        <form method="post" class="optibehavior-delete-form" data-confirm="<?php echo esc_attr__('This will permanently delete ALL analytics data. Are you absolutely sure?', 'opti-behavior'); ?>" data-success="<?php echo esc_attr__('All analytics data has been permanently deleted.', 'opti-behavior'); ?>">
                            <?php wp_nonce_field('opti_behavior_delete_all', 'opti_behavior_delete_all_nonce'); ?>
                            <button type="submit" name="opti_behavior_delete_all_data" class="btn-danger">
                                <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                <?php esc_html_e( 'Delete All Analytics Data', 'opti-behavior' ); ?>
                            </button>
                        </form>
                    </div>

                    <div class="danger-date-range">
                        <h4 class="danger-subtitle"><?php esc_html_e( 'Delete Data by Date Range', 'opti-behavior' ); ?></h4>
                        <form method="post" class="danger-range-form optibehavior-delete-form" data-confirm="<?php echo esc_attr__('Delete logs within the selected date range?', 'opti-behavior'); ?>" data-success="<?php echo esc_attr__('Analytics data in the selected date range has been deleted.', 'opti-behavior'); ?>">
                            <?php
                            wp_nonce_field('opti_behavior_delete_range', 'opti_behavior_delete_range_nonce');
                            $today = gmdate('Y-m-d');
                            $thirty_days_ago = gmdate('Y-m-d', strtotime('-30 days'));
                            ?>
                            <div class="danger-range-inputs">
                                <div class="danger-range-field">
                                    <label class="danger-range-label"><?php esc_html_e( 'Start Date:', 'opti-behavior' ); ?></label>
                                    <input type="date" name="start_date" value="<?php echo esc_attr($thirty_days_ago); ?>" required class="danger-date-input">
                                </div>
                                <div class="danger-range-field">
                                    <label class="danger-range-label"><?php esc_html_e( 'End Date:', 'opti-behavior' ); ?></label>
                                    <input type="date" name="end_date" value="<?php echo esc_attr($today); ?>" required class="danger-date-input">
                                </div>
                            </div>
                            <button type="submit" name="opti_behavior_delete_range" class="btn-danger-secondary">
                                <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                <?php esc_html_e( 'Delete Logs in Date Range', 'opti-behavior' ); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Render Uninstall Tab
         */
        private function render_uninstall_tab() {
            ?>
            <div class="opti-behavior-settings-form opti-behavior-settings-form-danger">
                <div class="settings-section settings-section-danger">
                    <div class="section-header">
                        <h3 class="section-title section-title-danger">
                            <span class="section-icon"><i data-lucide="trash-2"></i></span>
                            <?php esc_html_e( 'Uninstall Settings', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description">
                            <?php esc_html_e( 'Configure what happens when you uninstall this plugin. Choose whether to keep or remove all data and database tables.', 'opti-behavior' ); ?>
                        </p>
                    </div>

                    <div class="danger-warning-box">
                        <p class="danger-warning-text"><strong><i data-lucide="alert-triangle"></i> <?php esc_html_e( 'Important:', 'opti-behavior' ); ?></strong> <?php esc_html_e( 'These settings determine what happens when you uninstall the plugin.', 'opti-behavior' ); ?></p>
                        <p class="danger-warning-text"><?php esc_html_e( 'If you enable "Delete on Uninstall", the following will be permanently removed:', 'opti-behavior' ); ?></p>
                        <ul class="danger-warning-list">
                            <li><?php esc_html_e( 'All database tables (events, pages, sessions, analytics)', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All plugin settings and configurations', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All collected analytics data', 'opti-behavior' ); ?></li>
                            <li><?php esc_html_e( 'All heatmap recordings', 'opti-behavior' ); ?></li>
                        </ul>
                    </div>

                    <form method="post" class="uninstall-settings-form">
                        <?php
                        wp_nonce_field('opti_behavior_uninstall_settings', 'opti_behavior_uninstall_nonce');
                        // Default to false (disabled) - user must explicitly enable data deletion
                        $delete_on_uninstall = get_option('opti_behavior_delete_on_uninstall', false);
                        ?>

                        <div class="uninstall-option">
                            <label class="uninstall-checkbox-label">
                                <input type="checkbox" name="delete_on_uninstall" value="1" <?php checked($delete_on_uninstall, true); ?> class="uninstall-checkbox">
                                <span class="uninstall-checkbox-text">
                                    <strong><?php esc_html_e( 'Delete all data and tables on plugin uninstall', 'opti-behavior' ); ?></strong>
                                </span>
                            </label>
                            <p class="uninstall-option-description">
                                <?php esc_html_e( 'When enabled, all plugin data and database tables will be permanently deleted when you uninstall the plugin. Leave unchecked if you plan to reinstall the plugin later and want to keep your data.', 'opti-behavior' ); ?>
                            </p>
                        </div>

                        <div class="uninstall-actions">
                            <button type="submit" name="save_uninstall_settings" class="btn-save">
                                <span class="btn-icon">💾</span>
                                <?php esc_html_e( 'Save Uninstall Settings', 'opti-behavior' ); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php
        }

        /**
         * Render Language Tab
         */
        private function render_language_tab() {
            // Check if settings were just saved (via POST)
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in calling function
            $settings_saved = isset($_POST['opti_behavior_language_submit']);
            // phpcs:enable WordPress.Security.NonceVerification.Missing

            // Get current language setting
            $current_language = get_option('opti_behavior_admin_language', 'en_US');

            // Define available languages
            $available_languages = array(
                'en_US' => __('English (United States)', 'opti-behavior'),
                'fr_FR' => __('French (France)', 'opti-behavior'),
            );
            ?>
            <div class="opti-behavior-settings-form">
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="languages"></i></span>
                            <?php esc_html_e('Language Settings', 'opti-behavior'); ?>
                        </h3>
                        <p class="section-description">
                            <?php esc_html_e('Select your preferred language for the Opti-Behavior plugin admin interface.', 'opti-behavior'); ?>
                        </p>
                    </div>

                    <form method="post" class="language-settings-form">
                        <?php wp_nonce_field('opti_behavior_language_settings', 'opti_behavior_language_nonce'); ?>

                        <?php if ($settings_saved): ?>
                            <div class="notice notice-success is-dismissible" style="margin: 20px 0;">
                                <p><?php esc_html_e('Language settings saved successfully. Reloading page to apply new language...', 'opti-behavior'); ?></p>
                            </div>
                            <script>
                                // Auto-reload page after 1 second to apply new language
                                setTimeout(function() {
                                    window.location.reload();
                                }, 1000);
                            </script>
                        <?php endif; ?>

                        <div class="settings-grid">
                            <div class="setting-item">
                                <label class="setting-label">
                                    <span class="label-text"><?php esc_html_e('Admin Language', 'opti-behavior'); ?></span>
                                    <span class="label-description"><?php esc_html_e('Choose the language for plugin menus, settings, and messages', 'opti-behavior'); ?></span>
                                </label>
                                <div class="setting-control">
                                    <select name="opti_behavior_language" id="opti_behavior_language" class="language-select">
                                        <?php foreach ($available_languages as $locale => $language_name): ?>
                                            <option value="<?php echo esc_attr($locale); ?>" <?php selected($current_language, $locale); ?>>
                                                <?php echo esc_html($language_name); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="language-info-box">
                            <p class="language-info-text">
                                <strong><i data-lucide="info"></i> <?php esc_html_e('Note:', 'opti-behavior'); ?></strong>
                                <?php esc_html_e('This setting only affects the Opti-Behavior plugin admin interface. It does not change the language of your WordPress admin or other plugins.', 'opti-behavior'); ?>
                            </p>
                        </div>

                        <div class="settings-actions">
                            <button type="submit" name="opti_behavior_language_submit" class="btn-save">
                                <span class="btn-icon">💾</span>
                                <?php esc_html_e('Save Language Settings', 'opti-behavior'); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <?php
        }

        /**
         * Handle language settings save
         */
        private function handle_language_settings_save_impl() {
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in calling function (line 93)
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash not needed for sanitize_text_field

            // Get and sanitize the selected language
            $selected_language = isset($_POST['opti_behavior_language']) ? sanitize_text_field($_POST['opti_behavior_language']) : 'en_US';

            // Whitelist of allowed languages
            $allowed_languages = array('en_US', 'fr_FR');

            // Validate against whitelist
            if (!in_array($selected_language, $allowed_languages, true)) {
                $selected_language = 'en_US'; // Default to English if invalid
            }

            // Save the language setting
            update_option('opti_behavior_admin_language', $selected_language);

            // phpcs:enable WordPress.Security.NonceVerification.Missing
            // phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

            // Add success message
            add_settings_error(
                'opti_behavior_settings',
                'language_updated',
                __('Language settings saved successfully. The new language will be applied on the next page load.', 'opti-behavior'),
                'success'
            );

            // Set transient to persist the message across page reload
            set_transient('settings_errors', get_settings_errors(), 30);
        }

        /**
         * Impl: Get current settings
         */
        private function get_current_settings_impl() {
            $defaults = array(
                'accuracy' => 2,
                'report_non_singular' => 1,
                'ajax_delay_time' => 3000,
                'drawing_points' => 3000,
                'count_bar' => 1,
                'keep_url_hash' => false
            );

            $options = maybe_unserialize( get_option('opti_behavior_heatmap_option', array()) );
            $options = wp_parse_args( $options, $defaults );

            // Map old integer format to new string format for display
            // Handle drawing_points: 0 = unlimited, otherwise use the integer value as string
            $drawing_points_value = '3000'; // default
            if (isset($options['drawing_points'])) {
                if ($options['drawing_points'] == 0) {
                    $drawing_points_value = 'unlimited';
                } else {
                    $drawing_points_value = strval($options['drawing_points']);
                }
            }

            // Non-singular pages setting
            $non_singular_display = ($options['report_non_singular'] == 1) ? 'report' : 'no_report';

            // URL hash handling setting
            $url_hash_display = ($options['keep_url_hash'] == true) ? 'individual' : 'integrated';

            return array(
                'accuracy' => ($options['accuracy'] == 2) ? 'high' : 'standard',
                'non_singular' => $non_singular_display,
                'ajax_delay' => isset($options['ajax_delay_time']) ? strval($options['ajax_delay_time']) : '3000',
                'drawing_points' => $drawing_points_value,
                'count_bar' => ($options['count_bar'] == 1) ? 'show' : 'hide',
                'url_hash' => $url_hash_display
            );
        }

        /**
         * Impl: Save settings
         */
        private function handle_settings_save_impl() {
            $nonce = isset($_POST['opti_behavior_settings_nonce']) ? sanitize_text_field( wp_unslash( $_POST['opti_behavior_settings_nonce'] ) ) : '';
            if (!wp_verify_nonce($nonce, 'opti_behavior_settings_save')) {
                wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) );
            }

            // Get current options to preserve other settings
            $options = maybe_unserialize( get_option('opti_behavior_heatmap_option', array()) );
            if (!is_array($options)) {
                $options = array();
            }

            // Map new string format to old integer format
            $accuracy_input = isset($_POST['accuracy']) ? sanitize_text_field( wp_unslash( $_POST['accuracy'] ) ) : 'normal';
            $accuracy_value = ($accuracy_input === 'high') ? 2 : 1;

            // Non-singular pages setting
            $non_singular_input = isset($_POST['non_singular']) ? sanitize_text_field( wp_unslash( $_POST['non_singular'] ) ) : '';
            $non_singular_value = ($non_singular_input === 'report') ? 1 : 0;

            $ajax_delay_input = isset($_POST['ajax_delay']) ? sanitize_text_field( wp_unslash( $_POST['ajax_delay'] ) ) : '3000';
            $ajax_delay_value = intval($ajax_delay_input);

            // Handle drawing_points: 'unlimited' = 0, otherwise convert string to integer
            $drawing_points_input = isset($_POST['drawing_points']) ? sanitize_text_field( wp_unslash( $_POST['drawing_points'] ) ) : '3000';
            if ($drawing_points_input === 'unlimited') {
                $drawing_points_value = 0;
            } else {
                $drawing_points_value = intval($drawing_points_input);
            }

            $count_bar_input = isset($_POST['count_bar']) ? sanitize_text_field( wp_unslash( $_POST['count_bar'] ) ) : '';
            $count_bar_value = ($count_bar_input === 'show') ? 1 : 0;

            // URL Hash Handling setting
            $url_hash_input = isset($_POST['url_hash']) ? sanitize_text_field( wp_unslash( $_POST['url_hash'] ) ) : '';
            $url_hash_value = ($url_hash_input === 'individual') ? true : false;

            // Check if URL hash setting changed
            $url_hash_changed = isset($options['keep_url_hash']) && $options['keep_url_hash'] !== $url_hash_value;

            // Update only the changed settings
            $options['accuracy'] = $accuracy_value;
            $options['report_non_singular'] = $non_singular_value;
            $options['ajax_delay_time'] = $ajax_delay_value;
            $options['drawing_points'] = $drawing_points_value;
            $options['count_bar'] = $count_bar_value;
            $options['keep_url_hash'] = $url_hash_value;

            update_option('opti_behavior_heatmap_option', maybe_serialize($options));

            // If URL hash setting changed, rebuild all url2 fields
            if ($url_hash_changed) {
                $database = $this->heatmap->get_database();
                $count = $database->rebuild_all_url2();
                add_action('admin_notices', function() use ($count) {
                    /* translators: %s: number of rebuilt URLs */
                    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Settings saved successfully! Rebuilt %s page URLs.', 'opti-behavior' ), $count ) ) . '</p></div>';
                });
            } else {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved successfully!', 'opti-behavior' ) . '</p></div>';
                });
            }
        }

        /**
         * Handle manual data recovery
         */
        private function handle_manual_recovery_impl() {
            $data_protection = $this->heatmap->get_data_protection();
            if ($data_protection) {
                $result = $data_protection->manual_recovery();

                $event_count = isset($result['event_count']) ? $result['event_count'] : 0;
                $accessible_count = isset($result['accessible_count']) ? $result['accessible_count'] : 0;
                $auto_fixed = isset($result['auto_fixed']) ? $result['auto_fixed'] : array();

                if (!empty($auto_fixed)) {
                    add_action('admin_notices', function() use ($event_count, $accessible_count, $auto_fixed) {
                        echo '<div class="notice notice-success is-dismissible">';
                        echo '<p><strong>' . esc_html__( '✅ Data Recovery Completed!', 'opti-behavior' ) . '</strong></p>';
                        /* translators: %1$s: number of events, %2$s: number of accessible heatmaps */
                        echo '<p>' . esc_html( sprintf( __( 'Found and recovered: %1$s events, %2$s accessible heatmaps.', 'opti-behavior' ), number_format($event_count), number_format($accessible_count) ) ) . '</p>';
                        /* translators: %s: list of fixed issues */
                        echo '<p>' . esc_html( sprintf( __( 'Issues fixed: %s', 'opti-behavior' ), implode(', ', array_map(function($fix) {
                            return str_replace('_', ' ', ucfirst($fix));
                        }, $auto_fixed)) ) ) . '</p>';
                        echo '</div>';
                    });
                } else {
                    add_action('admin_notices', function() use ($event_count) {
                        echo '<div class="notice notice-info is-dismissible">';
                        echo '<p><strong>' . esc_html__( '✅ Data Check Completed!', 'opti-behavior' ) . '</strong></p>';
                        /* translators: %s: number of events */
                        echo '<p>' . esc_html( sprintf( __( 'No issues detected. Your data is healthy with %s events.', 'opti-behavior' ), number_format($event_count) ) ) . '</p>';
                        echo '</div>';
                    });
                }
            }
        }

        /**
         * Render data protection status section
         */
        private function render_data_protection_status_impl() {
            global $wpdb;

            // Get data protection status
            $protection_status = get_option('opti_behavior_heatmap_data_protection', array());
            $last_check = isset($protection_status['last_check']) ? $protection_status['last_check'] : 0;
            $event_count = isset($protection_status['event_count']) ? $protection_status['event_count'] : 0;
            $accessible_count = isset($protection_status['accessible_count']) ? $protection_status['accessible_count'] : 0;
            $auto_fixed = isset($protection_status['auto_fixed']) ? $protection_status['auto_fixed'] : array();

            // Get current database stats
            $current_events = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events");
            $current_pages = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_pages");

            ?>
            <div class="opti-behavior-settings-form">
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="shield"></i></span>
                            <?php esc_html_e( 'Data Protection & Auto-Recovery', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description">
                            <?php esc_html_e( 'This plugin includes automatic data protection that prevents data loss when the plugin is disabled, renamed, or moved. The system runs integrity checks and automatically recovers your data if any issues are detected.', 'opti-behavior' ); ?>
                        </p>
                    </div>

                <div class="protection-stats-grid">
                    <div class="protection-stat-card">
                        <div class="stat-label"><?php esc_html_e( 'Total Events', 'opti-behavior' ); ?></div>
                        <div class="stat-value"><?php echo number_format($current_events); ?></div>
                    </div>

                    <div class="protection-stat-card">
                        <div class="stat-label"><?php esc_html_e( 'Total Pages', 'opti-behavior' ); ?></div>
                        <div class="stat-value"><?php echo number_format($current_pages); ?></div>
                    </div>

                    <div class="protection-stat-card">
                        <div class="stat-label"><?php esc_html_e( 'Last Check', 'opti-behavior' ); ?></div>
                        <div class="stat-value stat-value-small">
                            <?php
                            if ($last_check > 0) {
                                /* translators: %s: time ago string */
                                echo esc_html( sprintf( __( '%s ago', 'opti-behavior' ), human_time_diff($last_check, current_time('timestamp')) ) );
                            } else {
                                esc_html_e( 'Never', 'opti-behavior' );
                            }
                            ?>
                        </div>
                    </div>

                    <div class="protection-stat-card">
                        <div class="stat-label"><?php esc_html_e( 'Status', 'opti-behavior' ); ?></div>
                        <div class="stat-value stat-value-small stat-value-success">
                            <?php echo !empty($auto_fixed) ? esc_html__( '✅ Auto-Fixed', 'opti-behavior' ) : esc_html__( '✅ Healthy', 'opti-behavior' ); ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($auto_fixed)): ?>
                <div class="protection-alert protection-alert-success">
                    <strong><?php esc_html_e( '✅ Auto-Recovery Completed:', 'opti-behavior' ); ?></strong>
                    <ul class="protection-alert-list">
                        <?php foreach ($auto_fixed as $fix): ?>
                            <li><?php echo esc_html(str_replace('_', ' ', ucfirst($fix))); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <div class="protection-actions">
                    <form method="post" class="optibehavior-inline-form-block">
                        <?php wp_nonce_field('opti_behavior_manual_recovery', 'opti_behavior_recovery_nonce'); ?>
                        <button type="submit" name="opti_behavior_manual_recovery" class="btn-save">
                            <span class="btn-icon"><i data-lucide="refresh-cw"></i></span>
                            <?php esc_html_e( 'Run Manual Data Check', 'opti-behavior' ); ?>
                        </button>
                    </form>
                    <p class="protection-help-text">
                        <?php esc_html_e( 'Click this button if you suspect data integrity issues. The system will scan and automatically fix any problems.', 'opti-behavior' ); ?>
                    </p>
                </div>
                </div>
            </div>
            <?php
        }

        /**
         * Render debug settings section
         */
        private function render_debug_settings_impl() {
            $debug_manager = $this->heatmap->get_debug_manager();
            $debug_settings = $debug_manager->get_settings();
            $log_file_path = $debug_manager->get_log_file_path();
            $log_file_size = $debug_manager->get_log_file_size();
            ?>
            <div class="opti-behavior-settings-form">
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="bug"></i></span>
                            <?php esc_html_e( 'Debug & Logging Settings', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description">
                            <?php esc_html_e( 'Configure debug logging for PHP and JavaScript. Enable debugging to troubleshoot issues and monitor plugin behavior. Logs are stored securely and can be viewed or downloaded below.', 'opti-behavior' ); ?>
                        </p>
                    </div>

                    <form method="post" class="debug-settings-form">
                        <?php wp_nonce_field('opti_behavior_debug_settings', 'opti_behavior_debug_nonce'); ?>

                    <div class="debug-subsections">
                        <!-- PHP Debug Settings -->
                        <div class="debug-subsection">
                            <h4 class="debug-subsection-title">
                                <span class="subsection-icon">🔧</span> <?php esc_html_e( 'PHP Debug Settings', 'opti-behavior' ); ?>
                            </h4>

                            <div class="debug-field">
                                <label class="debug-checkbox-label">
                                    <input type="checkbox" name="php_debug_enabled" value="1" <?php checked($debug_settings['php_debug_enabled'], true); ?>>
                                    <span class="checkbox-text"><?php esc_html_e( 'Enable PHP Debug Logging', 'opti-behavior' ); ?></span>
                                </label>
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Log PHP errors, warnings, and debug messages to custom log file', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-field">
                                <label class="debug-label"><?php esc_html_e( 'Log Level', 'opti-behavior' ); ?></label>
                                <select name="log_level" class="debug-select">
                                    <option value="error" <?php selected($debug_settings['log_level'], 'error'); ?>><?php esc_html_e( 'Error Only', 'opti-behavior' ); ?></option>
                                    <option value="warning" <?php selected($debug_settings['log_level'], 'warning'); ?>><?php esc_html_e( 'Warning & Error', 'opti-behavior' ); ?></option>
                                    <option value="info" <?php selected($debug_settings['log_level'], 'info'); ?>><?php esc_html_e( 'Info, Warning & Error', 'opti-behavior' ); ?></option>
                                    <option value="debug" <?php selected($debug_settings['log_level'], 'debug'); ?>><?php esc_html_e( 'Debug (All Messages)', 'opti-behavior' ); ?></option>
                                </select>
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Higher levels include more detailed logging', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-field">
                                <label class="debug-checkbox-label">
                                    <input type="checkbox" name="log_to_file" value="1" <?php checked($debug_settings['log_to_file'], true); ?>>
                                    <span class="checkbox-text"><?php esc_html_e( 'Log to File', 'opti-behavior' ); ?></span>
                                </label>
                            </div>

                            <div class="debug-field">
                                <label class="debug-checkbox-label">
                                    <input type="checkbox" name="log_to_console" value="1" <?php checked($debug_settings['log_to_console'], true); ?>>
                                    <span class="checkbox-text"><?php esc_html_e( 'Log to Browser Console (AJAX)', 'opti-behavior' ); ?></span>
                                </label>
                            </div>
                        </div>

                        <!-- JavaScript Debug Settings -->
                        <div class="debug-subsection">
                            <h4 class="debug-subsection-title">
                                <span class="subsection-icon"><i data-lucide="scroll-text"></i></span> <?php esc_html_e( 'JavaScript Debug Settings', 'opti-behavior' ); ?>
                            </h4>

                            <div class="debug-field">
                                <label class="debug-checkbox-label">
                                    <input type="checkbox" name="js_debug_enabled" value="1" <?php checked($debug_settings['js_debug_enabled'], true); ?>>
                                    <span class="checkbox-text"><?php esc_html_e( 'Enable JavaScript Debug Logging', 'opti-behavior' ); ?></span>
                                </label>
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Output debug messages to browser console with timestamps and formatting', 'opti-behavior' ); ?>
                                </p>
                            </div>
                        </div>

                        <!-- Log File Settings -->
                        <div class="debug-subsection">
                            <h4 class="debug-subsection-title">
                                <span class="subsection-icon">📁</span> <?php esc_html_e( 'Log File Settings', 'opti-behavior' ); ?>
                            </h4>

                            <div class="debug-field">
                                <label class="debug-label"><?php esc_html_e( 'Custom Log Path', 'opti-behavior' ); ?></label>
                                <?php $upload_dir = wp_upload_dir(); ?>
                                <input type="text" name="custom_log_path" value="<?php echo esc_attr($debug_settings['custom_log_path']); ?>" placeholder="<?php echo esc_attr($upload_dir['basedir']); ?>" class="debug-input debug-input-monospace">
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Leave empty to use default uploads directory. Must be an absolute path.', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-field">
                                <label class="debug-label"><?php esc_html_e( 'Log Folder Name', 'opti-behavior' ); ?></label>
                                <input type="text" name="log_folder" value="<?php echo esc_attr($debug_settings['log_folder']); ?>" placeholder="opti-behavior-logs" class="debug-input debug-input-medium">
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Folder name within the log path where logs will be stored', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-field">
                                <label class="debug-label"><?php esc_html_e( 'Max Log File Size (MB)', 'opti-behavior' ); ?></label>
                                <input type="number" name="max_log_size" value="<?php echo esc_attr($debug_settings['max_log_size']); ?>" min="1" max="100" class="debug-input debug-input-small">
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Log file will be rotated when it exceeds this size', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-field">
                                <label class="debug-checkbox-label">
                                    <input type="checkbox" name="auto_cleanup" value="1" <?php checked($debug_settings['auto_cleanup'], true); ?>>
                                    <span class="checkbox-text"><?php esc_html_e( 'Auto-Cleanup Old Logs', 'opti-behavior' ); ?></span>
                                </label>
                            </div>

                            <div class="debug-field">
                                <label class="debug-label"><?php esc_html_e( 'Cleanup After (Days)', 'opti-behavior' ); ?></label>
                                <input type="number" name="cleanup_days" value="<?php echo esc_attr($debug_settings['cleanup_days']); ?>" min="1" max="365" class="debug-input debug-input-small">
                                <p class="debug-field-description">
                                    <?php esc_html_e( 'Automatically delete log files older than this many days', 'opti-behavior' ); ?>
                                </p>
                            </div>

                            <div class="debug-log-info">
                                <p class="debug-log-info-title"><?php esc_html_e( 'Current Log File:', 'opti-behavior' ); ?></p>
                                <p class="debug-log-info-path">
                                    <?php echo esc_html($log_file_path); ?>
                                </p>
                                <p class="debug-log-info-size">
                                    <strong><?php esc_html_e( 'Size:', 'opti-behavior' ); ?></strong> <?php echo esc_html($log_file_size); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="debug-actions">
                        <button type="submit" name="opti_behavior_debug_settings_submit" class="btn-save">
                            <span class="btn-icon">💾</span>
                            <?php esc_html_e( 'Save Debug Settings', 'opti-behavior' ); ?>
                        </button>
                    </div>
                </form>

                <!-- Log Management -->
                <div class="debug-log-management">
                    <h4 class="debug-log-management-title"><?php esc_html_e( 'Log Management', 'opti-behavior' ); ?></h4>

                    <div class="debug-log-actions">
                        <button type="button" id="opti-behavior-view-log-btn" class="btn-secondary">
                            <span class="btn-icon">👁️</span>
                            <?php esc_html_e( 'View Log', 'opti-behavior' ); ?>
                        </button>
                        <a href="<?php echo esc_url(add_query_arg('opti_behavior_download_log', '1', admin_url('admin.php?page=opti-behavior-settings'))); ?>" class="btn-secondary">
                            <span class="btn-icon">⬇️</span>
                            <?php esc_html_e( 'Download Log', 'opti-behavior' ); ?>
                        </a>
                        <form method="post" class="optibehavior-inline-form-block optibehavior-delete-form" data-confirm="<?php echo esc_attr__('Are you sure you want to clear the debug log?', 'opti-behavior'); ?>">
                            <?php wp_nonce_field('opti_behavior_clear_log', 'opti_behavior_clear_log_nonce'); ?>
                            <button type="submit" name="opti_behavior_clear_debug_log" class="btn-secondary">
                                <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                <?php esc_html_e( 'Clear Log', 'opti-behavior' ); ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Log Viewer Modal -->
                <div id="opti-behavior-log-viewer">
                    <div class="log-viewer-container">
                        <div class="log-viewer-header">
                            <h3><?php esc_html_e( 'Debug Log Viewer', 'opti-behavior' ); ?></h3>
                            <button class="button opti-behavior-log-close-btn"><?php esc_html_e( '✕ Close', 'opti-behavior' ); ?></button>
                        </div>
                        <div class="log-viewer-content">
                            <pre id="opti-behavior-log-content"></pre>
                        </div>
                    </div>
                </div>
                <!-- Note: Debug log viewer script is now properly enqueued via wp_add_inline_script() in render_settings_impl() method -->
                </div>
            </div>
            <?php
        }

        /**
         * Handle debug settings save
         */
        private function handle_debug_settings_save_impl() {
            $debug_manager = $this->heatmap->get_debug_manager();

            // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in calling function (line 28)
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash not needed for sanitize_text_field
            $settings = array(
                'php_debug_enabled' => isset($_POST['php_debug_enabled']),
                'js_debug_enabled'  => isset($_POST['js_debug_enabled']),
                'log_to_file'       => isset($_POST['log_to_file']),
                'log_to_console'    => isset($_POST['log_to_console']),
                'log_level'         => sanitize_text_field($_POST['log_level'] ?? 'info'),
                'custom_log_path'   => sanitize_text_field($_POST['custom_log_path'] ?? ''),
                'log_folder'        => sanitize_text_field($_POST['log_folder'] ?? 'opti-behavior-logs'),
                'max_log_size'      => absint($_POST['max_log_size'] ?? 10),
                'auto_cleanup'      => isset($_POST['auto_cleanup']),
                'cleanup_days'      => absint($_POST['cleanup_days'] ?? 30),
            );
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            // phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

            $debug_manager->save_settings($settings);

            add_action('admin_notices', function() {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Debug settings saved successfully!', 'opti-behavior' ) . '</p></div>';
            });
        }

        /**
         * Handle clear debug log
         */
        private function handle_clear_debug_log_impl() {
            $debug_manager = $this->heatmap->get_debug_manager();
            $debug_manager->clear_log();

            add_action('admin_notices', function() {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Debug log cleared successfully!', 'opti-behavior' ) . '</p></div>';
            });
        }

        /**
         * Render file storage settings tab
         */
        private function render_file_storage_tab() {
            $file_storage = $this->heatmap->get_file_storage();
            $archiver = $this->heatmap->get_data_archiver();

            if (!$file_storage) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'File storage system not available.', 'opti-behavior' ) . '</p></div>';
                return;
            }

            $settings = $file_storage->get_settings();
            $stats = $file_storage->get_storage_stats();
            $archiver_stats = $archiver->get_stats();
            ?>
            <form method="post" action="" class="opti-behavior-settings-form">
                <?php wp_nonce_field('opti_behavior_file_storage_settings', 'opti_behavior_file_storage_nonce'); ?>

                <!-- Storage Health Overview -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="database"></i></span>
                            <?php esc_html_e( 'Storage Health', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Current storage usage and system status', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="storage-stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon">💾</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo esc_html( size_format( $stats['total_size'] ) ); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Total Storage Used', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">📁</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo number_format($stats['file_count']); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Total Files', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon"><i data-lucide="video"></i></div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo number_format($stats['recordings_count']); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Recording Files', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon"><i data-lucide="activity"></i></div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo number_format($stats['events_count']); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Event Files', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="storage-stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon">🗄️</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo number_format($archiver_stats['db_recordings']); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Database Recordings', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">📂</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo number_format($archiver_stats['file_recordings']); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'File-Based Recordings', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">⏰</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo esc_html( $archiver_stats['next_cleanup'] ? gmdate( 'M d, H:i', $archiver_stats['next_cleanup'] ) : __( 'Not scheduled', 'opti-behavior' ) ); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Next Cleanup', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">🔍</div>
                            <div class="stat-content">
                                <div class="stat-value"><?php echo esc_html( $archiver_stats['next_storage_check'] ? gmdate( 'M d, H:i', $archiver_stats['next_storage_check'] ) : __( 'Not scheduled', 'opti-behavior' ) ); ?></div>
                                <div class="stat-label"><?php esc_html_e( 'Next Storage Check', 'opti-behavior' ); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Storage Mode -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="video"></i></span>
                            <?php esc_html_e( 'Storage Mode', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Choose how to store recordings and events data', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Storage Type', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'File storage recommended for high-traffic sites (30K+ visits/day)', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="radio-group">
                                    <label class="radio-option">
                                        <input type="radio" name="storage_mode" value="file" <?php checked($settings['storage_mode'], 'file'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'File Storage', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Store data in organized files (Recommended)', 'opti-behavior' ); ?></span>
                                    </label>
                                    <label class="radio-option">
                                        <input type="radio" name="storage_mode" value="database" <?php checked($settings['storage_mode'], 'database'); ?>>
                                        <span class="radio-label"><?php esc_html_e( 'Database Storage', 'opti-behavior' ); ?></span>
                                        <span class="radio-description"><?php esc_html_e( 'Store data in MySQL database (Legacy)', 'opti-behavior' ); ?></span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Compression', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Enable gzip compression (saves 80-90% disk space)', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="toggle-switch">
                                    <input type="checkbox" name="compression" value="1" <?php checked($settings['compression'], true); ?> id="compression_toggle">
                                    <label for="compression_toggle" class="toggle-label">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Data Retention -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon">🗓️</span>
                            <?php esc_html_e( 'Data Retention', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Configure how long to keep data before automatic deletion', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Retention Period', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Data older than this will be automatically deleted', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="input-with-suffix">
                                    <input type="number" name="retention_days" value="<?php echo esc_attr($settings['retention_days']); ?>" min="1" max="730" class="number-input">
                                    <span class="input-suffix"><?php esc_html_e( 'days', 'opti-behavior' ); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Auto Cleanup', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Automatically delete old files daily', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="toggle-switch">
                                    <input type="checkbox" name="auto_cleanup" value="1" <?php checked($settings['auto_cleanup'], true); ?> id="auto_cleanup_toggle">
                                    <label for="auto_cleanup_toggle" class="toggle-label">
                                        <span class="toggle-slider"></span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Storage Limits -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon">📏</span>
                            <?php esc_html_e( 'Storage Limits', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Prevent unlimited storage growth', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Maximum Storage Size', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Delete oldest files when this limit is exceeded', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="input-with-suffix">
                                    <input type="number" name="max_storage_mb" value="<?php echo esc_attr($settings['max_storage_mb']); ?>" min="100" max="100000" step="100" class="number-input">
                                    <span class="input-suffix"><?php esc_html_e( 'MB', 'opti-behavior' ); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Manual Cleanup -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon">🧹</span>
                            <?php esc_html_e( 'Manual Cleanup', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Manually clean up old recording files', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Delete Recordings Before Date', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Remove all recordings created before this date', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <input type="date" name="cleanup_before_date" id="cleanup_before_date" class="date-input" max="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>">
                                <button type="button" id="cleanup_by_date_btn" class="btn-secondary">
                                    <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                    <?php esc_html_e( 'Delete Old Recordings', 'opti-behavior' ); ?>
                                </button>
                            </div>
                        </div>

                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Delete Short Recordings', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( 'Remove recordings shorter than specified duration', 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <div class="input-with-suffix">
                                    <input type="number" name="min_duration_seconds" id="min_duration_seconds" value="5" min="1" max="300" class="number-input">
                                    <span class="input-suffix"><?php esc_html_e( 'seconds', 'opti-behavior' ); ?></span>
                                </div>
                                <button type="button" id="cleanup_by_duration_btn" class="btn-secondary">
                                    <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                    <?php esc_html_e( 'Delete Short Recordings', 'opti-behavior' ); ?>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="cleanup_result"></div>
                </div>

                <!-- Orphaned Files Cleanup -->
                <div class="settings-section">
                    <div class="section-header">
                        <h3 class="section-title">
                            <span class="section-icon"><i data-lucide="trash-2"></i></span>
                            <?php esc_html_e( 'Orphaned Files Cleanup', 'opti-behavior' ); ?>
                        </h3>
                        <p class="section-description"><?php esc_html_e( 'Clean up recording files that have no database records', 'opti-behavior' ); ?></p>
                    </div>

                    <div class="settings-grid">
                        <div class="setting-item">
                            <label class="setting-label">
                                <span class="label-text"><?php esc_html_e( 'Delete Orphaned Files', 'opti-behavior' ); ?></span>
                                <span class="label-description"><?php esc_html_e( "Remove all recording files that don't have corresponding database entries", 'opti-behavior' ); ?></span>
                            </label>
                            <div class="setting-control">
                                <button type="button" id="cleanup_orphaned_files_btn" class="btn-secondary">
                                    <span class="btn-icon"><i data-lucide="trash-2"></i></span>
                                    <?php esc_html_e( 'Delete Orphaned Files', 'opti-behavior' ); ?>
                                </button>
                                <p class="description optibehavior-description-spacing">
                                    <strong><?php esc_html_e( 'Warning:', 'opti-behavior' ); ?></strong> <?php esc_html_e( "This will permanently delete all .json.gz files in the recordings directory that don't have matching database records.", 'opti-behavior' ); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div id="orphaned_cleanup_result"></div>
                </div>

                <!-- Save Button -->
                <div class="settings-actions">
                    <button type="submit" name="opti_behavior_file_storage_submit" class="btn-save">
                        <span class="btn-icon"><i data-lucide="video"></i></span>
                        <?php esc_html_e( 'Save Recording Settings', 'opti-behavior' ); ?>
                    </button>
                </div>
            </form>
            <!-- Note: Storage stats styles and cleanup scripts are now properly enqueued via wp_add_inline_style() and wp_add_inline_script() in render_settings_impl() method -->
            <?php
        }

        /**
         * Handle file storage settings save
         */
        private function handle_file_storage_settings_save_impl() {
            $file_storage = $this->heatmap->get_file_storage();

            if (!$file_storage) {
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'File storage system not available.', 'opti-behavior' ) . '</p></div>';
                });
                return;
            }

            // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in calling function (line 68)
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- wp_unslash not needed for sanitize_text_field
            $new_settings = array(
                'storage_mode'   => sanitize_text_field($_POST['storage_mode'] ?? 'file'),
                'compression'    => isset($_POST['compression']),
                'retention_days' => absint($_POST['retention_days'] ?? 30),
                'max_storage_mb' => absint($_POST['max_storage_mb'] ?? 5000),
                'auto_cleanup'   => isset($_POST['auto_cleanup']),
            );
            // phpcs:enable WordPress.Security.NonceVerification.Missing
            // phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

            $file_storage->update_settings($new_settings);

            add_action('admin_notices', function() {
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'File storage settings saved successfully!', 'opti-behavior' ) . '</p></div>';
            });
        }

        /**
         * Render Pro upgrade message for locked features
         */
        private function render_pro_upgrade_message($feature_name) {
            ?>
            <div class="pro-upgrade-container">
                <div class="pro-upgrade-card">
                    <div class="pro-upgrade-icon">🔒</div>
                    <h2 class="pro-upgrade-title"><?php echo esc_html($feature_name); ?> - <?php esc_html_e( 'Pro Feature', 'opti-behavior' ); ?></h2>
                    <p class="pro-upgrade-description">
                        <?php esc_html_e( 'This feature is available in', 'opti-behavior' ); ?> <strong><?php esc_html_e( 'Opti-Behavior Pro', 'opti-behavior' ); ?></strong>. <?php esc_html_e( 'Upgrade to unlock advanced file storage capabilities including:', 'opti-behavior' ); ?>
                    </p>
                    <ul class="pro-upgrade-features">
                        <li>✅ <?php esc_html_e( 'File-based storage to prevent database bloat', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Automatic compression (saves 80-90% disk space)', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Hierarchical file organization by date/hour', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Manual cleanup tools (by date or duration)', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Storage health monitoring dashboard', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Automatic retention and cleanup policies', 'opti-behavior' ); ?></li>
                        <li>✅ <?php esc_html_e( 'Support for high-traffic sites (30K+ visits/day)', 'opti-behavior' ); ?></li>
                    </ul>
                    <div class="pro-upgrade-actions">
                        <a href="#" class="button button-primary button-large pro-upgrade-button">
                            🚀 <?php esc_html_e( 'Upgrade to Pro', 'opti-behavior' ); ?>
                        </a>
                        <a href="#" class="button button-secondary button-large">
                            <?php esc_html_e( 'Learn More', 'opti-behavior' ); ?>
                        </a>
                    </div>
                </div>
            </div>
            <!-- Note: Pro upgrade card styles are now properly enqueued via wp_add_inline_style() in render_settings_impl() method -->
            <?php
        }

        /**
         * Handle traffic classification settings save
         */
        private function handle_traffic_settings_save_impl() {
            // Verify nonce
            if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'opti_behavior_traffic_settings_submit' ) ) {
                wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) );
            }

            // Check user permissions
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) );
            }

            // Get and sanitize settings
            $traffic_settings = isset( $_POST['opti_behavior_traffic'] ) ? map_deep( wp_unslash( $_POST['opti_behavior_traffic'] ), 'sanitize_text_field' ) : array();

            $settings = array(
                'bot_detection_enabled'       => isset( $traffic_settings['bot_detection_enabled'] ) ? true : false,
                'automated_detection_enabled' => isset( $traffic_settings['automated_detection_enabled'] ) ? true : false,
                'spam_detection_enabled'      => isset( $traffic_settings['spam_detection_enabled'] ) ? true : false,
                'spam_duration_threshold'     => isset( $traffic_settings['spam_duration_threshold'] ) ? intval( $traffic_settings['spam_duration_threshold'] ) : 3,
                'spam_bounce_threshold'       => isset( $traffic_settings['spam_bounce_threshold'] ) ? intval( $traffic_settings['spam_bounce_threshold'] ) : 100,
                'custom_bot_patterns'         => array(),
            );

            // Validate thresholds
            if ( $settings['spam_duration_threshold'] < 1 ) {
                $settings['spam_duration_threshold'] = 1;
            }
            if ( $settings['spam_duration_threshold'] > 60 ) {
                $settings['spam_duration_threshold'] = 60;
            }
            if ( $settings['spam_bounce_threshold'] < 0 ) {
                $settings['spam_bounce_threshold'] = 0;
            }
            if ( $settings['spam_bounce_threshold'] > 100 ) {
                $settings['spam_bounce_threshold'] = 100;
            }

            // Parse custom bot patterns (already unslashed and sanitized above)
            if ( isset( $traffic_settings['custom_bot_patterns'] ) && ! empty( $traffic_settings['custom_bot_patterns'] ) ) {
                $patterns_text = $traffic_settings['custom_bot_patterns'];
                $patterns = explode( "\n", $patterns_text );
                foreach ( $patterns as $pattern ) {
                    $pattern = trim( $pattern );
                    if ( ! empty( $pattern ) ) {
                        $settings['custom_bot_patterns'][] = $pattern;
                    }
                }
            }

            // Save settings
            update_option( 'opti_behavior_traffic_settings', $settings );

            // Clear traffic classification cache
            global $wpdb;
            $wpdb->query( "DELETE FROM {$wpdb->prefix}options WHERE option_name LIKE '_transient_opti_behavior_traffic_class_%'" );
            $wpdb->query( "DELETE FROM {$wpdb->prefix}options WHERE option_name LIKE '_transient_timeout_opti_behavior_traffic_class_%'" );

            // Show success message
            add_settings_error(
                'opti_behavior_traffic_settings',
                'settings_updated',
                __( 'Traffic classification settings saved successfully.', 'opti-behavior' ),
                'updated'
            );
        }

        /**
         * Handle user intent rules save
         */
        private function handle_intent_rules_save_impl() {
            // Verify nonce
            if ( ! isset( $_POST['opti_behavior_intent_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_intent_nonce'] ) ), 'opti_behavior_intent_rules_submit' ) ) {
                wp_die( esc_html__( 'Security check failed', 'opti-behavior' ) );
            }

            // Check user permissions
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Insufficient permissions', 'opti-behavior' ) );
            }

            // Get and sanitize settings
            $intent_data = isset( $_POST['opti_behavior_intent'] ) ? map_deep( wp_unslash( $_POST['opti_behavior_intent'] ), 'sanitize_text_field' ) : array();

            $intent_rules = array(
                'low_intent' => array(
                    'time_spent' => isset( $intent_data['low_intent']['time_spent'] ) ? absint( $intent_data['low_intent']['time_spent'] ) : 10,
                    'clicks' => isset( $intent_data['low_intent']['clicks'] ) ? absint( $intent_data['low_intent']['clicks'] ) : 0,
                    'scroll_depth' => isset( $intent_data['low_intent']['scroll_depth'] ) ? absint( $intent_data['low_intent']['scroll_depth'] ) : 0,
                ),
                'medium_intent' => array(
                    'time_spent' => isset( $intent_data['medium_intent']['time_spent'] ) ? absint( $intent_data['medium_intent']['time_spent'] ) : 30,
                    'clicks' => isset( $intent_data['medium_intent']['clicks'] ) ? absint( $intent_data['medium_intent']['clicks'] ) : 1,
                    'scroll_depth' => isset( $intent_data['medium_intent']['scroll_depth'] ) ? absint( $intent_data['medium_intent']['scroll_depth'] ) : 15,
                ),
                'high_intent' => array(
                    'time_spent' => isset( $intent_data['high_intent']['time_spent'] ) ? absint( $intent_data['high_intent']['time_spent'] ) : 45,
                    'clicks' => isset( $intent_data['high_intent']['clicks'] ) ? absint( $intent_data['high_intent']['clicks'] ) : 2,
                    'scroll_depth' => isset( $intent_data['high_intent']['scroll_depth'] ) ? absint( $intent_data['high_intent']['scroll_depth'] ) : 50,
                ),
            );

            // Validate ranges
            foreach ( $intent_rules as $level => $rules ) {
                // Validate time_spent (0-3600 seconds)
                if ( $rules['time_spent'] < 0 ) {
                    $intent_rules[ $level ]['time_spent'] = 0;
                }
                if ( $rules['time_spent'] > 3600 ) {
                    $intent_rules[ $level ]['time_spent'] = 3600;
                }

                // Validate clicks (0-100)
                if ( $rules['clicks'] < 0 ) {
                    $intent_rules[ $level ]['clicks'] = 0;
                }
                if ( $rules['clicks'] > 100 ) {
                    $intent_rules[ $level ]['clicks'] = 100;
                }

                // Validate scroll_depth (0-100%)
                if ( $rules['scroll_depth'] < 0 ) {
                    $intent_rules[ $level ]['scroll_depth'] = 0;
                }
                if ( $rules['scroll_depth'] > 100 ) {
                    $intent_rules[ $level ]['scroll_depth'] = 100;
                }
            }

            // Save settings
            update_option( 'opti_behavior_intent_rules', $intent_rules );

            // Show success message
            add_settings_error(
                'opti_behavior_settings',
                'settings_updated',
                __( 'User intent rules saved successfully.', 'opti-behavior' ),
                'updated'
            );
        }

        /**
         * Render Dashboard Settings tab
         */
        private function render_dashboard_settings_tab() {
            ?>
            <div class="opti-behavior-settings-form">
                <div class="settings-section">
                    <div class="section-header">
                        <h2 class="section-title">
                            <span class="section-icon"><i data-lucide="bar-chart-3"></i></span>
                            <?php esc_html_e( 'Dashboard Settings', 'opti-behavior' ); ?>
                        </h2>
                        <p class="section-description">
                            <?php esc_html_e( 'Configure dashboard behavior, traffic classification, and user intent detection rules.', 'opti-behavior' ); ?>
                        </p>
                    </div>

                    <!-- Category 1: Traffic Classification -->
                    <div class="settings-category">
                        <h3 class="category-title">
                            <span class="category-icon"><i data-lucide="traffic-cone"></i></span>
                            <?php esc_html_e( 'Traffic Classification', 'opti-behavior' ); ?>
                        </h3>
                        <?php $this->render_traffic_classification_category(); ?>
                    </div>

                    <!-- Category 2: User Intent Rules -->
                    <div class="settings-category">
                        <h3 class="category-title">
                            <span class="category-icon"><i data-lucide="target"></i></span>
                            <?php esc_html_e( 'User Intent Rules', 'opti-behavior' ); ?>
                        </h3>
                        <?php $this->render_user_intent_rules_category(); ?>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Render Traffic Classification category (moved from standalone tab)
         */
        private function render_traffic_classification_category() {
            $settings = get_option( 'opti_behavior_traffic_settings', array(
                'bot_detection_enabled'       => true,
                'automated_detection_enabled' => true,
                'spam_detection_enabled'      => true,
                'spam_duration_threshold'     => 3,
                'spam_bounce_threshold'       => 100,
                'custom_bot_patterns'         => array(),
            ) );

            $bot_enabled = isset( $settings['bot_detection_enabled'] ) ? (bool) $settings['bot_detection_enabled'] : true;
            $automated_enabled = isset( $settings['automated_detection_enabled'] ) ? (bool) $settings['automated_detection_enabled'] : true;
            $spam_enabled = isset( $settings['spam_detection_enabled'] ) ? (bool) $settings['spam_detection_enabled'] : true;
            $spam_duration = isset( $settings['spam_duration_threshold'] ) ? intval( $settings['spam_duration_threshold'] ) : 3;
            $spam_bounce = isset( $settings['spam_bounce_threshold'] ) ? intval( $settings['spam_bounce_threshold'] ) : 100;
            $custom_patterns = isset( $settings['custom_bot_patterns'] ) && is_array( $settings['custom_bot_patterns'] ) ? $settings['custom_bot_patterns'] : array();
            $custom_patterns_text = implode( "\n", $custom_patterns );
            ?>
            <form method="post" action="" class="opti-behavior-category-form">
                <?php wp_nonce_field( 'opti_behavior_traffic_settings_submit', '_wpnonce' ); ?>

                <p class="category-description"><?php esc_html_e( 'Configure how Opti-Behavior classifies different types of traffic.', 'opti-behavior' ); ?></p>

                <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Bot Detection', 'opti-behavior' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="opti_behavior_traffic[bot_detection_enabled]" value="1" <?php checked( $bot_enabled ); ?> />
                            <?php esc_html_e( 'Enable bot traffic detection', 'opti-behavior' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Detect and classify legitimate bots (search engines, social crawlers, SEO tools).', 'opti-behavior' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Automated Traffic Detection', 'opti-behavior' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="opti_behavior_traffic[automated_detection_enabled]" value="1" <?php checked( $automated_enabled ); ?> />
                            <?php esc_html_e( 'Enable automated traffic detection', 'opti-behavior' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Detect headless browsers, automation tools, and scripts (Selenium, Puppeteer, curl, etc.).', 'opti-behavior' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Spam Traffic Detection', 'opti-behavior' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="opti_behavior_traffic[spam_detection_enabled]" value="1" <?php checked( $spam_enabled ); ?> />
                            <?php esc_html_e( 'Enable spam traffic detection', 'opti-behavior' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Detect low-quality traffic based on session behavior patterns.', 'opti-behavior' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Spam Duration Threshold', 'opti-behavior' ); ?></th>
                    <td>
                        <input type="number" name="opti_behavior_traffic[spam_duration_threshold]" value="<?php echo esc_attr( $spam_duration ); ?>" min="1" max="60" step="1" class="small-text" />
                        <span><?php esc_html_e( 'seconds', 'opti-behavior' ); ?></span>
                        <p class="description"><?php esc_html_e( 'Sessions shorter than this duration may be classified as spam.', 'opti-behavior' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Spam Bounce Threshold', 'opti-behavior' ); ?></th>
                    <td>
                        <input type="number" name="opti_behavior_traffic[spam_bounce_threshold]" value="<?php echo esc_attr( $spam_bounce ); ?>" min="0" max="100" step="1" class="small-text" />
                        <span>%</span>
                        <p class="description"><?php esc_html_e( 'Bounce rate threshold for spam detection (100% = immediate exit).', 'opti-behavior' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Custom Bot Patterns', 'opti-behavior' ); ?></th>
                    <td>
                        <textarea name="opti_behavior_traffic[custom_bot_patterns]" rows="5" cols="50" class="large-text code"><?php echo esc_textarea( $custom_patterns_text ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'Enter custom user agent patterns to detect as bots (one per line). Example: MyCustomBot', 'opti-behavior' ); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button( __( 'Save Traffic Settings', 'opti-behavior' ), 'primary', 'opti_behavior_traffic_settings_submit' ); ?>
            </form>
            <?php
        }

        /**
         * Render User Intent Rules category
         */
        private function render_user_intent_rules_category() {
            $intent_rules = get_option( 'opti_behavior_intent_rules', array(
                'low_intent' => array(
                    'time_spent' => 10,
                    'clicks' => 0,
                    'scroll_depth' => 0,
                ),
                'medium_intent' => array(
                    'time_spent' => 30,
                    'clicks' => 1,
                    'scroll_depth' => 15,
                ),
                'high_intent' => array(
                    'time_spent' => 45,
                    'clicks' => 2,
                    'scroll_depth' => 50,
                ),
            ) );

            $low_intent = isset( $intent_rules['low_intent'] ) ? $intent_rules['low_intent'] : array();
            $medium_intent = isset( $intent_rules['medium_intent'] ) ? $intent_rules['medium_intent'] : array();
            $high_intent = isset( $intent_rules['high_intent'] ) ? $intent_rules['high_intent'] : array();
            ?>
            <form method="post" action="" class="opti-behavior-category-form">
                <?php wp_nonce_field( 'opti_behavior_intent_rules_submit', 'opti_behavior_intent_nonce' ); ?>

                <p class="category-description"><?php esc_html_e( 'Define rules for classifying user intent levels based on engagement metrics. A visitor is classified as high/medium intent if they meet at least 2 out of 3 criteria below.', 'opti-behavior' ); ?></p>

                <!-- Low Intent Rules -->
                <div class="intent-level-section">
                    <h4 class="intent-level-title">
                        <span class="intent-icon" style="color: #dc3545;"><i data-lucide="circle"></i></span>
                        <?php esc_html_e( 'Low Intent', 'opti-behavior' ); ?>
                    </h4>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Time Spent (seconds)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[low_intent][time_spent]"
                                       value="<?php echo esc_attr( isset( $low_intent['time_spent'] ) ? $low_intent['time_spent'] : 10 ); ?>"
                                       min="0" max="3600" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for time spent consideration. Values below this are counted toward low intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Number of Clicks', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[low_intent][clicks]"
                                       value="<?php echo esc_attr( isset( $low_intent['clicks'] ) ? $low_intent['clicks'] : 0 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for clicks consideration. Values below this are counted toward low intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Scroll Depth (%)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[low_intent][scroll_depth]"
                                       value="<?php echo esc_attr( isset( $low_intent['scroll_depth'] ) ? $low_intent['scroll_depth'] : 0 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for scroll depth consideration. Values below this are counted toward low intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Medium Intent Rules -->
                <div class="intent-level-section">
                    <h4 class="intent-level-title">
                        <span class="intent-icon" style="color: #ffc107;"><i data-lucide="circle"></i></span>
                        <?php esc_html_e( 'Medium Intent', 'opti-behavior' ); ?>
                    </h4>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Time Spent (seconds)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[medium_intent][time_spent]"
                                       value="<?php echo esc_attr( isset( $medium_intent['time_spent'] ) ? $medium_intent['time_spent'] : 30 ); ?>"
                                       min="0" max="3600" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for time spent. Meeting 2 out of 3 medium thresholds = medium intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Number of Clicks', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[medium_intent][clicks]"
                                       value="<?php echo esc_attr( isset( $medium_intent['clicks'] ) ? $medium_intent['clicks'] : 1 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for clicks. Meeting 2 out of 3 medium thresholds = medium intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Scroll Depth (%)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[medium_intent][scroll_depth]"
                                       value="<?php echo esc_attr( isset( $medium_intent['scroll_depth'] ) ? $medium_intent['scroll_depth'] : 15 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for scroll depth. Meeting 2 out of 3 medium thresholds = medium intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- High Intent Rules -->
                <div class="intent-level-section">
                    <h4 class="intent-level-title">
                        <span class="intent-icon" style="color: #28a745;"><i data-lucide="circle"></i></span>
                        <?php esc_html_e( 'High Intent', 'opti-behavior' ); ?>
                    </h4>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Time Spent (seconds)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[high_intent][time_spent]"
                                       value="<?php echo esc_attr( isset( $high_intent['time_spent'] ) ? $high_intent['time_spent'] : 45 ); ?>"
                                       min="0" max="3600" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for time spent. Meeting 2 out of 3 high thresholds = high intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Number of Clicks', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[high_intent][clicks]"
                                       value="<?php echo esc_attr( isset( $high_intent['clicks'] ) ? $high_intent['clicks'] : 2 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for clicks. Meeting 2 out of 3 high thresholds = high intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Scroll Depth (%)', 'opti-behavior' ); ?></th>
                            <td>
                                <input type="number" name="opti_behavior_intent[high_intent][scroll_depth]"
                                       value="<?php echo esc_attr( isset( $high_intent['scroll_depth'] ) ? $high_intent['scroll_depth'] : 50 ); ?>"
                                       min="0" max="100" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Threshold for scroll depth. Meeting 2 out of 3 high thresholds = high intent.', 'opti-behavior' ); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>

                <?php submit_button( esc_html__( 'Save User Intent Rules', 'opti-behavior' ), 'primary', 'opti_behavior_intent_rules_submit' ); ?>
            </form>
            <?php
        }


    }
}

