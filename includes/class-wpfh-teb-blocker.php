<?php
/**
 * Core Disposable Email Blocker Engine (Free + Filter Hooks for Pro).
 *
 * @package ForgeHub_Temp_Email_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_TEB_Blocker
 */
class WPFH_TEB_Blocker {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_TEB_Blocker|null
	 */
	private static $instance = null;

	/**
	 * Cached Free disposable domain map (domain => true).
	 *
	 * @var array|null
	 */
	private static $free_domains = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_TEB_Blocker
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
		if ( defined( 'WPFH_TEB_DISABLE' ) && WPFH_TEB_DISABLE ) {
			return;
		}

		add_filter( 'registration_errors', array( $this, 'check_wp_registration' ), 10, 3 );
		add_filter( 'wpmu_validate_user_signup', array( $this, 'check_multisite_signup' ), 10, 1 );
		add_filter( 'woocommerce_registration_errors', array( $this, 'check_woo_registration' ), 10, 3 );
	}

	/**
	 * Load and cache the Free 500+ disposable domain lookup map.
	 *
	 * @return array
	 */
	public static function get_free_domains() {
		if ( null === self::$free_domains ) {
			$file = WPFH_TEB_PATH . 'includes/data/disposable-domains-free.php';
			$list = file_exists( $file ) ? require $file : array();
			if ( ! is_array( $list ) ) {
				$list = array();
			}
			self::$free_domains = array_fill_keys( $list, true );
		}
		return self::$free_domains;
	}

	/**
	 * Return total loaded domain count (Free or extended Pro).
	 *
	 * @return int
	 */
	public static function get_loaded_domain_count() {
		$count = count( self::get_free_domains() );
		/**
		 * Filter the reported loaded disposable domain count.
		 *
		 * @param int $count Base Free domain count.
		 */
		return (int) apply_filters( 'wpfh_teb_loaded_domain_count', $count );
	}

	/**
	 * Extract normalized domain from an email address or raw domain string.
	 *
	 * @param string $email_or_domain Email address or domain.
	 * @return string
	 */
	public static function extract_domain( $email_or_domain ) {
		$value = strtolower( trim( (string) $email_or_domain ) );
		if ( '' === $value ) {
			return '';
		}
		if ( false !== strpos( $value, '@' ) ) {
			$parts = explode( '@', $value );
			$value = end( $parts );
		}
		$value = trim( $value, " \t\n\r\0\x0B." );
		return $value;
	}

	/**
	 * Evaluate whether an email or domain should be blocked.
	 *
	 * @param string $email_or_domain Email address or domain string.
	 * @return array{blocked:bool,domain:string,source:string,rule:string}
	 */
	public static function evaluate( $email_or_domain ) {
		$settings = WPFH_TEB_Settings::get_all();
		$domain   = self::extract_domain( $email_or_domain );

		$result = array(
			'blocked' => false,
			'domain'  => $domain,
			'source'  => 'allowed',
			'rule'    => '',
		);

		if ( '' === $domain || false === strpos( $domain, '.' ) ) {
			return $result;
		}

		/**
		 * Allow Pro or third-party code to short-circuit evaluation (e.g. Priority Whitelist).
		 *
		 * @param array|null $pre      Null to continue standard evaluation, or result array.
		 * @param string     $domain   Normalized domain.
		 * @param array      $settings Plugin settings.
		 */
		$pre = apply_filters( 'wpfh_teb_pre_evaluate_domain', null, $domain, $settings );
		if ( is_array( $pre ) && isset( $pre['blocked'] ) ) {
			return $pre;
		}

		$free_map = self::get_free_domains();
		if ( isset( $free_map[ $domain ] ) ) {
			return array(
				'blocked' => true,
				'domain'  => $domain,
				'source'  => 'free_list',
				'rule'    => $domain,
			);
		}

		// Check parent domains if subdomain blocking is enabled (e.g., sub.mailinator.com).
		if ( ! empty( $settings['block_subdomains'] ) ) {
			$labels = explode( '.', $domain );
			while ( count( $labels ) > 2 ) {
				array_shift( $labels );
				$parent = implode( '.', $labels );
				if ( isset( $free_map[ $parent ] ) ) {
					return array(
						'blocked' => true,
						'domain'  => $domain,
						'source'  => 'free_list_subdomain',
						'rule'    => $parent,
					);
				}
			}
		}

		/**
		 * Allow Pro module to evaluate extended 50,000+ database and custom blacklist.
		 *
		 * @param array  $result   Current evaluation result.
		 * @param string $domain   Normalized domain.
		 * @param array  $settings Plugin settings.
		 */
		return apply_filters( 'wpfh_teb_evaluate_domain', $result, $domain, $settings );
	}

	/**
	 * Validate WordPress standard user registration.
	 *
	 * @param WP_Error $errors               Registration errors.
	 * @param string   $sanitized_user_login Sanitized username.
	 * @param string   $user_email           Submitted email.
	 * @return WP_Error
	 */
	public function check_wp_registration( $errors, $sanitized_user_login, $user_email ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enabled'] ) ) {
			return $errors;
		}

		$eval = self::evaluate( $user_email );
		if ( $eval['blocked'] ) {
			WPFH_TEB_Settings::record_block( $eval['domain'], 'wp_registration', $eval['source'] );
			$errors->add( 'wpfh_teb_disposable_email', $settings['error_message'] );
		}

		return $errors;
	}

	/**
	 * Validate Multisite user signup.
	 *
	 * @param array $result Multisite signup validation array.
	 * @return array
	 */
	public function check_multisite_signup( $result ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $result['user_email'] ) ) {
			return $result;
		}

		$eval = self::evaluate( $result['user_email'] );
		if ( $eval['blocked'] && isset( $result['errors'] ) && is_wp_error( $result['errors'] ) ) {
			WPFH_TEB_Settings::record_block( $eval['domain'], 'multisite_signup', $eval['source'] );
			$result['errors']->add( 'user_email', $settings['error_message'] );
		}

		return $result;
	}

	/**
	 * Validate WooCommerce customer registration.
	 *
	 * @param WP_Error $errors   Registration errors.
	 * @param string   $username Username.
	 * @param string   $email    Email address.
	 * @return WP_Error
	 */
	public function check_woo_registration( $errors, $username, $email ) {
		$settings = WPFH_TEB_Settings::get_all();
		if ( empty( $settings['enabled'] ) || empty( $settings['block_woo_registration'] ) ) {
			return $errors;
		}

		$eval = self::evaluate( $email );
		if ( $eval['blocked'] ) {
			WPFH_TEB_Settings::record_block( $eval['domain'], 'woo_registration', $eval['source'] );
			$errors->add( 'wpfh_teb_disposable_email', $settings['error_message'] );
		}

		return $errors;
	}
}
