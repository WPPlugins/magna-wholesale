<?php
/**
 * Minimum order (amount and / or item count) per tier with an optional per-dealer override.
 * Enforced in the classic cart and checkout and in the Store API (block cart and checkout).
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_check_cart_items', 'magna_wh_check_minimum_classic' );
add_filter( 'woocommerce_order_button_html', 'magna_wh_minimum_order_button', 20 );
add_action( 'woocommerce_cart_has_errors', 'magna_wh_minimum_banner_echo' );
add_action( 'woocommerce_store_api_cart_errors', 'magna_wh_check_minimum_store_api', 10, 2 );
add_action( 'woocommerce_before_cart_table', 'magna_wh_minimum_banner_echo' );
add_action( 'woocommerce_before_checkout_form', 'magna_wh_minimum_banner_echo', 5 );
add_filter( 'render_block_woocommerce/cart', 'magna_wh_minimum_banner_block', 10, 1 );
add_filter( 'render_block_woocommerce/checkout', 'magna_wh_minimum_banner_block', 10, 1 );
add_filter( 'body_class', 'magna_wh_minimum_body_class' );
add_action( 'woocommerce_proceed_to_checkout', 'magna_wh_minimum_classic_checkout_note', 5 );
add_action( 'woocommerce_before_calculate_totals', 'magna_wh_normalize_quantities', 0 );
add_filter( 'rest_request_before_callbacks', 'magna_wh_note_rest_route', 10, 3 );
if ( did_action( 'woocommerce_blocks_loaded' ) ) {
	magna_wh_minimum_store_api_data();
} else {
	add_action( 'woocommerce_blocks_loaded', 'magna_wh_minimum_store_api_data' );
}

/**
 * Most units of one product per cart line for dealers (matches the block cart and Store API).
 *
 * @return int
 */
function magna_wh_max_line_qty() {
	return (int) apply_filters( 'magna_wh_max_line_qty', 9999 );
}

/**
 * Dealer carts: whole-number quantities (unless the store sells in fractions) and at most 9,999 per
 * line, so the line total, the item count and the minimum check always agree.
 *
 * @param WC_Cart $cart Cart.
 */
function magna_wh_normalize_quantities( $cart ) {
	if ( ! $cart || ! magna_wh_context() ) {
		return;
	}
	$max = magna_wh_max_line_qty();
	foreach ( $cart->cart_contents as $key => $item ) {
		$q = isset( $item['quantity'] ) ? $item['quantity'] : 0;
		$n = wc_stock_amount( $q );
		if ( (float) $n !== (float) $q ) {
			$n = max( 1, $n );
		}
		if ( $max > 0 && $n > $max ) {
			$n = $max;
			if ( ! wp_doing_ajax() && function_exists( 'wc_add_notice' ) && ! wc_has_notice( magna_wh_max_qty_message(), 'notice' ) && ! WC()->is_rest_api_request() ) {
				wc_add_notice( magna_wh_max_qty_message(), 'notice' );
			}
		}
		if ( (float) $n !== (float) $q ) {
			$cart->cart_contents[ $key ]['quantity'] = $n;
		}
	}
}

/**
 * Quantity cap message.
 *
 * @return string
 */
function magna_wh_max_qty_message() {
	/* translators: %s: number such as 9,999. */
	return sprintf( __( 'You can order up to %s of one item per line. For more, please contact us.', 'magna-wholesale' ), number_format_i18n( magna_wh_max_line_qty() ) );
}

/**
 * Remember the Store API route being served (cart errors are only added when placing the order).
 *
 * @param mixed           $response Response.
 * @param array           $handler  Handler.
 * @param WP_REST_Request $request  Request.
 * @return mixed
 */
function magna_wh_note_rest_route( $response, $handler, $request ) {
	$GLOBALS['magna_wh_rest'] = array( $request->get_method(), $request->get_route() );
	return $response;
}

/**
 * Is the current request a Store API "place order"?
 *
 * @return bool
 */
