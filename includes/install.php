<?php
/**
 * Activation and upgrades.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activation: defaults, endpoint, private folder.
 */
function magna_wh_activate() {
	if ( false === get_option( 'magna_wh_settings', false ) ) {
		add_option( 'magna_wh_settings', magna_wh_default_settings(), '', true );
	}
	if ( false === get_option( 'magna_wh_tiers', false ) ) {
		add_option( 'magna_wh_tiers', magna_wh_default_tiers(), '', true );
	}
	if ( false === get_option( 'magna_wh_rules', false ) ) {
		add_option( 'magna_wh_rules', array(), '', true );
	}
	add_rewrite_endpoint( 'magna-dealer-account', EP_ROOT | EP_PAGES );
	add_rewrite_endpoint( 'magna-dealer-quick-order', EP_ROOT | EP_PAGES );
	flush_rewrite_rules( false );
	update_option( 'magna_wh_db_version', MAGNA_WH_VERSION, true );
}

/**
 * Deactivation: clear scheduled sends and rewrite rules. Data stays.
 */
function magna_wh_deactivate() {
	wp_clear_scheduled_hook( 'magna_wh_send_held' );
	flush_rewrite_rules( false );
}

/**
 * Run light upgrades when the version changes.
 */
function magna_wh_maybe_upgrade() {
	if ( get_option( 'magna_wh_db_version' ) === MAGNA_WH_VERSION ) {
		return;
	}
	/**
	 * Runs once after the plugin version changes (add-ons hook their data upgrades here).
	 *
	 * @param string $from Previous version ('' on a fresh install).
	 */
	do_action( 'magna_wh_upgraded', (string) get_option( 'magna_wh_db_version', '' ) );
	update_option( 'magna_wh_db_version', MAGNA_WH_VERSION, true );
	update_option( 'magna_wh_flush_rewrite', 1, true );
}
