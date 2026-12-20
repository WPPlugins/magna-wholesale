<?php
/**
 * Start-up: load the plugin once WooCommerce is available.
 *
 * Kept out of the main file so a second copy of the plugin (the Pro edition next to the free one)
 * returns early without declaring these functions twice.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Load the plugin once WooCommerce is available.
 */
function magna_wh_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'magna_wh_notice_needs_woo' );
		return;
	}
	$files = array( 'pricing', 'price-filter', 'display', 'cache', 'minimum', 'tax', 'emails', 'dealers', 'applications', 'account', 'quick-order', 'blocks' );
	foreach ( $files as $file ) {
		require_once MAGNA_WH_DIR . 'includes/' . $file . '.php';
	}
	if ( is_admin() ) {
		require_once MAGNA_WH_DIR . 'includes/admin/admin.php';
	}
	magna_wh_maybe_upgrade();
	do_action( 'magna_wh_loaded' );
}

/**
 * Admin notice when WooCommerce is missing.
 */
function magna_wh_notice_needs_woo() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Magna Wholesale needs WooCommerce. Install and activate WooCommerce to use it.', 'magna-wholesale' ) . '</p></div>';
}