function magna_wh_is_place_order_request() {
	$r = isset( $GLOBALS['magna_wh_rest'] ) ? $GLOBALS['magna_wh_rest'] : null;
	return $r && 'POST' === $r[0] && (bool) preg_match( '#^/wc/store(/v\d+)?/checkout/?$#', $r[1] );
}

/**
 * Add the dealer minimum to the Store API cart (extensions.magna-wholesale.minimum) so the block
 * cart and checkout redraw the banner from the server's own numbers after every change.
 */
function magna_wh_minimum_store_api_data() {
	if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
		return;
	}
	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
			'namespace'       => 'magna-wholesale',
			'data_callback'   => 'magna_wh_minimum_store_api_payload',
			'schema_callback' => function () {
				return array(
					'minimum' => array(
						'description' => __( 'Dealer minimum order status.', 'magna-wholesale' ),
						'type'        => array( 'object', 'null' ),
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				);
			},
			'schema_type'     => ARRAY_A,
		)
	);
}

/**
 * Store API payload.
 *
 * @return array
 */
function magna_wh_minimum_store_api_payload() {
	$cart = function_exists( 'WC' ) ? WC()->cart : null;
	$st   = $cart ? magna_wh_minimum_status( $cart ) : null;
	if ( ! $st ) {
		return array( 'minimum' => null );
	}
	return array(
		'minimum' => array(
			'ok'      => (bool) $st['ok'],
			'empty'   => $cart->is_empty(),
			'pct'     => (int) $st['pct'],
			'message' => $st['message'],
		),
	);
}

/**
 * Minimum status for the current dealer cart.
 *
 * @param WC_Cart|null $cart Cart.
 * @return array|null Null when no minimum applies.
 */
function magna_wh_minimum_status( $cart = null ) {
	$ctx = magna_wh_context();
	if ( ! $ctx ) {
		return null;
	}
	$min = magna_wh_dealer_minimum( $ctx['user'] );
	if ( $min['amount'] <= 0 && $min['qty'] <= 0 ) {
		return null;
	}
	$cart = $cart ? $cart : ( function_exists( 'WC' ) ? WC()->cart : null );
	if ( ! $cart ) {
		return null;
	}
	$subtotal = (float) $cart->get_subtotal();
	$items    = 0;
	foreach ( $cart->get_cart() as $item ) {
		$items += (float) $item['quantity'];
	}
	$short_a = $min['amount'] > 0 ? max( 0, $min['amount'] - $subtotal ) : 0;
	$short_q = $min['qty'] > 0 ? (int) max( 0, ceil( $min['qty'] - $items ) ) : 0;
	$parts   = array();
	if ( $short_a > 0 ) {
		/* translators: %s: money amount. */
		$parts[] = sprintf( __( 'add %s more', 'magna-wholesale' ), magna_wh_money( $short_a ) );
	}
	if ( $short_q > 0 ) {
		/* translators: %d: number of items. */
		$parts[] = sprintf( _n( 'add %d more item', 'add %d more items', $short_q, 'magna-wholesale' ), $short_q );
	}
	$need = array();
	if ( $min['amount'] > 0 ) {
		$need[] = magna_wh_money( $min['amount'] );
	}
	if ( $min['qty'] > 0 ) {
		/* translators: %d: number of items. */
		$need[] = sprintf( _n( '%d item', '%d items', $min['qty'], 'magna-wholesale' ), $min['qty'] );
	}
	$need_txt = implode( ' ' . __( 'and', 'magna-wholesale' ) . ' ', $need );
	$pct      = 100;
	if ( $min['amount'] > 0 ) {
		$pct = min( $pct, (int) floor( 100 * $subtotal / $min['amount'] ) );
	}
	if ( $min['qty'] > 0 ) {
		$pct = min( $pct, (int) floor( 100 * $items / $min['qty'] ) );
	}
	$short_a = round( $short_a, wc_get_price_decimals() );
	$ok      = ( 0.0 === (float) $short_a ) && ( 0 === $short_q ) && ( $min['qty'] <= 0 || $items >= $min['qty'] );
	return array(
		'ok'       => $ok,
		'amount'   => $min['amount'],
		'qty'      => $min['qty'],
		'subtotal' => $subtotal,
		'items'    => $items,
		'pct'      => max( 0, min( 100, $pct ) ),
		'message'  => $ok
			/* translators: %s: minimum, for example "$250.00 and 10 items". */
			? sprintf( __( 'Dealer minimum of %s reached. You are ready to check out.', 'magna-wholesale' ), $need_txt )
			/* translators: 1: minimum, 2: what is missing. */
			: sprintf( __( 'Dealer orders need at least %1$s. To check out, %2$s.', 'magna-wholesale' ), $need_txt, implode( ' ' . __( 'and', 'magna-wholesale' ) . ' ', $parts ) ),
	);
}

