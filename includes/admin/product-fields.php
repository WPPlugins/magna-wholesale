<?php
/**
 * Product edit screen: cost and per-tier dealer prices for simple products and variations.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_product_options_pricing', 'magna_wh_product_fields' );
add_action( 'woocommerce_admin_process_product_object', 'magna_wh_product_save' );
add_action( 'woocommerce_variation_options_pricing', 'magna_wh_variation_fields', 20, 3 );
add_action( 'woocommerce_save_product_variation', 'magna_wh_variation_save', 10, 2 );

/**
 * Field markup shared by products and variations.
 *
 * @param int    $id     Product or variation id.
 * @param string $suffix Name suffix ('' or "[$loop]").
 */
function magna_wh_price_fields_html( $id, $suffix ) {
	$tp      = magna_wh_product_tier_prices( $id );
	$key     = (string) magna_wh_opt( 'cost_meta', '_magna_wh_cost' );
	$methods = array( '' => __( 'Use tier rules', 'magna-wholesale' ) ) + magna_wh_methods();
	echo '<div class="mwh-pf"><p class="mwh-pf__title">' . esc_html__( 'Dealer pricing', 'magna-wholesale' ) . '</p>';
	if ( '_magna_wh_cost' === $key ) {
		$cost = get_post_meta( $id, '_magna_wh_cost', true );
		echo '<p class="form-field mwh-pf__row"><label for="mwh-cost' . esc_attr( sanitize_key( $suffix ) ) . '">' . esc_html__( 'Cost', 'magna-wholesale' ) . ' (' . esc_html( get_woocommerce_currency_symbol() ) . ')</label><input type="text" class="short wc_input_price" id="mwh-cost' . esc_attr( sanitize_key( $suffix ) ) . '" name="' . esc_attr( 'mwh_cost' . $suffix ) . '" value="' . esc_attr( '' === $cost ? '' : wc_format_localized_price( $cost ) ) . '" placeholder="' . esc_attr__( 'Used by the cost guard', 'magna-wholesale' ) . '"></p>';
	} elseif ( '' !== $key ) {
		/* translators: %s: meta key. */
		echo '<p class="mwh-pf__note">' . esc_html( sprintf( __( 'Cost is read from %s.', 'magna-wholesale' ), $key ) ) . '</p>';
	}
	foreach ( magna_wh_tiers() as $slug => $t ) {
		$row = isset( $tp[ $slug ] ) ? $tp[ $slug ] : array(
			'method' => '',
			'value'  => '',
		);
		$fid = 'mwh-tp-' . $slug . sanitize_key( $suffix );
		echo '<p class="form-field mwh-pf__row"><label for="' . esc_attr( $fid ) . '">' . esc_html( $t['name'] ) . '</label><span class="mwh-pf__pair">';
		magna_wh_select( 'mwh_tp' . $suffix . '[' . $slug . '][method]', $methods, (string) $row['method'], $fid );
		echo '<input type="text" class="short" name="' . esc_attr( 'mwh_tp' . $suffix . '[' . $slug . '][value]' ) . '" value="' . esc_attr( '' === $row['value'] ? '' : wc_format_localized_decimal( $row['value'] ) ) . '" placeholder="' . esc_attr__( '% or price', 'magna-wholesale' ) . '" aria-label="' . esc_attr__( 'Value', 'magna-wholesale' ) . '"></span></p>';
	}
	echo '<p class="mwh-pf__note"><a href="' . esc_url( magna_wh_admin_url( 'pricing', array( 'check' => $id ) ) . '#price-check' ) . '">' . esc_html__( 'Check what dealers pay', 'magna-wholesale' ) . ' →</a></p></div>';
}

/**
 * Simple product fields.
 */
function magna_wh_product_fields() {
	global $post;
	if ( $post ) {
		wp_nonce_field( 'magna_wh_product', '_mwh_product' );
		magna_wh_price_fields_html( $post->ID, '' );
	}
}

/**
 * Variation fields.
 *
 * @param int     $loop      Index.
 * @param array   $data      Data.
 * @param WP_Post $variation Variation post.
 */
function magna_wh_variation_fields( $loop, $data, $variation ) {
	echo '<div class="form-row form-row-full">';
	magna_wh_price_fields_html( $variation->ID, '[' . (int) $loop . ']' );
	echo '</div>';
}

/**
 * Save values for one id. A value that cannot be used keeps the old price and shows a warning
 * (it never silently deletes a dealer price).
 *
 * @param int        $id     Id.
 * @param mixed      $cost   Raw cost or null.
 * @param array|null $tp     Raw tier prices.
 * @param float|null $retail Retail price for the fixed-price check.
 * @return string[] Problems, for the admin notice.
 */
