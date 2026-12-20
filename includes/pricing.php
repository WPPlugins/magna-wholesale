<?php
/**
 * Price engine. One clear precedence ladder, first match wins:
 *
 *  - Tier price set on the product (variation first, then parent)
 *  - Tier store-wide rule
 *  - Retail price (no rule)
 *
 * A rule that cannot be worked out is skipped and the next step is tried. Guards then apply: never above the shopper's retail price and never below cost.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Allowed pricing methods.
 *
 * @return array
 */
function magna_wh_methods() {
	return array(
		'percent_off' => __( '% off retail', 'magna-wholesale' ),
		'fixed'       => __( 'Fixed price', 'magna-wholesale' ),
	);
}


/**
 * Retail (regular) price, unfiltered.
 *
 * @param WC_Product $product Product.
 * @return float|null
 */
function magna_wh_retail( $product ) {
	$p = $product->get_regular_price( 'edit' );
	if ( '' === $p || null === $p ) {
		$p = $product->get_price( 'edit' );
	}
	return ( '' === $p || null === $p ) ? null : (float) $p;
}

/**
 * What a retail shopper pays right now (sale price when a sale is running), unfiltered.
 *
 * @param WC_Product $product Product.
 * @return float|null
 */
function magna_wh_shopper_price( $product ) {
	$retail = magna_wh_retail( $product );
	if ( $product->is_on_sale( 'edit' ) ) {
		$sale = $product->get_sale_price( 'edit' );
		if ( '' !== $sale && null !== $sale ) {
			return null === $retail ? (float) $sale : min( $retail, (float) $sale );
		}
	}
	return $retail;
}

/**
 * Product cost from the configured meta key (variation first, then parent), else a % of retail.
 *
 * @param WC_Product $product Product.
 * @return array array( cost|null, source label ).
 */
function magna_wh_cost( $product ) {
	$key = (string) magna_wh_opt( 'cost_meta', '_magna_wh_cost' );
	$ids = array( $product->get_id() );
	if ( $product->get_parent_id() ) {
		$ids[] = $product->get_parent_id();
	}
	if ( '' !== $key ) {
		foreach ( $ids as $id ) {
			$v = get_post_meta( $id, $key, true );
			if ( '' !== $v && null !== $v && is_numeric( magna_wh_num( $v ) ) && magna_wh_num( $v ) > 0 ) {
				return array( magna_wh_num( $v ), 'meta' );
			}
		}
	}
	$pct    = magna_wh_num( magna_wh_opt( 'cost_fallback_pct', 0 ) );
	$retail = magna_wh_retail( $product );
	if ( $pct > 0 && null !== $retail ) {
		return array( round( $retail * $pct / 100, 4 ), 'percent' );
	}
	return array( null, 'none' );
}

/**
 * Apply one method.
 *
 * @param string     $method Method.
 * @param float      $value  Value.
 * @param float|null $retail Retail.
 * @param float|null $cost   Cost.
 * @return float|null Null when it cannot be worked out.
 */
function magna_wh_apply_method( $method, $value, $retail, $cost ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature for add-ons that price from cost.
	switch ( $method ) {
		case 'percent_off':
			return null === $retail ? null : $retail * ( 1 - min( 100, max( 0, $value ) ) / 100 );
		case 'fixed':
			return $value > 0 ? $value : null;
	}
	return null;
}

/**
 * Category distance map for a product: term_id => 0 for its own categories, 1 for parents, and so on.
 *
 * @param WC_Product $product Product.
 * @return array
 */
function magna_wh_category_distances( $product ) {
	$pid  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
	$cats = wc_get_product_term_ids( $pid, 'product_cat' );
	$dist = array();
	foreach ( $cats as $c ) {
		$dist[ $c ] = 0;
		foreach ( get_ancestors( $c, 'product_cat', 'taxonomy' ) as $i => $a ) {
			if ( ! isset( $dist[ $a ] ) || $dist[ $a ] > $i + 1 ) {
				$dist[ $a ] = $i + 1;
			}
		}
	}
	return $dist;
}


/**
 * Tier prices saved on a product: tier => array( method, value ).
 *
 * @param int $product_id Product or variation id.
 * @return array
 */
function magna_wh_product_tier_prices( $product_id ) {
	$v = get_post_meta( $product_id, '_magna_wh_tp', true );
	return is_array( $v ) ? $v : array();
}

/**
 * Resolve the dealer price.
 *
 * @param WC_Product $product Product.
 * @param string     $tier    Tier slug.
 * @param int        $user_id Dealer user id (0 to price a tier only).
 * @param bool       $explain Return every step for the admin price explainer.
 * @return array price (float|null), retail, rule (label), source, steps.
 */
