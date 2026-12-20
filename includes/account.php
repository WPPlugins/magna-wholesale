<?php
/**
 * My Account: a "Dealer account" tab with the dealer's prices and minimum at a glance.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_account_menu_items', 'magna_wh_account_menu', 20 );
add_action( 'woocommerce_account_magna-dealer-account_endpoint', 'magna_wh_account_page' );
add_filter( 'woocommerce_get_query_vars', 'magna_wh_account_query_var' );
add_filter( 'woocommerce_endpoint_magna-dealer-account_title', 'magna_wh_account_title' );
add_action( 'woocommerce_account_magna-dealer-quick-order_endpoint', 'magna_wh_account_quick_order' );
add_filter( 'woocommerce_endpoint_magna-dealer-quick-order_title', 'magna_wh_account_quick_title' );
add_action( 'init', 'magna_wh_account_endpoints' );

/**
 * Rewrite endpoints for the account tabs.
 */
function magna_wh_account_endpoints() {
	add_rewrite_endpoint( 'magna-dealer-quick-order', EP_ROOT | EP_PAGES );
}

/**
 * Quick order tab title.
 *
 * @return string
 */
function magna_wh_account_quick_title() {
	return __( 'Quick order', 'magna-wholesale' );
}

/**
 * Quick order inside My Account (always available to dealers, even without a Quick order page).
 */
function magna_wh_account_quick_order() {
	$page = magna_wh_page_url( 'quick_order_page' );
	if ( $page && magna_wh_user_tier() ) {
		echo '<p class="mwh-fine"><a href="' . esc_url( $page ) . '">' . esc_html__( 'Open quick order on its own page', 'magna-wholesale' ) . ' →</a></p>';
	}
	echo magna_wh_quick_order_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output is escaped.
}

/**
 * Register the endpoint with WooCommerce.
 *
 * @param array $vars Query vars.
 * @return array
 */
function magna_wh_account_query_var( $vars ) {
	$vars['magna-dealer-account']     = 'magna-dealer-account';
	$vars['magna-dealer-quick-order'] = 'magna-dealer-quick-order';
	return $vars;
}

/**
 * Tab title.
 *
 * @return string
 */
function magna_wh_account_title() {
	return __( 'Dealer account', 'magna-wholesale' );
}

/**
 * Add the tab for dealers.
 *
 * @param array $items Menu items.
 * @return array
 */
function magna_wh_account_menu( $items ) {
	if ( ! magna_wh_user_tier() ) {
		return $items;
	}
	$out = array();
	foreach ( $items as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'dashboard' === $k ) {
			$out['magna-dealer-account']     = __( 'Dealer account', 'magna-wholesale' );
			$out['magna-dealer-quick-order'] = __( 'Quick order', 'magna-wholesale' );
		}
	}
	if ( ! isset( $out['magna-dealer-account'] ) ) {
		$out['magna-dealer-account']     = __( 'Dealer account', 'magna-wholesale' );
		$out['magna-dealer-quick-order'] = __( 'Quick order', 'magna-wholesale' );
	}
	return $out;
}

/**
 * Tab content.
 */
function magna_wh_account_page() {
	$uid  = get_current_user_id();
	$slug = magna_wh_user_tier( $uid );
	wp_enqueue_style( 'magna-wholesale' );
	echo '<div class="mwh mwh-account">';
	if ( ! $slug ) {
		$open = magna_wh_open_application_for_user( $uid );
		if ( $open ) {
			echo magna_wh_pending_card( $open ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			return;
		}
		echo '<div class="mwh-card"><p>' . esc_html__( 'This account is not a dealer account yet.', 'magna-wholesale' ) . '</p>';
		$apply = magna_wh_page_url( 'application_page' );
		if ( $apply ) {
			echo '<p><a class="mwh-btn" href="' . esc_url( $apply ) . '">' . esc_html__( 'Apply for a dealer account', 'magna-wholesale' ) . '</a></p>';
		}
		echo '</div></div>';
		return;
	}
	$tier = magna_wh_tier( $slug );
	$min  = magna_wh_dealer_minimum( $uid );
	echo '<div class="mwh-account__head"><span class="mwh-badge">' . esc_html( $tier['name'] ) . '</span><h3>' . esc_html( magna_wh_dealer_name( $uid ) ) . '</h3></div>';
	echo '<div class="mwh-stats">';
	$min_txt = array();
	if ( $min['amount'] > 0 ) {
		$min_txt[] = magna_wh_money( $min['amount'] );
	}
	if ( $min['qty'] > 0 ) {
		/* translators: %d: items. */
		$min_txt[] = sprintf( _n( '%d item', '%d items', $min['qty'], 'magna-wholesale' ), $min['qty'] );
	}
	magna_wh_stat( __( 'Minimum order', 'magna-wholesale' ), $min_txt ? implode( ' + ', $min_txt ) : __( 'None', 'magna-wholesale' ) );
	magna_wh_stat( __( 'Tax exempt', 'magna-wholesale' ), magna_wh_is_tax_exempt( $uid ) ? __( 'Yes', 'magna-wholesale' ) : __( 'No', 'magna-wholesale' ) );
	echo '</div>';
	do_action( 'magna_wh_account_after_stats', $uid );
	$q = magna_wh_quick_order_url();
	echo '<p class="mwh-actions"><a class="mwh-btn" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Shop with dealer prices', 'magna-wholesale' ) . '</a>';
	if ( $q ) {
		echo ' <a class="mwh-btn mwh-btn--ghost" href="' . esc_url( $q ) . '">' . esc_html__( 'Quick order', 'magna-wholesale' ) . '</a>';
	}
	echo '</p></div>';
}

/**
 * Stat tile.
 *
 * @param string $label Label.
 * @param string $value Value.
 */
function magna_wh_stat( $label, $value ) {
	echo '<div class="mwh-stat"><span class="mwh-stat__label">' . esc_html( $label ) . '</span><span class="mwh-stat__value">' . esc_html( $value ) . '</span></div>';
}
