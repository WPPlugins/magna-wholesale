<?php
/**
 * Dealers: the list and per-dealer settings.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product categories for selects, indented by depth.
 *
 * @return array id => label.
 */
function magna_wh_category_options() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	$out   = array();
	if ( is_wp_error( $terms ) ) {
		return $out;
	}
	$kids = array();
	foreach ( $terms as $t ) {
		$kids[ (int) $t->parent ][] = $t;
	}
	$walk = function ( $parent_id, $depth ) use ( &$walk, &$kids, &$out ) {
		if ( empty( $kids[ $parent_id ] ) ) {
			return;
		}
		foreach ( $kids[ $parent_id ] as $t ) {
			$out[ (int) $t->term_id ] = str_repeat( '- ', $depth ) . $t->name;
			$walk( (int) $t->term_id, $depth + 1 );
		}
	};
	$walk( 0, 0 );
	return $out;
}

/**
 * Render.
 */
function magna_wh_page_dealers() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
	$uid = isset( $_GET['dealer'] ) ? absint( $_GET['dealer'] ) : 0;
	if ( $uid && get_user_by( 'id', $uid ) ) {
		magna_wh_page_dealer_edit( $uid );
		return;
	}
	magna_wh_admin_open( 'dealers', __( 'Dealers', 'magna-wholesale' ), __( 'Everyone who buys at dealer prices, with their tier and any overrides.', 'magna-wholesale' ) );
	$query   = array();
	$dealers = magna_wh_get_dealers( $query );
	$tiers   = magna_wh_tiers();

	echo '<div class="mwh-toolbar"><label class="screen-reader-text" for="mwh-dealer-search">' . esc_html__( 'Search dealers', 'magna-wholesale' ) . '</label><input type="search" id="mwh-dealer-search" class="mwh-search-input" placeholder="' . esc_attr__( 'Search dealers', 'magna-wholesale' ) . '" data-mwh-filter=".mwh-dealer-row">';
	echo '<details class="mwh-pop"><summary class="button">' . esc_html__( 'Add an existing customer', 'magna-wholesale' ) . '</summary><div class="mwh-pop__body">';
	magna_wh_form_open( 'add_dealer', array( 'class' => 'mwh-form-grid' ) );
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-add-email">' . esc_html__( 'Customer email', 'magna-wholesale' ) . '</label><input id="mwh-add-email" type="email" name="email" required></div><div class="mwh-ctl mwh-ctl--wide"><label for="mwh-add-tier">' . esc_html__( 'Tier', 'magna-wholesale' ) . '</label>';
	magna_wh_select( 'tier', magna_wh_tier_options(), (string) magna_wh_opt( 'default_tier', 'dealer' ), 'mwh-add-tier' );
	echo '</div><div class="mwh-ctl mwh-ctl--wide"><button class="button button-primary">' . esc_html__( 'Make dealer', 'magna-wholesale' ) . '</button></div></form></div></details></div>';

	if ( ! $dealers ) {
		echo '<div class="mwh-panel"><div class="mwh-empty"><div class="mwh-empty__art" aria-hidden="true"></div><h2>' . esc_html__( 'No dealers yet', 'magna-wholesale' ) . '</h2><p>' . esc_html__( 'Approve an application or add an existing customer to get started.', 'magna-wholesale' ) . '</p></div></div>';
		magna_wh_admin_close();
		return;
	}
	echo '<div class="mwh-panel mwh-panel--flush"><table class="mwh-table-admin"><thead><tr><th>' . esc_html__( 'Dealer', 'magna-wholesale' ) . '</th><th>' . esc_html__( 'Tier', 'magna-wholesale' ) . '</th><th>' . esc_html__( 'Minimum', 'magna-wholesale' ) . '</th>';
	echo '<th>' . esc_html__( 'Tax exempt', 'magna-wholesale' ) . '</th><th>' . esc_html__( 'Dealer since', 'magna-wholesale' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'magna-wholesale' ) . '</span></th></tr></thead><tbody>';
	foreach ( $dealers as $u ) {
		$slug = (string) get_user_meta( $u->ID, '_magna_wh_tier', true );
		$min  = magna_wh_dealer_minimum( $u->ID );
		$mins = array();
		if ( $min['amount'] > 0 ) {
			$mins[] = wp_strip_all_tags( wc_price( $min['amount'] ) );
		}
		if ( $min['qty'] > 0 ) {
			/* translators: %d: items. */
			$mins[] = sprintf( _n( '%d item', '%d items', $min['qty'], 'magna-wholesale' ), $min['qty'] );
		}
		$name = magna_wh_dealer_name( $u->ID );
		$link = magna_wh_admin_url( 'dealers', array( 'dealer' => $u->ID ) );

		echo '<tr class="mwh-dealer-row" data-search="' . esc_attr( strtolower( $name . ' ' . $u->user_email . ' ' . $u->display_name ) ) . '"><td><a class="mwh-dealer" href="' . esc_url( $link ) . '"><span class="mwh-avatar" aria-hidden="true">' . esc_html( strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span><span><strong>' . esc_html( $name ) . '</strong><small>' . esc_html( $u->user_email ) . '</small></span></a></td>';
		echo '<td data-label="' . esc_attr__( 'Tier', 'magna-wholesale' ) . '"><span class="mwh-tier-chip">' . esc_html( isset( $tiers[ $slug ] ) ? $tiers[ $slug ]['name'] : $slug ) . '</span>' . ( magna_wh_tier( $slug ) ? '' : ' <span class="mwh-status mwh-status--declined" title="' . esc_attr__( 'This tier is not active, so retail prices apply.', 'magna-wholesale' ) . '">' . esc_html__( 'Paused', 'magna-wholesale' ) . '</span>' ) . '</td>';
		echo '<td data-label="' . esc_attr__( 'Minimum', 'magna-wholesale' ) . '">' . esc_html( $mins ? implode( ' + ', $mins ) : '-' ) . ( 'dealer' === $min['source'] ? ' <span class="mwh-ovr" title="' . esc_attr__( 'Set for this dealer', 'magna-wholesale' ) . '">●</span>' : '' ) . '</td>';
		echo '<td data-label="' . esc_attr__( 'Tax exempt', 'magna-wholesale' ) . '">' . ( magna_wh_is_tax_exempt( $u->ID ) ? '<span class="mwh-yes">' . esc_html__( 'Yes', 'magna-wholesale' ) . '</span>' : '<span class="mwh-no">-</span>' );
		echo '</td>';
		$since = (int) get_user_meta( $u->ID, '_magna_wh_since', true );
		echo '<td data-label="' . esc_attr__( 'Dealer since', 'magna-wholesale' ) . '">' . esc_html( $since ? wp_date( get_option( 'date_format' ), $since ) : '-' ) . '</td><td class="mwh-right mwh-td-actions"><a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Edit', 'magna-wholesale' ) . '</a></td></tr>';
	}
	echo '</tbody></table></div>';
	magna_wh_admin_close();
}

