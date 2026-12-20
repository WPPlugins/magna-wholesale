<?php
/**
 * Tax exempt dealers. Per tier default with a per-dealer override.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_before_calculate_totals', 'magna_wh_apply_tax_exempt', 1 );
add_action( 'woocommerce_checkout_update_order_review', 'magna_wh_apply_tax_exempt', 99 );
add_action( 'woocommerce_checkout_create_order', 'magna_wh_order_meta', 20, 1 );
add_action( 'woocommerce_store_api_checkout_update_order_meta', 'magna_wh_order_meta', 20, 1 );
add_action( 'woocommerce_admin_order_data_after_billing_address', 'magna_wh_admin_order_box', 20, 1 );

/**
 * Is the dealer tax exempt right now?
 *
 * @param int $user_id User id.
 * @return bool
 */
function magna_wh_is_tax_exempt( $user_id ) {
	if ( ! magna_wh_user_tier( $user_id ) || ! magna_wh_dealer_flag( $user_id, 'tax' ) ) {
		return false;
	}
	/**
	 * Filters tax exemption (other plugins can end an exemption here).
	 *
	 * @param bool $exempt  Exempt.
	 * @param int  $user_id User id.
	 */
	return (bool) apply_filters( 'magna_wh_is_tax_exempt', true, $user_id );
}

/**
 * Set the WooCommerce customer as VAT / tax exempt for exempt dealers.
 */
function magna_wh_apply_tax_exempt() {
	$ctx = magna_wh_context();
	if ( ! $ctx || ! function_exists( 'WC' ) || ! WC()->customer ) {
		return;
	}
	WC()->customer->set_is_vat_exempt( magna_wh_is_tax_exempt( $ctx['user'] ) );
}

/**
 * Record the dealer tier and tax status on the order.
 *
 * @param WC_Order $order Order.
 */
function magna_wh_order_meta( $order ) {
	$ctx = magna_wh_context();
	if ( ! $ctx || ! $order instanceof WC_Order ) {
		return;
	}
	$tier = magna_wh_tier( $ctx['tier'] );
	$order->update_meta_data( '_magna_wh_tier', $ctx['tier'] );
	$order->update_meta_data( '_magna_wh_tier_name', $tier ? $tier['name'] : $ctx['tier'] );
	$order->update_meta_data( '_magna_wh_tax_exempt', magna_wh_is_tax_exempt( $ctx['user'] ) ? 'yes' : 'no' );
	if ( current_action() === 'woocommerce_store_api_checkout_update_order_meta' ) {
		$order->save();
	}
}

/**
 * Show dealer details on the admin order screen.
 *
 * @param WC_Order $order Order.
 */
function magna_wh_admin_order_box( $order ) {
	$tier = $order->get_meta( '_magna_wh_tier_name' );
	if ( ! $tier ) {
		return;
	}
	echo '<div class="mwh-order-box" style="margin-top:12px;padding:10px 12px;border-radius:8px;background:#f2f5ff;border:1px solid #d9e1ff">';
	echo '<strong>' . esc_html__( 'Wholesale order', 'magna-wholesale' ) . '</strong><br>';
	/* translators: %s: tier name. */
	echo esc_html( sprintf( __( 'Tier: %s', 'magna-wholesale' ), $tier ) ) . '<br>';
	echo esc_html( 'yes' === $order->get_meta( '_magna_wh_tax_exempt' ) ? __( 'Tax exempt: yes', 'magna-wholesale' ) : __( 'Tax exempt: no', 'magna-wholesale' ) );
	echo '</div>';
}
