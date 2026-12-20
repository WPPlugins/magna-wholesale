<?php
/**
 * Shared helpers: settings, tiers and the dealer context.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 *
 * @return array
 */
function magna_wh_default_settings() {
	return array(
		'price_visibility'    => 'everyone',
		'hidden_scope'        => 'all',
		'hidden_cats'         => array(),
		'hidden_text'         => __( 'Log in for dealer pricing', 'magna-wholesale' ),
		'show_retail_strike'  => 1,
		'dealer_label'        => __( 'Your dealer price', 'magna-wholesale' ),
		'never_above_retail'  => 1,
		'never_below_cost'    => 1,
		'cost_meta'           => '_magna_wh_cost',
		'cost_fallback_pct'   => 0,
		'application_page'    => 0,
		'quick_order_page'    => 0,
		'quick_order_access'  => 'dealers',
		'form_fields'         => array(),
		'form_title'          => __( 'Become a dealer', 'magna-wholesale' ),
		'form_intro'          => __( 'Open a dealer account to see wholesale prices on the full catalog whenever you are logged in.', 'magna-wholesale' ),
		'form_perks'          => implode( "\n", array( __( 'Dealer prices on every product', 'magna-wholesale' ), __( 'Quick order: paste a parts list, add it all at once', 'magna-wholesale' ), __( 'A real person reviews every application', 'magna-wholesale' ) ) ),
		'business_types'      => implode( "\n", array( __( 'Retailer or dealer', 'magna-wholesale' ), __( 'Repair shop', 'magna-wholesale' ), __( 'Distributor', 'magna-wholesale' ), __( 'Other', 'magna-wholesale' ) ) ),
		'interests_label'     => __( 'What you buy', 'magna-wholesale' ),
		'interests'           => '',
		'notify_email'        => get_option( 'admin_email' ),
		'quiet_hours'         => 1,
		'auto_approve'        => 0,
		'default_tier'        => 'dealer',
		'accent'              => '#2B59FF',
		'inherit_fonts'       => 1,
		'radius'              => 12,
		'delete_on_uninstall' => 0,
	);
}

/**
 * All settings merged with defaults (cached per request).
 *
 * @param bool $refresh Re-read the option.
 * @return array
 */
function magna_wh_settings( $refresh = false ) {
	static $cache = null;
	if ( null === $cache || $refresh ) {
		$saved = get_option( 'magna_wh_settings', array() );
		$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), magna_wh_default_settings() );
	}
	return $cache;
}

/**
 * One setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $fallback Fallback.
 * @return mixed
 */
function magna_wh_opt( $key, $fallback = null ) {
	$s = magna_wh_settings();
	return array_key_exists( $key, $s ) ? $s[ $key ] : $fallback;
}

/**
 * Save settings (merges into existing).
 *
 * @param array $values New values.
 */
function magna_wh_update_settings( $values ) {
	$s = wp_parse_args( $values, magna_wh_settings( true ) );
	update_option( 'magna_wh_settings', $s, true );
	magna_wh_settings( true );
	magna_wh_bump_price_version();
}


/**
 * Default tier list.
 *
 * @return array
 */
function magna_wh_default_tiers() {
	return array(
		'dealer' => magna_wh_normalize_tier(
			array(
				'name'   => __( 'Dealer', 'magna-wholesale' ),
				'method' => 'percent_off',
				'value'  => 20,
			)
		),
	);
}

/**
 * Normalize one tier array.
 *
 * @param array $t Raw tier.
 * @return array
 */
function magna_wh_normalize_tier( $t ) {
	$t               = wp_parse_args(
		is_array( $t ) ? $t : array(),
		array(
			'name'       => '',
			'method'     => 'percent_off',
			'value'      => 0,
			'min_amount' => 0,
			'min_qty'    => 0,
			'tax_exempt' => 0,
		)
	);
	$t['name']       = sanitize_text_field( $t['name'] );
	$methods         = array( 'percent_off', 'none' );
	$t['method']     = in_array( $t['method'], $methods, true ) ? $t['method'] : 'percent_off';
	$t['value']      = magna_wh_num( $t['value'] );
	$t['min_amount'] = max( 0, magna_wh_num( $t['min_amount'] ) );
	$t['min_qty']    = max( 0, (int) $t['min_qty'] );
	$t['tax_exempt'] = $t['tax_exempt'] ? 1 : 0;
	return $t;
}


/**
 * All tiers, keyed by slug.
 *
 * @return array
 */
function magna_wh_tiers() {
	$tiers = get_option( 'magna_wh_tiers', array() );
	if ( ! is_array( $tiers ) || ! $tiers ) {
		$tiers = magna_wh_default_tiers();
	}
	foreach ( $tiers as $slug => $t ) {
		$tiers[ $slug ] = magna_wh_normalize_tier( $t );
	}
	return $tiers;
}

/**
 * One tier or null.
 *
 * @param string $slug Tier slug.
 * @return array|null
 */
