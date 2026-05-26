<?php
/**
 * AJAX Handlers Trait
 *
 * Groups AJAX handlers for dashboard and analytics functionality.
 *
 * @package Opti_Behavior
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX Handlers Trait
 *
 * Provides AJAX handler methods for dashboard operations.
 *
 * @since 1.0.0
 */
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
if ( ! trait_exists( 'opti_behavior_Ajax_Handlers_Trait' ) ) {
	trait Opti_Behavior_Ajax_Handlers_Trait {
		/**
		 * AJAX handler for heatmaps table.
		 *
		 * @since 1.0.0
		 * @global wpdb $wpdb WordPress database abstraction object.
		 */
		private function ajax_heatmaps_table_impl() {
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) );
            }
            $orderby = isset($_POST['orderby']) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'last_updated';
            $order   = isset($_POST['order']) ? strtolower( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'desc';
            $page    = isset($_POST['paged']) ? max(1, intval( wp_unslash( $_POST['paged'] ) )) : 1;
            $per_page = isset($_POST['per_page']) ? max(1, intval( wp_unslash( $_POST['per_page'] ) )) : 5;
            $period  = isset($_POST['period']) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start   = isset($_POST['start_date']) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end     = isset($_POST['end_date']) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
            $search  = isset($_POST['search']) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

            // Debug logging
            $debug_manager = $this->heatmap->get_debug_manager();
            $debug_manager->log( 'ajax_heatmaps_table params - orderby=' . $orderby . ' order=' . $order . ' page=' . $page . ' per_page=' . $per_page . ' period=' . $period, 'debug', 'ajax' );

            // Debug: bypass transient cache to ensure fresh HTML every request
            ob_start();
            $this->render_heatmap_table_inner( compact('orderby','order','page','per_page','period','start','end','search') );
            $html = ob_get_clean();

            // Debug: log HTML length and check for data
            $debug_manager->log( 'Generated HTML length: ' . strlen( $html ), 'debug', 'ajax' );
            $debug_manager->log( 'HTML contains "No heatmaps available": ' . ( strpos( $html, 'No heatmaps available' ) !== false ? 'YES' : 'NO' ), 'debug', 'ajax' );

            wp_send_json_success( array( 'html' => $html ) );
        }

        /**
         * AJAX handler for heatmaps sessions.
         *
         * @since 1.0.0
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_heatmaps_sessions_impl() {
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) );
            }
            // Unslash first, then sanitize with intval
            $pageIds = isset($_POST['page_ids']) && is_array($_POST['page_ids']) ? array_map('intval', wp_unslash( $_POST['page_ids'] ) ) : array();
            $period  = isset($_POST['period']) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start   = isset($_POST['start_date']) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end     = isset($_POST['end_date']) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
            if ($period === 'custom' && $start && $end) { $start_date = $start.' 00:00:00'; $end_date = $end.' 23:59:59'; }
            else { $range = $this->get_date_range($period); $start_date = $range['start']; $end_date = $range['end']; }
            $debug_manager = $this->heatmap->get_debug_manager();
            $debug_manager->log( 'ajax_heatmaps_sessions ids=' . wp_json_encode( $pageIds ) . ' period=' . $period . ' start=' . $start_date . ' end=' . $end_date, 'debug', 'ajax' );
            $map = $this->batch_sessions_counts_by_page($pageIds, $start_date, $end_date);
            $debug_manager->log( 'ajax_heatmaps_sessions result=' . wp_json_encode( $map ), 'debug', 'ajax' );
            wp_send_json_success(array('sessions'=>$map));
        }

        /**
         * AJAX handler for dashboard data.
         *
         * Supports async widget loading via 'widget' parameter.
         * When widget is specified, returns only that widget's data.
         * When widget is not specified, returns minimal data (stats only).
         *
         * @since 1.0.0
         */
        private function ajax_dashboard_data_impl() {
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) );
            }

            $period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start = isset($_POST['start_date']) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : null;
            $end   = isset($_POST['end_date']) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : null;
            $widget = isset($_POST['widget']) ? sanitize_text_field( wp_unslash( $_POST['widget'] ) ) : '';

            // Get exclude_spam parameter - store globally for use in queries
            $exclude_spam = isset( $_POST['exclude_spam'] ) && sanitize_text_field( wp_unslash( $_POST['exclude_spam'] ) ) === '1';
            $GLOBALS['opti_behavior_exclude_spam'] = $exclude_spam;

            // If widget is specified, return only that widget's data
            if ( ! empty( $widget ) ) {
                $data = $this->get_widget_data( $widget, $period, $start, $end );
                wp_send_json_success( $data );
                return;
            }

            // Otherwise return full dashboard data (for backward compatibility)
            $data = $this->get_dashboard_data( $period, $start, $end );

            wp_send_json_success( $data );
        }

        /**
         * Get data for a specific widget.
         *
         * @since 1.0.0
         * @param string      $widget Widget identifier.
         * @param string      $period Period identifier.
         * @param string|null $start  Start date override.
         * @param string|null $end    End date override.
         * @return array Widget data.
         */
        private function get_widget_data( $widget, $period, $start = null, $end = null ) {
            if ( 'custom' === $period && $start && $end ) {
                $start_date = sanitize_text_field( $start ) . ' 00:00:00';
                $end_date   = sanitize_text_field( $end ) . ' 23:59:59';
            } else {
                $date_range = $this->get_date_range( $period );
                $start_date = $date_range['start'];
                $end_date   = $date_range['end'];
            }

            switch ( $widget ) {
                case 'sessions_chart':
                    return array( 'sessions_chart' => $this->get_sessions_chart_data( $start_date, $end_date ) );

                case 'browsers':
                    return array( 'browsers' => $this->get_browsers_data( $start_date, $end_date ) );

                case 'device_types':
                    return array( 'device_types' => $this->get_device_types_data( $start_date, $end_date ) );

                case 'operating_systems':
                    return array( 'operating_systems' => $this->get_operating_systems_data( $start_date, $end_date ) );

                case 'user_intent':
                    return array( 'user_intent' => method_exists( $this, 'get_user_intent_data' ) ? $this->get_user_intent_data( $start_date, $end_date ) : array() );

                case 'countries':
                    return array( 'countries' => $this->get_countries_data( $start_date, $end_date ) );

                case 'realtime':
                    return array(
                        'active_visitors' => $this->get_active_visitors(),
                        'recent_sessions' => $this->get_recent_sessions( 10 )
                    );

                case 'top_pages':
                    return array( 'top_pages' => $this->get_top_pages_data( $start_date, $end_date ) );

                case 'referrers':
                    return array( 'referrers' => $this->get_referrers_data( $start_date, $end_date ) );

                case 'screen_resolutions':
                    return array( 'screen_resolutions' => $this->get_screen_resolution_data( $start_date, $end_date ) );

                case 'traffic_classification':
                    return array( 'traffic_classification' => method_exists( $this, 'get_traffic_classification_data_impl' ) ? $this->get_traffic_classification_data_impl( $start_date, $end_date ) : array() );

                case 'bot_traffic':
                    return array( 'bot_traffic' => method_exists( $this, 'get_bot_traffic_data_impl' ) ? $this->get_bot_traffic_data_impl( $start_date, $end_date ) : array() );

                case 'new_vs_returning':
                    return array( 'new_vs_returning' => method_exists( $this, 'get_new_vs_returning_visitors_data_impl' ) ? $this->get_new_vs_returning_visitors_data_impl( $start_date, $end_date ) : array() );

                case 'visited_directories':
                    return array( 'visited_directories' => method_exists( $this, 'get_visited_directories_data_impl' ) ? $this->get_visited_directories_data_impl( $start_date, $end_date ) : array() );

                case 'new_registered_users':
                    return array( 'new_registered_users' => method_exists( $this, 'get_new_registered_users_data_impl' ) ? $this->get_new_registered_users_data_impl( $start_date, $end_date ) : array() );

                case 'summary_stats':
                    // Get summary stats for the stats cards (visitors, sessions, pageviews, etc.)
                    return $this->get_summary_stats_data( $start_date, $end_date );

                case 'top_users':
                    return array( 'top_users' => $this->get_top_engaged_users_data( $start_date, $end_date ) );

                default:
                    return array();
            }
        }

        /**
         * AJAX handler for session data.
         *
         * @since 1.0.0
         */
        private function ajax_session_data_impl() {
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) );
            }

            $page = isset( $_POST['page'] ) ? intval( wp_unslash( $_POST['page'] ) ) : 1;
            $per_page = isset( $_POST['per_page'] ) ? intval( wp_unslash( $_POST['per_page'] ) ) : 10;
            $filters = isset( $_POST['filters'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['filters'] ) ) : array();

            $data = $this->get_session_data( $page, $per_page, $filters );

            wp_send_json_success( $data );
        }

        /**
         * AJAX handler for analytics data.
         *
         * @since 1.0.0
         */
        private function ajax_analytics_data_impl() {
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) );
            }

            $type = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : 'overview';
            $period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';

            $data = $this->get_analytics_data( $type, $period );

            wp_send_json_success( $data );
        }
        /**
         * AJAX handler for top engaged users.
         *
         * Returns Top Engaged Users for the selected period.
         * Version: 2025-09-30-v3 - Always resolve country name from code.
         *
         * @since 1.0.0
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_top_users_impl() {
            check_ajax_referer('optibehavior_top_users','nonce');
            if ( ! current_user_can('manage_options') ) { wp_die( esc_html__( 'Unauthorized', 'opti-behavior' ) ); }

            $period = isset($_POST['period']) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start_q = isset($_POST['start_date']) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end_q   = isset($_POST['end_date']) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

            // Get exclude_spam parameter
            $exclude_spam = isset( $_POST['exclude_spam'] ) && sanitize_text_field( wp_unslash( $_POST['exclude_spam'] ) ) === '1';
            $GLOBALS['opti_behavior_exclude_spam'] = $exclude_spam;

            if ($period === 'custom' && $start_q && $end_q) {
                $start_date = $start_q . ' 00:00:00';
                $end_date   = $end_q   . ' 23:59:59';
            } else {
                $range = $this->get_date_range($period);
                $start_date = $range['start'];
                $end_date   = $range['end'];
            }

            // Transient cache for Top Users per date-range (include spam filter in key).
            // Default TTL: 30s (filterable) — was 15 min before 1.2.9, which hid new visitor activity.
            $cache_key = 'optibehavior_top_users_' . md5($start_date . '|' . $end_date . '|' . ($exclude_spam ? '1' : '0'));
            $default_ttl = function_exists( 'opti_behavior_dashboard_cache_ttl' ) ? opti_behavior_dashboard_cache_ttl() : 30;
            $cache_ttl = apply_filters('opti_behavior_top_users_cache_ttl', $default_ttl);

            // Honour force-refresh: skip reading the cache on explicit refresh.
            $force_refresh = function_exists( 'opti_behavior_is_force_refresh_requested' ) && opti_behavior_is_force_refresh_requested();
            if ( $force_refresh ) {
                delete_transient( $cache_key );
            } else {
                $cached = get_transient($cache_key);
                if ($cached !== false) {
                    wp_send_json_success(array('items' => $cached));
                }
            }


            global $wpdb;
            // Escape table names for WordPress Plugin Check compliance
            $sessions_table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );
            $summary_table = esc_sql( $wpdb->prefix . 'optibehavior_visitor_daily_stats' );
            $visitors_table = esc_sql( $wpdb->prefix . 'optibehavior_visitors' );
            $users_table = esc_sql( $wpdb->users );

            // OPTIMIZED: Use IN clause for spam filter instead of != for better index usage
            $spam_filter_clause = '';
            if ( $exclude_spam ) {
                $spam_filter_clause = " AND ds.traffic_type IN ('human', 'automated', 'bot')";
            }

            // Check if summary table exists and has data for this date range
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
            $summary_exists = $wpdb->get_var( "SHOW TABLES LIKE '" . $summary_table . "'" );
            $use_summary = false;
            if ( $summary_exists ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                $summary_count = $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM " . $summary_table . " WHERE stat_date BETWEEN %s AND %s",
                    substr($start_date, 0, 10), substr($end_date, 0, 10)
                ) );
                $use_summary = ( $summary_count > 0 );
            }

            if ( $use_summary ) {
                // FAST PATH: Use pre-aggregated summary table (4x faster)
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT
                        agg.visitor_id,
                        agg.user_id,
                        agg.sessions,
                        agg.active_days,
                        agg.pages_per_session,
                        agg.total_time,
                        agg.avg_session_time,
                        agg.last_seen,
                        UPPER(COALESCE(NULLIF(TRIM(v.country),''), '')) AS country_code,
                        v.country_name,
                        u.user_login,
                        u.display_name
                     FROM (
                        SELECT
                            ds.visitor_id,
                            MAX(ds.user_id) AS user_id,
                            SUM(ds.sessions) AS sessions,
                            COUNT(DISTINCT ds.stat_date) AS active_days,
                            ROUND(SUM(ds.total_page_views) / NULLIF(SUM(ds.sessions), 0), 2) AS pages_per_session,
                            SUM(ds.total_duration) AS total_time,
                            ROUND(SUM(ds.total_duration) / NULLIF(SUM(ds.sessions), 0)) AS avg_session_time,
                            MAX(ds.last_seen) AS last_seen
                        FROM " . $summary_table . " ds
                        WHERE ds.stat_date BETWEEN %s AND %s" . $spam_filter_clause . "
                        GROUP BY ds.visitor_id
                        ORDER BY total_time DESC
                        LIMIT 100
                     ) agg
                     LEFT JOIN " . $visitors_table . " v ON v.id = agg.visitor_id
                     LEFT JOIN " . $users_table . " u ON u.ID = agg.user_id",
                     substr($start_date, 0, 10), substr($end_date, 0, 10)
                ) );
            } else {
                // FALLBACK: Use sessions table directly (slower but always works)
                $spam_filter_sessions = '';
                if ( $exclude_spam ) {
                    $spam_filter_sessions = " AND s.traffic_type IN ('human', 'automated', 'bot')";
                }
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT
                        agg.visitor_id,
                        agg.user_id,
                        agg.sessions,
                        agg.active_days,
                        agg.pages_per_session,
                        agg.total_time,
                        agg.avg_session_time,
                        agg.last_seen,
                        UPPER(COALESCE(NULLIF(TRIM(v.country),''), '')) AS country_code,
                        v.country_name,
                        u.user_login,
                        u.display_name
                     FROM (
                        SELECT
                            s.visitor_id,
                            MAX(s.user_id) AS user_id,
                            COUNT(*) AS sessions,
                            COUNT(DISTINCT DATE(s.start_time)) AS active_days,
                            COALESCE(ROUND(AVG(NULLIF(s.page_views,0)), 2), 0) AS pages_per_session,
                            SUM(GREATEST(s.duration, 0)) AS total_time,
                            AVG(GREATEST(s.duration, 0)) AS avg_session_time,
                            MAX(COALESCE(s.end_time, s.start_time)) AS last_seen
                        FROM " . $sessions_table . " s
                        WHERE s.start_time BETWEEN %s AND %s" . $spam_filter_sessions . "
                        GROUP BY s.visitor_id
                        ORDER BY total_time DESC
                        LIMIT 100
                     ) agg
                     LEFT JOIN " . $visitors_table . " v ON v.id = agg.visitor_id
                     LEFT JOIN " . $users_table . " u ON u.ID = agg.user_id",
                     $start_date, $end_date
                ) );
            }

            $now = current_time('timestamp');
            $items = array();
            foreach ((array)$rows as $r){
                $vid = (string)$r->visitor_id;
                $short = $vid;
                if (strlen($vid) > 12) {
                    $short = substr($vid,0,8) . '…' . substr($vid,-4);
                }
                $active_days = max(1, (int)$r->active_days);
                $daily_freq = (float)$r->sessions / $active_days;
                $last_ts = strtotime((string)$r->last_seen);

                // Apply country name fallback logic - ALWAYS resolve from country code
                $country_code = strtoupper(trim((string)$r->country_code));

                // Always resolve country name from country code if we have a valid code
                if (!empty($country_code) && $country_code !== 'UN' && $country_code !== 'NULL') {
                    $country_name = $this->get_country_name($country_code);
                    // If get_country_name returns 'Unknown', keep the original country_name from DB if available
                    if ($country_name === 'Unknown' && !empty($r->country_name)) {
                        $country_name = $r->country_name;
                    }
                } else {
                    // Use country_name from database if available, otherwise use 'Unknown'
                    $country_name = !empty($r->country_name) ? $r->country_name : 'Unknown';
                    // If we have no valid country code, set to 'UN' for display consistency
                    if (empty($country_code) || $country_code === 'NULL') {
                        $country_code = 'UN';
                    }
                }

                // Check if this visitor is a WordPress user
                $user_id = !empty($r->user_id) ? (int)$r->user_id : 0;
                $user_login = !empty($r->user_login) ? (string)$r->user_login : '';
                $display_name = !empty($r->display_name) ? (string)$r->display_name : '';
                $profile_url = $user_id > 0 ? admin_url('user-edit.php?user_id=' . $user_id) : '';

                $items[] = array(
                    'visitor_id'       => $vid,
                    'visitor_short'    => $short,
                    'user_id'          => $user_id,
                    'user_login'       => $user_login,
                    'display_name'     => $display_name,
                    'profile_url'      => $profile_url,
                    'sessions'         => (int)$r->sessions,
                    'pages_per_session'=> (float)$r->pages_per_session,
                    'total_time'       => (int)$r->total_time,
                    'avg_session_time' => (int)round((float)$r->avg_session_time),
                    'daily_freq'       => round($daily_freq, 2),
                    'country_code'     => $country_code,
                    'country_name'     => $country_name,
                    'last_seen'        => (string)$r->last_seen,
                    'last_seen_human'  => ($last_ts? human_time_diff($last_ts, $now) . ' ago' : ''),
                );
            }

            set_transient($cache_key, $items, $cache_ttl);
            wp_send_json_success(array('items'=>$items));
        }

        /**
         * Get country name from country code.
         *
         * @since 1.0.0
         * @param string $country_code Country code.
         * @return string Country name.
         */
        private function get_country_name( $country_code ) {
            $country_code = strtoupper(trim((string)$country_code));
            $countries = array(
                'AF' => 'Afghanistan', 'AL' => 'Albania', 'DZ' => 'Algeria', 'AS' => 'American Samoa',
                'AD' => 'Andorra', 'AO' => 'Angola', 'AI' => 'Anguilla', 'AQ' => 'Antarctica',
                'AG' => 'Antigua and Barbuda', 'AR' => 'Argentina', 'AM' => 'Armenia', 'AW' => 'Aruba',
                'AU' => 'Australia', 'AT' => 'Austria', 'AZ' => 'Azerbaijan', 'BS' => 'Bahamas',
                'BH' => 'Bahrain', 'BD' => 'Bangladesh', 'BB' => 'Barbados', 'BY' => 'Belarus',
                'BE' => 'Belgium', 'BZ' => 'Belize', 'BJ' => 'Benin', 'BM' => 'Bermuda',
                'BT' => 'Bhutan', 'BO' => 'Bolivia', 'BA' => 'Bosnia and Herzegovina', 'BW' => 'Botswana',
                'BR' => 'Brazil', 'BN' => 'Brunei', 'BG' => 'Bulgaria', 'BF' => 'Burkina Faso',
                'BI' => 'Burundi', 'CV' => 'Cabo Verde', 'KH' => 'Cambodia', 'CM' => 'Cameroon',
                'CA' => 'Canada', 'KY' => 'Cayman Islands', 'CF' => 'Central African Republic', 'TD' => 'Chad',
                'CL' => 'Chile', 'CN' => 'China', 'CO' => 'Colombia', 'KM' => 'Comoros',
                'CG' => 'Congo', 'CD' => 'Congo, Democratic Republic', 'CK' => 'Cook Islands', 'CR' => 'Costa Rica',
                'CI' => 'Cote d\'Ivoire', 'HR' => 'Croatia', 'CU' => 'Cuba', 'CY' => 'Cyprus',
                'CZ' => 'Czech Republic', 'DK' => 'Denmark', 'DJ' => 'Djibouti', 'DM' => 'Dominica',
                'DO' => 'Dominican Republic', 'EC' => 'Ecuador', 'EG' => 'Egypt', 'SV' => 'El Salvador',
                'GQ' => 'Equatorial Guinea', 'ER' => 'Eritrea', 'EE' => 'Estonia', 'SZ' => 'Eswatini',
                'ET' => 'Ethiopia', 'FK' => 'Falkland Islands', 'FO' => 'Faroe Islands', 'FJ' => 'Fiji',
                'FI' => 'Finland', 'FR' => 'France', 'GF' => 'French Guiana', 'PF' => 'French Polynesia',
                'GA' => 'Gabon', 'GM' => 'Gambia', 'GE' => 'Georgia', 'DE' => 'Germany',
                'GH' => 'Ghana', 'GI' => 'Gibraltar', 'GR' => 'Greece', 'GL' => 'Greenland',
                'GD' => 'Grenada', 'GP' => 'Guadeloupe', 'GU' => 'Guam', 'GT' => 'Guatemala',
                'GG' => 'Guernsey', 'GN' => 'Guinea', 'GW' => 'Guinea-Bissau', 'GY' => 'Guyana',
                'HT' => 'Haiti', 'HN' => 'Honduras', 'HK' => 'Hong Kong', 'HU' => 'Hungary',
                'IS' => 'Iceland', 'IN' => 'India', 'ID' => 'Indonesia', 'IR' => 'Iran',
                'IQ' => 'Iraq', 'IE' => 'Ireland', 'IM' => 'Isle of Man', 'IL' => 'Israel',
                'IT' => 'Italy', 'JM' => 'Jamaica', 'JP' => 'Japan', 'JE' => 'Jersey',
                'JO' => 'Jordan', 'KZ' => 'Kazakhstan', 'KE' => 'Kenya', 'KI' => 'Kiribati',
                'KP' => 'North Korea', 'KR' => 'South Korea', 'KW' => 'Kuwait', 'KG' => 'Kyrgyzstan',
                'LA' => 'Laos', 'LV' => 'Latvia', 'LB' => 'Lebanon', 'LS' => 'Lesotho',
                'LR' => 'Liberia', 'LY' => 'Libya', 'LI' => 'Liechtenstein', 'LT' => 'Lithuania',
                'LU' => 'Luxembourg', 'MO' => 'Macao', 'MG' => 'Madagascar', 'MW' => 'Malawi',
                'MY' => 'Malaysia', 'MV' => 'Maldives', 'ML' => 'Mali', 'MT' => 'Malta',
                'MH' => 'Marshall Islands', 'MQ' => 'Martinique', 'MR' => 'Mauritania', 'MU' => 'Mauritius',
                'YT' => 'Mayotte', 'MX' => 'Mexico', 'FM' => 'Micronesia', 'MD' => 'Moldova',
                'MC' => 'Monaco', 'MN' => 'Mongolia', 'ME' => 'Montenegro', 'MS' => 'Montserrat',
                'MA' => 'Morocco', 'MZ' => 'Mozambique', 'MM' => 'Myanmar', 'NA' => 'Namibia',
                'NR' => 'Nauru', 'NP' => 'Nepal', 'NL' => 'Netherlands', 'NC' => 'New Caledonia',
                'NZ' => 'New Zealand', 'NI' => 'Nicaragua', 'NE' => 'Niger', 'NG' => 'Nigeria',
                'NU' => 'Niue', 'NF' => 'Norfolk Island', 'MK' => 'North Macedonia', 'MP' => 'Northern Mariana Islands',
                'NO' => 'Norway', 'OM' => 'Oman', 'PK' => 'Pakistan', 'PW' => 'Palau',
                'PS' => 'Palestine', 'PA' => 'Panama', 'PG' => 'Papua New Guinea', 'PY' => 'Paraguay',
                'PE' => 'Peru', 'PH' => 'Philippines', 'PN' => 'Pitcairn', 'PL' => 'Poland',
                'PT' => 'Portugal', 'PR' => 'Puerto Rico', 'QA' => 'Qatar', 'RE' => 'Reunion',
                'RO' => 'Romania', 'RU' => 'Russia', 'RW' => 'Rwanda', 'BL' => 'Saint Barthelemy',
                'SH' => 'Saint Helena', 'KN' => 'Saint Kitts and Nevis', 'LC' => 'Saint Lucia',
                'MF' => 'Saint Martin', 'PM' => 'Saint Pierre and Miquelon', 'VC' => 'Saint Vincent and the Grenadines',
                'WS' => 'Samoa', 'SM' => 'San Marino', 'ST' => 'Sao Tome and Principe', 'SA' => 'Saudi Arabia',
                'SN' => 'Senegal', 'RS' => 'Serbia', 'SC' => 'Seychelles', 'SL' => 'Sierra Leone',
                'SG' => 'Singapore', 'SX' => 'Sint Maarten', 'SK' => 'Slovakia', 'SI' => 'Slovenia',
                'SB' => 'Solomon Islands', 'SO' => 'Somalia', 'ZA' => 'South Africa', 'SS' => 'South Sudan',
                'ES' => 'Spain', 'LK' => 'Sri Lanka', 'SD' => 'Sudan', 'SR' => 'Suriname',
                'SJ' => 'Svalbard and Jan Mayen', 'SE' => 'Sweden', 'CH' => 'Switzerland', 'SY' => 'Syria',
                'TW' => 'Taiwan', 'TJ' => 'Tajikistan', 'TZ' => 'Tanzania', 'TH' => 'Thailand',
                'TL' => 'Timor-Leste', 'TG' => 'Togo', 'TK' => 'Tokelau', 'TO' => 'Tonga',
                'TT' => 'Trinidad and Tobago', 'TN' => 'Tunisia', 'TR' => 'Turkey', 'TM' => 'Turkmenistan',
                'TC' => 'Turks and Caicos Islands', 'TV' => 'Tuvalu', 'UG' => 'Uganda', 'UA' => 'Ukraine',
                'AE' => 'United Arab Emirates', 'GB' => 'United Kingdom', 'US' => 'United States',
                'UY' => 'Uruguay', 'UZ' => 'Uzbekistan', 'VU' => 'Vanuatu', 'VE' => 'Venezuela',
                'VN' => 'Vietnam', 'VG' => 'British Virgin Islands', 'VI' => 'U.S. Virgin Islands',
                'WF' => 'Wallis and Futuna', 'EH' => 'Western Sahara', 'YE' => 'Yemen',
                'ZM' => 'Zambia', 'ZW' => 'Zimbabwe'
            );

            // Fallback: if code not in map, show the code itself (never "Unknown")
            return $countries[$country_code] ?? ($country_code ?: 'Other');
        }

        /**
         * AJAX handler for cleanup recordings by date.
         *
         * @since 1.0.0
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_cleanup_by_date_impl() {
            check_ajax_referer('opti_behavior_cleanup', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__( 'Permission denied', 'opti-behavior' )));
            }

            $date = isset($_POST['date']) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
            if (empty($date)) {
                wp_send_json_error(array('message' => esc_html__( 'Invalid date', 'opti-behavior' )));
            }

            global $wpdb;
            $table = $wpdb->prefix . 'optibehavior_recordings';

            // Convert date to timestamp
            $timestamp = strtotime($date . ' 23:59:59');
            if (!$timestamp) {
                wp_send_json_error(array('message' => esc_html__( 'Invalid date format', 'opti-behavior' )));
            }

            // Get file storage instance (only if Pro is active)
            $file_storage = null;
            if (opti_behavior_pro_active() && class_exists('Opti_Behavior_Heatmap_File_Storage')) {
                $file_storage = new Opti_Behavior_Heatmap_File_Storage( $this->heatmap->get_debug_manager() );
            }

            // Escape table name for WordPress Plugin Check compliance
            $safe_table = esc_sql( $table );

            // Get recordings before date (use start_time instead of created_at)
            $recordings = $wpdb->get_results($wpdb->prepare(
                "SELECT id, session_id, file_path, storage_type, start_time, duration
                FROM " . $safe_table . "
                WHERE start_time < %s",
                gmdate('Y-m-d H:i:s', $timestamp)
            ));

            $deleted_count = 0;
            $deleted_size = 0;

            foreach ($recordings as $recording) {
                // Delete file if it exists (only for file storage)
                if ($recording->storage_type === 'file' && !empty($recording->file_path)) {
                    // Get proper file path using WordPress upload directory
                    $upload_dir = wp_upload_dir();
                    $base_dir = trailingslashit($upload_dir['basedir']) . 'opti-behavior-data/recordings/';

                    // If Pro version is active and has file storage, use its base directory
                    if ($file_storage && method_exists($file_storage, 'get_base_dir')) {
                        $base_dir = trailingslashit($file_storage->get_base_dir());
                    }

                    $full_path = $base_dir . ltrim($recording->file_path, '/\\');
                    if (file_exists($full_path)) {
                        $deleted_size += filesize($full_path);
                        wp_delete_file($full_path);
                    }
                }

                // Delete database record
                $wpdb->delete($table, array('id' => $recording->id), array('%d'));
                $deleted_count++;
            }

            wp_send_json_success(array(
                'message' => sprintf(
                    'Deleted %d recording(s) (%.2f MB) created before %s',
                    $deleted_count,
                    $deleted_size / 1024 / 1024,
                    gmdate('Y-m-d', $timestamp)
                )
            ));
        }

        /**
         * AJAX handler for cleanup recordings by duration.
         *
         * @since 1.0.0
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_cleanup_by_duration_impl() {
            check_ajax_referer('opti_behavior_cleanup', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__( 'Permission denied', 'opti-behavior' )));
            }

            $min_duration = isset($_POST['duration']) ? intval( wp_unslash( $_POST['duration'] ) ) : 0;
            if ($min_duration < 1) {
                wp_send_json_error(array('message' => esc_html__( 'Invalid duration', 'opti-behavior' )));
            }

            global $wpdb;
            $table = $wpdb->prefix . 'optibehavior_recordings';

            // Get file storage instance (only if Pro is active)
            $file_storage = null;
            if (opti_behavior_pro_active() && class_exists('Opti_Behavior_Heatmap_File_Storage')) {
                $file_storage = new Opti_Behavior_Heatmap_File_Storage( $this->heatmap->get_debug_manager() );
            }

            // Escape table name for WordPress Plugin Check compliance
            $safe_table = esc_sql( $table );

            // Bug 10: Filter by duration threshold in SQL and cap batch size to avoid memory exhaustion.
            // recording_data (large blob) and start_time are excluded as they are not needed here.
            $recordings = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, session_id, file_path, storage_type, duration
                FROM " . $safe_table . "
                WHERE duration > 0 AND duration < %d
                LIMIT 500",
                $min_duration
            ) );

            $deleted_count = 0;
            $deleted_size = 0;

            foreach ($recordings as $recording) {
                // Use duration from database if available
                $duration = isset($recording->duration) ? intval($recording->duration) : 0;

                // Delete if duration is below threshold
                if ($duration > 0 && $duration < $min_duration) {
                    // Delete file if it exists (only for file storage)
                    if ($recording->storage_type === 'file' && !empty($recording->file_path)) {
                        // Get proper file path using WordPress upload directory
                        $upload_dir = wp_upload_dir();
                        $base_dir = trailingslashit($upload_dir['basedir']) . 'opti-behavior-data/recordings/';

                        // If Pro version is active and has file storage, use its base directory
                        if ($file_storage && method_exists($file_storage, 'get_base_dir')) {
                            $base_dir = trailingslashit($file_storage->get_base_dir());
                        }

                        $full_path = $base_dir . ltrim($recording->file_path, '/\\');
                        if (file_exists($full_path)) {
                            $deleted_size += filesize($full_path);
                            wp_delete_file($full_path);
                        }
                    }

                    // Delete database record
                    $wpdb->delete($table, array('id' => $recording->id), array('%d'));
                    $deleted_count++;
                }
            }

            wp_send_json_success(array(
                'message' => sprintf(
                    'Deleted %d recording(s) (%.2f MB) shorter than %d seconds',
                    $deleted_count,
                    $deleted_size / 1024 / 1024,
                    $min_duration
                )
            ));
        }

        /**
         * AJAX handler for cleanup orphaned recording files.
         *
         * @since 1.0.0
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_cleanup_orphaned_files_impl() {
            check_ajax_referer('opti_behavior_cleanup', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => esc_html__( 'Permission denied', 'opti-behavior' )));
            }

            global $wpdb;
            $table = $wpdb->prefix . 'optibehavior_recordings';

            // Escape table name for WordPress Plugin Check compliance
            $safe_table = esc_sql( $table );

            // Get all file paths from database
            $db_file_paths = $wpdb->get_col(
                "SELECT file_path FROM " . $safe_table . " WHERE file_path IS NOT NULL AND file_path != ''"
            );

            // Get proper file path using WordPress upload directory
            $upload_dir = wp_upload_dir();
            $base_dir = trailingslashit($upload_dir['basedir']) . 'opti-behavior-data/recordings/';

            // Get file storage instance (only if Pro is active)
            $file_storage = null;
            if (opti_behavior_pro_active() && class_exists('Opti_Behavior_Heatmap_File_Storage')) {
                $file_storage = new Opti_Behavior_Heatmap_File_Storage( $this->heatmap->get_debug_manager() );
                // If Pro version has file storage, use its base directory
                if (method_exists($file_storage, 'get_base_dir')) {
                    $base_dir = trailingslashit($file_storage->get_base_dir());
                }
            }

            if (!is_dir($base_dir)) {
                wp_send_json_error(array('message' => esc_html__( 'Recordings directory not found', 'opti-behavior' )));
            }

            // Scan recordings directory for all .json.gz files
            $deleted_count = 0;
            $deleted_size = 0;

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($base_dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && pathinfo($file->getFilename(), PATHINFO_EXTENSION) === 'gz') {
                    // Get relative path from base directory
                    $relative_path = str_replace($base_dir, '', $file->getPathname());
                    $relative_path = str_replace('\\', '/', $relative_path);

                    // Check if this file has a database record
                    if (!in_array($relative_path, $db_file_paths, true)) {
                        // This is an orphaned file - delete it
                        $deleted_size += $file->getSize();
                        wp_delete_file($file->getPathname());
                        $deleted_count++;
                    }
                }
            }

            wp_send_json_success(array(
                'message' => sprintf(
                    'Deleted %d orphaned file(s) (%.2f MB)',
                    $deleted_count,
                    $deleted_size / 1024 / 1024
                )
            ));
        }

        /**
         * AJAX handler for Visitor Heatmap widget
         *
         * @since 1.0.4
         * @global wpdb $wpdb WordPress database abstraction object.
         */
        private function ajax_visitor_heatmap_impl() {
            // Verify nonce
            check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );

            // Verify user capabilities
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions', 'opti-behavior' ) ) );
            }

            // Get and sanitize parameters
            $period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : null;
            $end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : null;

            // Get exclude_spam parameter
            $exclude_spam = isset( $_POST['exclude_spam'] ) && sanitize_text_field( wp_unslash( $_POST['exclude_spam'] ) ) === '1';
            $GLOBALS['opti_behavior_exclude_spam'] = $exclude_spam;

            // Get date range
            $date_range = $this->get_date_range_impl( $period, $start_date, $end_date );
            $start_date = $date_range['start'];
            $end_date = $date_range['end'];

            global $wpdb;
            // Escape table name for Plugin Check compliance
            $sessions_table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );

            // Get spam exclusion clause
            $spam_clause = $this->get_spam_exclusion_clause();

            // Get visitor counts grouped by day of week, hour, and date to calculate averages
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT
                    DAYOFWEEK(start_time) as day_of_week,
                    HOUR(start_time) as hour,
                    DATE(start_time) as visit_date,
                    COUNT(DISTINCT visitor_id) as visit_count
                 FROM " . $sessions_table . "
                 WHERE start_time BETWEEN %s AND %s" . $spam_clause . "
                 GROUP BY DAYOFWEEK(start_time), HOUR(start_time), DATE(start_time)
                 ORDER BY day_of_week, hour, visit_date",
                 $start_date, $end_date
            ) );

            // Transform results into a structured array and calculate averages
            // First, group by day/hour and collect all visit counts for that combination
            $grouped_data = array();
            foreach ($results as $row) {
                $day = (int)$row->day_of_week; // 1=Sunday, 2=Monday, ..., 7=Saturday
                $hour = (int)$row->hour;
                $count = (int)$row->visit_count;

                if (!isset($grouped_data[$day])) {
                    $grouped_data[$day] = array();
                }
                if (!isset($grouped_data[$day][$hour])) {
                    $grouped_data[$day][$hour] = array();
                }
                $grouped_data[$day][$hour][] = $count;
            }

            // Calculate the average (mean) for each day/hour combination
            $heatmap_data = array();
            foreach ($grouped_data as $day => $hours) {
                if (!isset($heatmap_data[$day])) {
                    $heatmap_data[$day] = array();
                }
                foreach ($hours as $hour => $counts) {
                    // Calculate mean: sum of all counts / number of occurrences
                    $sum = array_sum($counts);
                    $num_occurrences = count($counts);
                    $average = $num_occurrences > 0 ? round($sum / $num_occurrences) : 0;
                    $heatmap_data[$day][$hour] = $average;
                }
            }

            wp_send_json_success( array(
                'heatmap_data' => $heatmap_data,
                'period' => $period,
                'start_date' => $start_date,
                'end_date' => $end_date
            ) );
        }

        /**
         * AJAX handler for batch spam recalculation.
         * Processes sessions in batches to avoid timeout and provides progress updates.
         *
         * @since 1.0.8.29
         */
        public function ajax_recalculate_spam() {
            check_ajax_referer( 'opti_behavior_settings_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            global $wpdb;
            $sessions_table = $wpdb->prefix . 'optibehavior_sessions';
            $events_table = $wpdb->prefix . 'optibehavior_events';

            // Get parameters
            $batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 500;
            $offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
            $action_type = isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : 'recalculate';

            // Get spam settings
            $settings = get_option( 'opti_behavior_traffic_settings', array() );
            $spam_duration_threshold = isset( $settings['spam_duration_threshold'] ) ? intval( $settings['spam_duration_threshold'] ) : 10;
            $spam_min_scrolls_threshold = isset( $settings['spam_min_scrolls_threshold'] ) ? intval( $settings['spam_min_scrolls_threshold'] ) : 1;
            $spam_min_clicks_threshold = isset( $settings['spam_min_clicks_threshold'] ) ? intval( $settings['spam_min_clicks_threshold'] ) : 1;

            // First call - get total count and reset spam flags
            if ( $offset === 0 && $action_type === 'start' ) {
                // Get total sessions count (excluding bots)
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                $total_sessions = $wpdb->get_var(
                    "SELECT COUNT(*) FROM " . $sessions_table . " WHERE traffic_type != 'bot' OR traffic_type IS NULL"
                );

                // Reset all spam sessions to human (keep bots as bots)
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->query(
                    "UPDATE " . $sessions_table . " SET traffic_type = 'human', spam_reason = NULL
                     WHERE traffic_type = 'spam'"
                );

                // Store total in transient for progress tracking
                set_transient( 'opti_behavior_spam_recalc_total', $total_sessions, 3600 );
                set_transient( 'opti_behavior_spam_recalc_processed', 0, 3600 );

                wp_send_json_success( array(
                    'status' => 'started',
                    'total' => (int) $total_sessions,
                    'processed' => 0,
                    'progress' => 0,
                    'next_offset' => 0
                ) );
            }

            // Get batch of session IDs to process
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
            $sessions = $wpdb->get_col( $wpdb->prepare(
                "SELECT id FROM " . $sessions_table . "
                 WHERE (traffic_type = 'human' OR traffic_type IS NULL)
                 ORDER BY id ASC
                 LIMIT %d OFFSET %d",
                $batch_size,
                $offset
            ) );

            if ( empty( $sessions ) ) {
                // All done - clear transients and caches
                delete_transient( 'opti_behavior_spam_recalc_total' );
                delete_transient( 'opti_behavior_spam_recalc_processed' );

                // Clear related caches
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_optibehavior_top_users_%'" );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_timeout_optibehavior_top_users_%'" );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_opti_behavior_traffic_class_%'" );
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_timeout_opti_behavior_traffic_class_%'" );

                wp_send_json_success( array(
                    'status' => 'completed',
                    'message' => __( 'Spam recalculation completed successfully.', 'opti-behavior' )
                ) );
            }

            // Process this batch - mark sessions as spam based on criteria
            $session_ids_placeholder = implode( ',', array_fill( 0, count( $sessions ), '%s' ) );

            // Update sessions that fail ANY of the spam criteria:
            // A legitimate session must meet ALL: duration >= threshold AND scrolls >= min AND clicks >= min
            // So spam = fails at least one criterion (OR logic)
            // phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $query = $wpdb->prepare(
                "UPDATE " . $sessions_table . " s
                 LEFT JOIN (
                     SELECT session_id, COUNT(*) as scroll_count
                     FROM " . $events_table . "
                     WHERE session_id IN (" . $session_ids_placeholder . ")
                     AND event IN (32, 33)
                     GROUP BY session_id
                 ) sc ON s.id = sc.session_id
                 LEFT JOIN (
                     SELECT session_id, COUNT(*) as click_count
                     FROM " . $events_table . "
                     WHERE session_id IN (" . $session_ids_placeholder . ")
                     AND event IN (16, 17)
                     GROUP BY session_id
                 ) cc ON s.id = cc.session_id
                 SET s.traffic_type = 'spam',
                     s.spam_reason = CONCAT_WS(',',
                         CASE WHEN (
                             CASE WHEN s.duration > 0 THEN s.duration
                                  ELSE TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, s.start_time))
                             END
                         ) < %d THEN 'short_duration' ELSE NULL END,
                         CASE WHEN COALESCE(sc.scroll_count, 0) < %d THEN 'few_scrolls' ELSE NULL END,
                         CASE WHEN COALESCE(cc.click_count, 0) < %d THEN 'few_clicks' ELSE NULL END
                     )
                 WHERE s.id IN (" . $session_ids_placeholder . ")
                 AND (
                     (
                         CASE
                             WHEN s.duration > 0 THEN s.duration
                             ELSE TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, s.start_time))
                         END
                     ) < %d
                     OR COALESCE(sc.scroll_count, 0) < %d
                     OR COALESCE(cc.click_count, 0) < %d
                 )",
                array_merge( $sessions, $sessions, array( $spam_duration_threshold, $spam_min_scrolls_threshold, $spam_min_clicks_threshold ), $sessions, array( $spam_duration_threshold, $spam_min_scrolls_threshold, $spam_min_clicks_threshold ) )
            );
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query( $query );
            // phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            // Update progress
            $total = get_transient( 'opti_behavior_spam_recalc_total' );
            $processed = $offset + count( $sessions );
            set_transient( 'opti_behavior_spam_recalc_processed', $processed, 3600 );

            $progress = $total > 0 ? round( ( $processed / $total ) * 100 ) : 100;

            wp_send_json_success( array(
                'status' => 'processing',
                'total' => (int) $total,
                'processed' => (int) $processed,
                'progress' => (int) $progress,
                'next_offset' => $offset + $batch_size
            ) );
        }

        /**
         * AJAX handler to get current spam recalculation status.
         *
         * @since 1.0.8.29
         */
        public function ajax_recalculate_spam_status() {
            check_ajax_referer( 'opti_behavior_settings_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            $total = get_transient( 'opti_behavior_spam_recalc_total' );
            $processed = get_transient( 'opti_behavior_spam_recalc_processed' );

            if ( false === $total ) {
                wp_send_json_success( array(
                    'status' => 'idle',
                    'message' => __( 'No recalculation in progress.', 'opti-behavior' )
                ) );
            }

            $progress = $total > 0 ? round( ( $processed / $total ) * 100 ) : 0;

            wp_send_json_success( array(
                'status' => 'processing',
                'total' => (int) $total,
                'processed' => (int) $processed,
                'progress' => (int) $progress
            ) );
        }

        /**
         * AJAX handler for batched deletion of all analytics data.
         * Deletes tables one by one with progress updates.
         *
         * @since 1.0.8.30
         */
        public function ajax_delete_all_data() {
            check_ajax_referer( 'opti_behavior_delete_all_ajax', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            global $wpdb;

            // Get current step
            $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;

            // Define category-to-tables mapping for the data reset selector.
            // Category keys are the canonical identifiers sent from JS via the `categories` POST param.
            $categories_map = array(
                'sessions'   => array(
                    array( 'name' => 'optibehavior_sessions',            'label' => __( 'Sessions', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_pageviews',           'label' => __( 'Pageviews', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_session_pages',       'label' => __( 'Session Pages', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_pages',               'label' => __( 'Pages', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_daily_stats',         'label' => __( 'Daily Stats', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_visitor_daily_stats', 'label' => __( 'Visitor Daily Stats', 'opti-behavior' ) ),
                ),
                'visitors'   => array(
                    array( 'name' => 'optibehavior_visitors',            'label' => __( 'Visitors', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_bot_visits',          'label' => __( 'Bot Visits', 'opti-behavior' ) ),
                ),
                'events'     => array(
                    array( 'name' => 'optibehavior_events',              'label' => __( 'Events & Interactions', 'opti-behavior' ) ),
                ),
                'heatmaps'   => array(
                    array( 'name' => 'optibehavior_heatmap_pages',       'label' => __( 'Heatmap Pages', 'opti-behavior' ) ),
                ),
                'recordings' => array(
                    array( 'name' => 'optibehavior_recordings',          'label' => __( 'Recordings', 'opti-behavior' ) ),
                ),
                'traffic'    => array(
                    array( 'name' => 'optibehavior_referrers',           'label' => __( 'Referrers', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_outbound_clicks',     'label' => __( 'Outbound Clicks', 'opti-behavior' ) ),
                ),
                'errors'     => array(
                    array( 'name' => 'optibehavior_errors',              'label' => __( 'Errors', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_error_types',         'label' => __( 'Error Types', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_broken_links',        'label' => __( 'Broken Links', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_friction',            'label' => __( 'Friction Data', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_performance',         'label' => __( 'Performance Data', 'opti-behavior' ) ),
                ),
                'smart_insights' => array(
                    array( 'name' => 'optibehavior_insights',            'label' => __( 'Smart Insights', 'opti-behavior' ) ),
                ),
                'funnels'    => array(
                    array( 'name' => 'opti_behavior_funnels',            'label' => __( 'Funnels', 'opti-behavior' ) ),
                    array( 'name' => 'opti_behavior_funnel_tracking',    'label' => __( 'Funnel Tracking', 'opti-behavior' ) ),
                ),
				'forms'      => array(
					array( 'name' => 'optibehavior_form_interactions',   'label' => __( 'Form Interactions', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_form_submissions',    'label' => __( 'Form Submissions', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_journey_groups',      'label' => __( 'Journey Groups', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_report_schedules',    'label' => __( 'Report Schedules', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_report_logs',         'label' => __( 'Report Logs', 'opti-behavior' ) ),
				),
                'ab_testing' => array(
                    array( 'name' => 'optibehavior_ab_daily_stats',      'label' => __( 'A/B Daily Stats', 'opti-behavior' ) ),
                    array( 'name' => 'optibehavior_ab_conversions',      'label' => __( 'A/B Conversions', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_impressions',      'label' => __( 'A/B Impressions', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_goals',            'label' => __( 'A/B Goals', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_variants',         'label' => __( 'A/B Variants', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_tests',            'label' => __( 'A/B Tests', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_decision_log',     'label' => __( 'A/B Decision Log', 'opti-behavior' ) ),
					// Pro-only tables (silently skipped when table does not exist)
					array( 'name' => 'optibehavior_ab_targeting_rules',  'label' => __( 'A/B Targeting Rules', 'opti-behavior' ) ),
					array( 'name' => 'optibehavior_ab_schedule',         'label' => __( 'A/B Schedule', 'opti-behavior' ) ),
				),
            );

            $all_category_keys = array_keys( $categories_map );

            // Resolve selected categories from POST.
            // If the `categories` param is absent or empty, default to ALL categories
            // so the handler remains fully backward-compatible.
            if ( isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already checked above
                $raw_cats = array_map( 'sanitize_key', (array) $_POST['categories'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
                $selected_categories = array_values(
                    array_filter( $raw_cats, function ( $cat ) use ( $all_category_keys ) {
                        return in_array( $cat, $all_category_keys, true );
                    } )
                );
            } else {
                $selected_categories = array();
            }

            // Empty / missing categories list → delete everything (backward compatibility)
            if ( empty( $selected_categories ) ) {
                $selected_categories = $all_category_keys;
            }

            // Build the filtered table list from only the selected categories
            $tables = array();
            foreach ( $selected_categories as $cat_key ) {
                if ( isset( $categories_map[ $cat_key ] ) ) {
                    foreach ( $categories_map[ $cat_key ] as $tbl ) {
                        $tables[] = $tbl;
                    }
                }
            }

            $total_tables     = count( $tables );
            $is_full_deletion = ( count( $selected_categories ) === count( $all_category_keys ) );

            // ---------------------------------------------------------------
            // Final step: all table truncations are done — clean up files and
            // finish. This block is reached when step == total_tables.
            // ---------------------------------------------------------------
            if ( $step >= $total_tables ) {
                $upload_dir    = wp_upload_dir();
                $data_dir      = $upload_dir['basedir'] . '/opti-behavior-data';
                $files_deleted = 0;

                global $wp_filesystem;
                if ( empty( $wp_filesystem ) ) {
                    require_once ABSPATH . '/wp-admin/includes/file.php';
                    WP_Filesystem();
                }

                if ( $is_full_deletion ) {
                    // Backward-compatible path: wipe everything inside opti-behavior-data/
                    if ( is_dir( $data_dir ) ) {
                        $iterator = new \RecursiveIteratorIterator(
                            new \RecursiveDirectoryIterator( $data_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
                            \RecursiveIteratorIterator::CHILD_FIRST
                        );
                        foreach ( $iterator as $item ) {
                            if ( $item->isFile() ) {
                                wp_delete_file( $item->getPathname() );
                                $files_deleted++;
                            } elseif ( $item->isDir() ) {
                                $wp_filesystem->rmdir( $item->getPathname() );
                            }
                        }
                    }
                } else {
                    // Selective path: only remove the file directories that belong
                    // to the categories the user chose to delete.
                    //   events     → opti-behavior-data/events/
                    //   recordings → opti-behavior-data/recordings/
                    //   heatmaps   → opti-behavior-data/heatmaps/
                    $file_dirs = array();
                    if ( in_array( 'events', $selected_categories, true ) ) {
                        $file_dirs[] = $data_dir . '/events';
                    }
                    if ( in_array( 'recordings', $selected_categories, true ) ) {
                        $file_dirs[] = $data_dir . '/recordings';
                    }
                    if ( in_array( 'heatmaps', $selected_categories, true ) ) {
                        $file_dirs[] = $data_dir . '/heatmaps';
                    }

                    foreach ( $file_dirs as $dir ) {
                        if ( ! is_dir( $dir ) ) {
                            continue;
                        }
                        $iterator = new \RecursiveIteratorIterator(
                            new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
                            \RecursiveIteratorIterator::CHILD_FIRST
                        );
                        foreach ( $iterator as $item ) {
                            if ( $item->isFile() ) {
                                wp_delete_file( $item->getPathname() );
                                $files_deleted++;
                            } elseif ( $item->isDir() ) {
                                $wp_filesystem->rmdir( $item->getPathname() );
                            }
                        }
                    }
                }

                // Optimize only the tables that were actually truncated in this run
                foreach ( $tables as $tbl ) {
                    $tbl_name = $wpdb->prefix . $tbl['name'];
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $tbl_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tbl_name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                    if ( $tbl_exists ) {
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                        $wpdb->query( "OPTIMIZE TABLE `" . $tbl_name . "`" );
                    }
                }

                // Clear transient caches (safe to wipe all — they will be regenerated)
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_optibehavior_%'" );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_timeout_optibehavior_%'" );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_opti_behavior_%'" );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query( "DELETE FROM " . $wpdb->prefix . "options WHERE option_name LIKE '_transient_timeout_opti_behavior_%'" );

                if ( in_array( 'smart_insights', $selected_categories, true ) ) {
                    $this->reset_smart_insights_deletion_state();
                }

                // Build a completion message that accurately reflects what was deleted
                if ( $is_full_deletion ) {
                    $completion_message = sprintf(
                        /* translators: 1: number of tables, 2: number of files */
                        __( 'Successfully deleted data from %1$d tables and %2$d recording files.', 'opti-behavior' ),
                        $total_tables,
                        $files_deleted
                    );
                } else {
                    $completion_message = sprintf(
                        /* translators: 1: number of tables, 2: number of files */
                        __( 'Successfully deleted selected data from %1$d tables and %2$d files.', 'opti-behavior' ),
                        $total_tables,
                        $files_deleted
                    );
                }

                wp_send_json_success( array(
                    'status'  => 'completed',
                    'message' => $completion_message,
                ) );
            }

            // ---------------------------------------------------------------
            // Regular step: truncate a small batch of tables for this cursor.
            // This keeps progress incremental while avoiding one full
            // WordPress/admin-ajax bootstrap per table.
            // ---------------------------------------------------------------
            $batch_size = (int) apply_filters( 'opti_behavior_delete_all_data_batch_size', 5 );
            $batch_size = max( 1, min( 10, $batch_size ) );

            $start_step       = min( $step, $total_tables );
            $next_step        = min( $start_step + $batch_size, $total_tables );
            $processed_labels = array();

            for ( $table_index = $start_step; $table_index < $next_step; $table_index++ ) {
                $current_table = $tables[ $table_index ];
                $table_name    = $wpdb->prefix . $current_table['name'];

                // Check if table exists before truncating.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

                if ( $table_exists ) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely derived from $wpdb->prefix.
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $wpdb->query( "TRUNCATE TABLE `" . $table_name . "`" );
                }

                $processed_labels[] = $current_table['label'];
            }

            $progress = round( ( $next_step / ( $total_tables + 1 ) ) * 100 );

            wp_send_json_success( array(
                'status'           => 'processing',
                'step'             => $next_step,
                'total'            => $total_tables + 1, // +1 for the file-cleanup step.
                'progress'         => (int) $progress,
                'current_table'    => end( $processed_labels ),
                'processed_tables' => $processed_labels,
                'message'          => sprintf(
                    /* translators: 1: number of processed table steps, 2: total number of table steps */
                    __( 'Deleted %1$d of %2$d table groups...', 'opti-behavior' ),
                    $next_step,
                    $total_tables
                ),
            ) );
        }

        /**
         * Reset Smart Insights operational state after stored insight data is deleted.
         *
         * Notification and scheduler settings are intentionally preserved; only
         * queue/progress state, locks, and the pending batch hook are cleared.
         *
         * @since 1.3.7
         */
        private function reset_smart_insights_deletion_state() {
            $state_option   = 'opti_behavior_smart_insights_scheduler_state';
            $lock_transient = 'opti_behavior_smart_insights_scheduler_lock';
            $batch_hook     = 'opti_behavior_smart_insights_scheduler_batch';

            if ( class_exists( 'Opti_Behavior_Smart_Insights_Scheduler' ) ) {
                $state_option   = Opti_Behavior_Smart_Insights_Scheduler::STATE_OPTION;
                $lock_transient = Opti_Behavior_Smart_Insights_Scheduler::LOCK_TRANSIENT;
                $batch_hook     = Opti_Behavior_Smart_Insights_Scheduler::BATCH_HOOK;
            }

            delete_option( $state_option );
            delete_transient( $lock_transient );

            if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
                wp_clear_scheduled_hook( $batch_hook );
            }
        }

        /**
         * AJAX handler for batched deletion of analytics data by date range.
         * Deletes data from tables one by one with date filtering.
         *
         * @since 1.0.8.30
         */
        public function ajax_delete_data_by_range() {
            check_ajax_referer( 'opti_behavior_delete_range_ajax', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            global $wpdb;

            // Get parameters
            $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
            $start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end_date = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

            // Validate dates
            if ( empty( $start_date ) || empty( $end_date ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid date range', 'opti-behavior' ) ) );
            }

            // Ensure end date includes the full day
            $end_date_full = $end_date . ' 23:59:59';
            $start_date_full = $start_date . ' 00:00:00';

            // Define tables with their date columns for deletion
            $tables = array(
                array(
                    'name' => 'optibehavior_events',
                    'label' => __( 'Events & Interactions', 'opti-behavior' ),
                    'date_column' => 'event_time'
                ),
                array(
                    'name' => 'optibehavior_sessions',
                    'label' => __( 'Sessions', 'opti-behavior' ),
                    'date_column' => 'start_time'
                ),
                array(
                    'name' => 'optibehavior_pageviews',
                    'label' => __( 'Pageviews', 'opti-behavior' ),
                    'date_column' => 'view_time'
                ),
                array(
                    'name' => 'optibehavior_visitors',
                    'label' => __( 'Visitors', 'opti-behavior' ),
                    'date_column' => 'first_visit'
                ),
                array(
                    'name' => 'optibehavior_recordings',
                    'label' => __( 'Recordings', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
                array(
                    'name' => 'optibehavior_session_pages',
                    'label' => __( 'Session Pages', 'opti-behavior' ),
                    'date_column' => 'entry_time'
                ),
                array(
                    'name' => 'optibehavior_referrers',
                    'label' => __( 'Referrers', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
                array(
                    'name' => 'optibehavior_outbound_clicks',
                    'label' => __( 'Outbound Clicks', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
                array(
                    'name' => 'optibehavior_bot_visits',
                    'label' => __( 'Bot Visits', 'opti-behavior' ),
                    'date_column' => 'visit_time'
                ),
                array(
                    'name' => 'optibehavior_heatmap_pages',
                    'label' => __( 'Heatmap Pages', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
                array(
                    'name' => 'optibehavior_daily_stats',
                    'label' => __( 'Daily Stats', 'opti-behavior' ),
                    'date_column' => 'stat_date'
                ),
                array(
                    'name' => 'optibehavior_errors',
                    'label' => __( 'Errors', 'opti-behavior' ),
                    'date_column' => 'error_time'
                ),
                array(
                    'name' => 'optibehavior_friction',
                    'label' => __( 'Friction Data', 'opti-behavior' ),
                    'date_column' => 'event_time'
                ),
                array(
                    'name' => 'optibehavior_performance',
                    'label' => __( 'Performance Data', 'opti-behavior' ),
                    'date_column' => 'recorded_at'
                ),
                array(
                    'name' => 'optibehavior_broken_links',
                    'label' => __( 'Broken Links', 'opti-behavior' ),
                    'date_column' => 'first_detected'
                ),
                array(
                    'name' => 'optibehavior_insights',
                    'label' => __( 'Smart Insights', 'opti-behavior' ),
                    'date_columns' => array(
                        'from' => 'date_from',
                        'to'   => 'date_to',
                    ),
                    'date_condition' => 'overlap',
                ),
                array(
                    'name' => 'optibehavior_form_interactions',
                    'label' => __( 'Form Interactions', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
                array(
                    'name' => 'optibehavior_form_submissions',
                    'label' => __( 'Form Submissions', 'opti-behavior' ),
                    'date_column' => 'created_at'
                ),
            );

            $total_tables = count( $tables );
            $total_deleted = 0;

            // Check if we're done
            if ( $step >= $total_tables ) {
                // Get total deleted count from transient
                $total_deleted = get_transient( 'opti_behavior_range_delete_count' );
                delete_transient( 'opti_behavior_range_delete_count' );

                // Delete files within date range from all data directories
                $files_deleted = 0;
                $start_ts = strtotime( $start_date_full );
                $end_ts = strtotime( $end_date_full );

                // Main data directories: heatmaps, recordings, events
                $upload_dir = wp_upload_dir();
                $data_base = $upload_dir['basedir'] . '/opti-behavior-data';
                $data_dirs = array(
                    $data_base . '/heatmaps',
                    $data_base . '/recordings',
                    $data_base . '/events',
                );

                foreach ( $data_dirs as $dir ) {
                    if ( ! is_dir( $dir ) ) {
                        continue;
                    }
                    $iterator = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
                        RecursiveIteratorIterator::CHILD_FIRST
                    );
                    foreach ( $iterator as $item ) {
                        if ( $item->isFile() ) {
                            $file_time = $item->getMTime();
                            if ( $file_time >= $start_ts && $file_time <= $end_ts ) {
                                wp_delete_file( $item->getRealPath() );
                                $files_deleted++;
                            }
                        }
                    }
                }

                // Legacy recordings directory
                $legacy_dir = WP_CONTENT_DIR . '/opti-behavior-recordings';
                if ( is_dir( $legacy_dir ) ) {
                    $files = glob( $legacy_dir . '/*.json' );
                    if ( $files ) {
                        foreach ( $files as $file ) {
                            if ( is_file( $file ) ) {
                                $file_time = filemtime( $file );
                                if ( $file_time >= $start_ts && $file_time <= $end_ts ) {
                                    wp_delete_file( $file );
                                    $files_deleted++;
                                }
                            }
                        }
                    }
                }

                wp_send_json_success( array(
                    'status' => 'completed',
                    'message' => sprintf(
                        /* translators: 1: number of records, 2: number of files, 3: start date, 4: end date */
                        __( 'Successfully deleted %1$d records and %2$d data files (heatmaps, recordings, events) between %3$s and %4$s.', 'opti-behavior' ),
                        $total_deleted ? $total_deleted : 0,
                        $files_deleted,
                        $start_date,
                        $end_date
                    )
                ) );
            }

            // Delete from current table
            $current_table = $tables[ $step ];
            $table_name = $wpdb->prefix . $current_table['name'];

            // Check if table and column exist
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $table_exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
                DB_NAME,
                $table_name
            ) );

            $deleted_rows = 0;
            if ( $table_exists ) {
                if ( isset( $current_table['date_condition'], $current_table['date_columns'] ) && 'overlap' === $current_table['date_condition'] ) {
                    $from_column = $current_table['date_columns']['from'];
                    $to_column   = $current_table['date_columns']['to'];

                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names are hard-coded in the local table map.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $deleted_rows = $wpdb->query( $wpdb->prepare(
                        "DELETE FROM " . $table_name . " WHERE " . $from_column . " <= %s AND " . $to_column . " >= %s",
                        $end_date,
                        $start_date
                    ) );
                } else {
                    $date_column = $current_table['date_column'];

                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names are hard-coded in the local table map.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $deleted_rows = $wpdb->query( $wpdb->prepare(
                        "DELETE FROM " . $table_name . " WHERE " . $date_column . " BETWEEN %s AND %s",
                        $start_date_full,
                        $end_date_full
                    ) );
                }

                if ( $deleted_rows === false ) {
                    $deleted_rows = 0;
                }
            }

            // Update running total in transient
            $running_total = get_transient( 'opti_behavior_range_delete_count' );
            $running_total = $running_total ? $running_total : 0;
            $running_total += $deleted_rows;
            set_transient( 'opti_behavior_range_delete_count', $running_total, 3600 );

            $progress = round( ( ( $step + 1 ) / ( $total_tables + 1 ) ) * 100 );

            wp_send_json_success( array(
                'status' => 'processing',
                'step' => $step + 1,
                'total' => $total_tables + 1,
                'progress' => (int) $progress,
                'deleted_rows' => $deleted_rows,
                'current_table' => $current_table['label'],
                'message' => sprintf(
                    /* translators: %s: table label */
                    __( 'Deleting %s...', 'opti-behavior' ),
                    $current_table['label']
                )
            ) );
        }

        // =====================================================================
        // Smart Data Cleanup AJAX Handlers
        // =====================================================================

        /**
         * AJAX handler: Preview count of sessions matching conditions.
         *
         * @since 1.0.9
         */
        public function ajax_smart_cleanup_preview() {
            check_ajax_referer( 'opti_behavior_smart_cleanup', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via map_deep and sanitize_cleanup_conditions below.
            $conditions = isset( $_POST['conditions'] ) ? $this->sanitize_cleanup_conditions( map_deep( wp_unslash( $_POST['conditions'] ), 'sanitize_text_field' ) ) : array();

            if ( empty( $conditions ) ) {
                wp_send_json_error( array( 'message' => __( 'No conditions specified.', 'opti-behavior' ) ) );
            }

            $count = $this->count_sessions_by_conditions( $conditions );

            wp_send_json_success( array(
                'count'   => $count,
                'message' => sprintf(
                    /* translators: %d: number of sessions */
                    _n( '%d session matches your conditions.', '%d sessions match your conditions.', $count, 'opti-behavior' ),
                    $count
                ),
            ) );
        }

        /**
         * AJAX handler: Execute batched deletion of sessions matching conditions.
         *
         * @since 1.0.9
         */
        public function ajax_smart_cleanup_execute() {
            check_ajax_referer( 'opti_behavior_smart_cleanup', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via map_deep and sanitize_cleanup_conditions below.
            $conditions = isset( $_POST['conditions'] ) ? $this->sanitize_cleanup_conditions( map_deep( wp_unslash( $_POST['conditions'] ), 'sanitize_text_field' ) ) : array();
            $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;

            if ( empty( $conditions ) ) {
                wp_send_json_error( array( 'message' => __( 'No conditions specified.', 'opti-behavior' ) ) );
            }

            $result = $this->delete_sessions_by_conditions_impl( $conditions, $step );

            wp_send_json_success( $result );
        }

        /**
         * AJAX handler: Execute batched bot/spam session deletion.
         *
         * @since 1.0.9
         */
        public function ajax_bot_cleanup() {
            check_ajax_referer( 'opti_behavior_smart_cleanup', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            $step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;

            $result = $this->delete_bot_sessions_impl( $step );

            wp_send_json_success( $result );
        }

        /**
         * AJAX handler: Save auto-cleanup schedule settings.
         *
         * @since 1.0.9
         */
        public function ajax_save_auto_cleanup_settings() {
            check_ajax_referer( 'opti_behavior_smart_cleanup', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array values are sanitized individually below.
            $raw_settings = isset( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : array();

            $settings = array(
                'enabled'                  => ! empty( $raw_settings['enabled'] ),
                'frequency'                => isset( $raw_settings['frequency'] ) ? sanitize_text_field( $raw_settings['frequency'] ) : 'weekly',
                'conditions'               => isset( $raw_settings['conditions'] ) ? $this->sanitize_cleanup_conditions( $raw_settings['conditions'] ) : array(),
                'delete_orphaned_visitors' => ! empty( $raw_settings['delete_orphaned_visitors'] ),
                'last_run'                 => null,
            );

            // Validate frequency
            if ( ! in_array( $settings['frequency'], array( 'daily', 'weekly', 'monthly' ), true ) ) {
                $settings['frequency'] = 'weekly';
            }

            // Preserve last_run from existing settings
            $existing = get_option( 'opti_behavior_auto_cleanup_settings', array() );
            if ( ! empty( $existing['last_run'] ) ) {
                $settings['last_run'] = $existing['last_run'];
            }

            update_option( 'opti_behavior_auto_cleanup_settings', $settings );

            // Manage cron schedule
            $hook = 'opti_behavior_scheduled_smart_cleanup';
            $timestamp = wp_next_scheduled( $hook );

            if ( $settings['enabled'] ) {
                // Schedule or reschedule
                if ( $timestamp ) {
                    wp_unschedule_event( $timestamp, $hook );
                }
                $recurrence = $settings['frequency'];
                if ( $recurrence === 'monthly' ) {
                    // WordPress doesn't have monthly by default, use a custom interval
                    $recurrence = 'daily'; // We'll check inside the callback
                }
                wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, $hook );
            } else {
                // Unschedule
                if ( $timestamp ) {
                    wp_unschedule_event( $timestamp, $hook );
                }
            }

            wp_send_json_success( array(
                'message' => __( 'Auto-cleanup settings saved successfully.', 'opti-behavior' ),
                'settings' => $settings,
            ) );
        }

        /**
         * Sanitize cleanup conditions array.
         *
         * @since 1.0.9
         * @param array|string $raw Raw conditions data.
         * @return array Sanitized conditions.
         */
        private function sanitize_cleanup_conditions( $raw ) {
            if ( is_string( $raw ) ) {
                $raw = json_decode( $raw, true );
            }
            if ( ! is_array( $raw ) ) {
                return array();
            }

            $sanitized = array();

            $int_keys = array(
                'older_than_days', 'inactive_visitor_days',
                'min_duration', 'min_duration_age_days',
                'max_duration', 'max_duration_age_days',
                'min_events', 'min_events_age_days',
                'max_events',
                'min_page_views',
                'bounce_age_days',
                'single_visit_age_days',
            );

            $bool_keys = array(
                'bounce_only', 'include_bots', 'single_visit_only', 'delete_orphaned_visitors',
            );

            foreach ( $int_keys as $key ) {
                if ( isset( $raw[ $key ] ) ) {
                    $sanitized[ $key ] = absint( $raw[ $key ] );
                }
            }

            foreach ( $bool_keys as $key ) {
                if ( isset( $raw[ $key ] ) ) {
                    $sanitized[ $key ] = filter_var( $raw[ $key ], FILTER_VALIDATE_BOOLEAN );
                }
            }

            return $sanitized;
        }

		/**
		 * AJAX handler: Start Pro free trial.
		 *
		 * Saves trial start timestamp to WP options and attempts to notify the API.
		 * Trial activates locally even if API is unreachable (graceful degradation).
		 *
		 * @since 1.1.3
		 */
		private function ajax_start_pro_trial_impl() {
			// Verify nonce
			check_ajax_referer( 'opti_behavior_start_trial', 'nonce' );

			// Verify capabilities
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'opti-behavior' ) ) );
			}

			// Check if trial already started
			$trial_started = get_option( 'opti_behavior_pro_trial_started', 0 );
			if ( $trial_started > 0 ) {
				$expires   = $trial_started + ( 180 * DAY_IN_SECONDS );
				$days_left = max( 0, (int) ceil( ( $expires - time() ) / DAY_IN_SECONDS ) );
				wp_send_json_success( array(
					'message'      => __( 'Your Pro trial is already active!', 'opti-behavior' ),
					'days_left'    => $days_left,
					'download_url' => $this->get_pro_download_url(),
				) );
			}

			// Activate trial locally
			$now = time();
			update_option( 'opti_behavior_pro_trial_started', $now );
			delete_option( 'opti_behavior_pro_trial_banner_dismissed' );

			// Calculate expiry
			$expires   = $now + ( 180 * DAY_IN_SECONDS );
			$days_left = 180;

			// Attempt to notify the API (non-blocking, informational)
			$this->notify_api_trial_started();

			wp_send_json_success( array(
				'message'      => __( 'Pro trial activated! You have 6 months of free access to all Pro features.', 'opti-behavior' ),
				'days_left'    => $days_left,
				'download_url' => $this->get_pro_download_url(),
			) );
		}

		/**
		 * AJAX handler: Dismiss trial banner.
		 *
		 * Stores a dismiss timestamp. Banner will re-appear after 30 days.
		 *
		 * @since 1.1.3
		 */
		private function ajax_dismiss_trial_banner_impl() {
			check_ajax_referer( 'opti_behavior_dismiss_trial', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'opti-behavior' ) ) );
			}

			update_option( 'opti_behavior_pro_trial_banner_dismissed', time() );
			wp_send_json_success( array( 'message' => 'Banner dismissed' ) );
		}

		/**
		 * Get Pro download URL with access code.
		 *
		 * Mirrors the logic in recordings-upgrade-page.php — requests a one-time
		 * access code from the API so the download page can verify the visitor.
		 *
		 * @since 1.1.3
		 * @return string Download URL.
		 */
		private function get_pro_download_url() {
			$current_user = wp_get_current_user();
			$cache_key    = 'ob_dl_access_' . md5( $current_user->user_login . site_url() );
			$access_code  = get_transient( $cache_key );

			if ( ! $access_code ) {
				$api_response = wp_remote_post(
					'https://api.optiuser.com/request-download-access',
					array(
						'body'    => wp_json_encode( array(
							'site_url' => site_url(),
							'username' => $current_user->user_login,
							'email'    => $current_user->user_email,
						) ),
						'headers' => array( 'Content-Type' => 'application/json' ),
						'timeout' => 10,
					)
				);
				if ( ! is_wp_error( $api_response ) ) {
					$api_body = json_decode( wp_remote_retrieve_body( $api_response ), true );
					if ( ! empty( $api_body['data']['access_code'] ) ) {
						$access_code = $api_body['data']['access_code'];
						set_transient( $cache_key, $access_code, 10 * MINUTE_IN_SECONDS );
					}
				}
			}

			return add_query_arg(
				array(
					'site_url'    => rawurlencode( site_url() ),
					'username'    => rawurlencode( $current_user->user_login ),
					'email'       => rawurlencode( $current_user->user_email ),
					'access_code' => rawurlencode( $access_code ? $access_code : '' ),
				),
				'https://optiuser.com/opti-behavior/ob-download-pro/'
			);
		}


		/**
		 * Get Smart Insights notification settings with safe defaults.
		 *
		 * @since 1.3.5
		 * @return array
		 */
		private function get_smart_insights_notification_settings_impl() {
			$defaults = array(
				'enabled'                 => true,
				'launcher_behavior'       => 'show_badge',
				'priority_threshold'      => 'high',
				'period'                  => 'last7days',
				'include_locked_previews' => false,
			);

			$settings = get_option( 'opti_behavior_smart_insights_notifications', array() );
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			$settings = wp_parse_args( $settings, $defaults );

			$settings['enabled']                 = ! empty( $settings['enabled'] );
			$settings['include_locked_previews'] = ! empty( $settings['include_locked_previews'] );

			if ( ! in_array( $settings['launcher_behavior'], array( 'show_badge', 'minimized', 'compact_side', 'opti_pages_only' ), true ) ) {
				$settings['launcher_behavior'] = $defaults['launcher_behavior'];
			}
			if ( ! in_array( $settings['priority_threshold'], array( 'all', 'medium', 'high' ), true ) ) {
				$settings['priority_threshold'] = $defaults['priority_threshold'];
			}
			if ( ! in_array( $settings['period'], array( 'last7days', 'last14days', 'last30days' ), true ) ) {
				$settings['period'] = $defaults['period'];
			}

			return $settings;
		}

		/**
		 * Get current user's Smart Insights notification state.
		 *
		 * @since 1.3.5
		 * @return array
		 */
		private function get_smart_insights_notification_user_state_impl() {
			$user_id             = get_current_user_id();
			$settings            = $this->get_smart_insights_notification_settings_impl();
			$hidden_meta         = (bool) get_user_meta( $user_id, 'opti_behavior_si_notification_hidden', true );
			$minimized_meta      = (bool) get_user_meta( $user_id, 'opti_behavior_si_notification_minimized', true );
			$is_compact_behavior = in_array( $settings['launcher_behavior'], array( 'minimized', 'compact_side' ), true );
			$legacy_state        = 'visible';
			$compact_reason      = '';

			if ( ! $settings['enabled'] ) {
				$state        = 'disabled';
				$legacy_state = 'disabled';
			} elseif ( $hidden_meta ) {
				$state          = 'compact';
				$legacy_state   = 'hidden';
				$compact_reason = 'user_hidden';
			} elseif ( $minimized_meta ) {
				$state          = 'compact';
				$legacy_state   = 'minimized';
				$compact_reason = 'user_minimized';
			} elseif ( $is_compact_behavior ) {
				$state          = 'compact';
				$legacy_state   = 'minimized' === $settings['launcher_behavior'] ? 'minimized' : 'compact';
				$compact_reason = 'site_default';
			} else {
				$state = 'visible';
			}

			return array(
				'state'             => $state,
				'display_state'     => $state,
				'legacy_state'      => $legacy_state,
				'last_seen'         => (int) get_user_meta( $user_id, 'opti_behavior_si_notifications_last_seen', true ),
				'is_compact'        => 'compact' === $state,
				'is_hidden'         => false,
				'is_enabled'        => 'disabled' !== $state,
				'can_restore'       => 'compact' === $state,
				'compact_reason'    => $compact_reason,
				'launcher_behavior' => $settings['launcher_behavior'],
				'meta'              => array(
					'hidden'    => $hidden_meta,
					'minimized' => $minimized_meta,
				),
			);
		}

		/**
		 * Get human state label for settings.
		 *
		 * @since 1.3.5
		 * @param string $state State key.
		 * @return string
		 */
		private function get_smart_insights_notification_state_label_impl( $state ) {
			$labels = array(
				'visible'   => __( 'Visible', 'opti-behavior' ),
				'minimized' => __( 'Minimized', 'opti-behavior' ),
				'compact'   => __( 'Compact side mode', 'opti-behavior' ),
				'hidden'    => __( 'Compact side mode', 'opti-behavior' ),
				'disabled'  => __( 'Disabled by site settings', 'opti-behavior' ),
			);

			return isset( $labels[ $state ] ) ? $labels[ $state ] : $labels['visible'];
		}

		/**
		 * Check whether the lightweight global launcher should load on this admin screen.
		 *
		 * @since 1.3.5
		 * @param string $hook_suffix Admin hook suffix.
		 * @return bool
		 */
		private function should_load_smart_insights_notifications_impl( $hook_suffix = '' ) {
			if ( ! is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
				return false;
			}

			$settings = $this->get_smart_insights_notification_settings_impl();
			if ( empty( $settings['enabled'] ) ) {
				return false;
			}

			$user_state = $this->get_smart_insights_notification_user_state_impl();
			if ( 'disabled' === $user_state['state'] ) {
				return false;
			}

			$is_opti_behavior_page = false !== strpos( (string) $hook_suffix, 'opti-behavior-' );
			if ( ! $is_opti_behavior_page && function_exists( 'get_current_screen' ) ) {
				$screen = get_current_screen();
				if ( $screen && ! empty( $screen->id ) ) {
					$is_opti_behavior_page = false !== strpos( $screen->id, 'opti-behavior' ) || false !== strpos( $screen->id, 'opti_behavior' );
				}
			}

			if ( 'opti_pages_only' === $settings['launcher_behavior'] && ! $is_opti_behavior_page ) {
				return false;
			}

			return true;
		}

		/**
		 * AJAX: compact Smart Insights notification payload.
		 *
		 * @since 1.3.5
		 */
		private function ajax_smart_insights_notifications_payload_impl() {
			$this->smart_insights_notifications_ajax_check();

			wp_send_json_success( $this->get_smart_insights_notifications_payload_impl() );
		}

		/**
		 * AJAX: update current user's Smart Insights notification state.
		 *
		 * @since 1.3.5
		 */
		private function ajax_smart_insights_notification_state_impl() {
			$this->smart_insights_notifications_ajax_check();

			$user_id = get_current_user_id();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_notifications_ajax_check() above.
			$action  = isset( $_POST['state_action'] ) ? sanitize_key( wp_unslash( $_POST['state_action'] ) ) : '';

			switch ( $action ) {
				case 'compact':
				case 'minimize':
					update_user_meta( $user_id, 'opti_behavior_si_notification_minimized', 1 );
					delete_user_meta( $user_id, 'opti_behavior_si_notification_hidden' );
					break;
				case 'hide':
				case 'hide_to_side':
					update_user_meta( $user_id, 'opti_behavior_si_notification_hidden', 1 );
					delete_user_meta( $user_id, 'opti_behavior_si_notification_minimized' );
					break;
				case 'show':
				case 'restore':
					delete_user_meta( $user_id, 'opti_behavior_si_notification_hidden' );
					delete_user_meta( $user_id, 'opti_behavior_si_notification_minimized' );
					break;
				case 'mark_seen':
					update_user_meta( $user_id, 'opti_behavior_si_notifications_last_seen', time() );
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown notification state action.', 'opti-behavior' ) ) );
			}

			wp_send_json_success( $this->get_smart_insights_notifications_payload_impl() );
		}

		/**
		 * Build compact notification payload.
		 *
		 * @since 1.3.5
		 * @return array
		 */
		private function get_smart_insights_notifications_payload_impl() {
			$settings   = $this->get_smart_insights_notification_settings_impl();
			$user_state = $this->get_smart_insights_notification_user_state_impl();

			$payload = array(
				'enabled'          => ! empty( $settings['enabled'] ),
				'state'            => $user_state['state'],
				'display_state'    => $user_state['display_state'],
				'legacy_state'     => $user_state['legacy_state'],
				'is_compact'       => ! empty( $user_state['is_compact'] ),
				'is_hidden'        => ! empty( $user_state['is_hidden'] ),
				'is_enabled'       => ! empty( $user_state['is_enabled'] ),
				'can_restore'      => ! empty( $user_state['can_restore'] ),
				'compact_reason'   => $user_state['compact_reason'],
				'launcher_behavior' => $settings['launcher_behavior'],
				'unread_count'     => 0,
				'highest_severity' => '',
				'items'            => array(),
				'center_url'       => admin_url( 'admin.php?page=opti-behavior-smart-insights' ),
				'settings_url'     => admin_url( 'admin.php?page=opti-behavior-settings&settings_tab=smart-insights' ),
				'include_locked'   => ! empty( $settings['include_locked_previews'] ),
				'actions'          => array(
					'compact'   => 'compact',
					'restore'   => 'restore',
					'mark_seen' => 'mark_seen',
				),
				'compact'          => array(
					'enabled'        => ! empty( $user_state['is_compact'] ),
					'restore_action' => 'restore',
					'compact_action' => 'compact',
					'label'          => __( 'Restore Smart Insights launcher', 'opti-behavior' ),
					'aria_label'     => __( 'Restore Smart Insights notifications from compact side mode', 'opti-behavior' ),
				),
				'scope_note'       => __( 'Notification badge counts unread notification-worthy Smart Insights for the current user; it does not change global insight statuses or Smart Insights center counts.', 'opti-behavior' ),
			);

			if ( empty( $settings['enabled'] ) || ! current_user_can( 'manage_options' ) ) {
				$payload['enabled']       = false;
				$payload['state']         = 'disabled';
				$payload['display_state'] = 'disabled';
				$payload['is_enabled']    = false;
				$payload['is_compact']    = false;
				$payload['can_restore']   = false;
				$payload['compact']['enabled'] = false;
				return $payload;
			}

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator ) {
				return $payload;
			}

			$period = $settings['period'];
			$range  = $generator->get_date_range_for_period( $period, '', '' );
			if ( is_wp_error( $range ) ) {
				return $payload;
			}

			$repository = $generator->get_repository();
			$items      = $repository->get_insights(
				array(
					'limit'             => 50,
					'date_overlap_from' => $range['from'],
					'date_overlap_to'   => $range['to'],
					'orderby'           => 'last_seen_at',
					'order'             => 'DESC',
					'status__in'        => array(
						Opti_Behavior_Smart_Insights_Repository::STATUS_NEW,
						Opti_Behavior_Smart_Insights_Repository::STATUS_VIEWED,
						Opti_Behavior_Smart_Insights_Repository::STATUS_IN_PROGRESS,
					),
				)
			);

			if ( method_exists( $repository, 'collapse_open_insights_by_group' ) ) {
				$items = $repository->collapse_open_insights_by_group( $items );
			}

			$items = $this->get_smart_insights_capabilities_impl()->filter_insights_for_viewer( $items, 'notification' );
			$items = array_map( array( $this, 'sanitize_smart_insights_entity_links_impl' ), is_array( $items ) ? $items : array() );
			$items = array_map( array( $this, 'localize_smart_insights_insight_impl' ), $items );
			$items = $this->filter_smart_insights_notifications_by_settings_impl( $items, $settings );
			$items = $this->sort_smart_insights_notifications_impl( $items );

			$last_seen       = (int) $user_state['last_seen'];
			$unread_count    = 0;
			$highest_weight  = 0;
			$highest_label   = '';

			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || ! empty( $item['is_locked_preview'] ) ) {
					continue;
				}

				$item_timestamp = $this->get_smart_insights_notification_timestamp_impl( $item );
				if ( 0 === $last_seen || $item_timestamp > $last_seen ) {
					$unread_count++;
					$severity_label = $this->get_smart_insights_notification_severity_impl( $item );
					$weight         = $this->get_smart_insights_notification_severity_weight_impl( $severity_label );
					if ( $weight > $highest_weight ) {
						$highest_weight = $weight;
						$highest_label  = strtolower( $severity_label );
					}
				}
			}

			$payload['unread_count']     = $unread_count;
			$payload['highest_severity'] = $highest_label;
			$payload['items']            = array_map( array( $this, 'format_smart_insights_notification_item_impl' ), array_slice( $items, 0, 5 ) );

			if ( ! empty( $settings['include_locked_previews'] ) ) {
				$payload['locked_preview'] = array(
					'title'      => __( 'Pro can monitor recordings, forms, errors, and journeys.', 'opti-behavior' ),
					'detail_url' => $payload['center_url'],
				);
			}

			return $payload;
		}

		/**
		 * Filter notification items by threshold and locked preview policy.
		 *
		 * @since 1.3.5
		 * @param array $items    Insights.
		 * @param array $settings Settings.
		 * @return array
		 */
		private function filter_smart_insights_notifications_by_settings_impl( $items, $settings ) {
			$threshold = isset( $settings['priority_threshold'] ) ? sanitize_key( $settings['priority_threshold'] ) : 'high';
			$minimum   = 'all' === $threshold ? 1 : ( 'medium' === $threshold ? 2 : 3 );

			return array_values(
				array_filter(
					is_array( $items ) ? $items : array(),
					function( $item ) use ( $settings, $minimum ) {
						if ( ! is_array( $item ) ) {
							return false;
						}

						if ( ! empty( $item['is_locked_preview'] ) && empty( $settings['include_locked_previews'] ) ) {
							return false;
						}

						return $this->get_smart_insights_notification_severity_weight_impl( $this->get_smart_insights_notification_severity_impl( $item ) ) >= $minimum;
					}
				)
			);
		}

		/**
		 * Sort notifications by severity, priority, then recency.
		 *
		 * @since 1.3.5
		 * @param array $items Insights.
		 * @return array
		 */
		private function sort_smart_insights_notifications_impl( $items ) {
			usort(
				$items,
				function( $a, $b ) {
					$severity_delta = $this->get_smart_insights_notification_severity_weight_impl( $this->get_smart_insights_notification_severity_impl( $b ) ) - $this->get_smart_insights_notification_severity_weight_impl( $this->get_smart_insights_notification_severity_impl( $a ) );
					if ( 0 !== $severity_delta ) {
						return $severity_delta;
					}

					$score_a = isset( $a['scores']['priority_score'] ) ? (int) $a['scores']['priority_score'] : 0;
					$score_b = isset( $b['scores']['priority_score'] ) ? (int) $b['scores']['priority_score'] : 0;
					if ( $score_a !== $score_b ) {
						return $score_b - $score_a;
					}

					return $this->get_smart_insights_notification_timestamp_impl( $b ) - $this->get_smart_insights_notification_timestamp_impl( $a );
				}
			);

			return $items;
		}

		/**
		 * Format a compact notification item.
		 *
		 * @since 1.3.5
		 * @param array $item Insight row.
		 * @return array
		 */
		private function format_smart_insights_notification_item_impl( $item ) {
			$id       = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$metric   = $this->get_smart_insights_notification_metric_impl( $item );
			$severity = $this->get_smart_insights_notification_severity_impl( $item );
			$status   = sanitize_key( $item['status'] ?? '' );

			return array(
				'id'                => $id,
				'title'             => sanitize_text_field( $item['signal_name'] ?? __( 'Smart Insight', 'opti-behavior' ) ),
				'severity'          => sanitize_key( $severity ),
				'severity_label'    => $this->get_smart_insights_notification_severity_label_impl( $severity ),
				'priority_score'    => isset( $item['scores']['priority_score'] ) ? (int) $item['scores']['priority_score'] : 0,
				'status'            => $status,
				'status_label'      => $this->get_smart_insights_status_label_impl( $status ),
				'entity_label'      => sanitize_text_field( $item['entity_label'] ?? $item['entity_id'] ?? __( 'Site-wide', 'opti-behavior' ) ),
				'category'          => sanitize_text_field( $item['category'] ?? '' ),
				'metric_label'      => $metric['label'],
				'metric_value'      => $metric['value'],
				'detected_at'       => sanitize_text_field( $item['last_seen_at'] ?? $item['updated_at'] ?? $item['created_at'] ?? $item['date_to'] ?? '' ),
				'detail_url'        => admin_url( 'admin.php?page=opti-behavior-smart-insights&insight_id=' . $id ),
				'is_locked_preview' => ! empty( $item['is_locked_preview'] ),
			);
		}

		/**
		 * Get primary metric summary for a notification item.
		 *
		 * @since 1.3.5
		 * @param array $item Insight row.
		 * @return array
		 */
		private function get_smart_insights_notification_metric_impl( $item ) {
			$metrics = isset( $item['metrics'] ) && is_array( $item['metrics'] ) ? $item['metrics'] : array();
			$primary = isset( $metrics['primary_evidence'] ) && is_array( $metrics['primary_evidence'] ) ? $metrics['primary_evidence'] : array();
			$keys    = isset( $primary['metric_keys'] ) && is_array( $primary['metric_keys'] ) ? $primary['metric_keys'] : array();

			foreach ( $keys as $key ) {
				$value = $this->get_smart_insights_notification_metric_value_impl( $metrics, $key );
				if ( null !== $value && '' !== $value ) {
					return array(
						'label' => $this->get_smart_insights_notification_metric_label_impl( $key, $primary['label'] ?? '' ),
						'value' => sanitize_text_field( $this->format_smart_insights_notification_metric_value_impl( $value, $key ) ),
					);
				}
			}

			$fallback_keys = array( 'page_sessions', 'sessions', 'page_bounce_rate', 'bounce_rate', 'page_exit_rate', 'exit_rate', 'page_avg_scroll_depth', 'avg_scroll_depth' );
			foreach ( $fallback_keys as $key ) {
				$value = $this->get_smart_insights_notification_metric_value_impl( $metrics, $key );
				if ( null !== $value && '' !== $value ) {
					return array(
						'label' => $this->get_smart_insights_notification_metric_label_impl( $key ),
						'value' => sanitize_text_field( $this->format_smart_insights_notification_metric_value_impl( $value, $key ) ),
					);
				}
			}

			return array(
				'label' => __( 'Signal', 'opti-behavior' ),
				'value' => __( 'Review recommended', 'opti-behavior' ),
			);
		}

		/**
		 * Read metric value from nested Smart Insights metrics.
		 *
		 * @since 1.3.5
		 * @param array  $metrics Metrics.
		 * @param string $key     Metric key.
		 * @return mixed|null
		 */
		private function get_smart_insights_notification_metric_value_impl( $metrics, $key ) {
			if ( isset( $metrics[ $key ] ) ) {
				return $metrics[ $key ];
			}

			if ( isset( $metrics['signal_metrics'][ $key ] ) ) {
				return $metrics['signal_metrics'][ $key ];
			}

			return null;
		}

		/**
		 * Format compact metric values.
		 *
		 * @since 1.3.5
		 * @param mixed  $value Value.
		 * @param string $key   Metric key.
		 * @return string
		 */
		private function format_smart_insights_notification_metric_value_impl( $value, $key ) {
			if ( is_numeric( $value ) ) {
				$number = (float) $value;
				if ( false !== strpos( $key, 'rate' ) || false !== strpos( $key, 'depth' ) || false !== strpos( $key, 'percent' ) ) {
					return round( $number, 1 ) . '%';
				}
				return number_format_i18n( $number, $number === floor( $number ) ? 0 : 1 );
			}

			return wp_strip_all_tags( (string) $value );
		}

		/**
		 * Get a localized notification metric label.
		 *
		 * @since 1.4.1
		 * @param string $key      Metric key.
		 * @param string $fallback Optional stored label.
		 * @return string
		 */
		private function get_smart_insights_notification_metric_label_impl( $key, $fallback = '' ) {
			$labels = array(
				'page_sessions'          => __( 'Sessions', 'opti-behavior' ),
				'sessions'               => __( 'Sessions', 'opti-behavior' ),
				'pageviews'              => __( 'Pageviews', 'opti-behavior' ),
				'page_bounce_rate'       => __( 'Bounce rate', 'opti-behavior' ),
				'bounce_rate'            => __( 'Bounce rate', 'opti-behavior' ),
				'page_exit_rate'         => __( 'Exit rate', 'opti-behavior' ),
				'exit_rate'              => __( 'Exit rate', 'opti-behavior' ),
				'page_avg_scroll_depth'  => __( 'Avg. scroll depth', 'opti-behavior' ),
				'avg_scroll_depth'       => __( 'Avg. scroll depth', 'opti-behavior' ),
				'avg_time_on_page'       => __( 'Avg. time on page', 'opti-behavior' ),
				'page_avg_time_on_page'  => __( 'Avg. time on page', 'opti-behavior' ),
				'mobile_sessions'        => __( 'Mobile sessions', 'opti-behavior' ),
				'mobile_bounce_rate'     => __( 'Mobile bounce rate', 'opti-behavior' ),
			);

			if ( isset( $labels[ $key ] ) ) {
				return $labels[ $key ];
			}

			return '' !== $fallback ? sanitize_text_field( $fallback ) : sanitize_text_field( ucwords( str_replace( '_', ' ', $key ) ) );
		}

		/**
		 * Get notification severity label.
		 *
		 * @since 1.3.5
		 * @param array $item Insight row.
		 * @return string
		 */
		private function get_smart_insights_notification_severity_impl( $item ) {
			return sanitize_text_field( $item['scores']['priority_label'] ?? 'Low' );
		}

		/**
		 * Localize notification severity labels while keeping the internal key stable.
		 *
		 * @since 1.4.1
		 * @param string $severity Severity key or stored label.
		 * @return string
		 */
		private function get_smart_insights_notification_severity_label_impl( $severity ) {
			$key = strtolower( sanitize_key( $severity ) );
			$labels = array(
				'critical' => __( 'Critical', 'opti-behavior' ),
				'high'     => __( 'High', 'opti-behavior' ),
				'medium'   => __( 'Medium', 'opti-behavior' ),
				'low'      => __( 'Low', 'opti-behavior' ),
			);

			return isset( $labels[ $key ] ) ? $labels[ $key ] : sanitize_text_field( $severity );
		}

		/**
		 * Localize Smart Insights status keys for compact notification cards.
		 *
		 * @since 1.4.1
		 * @param string $status Status key.
		 * @return string
		 */
		private function get_smart_insights_status_label_impl( $status ) {
			$labels = array(
				'new'           => __( 'New', 'opti-behavior' ),
				'viewed'        => __( 'Reviewed', 'opti-behavior' ),
				'in_progress'   => __( 'In progress', 'opti-behavior' ),
				'resolved'      => __( 'Resolved', 'opti-behavior' ),
				'ignored'       => __( 'Ignored', 'opti-behavior' ),
				'auto_resolved' => __( 'Auto-resolved', 'opti-behavior' ),
			);

			return isset( $labels[ $status ] ) ? $labels[ $status ] : sanitize_text_field( $status );
		}

		/**
		 * Get severity weight.
		 *
		 * @since 1.3.5
		 * @param string $severity Severity.
		 * @return int
		 */
		private function get_smart_insights_notification_severity_weight_impl( $severity ) {
			$severity = strtolower( sanitize_key( $severity ) );
			if ( 'critical' === $severity ) {
				return 4;
			}
			if ( 'high' === $severity ) {
				return 3;
			}
			if ( 'medium' === $severity ) {
				return 2;
			}
			return 1;
		}

		/**
		 * Get timestamp for unread comparisons.
		 *
		 * @since 1.3.5
		 * @param array $item Insight row.
		 * @return int
		 */
		private function get_smart_insights_notification_timestamp_impl( $item ) {
			$value = $item['last_seen_at'] ?? $item['updated_at'] ?? $item['created_at'] ?? $item['date_to'] ?? '';
			$time  = $value ? strtotime( (string) $value ) : 0;

			return $time ? $time : 0;
		}

		/**
		 * Verify notification AJAX nonce and capability.
		 *
		 * @since 1.3.5
		 */
		private function smart_insights_notifications_ajax_check() {
			check_ajax_referer( 'opti_behavior_smart_insights_notifications', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
			}
		}

		/**
		 * AJAX: list Smart Insights.
		 *
		 * @since 1.3.3
		 */
		private function ajax_smart_insights_list_impl() {
			$this->smart_insights_ajax_check();

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insights are not available yet.', 'opti-behavior' ) ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$period                = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : Opti_Behavior_Smart_Insights_Generator::DEFAULT_PERIOD;
			$start_date            = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
			$end_date              = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
			$context               = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'center';
			$auto_refresh_if_stale = ! empty( $_POST['auto_refresh_if_stale'] ) && 'center' === $context;
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$range      = $generator->get_date_range_for_period( $period, $start_date, $end_date );
			if ( is_wp_error( $range ) ) {
				wp_send_json_error( array( 'message' => $range->get_error_message() ) );
			}

			$generation = $auto_refresh_if_stale
				? $this->maybe_generate_smart_insights_for_request_impl( $generator, $period, $range, 'ajax_stale_refresh' )
				: $this->get_smart_insights_read_only_generation_state_impl( $generator, $period, $range, 'ajax_list' );

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$limit       = isset( $_POST['limit'] ) ? absint( wp_unslash( $_POST['limit'] ) ) : 20;
			$offset      = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
			$status      = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$category    = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
			$confidence  = isset( $_POST['confidence'] ) ? sanitize_key( wp_unslash( $_POST['confidence'] ) ) : '';
			$search      = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
			$signal_id   = isset( $_POST['signal_id'] ) ? sanitize_key( wp_unslash( $_POST['signal_id'] ) ) : '';
			$entity_type = isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( $_POST['entity_type'] ) ) : '';
			$top_only    = ! empty( $_POST['top_only'] ) || 'dashboard' === $context;
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$repository = $generator->get_repository();
			$query_args = array(
				'limit'     => 500,
				'offset'    => $offset,
				'date_from' => $range['from'],
				'date_to'   => $range['to'],
				'orderby'   => 'last_seen_at',
				'order'     => 'DESC',
			);
			$requested_limit  = $limit ? min( 100, $limit ) : 20;
			$requested_offset = $query_args['offset'];

			if ( $status ) {
				if ( 'active' === $status ) {
					$query_args['status__in'] = array(
						Opti_Behavior_Smart_Insights_Repository::STATUS_NEW,
						Opti_Behavior_Smart_Insights_Repository::STATUS_VIEWED,
						Opti_Behavior_Smart_Insights_Repository::STATUS_IN_PROGRESS,
					);
				} else {
					$query_args['status'] = $status;
				}
			}
			if ( $category ) {
				$query_args['category'] = $category;
			}
			if ( $signal_id ) {
				$query_args['signal_id'] = $signal_id;
			}
			if ( $entity_type ) {
				$query_args['entity_type'] = $entity_type;
			}
			if ( $top_only ) {
				$query_args['limit'] = $requested_limit;
			}

			$capabilities     = $this->get_smart_insights_capabilities_impl();
			$matching_args    = $query_args;
			$matching_args['offset'] = 0;
			$matching_items   = $top_only ? $repository->get_top_insights( $matching_args ) : $repository->get_insights( $matching_args );
			if ( method_exists( $repository, 'collapse_open_insights_by_group' ) ) {
				$matching_items = $repository->collapse_open_insights_by_group( $matching_items );
			}
			$matching_items = $capabilities->filter_insights_for_viewer( $matching_items, $top_only ? 'dashboard' : 'list' );
			$matching_items = array_map( array( $this, 'sanitize_smart_insights_entity_links_impl' ), $matching_items );
			$matching_items = array_map( array( $this, 'localize_smart_insights_insight_impl' ), $matching_items );

			if ( ! $top_only ) {
				$matching_items = $this->filter_smart_insights_list_items_impl(
					$matching_items,
					array(
						'confidence' => $confidence,
						'search'     => $search,
					)
				);
			}

			$items = $top_only ? $matching_items : array_slice( $matching_items, $requested_offset, $requested_limit );

			$filter_items = $items;
			if ( ! $top_only ) {
				$filter_query_args            = $query_args;
				$filter_query_args['limit']   = 500;
				$filter_query_args['offset']  = 0;
				$filter_query_args['category'] = '';
				$filter_query_args['entity_type'] = '';
				$filter_items                 = $repository->get_insights( $filter_query_args );
				if ( method_exists( $repository, 'collapse_open_insights_by_group' ) ) {
					$filter_items = $repository->collapse_open_insights_by_group( $filter_items );
				}
				$filter_items                 = $capabilities->filter_insights_for_viewer( $filter_items, 'list' );
				$filter_items                 = array_map( array( $this, 'sanitize_smart_insights_entity_links_impl' ), $filter_items );
				$filter_items                 = array_map( array( $this, 'localize_smart_insights_insight_impl' ), $filter_items );
			}

			$total_query_args = array(
				'limit'     => 500,
				'offset'    => 0,
				'date_from' => $range['from'],
				'date_to'   => $range['to'],
				'orderby'   => 'last_seen_at',
				'order'     => 'DESC',
			);
			$total_count      = $this->get_smart_insights_scoped_count_impl( $repository, $total_query_args, false );
			$matching_count   = $this->get_smart_insights_scoped_count_impl(
				$repository,
				$query_args,
				! $top_only && ( '' !== $confidence || '' !== $search ),
				$matching_items
			);
			if ( $top_only ) {
				$matching_count = count( $matching_items );
			}
			$matching_counts = $this->get_smart_insights_counts_impl( $matching_items );

			wp_send_json_success(
				array(
					'items'          => $items,
					'insights'       => $items,
					'counts'         => $matching_counts,
					'visible_count'  => count( $items ),
					'matching_count' => $matching_count,
					'total_count'    => $total_count,
					'filters'        => $this->get_smart_insights_filter_options_impl( $filter_items ),
					'date_range'     => $range,
					'generation'     => is_wp_error( $generation ) ? array( 'error' => $generation->get_error_message() ) : $generation,
					'state'          => $this->get_smart_insights_response_state_impl( $items, $generation ),
				)
			);
		}

		/**
		 * AJAX: get Smart Insight detail.
		 *
		 * @since 1.3.3
		 */
		private function ajax_smart_insights_detail_impl() {
			$this->smart_insights_ajax_check();

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insights are not available yet.', 'opti-behavior' ) ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$insight_id = isset( $_POST['insight_id'] ) ? absint( wp_unslash( $_POST['insight_id'] ) ) : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$insight    = $generator->get_repository()->get_insight( $insight_id );
			if ( ! $insight ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insight not found.', 'opti-behavior' ) ) );
			}

			$insight = $this->get_smart_insights_capabilities_impl()->filter_insight_for_viewer( $insight, 'detail' );
			$insight = $this->sanitize_smart_insights_entity_links_impl( $insight );
			$insight = $this->localize_smart_insights_insight_impl( $insight );

			wp_send_json_success( array( 'insight' => $insight ) );
		}

		/**
		 * AJAX: force Smart Insights refresh.
		 *
		 * @since 1.3.3
		 */
		private function ajax_smart_insights_refresh_impl() {
			$this->smart_insights_ajax_check();

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insights are not available yet.', 'opti-behavior' ) ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$period     = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : Opti_Behavior_Smart_Insights_Generator::DEFAULT_PERIOD;
			$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
			$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$range      = $generator->get_date_range_for_period( $period, $start_date, $end_date );
			if ( is_wp_error( $range ) ) {
				wp_send_json_error( array( 'message' => $range->get_error_message() ) );
			}

			$result = $generator->generate_for_period(
				$range['from'],
				$range['to'],
				array(
					'force'           => true,
					'source'          => 'ajax_refresh',
					// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
					'candidate_limit' => isset( $_POST['candidate_limit'] ) ? absint( wp_unslash( $_POST['candidate_limit'] ) ) : 50,
					// phpcs:enable WordPress.Security.NonceVerification.Missing
				)
			);

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$items = $generator->get_repository()->get_top_insights(
				array(
					// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
					'limit'     => isset( $_POST['limit'] ) ? absint( wp_unslash( $_POST['limit'] ) ) : 5,
					// phpcs:enable WordPress.Security.NonceVerification.Missing
					'date_from' => $range['from'],
					'date_to'   => $range['to'],
				)
			);
			$items = $this->get_smart_insights_capabilities_impl()->filter_insights_for_viewer( $items, 'dashboard' );
			$items = array_map( array( $this, 'sanitize_smart_insights_entity_links_impl' ), $items );
			$items = array_map( array( $this, 'localize_smart_insights_insight_impl' ), $items );
			$total_count = $this->get_smart_insights_scoped_count_impl(
				$generator->get_repository(),
				array(
					'date_from' => $range['from'],
					'date_to'   => $range['to'],
				),
				false
			);

			wp_send_json_success(
				array(
					'generation'     => $result,
					'items'          => $items,
					'insights'       => $items,
					'counts'         => $this->get_smart_insights_counts_impl( $items ),
					'visible_count'  => count( $items ),
					'matching_count' => count( $items ),
					'total_count'    => $total_count,
					'date_range'     => $range,
				)
			);
		}

		/**
		 * AJAX: update Smart Insight status.
		 *
		 * @since 1.3.3
		 */
		private function ajax_smart_insights_update_status_impl() {
			$this->smart_insights_ajax_check();

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insights are not available yet.', 'opti-behavior' ) ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$insight_id = isset( $_POST['insight_id'] ) ? absint( wp_unslash( $_POST['insight_id'] ) ) : 0;
			$status     = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( in_array( $status, array( 'reviewed', 'mark_reviewed' ), true ) ) {
				$status = Opti_Behavior_Smart_Insights_Repository::STATUS_VIEWED;
			}
			$result     = $generator->get_repository()->update_status( $insight_id, $status );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$insight = $generator->get_repository()->get_insight( $insight_id );
			$insight = $this->get_smart_insights_capabilities_impl()->filter_insight_for_viewer( $insight, 'list' );
			$insight = $this->sanitize_smart_insights_entity_links_impl( $insight );
			$insight = $this->localize_smart_insights_insight_impl( $insight );

			wp_send_json_success(
				array(
					'updated' => true,
					'insight' => $insight,
				)
			);
		}

		/**
		 * AJAX: build Weekly CRO Summary from stored Smart Insights.
		 *
		 * @since 1.3.3
		 */
		private function ajax_smart_insights_summary_impl() {
			$this->smart_insights_ajax_check();

			$generator = $this->get_smart_insights_generator_impl();
			if ( ! $generator || ! class_exists( 'Opti_Behavior_Smart_Insights_Weekly_Summary' ) ) {
				wp_send_json_error( array( 'message' => __( 'Smart Insights summary is not available yet.', 'opti-behavior' ) ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
			$period     = isset( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : Opti_Behavior_Smart_Insights_Generator::DEFAULT_PERIOD;
			$start_date = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
			$end_date   = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$range      = $generator->get_date_range_for_period( $period, $start_date, $end_date );
			if ( is_wp_error( $range ) ) {
				wp_send_json_error( array( 'message' => $range->get_error_message() ) );
			}

			$generation      = $this->get_smart_insights_read_only_generation_state_impl( $generator, $period, $range, 'ajax_summary' );
			$summary_builder = new Opti_Behavior_Smart_Insights_Weekly_Summary( $generator->get_repository(), $this->get_smart_insights_capabilities_impl() );
			$summary         = $summary_builder->get_summary(
				$range['from'],
				$range['to'],
				array(
					// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by smart_insights_ajax_check() above.
					'context' => isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'center',
					// phpcs:enable WordPress.Security.NonceVerification.Missing
				)
			);

			wp_send_json_success(
				array(
					'summary'    => $summary,
					'date_range' => $range,
					'generation' => $generation,
				)
			);
		}

		/**
		 * Apply UI-only Smart Insights filters after payload shaping.
		 *
		 * Confidence is stored inside scores JSON, and search spans multiple
		 * decoded fields, so these filters run after the repository returns safe
		 * bounded results.
		 *
		 * @since 1.3.3
		 * @param array $items   Insight rows.
		 * @param array $filters UI filters.
		 * @return array Filtered rows.
		 */
		private function filter_smart_insights_list_items_impl( $items, $filters ) {
			if ( ! is_array( $items ) ) {
				return array();
			}

			$confidence   = isset( $filters['confidence'] ) ? sanitize_key( $filters['confidence'] ) : '';
			$search       = isset( $filters['search'] ) ? strtolower( trim( sanitize_text_field( $filters['search'] ) ) ) : '';
			$allowed_confidence = array( 'low', 'medium', 'high' );

			return array_values(
				array_filter(
					$items,
					function( $item ) use ( $confidence, $search, $allowed_confidence ) {
						if ( ! is_array( $item ) ) {
							return false;
						}

						if ( $confidence && in_array( $confidence, $allowed_confidence, true ) ) {
							$item_confidence = isset( $item['scores']['confidence_label'] ) ? strtolower( sanitize_text_field( $item['scores']['confidence_label'] ) ) : '';
							if ( $item_confidence !== $confidence ) {
								return false;
							}
						}

						if ( $search ) {
							$haystack = strtolower(
								wp_strip_all_tags(
									implode(
										' ',
										array(
											$item['signal_name'] ?? '',
											$item['category'] ?? '',
											$item['entity_type'] ?? '',
											$item['entity_id'] ?? '',
											$item['entity_label'] ?? '',
											$item['interpretation'] ?? '',
											$item['status'] ?? '',
										)
									)
								)
							);

							if ( false === strpos( $haystack, $search ) ) {
								return false;
							}
						}

						return true;
					}
				)
			);
		}

		/**
		 * Count Smart Insights for an explicit response-count scope.
		 *
		 * When confidence/search post-filters are active, the repository cannot
		 * count them directly because those fields live in decoded/shaped payloads.
		 * In that case, use the already filtered bounded result set.
		 *
		 * @since 1.3.5
		 * @param Opti_Behavior_Smart_Insights_Repository $repository      Repository instance.
		 * @param array                                   $query_args      Repository query args.
		 * @param bool                                    $use_items_count Whether to count supplied items.
		 * @param array                                   $items           Optional filtered items.
		 * @return int
		 */
		private function get_smart_insights_scoped_count_impl( $repository, $query_args, $use_items_count = false, $items = array() ) {
			if ( $use_items_count ) {
				return is_array( $items ) ? count( $items ) : 0;
			}

			if ( is_object( $repository ) && method_exists( $repository, 'count_insights' ) ) {
				$count_args                    = is_array( $query_args ) ? $query_args : array();
				$count_args['collapse_groups'] = true;
				unset( $count_args['limit'], $count_args['offset'], $count_args['orderby'], $count_args['order'] );

				return (int) $repository->count_insights( $count_args );
			}

			return is_array( $items ) ? count( $items ) : 0;
		}

		/**
		 * Build counts from the same deduped and capability-filtered rows shown in the UI.
		 *
		 * Counts are matching-scoped for the current filters, not limited to the
		 * visible paginated response slice.
		 *
		 * @since 1.3.4
		 * @param array $items Insight rows.
		 * @return array
		 */
		private function get_smart_insights_counts_impl( $items ) {
			$counts = array(
				'active'        => 0,
				'high_priority' => 0,
				'recurring'     => 0,
			);

			foreach ( is_array( $items ) ? $items : array() as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$status = isset( $item['status'] ) ? sanitize_key( $item['status'] ) : '';
				if ( in_array( $status, array( 'new', 'viewed', 'in_progress' ), true ) ) {
					$counts['active']++;
				}

				$priority = isset( $item['scores']['priority_score'] ) ? (int) $item['scores']['priority_score'] : 0;
				if ( $priority >= 60 ) {
					$counts['high_priority']++;
				}

				$recurrence = isset( $item['recurrence_count'] ) ? (int) $item['recurrence_count'] : ( isset( $item['detection']['recurrence_count'] ) ? (int) $item['detection']['recurrence_count'] : 0 );
				if ( $recurrence > 1 || ! empty( $item['detection']['same_issue_previous_period'] ) ) {
					$counts['recurring']++;
				}
			}

			return $counts;
		}

		/**
		 * Remove stale entity admin links before sending insight payloads to the browser.
		 *
		 * @since 1.3.4
		 * @param array $insight Insight row.
		 * @return array
		 */
		private function sanitize_smart_insights_entity_links_impl( $insight ) {
			if ( ! is_array( $insight ) || empty( $insight['metrics']['entity_context'] ) || ! is_array( $insight['metrics']['entity_context'] ) ) {
				return $insight;
			}

			$context   = $insight['metrics']['entity_context'];
			$admin_url = isset( $context['admin_url'] ) ? esc_url_raw( (string) $context['admin_url'] ) : '';
			if ( '' === $admin_url ) {
				return $insight;
			}

			$post_id = 0;
			$parts   = wp_parse_url( $admin_url );
			if ( ! empty( $parts['query'] ) ) {
				$query = array();
				wp_parse_str( $parts['query'], $query );
				if ( ! empty( $query['post'] ) ) {
					$post_id = absint( $query['post'] );
				}
			}

			if ( $post_id > 0 && ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) ) {
				$insight['metrics']['entity_context']['admin_url'] = '';
				$insight['metrics']['entity_context']['admin_link_disabled_reason'] = __( 'The original WordPress item no longer exists or cannot be edited by this user.', 'opti-behavior' );
			}

			return $insight;
		}

		/**
		 * Localize stored Smart Insights payloads before sending them to the browser.
		 *
		 * Insight rows persist copy at generation time. Without response-time
		 * localization, rows generated under one locale keep showing those strings
		 * after the admin switches language. Known Free signal payloads are rebuilt
		 * from their stored aggregate metrics so titles, explanations, causes, and
		 * recommendations use the current viewer locale without mutating stored rows.
		 *
		 * @since 1.4.1
		 * @param array $insight Insight row.
		 * @return array
		 */
		private function localize_smart_insights_insight_impl( $insight ) {
			if ( ! is_array( $insight ) ) {
				return $insight;
			}

			$signal_id = isset( $insight['signal_id'] ) ? sanitize_key( $insight['signal_id'] ) : '';
			$signal_names = array(
				'high_traffic_low_engagement'      => __( 'High Traffic, Low Engagement Page', 'opti-behavior' ),
				'high_exit_rate_page'              => __( 'High Exit Rate Page', 'opti-behavior' ),
				'low_scroll_depth_important_page'  => __( 'Low Scroll Depth on Important Page', 'opti-behavior' ),
				'basic_bounce_alert'               => __( 'Basic Bounce Alert', 'opti-behavior' ),
				'traffic_spike_observation'        => __( 'Traffic Spike Observation', 'opti-behavior' ),
				'basic_mobile_bounce_warning'      => __( 'Basic Mobile Bounce Warning', 'opti-behavior' ),
			);
			if ( isset( $signal_names[ $signal_id ] ) ) {
				$insight['signal_name'] = $signal_names[ $signal_id ];
			}

			if ( ! class_exists( 'Opti_Behavior_Smart_Insights_Recommendations' ) ) {
				return $insight;
			}

			$template_ids = array(
				'high_traffic_low_engagement'      => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_PAGE_LOW_ENGAGEMENT,
				'high_exit_rate_page'              => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_PAGE_HIGH_EXIT_RATE,
				'low_scroll_depth_important_page'  => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_PAGE_LOW_SCROLL_DEPTH,
				'basic_bounce_alert'               => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_PAGE_BASIC_BOUNCE_ALERT,
				'traffic_spike_observation'        => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_PAGE_TRAFFIC_SPIKE,
				'basic_mobile_bounce_warning'      => Opti_Behavior_Smart_Insights_Recommendations::TEMPLATE_DEVICE_BASIC_MOBILE_BOUNCE,
			);
			if ( empty( $template_ids[ $signal_id ] ) ) {
				return $insight;
			}

			$metrics   = isset( $insight['metrics'] ) && is_array( $insight['metrics'] ) ? $insight['metrics'] : array();
			$baselines = isset( $metrics['baseline'] ) && is_array( $metrics['baseline'] ) ? $metrics['baseline'] : array();
			foreach ( array( 'site_sessions', 'site_avg_bounce_rate', 'site_avg_scroll_depth', 'site_avg_time_on_page', 'site_avg_exit_rate', 'site_avg_conversion_rate', 'site_avg_cta_click_rate', 'tracking_data_complete' ) as $baseline_key ) {
				if ( isset( $metrics[ $baseline_key ] ) && ! isset( $baselines[ $baseline_key ] ) ) {
					$baselines[ $baseline_key ] = $metrics[ $baseline_key ];
				}
			}

			$recommendations = new Opti_Behavior_Smart_Insights_Recommendations();
			$template = $recommendations->get_template(
				$template_ids[ $signal_id ],
				array(
					'metrics'   => $metrics,
					'baselines' => $baselines,
					'detection' => isset( $insight['detection'] ) && is_array( $insight['detection'] ) ? $insight['detection'] : array(),
					'scores'    => isset( $insight['scores'] ) && is_array( $insight['scores'] ) ? $insight['scores'] : array(),
				)
			);

			foreach ( array( 'interpretation', 'why_it_matters', 'likely_causes', 'recommended_actions', 'related_reports', 'upgrade_preview' ) as $copy_key ) {
				if ( array_key_exists( $copy_key, $template ) ) {
					$insight[ $copy_key ] = $template[ $copy_key ];
				}
			}
			if ( isset( $template['interpretation'] ) ) {
				$insight['explanation'] = $template['interpretation'];
			}

			return $insight;
		}

		/**
		 * Build capability-aware filter options from shaped insights.
		 *
		 * @since 1.3.4
		 * @param array $items Shaped insight rows.
		 * @return array
		 */
		private function get_smart_insights_filter_options_impl( $items ) {
			$options = array(
				'categories'   => array(
					array(
						'value' => '',
						'label' => __( 'All categories', 'opti-behavior' ),
					),
				),
				'entity_types' => array(
					array(
						'value' => '',
						'label' => __( 'All entities', 'opti-behavior' ),
					),
				),
			);

			if ( ! is_array( $items ) ) {
				return $options;
			}

			$categories   = array();
			$entity_types = array();

			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$category = isset( $item['category'] ) ? sanitize_text_field( $item['category'] ) : '';
				if ( '' !== $category ) {
					$categories[ $category ] = $this->get_smart_insights_category_label_impl( $category );
				}

				$entity_type = isset( $item['entity_type'] ) ? sanitize_key( $item['entity_type'] ) : '';
				if ( '' !== $entity_type ) {
					$entity_types[ $entity_type ] = $this->get_smart_insights_entity_type_label_impl( $entity_type );
				}
			}

			if ( ! empty( $categories ) ) {
				ksort( $categories, SORT_NATURAL | SORT_FLAG_CASE );
				foreach ( $categories as $value => $label ) {
					$options['categories'][] = array(
						'value' => $value,
						'label' => $label,
					);
				}
			}

			if ( ! empty( $entity_types ) ) {
				asort( $entity_types, SORT_NATURAL | SORT_FLAG_CASE );
				foreach ( $entity_types as $value => $label ) {
					$options['entity_types'][] = array(
						'value' => $value,
						'label' => $label,
					);
				}
			}

			return $options;
		}

		/**
		 * Get Smart Insights category labels for filter controls.
		 *
		 * @since 1.3.4
		 * @param string $category Stored category value.
		 * @return string
		 */
		private function get_smart_insights_category_label_impl( $category ) {
			$labels = array(
				'UX/CRO'               => __( 'UX / CRO', 'opti-behavior' ),
				'Page Engagement'      => __( 'Engagement Issue', 'opti-behavior' ),
				'Exit and Abandonment' => __( 'Exit / Abandonment', 'opti-behavior' ),
				'Device Friction'      => __( 'Mobile Issue', 'opti-behavior' ),
				'Trend and Anomaly'    => __( 'Traffic Quality', 'opti-behavior' ),
				'Funnel Drop-off'      => __( 'Funnel Drop-off', 'opti-behavior' ),
				'Form Friction'        => __( 'Form Friction', 'opti-behavior' ),
				'Technical Issue'      => __( 'Technical Issue', 'opti-behavior' ),
				'Campaign Issue'       => __( 'Campaign Issue', 'opti-behavior' ),
				'Revenue Opportunity'  => __( 'Revenue Opportunity', 'opti-behavior' ),
			);

			return isset( $labels[ $category ] ) ? $labels[ $category ] : $category;
		}

		/**
		 * Get Smart Insights entity labels for filter controls.
		 *
		 * @since 1.3.4
		 * @param string $entity_type Stored entity type value.
		 * @return string
		 */
		private function get_smart_insights_entity_type_label_impl( $entity_type ) {
			$labels = array(
				'page'   => __( 'Pages', 'opti-behavior' ),
				'source' => __( 'Sources', 'opti-behavior' ),
				'device' => __( 'Devices', 'opti-behavior' ),
				'funnel' => __( 'Funnels', 'opti-behavior' ),
				'form'   => __( 'Forms', 'opti-behavior' ),
				'cta'    => __( 'CTAs', 'opti-behavior' ),
				'site'   => __( 'Site', 'opti-behavior' ),
			);

			return isset( $labels[ $entity_type ] ) ? $labels[ $entity_type ] : ucfirst( str_replace( '_', ' ', $entity_type ) );
		}

		/**
		 * Build a read-only generation state for passive Smart Insights AJAX reads.
		 *
		 * List, summary, dashboard, and notification polling endpoints must never
		 * mutate global insight lifecycle state. This payload preserves the old
		 * response contract for the UI while making the scope explicit and stable.
		 *
		 * @since 1.3.5
		 * @param Opti_Behavior_Smart_Insights_Generator $generator Generator instance.
		 * @param string                                 $period    Period slug.
		 * @param array                                  $range     Normalized date range.
		 * @param string                                 $source    Read source identifier.
		 * @return array
		 */
		private function get_smart_insights_read_only_generation_state_impl( $generator, $period, $range, $source = 'ajax_list' ) {
			$last_generated = 0;

			if ( is_object( $generator ) && method_exists( $generator, 'get_generated_transient_key' ) && is_array( $range ) && ! empty( $range['from'] ) && ! empty( $range['to'] ) ) {
				$last_run = get_transient( $generator->get_generated_transient_key( $range['from'], $range['to'] ) );
				if ( $last_run ) {
					$last_generated = (int) $last_run;
				}
			}

			return array(
				'skipped'        => true,
				'reason'         => 'read_only_passive',
				'source'         => sanitize_key( $source ),
				'period'         => sanitize_key( $period ),
				'date_range'     => $range,
				'last_generated' => $last_generated,
				'scope_note'     => __( 'Passive Smart Insights reads are read-only. Counts come from stored, deduplicated visible insight groups for the selected range; generation runs only from explicit refresh or scheduled cron.', 'opti-behavior' ),
			);
		}

		/**
		 * Maybe regenerate Smart Insights for an opted-in admin list request.
		 *
		 * The center opts in only on initial loads and range changes. The generator
		 * still performs a range-aware freshness check and an attempt throttle so a
		 * browser refresh cannot run expensive aggregate queries repeatedly.
		 *
		 * @since 1.3.7
		 * @param Opti_Behavior_Smart_Insights_Generator $generator Generator instance.
		 * @param string                                 $period    Period slug.
		 * @param array                                  $range     Normalized date range.
		 * @param string                                 $source    Generation source identifier.
		 * @return array|WP_Error
		 */
		private function maybe_generate_smart_insights_for_request_impl( $generator, $period, $range, $source = 'ajax_stale_refresh' ) {
			if ( ! is_object( $generator ) || ! method_exists( $generator, 'maybe_generate_if_stale' ) ) {
				return $this->get_smart_insights_read_only_generation_state_impl( $generator, $period, $range, $source );
			}

			$stale_seconds = $this->get_smart_insights_auto_refresh_stale_seconds_impl( $range );

			return $generator->maybe_generate_if_stale(
				$period,
				array(
					'start_date'               => isset( $range['from'] ) ? $range['from'] : '',
					'end_date'                 => isset( $range['to'] ) ? $range['to'] : '',
					'source'                   => sanitize_key( $source ),
					'stale_seconds'            => $stale_seconds,
					'attempt_throttle_seconds' => $stale_seconds,
					'candidate_limit'          => (int) apply_filters( 'opti_behavior_smart_insights_auto_refresh_candidate_limit', 25, $period, $range ),
					'auto_resolve'             => false,
				)
			);
		}

		/**
		 * Get a conservative auto-refresh freshness window for a Smart Insights range.
		 *
		 * Ranges that include today can refresh every 15 minutes. Historical ranges
		 * change less often, so they use a one-hour window to avoid unnecessary DB
		 * work while admins browse or reload the center.
		 *
		 * @since 1.3.7
		 * @param array $range Normalized date range.
		 * @return int
		 */
		private function get_smart_insights_auto_refresh_stale_seconds_impl( $range ) {
			$today         = wp_date( 'Y-m-d', current_time( 'timestamp' ) );
			$range_to      = is_array( $range ) && ! empty( $range['to'] ) ? sanitize_text_field( $range['to'] ) : $today;
			$stale_seconds = ( $range_to >= $today ) ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS;

			return max(
				5 * MINUTE_IN_SECONDS,
				(int) apply_filters( 'opti_behavior_smart_insights_auto_refresh_stale_seconds', $stale_seconds, $range )
			);
		}

		/**
		 * Build front-end state hints for empty and low-data UI states.
		 *
		 * @since 1.3.3
		 * @param array          $items      Shaped response items.
		 * @param array|WP_Error $generation Generation result.
		 * @return array Response state.
		 */
		private function get_smart_insights_response_state_impl( $items, $generation ) {
			$state = array(
				'has_items'     => ! empty( $items ),
				'is_low_data'   => false,
				'minimum_pages' => 0,
				'minimum_page_sessions' => 0,
			);

			if ( is_wp_error( $generation ) || ! is_array( $generation ) ) {
				return $state;
			}

			$state['minimum_page_sessions'] = isset( $generation['thresholds']['min_page_sessions'] ) ? (int) $generation['thresholds']['min_page_sessions'] : 0;
			$state['minimum_pages']         = isset( $generation['evaluated_pages'] ) ? (int) $generation['evaluated_pages'] : 0;
			$state['is_low_data']           = empty( $items ) && empty( $generation['skipped'] ) && 0 === $state['minimum_pages'];

			return $state;
		}

		/**
		 * Verify Smart Insights AJAX nonce and capability.
		 *
		 * @since 1.3.3
		 */
		private function smart_insights_ajax_check() {
			check_ajax_referer( 'opti_behavior_dashboard_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Unauthorized', 'opti-behavior' ) ) );
			}
		}

		/**
		 * Get Smart Insights generator for AJAX handlers.
		 *
		 * @since 1.3.3
		 * @return Opti_Behavior_Smart_Insights_Generator|null
		 */
		private function get_smart_insights_generator_impl() {
			if ( isset( $this->heatmap ) && is_object( $this->heatmap ) && method_exists( $this->heatmap, 'get_smart_insights_generator' ) ) {
				return $this->heatmap->get_smart_insights_generator();
			}

			if ( class_exists( 'Opti_Behavior_Smart_Insights_Generator' ) ) {
				return new Opti_Behavior_Smart_Insights_Generator();
			}

			return null;
		}

		/**
		 * Get Smart Insights payload capability resolver.
		 *
		 * @since 1.3.3
		 * @return Opti_Behavior_Smart_Insights_Capabilities
		 */
		private function get_smart_insights_capabilities_impl() {
			if ( class_exists( 'Opti_Behavior_Smart_Insights_Capabilities' ) ) {
				return new Opti_Behavior_Smart_Insights_Capabilities();
			}

			return new class() {
				public function filter_insights_for_viewer( $insights, $context = 'list' ) {
					return is_array( $insights ) ? $insights : array();
				}

				public function filter_insight_for_viewer( $insight, $context = 'detail' ) {
					return is_array( $insight ) ? $insight : array();
				}
			};
		}

		/**
		 * Notify the API that a trial was started (non-blocking, informational).
		 *
		 * @since 1.1.3
		 */
		private function notify_api_trial_started() {
			$current_user = wp_get_current_user();

			wp_remote_post(
				'https://api.optiuser.com/trial-started',
				array(
					'body'     => wp_json_encode( array(
						'site_url' => site_url(),
						'domain'   => wp_parse_url( home_url(), PHP_URL_HOST ),
						'email'    => get_option( 'admin_email' ),
						'username' => $current_user->user_login,
						'plugin'   => 'opti-behavior',
						'version'  => OPTI_BEHAVIOR_HEATMAP_VERSION,
					) ),
					'headers'  => array( 'Content-Type' => 'application/json' ),
					'timeout'  => 5,
					'blocking' => false,
				)
			);
		}

    }
}

