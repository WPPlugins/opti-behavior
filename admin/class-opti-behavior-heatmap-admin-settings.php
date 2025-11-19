<?php
/**
 * Admin Settings Class
 *
 * Handles admin settings page and options management.
 *
 * @package opti-behavior
 * @copyright 2025 OptiUser
 * @version 1.0.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Settings Class
 *
 * Manages the plugin settings page in WordPress admin area.
 *
 * @since 1.0.0
 */
class Opti_Behavior_Heatmap_Admin_Settings {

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
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @since 1.0.0
	 */
	private function init_hooks() {
		add_action( 'admin_menu', array( $this, 'add_settings_menu' ) );
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
	}

	/**
	 * Add settings menu to WordPress admin.
	 *
	 * @since 1.0.0
	 */
	public function add_settings_menu() {
		add_options_page(
			__( 'opti-behavior Heatmap Settings', 'opti-behavior' ),
			__( 'opti-behavior Heatmap', 'opti-behavior' ),
			'manage_options',
			Opti_Behavior_Heatmap_Core::SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Handle settings save request.
	 *
	 * Processes form submissions for saving settings or deleting data.
	 * Verifies nonce and user capabilities before processing.
	 *
	 * @since 1.0.0
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST['opti_behavior_heatmap_nonce'] ) ||
			 ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['opti_behavior_heatmap_nonce'] ) ), 'opti_behavior_heatmap_action' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['mode'] ) ) {
			$mode = sanitize_text_field( wp_unslash( $_POST['mode'] ) );
			switch ( $mode ) {
				case 'save':
					$this->save_options();
					add_settings_error( Opti_Behavior_Heatmap_Core::SLUG, '', __( 'Settings saved.', 'opti-behavior' ), 'updated' );
					break;
				case 'delete':
					$this->core->get_database()->delete_all();
					add_settings_error( Opti_Behavior_Heatmap_Core::SLUG, '', __( 'All heatmap data deleted.', 'opti-behavior' ), 'updated' );
					break;
			}
		}
	}

	/**
	 * Save options from form submission.
	 *
	 * Sanitizes and validates all POST inputs before saving.
	 * Note: Nonce verification is done in handle_settings_save() before calling this method.
	 *
	 * @since 1.0.0
	 */
	private function save_options() {
		$options = $this->core->get_options();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_settings_save()
		$options['period']              = isset( $_POST['period'] ) ? intval( $_POST['period'] ) : 90;
		$options['accuracy']            = isset( $_POST['accuracy'] ) ? intval( $_POST['accuracy'] ) : 0;
		$options['report_non_singular'] = isset( $_POST['report_non_singular'] ) ? intval( $_POST['report_non_singular'] ) : 0;
		$options['ajax_delay_time']     = isset( $_POST['ajax_delay_time'] ) ? intval( $_POST['ajax_delay_time'] ) : 1000;
		$options['ajax_interval']       = isset( $_POST['ajax_interval'] ) ? intval( $_POST['ajax_interval'] ) : 10000;
		$options['ajax_bulk']           = isset( $_POST['ajax_bulk'] ) ? intval( $_POST['ajax_bulk'] ) : 10;

		$options['drawing_points'] = isset( $_POST['drawing_points'] ) ? intval( $_POST['drawing_points'] ) : 100;
		$options['count_bar']      = isset( $_POST['count_bar'] ) ? intval( $_POST['count_bar'] ) : 1;
		$options['keep_url_hash']  = isset( $_POST['keep_url_hash'] ) ? (bool) $_POST['keep_url_hash'] : false;
		$options['keep_url_query'] = isset( $_POST['keep_url_query'] ) ? (bool) $_POST['keep_url_query'] : false;

		if ( isset( $_POST['url_query_include'] ) ) {
			$url_query_include_raw         = sanitize_text_field( wp_unslash( $_POST['url_query_include'] ) );
			$options['url_query_include'] = array_map( 'sanitize_text_field', array_map( 'trim', explode( ',', $url_query_include_raw ) ) );
		}
		if ( isset( $_POST['url_query_exclude'] ) ) {
			$url_query_exclude_raw         = sanitize_text_field( wp_unslash( $_POST['url_query_exclude'] ) );
			$options['url_query_exclude'] = array_map( 'sanitize_text_field', array_map( 'trim', explode( ',', $url_query_exclude_raw ) ) );
		}

		$options['content_end_marker'] = isset( $_POST['content_end_marker'] ) ? intval( $_POST['content_end_marker'] ) : 70;
		$options['unread_threshold']   = isset( $_POST['unread_threshold'] ) ? intval( $_POST['unread_threshold'] ) : 50;
		$options['unread_minimum']     = isset( $_POST['unread_minimum'] ) ? intval( $_POST['unread_minimum'] ) : 400;
		$options['unread_warning']     = isset( $_POST['unread_warning'] ) ? intval( $_POST['unread_warning'] ) : 0;

		$options['weekly_email_sending']      = isset( $_POST['weekly_email_sending'] ) ? intval( $_POST['weekly_email_sending'] ) : 0;
		$options['weekly_email_content_type'] = isset( $_POST['weekly_email_content_type'] ) ? sanitize_text_field( wp_unslash( $_POST['weekly_email_content_type'] ) ) : 'text';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$options->save();
	}

	/**
	 * Render settings page.
	 *
	 * @since 1.0.0
	 */
	public function render_settings_page() {
		$options = $this->core->get_options();
		$tabs    = $this->get_admin_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET parameter for tab selection
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings';

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'opti-behavior Heatmap Settings', 'opti-behavior' ); ?></h1>

			<?php settings_errors( Opti_Behavior_Heatmap_Core::SLUG ); ?>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $tab ) : ?>
					<a href="?page=<?php echo esc_attr( Opti_Behavior_Heatmap_Core::SLUG ); ?>&tab=<?php echo esc_attr( $key ); ?>"
					   class="nav-tab <?php echo esc_attr( $key ) === $active_tab ? 'nav-tab-active' : ''; ?>">
						<span class="dashicons <?php echo esc_attr( $tab['dashicons'] ); ?>"></span>
						<?php echo esc_html( $tab['name'] ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<?php $this->render_tab_content( $active_tab ); ?>
		</div>
		<?php
	}

	/**
	 * Get admin tabs configuration.
	 *
	 * @since 1.0.0
	 * @return array Array of tab configurations.
	 */
	private function get_admin_tabs() {
		return array(
			'settings' => array(
				'name'      => __( 'Settings', 'opti-behavior' ),
				'dashicons' => 'dashicons-admin-generic',
			),
			'help'     => array(
				'name'      => __( 'Help', 'opti-behavior' ),
				'dashicons' => 'dashicons-info',
			),
		);
	}

	/**
	 * Render tab content based on active tab.
	 *
	 * @since 1.0.0
	 * @param string $active_tab Active tab identifier.
	 */
	private function render_tab_content( $active_tab ) {
		switch ( $active_tab ) {
			case 'settings':
				$this->render_settings_tab();
				break;
			case 'help':
				$this->render_help_tab();
				break;
		}
	}

	/**
	 * Render settings tab content.
	 *
	 * @since 1.0.0
	 */
	private function render_settings_tab() {
		$options    = $this->core->get_options();
		$is_premium = Opti_Behavior_Heatmap_Core::PLAN !== 'basic';
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'opti_behavior_heatmap_action', 'opti_behavior_heatmap_nonce' ); ?>

			<h2><?php esc_html_e( 'Data Settings', 'opti-behavior' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Accuracy', 'opti-behavior' ); ?></th>
					<td>
						<label>
							<input type="radio" name="accuracy" value="2" <?php checked( $options['accuracy'], 2 ); ?>>
							<?php esc_html_e( 'High accuracy', 'opti-behavior' ); ?>
						</label><br>
						<label>
							<input type="radio" name="accuracy" value="1" <?php checked( $options['accuracy'], 1 ); ?>>
							<?php esc_html_e( 'Standard', 'opti-behavior' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Non-singular Pages', 'opti-behavior' ); ?></th>
					<td>
						<label>
							<input type="radio" name="report_non_singular" value="1" <?php checked( $options['report_non_singular'], 1 ); ?>>
							<?php esc_html_e( 'Report', 'opti-behavior' ); ?>
						</label><br>
						<label>
							<input type="radio" name="report_non_singular" value="0" <?php checked( $options['report_non_singular'], 0 ); ?>>
							<?php esc_html_e( 'Do not report', 'opti-behavior' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'AJAX Delay Time (ms)', 'opti-behavior' ); ?></th>
					<td>
						<input type="number" name="ajax_delay_time" value="<?php echo esc_attr( $options['ajax_delay_time'] ); ?>" min="0">
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Display Settings', 'opti-behavior' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Drawing Points', 'opti-behavior' ); ?></th>
					<td>
						<select name="drawing_points">
							<option value="0" <?php selected( $options['drawing_points'], 0 ); ?>><?php esc_html_e( 'Unlimited', 'opti-behavior' ); ?></option>
							<option value="10000" <?php selected( $options['drawing_points'], 10000 ); ?>>10,000</option>
							<option value="3000" <?php selected( $options['drawing_points'], 3000 ); ?>>3,000</option>
							<option value="1000" <?php selected( $options['drawing_points'], 1000 ); ?>>1,000</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Count Bar', 'opti-behavior' ); ?></th>
					<td>
						<label>
							<input type="radio" name="count_bar" value="1" <?php checked( $options['count_bar'], 1 ); ?>>
							<?php esc_html_e( 'Show', 'opti-behavior' ); ?>
						</label><br>
						<label>
							<input type="radio" name="count_bar" value="0" <?php checked( $options['count_bar'], 0 ); ?>>
							<?php esc_html_e( 'Hide', 'opti-behavior' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<p class="submit">
				<input type="submit" name="mode" value="save" class="button-primary optibehavior-confirm-btn"
					   data-confirm="<?php echo esc_attr__( 'Save settings?', 'opti-behavior' ); ?>">
				<input type="submit" name="mode" value="delete" class="button-secondary optibehavior-confirm-btn"
					   data-confirm="<?php echo esc_attr__( 'Delete all heatmap data? This cannot be undone.', 'opti-behavior' ); ?>">
			</p>
		</form>
		<?php
	}

	/**
	 * Render help tab content.
	 *
	 * @since 1.0.0
	 */
	private function render_help_tab() {
		?>
		<h2><?php esc_html_e( 'opti-behavior Heatmap Help', 'opti-behavior' ); ?></h2>

		<div class="optibehavior-help-section">
			<h3><?php esc_html_e( 'Getting Started', 'opti-behavior' ); ?></h3>
			<p><?php esc_html_e( 'opti-behavior Heatmap automatically starts collecting user interaction data once activated. No additional configuration is required for basic functionality.', 'opti-behavior' ); ?></p>
		</div>

		<div class="optibehavior-help-section">
			<h3><?php esc_html_e( 'Viewing Heatmaps', 'opti-behavior' ); ?></h3>
			<p><?php esc_html_e( 'To view heatmaps for any page, add "?opti-behavior=click_pc" or "?opti-behavior=click_mobile" to the page URL.', 'opti-behavior' ); ?></p>
		</div>
		<?php
	}
}
