<?php
/**
 * Price filters for dealers. WooCommerce filters by the retail prices in its lookup table, so a
 * dealer filtering "$55 to $65" would not find a product that costs them $60. For dealers we work
 * out which products match their own prices and hand WooCommerce that list instead.
 * Guests and retail customers are never touched.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'pre_get_posts', 'magna_wh_price_filter_query', 50 );

/**
 * Largest catalog we price this way (bigger stores keep WooCommerce's retail filter).
 *
 * @return int
 */
function magna_wh_price_filter_limit() {
	return max( 0, (int) apply_filters( 'magna_wh_price_filter_limit', 5000 ) );
}

/**
 * Products priced per request while the shared price list is being built.
 *
 * @return int
 */
function magna_wh_price_filter_batch() {
	return max( 50, (int) apply_filters( 'magna_wh_price_filter_batch', 400 ) );
}

/**
 * Who shares one price list: every dealer in a tier prices the same, so the list is kept per tier.
 *
 * @return string
 */
function magna_wh_price_group() {
	$ctx = magna_wh_context();
	if ( ! $ctx ) {
		return '';
	}
	$group = 't-' . $ctx['tier'];
	return $group;
}

/**
 * Dealer price range for the visible products: id => array( min, max ). One list is shared by every
 * dealer in the same tier and is built a small batch at a time, so no single request scans the catalog.
 * Until it is complete the caller keeps WooCommerce's own filter.
 *
 * @return array|null Null when the list is still being built or the catalog is too big.
 */
function magna_wh_dealer_price_map() {
	$group = magna_wh_price_group();
	if ( '' === $group ) {
		return null;
	}
	$limit = magna_wh_price_filter_limit();
	$count = (int) wp_count_posts( 'product' )->publish;
	if ( ! $limit || $count > $limit ) {
		return null;
	}
	$ver   = magna_wh_price_version() . '|' . ( class_exists( 'WC_Cache_Helper' ) ? WC_Cache_Helper::get_transient_version( 'product' ) : '' );
	$key   = 'magna_wh_pmap_' . md5( $group );
	$state = get_transient( $key );
	if ( ! is_array( $state ) || ! isset( $state['ver'], $state['map'], $state['done'] ) || $state['ver'] !== $ver ) {
		$state = array(
			'ver'  => $ver,
			'map'  => array(),
			'done' => false,
			'next' => 0,
		);
	}
	if ( $state['done'] ) {
		return $state['map'];
	}
	// One request builds the next batch; a short lock stops several requests doing the same batch.
	$lock = $key . '_lock';
	if ( get_transient( $lock ) ) {
		return null;
	}
	set_transient( $lock, 1, 30 );
	remove_action( 'pre_get_posts', 'magna_wh_price_filter_query', 50 );
	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => magna_wh_price_filter_batch(),
			'offset'         => (int) $state['next'],
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	add_action( 'pre_get_posts', 'magna_wh_price_filter_query', 50 );
	_prime_post_caches( $ids, true, true );
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		if ( $p->is_type( 'variable' ) ) {
			$prices = $p->get_variation_prices( true );
			$list   = isset( $prices['price'] ) ? array_map( 'floatval', (array) $prices['price'] ) : array();
			if ( $list ) {
				$state['map'][ $id ] = array( min( $list ), max( $list ) );
			}
			continue;
		}
		$price = $p->get_price();
		if ( '' !== $price && null !== $price ) {
			$v                   = (float) wc_get_price_to_display( $p );
			$state['map'][ $id ] = array( $v, $v );
		}
	}
	foreach ( $ids as $id ) {
		wp_cache_delete( $id, 'posts' );
		wp_cache_delete( $id, 'post_meta' );
	}
	$state['next'] += count( $ids );
	$state['done']  = count( $ids ) < magna_wh_price_filter_batch();
	set_transient( $key, $state, 12 * HOUR_IN_SECONDS );
	delete_transient( $lock );
	return $state['done'] ? $state['map'] : null;
}

/**
 * Product ids whose dealer price range overlaps [min, max].
 *
 * @param float|null $min Min.
 * @param float|null $max Max.
 * @return int[]|null Null when the dealer price list is not available.
 */
function magna_wh_dealer_price_match( $min, $max ) {
	$map = magna_wh_dealer_price_map();
	if ( null === $map ) {
		return null;
	}
	$out = array();
	foreach ( $map as $id => $r ) {
		if ( ( null === $min || $r[1] >= $min ) && ( null === $max || $r[0] <= $max ) ) {
			$out[] = (int) $id;
		}
	}
	return $out;
}

/**
 * Swap WooCommerce's retail price filter for a dealer price filter.
 *
 * @param WP_Query $q Query.
 */
function magna_wh_price_filter_query( $q ) {
	if ( ! magna_wh_context() ) {
		return;
	}
	$types = (array) $q->get( 'post_type' );
	// Store API queries carry min_price / max_price as query vars in the smallest currency unit. Classic
	// shop pages can have the same query vars (from the URL), but in normal money, so they are told apart
	// by the request type.
	$rest  = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() );
	$store = $rest && ( '' !== (string) $q->get( 'min_price' ) || '' !== (string) $q->get( 'max_price' ) );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter values.
	$classic = $q->is_main_query() && ( isset( $_GET['min_price'] ) || isset( $_GET['max_price'] ) ) && ( $q->is_post_type_archive( 'product' ) || $q->is_tax( get_object_taxonomies( 'product' ) ) || in_array( 'product', $types, true ) || $q->get( 'wc_query' ) );
	if ( ! $store && ! $classic ) {
		return;
	}
	if ( $store ) {
		// Store API: values are in the smallest currency unit.
		$div = pow( 10, wc_get_price_decimals() );
		$min = '' !== (string) $q->get( 'min_price' ) ? (float) $q->get( 'min_price' ) / $div : null;
		$max = '' !== (string) $q->get( 'max_price' ) ? (float) $q->get( 'max_price' ) / $div : null;
	} else {
		$min = isset( $_GET['min_price'] ) ? (float) sanitize_text_field( wp_unslash( $_GET['min_price'] ) ) : null;
		$max = isset( $_GET['max_price'] ) ? (float) sanitize_text_field( wp_unslash( $_GET['max_price'] ) ) : null;
	}
	// phpcs:enable
	$ids = magna_wh_dealer_price_match( $min, $max );
	if ( null === $ids ) {
		return;
	}
	$in  = (array) $q->get( 'post__in' );
	$in  = array_filter( array_map( 'absint', $in ) );
	$ids = $in ? array_values( array_intersect( $ids, $in ) ) : $ids;
	$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	if ( $store ) {
		$q->set( 'min_price', '' );
		$q->set( 'max_price', '' );
	} else {
		add_filter( 'posts_clauses', 'magna_wh_strip_retail_price_clause', 20, 2 );
	}
}

/**
 * Remove WooCommerce's retail price condition from the classic shop query (dealer only).
 *
 * @param array    $args Clauses.
 * @param WP_Query $q    Query.
 * @return array
 */
function magna_wh_strip_retail_price_clause( $args, $q ) {
	if ( $q->is_main_query() ) {
		$args['where'] = preg_replace( '/\s*AND NOT \(\s*[-0-9.eE+]+\s*<\s*wc_product_meta_lookup\.min_price OR [-0-9.eE+]+\s*>\s*wc_product_meta_lookup\.max_price\s*\)\s*/', ' ', $args['where'] );
		remove_filter( 'posts_clauses', 'magna_wh_strip_retail_price_clause', 20 );
	}
	return $args;
}
