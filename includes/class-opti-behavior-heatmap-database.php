<?php
/**
 * Database Class
 *
 * Handles database operations, setup, and migrations.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database Class
 *
 * Provides database operations and table management.
 *
 * @since 1.0.0
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct database queries required for analytics plugin functionality. Custom tables used for high-volume event tracking. Caching not appropriate for real-time analytics data.
class Opti_Behavior_Heatmap_Database {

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
	}

	/**
	 * Plugin activation setup.
	 *
	 * @since 1.0.0
	 */
	public function activation() {
		$debug_manager = $this->core->get_debug_manager();
		$debug_manager->log( 'Plugin activation started', 'info', 'database' );
		$this->setup();
		$debug_manager->log( 'Plugin activation completed', 'info', 'database' );
	}

	/**
	 * Setup database tables and options.
	 *
	 * @since 1.0.0
	 * @global wpdb $wpdb WordPress database abstraction object.
	 */
	public function setup() {
		global $wpdb;
		$debug_manager = $this->core->get_debug_manager();
		$debug_manager->log( 'Database setup started', 'info', 'database' );

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate  = $wpdb->get_charset_collate();
		$max_index_length = 191;

		// Handle migrations from older versions
		$debug_manager->log( 'Checking for database migrations', 'debug', 'database' );
		$this->handle_migrations();

		// Create main events table
		$debug_manager->log( 'Creating/updating events table', 'debug', 'database' );
		$this->create_events_table( $charset_collate );

		// Create pages table
		$debug_manager->log( 'Creating/updating pages table', 'debug', 'database' );
		$this->create_pages_table( $charset_collate, $max_index_length );

		// Create sessions table
		$debug_manager->log( 'Creating/updating sessions table', 'debug', 'database' );
		$this->create_sessions_table( $charset_collate );

		// Create visitors table
		$debug_manager->log( 'Creating/updating visitors table', 'debug', 'database' );
		$this->create_visitors_table( $charset_collate );

		// Create pageviews table
		$debug_manager->log( 'Creating/updating pageviews table', 'debug', 'database' );
		$this->create_pageviews_table( $charset_collate );

		// Create recordings table
		$debug_manager->log( 'Creating/updating recordings table', 'debug', 'database' );
		$this->create_recordings_table( $charset_collate );

		// Create session pages table
		$debug_manager->log( 'Creating/updating session pages table', 'debug', 'database' );
		$this->create_session_pages_table( $charset_collate );

		// Create referrer tracking table
		$debug_manager->log( 'Creating/updating referrers table', 'debug', 'database' );
		$this->create_referrers_table( $charset_collate );

		// Create outbound clicks table
		$debug_manager->log( 'Creating/updating outbound clicks table', 'debug', 'database' );
		$this->create_outbound_clicks_table( $charset_collate );

		// Create bot visits table
		$debug_manager->log( 'Creating/updating bot visits table', 'debug', 'database' );
		$this->create_bot_visits_table( $charset_collate );

		// Update plugin version
		$options = $this->core->get_options();
		$options['activated_ver']  = OPTI_BEHAVIOR_HEATMAP_VERSION;
		$options['activated_plan'] = Opti_Behavior_Heatmap_Core::PLAN;

		// Clean up invalid data
		$debug_manager->log( 'Cleaning up invalid data', 'debug', 'database' );
		$this->cleanup_invalid_data();

		// Setup cron
		$debug_manager->log( 'Setting up daily cron job', 'debug', 'database' );
		$this->setup_daily_cron();

		// Update URL2 field
		$debug_manager->log( 'Updating URL2 field', 'debug', 'database' );
		$this->update_url2();

		$debug_manager->log( 'Database setup completed successfully', 'info', 'database' );
	}

	/**
	 * Handle database migrations
	 */
	private function handle_migrations() {
		global $wpdb;
		$options = $this->core->get_options();

		// Migration from older versions
		if ( ! isset( $options['activated_ver'] ) &&
			$wpdb->get_row( $wpdb->prepare( 'SHOW TABLES LIKE %s', "{$wpdb->prefix}optibehavior_events" ) ) &&
			$wpdb->get_row( $wpdb->prepare( 'SHOW TABLES LIKE %s', "{$wpdb->prefix}optibehavior_pages" ) )
		) {
			// Check if there's existing data
			if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events" ) ||
				$wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_pages" ) ) {
				$options['activated_ver'] = '1.0.0';
			} else {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema changes required for plugin cleanup during migration
				$wpdb->query( "DROP TABLE {$wpdb->prefix}optibehavior_events" );
				$wpdb->query( "DROP TABLE {$wpdb->prefix}optibehavior_pages" );
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
			}
		}

		// Specific version migrations
		if ( isset( $options['activated_ver'] ) ) {
			$this->migrate_to_130( $options['activated_ver'] );
			$this->migrate_to_140( $options['activated_ver'] );
			$this->migrate_to_traffic_classification( $options['activated_ver'] );
			$this->migrate_to_taxonomy_tracking( $options['activated_ver'] );
		}
	}

	/**
	 * Migration to version 1.3.0
	 *
	 * @param string $current_version Current version.
	 */
	private function migrate_to_130( $current_version ) {
		global $wpdb;

		if ( version_compare( $current_version, '1.3.0', '<' ) &&
			$wpdb->get_var( "DESCRIBE {$wpdb->prefix}optibehavior_events original" )
		) {
			$max_index_length = 191;
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema changes required for version 1.3.0 migration
			$wpdb->query( "ALTER TABLE {$wpdb->prefix}optibehavior_events CHANGE COLUMN original page_id int(8) UNSIGNED NOT NULL, ADD COLUMN page_id2 int(8) UNSIGNED NOT NULL AFTER page_id, DROP COLUMN keep_query, DROP COLUMN keep_hash, DROP COLUMN united, ADD KEY page_id2 (page_id2)" );
			$wpdb->query( "UPDATE {$wpdb->prefix}optibehavior_events SET page_id2 = page_id" );
			$wpdb->query( $wpdb->prepare( "ALTER TABLE {$wpdb->prefix}optibehavior_pages ADD COLUMN url2 text NOT NULL AFTER url, ADD KEY url2 (url2(%d))", $max_index_length ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	/**
	 * Migration to version 1.4.0
	 *
	 * @param string $current_version Current version.
	 */
	private function migrate_to_140( $current_version ) {
		global $wpdb;

		if ( version_compare( $current_version, '1.4.0', '<' ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema changes required for version 1.4.0 migration
			if ( $wpdb->get_var( "DESCRIBE {$wpdb->prefix}optibehavior_events accuracy" ) ) {
				$wpdb->query( "ALTER TABLE {$wpdb->prefix}optibehavior_events DROP COLUMN accuracy" );
			}
			if ( $wpdb->get_var( "SHOW INDEX FROM {$wpdb->prefix}optibehavior_events WHERE KEY_NAME = 'event_accuracy'" ) ) {
				$wpdb->query( "DROP INDEX event_accuracy ON {$wpdb->prefix}optibehavior_events" );
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	/**
	 * Migration to add traffic classification columns
	 *
	 * @param string $current_version Current version.
	 */
	private function migrate_to_traffic_classification( $current_version ) {
		global $wpdb;

		// Check if traffic_type column already exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration check, caching not appropriate
		$column_exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME = %s
				AND COLUMN_NAME = %s",
				DB_NAME,
				$wpdb->prefix . 'optibehavior_sessions',
				'traffic_type'
			)
		);

		if ( ! $column_exists ) {
			$debug_manager = $this->core->get_debug_manager();
			$debug_manager->log( 'Adding traffic classification columns to sessions table', 'info', 'database' );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema changes required for traffic classification feature
			// Add traffic_type column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_sessions
				ADD COLUMN traffic_type VARCHAR(20) DEFAULT 'human' AFTER ip"
			);

			// Add bot_type column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_sessions
				ADD COLUMN bot_type VARCHAR(50) DEFAULT NULL AFTER traffic_type"
			);

			// Add spam_reason column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_sessions
				ADD COLUMN spam_reason VARCHAR(100) DEFAULT NULL AFTER bot_type"
			);

			// Add index for performance
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_sessions
				ADD KEY idx_traffic_type (traffic_type)"
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange

			$debug_manager->log( 'Traffic classification columns added successfully', 'info', 'database' );
		}
	}

	/**
	 * Migration to add taxonomy tracking columns to pages table
	 *
	 * @param string $current_version Current version.
	 */
	private function migrate_to_taxonomy_tracking( $current_version ) {
		global $wpdb;

		// Check if post_id column already exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration check, caching not appropriate
		$column_exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME = %s
				AND COLUMN_NAME = %s",
				DB_NAME,
				$wpdb->prefix . 'optibehavior_pages',
				'post_id'
			)
		);

		if ( ! $column_exists ) {
			$debug_manager = $this->core->get_debug_manager();
			$debug_manager->log( 'Adding taxonomy tracking columns to pages table', 'info', 'database' );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema changes required for taxonomy tracking feature
			// Add post_id column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_pages
				ADD COLUMN post_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER title"
			);

			// Add term_id column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_pages
				ADD COLUMN term_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER post_id"
			);

			// Add taxonomy column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_pages
				ADD COLUMN taxonomy VARCHAR(50) DEFAULT NULL AFTER term_id"
			);

			// Add object_type column
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_pages
				ADD COLUMN object_type VARCHAR(20) DEFAULT NULL AFTER taxonomy"
			);

			// Add indexes for performance
			$wpdb->query(
				"ALTER TABLE {$wpdb->prefix}optibehavior_pages
				ADD KEY post_id (post_id),
				ADD KEY term_id (term_id),
				ADD KEY taxonomy (taxonomy),
				ADD KEY object_type (object_type)"
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange

			$debug_manager->log( 'Taxonomy tracking columns added successfully', 'info', 'database' );
		}
	}

	/**
	 * Create events table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_events_table( $charset_collate ) {
		global $wpdb;
		
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_events (
			id           bigint(20)   UNSIGNED NOT NULL AUTO_INCREMENT,
			page_id      int(8)       UNSIGNED NOT NULL,
			page_id2     int(8)       UNSIGNED NOT NULL,
			session_id   varchar(64)           DEFAULT NULL,
			event        tinyint(3)   UNSIGNED NOT NULL,
			x            mediumint(5) UNSIGNED NOT NULL,
			y            mediumint(7) UNSIGNED NOT NULL,
			width        mediumint(5) UNSIGNED NOT NULL,
			height       mediumint(7) UNSIGNED NOT NULL,
			x_normalized float(7,6)            DEFAULT NULL,
			y_normalized float(7,6)            DEFAULT NULL,
			viewport_width mediumint(5) UNSIGNED DEFAULT NULL,
			viewport_height mediumint(7) UNSIGNED DEFAULT NULL,
			element_tag  varchar(50)           DEFAULT NULL,
			element_id   varchar(100)          DEFAULT NULL,
			element_class varchar(200)         DEFAULT NULL,
			insert_at    datetime              NOT NULL,
			PRIMARY KEY  (id),
			KEY event (event),
			KEY page_id2 (page_id2),
			KEY session_id (session_id),
			KEY insert_at (insert_at)
			) {$charset_collate}"
		);
	}

	/**
	 * Create pages table
	 *
	 * @param string $charset_collate Database charset collation.
	 * @param int    $max_index_length Maximum index length.
	 */
	private function create_pages_table( $charset_collate, $max_index_length ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_pages (
			id           int(8)   UNSIGNED NOT NULL AUTO_INCREMENT,
			url          text              NOT NULL,
			url2         text              NOT NULL,
			title        text              NOT NULL,
			post_id      bigint(20) UNSIGNED DEFAULT NULL,
			term_id      bigint(20) UNSIGNED DEFAULT NULL,
			taxonomy     varchar(50)       DEFAULT NULL,
			object_type  varchar(20)       DEFAULT NULL,
			insert_at    datetime          NOT NULL,
			update_at    datetime          NOT NULL,
			PRIMARY KEY  (id),
			KEY url (url({$max_index_length})),
			KEY url2 (url2({$max_index_length})),
			KEY post_id (post_id),
			KEY term_id (term_id),
			KEY taxonomy (taxonomy),
			KEY object_type (object_type)
			) {$charset_collate}"
		);
	}

	/**
	 * Create sessions table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_sessions_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_sessions (
			id           varchar(64)          NOT NULL,
			visitor_id   varchar(64)          NOT NULL,
			user_id      bigint(20)  UNSIGNED DEFAULT NULL,
			start_time   datetime             NOT NULL,
			end_time     datetime             DEFAULT NULL,
			duration     int(10)     UNSIGNED DEFAULT 0,
			page_views   int(5)      UNSIGNED DEFAULT 0,
			events_count int(10)     UNSIGNED DEFAULT 0,
			is_bounce    tinyint(1)           DEFAULT 1,
			referrer     text                 DEFAULT NULL,
			utm_source   varchar(100)         DEFAULT NULL,
			utm_medium   varchar(100)         DEFAULT NULL,
			utm_campaign varchar(100)         DEFAULT NULL,
			utm_term     varchar(100)         DEFAULT NULL,
			utm_content  varchar(100)         DEFAULT NULL,
			entry_page   text                 DEFAULT NULL,
			exit_page    text                 DEFAULT NULL,
			ip           varchar(45)          DEFAULT NULL,
			traffic_type varchar(20)          DEFAULT 'human',
			bot_type     varchar(50)          DEFAULT NULL,
			spam_reason  varchar(100)         DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY visitor_id (visitor_id),
			KEY user_id (user_id),
			KEY start_time (start_time),
			KEY is_bounce (is_bounce),
			KEY idx_traffic_type (traffic_type)
			) {$charset_collate}"
		);
	}

	/**
	 * Create visitors table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_visitors_table( $charset_collate ) {
		global $wpdb;
		
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_visitors (
			id           varchar(64)          NOT NULL,
			first_visit  datetime             NOT NULL,
			last_visit   datetime             NOT NULL,
			visit_count  int(5)      UNSIGNED DEFAULT 1,
			total_sessions int(5)    UNSIGNED DEFAULT 0,
			total_pageviews int(10)  UNSIGNED DEFAULT 0,
			device_type  varchar(20)          DEFAULT NULL,
			browser      varchar(50)          DEFAULT NULL,
			browser_version varchar(20)       DEFAULT NULL,
			os           varchar(50)          DEFAULT NULL,
			os_version   varchar(20)          DEFAULT NULL,
			screen_width int(5)      UNSIGNED DEFAULT NULL,
			screen_height int(5)     UNSIGNED DEFAULT NULL,
			country      varchar(2)           DEFAULT NULL,
			country_name varchar(100)         DEFAULT NULL,
			region       varchar(100)         DEFAULT NULL,
			city         varchar(100)         DEFAULT NULL,
			timezone     varchar(50)          DEFAULT NULL,
			language     varchar(10)          DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY first_visit (first_visit),
			KEY last_visit (last_visit),
			KEY country (country),
			KEY device_type (device_type)
			) {$charset_collate}"
		);
	}

	/**
	 * Create pageviews table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_pageviews_table( $charset_collate ) {
		global $wpdb;
		
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_pageviews (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			session_id   varchar(64)          NOT NULL,
			visitor_id   varchar(64)          NOT NULL,
			page_id      int(8)      UNSIGNED NOT NULL,
			url          text                 NOT NULL,
			title        text                 NOT NULL,
			view_time    datetime             NOT NULL,
			time_on_page int(10)     UNSIGNED DEFAULT 0,
			scroll_depth int(3)      UNSIGNED DEFAULT 0,
			exit_page    tinyint(1)           DEFAULT 0,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY visitor_id (visitor_id),
			KEY page_id (page_id),
			KEY view_time (view_time)
			) {$charset_collate}"
		);
	}

	/**
	 * Create recordings table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_recordings_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_recordings (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			session_id   varchar(64)          NOT NULL,
			page_id      int(8)      UNSIGNED NOT NULL,
			recording_data longtext            DEFAULT NULL,
			file_path    varchar(255)         DEFAULT NULL,
			storage_type varchar(20)          DEFAULT 'database',
			start_time   datetime             NOT NULL,
			duration     int(10)     UNSIGNED DEFAULT 0,
			file_size    int(10)     UNSIGNED DEFAULT 0,
			watched      tinyint(1)           DEFAULT 0,
			watched_at   datetime             DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY page_id (page_id),
			KEY start_time (start_time),
			KEY page_start_time (page_id, start_time),
			KEY start_duration (start_time, duration),
			KEY watched (watched),
			KEY file_path (file_path),
			KEY storage_type (storage_type)
			) {$charset_collate}"
		);

		// Migrate existing schema if needed
		$this->migrate_recordings_schema();
	}

	/**
	 * Migrate recordings table schema to support file storage
	 */
	private function migrate_recordings_schema() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'optibehavior_recordings';

		// Check if file_path column exists
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
				WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'file_path'",
				$table_name
			)
		);

		if ( empty( $column_exists ) ) {
			// Escape table name for ALTER TABLE statements (DDL does not support placeholders)
			$safe_table_name = esc_sql( $table_name );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema changes required for recordings table migration. DDL statements do not support placeholders. Table name is escaped with esc_sql().
			// Add file_path column
			$wpdb->query(
				"ALTER TABLE {$safe_table_name}
				ADD COLUMN file_path varchar(255) DEFAULT NULL AFTER recording_data,
				ADD COLUMN storage_type varchar(20) DEFAULT 'database' AFTER file_path,
				ADD INDEX file_path (file_path),
				ADD INDEX storage_type (storage_type)"
			);

			// Make recording_data nullable for file-based storage
			$wpdb->query(
				"ALTER TABLE {$safe_table_name}
				MODIFY COLUMN recording_data longtext DEFAULT NULL"
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Create session pages table
	 *
	 * Tracks individual page visits within a session for multi-page recording support.
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_session_pages_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_session_pages (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			recording_id bigint(20)  UNSIGNED NOT NULL,
			session_id   varchar(64)          NOT NULL,
			page_id      int(8)      UNSIGNED NOT NULL,
			url          text                 NOT NULL,
			title        text                 DEFAULT NULL,
			entry_time   datetime             NOT NULL,
			exit_time    datetime             DEFAULT NULL,
			duration     int(10)     UNSIGNED DEFAULT 0,
			events_count int(10)     UNSIGNED DEFAULT 0,
			clicks_count int(10)     UNSIGNED DEFAULT 0,
			scroll_depth int(3)      UNSIGNED DEFAULT 0,
			page_order   int(5)      UNSIGNED DEFAULT 1,
			recording_data longtext            DEFAULT NULL,
			file_path    varchar(255)         DEFAULT NULL,
			storage_type varchar(20)          DEFAULT 'database',
			PRIMARY KEY  (id),
			KEY recording_id (recording_id),
			KEY session_id (session_id),
			KEY page_id (page_id),
			KEY entry_time (entry_time),
			KEY page_order (page_order),
			KEY file_path (file_path)
			) {$charset_collate}"
		);
	}

	/**
	 * Create referrers table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_referrers_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_referrers (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			session_id   varchar(64)          NOT NULL,
			page_id      int(8)      UNSIGNED NOT NULL,
			referrer_url text                 DEFAULT NULL,
			referrer_type varchar(20)         DEFAULT 'external',
			entry_url    text                 NOT NULL,
			utm_source   varchar(100)         DEFAULT NULL,
			utm_medium   varchar(100)         DEFAULT NULL,
			utm_campaign varchar(100)         DEFAULT NULL,
			utm_term     varchar(100)         DEFAULT NULL,
			utm_content  varchar(100)         DEFAULT NULL,
			created_at   datetime             NOT NULL,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY page_id (page_id),
			KEY referrer_type (referrer_type),
			KEY created_at (created_at)
			) {$charset_collate}"
		);
	}

	/**
	 * Create outbound clicks table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_outbound_clicks_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_outbound_clicks (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			session_id   varchar(64)          NOT NULL,
			page_id      int(8)      UNSIGNED NOT NULL,
			source_url   text                 NOT NULL,
			target_url   text                 NOT NULL,
			click_type   varchar(20)          DEFAULT 'external',
			element_tag  varchar(50)          DEFAULT NULL,
			element_id   varchar(100)         DEFAULT NULL,
			element_class varchar(200)        DEFAULT NULL,
			element_text varchar(500)         DEFAULT NULL,
			x            mediumint(5) UNSIGNED DEFAULT NULL,
			y            mediumint(7) UNSIGNED DEFAULT NULL,
			created_at   datetime             NOT NULL,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY page_id (page_id),
			KEY click_type (click_type),
			KEY created_at (created_at)
			) {$charset_collate}"
		);
	}

	/**
	 * Create bot visits table
	 *
	 * @param string $charset_collate Database charset collation.
	 */
	private function create_bot_visits_table( $charset_collate ) {
		global $wpdb;

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}optibehavior_bot_visits (
			id           bigint(20)  UNSIGNED NOT NULL AUTO_INCREMENT,
			bot_type     varchar(50)          NOT NULL,
			user_agent   text                 NOT NULL,
			ip           varchar(45)          DEFAULT NULL,
			visited_url  text                 NOT NULL,
			referrer     text                 DEFAULT NULL,
			visit_time   datetime             NOT NULL,
			PRIMARY KEY  (id),
			KEY bot_type (bot_type),
			KEY visit_time (visit_time),
			KEY ip (ip)
			) {$charset_collate}"
		);
	}

	/**
	 * Clean up invalid click data
	 */
	private function cleanup_invalid_data() {
		global $wpdb;
		
		$wpdb->query( $wpdb->prepare( 
			"DELETE FROM {$wpdb->prefix}optibehavior_events WHERE event IN (%d, %d) AND ( x < 1 AND y < 1 )", 
			Opti_Behavior_Heatmap_Core::CLICK_PC, 
			Opti_Behavior_Heatmap_Core::CLICK_MOBILE 
		) );
	}

	/**
	 * Setup daily cron job
	 */
	private function setup_daily_cron() {
		$tz  = $this->wp_timezone();
		$now = new DateTime( 'now', $tz );
		$am4 = new DateTime( 'T0400', $tz );
		if ( $am4 < $now ) {
			$am4->add( new DateInterval( 'P1D' ) );
		}
		$am4 = $am4->getTimestamp();

		$next = wp_next_scheduled( 'opti_behavior_heatmap_cron_daily' );
		if ( ! $next ) {
			wp_schedule_event( $am4, 'daily', 'opti_behavior_heatmap_cron_daily' );
		} elseif ( $next < $am4 || $am4 + 3600 < $next ) {
			wp_clear_scheduled_hook( 'opti_behavior_heatmap_cron_daily' );
			wp_schedule_event( $am4, 'daily', 'opti_behavior_heatmap_cron_daily' );
		}
	}

	/**
	 * Get WordPress timezone
	 *
	 * @return DateTimeZone
	 */
	private function wp_timezone() {
		if ( function_exists( 'wp_timezone' ) ) {
			return wp_timezone();
		}

		// Polyfill for wp_timezone() function
		$timezone_string = get_option( 'timezone_string' );

		if ( $timezone_string ) {
			return new DateTimeZone( $timezone_string );
		}

		$offset  = (float) get_option( 'gmt_offset' );
		$hours   = (int) $offset;
		$minutes = ( $offset - $hours );

		$sign      = ( $offset < 0 ) ? '-' : '+';
		$abs_hour  = abs( $hours );
		$abs_mins  = abs( $minutes * 60 );
		$tz_offset = sprintf( '%s%02d:%02d', $sign, $abs_hour, $abs_mins );

		return new DateTimeZone( $tz_offset );
	}

	/**
	 * Update URL2 field for existing pages
	 */
	public function update_url2() {
		global $wpdb;

		$options = $this->core->get_options();
		$query_filter = $this->make_url_filter( true );
		$fragment_filter = $options['keep_url_hash'];

		$pages = $wpdb->get_results( "SELECT id, url FROM {$wpdb->prefix}optibehavior_pages WHERE url2 = ''" );

		foreach ( $pages as $page ) {
			$url2 = $this->rebuild_url( $page->url, $query_filter, $fragment_filter );
			$wpdb->update(
				"{$wpdb->prefix}optibehavior_pages",
				array( 'url2' => $url2 ),
				array( 'id' => $page->id ),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Rebuild ALL URL2 fields (used when settings change)
	 */
	public function rebuild_all_url2() {
		global $wpdb;

		$options = $this->core->get_options();
		$query_filter = $this->make_url_filter( true );
		$fragment_filter = $options['keep_url_hash'];

		// Get ALL pages, not just empty url2
		$pages = $wpdb->get_results( "SELECT id, url FROM {$wpdb->prefix}optibehavior_pages" );

		foreach ( $pages as $page ) {
			$url2 = $this->rebuild_url( $page->url, $query_filter, $fragment_filter );
			$wpdb->update(
				"{$wpdb->prefix}optibehavior_pages",
				array( 'url2' => $url2 ),
				array( 'id' => $page->id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		return count( $pages );
	}

	/**
	 * Make URL filter for query parameters
	 *
	 * @param bool $use_options Whether to use current options.
	 * @return array|null
	 */
	public function make_url_filter( $use_options = false ) {
		$options = $this->core->get_options();

		if ( $use_options ) {
			$keep_url_query = isset( $options['keep_url_query'] ) ? $options['keep_url_query'] : false;
			$include = isset( $options['url_query_include'] ) && is_array( $options['url_query_include'] ) ? $options['url_query_include'] : array();
			$exclude = isset( $options['url_query_exclude'] ) && is_array( $options['url_query_exclude'] ) ? $options['url_query_exclude'] : array();
		} else {
			$keep_url_query = false;
			$include = array();
			$exclude = array();
		}

		global $wp;
		$wp_public_query_vars = $wp->public_query_vars;

		// Handle case where $wp->public_query_vars is null (during plugin activation)
		if ( ! is_array( $wp_public_query_vars ) ) {
			$wp_public_query_vars = array();
		}

		// Build initial filter according to "keep_url_query" option
		if ( $keep_url_query ) {
			$filter = array_merge( $wp_public_query_vars, $exclude );
		} else {
			$filter = array_diff( $wp_public_query_vars, $include );
		}

		// Always strip debug/marketing params from canonical URL (url2)
		$always_strip = array(
			'opti_behavior_debug',
			'utm_source','utm_medium','utm_campaign','utm_term','utm_content',
			'gclid','fbclid','msclkid','mc_cid','mc_eid','ref',
			'elementor-preview','ver','preview','preview_id','preview_nonce' // Strip preview/version params
		);
		$filter = array_values( array_unique( array_merge( $filter, $always_strip ) ) );

		return $filter;
	}

	/**
	 * Rebuild URL with filters
	 *
	 * @param string     $url Original URL.
	 * @param array|null $query_filter Query parameter filter.
	 * @param bool       $fragment_filter Fragment filter.
	 * @return string
	 */
	public function rebuild_url( $url, $query_filter = null, $fragment_filter = null ) {
		$parsed = wp_parse_url( $url );

		if ( ! $parsed ) {
			return $url;
		}

		$result = '';

		// Scheme and host
		if ( isset( $parsed['scheme'] ) ) {
			$result .= $parsed['scheme'] . '://';
		}
		if ( isset( $parsed['host'] ) ) {
			$result .= $parsed['host'];
		}
		if ( isset( $parsed['port'] ) ) {
			$result .= ':' . $parsed['port'];
		}
		if ( isset( $parsed['path'] ) ) {
			$result .= $parsed['path'];
		}

		// Query parameters
		if ( isset( $parsed['query'] ) && null !== $query_filter ) {
			parse_str( $parsed['query'], $query_params );
			$filtered_params = array();

			foreach ( $query_params as $key => $value ) {
				if ( ! in_array( $key, $query_filter, true ) ) {
					$filtered_params[ $key ] = $value;
				}
			}

			if ( ! empty( $filtered_params ) ) {
				$result .= '?' . http_build_query( $filtered_params );
			}
		} elseif ( isset( $parsed['query'] ) ) {
			$result .= '?' . $parsed['query'];
		}

		// Fragment
		if ( isset( $parsed['fragment'] ) && $fragment_filter ) {
			$result .= '#' . $parsed['fragment'];
		}

		return $result;
	}

	/**
	 * Delete old data based on retention period
	 *
	 * @param int $months Number of months to retain.
	 */
	public function delete_old_data( $months = 1 ) {
		global $wpdb;

		$date = new DateTime();
		$date->sub( new DateInterval( "P{$months}M" ) );
		$cutoff = $date->format( 'Y-m-d H:i:s' );

		// Delete old events
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_events WHERE insert_at < %s",
			$cutoff
		) );

		// Delete old sessions
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_sessions WHERE start_time < %s",
			$cutoff
		) );

		// Delete old pageviews
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_pageviews WHERE view_time < %s",
			$cutoff
		) );

		// Delete old recordings
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_recordings WHERE start_time < %s",
			$cutoff
		) );

		// Delete old referrers
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_referrers WHERE created_at < %s",
			$cutoff
		) );

		// Delete old outbound clicks
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_outbound_clicks WHERE created_at < %s",
			$cutoff
		) );
	}

	/**
	 * Clean up orphaned pages
	 */
	public function cleanup_pages() {
		global $wpdb;

		$wpdb->query(
			"DELETE p FROM {$wpdb->prefix}optibehavior_pages p
			LEFT JOIN {$wpdb->prefix}optibehavior_events e ON p.id = e.page_id2
			WHERE e.page_id2 IS NULL"
		);
	}

	/**
	 * Delete all heatmap data
	 */
	public function delete_all() {
		global $wpdb;

		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_events" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_pages" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_sessions" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_visitors" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_pageviews" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_recordings" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_referrers" );
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}optibehavior_outbound_clicks" );
	}

	/**
	 * Delete specific page data
	 *
	 * @param array $page_ids Array of page IDs to delete.
	 */
	public function delete_data( $page_ids ) {
		global $wpdb;

		if ( empty( $page_ids ) ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $page_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safe: $placeholders is a string of %d placeholders. Actual values passed via spread operator.
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_events WHERE page_id2 IN ({$placeholders})",
			...$page_ids
		) );

		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->prefix}optibehavior_pages WHERE id IN ({$placeholders})",
			...$page_ids
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
	}

	/**
	 * Validate options
	 *
	 * @param array $new_options New options.
	 * @param array $old_options Old options.
	 * @return array
	 */
	public function validate_options( $new_options, $old_options = null ) {
		// Add validation logic here
		return $new_options;
	}
}
