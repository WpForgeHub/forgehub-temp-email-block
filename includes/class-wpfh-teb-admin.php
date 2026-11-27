<?php
/**
 * Admin Settings Page & Live Domain Tester for ForgeHub Temp Email Blocker.
 *
 * @package ForgeHub_Temp_Email_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_TEB_Admin
 */
class WPFH_TEB_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TEB_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TEB_Admin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpfh_teb_test_domain', array( $this, 'ajax_test_domain' ) );
	}

	/**
	 * Register Settings submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'Temp Email Blocker', 'forgehub-temp-email-block' ),
			__( 'Temp Email Blocker', 'forgehub-temp-email-block' ),
			'manage_options',
			'forgehub-temp-email-block',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register settings group.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_teb_settings_group',
			WPFH_TEB_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_TEB_Settings', 'sanitize' ),
				'default'           => WPFH_TEB_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS on our settings screen only, with filemtime() versioning.
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-temp-email-block' !== $hook ) {
			return;
		}

		$css_path = WPFH_TEB_PATH . 'assets/css/admin.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : WPFH_TEB_VERSION;
		wp_enqueue_style( 'wpfh-teb-admin', WPFH_TEB_URL . 'assets/css/admin.css', array(), $css_ver );

		$js_path = WPFH_TEB_PATH . 'assets/js/admin.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : WPFH_TEB_VERSION;
		wp_enqueue_script( 'wpfh-teb-admin', WPFH_TEB_URL . 'assets/js/admin.js', array(), $js_ver, true );

		wp_localize_script(
			'wpfh-teb-admin',
			'wpfhTebAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wpfh_teb_admin_nonce' ),
				'isPro'   => wpfh_teb_is_pro(),
				'i18n'    => array(
					'testing'     => __( 'Checking domain...', 'forgehub-temp-email-block' ),
					'emptyInput'  => __( 'Enter an email address or domain (e.g. test@mailinator.com) to check.', 'forgehub-temp-email-block' ),
					'requestFail' => __( 'Domain check failed. Please try again.', 'forgehub-temp-email-block' ),
					'clearingLog' => __( 'Clearing log...', 'forgehub-temp-email-block' ),
					'logCleared'  => __( 'Block log cleared.', 'forgehub-temp-email-block' ),
				),
			)
		);
	}

	/**
	 * AJAX handler for testing an email address or domain against active rules.
	 *
	 * @return void
	 */
	public function ajax_test_domain() {
		check_ajax_referer( 'wpfh_teb_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'forgehub-temp-email-block' ) ), 403 );
		}

		$raw_input = isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '';
		$eval      = WPFH_TEB_Blocker::evaluate( $raw_input );

		if ( '' === $eval['domain'] ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address or domain.', 'forgehub-temp-email-block' ) ) );
		}

		$source_labels = array(
			'free_list'           => __( 'Core 500+ Disposable List', 'forgehub-temp-email-block' ),
			'free_list_subdomain' => __( 'Core 500+ Subdomain Match', 'forgehub-temp-email-block' ),
			'pro_list'            => __( 'Pro 50,000+ Disposable Index', 'forgehub-temp-email-block' ),
			'pro_list_subdomain'  => __( 'Pro 50,000+ Subdomain Match', 'forgehub-temp-email-block' ),
			'custom_blacklist'    => __( 'Custom Blacklist Rule', 'forgehub-temp-email-block' ),
			'custom_whitelist'    => __( 'Priority Whitelist Rule', 'forgehub-temp-email-block' ),
			'allowed'             => __( 'Not listed as disposable', 'forgehub-temp-email-block' ),
		);

		$source_label = isset( $source_labels[ $eval['source'] ] ) ? $source_labels[ $eval['source'] ] : $eval['source'];

		wp_send_json_success(
			array(
				'blocked'      => (bool) $eval['blocked'],
				'domain'       => $eval['domain'],
				'source'       => $eval['source'],
				'source_label' => $source_label,
				'rule'         => $eval['rule'],
				'message'      => $eval['blocked']
					? sprintf(
						/* translators: 1: domain name, 2: rule source */
						__( 'BLOCKED: %1$s (%2$s)', 'forgehub-temp-email-block' ),
						$eval['domain'],
						$source_label
					)
					: sprintf(
						/* translators: 1: domain name, 2: rule source */
						__( 'ALLOWED: %1$s (%2$s)', 'forgehub-temp-email-block' ),
						$eval['domain'],
						$source_label
					),
			)
		);
	}

	/**
	 * Render the Settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings      = WPFH_TEB_Settings::get_all();
		$stats         = WPFH_TEB_Settings::get_stats();
		$is_pro        = wpfh_teb_is_pro();
		$is_bypassed   = defined( 'WPFH_TEB_DISABLE' ) && WPFH_TEB_DISABLE;
		$domain_count  = WPFH_TEB_Blocker::get_loaded_domain_count();
		$option_prefix = WPFH_TEB_Settings::OPTION_NAME;
		?>
		<div class="wrap wpfh-teb-wrap">
			<div class="wpfh-teb-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Temp Email & Fake User Blocker', 'forgehub-temp-email-block' ); ?></h1>
					<p class="wpfh-teb-subtitle">
						<?php esc_html_e( 'Stop fake user signups and throwaway email accounts 100% locally with zero external API calls.', 'forgehub-temp-email-block' ); ?>
					</p>
				</div>
				<span class="wpfh-teb-badge <?php echo $is_pro ? 'wpfh-teb-badge-pro' : 'wpfh-teb-badge-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-temp-email-block' ) : esc_html__( 'Free Edition', 'forgehub-temp-email-block' ); ?>
				</span>
			</div>

			<?php if ( $is_bypassed ) : ?>
				<div class="notice notice-warning">
					<p>
						<strong><?php esc_html_e( 'Emergency Bypass Active:', 'forgehub-temp-email-block' ); ?></strong>
						<?php esc_html_e( 'WPFH_TEB_DISABLE is defined as true in wp-config.php. Disposable email blocking is paused.', 'forgehub-temp-email-block' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="wpfh-teb-kpi-grid">
				<div class="wpfh-teb-kpi-card">
					<span class="wpfh-teb-kpi-label"><?php esc_html_e( 'Protection Status', 'forgehub-temp-email-block' ); ?></span>
					<span class="wpfh-teb-kpi-value <?php echo ( ! $is_bypassed && ! empty( $settings['enabled'] ) ) ? 'is-active' : 'is-inactive'; ?>">
						<?php
						if ( $is_bypassed ) {
							esc_html_e( 'Bypassed', 'forgehub-temp-email-block' );
						} elseif ( ! empty( $settings['enabled'] ) ) {
							esc_html_e( 'Active', 'forgehub-temp-email-block' );
						} else {
							esc_html_e( 'Paused', 'forgehub-temp-email-block' );
						}
						?>
					</span>
				</div>
				<div class="wpfh-teb-kpi-card">
					<span class="wpfh-teb-kpi-label"><?php esc_html_e( 'Blocked Domains DB', 'forgehub-temp-email-block' ); ?></span>
					<span class="wpfh-teb-kpi-value"><?php echo esc_html( number_format_i18n( $domain_count ) . '+' ); ?></span>
				</div>
				<div class="wpfh-teb-kpi-card">
					<span class="wpfh-teb-kpi-label"><?php esc_html_e( 'Total Blocked', 'forgehub-temp-email-block' ); ?></span>
					<span class="wpfh-teb-kpi-value"><?php echo esc_html( number_format_i18n( (int) $stats['total_blocked'] ) ); ?></span>
				</div>
				<div class="wpfh-teb-kpi-card">
					<span class="wpfh-teb-kpi-label"><?php esc_html_e( 'Blocked Today', 'forgehub-temp-email-block' ); ?></span>
					<span class="wpfh-teb-kpi-value"><?php echo esc_html( number_format_i18n( (int) $stats['today_blocked'] ) ); ?></span>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'wpfh_teb_settings_group' ); ?>

				<div class="wpfh-teb-card">
					<h2><?php esc_html_e( 'Registration Protection Settings', 'forgehub-temp-email-block' ); ?></h2>
					<p class="wpfh-teb-desc">
						<?php esc_html_e( 'Configure how disposable and temporary email addresses are detected and rejected during signup.', 'forgehub-temp-email-block' ); ?>
					</p>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Blocker', 'forgehub-temp-email-block' ); ?></th>
								<td>
									<label class="wpfh-teb-toggle">
										<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?> />
										<span><?php esc_html_e( 'Block disposable email domains on WordPress & Multisite registration', 'forgehub-temp-email-block' ); ?></span>
									</label>
									<p class="description">
										<?php esc_html_e( 'Hooks into registration_errors and wpmu_validate_user_signup with zero external API latency.', 'forgehub-temp-email-block' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Subdomain Matching', 'forgehub-temp-email-block' ); ?></th>
								<td>
									<label class="wpfh-teb-toggle">
										<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[block_subdomains]" value="1" <?php checked( ! empty( $settings['block_subdomains'] ) ); ?> />
										<span><?php esc_html_e( 'Also block subdomains of known disposable email providers', 'forgehub-temp-email-block' ); ?></span>
									</label>
									<p class="description">
										<?php esc_html_e( 'Catches throwaway subdomains such as random.mailinator.com or inbox.guerrillamail.com.', 'forgehub-temp-email-block' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'WooCommerce Registration', 'forgehub-temp-email-block' ); ?></th>
								<td>
									<label class="wpfh-teb-toggle">
										<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[block_woo_registration]" value="1" <?php checked( ! empty( $settings['block_woo_registration'] ) ); ?> />
										<span><?php esc_html_e( 'Block disposable emails on WooCommerce My Account registration', 'forgehub-temp-email-block' ); ?></span>
									</label>
									<p class="description">
										<?php esc_html_e( 'Protects WooCommerce customer signups via woocommerce_registration_errors.', 'forgehub-temp-email-block' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="wpfh-teb-error-message"><?php esc_html_e( 'Rejection Error Message', 'forgehub-temp-email-block' ); ?></label>
								</th>
								<td>
									<input type="text" id="wpfh-teb-error-message" class="large-text" name="<?php echo esc_attr( $option_prefix ); ?>[error_message]" value="<?php echo esc_attr( $settings['error_message'] ); ?>" />
									<p class="description">
										<?php esc_html_e( 'Shown to users who attempt to register with a temporary or disposable email address.', 'forgehub-temp-email-block' ); ?>
									</p>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<?php
				/**
				 * Allow Pro module to render extended database, custom blacklist/whitelist, WooCommerce guest checkout, and log controls.
				 *
				 * @param array  $settings      Current settings.
				 * @param string $option_prefix Option name prefix.
				 */
				do_action( 'wpfh_teb_render_pro_settings', $settings, $option_prefix );
				?>

				<?php submit_button( __( 'Save Settings', 'forgehub-temp-email-block' ) ); ?>
			</form>

			<div class="wpfh-teb-card">
				<h2><?php esc_html_e( 'Live Email & Domain Tester', 'forgehub-temp-email-block' ); ?></h2>
				<p class="wpfh-teb-desc">
					<?php esc_html_e( 'Test any email address or domain against your active blocklist without creating a test user.', 'forgehub-temp-email-block' ); ?>
				</p>
				<div class="wpfh-teb-tester-row">
					<label for="wpfh-teb-test-input" class="screen-reader-text"><?php esc_html_e( 'Email or domain to test', 'forgehub-temp-email-block' ); ?></label>
					<input type="text" id="wpfh-teb-test-input" class="regular-text" placeholder="e.g. demo@mailinator.com or gmail.com" />
					<button type="button" id="wpfh-teb-test-btn" class="button button-secondary">
						<?php esc_html_e( 'Test Email / Domain', 'forgehub-temp-email-block' ); ?>
					</button>
					<span id="wpfh-teb-test-status" class="wpfh-teb-inline-status" aria-live="polite"></span>
				</div>
			</div>

			<?php
			/**
			 * Allow Pro module to render the Block Statistics & Activity Log panel.
			 *
			 * @param array $stats Current stats array.
			 */
			do_action( 'wpfh_teb_render_pro_log_panel', $stats );
			?>

			<div class="wpfh-teb-card">
				<h2><?php esc_html_e( 'Emergency Bypass Safeguard', 'forgehub-temp-email-block' ); ?></h2>
				<p class="wpfh-teb-desc">
					<?php esc_html_e( 'Need to temporarily pause email domain checks via wp-config.php? Add this line:', 'forgehub-temp-email-block' ); ?>
				</p>
				<pre class="wpfh-teb-code">define( 'WPFH_TEB_DISABLE', true );</pre>
			</div>

			<div class="wpfh-teb-footer">
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: plugin version */
							__( 'ForgeHub Temp Email & Fake User Blocker v%s — 100%% local validation, zero external API calls.', 'forgehub-temp-email-block' ),
							WPFH_TEB_VERSION
						)
					);
					?>
				</span>
				<?php if ( ! $is_pro ) : ?>
					<a href="<?php echo esc_url( wpfh_teb_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Optional Pro & Priority Support', 'forgehub-temp-email-block' ); ?> &rarr;
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
