<?php
/**
 * Heatmaps View Helpers
 *
 * Procedural view helpers for rendering heatmaps page.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'opti_behavior_views_render_heatmaps' ) ) {
	/**
	 * Render heatmaps page wrapper.
	 *
	 * @since 1.0.0
	 * @param object $self Dashboard instance.
	 */
	function opti_behavior_views_render_heatmaps( $self ) {
		echo '<div class="wrap opti-behavior-heatmaps-modern">';
		$self->render_heatmaps_header();
		$self->render_heatmaps_stats();
		$self->render_heatmaps_content();
		echo '</div>';
	}
}

if ( ! function_exists( 'opti_behavior_views_render_heatmaps_header' ) ) {
	/**
	 * Render heatmaps page header with controls.
	 *
	 * @since 1.0.0
	 * @param object $self   Dashboard instance.
	 * @param string $preset Selected preset filter.
	 */
	function opti_behavior_views_render_heatmaps_header( $self, $preset ) {
		?>
		<div class="heatmaps-header">
			<div class="heatmaps-header-content">
				<div class="heatmaps-title-section">
					<div class="heatmaps-icon"><i data-lucide="flame"></i></div>
					<div class="heatmaps-title-text">
						<h1 class="heatmaps-title"><?php esc_html_e( 'Heatmaps', 'opti-behavior' ); ?></h1>
						<div class="heatmaps-subtitle"><?php esc_html_e( 'View and analyze user interaction heatmaps', 'opti-behavior' ); ?></div>
					</div>
				</div>
				<div class="heatmaps-controls">
					<select id="heatmaps-preset">
						<option value="popular" <?php selected( $preset, 'popular' ); ?>><?php esc_html_e( 'Popular', 'opti-behavior' ); ?></option>
						<option value="recent" <?php selected( $preset, 'recent' ); ?>><?php esc_html_e( 'Recent', 'opti-behavior' ); ?></option>
						<option value="top-bounce" <?php selected( $preset, 'top-bounce' ); ?>><?php esc_html_e( 'Top Bounce', 'opti-behavior' ); ?></option>
						<option value="top-engagement" <?php selected( $preset, 'top-engagement' ); ?>><?php esc_html_e( 'Top Engagement', 'opti-behavior' ); ?></option>
					</select>
					<button id="refresh-heatmaps" class="button"><?php esc_html_e( 'Refresh', 'opti-behavior' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'opti_behavior_views_render_heatmaps_stats' ) ) {
	/**
	 * Render heatmaps statistics cards.
	 *
	 * @since 1.0.0
	 * @param object $self  Dashboard instance.
	 * @param array  $stats Statistics data array.
	 */
	function opti_behavior_views_render_heatmaps_stats( $self, $stats ) {
		?>
		<div class="heatmaps-stats">
			<div class="stats-grid">
				<div class="stat-card">
					<div class="stat-icon">🔥</div>
					<div class="stat-content">
						<div class="stat-number"><?php echo esc_html( $stats['total_heatmaps'] ); ?></div>
						<div class="stat-label"><?php esc_html_e( 'Total Heatmaps', 'opti-behavior' ); ?></div>
						<div class="stat-change positive">+<?php echo esc_html( $stats['heatmaps_growth'] ); ?>% <?php esc_html_e( 'this week', 'opti-behavior' ); ?></div>
					</div>
				</div>
				<div class="stat-card">
					<div class="stat-icon">👆</div>
					<div class="stat-content">
						<div class="stat-number"><?php echo esc_html( $stats['total_clicks'] ); ?></div>
						<div class="stat-label"><?php esc_html_e( 'Total Clicks', 'opti-behavior' ); ?></div>
						<div class="stat-change positive">+<?php echo esc_html( $stats['clicks_growth'] ); ?>% <?php esc_html_e( 'this week', 'opti-behavior' ); ?></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'opti_behavior_views_render_heatmaps_content' ) ) {
	/**
	 * Render heatmaps table content.
	 *
	 * @since 1.0.0
	 * @param object $self  Dashboard instance.
	 * @param array  $table Table data array.
	 */
	function opti_behavior_views_render_heatmaps_content( $self, $table ) {
		$rows = $table['rows'] ?? array();
		?>
		<div class="heatmaps-content">
			<div class="optibehavior-table-wrap">
				<table class="widefat striped heatmaps-modern-table">
					<thead>
					<tr>
						<th><?php esc_html_e( 'Page', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'URL', 'opti-behavior' ); ?></th>
						<th class="column-numeric"><?php esc_html_e( 'Clicks', 'opti-behavior' ); ?></th>
						<th class="column-numeric"><?php esc_html_e( 'Views', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'opti-behavior' ); ?></th>
					</tr>
					</thead>
					<tbody id="heatmaps-table-body">
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="5">
								<div class="optibehavior-empty-state is-visible">
									<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M4 3h14a2 2 0 0 1 2 2v14l-4-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z'/></svg>
									<div class="optibehavior-empty-title"><?php esc_html_e( 'No heatmap data yet', 'opti-behavior' ); ?></div>
									<div class="optibehavior-empty-sub"><?php esc_html_e( 'As visitors interact, this table will populate.', 'opti-behavior' ); ?></div>
								</div>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
						<tr class="heatmap-table-row">
							<td class="col-title"><?php echo esc_html( $row['title'] ); ?></td>
							<td class="col-url">
								<a href="<?php echo esc_url( $row['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="heatmap-page-url" title="<?php echo esc_attr( $row['url'] ); ?>">
									<?php
									$u = $row['url'];
									if ( strlen( $u ) > 60 ) {
										$keep  = 59;
										$left  = (int) ceil( $keep / 2 );
										$right = (int) floor( $keep / 2 );
										$u     = substr( $u, 0, $left ) . '…' . substr( $u, -$right );
									}
									echo esc_html( $u );
									?>
								</a>
							</td>
							<td class="column-numeric"><?php echo (int) $row['clicks']; ?></td>
							<td class="column-numeric"><?php echo (int) $row['views']; ?></td>
							<td class="col-actions">
								<a target="_blank" class="button button-small heatmap-action-btn" href="<?php echo esc_url( $row['pc_heatmap'] ); ?>">
									🖥️ PC
								</a>
								<a target="_blank" class="button button-small heatmap-action-btn" href="<?php echo esc_url( $row['mobile_heatmap'] ); ?>">
									📱 Mobile
								</a>
							</td>
						</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}


