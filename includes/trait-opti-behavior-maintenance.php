<?php
/**
 * Maintenance Trait
 *
 * Provides database maintenance and optimization methods.
 *
 * @package Opti_Behavior
 * @copyright 2025 OptiUser
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Maintenance Trait
 *
 * Provides methods for database maintenance, cleanup, and optimization.
 *
 * @since 1.0.0
 */
trait Opti_Behavior_Maintenance_Trait {

	/**
	 * Delete all analytics data across plugin tables.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	private function delete_all_analytics_data_impl() {
		global $wpdb;
		$prefix = $wpdb->prefix;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tables = $wpdb->get_col( "SHOW TABLES LIKE '{$prefix}optibehavior_%'" );
		if ( ! is_array( $tables ) ) {
			$tables = array();
		}

		foreach ( array( 'optibehavior_norm', 'optibehavior_unread' ) as $legacy ) {
			$full = $prefix . $legacy;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) );
			if ( $exists ) {
				$tables[] = $full;
			}
		}

		$tables = array_values(
			array_unique(
				array_filter(
					$tables,
					function ( $t ) use ( $prefix ) {
						return is_string( $t ) && strpos( $t, $prefix . 'optibehavior_' ) === 0;
					}
				)
			)
		);

		foreach ( $tables as $table ) {
			$safe_table = esc_sql( $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "TRUNCATE TABLE `{$safe_table}`" );
		}

		$like_key     = $wpdb->esc_like( '_transient_optibehavior_top_users_' ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_optibehavior_top_users_' ) . '%';
		$options_table = esc_sql( $wpdb->prefix . 'options' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$options_table} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like_key,
				$like_timeout
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Delete file storage data as well
		$core = isset( $this->heatmap ) ? $this->heatmap : Opti_Behavior_Heatmap_Core::get_instance();
		$file_storage = $core->get_file_storage();
		if ( $file_storage ) {
			$debug_manager = $core->get_debug_manager();
			$debug_manager->log( 'Deleting file storage data', 'info', 'maintenance' );

			// Get storage directory
			$upload_dir = wp_upload_dir();
			$storage_dir = trailingslashit( $upload_dir['basedir'] ) . 'opti-behavior-data/';

			if ( file_exists( $storage_dir ) ) {
				// Delete all files in events and recordings directories
				$this->delete_directory_contents( $storage_dir . 'events/' );
				$this->delete_directory_contents( $storage_dir . 'recordings/' );
				$debug_manager->log( 'File storage data deleted', 'info', 'maintenance' );
			}
		}

		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'All opti-behavior Analytics tables and files were emptied successfully.', 'opti-behavior' ) . '</p></div>';
			}
		);
	}

	/**
	 * Delete logs within a date range.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 * @param string $start Start date.
	 * @param string $end   End date.
	 */
	private function delete_logs_in_date_range_impl( $start, $end ) {
		global $wpdb;
		if ( ! $start || ! $end ) {
			return;
		}
		$start = gmdate( 'Y-m-d 00:00:00', strtotime( $start ) );
		$end   = gmdate( 'Y-m-d 23:59:59', strtotime( $end ) );

		$events_table     = esc_sql( $wpdb->prefix . 'optibehavior_events' );
		$pageviews_table  = esc_sql( $wpdb->prefix . 'optibehavior_pageviews' );
		$sessions_table   = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );
		$recordings_table = esc_sql( $wpdb->prefix . 'optibehavior_recordings' );
		$referrers_table  = esc_sql( $wpdb->prefix . 'optibehavior_referrers' );
		$outbound_table   = esc_sql( $wpdb->prefix . 'optibehavior_outbound_clicks' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$events_table} WHERE insert_at BETWEEN %s AND %s", $start, $end ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$pageviews_table} WHERE view_time BETWEEN %s AND %s", $start, $end ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$sessions_table} WHERE start_time BETWEEN %s AND %s", $start, $end ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$recordings_table} WHERE start_time BETWEEN %s AND %s", $start, $end ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$referrers_table} WHERE created_at BETWEEN %s AND %s", $start, $end ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$outbound_table} WHERE created_at BETWEEN %s AND %s", $start, $end ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$like_key      = $wpdb->esc_like( '_transient_optibehavior_top_users_' ) . '%';
		$like_timeout  = $wpdb->esc_like( '_transient_timeout_optibehavior_top_users_' ) . '%';
		$options_table = esc_sql( $wpdb->prefix . 'options' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$options_table} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like_key,
				$like_timeout
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Delete file storage data within date range
		$core = isset( $this->heatmap ) ? $this->heatmap : Opti_Behavior_Heatmap_Core::get_instance();
		$file_storage = $core->get_file_storage();
		if ( $file_storage ) {
			$this->delete_file_storage_in_date_range( $start, $end );
		}

		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Logs within the selected date range were deleted from database and files.', 'opti-behavior' ) . '</p></div>';
			}
		);
	}

	/**
	 * Delete file storage data within a date range.
	 *
	 * @since 1.0.0
	 * @param string $start Start date in MySQL format.
	 * @param string $end   End date in MySQL format.
	 */
	private function delete_file_storage_in_date_range( $start, $end ) {
		$upload_dir = wp_upload_dir();
		$storage_dir = trailingslashit( $upload_dir['basedir'] ) . 'opti-behavior-data/';

		if ( ! file_exists( $storage_dir ) ) {
			return;
		}

		$start_timestamp = strtotime( $start );
		$end_timestamp   = strtotime( $end );

		// Delete files in events and recordings directories within date range
		foreach ( array( 'events', 'recordings' ) as $type ) {
			$type_dir = $storage_dir . $type . '/';
			if ( ! file_exists( $type_dir ) ) {
				continue;
			}

			$this->delete_files_by_date_range( $type_dir, $start_timestamp, $end_timestamp );
		}
	}

	/**
	 * Delete files within a date range by checking file modification time.
	 *
	 * @since 1.0.0
	 * @param string $dir            Directory to scan.
	 * @param int    $start_timestamp Start timestamp.
	 * @param int    $end_timestamp   End timestamp.
	 */
	private function delete_files_by_date_range( $dir, $start_timestamp, $end_timestamp ) {
		if ( ! file_exists( $dir ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		$deleted_count = 0;
		foreach ( $iterator as $item ) {
			if ( $item->isFile() ) {
				$file_time = $item->getMTime();
				if ( $file_time >= $start_timestamp && $file_time <= $end_timestamp ) {
					wp_delete_file( $item->getRealPath() );
					$deleted_count++;
				}
			}
		}

		// Log using core debug manager
		$core = isset( $this->heatmap ) ? $this->heatmap : Opti_Behavior_Heatmap_Core::get_instance();
		$debug_manager = $core->get_debug_manager();
		$debug_manager->log( "Deleted $deleted_count files from $dir within date range", 'debug', 'maintenance' );
	}

	/**
	 * Recursively delete all contents of a directory.
	 *
	 * @since 1.0.0
	 * @param string $dir Directory path to clear.
	 */
	private function delete_directory_contents( $dir ) {
		if ( ! file_exists( $dir ) || ! is_dir( $dir ) ) {
			return;
		}

		// Initialize WP_Filesystem
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();

		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				$wp_filesystem->rmdir( $item->getRealPath() );
			} else {
				wp_delete_file( $item->getRealPath() );
			}
		}

		// Log using core debug manager
		$core = isset( $this->heatmap ) ? $this->heatmap : Opti_Behavior_Heatmap_Core::get_instance();
		$debug_manager = $core->get_debug_manager();
		$debug_manager->log( 'Deleted directory contents: ' . $dir, 'debug', 'maintenance' );
	}

	/**
	 * Conditionally ensure database indexes for performance.
	 *
	 * Runs at most once per day.
	 *
	 * @since 1.0.0
	 */
	public function maybe_ensure_db_indexes_impl() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$flag = get_option( 'optibehavior_indexes_last_checked' );
		if ( $flag && time() - intval( $flag ) < DAY_IN_SECONDS ) {
			return;
		}
		update_option( 'optibehavior_indexes_last_checked', time(), false );
		$this->ensure_db_indexes_impl();
	}

	/**
	 * Create missing database indexes.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	private function ensure_db_indexes_impl() {
		global $wpdb;
		$prefix = $wpdb->prefix;
		$defs   = array(
			"{$prefix}optibehavior_events"    => array(
				'idx_events_page_event_time' => 'CREATE INDEX idx_events_page_event_time ON %s (page_id2, event, insert_at)',
				'idx_events_event_time'      => 'CREATE INDEX idx_events_event_time ON %s (event, insert_at)',
			),
			"{$prefix}optibehavior_pages"     => array(
				'idx_pages_url' => 'CREATE INDEX idx_pages_url ON %s (url(191))',
			),
			"{$prefix}optibehavior_pageviews" => array(
				'idx_pv_url'        => 'CREATE INDEX idx_pv_url ON %s (url(191))',
				'idx_pv_session_id' => 'CREATE INDEX idx_pv_session_id ON %s (session_id)',
				'idx_pv_view_time'  => 'CREATE INDEX idx_pv_view_time ON %s (view_time)',
			),
			"{$prefix}optibehavior_sessions"  => array(
				'idx_sessions_start_time' => 'CREATE INDEX idx_sessions_start_time ON %s (start_time)',
				'idx_sessions_visitor'    => 'CREATE INDEX idx_sessions_visitor ON %s (visitor_id)',
			),
		);
		foreach ( $defs as $table => $idxs ) {
			foreach ( $idxs as $name => $tpl ) {
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						'SELECT COUNT(1) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s',
						$table,
						$name
					)
				);
				if ( (int) $exists === 0 ) {
					$safe_table = esc_sql( $table );
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
					$wpdb->query( sprintf( $tpl, $safe_table ) );
				}
			}
		}
	}

	/**
	 * Conditionally backfill referrers from entry page.
	 *
	 * Runs at most once per day.
	 *
	 * @since 1.0.0
	 */
	public function maybe_backfill_referrers_impl() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$flag = get_option( 'optibehavior_referrers_last_backfill' );
		if ( $flag && time() - intval( $flag ) < ( defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 ) ) {
			return;
		}
		update_option( 'optibehavior_referrers_last_backfill', time(), false );
		$this->backfill_referrers_from_entry_page_impl( 30, 2000 );
	}

	/**
	 * Backfill utm_source from entry_page query string.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 * @param int $days  Number of days to look back.
	 * @param int $limit Maximum number of rows to process.
	 */
	private function backfill_referrers_from_entry_page_impl( $days = 30, $limit = 2000 ) {
		global $wpdb;
		if ( ! isset( $wpdb ) ) {
			return;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * 86400 );
		$table = esc_sql( $wpdb->prefix . 'optibehavior_sessions' );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, entry_page FROM {$table}
				 WHERE start_time >= %s AND (utm_source IS NULL OR utm_source='')
				   AND entry_page LIKE '%%utm_source=%%'
				 LIMIT %d",
				$since,
				(int) $limit
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $rows ) {
			return;
		}
		foreach ( $rows as $r ) {
			$entry = is_string( $r->entry_page ) ? $r->entry_page : '';
			if ( $entry === '' ) {
				continue;
			}
			$qs = wp_parse_url( $entry, PHP_URL_QUERY );
			if ( ! $qs ) {
				continue;
			}
			parse_str( $qs, $params );
			$src = isset( $params['utm_source'] ) ? trim( $params['utm_source'] ) : '';
			if ( $src === '' ) {
				continue;
			}
			$wpdb->update( $table, array( 'utm_source' => $src ), array( 'id' => $r->id ) );
		}
	}

	/**
	 * Fix Android OS detection - update visitors where OS is 'Linux' but device is mobile.
	 * This corrects the issue where Android devices were incorrectly categorized as Linux.
	 *
	 * @since 1.0.4
	 * @global wpdb $wpdb WordPress database abstraction object.
	 * @return array Results with count of updated records.
	 */
	private function fix_android_os_detection_impl() {
		global $wpdb;

		// Find all visitors where os='Linux' and device_type='mobile' or 'tablet'
		// These are very likely Android devices that were misclassified
		$table = esc_sql( $wpdb->prefix . 'optibehavior_visitors' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			"UPDATE {$table}
			 SET os = 'Android'
			 WHERE LOWER(os) = 'linux'
			   AND device_type IN ('mobile', 'tablet')"
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'success' => true,
			'updated' => $updated,
			'message' => sprintf(
				'Updated %d visitor record(s) from Linux to Android based on device type',
				$updated
			),
		);
	}

	/**
	 * AJAX handler for fixing Android OS detection.
	 *
	 * @since 1.0.4
	 */
	public function ajax_fix_android_os() {
		check_ajax_referer( 'opti_behavior_maintenance', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied', 'opti-behavior' ) ) );
		}

		$result = $this->fix_android_os_detection_impl();
		wp_send_json_success( $result );
	}
}

