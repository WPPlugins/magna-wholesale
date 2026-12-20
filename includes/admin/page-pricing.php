<?php
/**
 * Pricing: the tier discount, cost and guards, and the price check.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render.
 */
function magna_wh_page_pricing() {
	magna_wh_admin_open( 'pricing', __( 'Dealer pricing', 'magna-wholesale' ), __( 'Set prices as broadly or as precisely as you like. The most specific rule wins, and the price check shows exactly why.', 'magna-wholesale' ) );

	echo '<div class="mwh-pricing">';
	echo '<div class="mwh-pricing__main">';
	magna_wh_pricing_tiers();
	magna_wh_pricing_guards();
	echo '</div><aside class="mwh-pricing__side">';
	magna_wh_pricing_check();
	magna_wh_pricing_ladder();
	echo '</aside></div>';
	magna_wh_admin_close();
}

/**
 * Precedence ladder.
 */
function magna_wh_pricing_ladder() {
	$steps = array(
		array( __( 'Tier price on the product', 'magna-wholesale' ), __( 'Set on the product edit screen.', 'magna-wholesale' ), false ),
		array( __( 'Tier store-wide discount', 'magna-wholesale' ), __( 'The default for everyone in the tier.', 'magna-wholesale' ), false ),
		array( __( 'Retail price', 'magna-wholesale' ), __( 'When nothing above applies.', 'magna-wholesale' ), false ),
	);
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Which price wins', 'magna-wholesale' ) . '</h2></div><ol class="mwh-ladder">';
	foreach ( $steps as $i => $s ) {
		$chip = '';
		echo '<li><span class="mwh-ladder__n">' . esc_html( (string) ( $i + 1 ) ) . '</span><div><strong>' . esc_html( $s[0] ) . '</strong>' . $chip . ( $s[1] ? '<p>' . esc_html( $s[1] ) . '</p>' : '' ) . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip is escaped.
	}
	echo '</ol><p class="mwh-guardnote">' . esc_html__( 'Then the guards: never below cost, never above the retail or sale price.', 'magna-wholesale' ) . '</p></section>';
}

/**
 * Tier cards.
 */
function magna_wh_pricing_tiers() {
	$all = magna_wh_tiers();
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Tiers', 'magna-wholesale' ) . '</h2><span class="mwh-hint">' . esc_html__( 'Add as many tiers as you need, for example Dealer and Distributor.', 'magna-wholesale' ) . '</span></div>';
	magna_wh_form_open( 'save_tiers' );
	echo '<div class="mwh-tiers">';
	foreach ( $all as $slug => $t ) {
		magna_wh_tier_card( $slug, $t, count( $all ) > 1 );
	}
	echo '<details class="mwh-tier mwh-tier--new"><summary>+ ' . esc_html__( 'Add a tier', 'magna-wholesale' ) . '</summary>';
	magna_wh_tier_fields( 'new_tier', magna_wh_normalize_tier( array( 'method' => 'percent_off' ) ), true );
	echo '</details>';
	echo '</div><div class="mwh-panel__foot"><button class="button button-primary">' . esc_html__( 'Save tiers', 'magna-wholesale' ) . '</button></div></form></section>';
}

/**
 * One tier card.
 *
 * @param string $slug      Slug.
 * @param array  $t         Tier.
 * @param bool   $deletable Show delete.
 */
function magna_wh_tier_card( $slug, $t, $deletable ) {
	$count = count(
		get_users(
			array(
				'meta_key'   => '_magna_wh_tier', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'     => 'ID',
				'number'     => 999,
			)
		)
	);
	echo '<div class="mwh-tier"><div class="mwh-tier__head"><span class="mwh-tier-chip">' . esc_html( $t['name'] ) . '</span><code>' . esc_html( $slug ) . '</code>';
	/* translators: %d: number of dealers. */
	echo '<span class="mwh-hint">' . esc_html( sprintf( _n( '%d dealer', '%d dealers', $count, 'magna-wholesale' ), $count ) ) . '</span>';
	if ( $deletable ) {
		echo '<label class="mwh-del"><input type="checkbox" name="' . esc_attr( 'tiers[' . $slug . '][delete]' ) . '" value="1"> ' . esc_html__( 'Delete', 'magna-wholesale' ) . '</label>';
	}
	echo '</div>';
	magna_wh_tier_fields( 'tiers[' . $slug . ']', $t, false );
	echo '</div>';
}

