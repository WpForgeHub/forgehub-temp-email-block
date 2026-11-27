<?php
/**
 * Pro Module for ForgeHub Temp Email & Fake User Blocker:
 * - 50,000+ Disposable Domain Database (local gzipped index)
 * - Custom Blacklist & Priority Whitelist (domain + wildcard)
 * - WooCommerce Guest Checkout Protection (Classic & Block Checkout)
 * - Block Statistics & Activity Log Panel
 *
 * @package ForgeHub_Temp_Email_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_TEB_Pro
 */
class WPFH_TEB_Pro {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TEB_Pro|null
	 */
	private static $instance = null;

	/**
	 * Cached Pro 50,000+ domain lookup map.
	 *
	 * @var array|null
	 */
	private static $pro_domains = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TEB_Pro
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
		add_filter( 'wpfh_teb_loaded_domain_count', array( $this, 'filter_domain_count' ) );
		add_filter( 'wpfh_teb_pre_evaluate_domain', array( $this, 'check_whitelist' ), 10, 3 );
		add_filter( 'wpfh_teb_evaluate_domain', array( $this, 'evaluate_pro_rules' ), 10, 3 );
		add_action( 'wpfh_teb_email_blocked', array( $this, 'append_block_log' ), 10, 3 );

		// WooCommerce Guest Checkout hooks (Classic & Store API / Block Checkout).
		if ( ! ( defined( 'WPFH_TEB_DISABLE' ) && WPFH_TEB_DISABLE ) ) {
			add_action( 'woocommerce_after_checkout_validation', array( $this, 'check_woo_classic_checkout' ), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'check_woo_block_checkout' ), 10, 2 );
		}

		// Admin UI hooks.
		add_action( 'wpfh_teb_render_pro_settings', array( $this, 'render_pro_settings' ), 10, 2 );
		add_action( 'wpfh_teb_render_pro_log_panel', array( $this, 'render_log_panel' ), 10, 1 );
		add_action( 'wp_ajax_wpfh_teb_clear_logs', array( $this, 'ajax_clear_logs' ) );
	}

	/**
	 * Lazily load the 50,000+ Pro domain index.
	 *
	 * @return array
	 */
	public static function get_pro_domains() {
		if ( null === self::$pro_domains ) {
			self::$pro_domains = array();
			$txt_path          = WPFH_TEB_PATH . 'includes/pro/domains-pro.txt';
			if ( file_exists( $txt_path ) ) {
				$lines = file( $txt_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
				if ( is_array( $lines ) ) {
					self::$pro_domains = array_fill_keys( $lines, true );
				}
			}
		}
		return self::$pro_domains;
	}

	/**
	 * Return total domain count including Pro database and custom blacklist.
	 *
	 * @param int $base_count Free list count.
	 * @return int
	 */
	public function filter_domain_count( $base_count ) {
		$settings = WPFH_TEB_Settings::get_all();
		$total    = (int) $base_count;
		if ( ! empty( $settings['use_extended_database'] ) ) {
			$total += count( self::get_pro_domains() );
		}
		$custom = WPFH_TEB_Settings::parse_domain_list( $settings['custom_blacklist'] );
		$total += count( $custom );
		return $total;
	}

	/**
	 * Match a domain against a list of exact domains or wildcard patterns (*.example.com).
	 *
	 * @param string $domain   Normalized domain.
	 * @param array  $patterns Pattern list.
	 * @return string Matched pattern or empty string.
	 */
	public static function match_pattern_list( $domain, $patterns ) {
		foreach ( $patterns as $pattern ) {
			if ( $domain === $pattern ) {
				return $pattern;
			}
			if ( 0 === strpos( $pattern, '*.' ) ) {
				$suffix = substr( $pattern, 1 ); // ".example.com"
				$root   = substr( $pattern, 2 ); // "example.com"
				if ( $domain === $root || substr( $domain, -strlen( $suffix ) ) === $suffix ) {
					return $pattern;
				}
			}
		}
		return '';
	}

	/**
	 * Priority Whitelist check before any blocklist evaluation.
	 *
	 * @param array|null $pre      Short-circuit result.
	 * @param string     $domain   Normalized domain.
	 * @param array      $settings Plugin settings.
	 * @return array|null
	 */
	public function check_whitelist( $pre, $domain, $settings ) {
		$whitelist = WPFH_TEB_Settings::parse_domain_list( isset( $settings['custom_whitelist'] ) ? $settings['custom_whitelist'] : '' );
		if ( empty( $whitelist ) ) {
			return $pre;
		}
		$matched = self::match_pattern_list( $domain, $whitelist );
		if ( '' !== $matched ) {
			return array(
				'blocked' => false,
				'domain'  => $domain,
				'source'  => 'custom_whitelist',
				'rule'    => $matched,
			);
		}
		return $pre;
	}

	/**
	 * Evaluate custom blacklist and 50,000+ Pro disposable domain database.
	 *
	 * @param array  $result   Current evaluation result.
	 * @param string $domain   Normalized domain.
	 * @param array  $settings Plugin settings.
	 * @return array
	 */
	public function evaluate_pro_rules( $result, $domain, $settings ) {
		if ( ! empty( $result['blocked'] ) ) {
			return $result;
		}

		// 1. Custom Blacklist.
		$blacklist = WPFH_TEB_Settings::parse_domain_list( isset( $settings['custom_blacklist'] ) ? $settings['custom_blacklist'] : '' );
		if ( ! empty( $blacklist ) ) {
			$matched = self::match_pattern_list( $domain, $blacklist );
			if ( '' !== $matched ) {
				return array(
					'blocked' => true,
					'domain'  => $domain,
					'source'  => 'custom_blacklist',
					'rule'    => $matched,
				);
			}
		}

		// 2. Extended 50,000+ Disposable Domain Database.
		if ( ! empty( $settings['use_extended_database'] ) ) {
			$pro_map = self::get_pro_domains();
			if ( isset( $pro_map[ $domain ] ) ) {
				return array(
					'blocked' => true,
					'domain'  => $domain,
					'source'  => 'pro_list',
					'rule'    => $domain,
				);
			}

			if ( ! empty( $settings['block_subdomains'] ) ) {
				$labels = explode( '.', $domain );
				while ( count( $labels ) > 2 ) {
					array_shift( $labels );
					$parent = implode( '.', $labels );
					if ( isset( $pro_map[ $parent ] ) ) {
						return array(
							'blocked' => true,
							'domain'  => $domain,
							'source'  => 'pro_list_subdomain',
							'rule'    => $parent,
						);
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Validate WooCommerce Classic Checkout billing email (especially Guest Checkout).
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Checkout validation errors.
	 * @return void
	 */
	public function check_woo_classic_checkout( $data, $errors ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['block_woo_guest'] ) ) {
			return;
		}

		$email = isset( $data['billing_email'] ) ? sanitize_email( $data['billing_email'] ) : '';
		if ( '' === $email ) {
			return;
		}

		$eval = WPFH_TEB_Blocker::evaluate( $email );
		if ( $eval['blocked'] ) {
			WPFH_TEB_Settings::record_block( $eval['domain'], 'woo_guest_checkout', $eval['source'] );
			$errors->add( 'wpfh_teb_guest_checkout_blocked', $settings['error_message'] );
		}
	}

	/**
	 * Validate WooCommerce Block Checkout (Store API) billing email.
	 *
	 * @param WC_Order        $order   Order object.
	 * @param WP_REST_Request $request REST request object.
	 * @return void
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When disposable email is detected.
	 */
	public function check_woo_block_checkout( $order, $request ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['block_woo_guest'] ) ) {
			return;
		}

		$email = method_exists( $order, 'get_billing_email' ) ? $order->get_billing_email() : '';
		if ( '' === $email ) {
			return;
		}

		$eval = WPFH_TEB_Blocker::evaluate( $email );
		if ( $eval['blocked'] ) {
			WPFH_TEB_Settings::record_block( $eval['domain'], 'woo_guest_checkout', $eval['source'] );
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'wpfh_teb_disposable_email',
					esc_html( $settings['error_message'] ),
					400
				);
			}
		}
	}

	/**
	 * Append a blocked event to the rolling Pro log (capped at 100 entries).
	 *
	 * @param string $domain  Blocked domain.
	 * @param string $context Context slug.
	 * @param string $source  Rule source.
	 * @return void
	 */
	public function append_block_log( $domain, $context, $source ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enable_block_log'] ) ) {
			return;
		}

		$logs = get_option( WPFH_TEB_Settings::LOGS_OPTION, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}

		array_unshift(
			$logs,
			array(
				'time'    => current_time( 'mysql' ),
				'domain'  => sanitize_text_field( $domain ),
				'context' => sanitize_text_field( $context ),
				'source'  => sanitize_text_field( $source ),
			)
		);

		$logs = array_slice( $logs, 0, 100 );
		update_option( WPFH_TEB_Settings::LOGS_OPTION, $logs, false );
	}

	/**
	 * AJAX handler to clear the Pro block log.
	 *
	 * @return void
	 */
	public function ajax_clear_logs() {
		check_ajax_referer( 'wpfh_teb_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized request.', 'forgehub-temp-email-block' ) ), 403 );
		}

		update_option( WPFH_TEB_Settings::LOGS_OPTION, array(), false );
		wp_send_json_success( array( 'message' => __( 'Block log cleared.', 'forgehub-temp-email-block' ) ) );
	}

	/**
	 * Render Pro Settings card inside the main settings form.
	 *
	 * @param array  $settings      Current settings.
	 * @param string $option_prefix Option prefix.
	 * @return void
	 */
	public function render_pro_settings( $settings, $option_prefix ) {
		$pro_count = count( self::get_pro_domains() );
		?>
		<div class="wpfh-teb-card wpfh-teb-pro-card">
			<h2><?php esc_html_e( 'Pro Rules: 50,000+ Database, Custom Lists & WooCommerce Guest Checkout', 'forgehub-temp-email-block' ); ?></h2>
			<p class="wpfh-teb-desc">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: formatted Pro domain count */
						__( 'Extended local disposable database (%s+ domains), custom blacklist/whitelist overrides, WooCommerce guest checkout protection, and block logging.', 'forgehub-temp-email-block' ),
						number_format_i18n( $pro_count )
					)
				);
				?>
			</p>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( '50,000+ Extended Database', 'forgehub-temp-email-block' ); ?></th>
						<td>
							<label class="wpfh-teb-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[use_extended_database]" value="1" <?php checked( ! empty( $settings['use_extended_database'] ) ); ?> />
								<span><?php esc_html_e( 'Enable the 50,000+ compressed disposable email domain index', 'forgehub-temp-email-block' ); ?></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Loaded lazily in memory only during email validation for near-zero overhead.', 'forgehub-temp-email-block' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WooCommerce Guest Checkout', 'forgehub-temp-email-block' ); ?></th>
						<td>
							<label class="wpfh-teb-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[block_woo_guest]" value="1" <?php checked( ! empty( $settings['block_woo_guest'] ) ); ?> />
								<span><?php esc_html_e( 'Block disposable emails on WooCommerce Guest Checkout (Classic & Block Checkout)', 'forgehub-temp-email-block' ); ?></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Prevents coupon abuse and fake guest orders while remaining 100% HPOS compatible.', 'forgehub-temp-email-block' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Block Activity Log', 'forgehub-temp-email-block' ); ?></th>
						<td>
							<label class="wpfh-teb-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $option_prefix ); ?>[enable_block_log]" value="1" <?php checked( ! empty( $settings['enable_block_log'] ) ); ?> />
								<span><?php esc_html_e( 'Record the last 100 blocked attempts (domain, timestamp, source)', 'forgehub-temp-email-block' ); ?></span>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpfh-teb-blacklist"><?php esc_html_e( 'Custom Blacklist', 'forgehub-temp-email-block' ); ?></label>
						</th>
						<td>
							<textarea id="wpfh-teb-blacklist" name="<?php echo esc_attr( $option_prefix ); ?>[custom_blacklist]" rows="4" class="large-text code" placeholder="spamdomain.xyz&#10;*.throwaway.top"><?php echo esc_textarea( $settings['custom_blacklist'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'One domain or wildcard pattern per line (e.g. badmail.xyz or *.burner.net).', 'forgehub-temp-email-block' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="wpfh-teb-whitelist"><?php esc_html_e( 'Priority Whitelist', 'forgehub-temp-email-block' ); ?></label>
						</th>
						<td>
							<textarea id="wpfh-teb-whitelist" name="<?php echo esc_attr( $option_prefix ); ?>[custom_whitelist]" rows="4" class="large-text code" placeholder="trusted-partner.org&#10;*.mycompany.com"><?php echo esc_textarea( $settings['custom_whitelist'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Whitelisted domains are always allowed and override all built-in and custom blocklists.', 'forgehub-temp-email-block' ); ?>
							</p>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render Pro Block Statistics & Recent Activity Log table.
	 *
	 * @param array $stats Stats array.
	 * @return void
	 */
	public function render_log_panel( $stats ) {
		$logs = get_option( WPFH_TEB_Settings::LOGS_OPTION, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}
		?>
		<div class="wpfh-teb-card">
			<div class="wpfh-teb-card-head">
				<div>
					<h2><?php esc_html_e( 'Pro Block Statistics & Recent Activity Log', 'forgehub-temp-email-block' ); ?></h2>
					<p class="wpfh-teb-desc">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: WooCommerce guest checkout blocks count */
								__( 'WooCommerce Guest Checkout Blocks: %s — Showing up to 25 most recent blocked attempts.', 'forgehub-temp-email-block' ),
								number_format_i18n( (int) $stats['woo_guest_blocked'] )
							)
						);
						?>
					</p>
				</div>
				<button type="button" id="wpfh-teb-clear-log-btn" class="button button-secondary">
					<?php esc_html_e( 'Clear Log', 'forgehub-temp-email-block' ); ?>
				</button>
			</div>

			<?php if ( ! empty( $stats['top_domains'] ) ) : ?>
				<div class="wpfh-teb-top-domains">
					<strong><?php esc_html_e( 'Top Blocked Domains:', 'forgehub-temp-email-block' ); ?></strong>
					<?php
					$chips = array();
					foreach ( array_slice( $stats['top_domains'], 0, 6, true ) as $dom => $cnt ) {
						$chips[] = esc_html( $dom . ' (' . (int) $cnt . ')' );
					}
					echo wp_kses_post( implode( ' &middot; ', $chips ) );
					?>
				</div>
			<?php endif; ?>

			<table class="widefat striped wpfh-teb-log-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'forgehub-temp-email-block' ); ?></th>
						<th><?php esc_html_e( 'Domain', 'forgehub-temp-email-block' ); ?></th>
						<th><?php esc_html_e( 'Context', 'forgehub-temp-email-block' ); ?></th>
						<th><?php esc_html_e( 'Matched Rule', 'forgehub-temp-email-block' ); ?></th>
					</tr>
				</thead>
				<tbody id="wpfh-teb-log-tbody">
					<?php if ( empty( $logs ) ) : ?>
						<tr>
							<td colspan="4"><?php esc_html_e( 'No blocked attempts recorded yet.', 'forgehub-temp-email-block' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( array_slice( $logs, 0, 25 ) as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
								<td><code><?php echo esc_html( isset( $entry['domain'] ) ? $entry['domain'] : '' ); ?></code></td>
								<td><?php echo esc_html( isset( $entry['context'] ) ? $entry['context'] : '' ); ?></td>
								<td><?php echo esc_html( isset( $entry['source'] ) ? $entry['source'] : '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
