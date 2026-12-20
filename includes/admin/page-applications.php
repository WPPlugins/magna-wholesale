<?php
/**
 * Approval desk: application list on the left, the selected application with one-click actions on the right.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render.
 */
function magna_wh_page_applications() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- navigation only.
	$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open';
	$sel    = isset( $_GET['app'] ) ? absint( $_GET['app'] ) : 0;
	// phpcs:enable
	$counts = magna_wh_application_counts();
	magna_wh_admin_open( 'apps', __( 'Applications', 'magna-wholesale' ), __( 'Review each business and approve it in one click. The dealer gets an email with a link to set their password.', 'magna-wholesale' ) );

	$all     = magna_wh_applications( '', 300 );
	$map     = array(
		'open'     => array( __( 'To review', 'magna-wholesale' ), $counts['pending'] + $counts['info'] ),
		'approved' => array( __( 'Approved', 'magna-wholesale' ), $counts['approved'] ),
		'declined' => array( __( 'Declined', 'magna-wholesale' ), $counts['declined'] ),
		'all'      => array( __( 'All', 'magna-wholesale' ), array_sum( $counts ) ),
	);
	$filter  = isset( $map[ $filter ] ) ? $filter : 'open';
	$list    = array_values(
		array_filter(
			$all,
			function ( $a ) use ( $filter ) {
				if ( 'all' === $filter ) {
					return true;
				}
				if ( 'open' === $filter ) {
					return in_array( $a['status'], array( 'pending', 'info' ), true );
				}
				return $a['status'] === $filter;
			}
		)
	);
	$current = $sel ? magna_wh_get_application( $sel ) : ( $list ? $list[0] : null );

	echo '<div class="mwh-desk">';
	echo '<aside class="mwh-desk__list" aria-label="' . esc_attr__( 'Applications', 'magna-wholesale' ) . '"><div class="mwh-tabs" role="tablist">';
	foreach ( $map as $k => $m ) {
		echo '<a role="tab" aria-selected="' . ( $k === $filter ? 'true' : 'false' ) . '" class="mwh-tab' . ( $k === $filter ? ' is-active' : '' ) . '" href="' . esc_url( magna_wh_admin_url( 'apps', array( 'status' => $k ) ) ) . '">' . esc_html( $m[0] ) . ' <span>' . esc_html( number_format_i18n( $m[1] ) ) . '</span></a>';
	}
	echo '</div><label class="screen-reader-text" for="mwh-app-search">' . esc_html__( 'Search applications', 'magna-wholesale' ) . '</label><input type="search" id="mwh-app-search" class="mwh-search-input" placeholder="' . esc_attr__( 'Search name, email, city', 'magna-wholesale' ) . '" data-mwh-filter=".mwh-app-card">';
	if ( ! $list ) {
		echo '<div class="mwh-empty mwh-empty--sm"><p>' . esc_html__( 'Nothing here right now.', 'magna-wholesale' ) . '</p></div>';
	}
	echo '<ul class="mwh-app-list">';
	foreach ( $list as $a ) {
		$f   = $a['fields'];
		$hay = strtolower( implode( ' ', array( $f['business_name'], $f['contact_name'], $f['email'], isset( $f['city_state'] ) ? $f['city_state'] : '' ) ) );
		$is  = $current && (int) $current['id'] === (int) $a['id'];
		echo '<li class="mwh-app-card' . ( $is ? ' is-active' : '' ) . '" data-search="' . esc_attr( $hay ) . '"><a href="' . esc_url(
			magna_wh_admin_url(
				'apps',
				array(
					'status' => $filter,
					'app'    => $a['id'],
				)
			)
		) . '"' . ( $is ? ' aria-current="true"' : '' ) . '>';
		echo '<span class="mwh-avatar" aria-hidden="true">' . esc_html( strtoupper( mb_substr( $f['business_name'], 0, 1 ) ) ) . '</span><span class="mwh-app-card__main"><strong>' . esc_html( $f['business_name'] ) . '</strong><span>' . esc_html( trim( $f['contact_name'] . ( ! empty( $f['city_state'] ) ? ' · ' . $f['city_state'] : '' ) ) ) . '</span></span>';
		echo '<span class="mwh-app-card__side">' . magna_wh_status_chip( $a['status'] ) . '<time>' . esc_html( magna_wh_ago( $a['date'] ) ) . '</time></span></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip is escaped.
	}
	echo '</ul></aside>';

	echo '<section class="mwh-desk__detail">';
	if ( ! $current ) {
		echo '<div class="mwh-empty"><div class="mwh-empty__art" aria-hidden="true"></div><h2>' . esc_html__( 'All caught up', 'magna-wholesale' ) . '</h2><p>' . esc_html__( 'New dealer applications will show up here.', 'magna-wholesale' ) . '</p>';
		$apply = magna_wh_page_url( 'application_page' );
		if ( $apply ) {
			echo '<p><a class="button" href="' . esc_url( $apply ) . '" target="_blank" rel="noopener">' . esc_html__( 'View the application page', 'magna-wholesale' ) . ' ↗</a></p>';
		}
		echo '</div>';
	} else {
		magna_wh_render_application( $current );
	}
	echo '</section></div>';
	magna_wh_admin_close();
}

