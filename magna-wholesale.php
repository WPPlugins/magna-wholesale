<?php
/**
 * Plugin Name:          Magna Wholesale
 * Description:          Wholesale and dealer accounts for WooCommerce: a business application form, a one-click approval desk, dealer pricing with clear precedence, minimum orders and a quick order list.
 * Version:              1.0.3
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Magna WebWorks
 * Author URI:           https://magnawebworks.com/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          magna-wholesale
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;


if ( defined( 'MAGNA_WH_VERSION' ) ) {
	// Another copy of Magna Wholesale is already running (never load two).
	return;
}

define( 'MAGNA_WH_VERSION', '1.0.3' );
define( 'MAGNA_WH_FILE', __FILE__ );
define( 'MAGNA_WH_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGNA_WH_URL', plugin_dir_url( __FILE__ ) );

require_once MAGNA_WH_DIR . 'includes/functions.php';
require_once MAGNA_WH_DIR . 'includes/install.php';
require_once MAGNA_WH_DIR . 'includes/boot.php';

register_activation_hook( __FILE__, 'magna_wh_activate' );
register_deactivation_hook( __FILE__, 'magna_wh_deactivate' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', 'magna_wh_boot', 20 );
