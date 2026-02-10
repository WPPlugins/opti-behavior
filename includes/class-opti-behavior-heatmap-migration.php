<?php
/**
 * Heatmap Data Migration Class
 *
 * Migrates existing heatmap data to the optimized file-based storage system.
 * Handles both Free version (events table) and Pro version (session recordings).
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opti_Behavior_Heatmap_Migration
 *
 * Handles migration of existing heatmap data to the new storage system.
 *
 * @since 1.0.0
 */
class Opti_Behavior_Heatmap_Migration {

	/**
	 * Batch size for migration
	 *
	 * @var int
	 */
	private $batch_size = 100;

	/**
	 * Storage instance
	 *
	 * @var Opti_Behavior_Heatmap_Storage
	 */
	private $storage;

	/**
	 * Constructor
	 */
	public function __construct() {
		if ( class_exists( 'Opti_Behavior_Heatmap_Storage' ) ) {
			$this->storage = Opti_Behavior_Heatmap_Storage::get_instance();
		}
	}

	/**
	 * Check if migration is needed
	 *
	 * @return bool True if migration is needed.
	 */
	public function needs_migration() {
		// Check if migration has been completed
		$migration_complete = get_option( 'opti_behavior_heatmap_migration_complete', false );
		if ( $migration_complete ) {
			return false;
		}

		// Check if there is data to migrate
		global $wpdb;

		// Check events table for Free version
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration: checking for existing data.
		$has_events = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events WHERE event IN (16, 17)" );

		// Check recordings for Pro version
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration: checking for existing data.
		$has_recordings = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_recordings" );

		return ( $has_events > 0 || $has_recordings > 0 );
	}

	/**
	 * Get migration status
	 *
	 * @return array Migration status.
	 */
	public function get_status() {
		$status = get_option( 'opti_behavior_heatmap_migration_status', array(
			'started'            => false,
			'completed'          => false,
			'events_total'       => 0,
			'events_migrated'    => 0,
			'recordings_total'   => 0,
			'recordings_migrated' => 0,
			'last_error'         => '',
			'last_updated'       => '',
		) );

		return $status;
	}

	/**
	 * Update migration status
	 *
	 * @param array $updates Status updates.
	 */
	private function update_status( $updates ) {
		$status = $this->get_status();
		$status = array_merge( $status, $updates );
		$status['last_updated'] = current_time( 'mysql' );
		update_option( 'opti_behavior_heatmap_migration_status', $status );
	}

	/**
	 * Start migration process
	 *
	 * @return array Result with status.
	 */
	public function start_migration() {
		if ( ! $this->storage ) {
			return array(
				'success' => false,
				'message' => 'Heatmap storage not available',
			);
		}

		global $wpdb;

		// Count total items to migrate
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration: counting data to migrate.
		$events_total = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_events WHERE event IN (16, 17)" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration: counting data to migrate.
		$recordings_total = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}optibehavior_recordings" );

		$this->update_status( array(
			'started'            => true,
			'completed'          => false,
			'events_total'       => (int) $events_total,
			'events_migrated'    => 0,
			'recordings_total'   => (int) $recordings_total,
			'recordings_migrated' => 0,
		) );

		// Schedule background migration via WP Cron
		if ( ! wp_next_scheduled( 'opti_behavior_heatmap_migration_batch' ) ) {
			wp_schedule_single_event( time() + 5, 'opti_behavior_heatmap_migration_batch' );
		}