/**
 * One application in the detail panel.
 *
 * @param array $a Application.
 */
function magna_wh_render_application( $a ) {
	$f      = $a['fields'];
	$fields = magna_wh_form_fields();
	$user   = $f['email'] ? get_user_by( 'email', $f['email'] ) : false;
	echo '<div class="mwh-app">';
	echo '<header class="mwh-app__head"><span class="mwh-avatar mwh-avatar--lg" aria-hidden="true">' . esc_html( strtoupper( mb_substr( $f['business_name'], 0, 1 ) ) ) . '</span><div class="mwh-app__title"><h2>' . esc_html( $f['business_name'] ) . '</h2><p>' . esc_html( $f['contact_name'] ) . ' · ';
	/* translators: %s: time ago. */
	echo esc_html( sprintf( __( 'applied %s', 'magna-wholesale' ), magna_wh_ago( $a['date'] ) ) ) . '</p></div>' . magna_wh_status_chip( $a['status'] ) . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip is escaped.

	echo '<div class="mwh-app__quick">';
	echo '<a class="mwh-pill" href="' . esc_url( 'mailto:' . $f['email'] ) . '"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span>' . esc_html( $f['email'] ) . '</a>';
	if ( ! empty( $f['phone'] ) ) {
		echo '<a class="mwh-pill" href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $f['phone'] ) ) . '"><span class="dashicons dashicons-phone" aria-hidden="true"></span>' . esc_html( $f['phone'] ) . '</a>';
	}
	if ( ! empty( $f['website'] ) ) {
		echo '<a class="mwh-pill" href="' . esc_url( $f['website'] ) . '" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $f['website'] ) ) ) . '</a>';
	}
	if ( $user && 'approved' === get_user_meta( $user->ID, '_magna_wh_status', true ) && 'approved' !== $a['status'] ) {
		echo '<a class="mwh-pill mwh-pill--warn" href="' . esc_url( magna_wh_admin_url( 'dealers', array( 'dealer' => $user->ID ) ) ) . '"><span class="dashicons dashicons-warning" aria-hidden="true"></span>' . esc_html__( 'Already a dealer', 'magna-wholesale' ) . '</a>';
	} elseif ( $user ) {
		$orders = function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $user->ID ) : 0;
		/* translators: %d: number of orders. */
		echo '<span class="mwh-pill mwh-pill--soft"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span>' . esc_html( sprintf( _n( 'Existing customer, %d order', 'Existing customer, %d orders', $orders, 'magna-wholesale' ), $orders ) ) . '</span>';
	}
	echo '</div>';

	echo '<dl class="mwh-facts">';
	foreach ( $fields as $key => $def ) {
		if ( in_array( $key, array( 'business_name', 'contact_name', 'email', 'phone', 'website', 'certificate' ), true ) ) {
			continue;
		}
		$v = isset( $f[ $key ] ) ? $f[ $key ] : '';
		if ( '' === $v || array() === $v ) {
			continue;
		}
		$wide = in_array( $def['type'], array( 'textarea', 'checkboxes' ), true );
		echo '<div class="mwh-fact' . ( $wide ? ' mwh-fact--wide' : '' ) . '"><dt>' . esc_html( $def['label'] ) . '</dt><dd>' . nl2br( esc_html( is_array( $v ) ? implode( ', ', $v ) : $v ) ) . '</dd></div>';
	}
	echo '</dl>';

	$others = magna_wh_applications_for_email( $f['email'], (int) $a['id'] );
	if ( $others && 'approved' !== $a['status'] ) {
		echo '<div class="mwh-callout mwh-callout--warn">';
		/* translators: %d: number of other applications. */
		echo esc_html( sprintf( _n( 'This email has %d other application.', 'This email has %d other applications.', count( $others ), 'magna-wholesale' ), count( $others ) ) ) . ' ';
		foreach ( $others as $o ) {
			echo '<a href="' . esc_url(
				magna_wh_admin_url(
					'apps',
					array(
						'status' => 'all',
						'app'    => $o['id'],
					)
				)
			) . '">#' . esc_html( (string) $o['id'] ) . '</a> ' . magna_wh_status_chip( $o['status'] ) . ' '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- chip is escaped.
		}
		echo '</div>';
	}

	if ( 'approved' === $a['status'] ) {
		$uid = (int) get_post_meta( $a['id'], '_magna_wh_user', true );
		echo '<div class="mwh-callout mwh-callout--ok"><strong>' . esc_html__( 'Approved dealer', 'magna-wholesale' ) . '</strong>';
		if ( $uid ) {
			echo ' <a class="button" href="' . esc_url( magna_wh_admin_url( 'dealers', array( 'dealer' => $uid ) ) ) . '">' . esc_html__( 'Edit dealer', 'magna-wholesale' ) . '</a>';
		}
		echo '</div>';
	} else {
		magna_wh_render_decision( $a );
	}

	if ( $a['log'] ) {
		echo '<div class="mwh-log"><h3>' . esc_html__( 'History', 'magna-wholesale' ) . '</h3><ol>';
		foreach ( array_reverse( $a['log'] ) as $entry ) {
			$who = ! empty( $entry['by'] ) ? get_the_author_meta( 'display_name', (int) $entry['by'] ) : '';
			echo '<li><span class="mwh-log__dot" aria-hidden="true"></span><span>' . esc_html( $entry['text'] ) . '</span><time>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['t'] ) . ( $who ? ' · ' . $who : '' ) ) . '</time></li>';
		}
		echo '</ol></div>';
	}
	echo '</div>';
}

