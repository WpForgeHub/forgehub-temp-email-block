<?php
/**
 * Uninstall cleanup for ForgeHub Temp Email & Fake User Blocker.
 *
 * @package ForgeHub_Temp_Email_Block
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_teb_settings' );
delete_option( 'wpfh_teb_stats' );
delete_option( 'wpfh_teb_logs' );
delete_option( 'wpfh_teb_review_nudge' );
