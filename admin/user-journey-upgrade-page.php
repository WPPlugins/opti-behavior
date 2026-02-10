<?php
/**
 * User Journeys Upgrade Page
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
	<!-- Header -->
	<div class="recordings-header">
		<div class="recordings-header-content">
			<div class="recordings-title-section">
				<div class="recordings-icon"><i data-lucide="git-branch"></i></div>
				<div class="recordings-title-text">
					<h1 class="recordings-title"><?php esc_html_e( 'User Journeys', 'opti-behavior' ); ?></h1>
					<div class="recordings-subtitle"><?php esc_html_e( 'Visualize and analyze the paths users take through your website.', 'opti-behavior' ); ?></div>
				</div>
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
				<?php esc_html_e( 'User Journeys is a powerful premium module that helps you understand how visitors navigate through your site, identifying common paths and drop-off points.', 'opti-behavior' ); ?>
				<br />
				<?php esc_html_e( 'Discover the most popular user flows and optimize your site structure to improve conversions and user experience.', 'opti-behavior' ); ?>
			</p>

			<div class="upgrade-features">
				<h3><?php esc_html_e( 'What you get with User Journeys:', 'opti-behavior' ); ?></h3>
				<ul class="features-list">
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Visual Sankey diagrams showing user navigation flows', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Identify top entry and exit pages', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Discover common user paths and navigation patterns', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Detect drop-off points in user flows', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Filter journeys by date range and page segments', 'opti-behavior' ); ?></li>
					<li><i data-lucide="check-circle"></i> <?php esc_html_e( 'Actionable insights to optimize site structure and conversions', 'opti-behavior' ); ?></li>
				</ul>
			</div>

			<div class="upgrade-cta">
				<div class="free-badge">
					<i data-lucide="gift"></i>
					<span><?php esc_html_e( 'FREE During Testing Period!', 'opti-behavior' ); ?></span>
				</div>

				<p class="cta-text">
					<?php esc_html_e( 'Download the PRO version now and get access to User Journeys and all premium features for FREE during our testing period.', 'opti-behavior' ); ?>
				</p>

				<a href="https://optiuser.com/" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero">
					<i data-lucide="download"></i>
					<?php esc_html_e( 'Get PRO Version — Free', 'opti-behavior' ); ?>
				</a>

				<p class="help-text">
					<?php esc_html_e( 'Need help installing? Visit our documentation or contact support.', 'opti-behavior' ); ?>
				</p>
			</div>
		</div>
	</div>
</div>