/**
 * Approve / info / decline controls.
 *
 * @param array $a Application.
 */
function magna_wh_render_decision( $a ) {
	$tiers   = magna_wh_tiers();
	$default = (string) magna_wh_opt( 'default_tier', 'dealer' );
	$default = isset( $tiers[ $default ] ) ? $default : (string) key( $tiers );
	$t       = $tiers[ $default ];
	echo '<div class="mwh-decide" data-mwh-decide>';
	echo '<div class="mwh-seg" role="tablist"><button type="button" role="tab" class="is-active" aria-selected="true" data-mwh-pane="approve">' . esc_html__( 'Approve', 'magna-wholesale' ) . '</button><button type="button" role="tab" aria-selected="false" data-mwh-pane="info">' . esc_html__( 'Ask for info', 'magna-wholesale' ) . '</button><button type="button" role="tab" aria-selected="false" data-mwh-pane="decline">' . esc_html__( 'Decline', 'magna-wholesale' ) . '</button></div>';

	echo '<div class="mwh-pane is-active" data-pane="approve">';
	magna_wh_form_open( 'approve', array( 'class' => 'mwh-form-grid' ) );
	echo '<input type="hidden" name="app" value="' . esc_attr( (string) $a['id'] ) . '">';
	echo '<div class="mwh-ctl"><label for="mwh-tier">' . esc_html__( 'Tier', 'magna-wholesale' ) . '</label>';
	magna_wh_select( 'tier', magna_wh_tier_options(), $default, 'mwh-tier' );
	echo '<small>' . esc_html( magna_wh_method_words( $t['method'], $t['value'] ) ) . '</small></div>';
	echo '<div class="mwh-ctl"><label for="mwh-tax">' . esc_html__( 'Tax exempt', 'magna-wholesale' ) . '</label>';
	magna_wh_tristate( 'tax', 'inherit', (bool) $t['tax_exempt'], 'mwh-tax' );
	echo '</div>';
	do_action( 'magna_wh_approve_fields', $a );
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-note">' . esc_html__( 'Personal note in the welcome email', 'magna-wholesale' ) . ' <span class="mwh-opt">' . esc_html__( 'optional', 'magna-wholesale' ) . '</span></label><textarea id="mwh-note" name="note" rows="2"></textarea></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide mwh-actions-row"><button type="submit" class="button button-primary button-hero mwh-approve-btn" data-mwh-approve>' . esc_html__( 'Approve dealer', 'magna-wholesale' ) . '</button>';
	if ( magna_wh_opt( 'quiet_hours', 1 ) && magna_wh_is_quiet_hours() ) {
		echo '<small class="mwh-quiet">' . esc_html__( 'Quiet hours: the welcome email will go out at 9 AM.', 'magna-wholesale' ) . '</small>';
	}
	echo '</div></form></div>';

	foreach ( array( 'info', 'decline' ) as $pane ) {
		echo '<div class="mwh-pane" data-pane="' . esc_attr( $pane ) . '" hidden>';
		magna_wh_form_open( 'reply', array( 'class' => 'mwh-form-grid' ) );
		echo '<input type="hidden" name="app" value="' . esc_attr( (string) $a['id'] ) . '"><input type="hidden" name="status" value="' . esc_attr( 'info' === $pane ? 'info' : 'declined' ) . '">';
		echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-msg-' . esc_attr( $pane ) . '">' . esc_html( 'info' === $pane ? __( 'What do you need from them?', 'magna-wholesale' ) : __( 'Reason (sent to the applicant)', 'magna-wholesale' ) ) . '</label><textarea id="mwh-msg-' . esc_attr( $pane ) . '" name="message" rows="3"' . ( 'info' === $pane ? ' required' : '' ) . ' placeholder="' . esc_attr( 'info' === $pane ? __( 'For example: please send a copy of your resale certificate.', 'magna-wholesale' ) : __( 'Optional', 'magna-wholesale' ) ) . '"></textarea></div>';
		echo '<div class="mwh-ctl mwh-ctl--wide"><button type="submit" class="button ' . ( 'decline' === $pane ? 'mwh-danger' : 'button-primary' ) . '"' . ( 'decline' === $pane ? ' data-mwh-confirm="decline"' : '' ) . '>' . esc_html( 'info' === $pane ? __( 'Send request', 'magna-wholesale' ) : __( 'Decline application', 'magna-wholesale' ) ) . '</button></div></form></div>';
	}
	echo '</div>';
}
