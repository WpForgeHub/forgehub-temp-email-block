<?php
/**
 * Settings, defaults, sanitization, stats, and log helpers for ForgeHub Temp Email Blocker.
 *
 * @package ForgeHub_Temp_Email_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WPFH_TEB_Settings
 */
class WPFH_TEB_Settings {

	/**
	 * Primary settings option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'wpfh_teb_settings';

	/**
	 * Stats option name.
	 *
	 * @var string
	 */
	const STATS_OPTION = 'wpfh_teb_stats';

	/**
	 * Logs option name (Pro).
	 *
	 * @var string
	 */
	const LOGS_OPTION = 'wpfh_teb_logs';

	/**
	 * Return default plugin settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enabled'                 => 1,
			'block_subdomains'        => 1,
			'block_woo_registration'  => 1,
			'error_message'           => __( 'Disposable or temporary email addresses are not allowed. Please use a permanent email address.', 'forgehub-temp-email-block' ),
			// Pro settings.
			'use_extended_database'   => 1,
			'block_woo_guest'         => 1,
			'enable_block_log'        => 1,
			'custom_blacklist'        => '',
			'custom_whitelist'        => '',
		);
	}

	/**
	 * Return merged settings.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::get_defaults();
		$existing = self::get_all();
		$input    = is_array( $input ) ? $input : array();
		$is_pro   = wpfh_teb_is_pro();

		$error_message = isset( $input['error_message'] ) ? sanitize_text_field( wp_unslash( $input['error_message'] ) ) : $defaults['error_message'];
		if ( '' === trim( $error_message ) ) {
			$error_message = $defaults['error_message'];
		}

		$clean = array(
			'enabled'                => ! empty( $input['enabled'] ) ? 1 : 0,
			'block_subdomains'       => ! empty( $input['block_subdomains'] ) ? 1 : 0,
			'block_woo_registration' => ! empty( $input['block_woo_registration'] ) ? 1 : 0,
			'error_message'          => $error_message,
			'use_extended_database'  => $is_pro ? ( ! empty( $input['use_extended_database'] ) ? 1 : 0 ) : (int) $existing['use_extended_database'],
			'block_woo_guest'        => $is_pro ? ( ! empty( $input['block_woo_guest'] ) ? 1 : 0 ) : (int) $existing['block_woo_guest'],
			'enable_block_log'       => $is_pro ? ( ! empty( $input['enable_block_log'] ) ? 1 : 0 ) : (int) $existing['enable_block_log'],
			'custom_blacklist'       => $is_pro ? self::sanitize_domain_list( isset( $input['custom_blacklist'] ) ? wp_unslash( $input['custom_blacklist'] ) : '' ) : (string) $existing['custom_blacklist'],
			'custom_whitelist'       => $is_pro ? self::sanitize_domain_list( isset( $input['custom_whitelist'] ) ? wp_unslash( $input['custom_whitelist'] ) : '' ) : (string) $existing['custom_whitelist'],
		);

		return $clean;
	}

	/**
	 * Sanitize newline-separated domain or wildcard list.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string
	 */
	public static function sanitize_domain_list( $raw ) {
		$lines = preg_split( '/[\r\n,]+/', (string) $raw );
		$clean = array();

		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$entry = strtolower( trim( sanitize_text_field( $line ) ) );
				$entry = ltrim( $entry, '@' );
				if ( '' === $entry ) {
					continue;
				}
				if ( preg_match( '/^(\*\.)?[a-z0-9][a-z0-9\-\.]+\.[a-z]{2,}$/', $entry ) ) {
					$clean[ $entry ] = true;
				}
			}
		}

		return implode( "\n", array_keys( $clean ) );
	}

	/**
	 * Parse a saved newline-separated list into an array of domains/patterns.
	 *
	 * @param string $raw Saved list string.
	 * @return array
	 */
	public static function parse_domain_list( $raw ) {
		if ( '' === trim( (string) $raw ) ) {
			return array();
		}
		$lines = preg_split( '/[\r\n]+/', (string) $raw );
		$out   = array();
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$entry = strtolower( trim( $line ) );
				if ( '' !== $entry ) {
					$out[] = $entry;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Return blocking statistics.
	 *
	 * @return array
	 */
	public static function get_stats() {
		$defaults = array(
			'total_blocked'      => 0,
			'today_date'         => gmdate( 'Y-m-d' ),
			'today_blocked'      => 0,
			'woo_guest_blocked'  => 0,
			'top_domains'        => array(),
		);
		$saved = get_option( self::STATS_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$stats = wp_parse_args( $saved, $defaults );
		if ( gmdate( 'Y-m-d' ) !== $stats['today_date'] ) {
			$stats['today_date']    = gmdate( 'Y-m-d' );
			$stats['today_blocked'] = 0;
		}
		return $stats;
	}

	/**
	 * Record a blocked registration or checkout attempt.
	 *
	 * @param string $domain  Matched email domain.
	 * @param string $context Context identifier (wp_registration, woo_registration, woo_guest_checkout, multisite_signup).
	 * @param string $source  Rule source (free_list, pro_list, custom_blacklist).
	 * @return void
	 */
	public static function record_block( $domain, $context = 'wp_registration', $source = 'free_list' ) {
		$domain = strtolower( sanitize_text_field( $domain ) );
		$stats  = self::get_stats();

		$stats['total_blocked'] = (int) $stats['total_blocked'] + 1;
		$stats['today_blocked'] = (int) $stats['today_blocked'] + 1;

		if ( 'woo_guest_checkout' === $context ) {
			$stats['woo_guest_blocked'] = (int) $stats['woo_guest_blocked'] + 1;
		}

		if ( '' !== $domain ) {
			if ( ! is_array( $stats['top_domains'] ) ) {
				$stats['top_domains'] = array();
			}
			$stats['top_domains'][ $domain ] = isset( $stats['top_domains'][ $domain ] ) ? (int) $stats['top_domains'][ $domain ] + 1 : 1;
			arsort( $stats['top_domains'] );
			$stats['top_domains'] = array_slice( $stats['top_domains'], 0, 15, true );
		}

		update_option( self::STATS_OPTION, $stats, false );

		if ( class_exists( 'WPFH_TEB_Plugin' ) ) {
			WPFH_TEB_Plugin::get_instance()->record_action();
		}

		/**
		 * Fires after a disposable email attempt is blocked.
		 *
		 * @param string $domain  Blocked domain.
		 * @param string $context Registration or checkout context.
		 * @param string $source  Matched rule source.
		 */
		do_action( 'wpfh_teb_email_blocked', $domain, $context, $source );
	}
}
