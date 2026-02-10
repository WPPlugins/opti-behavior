<?php
/**
 * Sessions Views Trait
 *
 * Provides rendering methods for sessions page.
 *
 * @package Opti_Behavior
 * @copyright 2025 OptiUser
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Opti_Behavior_Sessions_Views_Trait' ) ) {
	/**
	 * Sessions Views Trait
	 *
	 * Provides methods for rendering session recordings page components.
	 *
	 * @since 1.0.0
	 */
	trait Opti_Behavior_Sessions_Views_Trait {

		/**
		 * Render sessions page header.
		 *
		 * @since 1.0.0
		 */
		private function render_sessions_header() {
			$current_date = gmdate( 'm/d/Y' );
			$tooltips = opti_behavior_get_sessions_tooltips();
			?>
			<div class="sessions-header">
				<div class="sessions-title-section">
					<h1 class="sessions-title"><?php esc_html_e( 'Session Recordings', 'opti-behavior' ); ?><?php opti_behavior_tooltip_e( $tooltips['sessions_list']['title'], $tooltips['sessions_list']['content'], $tooltips['sessions_list']['simple'], '', array( 'position' => 'bottom' ) ); ?></h1>
					<div class="sessions-notification">
						<span class="notification-icon">📹</span>
						<span class="notification-text">
							<strong><?php esc_html_e( 'Recordings (incl. Alarming Behavior) Remaining:', 'opti-behavior' ); ?></strong>
							<span class="notification-link"><?php esc_html_e( 'Click for details', 'opti-behavior' ); ?></span>
						</span>
					</div>
				</div>
				<div class="sessions-controls">
					<div class="control-group">
						<button class="btn-toggle active" id="sessions-active-toggle">
							<span class="toggle-icon">⚫</span>
							<?php esc_html_e( 'Active', 'opti-behavior' ); ?>
						</button>
						<button class="btn-refresh" id="sessions-refresh">
							<span class="refresh-icon"><i data-lucide="refresh-cw"></i></span>
						</button>
					</div>
					<div class="install-info">
						<span class="install-icon">📅</span>
						<span class="install-text"><?php esc_html_e( 'Install Date → Today', 'opti-behavior' ); ?></span>
						<span class="install-date"><?php echo esc_html( $current_date ); ?></span>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Render sessions page content.
		 *
		 * @since 1.0.0
		 */
		private function render_sessions_content() {
			?>
			<div class="sessions-content">
				<div class="sessions-overview">
					<div class="overview-header">
						<span class="overview-icon"><i data-lucide="bar-chart-3"></i></span>
						<h3 class="overview-title"><?php esc_html_e( 'Session Recordings Overview', 'opti-behavior' ); ?></h3>
					</div>

					<div class="sessions-table-controls">
						<div class="table-controls-left">
							<select class="select-dropdown" id="bulk-select">
								<option value=""><?php esc_html_e( 'Select ∨', 'opti-behavior' ); ?></option>
								<option value="all"><?php esc_html_e( 'Select All', 'opti-behavior' ); ?></option>
								<option value="none"><?php esc_html_e( 'Select None', 'opti-behavior' ); ?></option>
							</select>
						</div>
						<div class="table-controls-right">
							<div class="entries-info">
								<span class="entries-icon">📋</span>
								<span class="entries-text"><?php esc_html_e( 'Shown Entries', 'opti-behavior' ); ?></span>
								<span class="entries-count">1-12/260</span>
							</div>
							<div class="pagination-controls">
								<button class="pagination-btn" disabled>‹</button>
								<span class="pagination-current">1</span>
								<button class="pagination-btn">›</button>
							</div>
							<button class="settings-btn"><i data-lucide="settings"></i></button>
						</div>
					</div>

					<?php $this->render_sessions_table(); ?>
				</div>
			</div>
			<?php
		}

		/**
		 * Render sessions table.
		 *
		 * @since 1.0.0
		 */
		private function render_sessions_table() {
			$sessions = $this->get_sample_sessions_data();
			?>
			<div class="sessions-table-container">
				<table class="sessions-table">
					<thead>
						<tr>
							<th class="col-select">
								<input type="checkbox" id="select-all-sessions">
							</th>
							<th class="col-recording"><?php esc_html_e( 'Recording ID & Date', 'opti-behavior' ); ?></th>
							<th class="col-duration"><?php esc_html_e( 'Duration (mm:ss)', 'opti-behavior' ); ?></th>
							<th class="col-alarming"><?php esc_html_e( 'Alarming Be...', 'opti-behavior' ); ?></th>
							<th class="col-pages"><?php esc_html_e( 'Visited Pages', 'opti-behavior' ); ?></th>
							<th class="col-visitor"><?php esc_html_e( 'Visitor Details', 'opti-behavior' ); ?></th>
							<th class="col-referrer"><?php esc_html_e( 'Referrer', 'opti-behavior' ); ?></th>
							<th class="col-details"><?php esc_html_e( 'Recording Details', 'opti-behavior' ); ?></th>
							<th class="col-actions"><?php esc_html_e( 'Actions', 'opti-behavior' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sessions as $session ) : ?>
						<tr class="session-row">
							<td class="col-select">
								<input type="checkbox" class="session-checkbox" value="<?php echo esc_attr( $session['id'] ); ?>">
							</td>
							<td class="col-recording">
								<div class="recording-info">
									<span class="recording-icon">📹</span>
									<div class="recording-details">
										<div class="recording-id"><?php echo esc_html( $session['id'] ); ?></div>
										<div class="recording-date"><?php echo esc_html( $session['date'] ); ?></div>
									</div>
								</div>
							</td>
							<td class="col-duration">
								<span class="duration-time"><?php echo esc_html( $session['duration'] ); ?></span>
							</td>
							<td class="col-alarming">
								<div class="alarming-behavior">
									<span class="alarming-icon"><i data-lucide="alert-triangle"></i></span>
									<span class="alarming-count"><?php echo esc_html( $session['alarming_count'] ); ?></span>
								</div>
							</td>
							<td class="col-pages">
								<div class="visited-pages">
									<span class="pages-icon"><i data-lucide="file-text"></i></span>
									<span class="pages-count"><?php echo esc_html( $session['pages_count'] ); ?></span>
									<div class="pages-list">
										<?php foreach ( $session['pages'] as $page ) : ?>
											<div class="page-item">
												<span class="page-icon">🌐</span>
												<span class="page-url"><?php echo esc_html( $page ); ?></span>
											</div>
										<?php endforeach; ?>
									</div>
								</div>
							</td>
							<td class="col-visitor">
								<div class="visitor-info">
									<div class="visitor-status">
										<span class="visitor-type"><?php echo esc_html( $session['visitor_type'] ); ?></span>
										<span class="visitor-country"><?php echo esc_html( $session['country'] ); ?></span>
									</div>
									<div class="visitor-flag">
										<span class="flag-icon"><?php echo $session['flag']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</div>
								</div>
							</td>
							<td class="col-referrer">
								<div class="referrer-info">
									<span class="referrer-icon"><i data-lucide="link"></i></span>
									<span class="referrer-text"><?php echo esc_html( $session['referrer'] ); ?></span>
								</div>
							</td>
							<td class="col-details">
								<div class="recording-details-actions">
									<button class="details-btn" title="<?php esc_attr_e( 'View Details', 'opti-behavior' ); ?>">
										<span class="details-icon"><i data-lucide="bar-chart-3"></i></span>
									</button>
									<button class="download-btn" title="<?php esc_attr_e( 'Download', 'opti-behavior' ); ?>">
										<span class="download-icon">💾</span>
									</button>
									<button class="share-btn" title="<?php esc_attr_e( 'Share', 'opti-behavior' ); ?>">
										<span class="share-icon"><i data-lucide="link"></i></span>
									</button>
								</div>
							</td>
							<td class="col-actions">
								<div class="action-buttons">
									<button class="play-btn" title="<?php esc_attr_e( 'Play Recording', 'opti-behavior' ); ?>">
										<span class="play-icon">▶️</span>
									</button>
									<button class="more-btn" title="<?php esc_attr_e( 'More Options', 'opti-behavior' ); ?>">
										<span class="more-icon">⋯</span>
									</button>
								</div>
							</td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php
		}

		/**
		 * Get sample sessions data for display.
		 *
		 * @since 1.0.4
		 * @return array Sample sessions data.
		 */
		private function get_sample_sessions_data() {
			return array(
				array(
					'id'              => '6e7d6c5b4a39',
					'date'            => gmdate( 'Y-m-d H:i:s' ),
					'duration'        => '02:34',
					'alarming_count'  => '3',
					'pages_count'     => '5',
					'pages'           => array( '/home', '/products', '/cart', '/checkout', '/thank-you' ),
					'visitor_type'    => __( 'New Visitor', 'opti-behavior' ),
					'country'         => __( 'United States', 'opti-behavior' ),
					'flag'            => '🇺🇸',
					'referrer'        => 'Google',
				),
				array(
					'id'              => '5f6e5d4c3b28',
					'date'            => gmdate( 'Y-m-d H:i:s', strtotime( '-1 hour' ) ),
					'duration'        => '01:45',
					'alarming_count'  => '1',
					'pages_count'     => '3',
					'pages'           => array( '/home', '/about', '/contact' ),
					'visitor_type'    => __( 'Returning', 'opti-behavior' ),
					'country'         => __( 'Canada', 'opti-behavior' ),
					'flag'            => '🇨🇦',
					'referrer'        => __( 'Direct', 'opti-behavior' ),
				),
			);
		}
	}
}

