<?php
/**
 * Admin: menu, assets, shared UI and form handlers.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/handlers.php';
require_once __DIR__ . '/page-overview.php';
require_once __DIR__ . '/page-applications.php';
require_once __DIR__ . '/page-dealers.php';
require_once __DIR__ . '/page-pricing.php';
require_once __DIR__ . '/page-settings.php';
require_once __DIR__ . '/product-fields.php';

add_action( 'admin_menu', 'magna_wh_admin_menu', 60 );
add_action( 'admin_enqueue_scripts', 'magna_wh_admin_assets' );
add_filter( 'plugin_action_links_' . plugin_basename( MAGNA_WH_FILE ), 'magna_wh_action_links' );

/**
 * Menu.
 */
function magna_wh_admin_menu() {
	$cap     = 'manage_woocommerce';
	$counts  = magna_wh_application_counts();
	$pending = (int) $counts['pending'];
	$bubble  = $pending ? ' <span class="awaiting-mod count-' . $pending . '"><span class="pending-count">' . number_format_i18n( $pending ) . '</span></span>' : '';
	add_menu_page( __( 'Wholesale', 'magna-wholesale' ), __( 'Wholesale', 'magna-wholesale' ) . $bubble, $cap, 'magna-wholesale', 'magna_wh_page_overview', 'dashicons-store', 56 );
	add_submenu_page( 'magna-wholesale', __( 'Wholesale overview', 'magna-wholesale' ), __( 'Overview', 'magna-wholesale' ), $cap, 'magna-wholesale', 'magna_wh_page_overview' );
	add_submenu_page( 'magna-wholesale', __( 'Dealer applications', 'magna-wholesale' ), __( 'Applications', 'magna-wholesale' ) . $bubble, $cap, 'magna-wholesale-apps', 'magna_wh_page_applications' );
	add_submenu_page( 'magna-wholesale', __( 'Dealers', 'magna-wholesale' ), __( 'Dealers', 'magna-wholesale' ), $cap, 'magna-wholesale-dealers', 'magna_wh_page_dealers' );
	add_submenu_page( 'magna-wholesale', __( 'Dealer pricing', 'magna-wholesale' ), __( 'Pricing', 'magna-wholesale' ), $cap, 'magna-wholesale-pricing', 'magna_wh_page_pricing' );
	add_submenu_page( 'magna-wholesale', __( 'Wholesale settings', 'magna-wholesale' ), __( 'Settings', 'magna-wholesale' ), $cap, 'magna-wholesale-settings', 'magna_wh_page_settings' );
}

/**
 * Assets.
 *
 * @param string $hook Hook suffix.
 */
function magna_wh_admin_assets( $hook ) {
	$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$ours    = false !== strpos( (string) $hook, 'magna-wholesale' );
	$product = $screen && 'product' === $screen->id;
	if ( ! $ours && ! $product ) {
		return;
	}
	wp_enqueue_style( 'magna-wholesale-admin', MAGNA_WH_URL . 'assets/css/admin.css', array(), MAGNA_WH_VERSION );
	wp_add_inline_style( 'magna-wholesale-admin', magna_wh_style_vars() );
	if ( $ours ) {
		wp_enqueue_script( 'magna-wholesale-admin', MAGNA_WH_URL . 'assets/js/admin.js', array(), MAGNA_WH_VERSION, true );
		wp_localize_script(
			'magna-wholesale-admin',
			'magna_wh_admin',
			array(
				'confirmRemove'  => __( 'Remove dealer access for this account? Their customer account and orders stay.', 'magna-wholesale' ),
				'confirmDecline' => __( 'Decline this application and email the applicant?', 'magna-wholesale' ),
			)
		);
	}
}

/**
 * Settings link on the plugins screen.
 *
 * @param array $links Links.
 * @return array
 */
function magna_wh_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=magna-wholesale-settings' ) ) . '">' . esc_html__( 'Settings', 'magna-wholesale' ) . '</a>' );
	return $links;
}
