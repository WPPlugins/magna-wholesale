<?php
/**
 * Quick order ([magna_wholesale_quick_order]): type or paste SKUs and quantities, see live dealer
 * prices and stock, then add everything to the cart in one step.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'magna_wholesale_quick_order', 'magna_wh_quick_order_shortcode' );
add_action( 'rest_api_init', 'magna_wh_quick_routes' );
add_action( 'wp_loaded', 'magna_wh_quick_add_to_cart', 25 );

/**
 * Max lines per quick order.
 *
 * @return int
 */
function magna_wh_quick_limit() {
	return max( 1, (int) apply_filters( 'magna_wh_quick_limit', 300 ) );
}

/**
 * May this product (or variation) be shown to a visitor? Both the product and, for a variation,
 * its parent must be published and not password protected.
 *
 * @param WC_Product|false|null $p Product.
 * @return bool
 */
function magna_wh_quick_visible( $p ) {
	if ( ! $p instanceof WC_Product ) {
		return false;
	}
	$ids = array( $p->get_id() );
	if ( $p->get_parent_id() ) {
		$ids[] = $p->get_parent_id();
	}
	foreach ( $ids as $id ) {
		if ( 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Can the current visitor use quick order?
 *
 * @return bool
 */
function magna_wh_quick_allowed() {
	if ( magna_wh_context() ) {
		return true;
	}
	return 'everyone' === magna_wh_opt( 'quick_order_access', 'dealers' ) && 'everyone' === magna_wh_opt( 'price_visibility', 'everyone' );
}

/**
 * REST routes.
 */
function magna_wh_quick_routes() {
	register_rest_route(
		'magna-wholesale/v1',
		'/lookup',
		array(
			'methods'             => 'GET',
			'callback'            => 'magna_wh_rest_lookup',
			'permission_callback' => 'magna_wh_quick_allowed',
			'args'                => array(
				'codes' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
	do_action( 'magna_wh_quick_routes' );
}

/**
 * Product summary for the quick order table.
 *
 * @param WC_Product $p       Product.
 * @param string     $matched How it matched: sku|name.
 * @return array
 */
function magna_wh_quick_item( $p, $matched = 'sku' ) {
	$img     = wp_get_attachment_image_url( $p->get_image_id() ? $p->get_image_id() : ( $p->get_parent_id() ? wc_get_product( $p->get_parent_id() )->get_image_id() : 0 ), 'woocommerce_gallery_thumbnail' );
	$price   = (float) wc_get_price_to_display( $p );
	$stock   = $p->get_stock_status();
	$addable = $p->is_purchasable() && $p->is_in_stock() && ! $p->is_type( 'variable' ) && ! $p->is_type( 'grouped' ) && ! $p->is_type( 'external' );
	$note    = '';
	if ( $p->is_type( 'variable' ) ) {
		$note = __( 'Pick an option on the product page', 'magna-wholesale' );
	} elseif ( ! $p->is_in_stock() ) {
		$note = __( 'Out of stock', 'magna-wholesale' );
	} elseif ( ! $p->is_purchasable() ) {
		$note = __( 'Not available to order', 'magna-wholesale' );
	}
	$retail = magna_wh_retail( $p );
	return array(
		'id'      => $p->get_id(),
		'sku'     => $p->get_sku(),
		'name'    => wp_strip_all_tags( $p->get_name() ),
		'url'     => $p->get_permalink(),
		'img'     => $img ? $img : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' ),
		'price'   => $price,
		'retail'  => null === $retail ? null : (float) wc_get_price_to_display( $p, array( 'price' => $retail ) ),
		'display' => magna_wh_money( $price ),
		'stock'   => $stock,
		'qty'     => $p->managing_stock() ? (int) $p->get_stock_quantity() : null,
		'addable' => $addable,
		'note'    => $note,
		'matched' => $matched,
		'min'     => 1,
	);
}

/**
 * Look up many codes (SKUs).
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response
 */
function magna_wh_rest_lookup( $req ) {
	$codes = array_slice( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $req->get_param( 'codes' ) ) ) ) ), 0, magna_wh_quick_limit() );
	$out   = array();
	foreach ( $codes as $code ) {
		$code         = wc_clean( $code );
		$id           = wc_get_product_id_by_sku( $code );
		$p            = $id ? wc_get_product( $id ) : null;
		$how          = 'sku';
		$out[ $code ] = magna_wh_quick_visible( $p ) ? magna_wh_quick_item( $p, $how ) : null;
	}
	$res = rest_ensure_response(
		array(
			'items' => $out,
			'limit' => magna_wh_quick_limit(),
		)
	);
	$res->header( 'Cache-Control', 'no-store, private' );
	return $res;
}

/**
 * Add the posted lines to the cart.
 */
function magna_wh_quick_add_to_cart() {
	if ( empty( $_POST['magna_wh_quick'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
		return;
	}
	if ( ! isset( $_POST['_mwh_quick'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mwh_quick'] ) ), 'magna_wh_quick' ) ) {
		wc_add_notice( __( 'This page expired. Please try again.', 'magna-wholesale' ), 'error' );
		return;
	}
	if ( ! magna_wh_quick_allowed() ) {
		return;
	}
	$lines = isset( $_POST['mwh_line'] ) ? (array) wp_unslash( $_POST['mwh_line'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast below.
	$lines = array_slice( $lines, 0, magna_wh_quick_limit() );
	$added = 0;
	$fail  = array();
	foreach ( $lines as $line ) {
		$id  = isset( $line['id'] ) ? absint( $line['id'] ) : 0;
		$qty = isset( $line['qty'] ) ? absint( $line['qty'] ) : 0;
		if ( ! $id || ! $qty ) {
			continue;
		}
		$p = wc_get_product( $id );
		if ( ! magna_wh_quick_visible( $p ) ) {
			continue;
		}
		$ok = false;
		if ( $p->is_type( 'variation' ) ) {
			$ok = WC()->cart->add_to_cart( $p->get_parent_id(), $qty, $id, $p->get_variation_attributes() );
		} elseif ( ! $p->is_type( 'variable' ) ) {
			$ok = WC()->cart->add_to_cart( $id, $qty );
		}
		if ( $ok ) {
			$added += $qty;
		} else {
			$fail[] = $p->get_sku() ? $p->get_sku() : $p->get_name();
		}
	}
	if ( $added ) {
		/* translators: %d: number of items. */
		wc_add_notice( sprintf( _n( 'Added %d item to your cart.', 'Added %d items to your cart.', $added, 'magna-wholesale' ), $added ), 'success' );
	}
	if ( $fail ) {
		/* translators: %s: list of SKUs. */
		wc_add_notice( sprintf( __( 'These could not be added: %s', 'magna-wholesale' ), implode( ', ', $fail ) ), 'error' );
	}
	if ( $added ) {
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}
}

/**
 * Shortcode output.
 *
 * @return string
 */
function magna_wh_quick_order_shortcode() {
	wp_enqueue_style( 'magna-wholesale' );
	ob_start();
	echo '<div class="mwh mwh-quick">';
	if ( ! magna_wh_quick_allowed() ) {
		echo '<div class="mwh-card mwh-gate"><h3>' . esc_html__( 'Quick order is for dealer accounts', 'magna-wholesale' ) . '</h3><p>' . esc_html__( 'Log in with your dealer account to paste a parts list and order it in one step.', 'magna-wholesale' ) . '</p><p class="mwh-actions">';
		echo '<a class="mwh-btn" href="' . esc_url( magna_wh_login_url() ) . '">' . esc_html__( 'Log in', 'magna-wholesale' ) . '</a>';
		$apply = magna_wh_page_url( 'application_page' );
		if ( $apply ) {
			echo ' <a class="mwh-btn mwh-btn--ghost" href="' . esc_url( $apply ) . '">' . esc_html__( 'Apply for a dealer account', 'magna-wholesale' ) . '</a>';
		}
		echo '</p></div></div>';
		return (string) ob_get_clean();
	}
	wp_enqueue_script( 'magna-wholesale-quick', MAGNA_WH_URL . 'assets/js/quick-order.js', array(), MAGNA_WH_VERSION, true );
	wp_localize_script(
		'magna-wholesale-quick',
		'magna_wh_quick',
		array(
			'rest'     => esc_url_raw( rest_url( 'magna-wholesale/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'limit'    => magna_wh_quick_limit(),
			'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'decimals' => wc_get_price_decimals(),
			'i18n'     => array(
				'notFound'  => __( 'No product with this SKU', 'magna-wholesale' ),
				'byName'    => __( 'Matched by part number in the name', 'magna-wholesale' ),
				/* translators: %d: line limit. */
				'limit'     => __( 'You can add up to %d lines at once.', 'magna-wholesale' ),
				'looking'   => __( 'Looking up…', 'magna-wholesale' ),
				'remove'    => __( 'Remove line', 'magna-wholesale' ),
				'inStock'   => __( 'In stock', 'magna-wholesale' ),
				'backorder' => __( 'On backorder', 'magna-wholesale' ),
				'outStock'  => __( 'Out of stock', 'magna-wholesale' ),
				/* translators: %d: count. */
				'lines'     => __( '%d lines', 'magna-wholesale' ),
				/* translators: %d: count. */
				'units'     => __( '%d units', 'magna-wholesale' ),
				'save'      => __( 'You save', 'magna-wholesale' ),
			),
		)
	);
	do_action( 'magna_wh_quick_assets' );
	$action = '';
	echo '<div class="mwh-quick__head"><div><span class="mwh-eyebrow">' . esc_html__( 'Quick order', 'magna-wholesale' ) . '</span><h2>' . esc_html__( 'Order by part number', 'magna-wholesale' ) . '</h2>';
	echo '<p>' . esc_html__( 'Type SKUs or paste rows from a spreadsheet (SKU and quantity). Your dealer prices and stock show as you go.', 'magna-wholesale' ) . '</p></div>';
	echo '<div class="mwh-quick__tools">';
	do_action( 'magna_wh_quick_tools' );
	echo '</div></div>';
	echo '<form class="mwh-card mwh-quick__card" method="post" action="' . esc_url( $action ) . '" data-mwh-quick>';
	wp_nonce_field( 'magna_wh_quick', '_mwh_quick' );
	echo '<input type="hidden" name="magna_wh_quick" value="1">';
	echo '<details class="mwh-paste"><summary>' . esc_html__( 'Paste a list', 'magna-wholesale' ) . '</summary><label class="screen-reader-text" for="mwh-paste">' . esc_html__( 'Paste SKU and quantity, one per line', 'magna-wholesale' ) . '</label><textarea id="mwh-paste" rows="5" placeholder="' . esc_attr( "AB-100-1, 2\n1012513\t10\nXY5724 4" ) . '"></textarea><button type="button" class="mwh-btn mwh-btn--ghost" data-mwh-paste>' . esc_html__( 'Add these lines', 'magna-wholesale' ) . '</button></details>';
	echo '<div class="mwh-table" role="table" aria-label="' . esc_attr__( 'Quick order lines', 'magna-wholesale' ) . '">';
	echo '<div class="mwh-row mwh-row--head" role="row"><span role="columnheader">' . esc_html__( 'SKU / part #', 'magna-wholesale' ) . '</span><span role="columnheader">' . esc_html__( 'Product', 'magna-wholesale' ) . '</span><span role="columnheader">' . esc_html__( 'Your price', 'magna-wholesale' ) . '</span><span role="columnheader">' . esc_html__( 'Qty', 'magna-wholesale' ) . '</span><span role="columnheader">' . esc_html__( 'Total', 'magna-wholesale' ) . '</span><span role="columnheader"><span class="screen-reader-text">' . esc_html__( 'Remove', 'magna-wholesale' ) . '</span></span></div>';
	echo '<div data-mwh-rows></div></div>';
	echo '<button type="button" class="mwh-addrow" data-mwh-addrow>+ ' . esc_html__( 'Add a line', 'magna-wholesale' ) . '</button>';
	/* translators: %d: line limit. */
	echo '<p class="mwh-fine">' . esc_html( sprintf( __( 'Up to %d lines per order.', 'magna-wholesale' ), magna_wh_quick_limit() ) ) . '</p>';
	echo '<div class="mwh-totalbar"><div class="mwh-totalbar__meta"><span data-mwh-count>0 lines</span><span data-mwh-save></span></div><div class="mwh-totalbar__sum"><span class="mwh-totalbar__label">' . esc_html__( 'Subtotal', 'magna-wholesale' ) . '</span><strong data-mwh-total>' . esc_html( magna_wh_money( 0 ) ) . '</strong></div><button type="submit" class="mwh-btn mwh-btn--lg" data-mwh-submit disabled>' . esc_html__( 'Add all to cart', 'magna-wholesale' ) . '</button></div>';
	echo '</form></div>';
	return (string) ob_get_clean();
}