function magna_wh_tier( $slug ) {
	$tiers = magna_wh_tiers();
	return isset( $tiers[ $slug ] ) ? $tiers[ $slug ] : null;
}

/**
 * Parse a number from user input.
 *
 * @param mixed $v Value.
 * @return float
 */
function magna_wh_num( $v ) {
	if ( is_string( $v ) ) {
		$v = str_replace( array( ',', '$', '%', ' ' ), '', $v );
	}
	return is_numeric( $v ) ? (float) $v : 0.0;
}

/**
 * Strictly read a number typed by a person ("31.50", "$1,234.50", "15%"). Comma decimals ("31,50")
 * are only read as decimals when the store's decimal separator is a comma; otherwise they are refused
 * instead of silently turning into 3150.
 *
 * @param mixed $raw Raw value.
 * @return float|null Null when it is not a clear number.
 */
function magna_wh_strict_num( $raw ) {
	if ( is_int( $raw ) || is_float( $raw ) ) {
		return (float) $raw;
	}
	$v   = trim( str_replace( array( '$', '%', ' ', "\xC2\xA0" ), '', html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' ) ) );
	$sym = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
	if ( '' !== $sym ) {
		$v = str_replace( $sym, '', $v );
	}
	if ( '' === $v ) {
		return null;
	}
	$dec = function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.';
	if ( ',' === $dec ) {
		if ( preg_match( '/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $v ) ) {
			$v = str_replace( '.', '', $v );
		}
		$v = str_replace( ',', '.', $v );
	} elseif ( preg_match( '/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $v ) ) {
		$v = str_replace( ',', '', $v );
	}
	return preg_match( '/^-?\d+(\.\d+)?$/', $v ) ? (float) $v : null;
}

/**
 * Validate a pricing value for a method.
 *
 * @param mixed      $raw    Raw value.
 * @param string     $method percent_off|fixed (more with add-ons).
 * @param float|null $retail Retail price of the product, when known (fixed prices must be lower).
 * @return float|WP_Error
 */
function magna_wh_check_rule_value( $raw, $method, $retail = null ) {
	$v = magna_wh_strict_num( $raw );
	if ( null === $v ) {
		/* translators: %s: what was typed. */
		return new WP_Error( 'num', sprintf( __( '"%s" is not a number.', 'magna-wholesale' ), mb_substr( wp_strip_all_tags( (string) $raw ), 0, 20 ) ) );
	}
	if ( $v <= 0 ) {
		return new WP_Error( 'num', __( 'The value must be more than 0.', 'magna-wholesale' ) );
	}
	if ( 'percent_off' === $method && $v >= 100 ) {
		return new WP_Error( 'num', __( 'A discount must be less than 100% off.', 'magna-wholesale' ) );
	}
	if ( 'fixed' === $method && null !== $retail && $retail > 0 && $v > $retail ) {
		/* translators: %s: retail price. */
		return new WP_Error( 'num', sprintf( __( 'A fixed dealer price must not be higher than the retail price (%s).', 'magna-wholesale' ), html_entity_decode( wp_strip_all_tags( wc_price( $retail ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	return round( $v, 4 );
}

/**
 * Is this user an approved dealer with an active tier? Returns the tier slug or ''.
 *
 * @param int $user_id User id (0 = current user).
 * @return string
 */
function magna_wh_user_tier( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return '';
	}
	if ( 'approved' !== get_user_meta( $user_id, '_magna_wh_status', true ) ) {
		return '';
	}
	$slug = (string) get_user_meta( $user_id, '_magna_wh_tier', true );
	return magna_wh_tier( $slug ) ? $slug : '';
}

/**
 * Pricing context for the current request: array( user, tier ) or null for retail.
 * Never applies in wp-admin screens (except AJAX), so the catalog editor always shows retail.
 *
 * @return array|null
 */
function magna_wh_context() {
	static $cache = array();
	if ( is_admin() && ! wp_doing_ajax() ) {
		return null;
	}
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return null;
	}
	if ( ! array_key_exists( $uid, $cache ) || defined( 'MAGNA_WH_NO_CONTEXT_CACHE' ) ) {
		$tier          = magna_wh_user_tier( $uid );
		$cache[ $uid ] = $tier ? array(
			'user' => $uid,
			'tier' => $tier,
		) : null;
	}
	return $cache[ $uid ];
}

/**
 * Reset the cached context (used after login / approval inside one request and in tests).
 */
function magna_wh_reset_context() {
	if ( ! defined( 'MAGNA_WH_NO_CONTEXT_CACHE' ) ) {
		define( 'MAGNA_WH_NO_CONTEXT_CACHE', true );
	}
}

/**
 * A short key for the current price context (used in cache hashes).
 *
 * @return string
 */
function magna_wh_context_key() {
	$ctx = magna_wh_context();
	return $ctx ? 'd' . $ctx['user'] . '-' . $ctx['tier'] . '-' . magna_wh_price_version() : 'retail';
}

/**
 * Price rules version, bumped whenever rules change (busts variation price caches).
 *
 * @return int
 */
function magna_wh_price_version() {
	return (int) get_option( 'magna_wh_price_version', 1 );
}

/**
 * Bump the price version.
 */
function magna_wh_bump_price_version() {
	update_option( 'magna_wh_price_version', magna_wh_price_version() + 1, true );
}

/**
 * Per-dealer setting with inheritance from the tier.
 *
 * @param int    $user_id User id.
 * @param string $key     tax (add-ons may add more).
 * @return bool
 */
function magna_wh_dealer_flag( $user_id, $key ) {
	$v = (string) get_user_meta( $user_id, '_magna_wh_' . $key, true );
	if ( 'on' === $v ) {
		return true;
	}
	if ( 'off' === $v ) {
		return false;
	}
	$tier = magna_wh_tier( magna_wh_user_tier( $user_id ) );
	if ( ! $tier ) {
		return false;
	}
	return (bool) $tier['tax_exempt'];
}

/**
 * Minimum order for a dealer: array( amount, qty, source ).
 *
 * @param int $user_id User id.
 * @return array
 */
function magna_wh_dealer_minimum( $user_id ) {
	$tier = magna_wh_tier( magna_wh_user_tier( $user_id ) );
	$out  = array(
		'amount' => $tier ? (float) $tier['min_amount'] : 0,
		'qty'    => $tier ? (int) $tier['min_qty'] : 0,
		'source' => 'tier',
	);
	return $out;
}

/**
 * Plain money string (no HTML).
 *
 * @param float $amount Amount.
 * @return string
 */
function magna_wh_money( $amount ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * URL of a configured page or ''.
 *
 * @param string $key application_page|quick_order_page.
 * @return string
 */
function magna_wh_page_url( $key ) {
	$id = (int) magna_wh_opt( $key, 0 );
	return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
}

/**
 * Admin URL for one of our pages.
 *
 * @param string $page Page slug suffix ('' for overview).
 * @param array  $args Query args.
 * @return string
 */
function magna_wh_admin_url( $page = '', $args = array() ) {
	$slug = 'magna-wholesale' . ( $page ? '-' . $page : '' );
	return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Short-lived lock that works on every database (one row per lock in the options table).
 * Used to stop double submits racing each other.
 *
 * @param string $name Lock name.
 * @param int    $ttl  Seconds before a stuck lock is ignored.
 * @return bool True when this request holds the lock.
 */
function magna_wh_lock( $name, $ttl = 30 ) {
	global $wpdb;
	$opt = 'magna_wh_lock_' . substr( md5( $name ), 0, 20 );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert is the lock.
	$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $opt, (string) time() ) );
	if ( ! $got ) {
		$at = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $opt ) );
		if ( $at && time() - $at > $ttl ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $opt, (string) $at ) );
			$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $opt, (string) time() ) );
		}
	}
	// phpcs:enable
	wp_cache_delete( $opt, 'options' );
	return (bool) $got;
}

/**
 * Release a lock from magna_wh_lock().
 *
 * @param string $name Lock name.
 */
function magna_wh_unlock( $name ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", 'magna_wh_lock_' . substr( md5( $name ), 0, 20 ) ) );
}

/**
 * Where dealers use quick order: the Quick order page when one is published, otherwise the
 * Quick order tab in My Account (always there for dealers).
 *
 * @return string
 */
function magna_wh_quick_order_url() {
	$page = magna_wh_page_url( 'quick_order_page' );
	if ( $page ) {
		return $page;
	}
	return function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'magna-dealer-quick-order' ) : '';
}

/**
 * Client IP for rate limiting (hashed, never stored raw).
 *
 * @return string
 */
function magna_wh_ip_hash() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
}

/**
 * Accent CSS variables for front and admin.
 *
 * @return string
 */
function magna_wh_style_vars() {
	$accent = sanitize_hex_color( magna_wh_opt( 'accent', '#2B59FF' ) );
	$accent = $accent ? $accent : '#2B59FF';
	$radius = max( 0, min( 24, (int) magna_wh_opt( 'radius', 12 ) ) );
	$css    = ':root{--mwh-accent:' . $accent . ';--mwh-radius:' . $radius . 'px;}';
	if ( ! magna_wh_opt( 'inherit_fonts', 1 ) ) {
		$css .= '.mwh{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Inter,Roboto,Helvetica,Arial,sans-serif;}';
	}
	return $css;
}

/**
 * Whether a post holds our application form or quick order (shortcode or block).
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function magna_wh_post_has_form( $post ) {
	$c = (string) $post->post_content;
	return has_shortcode( $c, 'magna_wholesale_application' ) || has_shortcode( $c, 'magna_wholesale_quick_order' ) || has_block( 'magna-wholesale/application', $c ) || has_block( 'magna-wholesale/quick-order', $c );
}