/**
 * Tier fields.
 *
 * @param string $base   Name base.
 * @param array  $t      Tier.
 * @param bool   $is_new New tier.
 */
function magna_wh_tier_fields( $base, $t, $is_new ) {
	$id = sanitize_key( $base );
	echo '<div class="mwh-form-grid mwh-form-grid--4">';
	echo '<div class="mwh-ctl"><label for="' . esc_attr( $id ) . '-name">' . esc_html__( 'Name', 'magna-wholesale' ) . '</label><input id="' . esc_attr( $id ) . '-name" type="text" name="' . esc_attr( $base . '[name]' ) . '" value="' . esc_attr( $t['name'] ) . '"' . ( $is_new ? ' placeholder="' . esc_attr__( 'For example: Distributor', 'magna-wholesale' ) . '"' : '' ) . '></div>';
	echo '<div class="mwh-ctl"><label for="' . esc_attr( $id ) . '-method">' . esc_html__( 'Store-wide price', 'magna-wholesale' ) . '</label>';
	$methods = array(
		'percent_off' => __( '% off retail', 'magna-wholesale' ),
		'none'        => __( 'No store-wide discount', 'magna-wholesale' ),
	);
	magna_wh_select( $base . '[method]', $methods, $t['method'], $id . '-method' );
	echo '</div><div class="mwh-ctl"><label for="' . esc_attr( $id ) . '-value">' . esc_html__( 'Percent', 'magna-wholesale' ) . '</label><div class="mwh-suffix"><input id="' . esc_attr( $id ) . '-value" type="text" inputmode="decimal" name="' . esc_attr( $base . '[value]' ) . '" value="' . esc_attr( wc_format_localized_decimal( $t['value'] ) ) . '"><span>%</span></div></div>';
	echo '<div class="mwh-ctl"><label>' . esc_html__( 'Example', 'magna-wholesale' ) . '</label><div class="mwh-example" data-mwh-example>' . esc_html( magna_wh_tier_example( $t ) ) . '</div></div>';
	echo '<div class="mwh-ctl"><label for="' . esc_attr( $id ) . '-mina">' . esc_html__( 'Minimum order amount', 'magna-wholesale' ) . '</label><div class="mwh-prefix"><span>' . esc_html( html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) . '</span><input id="' . esc_attr( $id ) . '-mina" type="text" inputmode="decimal" name="' . esc_attr( $base . '[min_amount]' ) . '" value="' . esc_attr( $t['min_amount'] ? wc_format_localized_decimal( $t['min_amount'] ) : '' ) . '" placeholder="0"></div></div>';
	echo '<div class="mwh-ctl"><label for="' . esc_attr( $id ) . '-minq">' . esc_html__( 'Minimum items', 'magna-wholesale' ) . '</label><input id="' . esc_attr( $id ) . '-minq" type="number" min="0" name="' . esc_attr( $base . '[min_qty]' ) . '" value="' . esc_attr( $t['min_qty'] ? (string) $t['min_qty'] : '' ) . '" placeholder="0"></div>';
	echo '<div class="mwh-ctl mwh-ctl--checks"><label class="mwh-switch"><input type="checkbox" name="' . esc_attr( $base . '[tax_exempt]' ) . '" value="1"' . checked( $t['tax_exempt'], 1, false ) . '><span></span>' . esc_html__( 'Tax exempt', 'magna-wholesale' ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static output.
	echo '</div>';
	echo '</div>';
}

/**
 * Example sentence for a tier.
 *
 * @param array $t Tier.
 * @return string
 */
function magna_wh_tier_example( $t ) {
	$retail = 100.0;
	if ( 'none' === $t['method'] || $t['value'] <= 0 ) {
		return __( 'Retail prices unless a rule applies', 'magna-wholesale' );
	}
	$p = $retail * ( 1 - $t['value'] / 100 );
	/* translators: 1: retail, 2: price. */
	return sprintf( __( 'Retail %1$s → %2$s', 'magna-wholesale' ), magna_wh_money( $retail ), magna_wh_money( $p ) );
}


/**
 * Cost source and guards.
 */
function magna_wh_pricing_guards() {
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Cost and safety guards', 'magna-wholesale' ) . '</h2></div>';
	magna_wh_form_open( 'save_guards' );
	echo '<div class="mwh-form-grid">';
	echo '<div class="mwh-ctl"><label for="mwh-costmeta">' . esc_html__( 'Cost field (product meta key)', 'magna-wholesale' ) . '</label><input id="mwh-costmeta" type="text" name="cost_meta" value="' . esc_attr( (string) magna_wh_opt( 'cost_meta' ) ) . '"><small>' . esc_html__( 'Use _magna_wh_cost (the Cost box on each product), or the key your cost-of-goods plugin uses, for example _wc_cog_cost.', 'magna-wholesale' ) . '</small></div>';
	echo '<div class="mwh-ctl"><label for="mwh-costpct">' . esc_html__( 'If no cost is set, assume cost is', 'magna-wholesale' ) . '</label><div class="mwh-suffix"><input id="mwh-costpct" type="text" inputmode="decimal" name="cost_fallback_pct" value="' . esc_attr( wc_format_localized_decimal( magna_wh_opt( 'cost_fallback_pct', 0 ) ) ) . '"><span>' . esc_html__( '% of retail', 'magna-wholesale' ) . '</span></div><small>' . esc_html__( '0 means no cost is assumed for products without one.', 'magna-wholesale' ) . '</small></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide mwh-ctl--checks"><label class="mwh-switch"><input type="checkbox" name="never_below_cost" value="1"' . checked( magna_wh_opt( 'never_below_cost', 1 ), 1, false ) . '><span></span>' . esc_html__( 'Never sell below cost', 'magna-wholesale' ) . '</label><label class="mwh-switch"><input type="checkbox" name="never_above_retail" value="1"' . checked( magna_wh_opt( 'never_above_retail', 1 ), 1, false ) . '><span></span>' . esc_html__( 'Never charge dealers more than shoppers (retail or sale price)', 'magna-wholesale' ) . '</label></div>';
	echo '</div><div class="mwh-panel__foot"><button class="button button-primary">' . esc_html__( 'Save', 'magna-wholesale' ) . '</button></div></form></section>';
}


/**
 * Price check / explainer.
 */
function magna_wh_pricing_check() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookup.
	$ref    = isset( $_GET['check'] ) ? sanitize_text_field( wp_unslash( $_GET['check'] ) ) : '';
	$tier   = isset( $_GET['tier'] ) ? sanitize_key( wp_unslash( $_GET['tier'] ) ) : (string) key( magna_wh_tiers() );
	$dealer = isset( $_GET['dealer'] ) ? sanitize_text_field( wp_unslash( $_GET['dealer'] ) ) : '';
	// phpcs:enable
	echo '<section class="mwh-panel mwh-check" id="price-check"><div class="mwh-panel__head"><h2>' . esc_html__( 'Price check', 'magna-wholesale' ) . '</h2></div>';
	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '#price-check" class="mwh-form-grid"><input type="hidden" name="page" value="magna-wholesale-pricing">';
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-check">' . esc_html__( 'Product SKU or ID', 'magna-wholesale' ) . '</label><input id="mwh-check" type="text" name="check" value="' . esc_attr( $ref ) . '" required></div>';
	echo '<div class="mwh-ctl"><label for="mwh-check-tier">' . esc_html__( 'Tier', 'magna-wholesale' ) . '</label>';
	magna_wh_select( 'tier', magna_wh_tier_options(), $tier, 'mwh-check-tier' );
	echo '</div><div class="mwh-ctl"><label for="mwh-check-dealer">' . esc_html__( 'Dealer email', 'magna-wholesale' ) . ' <span class="mwh-opt">' . esc_html__( 'optional', 'magna-wholesale' ) . '</span></label><input id="mwh-check-dealer" type="text" name="dealer" value="' . esc_attr( $dealer ) . '"></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide"><button class="button button-primary">' . esc_html__( 'Check price', 'magna-wholesale' ) . '</button></div></form>';

	if ( '' !== $ref ) {
		$pid     = magna_wh_product_ref( $ref );
		$product = $pid ? wc_get_product( $pid ) : null;
		$uid     = 0;
		if ( $dealer ) {
			$u = get_user_by( 'email', $dealer );
			if ( $u ) {
				$uid  = (int) $u->ID;
				$slug = (string) get_user_meta( $uid, '_magna_wh_tier', true );
				$tier = magna_wh_tier( $slug ) ? $slug : $tier;
			}
		}
		if ( ! $product ) {
			echo '<div class="mwh-callout">' . esc_html__( 'No product with that SKU or ID.', 'magna-wholesale' ) . '</div>';
		} elseif ( $product->is_type( 'variable' ) ) {
			echo '<div class="mwh-callout">' . esc_html__( 'This is a variable product. Check one of its variations by SKU or ID.', 'magna-wholesale' ) . '</div>';
		} else {
			magna_wh_render_explain( $product, $tier, $uid );
		}
	}
	echo '</section>';
}

