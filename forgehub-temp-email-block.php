<?php
/**
 * Plugin Name:       ForgeHub Temp Email & Fake User Blocker
 * Plugin URI:        https://wpforgehub.com/product/temp-email-block/
 * Description:       Block 500+ disposable and temporary email domains on user registration, with Pro 50,000+ domain database, custom rules, WooCommerce guest checkout protection, and block logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-temp-email-block
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_TEB_VERSION', '1.0.0' );
define( 'WPFH_TEB_FILE', __FILE__ );
define( 'WPFH_TEB_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_TEB_URL', plugin_dir_url( __FILE__ ) );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_teb_fs' ) ) {
	function wpfh_teb_fs() {
		global $wpfh_teb_fs;

		if ( ! isset( $wpfh_teb_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_teb_fs_config',
				array(
					'id'         => get_option( 'wpfh_teb_fs_id', '' ),
					'public_key' => get_option( 'wpfh_teb_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_TEB_FORCE_PRO' ) && WPFH_TEB_FORCE_PRO;
			$fs_path   = WPFH_TEB_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_teb_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-temp-email-block',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-temp-email-block',
							'first-path' => 'options-general.php?page=forgehub-temp-email-block',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_teb_fs->add_action( 'after_uninstall', 'wpfh_teb_uninstall_cleanup' );
			} else {
				$wpfh_teb_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-temp-email-block', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-temp-email-block', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/temp-email-block/#pricing';
					}
				};
			}
		}

		return $wpfh_teb_fs;
	}

	wpfh_teb_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_teb_uninstall_cleanup() {
	delete_option( 'wpfh_teb_settings' );
	delete_option( 'wpfh_teb_stats' );
	delete_option( 'wpfh_teb_logs' );
	delete_option( 'wpfh_teb_review_nudge' );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_teb_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/temp-email-block/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_teb_fs' ) ) {
		$url = wpfh_teb_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_teb_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_TEB_PATH . 'includes/pro/class-wpfh-teb-pro.php' )
		&& function_exists( 'wpfh_teb_fs' )
		&& wpfh_teb_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPFH_TEB_FILE, true );
		}
	}
);

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_TEB_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TEB_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TEB_Plugin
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
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_TEB_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_TEB_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize default options on first activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_TEB_PATH . 'includes/class-wpfh-teb-settings.php';
		if ( false === get_option( WPFH_TEB_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_TEB_Settings::OPTION_NAME, WPFH_TEB_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_TEB_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_TEB_PATH . 'includes/class-wpfh-teb-settings.php';
		require_once WPFH_TEB_PATH . 'includes/class-wpfh-teb-blocker.php';
		require_once WPFH_TEB_PATH . 'includes/class-wpfh-teb-admin.php';

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-temp-email-block',
				'plugin_name'   => 'ForgeHub Temp Email & Fake User Blocker',
				'option_prefix' => 'wpfh_teb',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-temp-email-block',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-temp-email-block' ),
			)
		);
		$this->review_nudge->register();

		WPFH_TEB_Blocker::get_instance();
		WPFH_TEB_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_teb_is_pro() ) {
			$pro_file = WPFH_TEB_PATH . 'includes/pro/class-wpfh-teb-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_TEB_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Record a successful value-moment action for the review nudge.
	 *
	 * @return void
	 */
	public function record_action() {
		if ( $this->review_nudge ) {
			$this->review_nudge->record_success();
		}
	}

	/**
	 * Add Settings and calm Priority Support & Pro links to the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-temp-email-block' );
		$custom       = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-temp-email-block' ) . '</a>',
		);

		if ( ! wpfh_teb_is_pro() ) {
			$custom[] = '<a href="' . esc_url( wpfh_teb_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-temp-email-block' ) . '</a>';
		}

		return array_merge( $custom, $links );
	}
}

WPFH_TEB_Plugin::get_instance();
