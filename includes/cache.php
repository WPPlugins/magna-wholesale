<?php
/**
 * Cache safety. Guests always get the same page (so page caches stay on for them). Dealer pages are
 * personal, so they are marked do-not-cache, and WooCommerce's variation price cache is keyed per dealer.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_get_variation_prices_hash', 'magna_wh_variation_hash', 99, 3 );
add_action( 'template_redirect', 'magna_wh_nocache_for_dealers', 0 );
add_action( 'rest_api_init', 'magna_wh_nocache_rest_for_dealers' );

/**
 * Add the dealer context to the variation price hash.
 *
 * @param array      $hash       Hash parts.
 * @param WC_Product $product    Product.
 * @param bool       $for_display For display.
 * @return array
 */
function magna_wh_variation_hash( $hash, $product, $for_display ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter signature.
	$hash[] = 'mwh-' . magna_wh_context_key() . '-' . ( magna_wh_price_hidden_for_viewer( $product ) ? 'h' : 'v' );
	return $hash;
}

/**
 * Personal dealer pages must never be stored by a page cache or a CDN.
 */
function magna_wh_nocache_for_dealers() {
	if ( ! magna_wh_context() && ! magna_wh_is_private_page() ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard page cache signal.
	}
	nocache_headers();
	header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private' );
	do_action( 'litespeed_control_set_nocache', 'magna wholesale dealer page' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
}

/**
 * Pages with the application form hold a form nonce, so they are not cached either.
 *
 * @return bool
 */
function magna_wh_is_private_page() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	return $post instanceof WP_Post && magna_wh_post_has_form( $post );
}

/**
 * Store API responses for dealers carry personal prices.
 */
function magna_wh_nocache_rest_for_dealers() {
	add_filter(
		'rest_post_dispatch',
		function ( $response ) {
			if ( $response instanceof WP_REST_Response && magna_wh_context() ) {
				$response->header( 'Cache-Control', 'no-cache, no-store, must-revalidate, private' );
			}
			return $response;
		}
	);
}
