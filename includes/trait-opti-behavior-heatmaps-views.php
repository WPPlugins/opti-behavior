<?php
/**
 * Heatmaps Views Trait
 *
 * Provides rendering methods for heatmaps page.
 *
 * @package Opti_Behavior
 * @copyright 2025 OptiUser
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Opti_Behavior_Heatmaps_Views_Trait' ) ) {
	/**
	 * Heatmaps Views Trait
	 *
	 * Provides methods for rendering heatmaps page components.
	 *
	 * @since 1.0.0
	 */
	trait Opti_Behavior_Heatmaps_Views_Trait {

		/**
		 * Render heatmaps page header.
		 *
		 * @since 1.0.0
		 */
		private function render_heatmaps_header() {
			?>
			<div class="heatmaps-header">
				<div class="heatmaps-title-section">
					<h1 class="heatmaps-title"><i data-lucide="flame"></i> <?php esc_html_e( 'Heatmaps', 'opti-behavior' ); ?></h1>
					<div class="heatmaps-subtitle">
						<span class="subtitle-text"><?php esc_html_e( 'View and analyze user interaction heatmaps', 'opti-behavior' ); ?></span>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Render heatmaps statistics section.
		 *
		 * @since 1.0.0
		 */
		private function render_heatmaps_stats() {
			$stats = $this->get_heatmap_statistics();
			?>
			<div class="heatmaps-stats">
				<div class="stats-grid">
					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="flame"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( $stats['total_heatmaps'] ); ?></div>
							<div class="stat-label"><?php esc_html_e( 'Total Heatmaps', 'opti-behavior' ); ?></div>
							<div class="stat-change positive">+<?php echo esc_html( $stats['heatmaps_growth'] ); ?>% <?php esc_html_e( 'this week', 'opti-behavior' ); ?></div>
						</div>
					</div>

					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="mouse-pointer-click"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( number_format( $stats['total_clicks'] ) ); ?></div>
							<div class="stat-label"><?php esc_html_e( 'Total Clicks', 'opti-behavior' ); ?></div>
							<div class="stat-change positive">+<?php echo esc_html( $stats['clicks_growth'] ); ?>% <?php esc_html_e( 'vs last period', 'opti-behavior' ); ?></div>
						</div>
					</div>

					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="smartphone"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( $stats['mobile_percentage'] ); ?>%</div>
							<div class="stat-label"><?php esc_html_e( 'Mobile Traffic', 'opti-behavior' ); ?></div>
							<div class="stat-change neutral"><?php echo esc_html( $stats['mobile_change'] ); ?>% <?php esc_html_e( 'mobile vs desktop', 'opti-behavior' ); ?></div>
						</div>
					</div>

					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="clock"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( $stats['avg_time'] ); ?>s</div>
							<div class="stat-label"><?php esc_html_e( 'Avg. Time on Page', 'opti-behavior' ); ?></div>
							<div class="stat-change positive">+<?php echo esc_html( $stats['time_improvement'] ); ?>% <?php esc_html_e( 'improvement', 'opti-behavior' ); ?></div>
						</div>
					</div>

					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="target"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( $stats['hottest_page_clicks'] ); ?></div>
							<div class="stat-label"><?php esc_html_e( 'Hottest Page', 'opti-behavior' ); ?></div>
							<div class="stat-change neutral"><?php echo esc_html( $stats['hottest_page_name'] ); ?></div>
						</div>
					</div>

					<div class="stat-card">
						<div class="stat-icon"><i data-lucide="bar-chart-3"></i></div>
						<div class="stat-content">
							<div class="stat-number"><?php echo esc_html( $stats['conversion_rate'] ); ?>%</div>
							<div class="stat-label"><?php esc_html_e( 'Click-through Rate', 'opti-behavior' ); ?></div>
							<div class="stat-change positive">+<?php echo esc_html( $stats['ctr_improvement'] ); ?>% <?php esc_html_e( 'this month', 'opti-behavior' ); ?></div>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Render heatmaps content section.
		 *
		 * @since 1.0.0
		 */
		private function render_heatmaps_content() {
			?>
			<div class="heatmaps-content">
				<div class="heatmaps-panel">
					<div class="panel-header">
						<h3 class="panel-title">
							<i data-lucide="folder-open"></i>
							<?php esc_html_e( 'Available Heatmaps', 'opti-behavior' ); ?>
						</h3>
					</div>

					<?php $this->render_simplified_heatmap_table(); ?>
				</div>
			</div>
			<?php
		}
	}
}

