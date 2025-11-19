<?php
/**
 * Session Recordings Upgrade Page
 * Shown when PRO plugin is not active
 *
 * @package OptiBehavior
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap opti-behavior-recordings-upgrade-page">
	<!-- Purple Header -->
	<div class="recordings-header">
		<div class="recordings-title-section">
			<h1 class="recordings-title">
				<i data-lucide="video"></i> <?php esc_html_e( 'Session Recordings', 'opti-behavior' ); ?>
			</h1>
			<div class="recordings-subtitle">
				<span class="subtitle-text"><?php esc_html_e( 'Watch real user sessions to understand behavior patterns and identify UX issues.', 'opti-behavior' ); ?></span>
			</div>
		</div>
	</div>

	<!-- Upgrade Content -->
	<div class="recordings-upgrade-content">
		<div class="upgrade-card">
			<div class="upgrade-icon">
				<i data-lucide="sparkles" style="width: 64px; height: 64px; color: #2271b1;"></i>
			</div>

			<h2 class="upgrade-title"><?php esc_html_e( 'Premium Feature Available', 'opti-behavior' ); ?></h2>
			
			<p class="upgrade-description">
				<?php esc_html_e( 'Session Recordings is a premium module that allows you to watch real user sessions, understand behavior patterns, and identify UX issues.', 'opti-behavior' ); ?>
				<br />
				<?php esc_html_e( 'Good news: Session Recordings will soon be available for free with a 3-month trial. After that, you’ll continue to receive a free monthly quota indefinitely.', 'opti-behavior' ); ?>
			</p>

			<div class="upgrade-features">
				<h3><?php esc_html_e( 'What you get with Session Recordings:', 'opti-behavior' ); ?></h3>
				<ul class="features-list">
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Watch real user sessions in replay', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Track clicks, scrolls, and form interactions', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Identify UX issues and friction points', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Multi-page session tracking', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Advanced filtering and search', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Privacy-focused with data masking', 'opti-behavior' ); ?></li>
				</ul>
			</div>

			<div class="upgrade-cta">
				<div class="free-badge">
					<i data-lucide="gift"></i>
					<span><?php esc_html_e( 'FREE during testing period!', 'opti-behavior' ); ?></span>
				</div>
				
				<p class="cta-text">
					<?php esc_html_e( 'Download the PRO version now and get access to Session Recordings and all premium features for FREE during our testing period.', 'opti-behavior' ); ?>
				</p>

				<a href="<?php echo esc_url( admin_url( 'admin.php?page=opti-behavior-analytics' ) ); ?>" class="button button-primary button-hero">
					<i data-lucide="download"></i>
					<?php esc_html_e( 'Download PRO Version', 'opti-behavior' ); ?>
				</a>

				<p class="help-text">
					<?php esc_html_e( 'Need help installing? Visit our documentation or contact support.', 'opti-behavior' ); ?>
				</p>
			</div>
		</div>

		<!-- Preview Screenshot -->
		<div class="upgrade-preview">
			<h3><?php esc_html_e( 'Preview: Session Recordings Dashboard', 'opti-behavior' ); ?></h3>
			<div class="preview-placeholder">
				<i data-lucide="play-circle" style="width: 128px; height: 128px; color: #ccc;"></i>
				<p><?php esc_html_e( 'Session recording player with timeline, events, and visitor data', 'opti-behavior' ); ?></p>
			</div>
		</div>
	</div>
</div>