/**
 * Explain one price.
 *
 * @param WC_Product $product Product.
 * @param string     $tier    Tier.
 * @param int        $uid     Dealer.
 */
function magna_wh_render_explain( $product, $tier, $uid ) {
	$r       = magna_wh_resolve( $product, $tier, $uid, true );
	$t       = magna_wh_tier( $tier );
	$cost_by = array(
		'meta'    => __( 'from the cost field', 'magna-wholesale' ),
		'percent' => __( 'assumed % of retail', 'magna-wholesale' ),
		'none'    => __( 'not set', 'magna-wholesale' ),
	);
	echo '<div class="mwh-explain"><div class="mwh-explain__product"><strong>' . esc_html( wp_strip_all_tags( $product->get_name() ) ) . '</strong><span>' . esc_html( $product->get_sku() ? 'SKU ' . $product->get_sku() : '#' . $product->get_id() ) . ' · ' . esc_html( $t ? $t['name'] : $tier ) . ( $uid ? ' · ' . esc_html( magna_wh_dealer_name( $uid ) ) : '' ) . '</span></div>';
	echo '<div class="mwh-explain__nums"><div><span>' . esc_html__( 'Retail', 'magna-wholesale' ) . '</span><strong>' . esc_html( null === $r['retail'] ? '-' : magna_wh_money( $r['retail'] ) ) . '</strong></div>';
	echo '<div><span>' . esc_html__( 'Cost', 'magna-wholesale' ) . '</span><strong>' . esc_html( null === $r['cost'] ? '-' : magna_wh_money( $r['cost'] ) ) . '</strong><small>' . esc_html( $cost_by[ $r['cost_by'] ] ) . '</small></div>';
	echo '<div class="is-final"><span>' . esc_html__( 'Dealer price', 'magna-wholesale' ) . '</span><strong>' . esc_html( null === $r['price'] ? magna_wh_money( (float) $r['shopper'] ) : magna_wh_money( $r['price'] ) ) . '</strong>';
	if ( null !== $r['price'] && $r['retail'] ) {
		/* translators: %s: percent. */
		echo '<small>' . esc_html( sprintf( __( '%s%% below retail', 'magna-wholesale' ), wc_format_localized_decimal( round( 100 * ( 1 - $r['price'] / $r['retail'] ), 1 ) ) ) ) . '</small>';
	}
	echo '</div></div>';
	echo '<ol class="mwh-steps-x">';
	$labels = array(
		'won'      => __( 'Wins', 'magna-wholesale' ),
		'skipped'  => __( 'Skipped (no cost or retail to work from)', 'magna-wholesale' ),
		'shadowed' => __( 'Also matches, but a higher rule wins', 'magna-wholesale' ),
		'none'     => __( 'Not set', 'magna-wholesale' ),
	);
	foreach ( $r['steps'] as $s ) {
		echo '<li class="is-' . esc_attr( $s['status'] ) . '"><span class="mwh-steps-x__dot" aria-hidden="true"></span><div><strong>' . esc_html( $s['label'] ) . '</strong><span>' . esc_html( $labels[ $s['status'] ] );
		if ( 'none' !== $s['status'] ) {
			echo ' · ' . esc_html( magna_wh_method_words( $s['method'], $s['value'] ) );
			if ( null !== $s['price'] ) {
				echo ' = ' . esc_html( magna_wh_money( $s['price'] ) );
			}
		}
		echo '</span></div></li>';
	}
	echo '<li class="' . ( 'retail' === $r['source'] ? 'is-won' : 'is-none' ) . '"><span class="mwh-steps-x__dot" aria-hidden="true"></span><div><strong>' . esc_html__( 'Retail price', 'magna-wholesale' ) . '</strong><span>' . esc_html( 'retail' === $r['source'] ? $labels['won'] : __( 'Fallback', 'magna-wholesale' ) ) . '</span></div></li>';
	echo '</ol>';
	foreach ( $r['notes'] as $n ) {
		echo '<p class="mwh-guardnote">' . esc_html( $n ) . '</p>';
	}
	echo '</div>';
}