function magna_wh_save_price_fields( $id, $cost, $tp, $retail = null ) {
	$problems = array();
	$tiers    = magna_wh_tiers();
	if ( null !== $cost && '_magna_wh_cost' === magna_wh_opt( 'cost_meta', '_magna_wh_cost' ) ) {
		$raw = trim( sanitize_text_field( $cost ) );
		if ( '' === $raw ) {
			delete_post_meta( $id, '_magna_wh_cost' );
		} else {
			$num = magna_wh_strict_num( $raw );
			if ( null === $num || $num < 0 ) {
				/* translators: %s: what was typed. */
				$problems[] = sprintf( __( 'Cost "%s" is not a price, so the old cost was kept.', 'magna-wholesale' ), mb_substr( $raw, 0, 20 ) );
			} else {
				update_post_meta( $id, '_magna_wh_cost', wc_format_decimal( $num ) );
			}
		}
	}
	if ( is_array( $tp ) ) {
		$out = magna_wh_product_tier_prices( $id );
		foreach ( $tp as $slug => $row ) {
			$slug   = sanitize_key( $slug );
			$method = isset( $row['method'] ) ? sanitize_key( $row['method'] ) : '';
			$raw    = isset( $row['value'] ) ? trim( sanitize_text_field( $row['value'] ) ) : '';
			$name   = isset( $tiers[ $slug ] ) ? $tiers[ $slug ]['name'] : $slug;
			if ( '' === $method || ! array_key_exists( $method, magna_wh_methods() ) ) {
				unset( $out[ $slug ] ); // "Use tier rules" chosen on purpose.
				continue;
			}
			if ( '' === $raw ) {
				/* translators: %s: tier name. */
				$problems[] = sprintf( __( '%s: enter a value or choose "Use tier rules". The old price was kept.', 'magna-wholesale' ), $name );
				continue;
			}
			$value = magna_wh_check_rule_value( $raw, $method, 'fixed' === $method ? $retail : null );
			if ( is_wp_error( $value ) ) {
				/* translators: 1: tier name, 2: problem. */
				$problems[] = sprintf( __( '%1$s: %2$s The old price was kept.', 'magna-wholesale' ), $name, $value->get_error_message() );
				continue;
			}
			$out[ $slug ] = array(
				'method' => $method,
				'value'  => $value,
			);
		}
		if ( $out ) {
			update_post_meta( $id, '_magna_wh_tp', $out );
		} else {
			delete_post_meta( $id, '_magna_wh_tp' );
		}
	}
	magna_wh_bump_price_version();
	if ( $problems && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
		foreach ( $problems as $p ) {
			/* translators: %s: problem. */
			WC_Admin_Meta_Boxes::add_error( sprintf( __( 'Dealer pricing: %s', 'magna-wholesale' ), $p ) );
		}
	}
	return $problems;
}

/**
 * Save a simple product.
 *
 * @param WC_Product $product Product.
 */
function magna_wh_product_save( $product ) {
	if ( ! isset( $_POST['_mwh_product'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mwh_product'] ) ), 'magna_wh_product' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
		return;
	}
	$cost   = isset( $_POST['mwh_cost'] ) ? sanitize_text_field( wp_unslash( $_POST['mwh_cost'] ) ) : null;
	$tp     = isset( $_POST['mwh_tp'] ) && is_array( $_POST['mwh_tp'] ) ? wp_unslash( $_POST['mwh_tp'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per value.
	$retail = $product->get_regular_price( 'edit' );
	magna_wh_save_price_fields( $product->get_id(), $cost, $tp, '' === $retail ? null : (float) $retail );
}

/**
 * Save a variation (WooCommerce checks its own nonce for variation saves).
 *
 * @param int $variation_id Variation id.
 * @param int $i            Index.
 */
function magna_wh_variation_save( $variation_id, $i ) {
	if ( ! check_ajax_referer( 'save-variations', 'security', false ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $variation_id ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per value.
	$cost = isset( $_POST['mwh_cost'][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST['mwh_cost'][ $i ] ) ) : null;
	$tp   = isset( $_POST['mwh_tp'][ $i ] ) && is_array( $_POST['mwh_tp'][ $i ] ) ? wp_unslash( $_POST['mwh_tp'][ $i ] ) : null;
	// phpcs:enable
	$retail = isset( $_POST['variable_regular_price'][ $i ] ) ? magna_wh_strict_num( sanitize_text_field( wp_unslash( $_POST['variable_regular_price'][ $i ] ) ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	magna_wh_save_price_fields( $variation_id, $cost, $tp, $retail );
}