/**
 * Classic cart / checkout: block checkout with a notice.
 */
function magna_wh_check_minimum_classic() {
	$st = magna_wh_minimum_status();
	if ( ! $st || $st['ok'] || ! WC()->cart || WC()->cart->is_empty() ) {
		return;
	}
	// The banner already explains the minimum on the cart and checkout pages. The error notice is only
	// added when the dealer actually tries to place the order (classic checkout submit).
	// phpcs:disable WordPress.Security.NonceVerification -- read-only check; WooCommerce verifies the checkout nonce.
	$placing = ( isset( $_GET['wc-ajax'] ) && 'checkout' === sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) ) || ( is_checkout() && isset( $_POST['woocommerce_checkout_place_order'] ) );
	// phpcs:enable
	if ( $placing ) {
		wc_add_notice( magna_wh_minimum_not_placed( $st ), 'error', array( 'id' => 'mwh-minimum' ) );
	}
}

/**
 * Classic checkout under the minimum: the Place order button is replaced by the locked note.
 *
 * @param string $html Button HTML.
 * @return string
 */
function magna_wh_minimum_order_button( $html ) {
	$st = magna_wh_minimum_status();
	if ( ! $st || $st['ok'] || ! WC()->cart || WC()->cart->is_empty() ) {
		return $html;
	}
	return magna_wh_minimum_locked_note();
}

/**
 * Error text when an order under the minimum is submitted.
 *
 * @param array $st Status.
 * @return string
 */
function magna_wh_minimum_not_placed( $st ) {
	/* translators: %s: what is missing, e.g. "Dealer orders need at least $250.00. To check out, add $130.00 more." */
	return sprintf( __( 'Your order was not placed. %s', 'magna-wholesale' ), $st['message'] );
}

/**
 * Store API: return a cart error so the block checkout cannot place the order.
 *
 * @param WP_Error $errors Errors.
 * @param WC_Cart  $cart   Cart.
 */
function magna_wh_check_minimum_store_api( $errors, $cart ) {
	if ( ! magna_wh_is_place_order_request() ) {
		return; // Cart responses carry the status in extensions.magna-wholesale instead (one message, not two).
	}
	$st = magna_wh_minimum_status( $cart );
	if ( $st && ! $st['ok'] && ! $cart->is_empty() ) {
		$errors->add( 'magna_wh_minimum', magna_wh_minimum_not_placed( $st ) );
	}
}

/**
 * Banner HTML with a progress bar.
 *
 * @return string
 */
