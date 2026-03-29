<?php
/**
 * Cron Monitor Class
 *
 * Monitors, logs and provides visibility into all WordPress cron jobs
 * registered by the Opti-Behavior plugin (free + pro).
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron Monitor Class
 *
 * Maintains a registry of all known cron hooks, wraps each hook with
 * before/after logging, stores execution history, and provides status
 * queries and manual trigger support.
 *
 * @since 1.1.0
 */
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
class Opti_Behavior_Cron_Monitor {

	/**
	 * DB table name (without prefix).
	 *
	 * @var string
	 */
	const TABLE = 'optibehavior_cron_log';

	/**
	 * Option key used to track the cron-monitor schema version.
	 *
	 * @var string
	 */
	const SCHEMA_VERSION_OPTION = 'opti_behavior_cron_monitor_version';

	/**
	 * Current schema version.
	 *
	 * @var string
	 */
	const SCHEMA_VERSION = '1.0.0';

	/**
	 * In-progress log row IDs keyed by hook name.
	 * Allows the after-hook to update the correct row.
	 *
	 * @var array<string, int>
	 */
	private $running_ids = array();

	/**
	 * Full hook registry.
	 * Each entry: label, recurrence (WP schedule name or 'onetime'), source ('free'|'pro').
	 *
	 * @var array<string, array{label: string, recurrence: string, source: string}>
	 */
	private $registry = array();

	/**
	 * Constructor — builds the registry and attaches WordPress action hooks.
	 *
	 * @since 1.1.0
	 */
	public function __construct() {
		$this->build_registry();
		$this->attach_hooks();
	}

	// -------------------------------------------------------------------------
	// Registry
	// -------------------------------------------------------------------------

	/**
	 * Build the hook registry for all 11 known cron hooks.
	 *
	 * Labels are stored as plain strings here to avoid calling __() inside the
	 * constructor, which would trigger the override_load_textdomain filter and
	 * cause recursive instantiation. Translation happens in get_translated_label().
	 *
	 * @since 1.1.0
	 */
	private function build_registry() {
		// Free plugin hooks (6).
		$this->registry['opti_behavior_heatmap_cron_daily'] = array(
			'label'      => 'Heatmap Daily Maintenance',
			'recurrence' => 'daily',
			'source'     => 'free',
		);

		$this->registry['opti_behavior_aggregate_daily_stats'] = array(
			'label'      => 'Daily Stats Aggregation',
			'recurrence' => 'daily',
			'source'     => 'free',
		);

		$this->registry['opti_behavior_send_scheduled_reports'] = array(
			'label'      => 'Scheduled Reports Sender',
			'recurrence' => 'every15minutes',
			'source'     => 'free',
		);

		$this->registry['opti_behavior_scheduled_smart_cleanup'] = array(
			'label'      => 'Smart Auto Cleanup',
			'recurrence' => 'configurable',
			'source'     => 'free',
		);

		$this->registry['opti_behavior_daily_heartbeat'] = array(
			'label'      => 'Usage Heartbeat',
			'recurrence' => 'daily',
			'source'     => 'free',
			'hidden'     => true,
		);

		$this->registry['opti_behavior_heatmap_migration_batch'] = array(
			'label'      => 'Heatmap Migration Batch',
			'recurrence' => 'onetime',
			'source'     => 'free',
		);

		// Pro plugin hooks (5).
		$this->registry['opti_behavior_cleanup_old_files'] = array(
			'label'      => 'Archive File Cleanup',
			'recurrence' => 'daily',
			'source'     => 'pro',
		);

		$this->registry['opti_behavior_check_storage_limits'] = array(
			'label'      => 'Storage Limit Check',
			'recurrence' => 'hourly',
			'source'     => 'pro',
		);

		$this->registry['opti_behavior_refresh_manifest'] = array(
			'label'      => 'Manifest Refresh',
			'recurrence' => 'twicedaily',
			'source'     => 'pro',
			'hidden'     => true,
		);

		$this->registry['opti_behavior_integrity_check'] = array(
			'label'      => 'Integrity Verification',
			'recurrence' => 'daily',
			'source'     => 'pro',
			'hidden'     => true,
		);

		$this->registry['opti_behavior_geo_backfill'] = array(
			'label'      => 'Geo Data Backfill',
			'recurrence' => 'daily',
			'source'     => 'pro',
		);
	}

