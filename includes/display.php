<?php
/**
 * Storefront display: dealer price labels, hidden prices for guests, front assets.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_get_price_html', 'magna_wh_price_html', 99, 2 );
add_filter( 'woocommerce_sale_flash', 'magna_wh_sale_flash', 99, 3 );
add_filter( 'woocommerce_is_purchasable', 'magna_wh_is_purchasable', 99, 2 );
add_filter( 'woocommerce_variation_is_purchasable', 'magna_wh_is_purchasable', 99, 2 );
add_filter( 'woocommerce_loop_add_to_cart_link', 'magna_wh_loop_button', 99, 2 );
add_action( 'woocommerce_single_product_summary', 'magna_wh_single_hidden_cta', 31 );
add_action( 'wp_enqueue_scripts', 'magna_wh_front_assets' );
add_filter( 'body_class', 'magna_wh_body_class' );

/**
 * Price HTML.
 *
 * @param string     $html    Price HTML.
 * @param WC_Product $product Product.
 * @return string
 */
function magna_wh_price_html( $html, $product ) {
	$ctx = magna_wh_context();
	if ( ! $ctx ) {
		if ( magna_wh_price_hidden_for_viewer( $product ) ) {
			return '<span class="mwh-price mwh-price--hidden">' . esc_html( magna_wh_opt( 'hidden_text' ) ) . '</span>';
		}
		return $html;
	}
	$label = '<span class="mwh-badge">' . esc_html( magna_wh_opt( 'dealer_label' ) ) . '</span>';
	if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
		return '<span class="mwh-price mwh-price--dealer">' . $label . ' ' . $html . '</span>';
	}
	$r = magna_wh_resolve( $product, $ctx['tier'], $ctx['user'] );
	if ( null === $r['price'] ) {
		return $html;
	}
	$dealer = wc_get_price_to_display( $product, array( 'price' => $r['price'] ) );
	if ( magna_wh_opt( 'show_retail_strike', 1 ) && null !== $r['retail'] && $r['price'] < $r['retail'] ) {
		$retail = wc_get_price_to_display( $product, array( 'price' => $r['retail'] ) );
		$inner  = wc_format_sale_price( $retail, $dealer );
	} else {
		$inner = wc_price( $dealer );
	}
	return '<span class="mwh-price mwh-price--dealer">' . $label . ' ' . $inner . $product->get_price_suffix() . '</span>';
}

/**
 * Hide the "Sale!" flash for dealers: the dealer badge already explains the price.
 *
 * @param string     $html    Flash HTML.
 * @param WP_Post    $post    Post.
 * @param WC_Product $product Product.
 * @return string
 */
function magna_wh_sale_flash( $html, $post, $product ) {
	if ( magna_wh_context() && $product instanceof WC_Product ) {
		$o = $product->get_sale_price( 'edit' );
		if ( '' === $o || ! $product->is_on_sale( 'edit' ) ) {
			return '';
		}
	}
	return $html;
}

/**
 * Hidden prices are not purchasable.
 *
 * @param bool       $ok      Purchasable.
 * @param WC_Product $product Product.
 * @return bool
 */
function magna_wh_is_purchasable( $ok, $product ) {
	if ( $ok && ! magna_wh_context() && magna_wh_price_hidden_for_viewer( $product ) ) {
		return false;
	}
	return $ok;
}

/**
 * Loop button for hidden prices: send shoppers to log in or apply.
 *
 * @param string     $html    Button HTML.
 * @param WC_Product $product Product.
 * @return string
 */
function magna_wh_loop_button( $html, $product ) {
	if ( magna_wh_context() || ! magna_wh_price_hidden_for_viewer( $product ) ) {
		return $html;
	}
	return '<a class="button mwh-login-btn" href="' . esc_url( magna_wh_login_url() ) . '">' . esc_html__( 'Log in to buy', 'magna-wholesale' ) . '</a>';
}

/**
 * Login / apply links under the price on a hidden single product.
 */
function magna_wh_single_hidden_cta() {
	global $product;
	if ( ! $product instanceof WC_Product || magna_wh_context() || ! magna_wh_price_hidden_for_viewer( $product ) ) {
		return;
	}
	echo '<div class="mwh mwh-cta">';
	echo '<a class="button mwh-btn" href="' . esc_url( magna_wh_login_url() ) . '">' . esc_html__( 'Log in', 'magna-wholesale' ) . '</a>';
	$apply = magna_wh_page_url( 'application_page' );
	if ( $apply ) {
		echo ' <a class="mwh-link" href="' . esc_url( $apply ) . '">' . esc_html__( 'Apply for a dealer account', 'magna-wholesale' ) . '</a>';
	}
	echo '</div>';
}

/**
 * Login URL that returns to the current page.
 *
 * @return string
 */
function magna_wh_login_url() {
	$account = wc_get_page_permalink( 'myaccount' );
	return $account ? $account : wp_login_url();
}

/**
 * Front assets on store pages and on pages with our shortcodes.
 */
function magna_wh_front_assets() {
	wp_register_style( 'magna-wholesale', MAGNA_WH_URL . 'assets/css/front.css', array(), MAGNA_WH_VERSION );
	wp_add_inline_style( 'magna-wholesale', magna_wh_style_vars() );
	wp_register_script( 'magna-wholesale-cart', MAGNA_WH_URL . 'assets/js/cart.js', array(), MAGNA_WH_VERSION, true );
	if ( magna_wh_needs_assets() ) {
		wp_enqueue_style( 'magna-wholesale' );
	}
}

/**
 * Does this page need the front stylesheet?
 *
 * @return bool
 */
function magna_wh_needs_assets() {
	if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) {
		return true;
	}
	$post = get_post();
	if ( $post && magna_wh_post_has_form( $post ) ) {
		return true;
	}
	return (bool) magna_wh_context();
}

/**
 * Body class for dealers (lets themes style dealer views).
 *
 * @param array $classes Classes.
 * @return array
 */
function magna_wh_body_class( $classes ) {
	if ( magna_wh_context() ) {
		$classes[] = 'mwh-dealer';
	}
	return $classes;
}
