<?php
/**
 * Data Helpers Trait
 *
 * Groups data helper methods extracted from the dashboard class.
 *
 * @package opti-behavior
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
if ( ! trait_exists( 'opti_behavior_Data_Helpers_Trait' ) ) {
	/**
	 * Data Helpers Trait
	 *
	 * Provides data retrieval and processing methods for analytics dashboard.
	 *
	 * @since 1.0.0
	 */
	trait Opti_Behavior_Data_Helpers_Trait {

		/**
		 * Get dashboard data for specified period.
		 *
		 * @since 1.0.0
		 * @global wpdb $wpdb WordPress database abstraction object.
		 * @param string      $period         Period identifier.
		 * @param string|null $start_override Optional start date override.
		 * @param string|null $end_override   Optional end date override.
		 * @return array Dashboard data including stats, charts, and realtime data.
		 */
		private function get_dashboard_data_impl( $period, $start_override = null, $end_override = null ) {
			global $wpdb;

			if ( 'custom' === $period && $start_override && $end_override ) {
				$start_date = sanitize_text_field( $start_override ) . ' 00:00:00';
				$end_date   = sanitize_text_field( $end_override ) . ' 23:59:59';
				$date_range = array(
					'start'      => $start_date,
					'end'        => $end_date,
					'start_date' => new DateTime( $start_date, wp_timezone() ),
					'end_date'   => new DateTime( $end_date, wp_timezone() ),
				);
			} else {
				$date_range = $this->get_date_range( $period );
				$start_date = $date_range['start'];
				$end_date   = $date_range['end'];
			}

			$stats = array(
				'sessions'         => $this->get_sessions_count( $start_date, $end_date ),
				'visitors'         => $this->get_visitors_count( $start_date, $end_date ),
				'pageviews'        => $this->get_pageviews_count( $start_date, $end_date ),
				'avg_session_time' => $this->get_avg_session_time( $start_date, $end_date ),
				'avg_scroll_depth' => $this->get_avg_scroll_depth( $start_date, $end_date ),
				'bounce_rate'      => $this->get_bounce_rate( $start_date, $end_date ),
			);

			$charts = array(
				'sessions_chart'     => $this->get_sessions_chart_data( $start_date, $end_date ),
				'top_pages'          => $this->get_top_pages_data( $start_date, $end_date ),
				'countries'          => $this->get_countries_data( $start_date, $end_date ),
				'browsers'           => $this->get_browsers_data( $start_date, $end_date ),
				'device_types'       => $this->get_device_types_data( $start_date, $end_date ),
				'operating_systems'  => $this->get_operating_systems_data( $start_date, $end_date ),
				'screen_resolutions' => $this->get_screen_resolution_data( $start_date, $end_date ),
				'referrers'          => $this->get_referrers_data( $start_date, $end_date ),
			);

			$realtime = array(
				'active_visitors' => $this->get_active_visitors(),
				'recent_sessions' => $this->get_recent_sessions( 10 ),
			);

			$duration   = max( 1, strtotime( $end_date ) - strtotime( $start_date ) + 1 );
			$prev_end   = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - 1 );
			$prev_start = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - $duration );
			$prev_stats = array(
				'sessions'         => $this->get_sessions_count( $prev_start, $prev_end ),
				'visitors'         => $this->get_visitors_count( $prev_start, $prev_end ),
				'pageviews'        => $this->get_pageviews_count( $prev_start, $prev_end ),
				'avg_session_time' => $this->get_avg_session_time( $prev_start, $prev_end ),
				'avg_scroll_depth' => $this->get_avg_scroll_depth( $prev_start, $prev_end ),
				'bounce_rate'      => $this->get_bounce_rate( $prev_start, $prev_end ),
			);

			$pct = function ( $cur, $prev ) {
				if ( $prev <= 0 ) {
					return $cur > 0 ? 100 : 0;
				}
				return ( ( $cur - $prev ) / $prev ) * 100;
			};

			$changes = array(
				'visitors'         => $pct( $stats['visitors'], $prev_stats['visitors'] ),
				'sessions'         => $pct( $stats['sessions'], $prev_stats['sessions'] ),
				'pageviews'        => $pct( $stats['pageviews'], $prev_stats['pageviews'] ),
				'avg_session_time' => $pct( $stats['avg_session_time'], $prev_stats['avg_session_time'] ),
				'avg_scroll_depth' => $pct( $stats['avg_scroll_depth'], $prev_stats['avg_scroll_depth'] ),
				'bounce_rate'      => $pct( $stats['bounce_rate'], $prev_stats['bounce_rate'] ),
			);

			foreach ( $changes as $k => $v ) {
				$changes[ $k ] = round( (float) $v );
			}

			$user_intent = method_exists( $this, 'get_user_intent_data' ) ? $this->get_user_intent_data( $start_date, $end_date ) : array();

			// Get traffic classification data
			$traffic_classification = method_exists( $this, 'get_traffic_classification_data_impl' ) ? $this->get_traffic_classification_data_impl( $start_date, $end_date ) : array();

			// Get bot traffic data
			$bot_traffic = method_exists( $this, 'get_bot_traffic_data_impl' ) ? $this->get_bot_traffic_data_impl( $start_date, $end_date ) : array();

			return array(
				'stats'                  => $stats,
				'charts'                 => $charts,
				'realtime'               => $realtime,
				'user_intent'            => $user_intent,
				'traffic_classification' => $traffic_classification,
				'bot_traffic'            => $bot_traffic,
				'period'                 => $period,
				'date_range'             => $date_range,
				'changes'                => $changes,
			);
		}

		/**
		 * Get only stats and date range for fast initial page load.
		 * Widget data will be loaded asynchronously via AJAX.
		 *
		 * @since 3.0.7
		 * @param string      $period        Period identifier.
		 * @param string|null $start_override Custom start date.
		 * @param string|null $end_override   Custom end date.
		 * @return array Minimal dashboard data with stats only.
		 */
		private function get_dashboard_stats_only_impl( $period, $start_override = null, $end_override = null ) {
			global $wpdb;

			if ( 'custom' === $period && $start_override && $end_override ) {
				$start_date = sanitize_text_field( $start_override ) . ' 00:00:00';
				$end_date   = sanitize_text_field( $end_override ) . ' 23:59:59';
				$date_range = array(
					'start'      => $start_date,
					'end'        => $end_date,
					'start_date' => new DateTime( $start_date, wp_timezone() ),
					'end_date'   => new DateTime( $end_date, wp_timezone() ),
				);
			} else {
				$date_range = $this->get_date_range( $period );
				$start_date = $date_range['start'];
				$end_date   = $date_range['end'];
			}

			$stats = array(
				'sessions'         => $this->get_sessions_count( $start_date, $end_date ),
				'visitors'         => $this->get_visitors_count( $start_date, $end_date ),
				'pageviews'        => $this->get_pageviews_count( $start_date, $end_date ),
				'avg_session_time' => $this->get_avg_session_time( $start_date, $end_date ),
				'avg_scroll_depth' => $this->get_avg_scroll_depth( $start_date, $end_date ),
				'bounce_rate'      => $this->get_bounce_rate( $start_date, $end_date ),
			);

			$duration   = max( 1, strtotime( $end_date ) - strtotime( $start_date ) + 1 );
			$prev_end   = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - 1 );
			$prev_start = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - $duration );
			$prev_stats = array(
				'sessions'         => $this->get_sessions_count( $prev_start, $prev_end ),
				'visitors'         => $this->get_visitors_count( $prev_start, $prev_end ),
				'pageviews'        => $this->get_pageviews_count( $prev_start, $prev_end ),
				'avg_session_time' => $this->get_avg_session_time( $prev_start, $prev_end ),
				'avg_scroll_depth' => $this->get_avg_scroll_depth( $prev_start, $prev_end ),
				'bounce_rate'      => $this->get_bounce_rate( $prev_start, $prev_end ),
			);

			$pct = function ( $cur, $prev ) {
				if ( $prev <= 0 ) {
					return $cur > 0 ? 100 : 0;
				}
				return ( ( $cur - $prev ) / $prev ) * 100;
			};

			$changes = array(
				'visitors'         => $pct( $stats['visitors'], $prev_stats['visitors'] ),
				'sessions'         => $pct( $stats['sessions'], $prev_stats['sessions'] ),
				'pageviews'        => $pct( $stats['pageviews'], $prev_stats['pageviews'] ),
				'avg_session_time' => $pct( $stats['avg_session_time'], $prev_stats['avg_session_time'] ),
				'avg_scroll_depth' => $pct( $stats['avg_scroll_depth'], $prev_stats['avg_scroll_depth'] ),
				'bounce_rate'      => $pct( $stats['bounce_rate'], $prev_stats['bounce_rate'] ),
			);

			foreach ( $changes as $k => $v ) {
				$changes[ $k ] = round( (float) $v );
			}

			return array(
				'stats'      => $stats,
				'period'     => $period,
				'date_range' => $date_range,
				'changes'    => $changes,
				// Empty arrays/structures for widgets - will be loaded async
				'charts'                 => array(
					'sessions_chart'     => array(),
					'top_pages'          => array(),
					'countries'          => array(),
					'browsers'           => array(),
					'device_types'       => array(),
					'operating_systems'  => array(),
					'screen_resolutions' => array(),
					'referrers'          => array(),
				),
				'realtime'               => array(
					'active_visitors' => array(),
					'recent_sessions' => array(),
				),
				'user_intent'            => array(),
				'traffic_classification' => array(),
				'bot_traffic'            => array(),
			);
		}

		/**
		 * Get session data with pagination and filters.
		 *
		 * @since 1.0.0
		 * @global wpdb $wpdb WordPress database abstraction object.
		 * @param int   $page     Page number.
		 * @param int   $per_page Items per page.
		 * @param array $filters  Filter criteria.
		 * @return array Session data with pagination info.
		 */
		private function get_session_data_impl( $page, $per_page, $filters ) {
			global $wpdb;

			$offset = ( $page - 1 ) * $per_page;

			// Ensure offset and per_page are positive integers
			$offset = absint( $offset );
			$per_page = absint( $per_page );

			$prepare_args  = array();
			$has_date_from = ! empty( $filters['date_from'] );
			$has_date_to   = ! empty( $filters['date_to'] );
			$has_device    = ! empty( $filters['device_type'] );
			$has_country   = ! empty( $filters['country'] );

			$where_conditions = array();
			if ( $has_date_from ) {
				$where_conditions[] = 's.start_time >= %s';
				$prepare_args[]     = $filters['date_from'];
			}
			if ( $has_date_to ) {
				$where_conditions[] = 's.start_time <= %s';
				$prepare_args[]     = $filters['date_to'];
			}
			if ( $has_device ) {
				$where_conditions[] = 'v.device_type = %s';
				$prepare_args[]     = $filters['device_type'];
			}
			if ( $has_country ) {
				$where_conditions[] = 'v.country = %s';
				$prepare_args[]     = $filters['country'];
			}

			$where_clause = ! empty( $where_conditions ) ? implode( ' AND ', $where_conditions ) : '1=1';
			// WHERE clause is safe: built from validated placeholders only (%s), actual values are in $prepare_args

			$prepare_args[] = $per_page;
			$prepare_args[] = $offset;

			$sessions_table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );
			$visitors_table = esc_sql( $wpdb->prefix . 'optibehavior_visitors' );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are esc_sql escaped, WHERE clause contains only %s placeholders (values in prepare_args)
			$sql = "SELECT
				s.id,
				s.start_time,
				s.end_time,
				s.duration,
				s.page_views,
				s.events_count,
				s.is_bounce,
				s.entry_page,
				s.exit_page,
				v.device_type,
				v.browser,
				v.os,
				v.country,
				v.country_name,
				v.city
			FROM {$sessions_table} s
			LEFT JOIN {$visitors_table} v ON s.visitor_id = v.id
			WHERE {$where_clause}
			ORDER BY s.start_time DESC
			LIMIT %d OFFSET %d";

			// Prepare and execute the query with dynamic number of parameters
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE clause built from validated placeholders, table names are esc_sql escaped, all user inputs properly parameterized
			$sessions = $wpdb->get_results( $wpdb->prepare( $sql, ...$prepare_args ) );

			$count_prepare_args = array_slice( $prepare_args, 0, -2 );

			if ( empty( $count_prepare_args ) ) {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$total = $wpdb->get_var(
					"SELECT COUNT(*)
					FROM {$sessions_table} s
					LEFT JOIN {$visitors_table} v ON s.visitor_id = v.id
					WHERE 1=1"
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$count_sql = "SELECT COUNT(*)
				FROM {$sessions_table} s
				LEFT JOIN {$visitors_table} v ON s.visitor_id = v.id
				WHERE {$where_clause}";
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

				// Prepare and execute the count query with dynamic number of parameters
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE clause built from validated placeholders, table names are esc_sql escaped, all user inputs properly parameterized
				$total = $wpdb->get_var( $wpdb->prepare( $count_sql, ...$count_prepare_args ) );
			}

			return array(
				'sessions'    => $sessions,
				'total'       => intval( $total ),
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total / $per_page ),
			);
		}

		/**
		 * Get analytics data by type and period.
		 *
		 * @since 1.0.0
		 * @param string $type   Analytics type.
		 * @param string $period Period identifier.
		 * @return array Analytics data.
		 */
		private function get_analytics_data_impl( $type, $period ) {
			$date_range = $this->get_date_range( $period );

			switch ( $type ) {
				case 'funnel':
					return $this->get_funnel_data( $date_range );
				case 'user_journey':
					return $this->get_user_journey_data( $date_range );
				case 'conversion':
					return $this->get_conversion_data( $date_range );
				case 'retention':
					return $this->get_retention_data( $date_range );
				default:
					return $this->get_overview_analytics( $date_range );
			}
		}

		/**
		 * Get date range for specified period.
		 *
		 * @since 1.0.0
		 * @param string $period Period identifier.
		 * @return array Date range with start/end dates.
		 */
		private function get_date_range_impl( $period ) {
			$now = current_time( 'mysql' );

			switch ( $period ) {
				case 'today':
					$start = gmdate( 'Y-m-d 00:00:00', strtotime( $now ) );
					$end   = $now;
					break;

				case 'yesterday':
					$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-1 day', strtotime( $now ) ) );
					$end   = gmdate( 'Y-m-d 23:59:59', strtotime( '-1 day', strtotime( $now ) ) );
					break;

				case 'last7days':
					$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-7 days', strtotime( $now ) ) );
					$end   = $now;
					break;

				case 'last30days':
					$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-30 days', strtotime( $now ) ) );
					$end   = $now;
					break;

				case 'thismonth':
					$start = gmdate( 'Y-m-01 00:00:00', strtotime( $now ) );
					$end   = $now;
					break;

				case 'lastmonth':
					$start = gmdate( 'Y-m-01 00:00:00', strtotime( 'first day of last month', strtotime( $now ) ) );
					$end   = gmdate( 'Y-m-t 23:59:59', strtotime( 'last day of last month', strtotime( $now ) ) );
					break;

				default:
					$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-7 days', strtotime( $now ) ) );
					$end   = $now;
			}

			$timezone = wp_timezone();
			$start_dt = new DateTime( $start, $timezone );
			$end_dt   = new DateTime( $end, $timezone );

			return array(
				'start'      => $start,
				'end'        => $end,
				'start_date' => $start_dt,
				'end_date'   => $end_dt,
			);
		}

		/**
		 * Batch get session counts by page IDs.
		 *
		 * @since 1.0.0
		 * @global wpdb $wpdb WordPress database abstraction object.
		 * @param array       $page_ids   Array of page IDs.
		 * @param string|null $start_date Optional start date.
		 * @param string|null $end_date   Optional end date.
		 * @return array Map of page ID to session count.
		 */
		private function batch_sessions_counts_by_page_impl( $page_ids, $start_date = null, $end_date = null ) {
			global $wpdb;

			if ( empty( $page_ids ) ) {
				return array();
			}

			$pv_table     = esc_sql( $wpdb->prefix . 'optibehavior_pageviews' );
			$placeholders = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );
			$prepare_args = $page_ids;

			if ( $start_date && $end_date ) {
				$prepare_args[] = $start_date;
				$prepare_args[] = $end_date;

				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is escaped, placeholders built from array_fill
				$sql = "SELECT pv.page_id, COUNT(DISTINCT pv.session_id) c
				FROM {$pv_table} pv
				WHERE pv.page_id IN ($placeholders)
				AND pv.view_time BETWEEN %s AND %s
				GROUP BY pv.page_id";

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built from array_fill, all values use wpdb::prepare()
				$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$prepare_args ) );
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is escaped, placeholders built from array_fill
				$sql = "SELECT pv.page_id, COUNT(DISTINCT pv.session_id) c
				FROM {$pv_table} pv
				WHERE pv.page_id IN ($placeholders)
				GROUP BY pv.page_id";

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built from array_fill, all values use wpdb::prepare()
				$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$prepare_args ) );
			}

			$map = array();
			foreach ( $rows as $r ) {
				$map[ (int) $r->page_id ] = (int) $r->c;
			}
			return $map;
		}

		/**
		 * Get traffic classification data
		 *
		 * @param string $start_date Start date (Y-m-d H:i:s).
		 * @param string $end_date End date (Y-m-d H:i:s).
		 * @return array Traffic classification data.
		 */
		private function get_traffic_classification_data_impl( $start_date, $end_date ) {
			global $wpdb;

			// Check cache first (5-minute TTL)
			$cache_key = 'opti_behavior_traffic_class_' . md5( $start_date . $end_date );
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}

			// Get traffic type counts (exclude bot traffic)
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table query for analytics data
			$traffic_counts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT
						traffic_type,
						COUNT(*) as count
					FROM {$wpdb->prefix}optibehavior_sessions
					WHERE start_time BETWEEN %s AND %s
						AND traffic_type != 'bot'
					GROUP BY traffic_type",
					$start_date,
					$end_date
				),
				ARRAY_A
			);

			// Get spam reason breakdown
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table query for analytics data
			$spam_reasons = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT
						spam_reason,
						COUNT(*) as count
					FROM {$wpdb->prefix}optibehavior_sessions
					WHERE start_time BETWEEN %s AND %s
						AND traffic_type = 'spam'
						AND spam_reason IS NOT NULL
					GROUP BY spam_reason",
					$start_date,
					$end_date
				),
				ARRAY_A
			);

			// Calculate totals and percentages (excluding bot traffic)
			$total = 0;
			$data = array(
				'human'     => array( 'count' => 0, 'percentage' => 0 ),
				'automated' => array( 'count' => 0, 'percentage' => 0 ),
				'spam'      => array( 'count' => 0, 'percentage' => 0, 'reasons' => array() ),
			);

			foreach ( $traffic_counts as $row ) {
				$type = $row['traffic_type'];
				$count = intval( $row['count'] );
				$total += $count;

				if ( isset( $data[ $type ] ) ) {
					$data[ $type ]['count'] = $count;
				}
			}

			// Calculate percentages
			if ( $total > 0 ) {
				foreach ( $data as $type => $info ) {
					$data[ $type ]['percentage'] = round( ( $info['count'] / $total ) * 100, 1 );
				}
			}

			// Add spam reason breakdown
			foreach ( $spam_reasons as $row ) {
				$data['spam']['reasons'][ $row['spam_reason'] ] = intval( $row['count'] );
			}

			$data['total'] = $total;

			// Get previous period data for comparison
			$duration = strtotime( $end_date ) - strtotime( $start_date );
			$prev_end = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - 1 );
			$prev_start = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - $duration );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table query for analytics data
			$prev_total = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time BETWEEN %s AND %s",
					$prev_start,
					$prev_end
				)
			);

			$prev_total = intval( $prev_total );
			if ( $prev_total > 0 ) {
				$data['change_percentage'] = round( ( ( $total - $prev_total ) / $prev_total ) * 100 );
			} else {
				$data['change_percentage'] = $total > 0 ? 100 : 0;
			}

			// Cache for 5 minutes
			set_transient( $cache_key, $data, 300 );

			return $data;
		}

		/**
		 * Get bot traffic data
		 *
		 * @param string $start_date Start date (Y-m-d H:i:s).
		 * @param string $end_date End date (Y-m-d H:i:s).
		 * @return array Bot traffic data.
		 */
		private function get_bot_traffic_data_impl( $start_date, $end_date ) {
			global $wpdb;

			// Check cache first (5-minute TTL)
			$cache_key = 'opti_behavior_bot_traffic_' . md5( $start_date . $end_date );
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return $cached;
			}

			// Get bot visit counts by bot type
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table query for analytics data
			$bot_counts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT
						bot_type,
						COUNT(*) as count
					FROM {$wpdb->prefix}optibehavior_bot_visits
					WHERE visit_time BETWEEN %s AND %s
					GROUP BY bot_type
					ORDER BY count DESC",
					$start_date,
					$end_date
				),
				ARRAY_A
			);

			// Calculate total and percentages
			$total = 0;
			$data = array();

			foreach ( $bot_counts as $row ) {
				$bot_type = $row['bot_type'];
				$count = intval( $row['count'] );
				$total += $count;

				$data[ $bot_type ] = array(
					'count' => $count,
					'percentage' => 0,
				);
			}

			// Calculate percentages
			if ( $total > 0 ) {
				foreach ( $data as $bot_type => $info ) {
					$data[ $bot_type ]['percentage'] = round( ( $info['count'] / $total ) * 100, 1 );
				}
			}

			// Get previous period data for comparison
			$duration = strtotime( $end_date ) - strtotime( $start_date );
			$prev_end = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - 1 );
			$prev_start = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) - $duration );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table query for analytics data
			$prev_total = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_bot_visits WHERE visit_time BETWEEN %s AND %s",
					$prev_start,
					$prev_end
				)
			);

			$prev_total = intval( $prev_total );
			if ( $prev_total > 0 ) {
				$change_percentage = round( ( ( $total - $prev_total ) / $prev_total ) * 100 );
			} else {
				$change_percentage = $total > 0 ? 100 : 0;
			}

			$result = array(
				'total' => $total,
				'bots' => $data,
				'change_percentage' => $change_percentage,
			);

			// Cache for 5 minutes
			set_transient( $cache_key, $result, 300 );

			return $result;
		}
	}
}