function magna_wh_minimum_banner() {
	$st = magna_wh_minimum_status();
	if ( ! $st ) {
		return '';
	}
	wp_enqueue_style( 'magna-wholesale' );
	wp_enqueue_script( 'magna-wholesale-cart' );
	$empty = ! WC()->cart || WC()->cart->is_empty();
	$cls   = $st['ok'] ? 'is-ok' : 'is-short';
	// Settings ride on the element itself (no inline script), so page optimizers cannot strip them.
	$cfg = array( 'locked' => __( 'Checkout unlocks when your order reaches the dealer minimum.', 'magna-wholesale' ) );
	return '<div class="mwh mwh-minimum ' . esc_attr( $cls ) . '" role="status" aria-live="polite" data-mwh-minimum="' . esc_attr( wp_json_encode( $cfg ) ) . '"' . ( $empty ? ' hidden' : '' ) . '>'
		. '<div class="mwh-minimum__text">' . esc_html( $st['message'] ) . '</div>'
		. '<div class="mwh-minimum__bar" aria-hidden="true"><span style="width:' . (int) $st['pct'] . '%"></span></div>'
		. '</div>';
}

/**
 * Server-rendered locked note after the block cart's checkout button area (cart page only), so the note
 * shows even when an optimizer drops inline script data (LiteSpeed on some hosts) and cart.js cannot run.
 *
 * @param string $content Block HTML.
 * @return string
 */
function magna_wh_minimum_block_cart_note( $content ) {
	static $done = false;
	if ( $done || false === strpos( $content, 'wc-block-cart__submit' ) || ! is_cart() || ! WC()->cart || WC()->cart->is_empty() ) {
		return $content;
	}
	$st = magna_wh_minimum_status();
	if ( ! $st || $st['ok'] ) {
		return $content;
	}
	$done = true;
	return $content . magna_wh_minimum_locked_note();
}
add_filter( 'render_block', 'magna_wh_minimum_block_cart_note', 10, 1 );

/**
 * Locked note markup.
 *
 * @return string
 */
function magna_wh_minimum_locked_note() {
	return '<p class="mwh mwh-checkout-locked" data-mwh-checkout-note>' . esc_html__( 'Checkout unlocks when your order reaches the dealer minimum.', 'magna-wholesale' ) . '</p>';
}

/**
 * Echo the banner (classic templates).
 */
function magna_wh_minimum_banner_echo() {
	static $done = array();
	$hook        = current_action();
	// Once per hook: woocommerce_cart_has_errors and the cart table can both fire on one page.
	if ( isset( $done['any'] ) && 'woocommerce_cart_has_errors' === $hook ) {
		return;
	}
	if ( isset( $done[ $hook ] ) ) {
		return;
	}
	$done[ $hook ] = true;
	$done['any']   = true;
	echo magna_wh_minimum_banner(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in magna_wh_minimum_banner().
}

/**
 * Prepend the banner to the cart / checkout block.
 *
 * @param string $content Block HTML.
 * @return string
 */
function magna_wh_minimum_banner_block( $content ) {
	return magna_wh_minimum_banner() . $content;
}

/**
 * Body class while the cart is under the dealer minimum, so the cart's checkout button is hidden.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function magna_wh_minimum_body_class( $classes ) {
	if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) && WC()->cart && ! WC()->cart->is_empty() ) {
		$st = magna_wh_minimum_status();
		if ( $st && ! $st['ok'] ) {
			$classes[] = 'mwh-min-short';
			// Translated text for the CSS-drawn locked note (block carts rendered in the browser, e.g. WooCommerce 10.x).
			add_filter( 'language_attributes', 'magna_wh_minimum_locked_attr' );
		}
	}
	return $classes;
}


/**
 * Classic cart: short note where the checkout button was.
 */
function magna_wh_minimum_classic_checkout_note() {
	$st = magna_wh_minimum_status();
	if ( $st && ! $st['ok'] && WC()->cart && ! WC()->cart->is_empty() ) {
		echo magna_wh_minimum_locked_note(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
	}
}

/**
 * Adds the data-mwh-locked attribute on <html> with the locked-note text, read by front.css.
 *
 * @param string $output Language attributes.
 * @return string
 */
function magna_wh_minimum_locked_attr( $output ) {
	return $output . ' data-mwh-locked="' . esc_attr( __( 'Checkout unlocks when your order reaches the dealer minimum.', 'magna-wholesale' ) ) . '"';
}