/**
 * Edit one dealer.
 *
 * @param int $uid User id.
 */
function magna_wh_page_dealer_edit( $uid ) {
	$u     = get_user_by( 'id', $uid );
	$name  = magna_wh_dealer_name( $uid );
	$slug  = (string) get_user_meta( $uid, '_magna_wh_tier', true );
	$tiers = magna_wh_tiers();
	$t     = isset( $tiers[ $slug ] ) ? $tiers[ $slug ] : current( $tiers );
	magna_wh_admin_open( 'dealers', $name, $u->user_email );
	echo '<p><a class="mwh-link" href="' . esc_url( magna_wh_admin_url( 'dealers' ) ) . '">← ' . esc_html__( 'All dealers', 'magna-wholesale' ) . '</a></p>';
	if ( 'approved' !== get_user_meta( $uid, '_magna_wh_status', true ) ) {
		echo '<div class="mwh-callout">' . esc_html__( 'This account is not a dealer right now. Saving will make it a dealer again.', 'magna-wholesale' ) . '</div>';
	}
	magna_wh_form_open( 'save_dealer' );
	echo '<input type="hidden" name="uid" value="' . esc_attr( (string) $uid ) . '">';
	echo '<div class="mwh-cols"><section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Account', 'magna-wholesale' ) . '</h2></div><div class="mwh-form-grid">';
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-co">' . esc_html__( 'Business name', 'magna-wholesale' ) . '</label><input id="mwh-co" type="text" name="company" value="' . esc_attr( (string) get_user_meta( $uid, '_magna_wh_company', true ) ) . '"></div>';
	echo '<div class="mwh-ctl"><label for="mwh-tier">' . esc_html__( 'Tier', 'magna-wholesale' ) . '</label>';
	magna_wh_select( 'tier', magna_wh_tier_options(), $slug, 'mwh-tier' );
	echo '</div><div class="mwh-ctl"><label for="mwh-tax">' . esc_html__( 'Tax exempt', 'magna-wholesale' ) . '</label>';
	magna_wh_tristate( 'tax', (string) get_user_meta( $uid, '_magna_wh_tax', true ), (bool) $t['tax_exempt'], 'mwh-tax' );
	echo '</div>';
	echo '</div></section>';

	echo '</div>';
	echo '<div class="mwh-savebar"><button type="submit" class="button button-primary button-large">' . esc_html__( 'Save dealer', 'magna-wholesale' ) . '</button>';
	echo '<a class="button" href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $uid ) ) . '">' . esc_html__( 'Customer profile', 'magna-wholesale' ) . '</a>';
	if ( function_exists( 'wc_get_container' ) ) {
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=wc-orders&_customer_user=' . $uid ) ) . '">' . esc_html__( 'Orders', 'magna-wholesale' ) . '</a>';
	}
	echo '</div></form>';
	/**
	 * After the dealer form (extensions can add their own box here).
	 *
	 * @param int $uid Dealer user id.
	 */
	do_action( 'magna_wh_dealer_edit_after', $uid );
	if ( 'approved' === get_user_meta( $uid, '_magna_wh_status', true ) ) {
		magna_wh_form_open( 'remove_dealer', array( 'class' => 'mwh-remove' ) );
		echo '<input type="hidden" name="uid" value="' . esc_attr( (string) $uid ) . '"><button type="submit" class="button-link mwh-danger-link" data-mwh-confirm="remove">' . esc_html__( 'Remove dealer access', 'magna-wholesale' ) . '</button></form>';
	}
	magna_wh_admin_close();
}