		return array(
			'success'          => true,
			'message'          => 'Migration started',
			'events_total'     => $events_total,
			'recordings_total' => $recordings_total,
		);
	}

	/**
	 * Process a batch of migration
	 *
	 * @return array Result with status.
	 */
	public function process_batch() {
		if ( ! $this->storage ) {
			return array(
				'success' => false,
				'message' => 'Heatmap storage not available',
			);
		}

		$status = $this->get_status();

		// First migrate events (Free version)
		if ( $status['events_migrated'] < $status['events_total'] ) {
			$result = $this->migrate_events_batch();
			if ( ! $result['success'] ) {
				$this->update_status( array( 'last_error' => $result['message'] ) );
			}

			// Schedule next batch if more to process
			if ( $status['events_migrated'] + $result['processed'] < $status['events_total'] ) {
				wp_schedule_single_event( time() + 1, 'opti_behavior_heatmap_migration_batch' );
			} elseif ( $status['recordings_total'] > 0 ) {
				// Move to recordings migration
				wp_schedule_single_event( time() + 1, 'opti_behavior_heatmap_migration_batch' );
			} else {
				// All done
				$this->complete_migration();
			}

			return $result;
		}

		// Then migrate recordings (Pro version)
		if ( $status['recordings_migrated'] < $status['recordings_total'] ) {
			$result = $this->migrate_recordings_batch();
			if ( ! $result['success'] ) {
				$this->update_status( array( 'last_error' => $result['message'] ) );
			}

			// Schedule next batch if more to process
			if ( $status['recordings_migrated'] + $result['processed'] < $status['recordings_total'] ) {
				wp_schedule_single_event( time() + 1, 'opti_behavior_heatmap_migration_batch' );
			} else {
				// All done
				$this->complete_migration();
			}

			return $result;
		}

		// Nothing more to migrate
		$this->complete_migration();
		return array(
			'success'  => true,
			'message'  => 'Migration complete',
			'complete' => true,
		);
	}

	/**
	 * Migrate a batch of events from the events table
	 *
	 * @return array Result with processed count.
	 */
	private function migrate_events_batch() {
		global $wpdb;

		$status = $this->get_status();
		$offset = $status['events_migrated'];

		// Get batch of click events grouped by page and session
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix; migration queries.
		$events = $wpdb->get_results( $wpdb->prepare(
			"SELECT e.*, p.url, p.title, v.country, v.browser, v.device_type
			FROM {$wpdb->prefix}optibehavior_events e
			LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON e.page_id2 = p.id
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON e.session_id = v.id
			WHERE e.event IN (16, 17)
			ORDER BY e.page_id2, e.session_id
			LIMIT %d OFFSET %d",
			$this->batch_size,
			$offset
		) );

		if ( empty( $events ) ) {
			return array(
				'success'   => true,
				'processed' => 0,
				'message'   => 'No more events to migrate',
			);
		}

		$processed = 0;
		$grouped = array();

		// Group events by page and session
		foreach ( $events as $event ) {
			$key = $event->page_id2 . '_' . $event->session_id;
			if ( ! isset( $grouped[ $key ] ) ) {
				$grouped[ $key ] = array(
					'page_id'     => $event->page_id2,
					'url'         => $event->url,
					'session_id'  => $event->session_id,
					'device_type' => $event->event == 16 ? 'desktop' : 'mobile',
					'browser'     => $event->browser ?: 'Other',
					'country'     => $event->country ?: 'XX',
					'events'      => array(),
				);
			}

			$grouped[ $key ]['events'][] = array(
				'x'     => (int) $event->x,
				'y'     => (int) $event->y,
				'vw'    => (int) $event->width,
				'vh'    => (int) $event->height,
				't'     => strtotime( $event->insert_at ) * 1000,
				'value' => 1,
			);

			$processed++;
		}

		// Save grouped events to heatmap storage
		foreach ( $grouped as $group ) {
			if ( empty( $group['url'] ) || empty( $group['events'] ) ) {
				continue;
			}

			$url_hash = $this->storage->get_url_hash( $group['url'] );

			$metadata = array(
				'page_id'     => $group['page_id'],
				'url'         => $group['url'],
				'session_id'  => $group['session_id'],
				'timestamp'   => time(),
				'device_type' => $group['device_type'],
				'browser'     => $group['browser'],
				'country'     => $group['country'],
				'viewport'    => array(
					'width'  => ! empty( $group['events'][0]['vw'] ) ? $group['events'][0]['vw'] : 1920,
					'height' => ! empty( $group['events'][0]['vh'] ) ? $group['events'][0]['vh'] : 1080,
				),
			);

			$this->storage->save_heatmap_data( $url_hash, 'clicks', $group['session_id'], $group['events'], $metadata );
		}

		$this->update_status( array(
			'events_migrated' => $offset + $processed,
		) );

		return array(
			'success'   => true,
			'processed' => $processed,
			'message'   => "Migrated $processed events",
		);
	}

	/**
	 * Migrate a batch of recordings (Pro version)
	 *
	 * @return array Result with processed count.
	 */
	private function migrate_recordings_batch() {
		global $wpdb;

		// Check if Pro classes are available
		if ( ! class_exists( 'Opti_Behavior_Heatmap_File_Storage' ) ) {
			return array(
				'success'   => true,
				'processed' => 0,
				'message'   => 'Pro version not active, skipping recordings migration',
			);
		}

		$status = $this->get_status();
		$offset = $status['recordings_migrated'];

		// Get batch of recordings
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from $wpdb->prefix; migration queries.
		$recordings = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.*, p.url, p.title, v.country, v.browser, v.device_type
			FROM {$wpdb->prefix}optibehavior_recordings r
			LEFT JOIN {$wpdb->prefix}optibehavior_pages p ON r.page_id = p.id
			LEFT JOIN {$wpdb->prefix}optibehavior_sessions s ON r.session_id = s.id
			LEFT JOIN {$wpdb->prefix}optibehavior_visitors v ON s.visitor_id = v.id
			LIMIT %d OFFSET %d",
			$this->batch_size,
			$offset
		) );

		if ( empty( $recordings ) ) {
			return array(
				'success'   => true,
				'processed' => 0,
				'message'   => 'No more recordings to migrate',
			);
		}

		$processed = 0;
		$file_storage = new Opti_Behavior_Heatmap_File_Storage();

		foreach ( $recordings as $recording ) {
			$processed++;

			// Skip if no file path
			if ( empty( $recording->file_path ) ) {
				continue;
			}

			// Read recording data
			$recording_data = $file_storage->read_recording( $recording->file_path );
			if ( ! $recording_data || empty( $recording_data['events'] ) ) {
				continue;
			}

			// Extract heatmap data from events
			$heatmap_data = $this->extract_heatmap_from_events( $recording_data['events'] );

			if ( empty( $heatmap_data['clicks'] ) && empty( $heatmap_data['moves'] ) && empty( $heatmap_data['scrolls'] ) ) {
				continue;
			}

			// Get URL hash
			$url_hash = $this->storage->get_url_hash( $recording->url );

			// Prepare metadata
			$device_type = $recording->device_type ?: 'desktop';
			$metadata = array(
				'page_id'     => $recording->page_id,
				'url'         => $recording->url,
				'session_id'  => $recording->session_id,
				'timestamp'   => strtotime( $recording->start_time ),
				'device_type' => $device_type,
				'browser'     => $recording->browser ?: 'Other',
				'country'     => $recording->country ?: 'XX',
				'viewport'    => array(
					'width'  => isset( $recording_data['screen_width'] ) ? $recording_data['screen_width'] : 1920,
					'height' => isset( $recording_data['screen_height'] ) ? $recording_data['screen_height'] : 1080,
				),
			);

			// Save clicks
			if ( ! empty( $heatmap_data['clicks'] ) ) {
				$this->storage->save_heatmap_data( $url_hash, 'clicks', $recording->session_id, $heatmap_data['clicks'], $metadata );
			}

			// Save moves
			if ( ! empty( $heatmap_data['moves'] ) ) {
				$this->storage->save_heatmap_data( $url_hash, 'moves', $recording->session_id, $heatmap_data['moves'], $metadata );
			}

			// Save scrolls
			if ( ! empty( $heatmap_data['scrolls'] ) ) {
				$this->storage->save_heatmap_data( $url_hash, 'scrolls', $recording->session_id, $heatmap_data['scrolls'], $metadata );
			}
		}

		$this->update_status( array(
			'recordings_migrated' => $offset + $processed,
		) );

		return array(
			'success'   => true,
			'processed' => $processed,
			'message'   => "Migrated $processed recordings",
		);
	}

	/**
	 * Extract heatmap data from rrweb events
	 *
	 * IMPORTANT: rrweb stores mouse coordinates as viewport coordinates (clientX/clientY).
	 * We need to convert these to document coordinates (pageX/pageY) by tracking scroll position.
	 * This ensures move heatmaps display at the correct position on scrolled pages.
	 *
	 * @param array $events Array of rrweb events.
	 * @return array Extracted clicks, moves, scrolls.
	 */
	private function extract_heatmap_from_events( $events ) {
		$clicks = array();
		$moves = array();
		$scrolls = array();

		if ( ! is_array( $events ) ) {
			return array(
				'clicks'  => $clicks,
				'moves'   => $moves,
				'scrolls' => $scrolls,
			);
		}

		// CRITICAL: Sort events by timestamp FIRST
		// rrweb events may not be in chronological order in the array
		// We need scroll events to be processed BEFORE mouse events that happen after them
		usort( $events, function( $a, $b ) {
			$ts_a = isset( $a['timestamp'] ) ? (int) $a['timestamp'] : 0;
			$ts_b = isset( $b['timestamp'] ) ? (int) $b['timestamp'] : 0;
			return $ts_a - $ts_b;
		} );

		// Track current scroll position to convert viewport coords to document coords
		// rrweb stores clientX/clientY (viewport-relative)
		// We need pageX/pageY (document-relative): pageX = clientX + scrollX
		$current_scroll_x = 0;
		$current_scroll_y = 0;

		foreach ( $events as $event ) {
			if ( ! isset( $event['type'] ) ) {
				continue;
			}

			// Type 3 = IncrementalSnapshot
			if ( $event['type'] === 3 && isset( $event['data'] ) ) {
				$data = $event['data'];
				$source = isset( $data['source'] ) ? $data['source'] : -1;
				$timestamp = isset( $event['timestamp'] ) ? $event['timestamp'] : 0;

				// Source 3 = Scroll - MUST be processed first to update scroll position
				// before processing mouse events that occurred after this scroll
				if ( $source === 3 && isset( $data['x'] ) && isset( $data['y'] ) ) {
					$current_scroll_x = (int) $data['x'];
					$current_scroll_y = (int) $data['y'];

					$scrolls[] = array(
						'x'     => $current_scroll_x,
						'y'     => $current_scroll_y,
						't'     => $timestamp,
						'value' => 1,
					);
				}

				// Source 2 = MouseInteraction, Type 2 = Click
				// Convert viewport coordinates to document coordinates
				if ( $source === 2 && isset( $data['type'] ) && $data['type'] === 2 ) {
					$clicks[] = array(
						'x'     => ( isset( $data['x'] ) ? (int) $data['x'] : 0 ) + $current_scroll_x,
						'y'     => ( isset( $data['y'] ) ? (int) $data['y'] : 0 ) + $current_scroll_y,
						't'     => $timestamp,
						'value' => 1,
					);
				}

				// Source 1 = MouseMove
				// CRITICAL: Convert viewport coordinates to document coordinates
				if ( $source === 1 && isset( $data['positions'] ) && is_array( $data['positions'] ) ) {
					foreach ( $data['positions'] as $pos ) {
						$moves[] = array(
							'x'     => ( isset( $pos['x'] ) ? (int) $pos['x'] : 0 ) + $current_scroll_x,
							'y'     => ( isset( $pos['y'] ) ? (int) $pos['y'] : 0 ) + $current_scroll_y,
							't'     => isset( $pos['timeOffset'] ) ? $timestamp + $pos['timeOffset'] : $timestamp,
							'value' => 1,
						);
					}
				}
			}

			// Type 5 = Custom events (click_metadata)
			// These already contain document coordinates (pageX/pageY) from the frontend
			if ( $event['type'] === 5 && isset( $event['data']['tag'] ) && $event['data']['tag'] === 'click_metadata' ) {
				$payload = isset( $event['data']['payload'] ) ? $event['data']['payload'] : array();
				$clicks[] = array(
					'x'     => isset( $payload['x'] ) ? (int) $payload['x'] : 0,
					'y'     => isset( $payload['y'] ) ? (int) $payload['y'] : 0,
					't'     => isset( $event['timestamp'] ) ? $event['timestamp'] : 0,
					'value' => 1,
				);
			}
		}

		return array(
			'clicks'  => $clicks,
			'moves'   => $moves,
			'scrolls' => $scrolls,
		);
	}

	/**
	 * Mark migration as complete
	 */
	private function complete_migration() {
		$this->update_status( array(
			'completed' => true,
		) );

		update_option( 'opti_behavior_heatmap_migration_complete', true );

		// Clear the scheduled event
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_migration_batch' );
	}

	/**
	 * Reset migration status (for re-running migration)
	 */
	public function reset_migration() {
		delete_option( 'opti_behavior_heatmap_migration_status' );
		delete_option( 'opti_behavior_heatmap_migration_complete' );
		wp_clear_scheduled_hook( 'opti_behavior_heatmap_migration_batch' );
	}

	/**
	 * Register cron hook
	 */
	public static function register_cron() {
		add_action( 'opti_behavior_heatmap_migration_batch', array( __CLASS__, 'run_cron_batch' ) );
	}

	/**
	 * Run migration batch from cron
	 */
	public static function run_cron_batch() {
		$migration = new self();
		$migration->process_batch();
	}
}

// Register cron hook
Opti_Behavior_Heatmap_Migration::register_cron();