function magna_wh_resolve( $product, $tier, $user_id = 0, $explain = false ) {
	static $memo = array();
	$key         = $product->get_id() . '|' . $tier . '|' . $user_id . '|' . magna_wh_price_version();
	if ( ! $explain && isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	$retail    = magna_wh_retail( $product );
	$shopper   = magna_wh_shopper_price( $product );
	$cost_info = magna_wh_cost( $product );
	$cost      = $cost_info[0];
	$tier_def  = magna_wh_tier( $tier );
	$ids       = array( $product->get_id() );
	if ( $product->get_parent_id() ) {
		$ids[] = $product->get_parent_id();
	}

	$steps = array();
	$won   = null;
	$try   = function ( $label, $source, $method, $value, $matched = true ) use ( &$steps, &$won, $retail, $cost ) {
		if ( ! $matched ) {
			$steps[] = array(
				'label'  => $label,
				'status' => 'none',
			);
			return;
		}
		$price  = magna_wh_apply_method( $method, $value, $retail, $cost );
		$status = 'shadowed';
		if ( null === $won ) {
			$status = null === $price ? 'skipped' : 'won';
			if ( null !== $price ) {
				$won = array(
					'label'  => $label,
					'source' => $source,
					'method' => $method,
					'value'  => $value,
					'price'  => $price,
				);
			}
		}
		$steps[] = array(
			'label'  => $label,
			'status' => $status,
			'method' => $method,
			'value'  => $value,
			'price'  => $price,
		);
	};

	if ( $tier_def ) {
		// Product level, variation first, then parent.
		foreach ( $ids as $n => $pid ) {
			$is_var = ( 0 === $n && $product->get_parent_id() );
			$word   = $is_var ? __( 'variation', 'magna-wholesale' ) : __( 'product', 'magna-wholesale' );
			$tp     = magna_wh_product_tier_prices( $pid );
			$tr     = isset( $tp[ $tier ] ) && ! empty( $tp[ $tier ]['method'] ) && 'none' !== $tp[ $tier ]['method'] ? $tp[ $tier ] : null;
			/* translators: %s: "product" or "variation". */
			$try( sprintf( __( 'Tier price on this %s', 'magna-wholesale' ), $word ), 'tier_product', $tr ? $tr['method'] : '', $tr ? magna_wh_num( $tr['value'] ) : 0, (bool) $tr );
		}

		// Store-wide discount for the tier.
		$ta = 'none' !== $tier_def['method'] && $tier_def['value'] > 0;
		/* translators: %s: tier name. */
		$try( sprintf( __( '%s tier store-wide rule', 'magna-wholesale' ), $tier_def['name'] ), 'tier_all', $tier_def['method'], $tier_def['value'], $ta );
	}

	$price = $won ? $won['price'] : null;
	$notes = array();
	if ( null !== $price ) {
		if ( magna_wh_opt( 'never_below_cost', 1 ) && null !== $cost && $price < $cost ) {
			$price   = $cost;
			$notes[] = __( 'Raised to cost (never below cost is on).', 'magna-wholesale' );
		}
		if ( magna_wh_opt( 'never_above_retail', 1 ) && null !== $shopper && $price > $shopper ) {
			$price   = $shopper;
			$notes[] = __( 'Lowered to the retail price (never above retail is on).', 'magna-wholesale' );
		}
		$price = round( $price, wc_get_price_decimals() );
	}

	$out = array(
		'price'   => $price,
		'retail'  => $retail,
		'shopper' => $shopper,
		'cost'    => $cost,
		'cost_by' => $cost_info[1],
		'rule'    => $won ? $won['label'] : __( 'Retail price (no rule matched)', 'magna-wholesale' ),
		'source'  => $won ? $won['source'] : 'retail',
		'notes'   => $notes,
		'steps'   => $explain ? $steps : array(),
	);
	if ( ! $explain ) {
		$memo[ $key ] = $out;
	}
	return $out;
}

/**
 * Dealer price for the current shopper, or null for retail.
 *
 * @param WC_Product $product Product.
 * @return float|null
 */
function magna_wh_dealer_price( $product ) {
	$ctx = magna_wh_context();
	if ( ! $ctx || ! $product instanceof WC_Product ) {
		return null;
	}
	$r = magna_wh_resolve( $product, $ctx['tier'], $ctx['user'] );
	return $r['price'];
}

/**
 * Line price overrides set during cart totals (quantity breaks), keyed by product object id.
 *
 * @param WC_Product|null $product Product.
 * @param float|null      $price   Price to set; null to read.
 * @return float|null
 */
function magna_wh_line_override( $product, $price = null ) {
	static $map = array();
	if ( ! $product ) {
		return null;
	}
	$k = spl_object_id( $product );
	if ( null !== $price ) {
		$map[ $k ] = $price;
	}
	return isset( $map[ $k ] ) ? $map[ $k ] : null;
}

/**
 * Filter: active price.
 *
 * @param mixed      $price   Price.
 * @param WC_Product $product Product.
 * @return mixed
 */
function magna_wh_filter_price( $price, $product ) {
	$ctx = magna_wh_context();
	if ( $ctx ) {
		$o = magna_wh_line_override( $product );
		if ( null !== $o ) {
			return $o;
		}
		$d = magna_wh_dealer_price( $product );
		return null === $d ? $price : $d;
	}
	if ( magna_wh_price_hidden_for_viewer( $product ) ) {
		return '';
	}
	return $price;
}

/**
 * Filter: sale price (dealers see the dealer price as the "sale" so retail is struck through).
 *
 * @param mixed      $price   Sale price.
 * @param WC_Product $product Product.
 * @return mixed
 */
function magna_wh_filter_sale_price( $price, $product ) {
	$ctx = magna_wh_context();
	if ( $ctx ) {
		$d      = magna_wh_dealer_price( $product );
		$retail = magna_wh_retail( $product );
		if ( null !== $d && null !== $retail && $d < $retail ) {
			return $d;
		}
		return $price;
	}
	if ( magna_wh_price_hidden_for_viewer( $product ) ) {
		return '';
	}
	return $price;
}

/**
 * Filter: regular price (only hidden for viewers who may not see prices).
 *
 * @param mixed      $price   Regular price.
 * @param WC_Product $product Product.
 * @return mixed
 */
function magna_wh_filter_regular_price( $price, $product ) {
	if ( ! magna_wh_context() && magna_wh_price_hidden_for_viewer( $product ) ) {
		return '';
	}
	return $price;
}

/**
 * Filter: variation prices array entries.
 *
 * @param mixed      $price     Price.
 * @param WC_Product $variation Variation.
 * @return mixed
 */
function magna_wh_filter_variation_price( $price, $variation ) {
	return magna_wh_filter_price( $price, $variation );
}

/**
 * Filter: variation sale prices array entries.
 *
 * @param mixed      $price     Price.
 * @param WC_Product $variation Variation.
 * @return mixed
 */
function magna_wh_filter_variation_sale_price( $price, $variation ) {
	return magna_wh_filter_sale_price( $price, $variation );
}

/**
 * Should the price be hidden for the current (non-dealer) viewer?
 *
 * @param WC_Product $product Product.
 * @return bool
 */
function magna_wh_price_hidden_for_viewer( $product ) {
	$mode = magna_wh_opt( 'price_visibility', 'everyone' );
	if ( 'everyone' === $mode ) {
		return false;
	}
	if ( is_admin() && ! wp_doing_ajax() ) {
		return false;
	}
	if ( current_user_can( 'manage_woocommerce' ) ) {
		return false;
	}
	if ( 'logged_in' === $mode && is_user_logged_in() ) {
		return false;
	}
	if ( 'categories' === magna_wh_opt( 'hidden_scope', 'all' ) ) {
		$cats = array_map( 'absint', (array) magna_wh_opt( 'hidden_cats', array() ) );
		if ( ! $cats ) {
			return false;
		}
		$dist = magna_wh_category_distances( $product );
		return (bool) array_intersect( $cats, array_keys( $dist ) );
	}
	return true;
}

/**
 * Hook the price filters on the storefront.
 */
function magna_wh_hook_prices() {
	$p = 99;
	add_filter( 'woocommerce_product_get_price', 'magna_wh_filter_price', $p, 2 );
	add_filter( 'woocommerce_product_variation_get_price', 'magna_wh_filter_price', $p, 2 );
	add_filter( 'woocommerce_product_get_sale_price', 'magna_wh_filter_sale_price', $p, 2 );
	add_filter( 'woocommerce_product_variation_get_sale_price', 'magna_wh_filter_sale_price', $p, 2 );
	add_filter( 'woocommerce_product_get_regular_price', 'magna_wh_filter_regular_price', $p, 2 );
	add_filter( 'woocommerce_product_variation_get_regular_price', 'magna_wh_filter_regular_price', $p, 2 );
	add_filter( 'woocommerce_variation_prices_price', 'magna_wh_filter_variation_price', $p, 2 );
	add_filter( 'woocommerce_variation_prices_sale_price', 'magna_wh_filter_variation_sale_price', $p, 2 );
	add_filter( 'woocommerce_variation_prices_regular_price', 'magna_wh_filter_regular_price', $p, 2 );
	add_action( 'woocommerce_before_calculate_totals', 'magna_wh_cart_lines', 20 );
}
magna_wh_hook_prices();

/**
 * Cart totals: let extensions set line prices (for example quantity breaks).
 *
 * @param WC_Cart $cart Cart.
 */
function magna_wh_cart_lines( $cart ) {
	$ctx = magna_wh_context();
	if ( ! $ctx || ! $cart ) {
		return;
	}
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
			continue;
		}
		$product = $item['data'];
		$base    = magna_wh_dealer_price( $product );
		if ( null === $base ) {
			continue;
		}
		/**
		 * Filters a dealer cart line unit price (extensions can use this for quantity breaks).
		 *
		 * @param float      $base    Dealer unit price.
		 * @param WC_Product $product Product.
		 * @param int        $qty     Line quantity.
		 * @param array      $ctx     Dealer context.
		 */
		$line = (float) apply_filters( 'magna_wh_cart_line_price', $base, $product, (int) $item['quantity'], $ctx );
		magna_wh_line_override( $product, round( $line, wc_get_price_decimals() ) );
	}
}