	/**
	 * Return the translated label for a given untranslated label string.
	 *
	 * Called at runtime (not in the constructor) so that __() is never
	 * invoked during early plugin bootstrap.
	 *
	 * @since 1.1.0
	 * @param string $label Raw English label from the registry.
	 * @return string Translated label.
	 */
	private function get_translated_label( $label ) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		return __( $label, 'opti-behavior' );
	}

	/**
	 * Attach before/after action hooks for every registered cron hook.
	 *
	 * Priority 1  → before the real handler runs (insert "running" row).
	 * Priority 999 → after  the real handler runs (update row to success).
	 *
	 * @since 1.1.0
	 */
	private function attach_hooks() {
		foreach ( array_keys( $this->registry ) as $hook_name ) {
			add_action( $hook_name, array( $this, 'before_cron' ), 1 );
			add_action( $hook_name, array( $this, 'after_cron' ), 999 );
		}

		// Piggyback log pruning onto the existing daily cron.
		add_action( 'opti_behavior_heatmap_cron_daily', array( $this, 'prune_old_logs' ), 50 );
	}

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	/**
	 * Return the full hook registry.
	 *
	 * @since 1.1.0
	 * @return array<string, array>
	 */
	public function get_registry() {
		return $this->registry;
	}

	/**
	 * Called at priority 1 before each cron hook fires.
	 * Inserts a "running" log row and caches its ID for the after-hook.
	 *
	 * Note: WordPress calls action callbacks without arguments by default.
	 * We use current_filter() to identify which hook is executing.
	 *
	 * @since 1.1.0
	 */
	public function before_cron() {
		global $wpdb;

		$hook_name = current_filter();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$wpdb->prefix . self::TABLE,
			array(
				'hook_name'  => $hook_name,
				'started_at' => current_time( 'mysql', true ),
				'status'     => 'running',
			),
			array( '%s', '%s', '%s' )
		);

		$this->running_ids[ $hook_name ] = (int) $wpdb->insert_id;
	}

	/**
	 * Called at priority 999 after each cron hook fires.
	 * Updates the log row with status='success' and the elapsed duration.
	 *
	 * @since 1.1.0
	 */
	public function after_cron() {
		global $wpdb;

		$hook_name = current_filter();

		if ( empty( $this->running_ids[ $hook_name ] ) ) {
			return;
		}

		$row_id = $this->running_ids[ $hook_name ];
		unset( $this->running_ids[ $hook_name ] );

		// Calculate duration in milliseconds.
		$opti_behavior_started_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT started_at FROM " . $wpdb->prefix . self::TABLE . " WHERE id = %d",
				$row_id
			)
		);

		$opti_behavior_duration_ms = 0;
		if ( $opti_behavior_started_row && ! empty( $opti_behavior_started_row->started_at ) ) {
			$opti_behavior_start_ts    = strtotime( $opti_behavior_started_row->started_at );
			$opti_behavior_duration_ms = (int) round( ( microtime( true ) - $opti_behavior_start_ts ) * 1000 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$wpdb->prefix . self::TABLE,
			array(
				'finished_at' => current_time( 'mysql', true ),
				'status'      => 'success',
				'duration_ms' => $opti_behavior_duration_ms,
			),
			array( 'id' => $row_id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a running log entry as failed with an error message.
	 * Call this from a catch block if you wrap a cron callback.
	 *
	 * @since 1.1.0
	 * @param string    $hook_name Hook that failed.
	 * @param string    $error_msg Human-readable error description.
	 */
	public function mark_failed( $hook_name, $error_msg ) {
		global $wpdb;

		if ( empty( $this->running_ids[ $hook_name ] ) ) {
			return;
		}

		$row_id = $this->running_ids[ $hook_name ];
		unset( $this->running_ids[ $hook_name ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$wpdb->prefix . self::TABLE,
			array(
				'finished_at' => current_time( 'mysql', true ),
				'status'      => 'error',
				'error_msg'   => $error_msg,
			),
			array( 'id' => $row_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Return the current status of every registered hook.
	 *
	 * Status rules:
	 *   Active   — wp_next_scheduled() returns a future timestamp AND
	 *              the last log entry (if any) is 'success'.
	 *   Overdue  — wp_next_scheduled() returned a past timestamp
	 *              (overdue by >1.5× the hook's expected interval).
	 *   Failed   — Last log entry status is 'error'.
	 *   Disabled — wp_next_scheduled() returns false/null.
	 *
	 * @since 1.1.0
	 * @return array<string, array> Associative array keyed by hook_name.
	 */
	public function get_all_statuses() {
		$results = array();

		foreach ( $this->registry as $hook_name => $meta ) {
			// Skip hidden hooks — these are internal (heartbeat, license, integrity)
			// and must not be exposed to the admin UI.
			if ( ! empty( $meta['hidden'] ) ) {
				continue;
			}
			$results[ $hook_name ] = $this->get_hook_status( $hook_name, $meta );
		}

		return $results;
	}

	/**
	 * Get paginated execution history.
	 *
	 * @since 1.1.0
	 * @param int $limit  Number of rows to return (default 50).
	 * @param int $offset Row offset for pagination (default 0).
	 * @return array<int, object>
	 */
	public function get_execution_log( $limit = 50, $offset = 0 ) {
		global $wpdb;

		$limit  = max( 1, (int) $limit );
		$offset = max( 0, (int) $offset );

		// Build list of hidden hooks to exclude from the log display.
		$hidden_hooks = $this->get_hidden_hook_names();
		$exclude_sql  = '';
		if ( ! empty( $hidden_hooks ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $hidden_hooks ), '%s' ) );
			$exclude_sql  = ' WHERE hook_name NOT IN (' . $placeholders . ')';
		}

		$query = "SELECT id, hook_name, started_at, finished_at, status, duration_ms, error_msg
				 FROM " . esc_sql( $wpdb->prefix . self::TABLE ) . $exclude_sql . "
				 ORDER BY started_at DESC
				 LIMIT %d OFFSET %d";

		$params = array_merge( $hidden_hooks, array( $limit, $offset ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $wpdb->prepare( $query, $params ) );
	}

	/**
	 * Get the hook names that are marked as hidden (internal).
	 *
	 * @since 1.1.0
	 * @return string[]
	 */
	private function get_hidden_hook_names() {
		$hidden = array();
		foreach ( $this->registry as $hook_name => $meta ) {
			if ( ! empty( $meta['hidden'] ) ) {
				$hidden[] = $hook_name;
			}
		}
		return $hidden;
	}

	/**
	 * Return the total number of log entries (for pagination).
	 *
	 * @since 1.1.0
	 * @return int
	 */
	public function get_execution_log_count() {
		global $wpdb;

		$hidden_hooks = $this->get_hidden_hook_names();
		$exclude_sql  = '';
		$params       = array();
		if ( ! empty( $hidden_hooks ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $hidden_hooks ), '%s' ) );
			$exclude_sql  = ' WHERE hook_name NOT IN (' . $placeholders . ')';
			$params       = $hidden_hooks;
		}

		$query = "SELECT COUNT(*) FROM " . esc_sql( $wpdb->prefix . self::TABLE ) . $exclude_sql;

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			return (int) $wpdb->get_var( $wpdb->prepare( $query, $params ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $query );
	}

	/**
	 * Manually trigger a hook by name and log its execution.
	 *
	 * @since 1.1.0
	 * @param string $hook_name Hook to run.
	 * @return array{success: bool, duration_ms: int, message: string}
	 */
	public function run_hook_now( $hook_name ) {
		if ( ! isset( $this->registry[ $hook_name ] ) || ! empty( $this->registry[ $hook_name ]['hidden'] ) ) {
			return array(
				'success'     => false,
				'duration_ms' => 0,
				'message'     => __( 'Unknown hook name.', 'opti-behavior' ),
			);
		}

		$opti_behavior_start = microtime( true );

		try {
			// before_cron() will be called at priority 1 via do_action().
			do_action( $hook_name ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
			// after_cron() will be called at priority 999.

			$opti_behavior_duration_ms = (int) round( ( microtime( true ) - $opti_behavior_start ) * 1000 );

			return array(
				'success'     => true,
				'duration_ms' => $opti_behavior_duration_ms,
				'message'     => __( 'Hook executed successfully.', 'opti-behavior' ),
			);
		} catch ( Exception $e ) {
			$this->mark_failed( $hook_name, $e->getMessage() );

			$opti_behavior_duration_ms = (int) round( ( microtime( true ) - $opti_behavior_start ) * 1000 );

			return array(
				'success'     => false,
				'duration_ms' => $opti_behavior_duration_ms,
				'message'     => $e->getMessage(),
			);
		}
	}

	/**
	 * Delete log entries older than $days days.
	 * Automatically called via the daily cron hook.
	 *
	 * @since 1.1.0
	 * @param int $days Entries older than this many days are removed (default 30).
	 */
	public function prune_old_logs( $days = 30 ) {
		global $wpdb;

		$days = max( 1, (int) $days );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM " . $wpdb->prefix . self::TABLE . "
				 WHERE started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)",
				$days
			)
		);
	}

	/**
	 * Create (or upgrade) the cron log database table using dbDelta().
	 *
	 * @since 1.1.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE " . $wpdb->prefix . self::TABLE . " (
			id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			hook_name   VARCHAR(100)    NOT NULL,
			started_at  DATETIME        NOT NULL,
			finished_at DATETIME        DEFAULT NULL,
			status      VARCHAR(10)     NOT NULL DEFAULT 'running',
			duration_ms INT UNSIGNED    DEFAULT 0,
			error_msg   TEXT            DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_hook_time (hook_name, started_at),
			KEY idx_status_time (status, started_at)
			) " . $charset_collate
		);

		update_option( self::SCHEMA_VERSION_OPTION, self::SCHEMA_VERSION );
	}

	// -------------------------------------------------------------------------
	// Internal helpers
	// -------------------------------------------------------------------------

	/**
	 * Build the status entry for a single hook.
	 *
	 * @since 1.1.0
	 * @param string $hook_name Hook identifier.
	 * @param array  $meta      Registry metadata for this hook.
	 * @return array
	 */
	private function get_hook_status( $hook_name, $meta ) {
		global $wpdb;

		$next_scheduled = wp_next_scheduled( $hook_name );
		$now            = time();

		// Fetch most recent log entry for this hook.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$last_log = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, started_at, finished_at, status, duration_ms, error_msg
				 FROM " . $wpdb->prefix . self::TABLE . "
				 WHERE hook_name = %s
				 ORDER BY started_at DESC
				 LIMIT 1",
				$hook_name
			)
		);

		// Determine status badge.
		$status_badge = $this->compute_status_badge( $hook_name, $meta, $next_scheduled, $now, $last_log );

		return array(
			'hook_name'     => $hook_name,
			'label'         => $this->get_translated_label( $meta['label'] ),
			'recurrence'    => $meta['recurrence'],
			'source'        => $meta['source'],
			'status'        => $status_badge,
			'last_run'      => $last_log ? $last_log->started_at : null,
			'last_status'   => $last_log ? $last_log->status : null,
			'last_duration' => $last_log ? (int) $last_log->duration_ms : null,
			'last_error'    => $last_log ? $last_log->error_msg : null,
			'next_run'      => $next_scheduled ? gmdate( 'Y-m-d H:i:s', $next_scheduled ) : null,
			'next_run_ts'   => $next_scheduled ?: null,
		);
	}

	/**
	 * Compute the human-readable status badge for a hook.
	 *
	 * @since 1.1.0
	 * @param string      $hook_name      Hook identifier.
	 * @param array       $meta           Registry metadata.
	 * @param int|false   $next_scheduled Return value of wp_next_scheduled().
	 * @param int         $now            Current Unix timestamp.
	 * @param object|null $last_log       Most recent log row, or null.
	 * @return string 'active' | 'overdue' | 'failed' | 'disabled'
	 */
	private function compute_status_badge( $hook_name, $meta, $next_scheduled, $now, $last_log ) {
		// Failed: last execution resulted in an error.
		if ( $last_log && 'error' === $last_log->status ) {
			return 'failed';
		}

		// Disabled: not scheduled at all.
		if ( ! $next_scheduled ) {
			return 'disabled';
		}

		// Overdue: scheduled time is in the past by more than 1.5× the interval.
		$interval = $this->get_hook_interval_seconds( $meta['recurrence'] );
		if ( $interval > 0 && $next_scheduled < ( $now - (int) round( $interval * 1.5 ) ) ) {
			return 'overdue';
		}

		// Active: scheduled in the future (or very slightly past, within tolerance).
		return 'active';
	}

	/**
	 * Convert a WP schedule name to its interval in seconds.
	 * Returns 0 for unknown / one-time / configurable schedules.
	 *
	 * @since 1.1.0
	 * @param string $recurrence WP schedule name or 'onetime'/'configurable'.
	 * @return int Interval in seconds (0 means "unknown").
	 */
	private function get_hook_interval_seconds( $recurrence ) {
		$schedules = wp_get_schedules();

		if ( isset( $schedules[ $recurrence ]['interval'] ) ) {
			return (int) $schedules[ $recurrence ]['interval'];
		}

		// Fallback for known WP built-ins in case schedules aren't loaded yet.
		$fallback = array(
			'hourly'        => HOUR_IN_SECONDS,
			'twicedaily'    => 12 * HOUR_IN_SECONDS,
			'daily'         => DAY_IN_SECONDS,
			'weekly'        => WEEK_IN_SECONDS,
			'every15minutes' => 15 * MINUTE_IN_SECONDS,
		);

		return isset( $fallback[ $recurrence ] ) ? $fallback[ $recurrence ] : 0;
	}
}
