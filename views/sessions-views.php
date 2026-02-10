<?php
/**
 * Sessions View Helpers
 *
 * Procedural view helpers for rendering sessions page.
 *
 * @package opti-behavior
 * @copyright 2025 Opti-User
 * @version 1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'opti_behavior_views_render_sessions' ) ) {
	/**
	 * Render sessions page wrapper.
	 *
	 * @since 1.0.0
	 * @param object $self Dashboard instance.
	 */
	function opti_behavior_views_render_sessions( $self ) {
		echo '<div class="wrap opti-behavior-sessions-modern">';
		$self->render_sessions_header();
		$self->render_sessions_content();
		echo '</div>';
	}
}

if ( ! function_exists( 'opti_behavior_views_render_sessions_header' ) ) {
	/**
	 * Render sessions page header with filters.
	 *
	 * @since 1.0.0
	 * @param object      $self       Dashboard instance.
	 * @param array|null  $date_range Date range array with start/end keys.
	 * @param string      $period     Selected period.
	 */
	function opti_behavior_views_render_sessions_header( $self, $date_range = null, $period = 'last7days' ) {
		$start_val = $date_range && isset( $date_range['start'] ) ? substr( $date_range['start'], 0, 10 ) : '';
		$end_val   = $date_range && isset( $date_range['end'] ) ? substr( $date_range['end'], 0, 10 ) : '';
		?>
		<div class="sessions-header">
			<div class="title-block">
				<h1 class="sessions-title"><?php esc_html_e( 'Session Recordings', 'opti-behavior' ); ?></h1>
				<div class="subtitle"><?php esc_html_e( 'Replay and analyze user sessions', 'opti-behavior' ); ?></div>
			</div>
			<div class="filter-block">
				<select class="period-selector" id="sessions-period">
					<option value="today" <?php selected( $period, 'today' ); ?>><?php esc_html_e( 'Today', 'opti-behavior' ); ?></option>
					<option value="yesterday" <?php selected( $period, 'yesterday' ); ?>><?php esc_html_e( 'Yesterday', 'opti-behavior' ); ?></option>
					<option value="last7days" <?php selected( $period, 'last7days' ); ?>><?php esc_html_e( 'Last 7 Days', 'opti-behavior' ); ?></option>
					<option value="last30days" <?php selected( $period, 'last30days' ); ?>><?php esc_html_e( 'Last 30 Days', 'opti-behavior' ); ?></option>
					<option value="thismonth" <?php selected( $period, 'thismonth' ); ?>><?php esc_html_e( 'This Month', 'opti-behavior' ); ?></option>
					<option value="custom" <?php selected( $period, 'custom' ); ?>><?php esc_html_e( 'Custom Range', 'opti-behavior' ); ?></option>
				</select>
				<input type="date" id="sessions-start-date" value="<?php echo esc_attr( $start_val ); ?>" />
				<input type="date" id="sessions-end-date" value="<?php echo esc_attr( $end_val ); ?>" />
				<button class="button" id="sessions-apply"><?php esc_html_e( 'Apply', 'opti-behavior' ); ?></button>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'opti_behavior_views_render_sessions_content' ) ) {
	/**
	 * Render sessions table content.
	 *
	 * @since 1.0.0
	 * @param object $self Dashboard instance.
	 * @param array  $data Sessions data array.
	 */
	function opti_behavior_views_render_sessions_content( $self, $data ) {
		$rows = $data['rows'] ?? array();
		?>
		<div class="sessions-content">
			<div class="optibehavior-table-wrap">
				<table class="widefat striped">
					<thead>
					<tr>
						<th>#</th>
						<th><?php esc_html_e( 'Visitor', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'Device', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'Location', 'opti-behavior' ); ?></th>
						<th class="column-numeric"><?php esc_html_e( 'Duration', 'opti-behavior' ); ?></th>
						<th class="column-numeric"><?php esc_html_e( 'Pages', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'Last Page', 'opti-behavior' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'opti-behavior' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr>
							<td colspan="8">
								<div class="optibehavior-empty-state is-visible">
									<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M16 11a4 4 0 1 0-8 0'/><path d='M3 21a7 7 0 0 1 18 0'/></svg>
									<div class="optibehavior-empty-title"><?php esc_html_e( 'No sessions in this period', 'opti-behavior' ); ?></div>
									<div class="optibehavior-empty-sub"><?php esc_html_e( 'Try expanding the date range.', 'opti-behavior' ); ?></div>
								</div>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rows as $i => $r ) : ?>
						<tr>
							<td><?php echo (int) ( $i + 1 ); ?></td>
							<td><code><?php echo esc_html( $r['visitor_short'] ?? $r['visitor_id'] ); ?></code></td>
							<td><?php echo esc_html( $r['device'] ?? '' ); ?></td>
							<td><?php echo esc_html( $r['country_flag'] ?? '' ) . ' ' . esc_html( $r['country'] ?? '' ); ?></td>
							<td class="column-numeric"><?php echo esc_html( $r['duration_human'] ?? '' ); ?></td>
							<td class="column-numeric"><?php echo (int) ( $r['pages'] ?? 0 ); ?></td>
							<td class="col-url" title="<?php echo esc_attr( $r['last_url'] ?? '' ); ?>">
								<?php
								$u = $r['last_url'] ?? '';
								if ( strlen( $u ) > 60 ) {
									$keep  = 59;
									$left  = (int) ceil( $keep / 2 );
									$right = (int) floor( $keep / 2 );
									$u     = substr( $u, 0, $left ) . '&hellip;' . substr( $u, -$right );
								}
								echo esc_html( $u );
								?>
							</td>
							<td>
								<?php if ( ! empty( $r['replay_url'] ) ) : ?>
								<a class="button button-small" target="_blank" href="<?php echo esc_url( $r['replay_url'] ); ?>"><?php esc_html_e( 'Replay', 'opti-behavior' ); ?></a>
								<?php endif; ?>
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

