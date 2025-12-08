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
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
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
            $orderby = isset($_POST['orderby']) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'last_updated';
            $order   = isset($_POST['order']) ? strtolower( sanitize_text_field( wp_unslash( $_POST['order'] ) ) ) : 'desc';
            $page    = isset($_POST['paged']) ? max(1, intval( wp_unslash( $_POST['paged'] ) )) : 1;
            $per_page = isset($_POST['per_page']) ? max(1, intval( wp_unslash( $_POST['per_page'] ) )) : 5;
            $period  = isset($_POST['period']) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : 'last30days';
            $start   = isset($_POST['start_date']) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
            $end     = isset($_POST['end_date']) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';

            // Debug logging
            $debug_manager = $this->heatmap->get_debug_manager();
            $debug_manager->log( 'ajax_heatmaps_table params - orderby=' . $orderby . ' order=' . $order . ' page=' . $page . ' per_page=' . $per_page . ' period=' . $period, 'debug', 'ajax' );

            // Debug: bypass transient cache to ensure fresh HTML every request
            ob_start();
            $this->render_heatmap_table_inner( compact('orderby','order','page','per_page','period','start','end') );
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
            $per_page = isset( $_POST['per_page'] ) ? intval( wp_unslash( $_POST['per_page'] ) ) : 20;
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

            if ($period === 'custom' && $start_q && $end_q) {
                $start_date = $start_q . ' 00:00:00';
                $end_date   = $end_q   . ' 23:59:59';
            } else {
                $range = $this->get_date_range($period);
                $start_date = $range['start'];
                $end_date   = $range['end'];
            }

            // Transient cache for Top Users per date-range
            $cache_key = 'optibehavior_top_users_' . md5($start_date . '|' . $end_date);
            $cache_ttl = apply_filters('opti_behavior_top_users_cache_ttl', 15 * MINUTE_IN_SECONDS);
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                wp_send_json_success(array('items' => $cached));
            }


            global $wpdb;
            // Escape table names for WordPress Plugin Check compliance
            $sessions_table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );
            $visitors_table = esc_sql( $wpdb->prefix . 'optibehavior_visitors' );
            $users_table = esc_sql( $wpdb->users );

            // Aggregate engagement metrics per visitor
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT
                    s.visitor_id,
                    s.user_id,
                    COUNT(*) AS sessions,
                    COUNT(DISTINCT DATE(s.start_time)) AS active_days,
                    COALESCE(ROUND(AVG(NULLIF(s.page_views,0)), 2), 0) AS pages_per_session,
                    SUM(CASE WHEN s.duration>0 THEN s.duration ELSE TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, s.start_time)) END) AS total_time,
                    AVG(CASE WHEN s.duration>0 THEN s.duration ELSE TIMESTAMPDIFF(SECOND, s.start_time, COALESCE(s.end_time, s.start_time)) END) AS avg_session_time,
                    MAX(COALESCE(s.end_time, s.start_time)) AS last_seen,
                    UPPER(COALESCE(NULLIF(TRIM(v.country),''), '')) AS country_code,
                    v.country_name,
                    u.user_login,
                    u.display_name
                 FROM {$sessions_table} s
                 LEFT JOIN {$visitors_table} v ON v.id = s.visitor_id
                 LEFT JOIN {$users_table} u ON u.ID = s.user_id
                 WHERE s.start_time BETWEEN %s AND %s
                 GROUP BY s.visitor_id, s.user_id, v.country, v.country_name, u.user_login, u.display_name
                 ORDER BY total_time DESC
                 LIMIT 50",
                 $start_date, $end_date
            ) );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $recordings = $wpdb->get_results($wpdb->prepare(
                "SELECT id, session_id, file_path, storage_type, start_time, duration
                FROM {$safe_table}
                WHERE start_time < %s",
                gmdate('Y-m-d H:i:s', $timestamp)
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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

            // Get all recordings (use start_time instead of created_at)
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $recordings = $wpdb->get_results(
                "SELECT id, session_id, file_path, storage_type, recording_data, start_time, duration
                FROM {$safe_table}"
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $db_file_paths = $wpdb->get_col(
                "SELECT file_path FROM {$safe_table} WHERE file_path IS NOT NULL AND file_path != ''"
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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

            // Get date range
            $date_range = $this->get_date_range_impl( $period, $start_date, $end_date );
            $start_date = $date_range['start'];
            $end_date = $date_range['end'];

            global $wpdb;
            // Escape table name for Plugin Check compliance
            $sessions_table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );

            // Get visitor counts grouped by day of week, hour, and date to calculate averages
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $results = $wpdb->get_results( $wpdb->prepare(
                "SELECT
                    DAYOFWEEK(start_time) as day_of_week,
                    HOUR(start_time) as hour,
                    DATE(start_time) as visit_date,
                    COUNT(DISTINCT visitor_id) as visit_count
                 FROM {$sessions_table}
                 WHERE start_time BETWEEN %s AND %s
                 GROUP BY DAYOFWEEK(start_time), HOUR(start_time), DATE(start_time)
                 ORDER BY day_of_week, hour, visit_date",
                 $start_date, $end_date
            ) );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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

    }
}

