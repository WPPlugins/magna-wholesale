<?php
/**
 * Overview page: numbers, setup checklist and the latest applications.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dealer order stats for the last 30 days (cached for 10 minutes).
 *
 * @return array count, total.
 */
function magna_wh_dealer_order_stats() {
	$key   = 'magna_wh_stats_' . magna_wh_price_version();
	$stats = get_transient( $key );
	if ( is_array( $stats ) ) {
		return $stats;
	}
	$orders = wc_get_orders(
		array(
			'limit'        => 1000,
			'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
			'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
			'meta_key'     => '_magna_wh_tier', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin stats, cached.
			'meta_compare' => 'EXISTS',
		)
	);
	$total  = 0.0;
	foreach ( $orders as $o ) {
		$total += (float) $o->get_total();
	}
	$stats = array(
		'count' => count( $orders ),
		'total' => $total,
	);
	set_transient( $key, $stats, 10 * MINUTE_IN_SECONDS );
	return $stats;
}

/**
 * Render.
 */
function magna_wh_page_overview() {
	$counts  = magna_wh_application_counts();
	$dealers = count( magna_wh_get_dealers( array( 'fields' => 'ID' ) ) );
	$stats   = magna_wh_dealer_order_stats();
	magna_wh_admin_open( '', __( 'Wholesale', 'magna-wholesale' ), __( 'Dealer accounts, prices and orders at a glance.', 'magna-wholesale' ) );

	echo '<div class="mwh-kpis">';
	$kpis = array(
		array( __( 'Waiting for review', 'magna-wholesale' ), number_format_i18n( $counts['pending'] + $counts['info'] ), magna_wh_admin_url( 'apps' ), $counts['pending'] ? 'is-hot' : '' ),
		array( __( 'Active dealers', 'magna-wholesale' ), number_format_i18n( $dealers ), magna_wh_admin_url( 'dealers' ), '' ),
		array( __( 'Dealer orders, 30 days', 'magna-wholesale' ), number_format_i18n( $stats['count'] ), admin_url( 'admin.php?page=wc-orders' ), '' ),
		array( __( 'Dealer sales, 30 days', 'magna-wholesale' ), wp_strip_all_tags( wc_price( $stats['total'] ) ), admin_url( 'admin.php?page=wc-orders' ), '' ),
	);
	foreach ( $kpis as $k ) {
		echo '<a class="mwh-kpi ' . esc_attr( $k[3] ) . '" href="' . esc_url( $k[2] ) . '"><span class="mwh-kpi__label">' . esc_html( $k[0] ) . '</span><span class="mwh-kpi__value">' . esc_html( html_entity_decode( $k[1], ENT_QUOTES, 'UTF-8' ) ) . '</span></a>';
	}
	echo '</div>';

	echo '<div class="mwh-cols">';
	// Checklist.
	$tier  = current( magna_wh_tiers() );
	$steps = array(
		array( (bool) magna_wh_page_url( 'application_page' ), __( 'Application page is live', 'magna-wholesale' ), __( 'Businesses apply here. You approve them in one click.', 'magna-wholesale' ), 'application' ),
		array( $tier && 'none' !== $tier['method'] && $tier['value'] > 0, __( 'Dealer pricing is set', 'magna-wholesale' ), __( 'Pick a store-wide discount, then fine tune product by product.', 'magna-wholesale' ), magna_wh_admin_url( 'pricing' ) ),
		array( (bool) magna_wh_page_url( 'quick_order_page' ), __( 'Quick order page is live', 'magna-wholesale' ), __( 'Dealers already have Quick order in My Account. A page of its own is easy to put in your menu.', 'magna-wholesale' ), 'quick' ),
		array( $dealers > 0, __( 'Approve your first dealer', 'magna-wholesale' ), __( 'Approve an application, or add an existing customer as a dealer.', 'magna-wholesale' ), magna_wh_admin_url( 'dealers' ) ),
	);
	$done  = count( array_filter( wp_list_pluck( $steps, 0 ) ) );
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Setup', 'magna-wholesale' ) . '</h2><span class="mwh-progress" style="--p:' . (int) round( 100 * $done / count( $steps ) ) . '"><span></span></span></div><ol class="mwh-steps">';
	foreach ( $steps as $s ) {
		echo '<li class="' . ( $s[0] ? 'is-done' : '' ) . '"><span class="mwh-steps__dot" aria-hidden="true"></span><div><strong>' . esc_html( $s[1] ) . '</strong><p>' . esc_html( $s[2] ) . '</p>';
		if ( ! $s[0] ) {
			if ( in_array( $s[3], array( 'application', 'quick' ), true ) ) {
				magna_wh_form_open( 'create_page', array( 'class' => 'mwh-inline' ) );
				echo '<input type="hidden" name="which" value="' . esc_attr( $s[3] ) . '"><button class="button button-primary">' . esc_html__( 'Create the page', 'magna-wholesale' ) . '</button></form>';
			} else {
				echo '<a class="button" href="' . esc_url( $s[3] ) . '">' . esc_html__( 'Set it up', 'magna-wholesale' ) . '</a>';
			}
		} elseif ( in_array( $s[3], array( 'application', 'quick' ), true ) ) {
			$url = magna_wh_page_url( 'application' === $s[3] ? 'application_page' : 'quick_order_page' );
			echo '<a class="mwh-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View page', 'magna-wholesale' ) . ' ↗</a>';
		}
		echo '</div></li>';
	}
	echo '</ol></section>';

	// Latest applications.
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Latest applications', 'magna-wholesale' ) . '</h2><a class="mwh-link" href="' . esc_url( magna_wh_admin_url( 'apps' ) ) . '">' . esc_html__( 'Open the desk', 'magna-wholesale' ) . ' →</a></div>';
	$apps = magna_wh_applications( '', 6 );
	if ( ! $apps ) {
		echo '<div class="mwh-empty"><p>' . esc_html__( 'No applications yet. Share your application page with the businesses you sell to.', 'magna-wholesale' ) . '</p></div>';
	} else {
		echo '<ul class="mwh-mini">';
		foreach ( $apps as $a ) {
			echo '<li><a href="' . esc_url( magna_wh_admin_url( 'apps', array( 'app' => $a['id'] ) ) ) . '"><span class="mwh-avatar" aria-hidden="true">' . esc_html( strtoupper( mb_substr( $a['fields']['business_name'], 0, 1 ) ) ) . '</span><span class="mwh-mini__main"><strong>' . esc_html( $a['fields']['business_name'] ) . '</strong><span>' . esc_html( $a['fields']['contact_name'] . ' · ' . magna_wh_ago( $a['date'] ) ) . '</span></span>' . magna_wh_status_chip( $a['status'] ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip is escaped.
		}
		echo '</ul>';
	}
	echo '</section></div>';
	if ( ! defined( 'MAGNA_WH_PRO' ) ) {
		echo '<p class="mwh-fine mwh-more">' . esc_html__( 'Need category rules, special prices for one dealer or pay on invoice? Magna Wholesale Pro is a separate plugin from Magna WebWorks.', 'magna-wholesale' ) . '</p>';
	}
	magna_wh_admin_close();
}

/**
 * Status chip HTML.
 *
 * @param string $status Status.
 * @return string
 */
function magna_wh_status_chip( $status ) {
	$labels = array(
		'pending'  => __( 'New', 'magna-wholesale' ),
		'info'     => __( 'Needs info', 'magna-wholesale' ),
		'approved' => __( 'Approved', 'magna-wholesale' ),
		'declined' => __( 'Declined', 'magna-wholesale' ),
	);
	$status = isset( $labels[ $status ] ) ? $status : 'pending';
	return '<span class="mwh-status mwh-status--' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ) . '</span>';
}
