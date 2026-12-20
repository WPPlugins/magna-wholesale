<?php
/**
 * Dealer accounts: approve, decline, update and remove.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Approve an application: link or create the customer, set the tier and email the dealer.
 *
 * @param int   $app_id Application post id.
 * @param array $args   tier, tax, note (add-ons may add more).
 * @return int|WP_Error User id.
 */
function magna_wh_approve_application( $app_id, $args = array() ) {
	$app = magna_wh_get_application( $app_id );
	if ( ! $app ) {
		return new WP_Error( 'magna_wh_app', __( 'Application not found.', 'magna-wholesale' ) );
	}
	if ( 'approved' === $app['status'] ) {
		return new WP_Error( 'magna_wh_already', __( 'This application is already approved. Change the tier on the dealer page instead.', 'magna-wholesale' ) );
	}
	$existing = $app['fields']['email'] ? get_user_by( 'email', $app['fields']['email'] ) : false;
	if ( $existing && 'approved' === get_user_meta( $existing->ID, '_magna_wh_status', true ) ) {
		return new WP_Error( 'magna_wh_is_dealer', __( 'This email already has a dealer account. Edit that dealer instead, or decline this application.', 'magna-wholesale' ) );
	}
	if ( $existing && user_can( $existing, 'manage_woocommerce' ) ) {
		return new WP_Error( 'magna_wh_staff', __( 'This email belongs to a store manager account, so it cannot become a dealer.', 'magna-wholesale' ) );
	}
	// One approval at a time per application (double clicks, two tabs).
	if ( ! magna_wh_lock( 'approve_' . (int) $app_id ) ) {
		return new WP_Error( 'magna_wh_busy', __( 'This application is being approved right now.', 'magna-wholesale' ) );
	}
	wp_cache_delete( (int) $app_id, 'post_meta' );
	if ( 'approved' === get_post_meta( $app_id, '_magna_wh_app_status', true ) ) {
		magna_wh_unlock( 'approve_' . (int) $app_id );
		return new WP_Error( 'magna_wh_already', __( 'This application is already approved. Change the tier on the dealer page instead.', 'magna-wholesale' ) );
	}
	$tiers = magna_wh_tiers();
	$tier  = isset( $args['tier'] ) ? sanitize_key( $args['tier'] ) : '';
	if ( ! isset( $tiers[ $tier ] ) ) {
		$tier = (string) magna_wh_opt( 'default_tier', 'dealer' );
		if ( ! isset( $tiers[ $tier ] ) ) {
			$tier = (string) key( $tiers );
		}
	}
	$email   = $app['fields']['email'];
	$user    = get_user_by( 'email', $email );
	$created = false;
	if ( ! $user ) {
		$names = explode( ' ', trim( $app['fields']['contact_name'] ), 2 );
		$login = wc_create_new_customer_username( $email, array( 'first_name' => $names[0] ) );
		$uid   = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24, true, true ),
				'first_name'   => $names[0],
				'last_name'    => isset( $names[1] ) ? $names[1] : '',
				'display_name' => $app['fields']['contact_name'],
				'role'         => 'customer',
			)
		);
		if ( is_wp_error( $uid ) ) {
			magna_wh_unlock( 'approve_' . (int) $app_id );
			return $uid;
		}
		$user    = get_user_by( 'id', $uid );
		$created = true;
		update_user_meta( $uid, 'billing_email', $email );
		update_user_meta( $uid, 'billing_first_name', $names[0] );
		update_user_meta( $uid, 'billing_last_name', isset( $names[1] ) ? $names[1] : '' );
		update_user_meta( $uid, 'billing_company', $app['fields']['business_name'] );
		if ( ! empty( $app['fields']['phone'] ) ) {
			update_user_meta( $uid, 'billing_phone', $app['fields']['phone'] );
		}
	}
	$uid = (int) $user->ID;
	magna_wh_set_dealer(
		$uid,
		array_merge(
			$args,
			array(
				'tier'    => $tier,
				'company' => $app['fields']['business_name'],
				'app'     => $app_id,
			)
		)
	);
	update_post_meta( $app_id, '_magna_wh_app_status', 'approved' );
	update_post_meta( $app_id, '_magna_wh_user', $uid );
	update_post_meta( $app_id, '_magna_wh_decided', time() );
	magna_wh_log( $app_id, __( 'Approved', 'magna-wholesale' ) . ' (' . $tiers[ $tier ]['name'] . ')' );

	// Email.
	$store = magna_wh_store_name();
	$body  = magna_wh_p( sprintf( /* translators: %s: first name. */ __( 'Hi %s,', 'magna-wholesale' ), $user->first_name ? $user->first_name : $app['fields']['contact_name'] ) );
	/* translators: %s: store name. */
	$body .= magna_wh_p( sprintf( __( 'Good news: your dealer account with %s is approved. Your dealer prices show on every product as soon as you log in.', 'magna-wholesale' ), $store ) );
	if ( $created ) {
		$key   = get_password_reset_key( $user );
		$url   = is_wp_error( $key ) ? wc_get_page_permalink( 'myaccount' ) : add_query_arg(
			array(
				'key' => $key,
				'id'  => $uid,
			),
			wc_get_endpoint_url( 'lost-password', '', wc_get_page_permalink( 'myaccount' ) )
		);
		$body .= magna_wh_email_button( $url, __( 'Set your password', 'magna-wholesale' ) );
	} else {
		$body .= magna_wh_email_button( wc_get_page_permalink( 'myaccount' ), __( 'Log in to see your prices', 'magna-wholesale' ) );
	}
	if ( ! empty( $args['note'] ) ) {
		$body .= magna_wh_p( sanitize_textarea_field( $args['note'] ) );
	}
	$quick = magna_wh_quick_order_url();
	if ( $quick ) {
		$body .= magna_wh_p( __( 'Tip: use quick order to paste a parts list and add it to your cart in one step:', 'magna-wholesale' ) ) . '<p><a href="' . esc_url( $quick ) . '">' . esc_html( $quick ) . '</a></p>';
	}
	/* translators: %s: store name. */
	magna_wh_mail( $email, sprintf( __( 'Your %s dealer account is approved', 'magna-wholesale' ), $store ), __( 'You are approved', 'magna-wholesale' ), $body, true );
	/**
	 * Fires after an application is approved.
	 *
	 * @param int   $uid    Dealer user id.
	 * @param int   $app_id Application id.
	 * @param array $args   Approval choices.
	 */
	do_action( 'magna_wh_dealer_approved', $uid, $app_id, $args );
	magna_wh_unlock( 'approve_' . (int) $app_id );
	return $uid;
}

/**
 * Decline or ask for more info.
 *
 * @param int    $app_id  Application id.
 * @param string $status  declined|info.
 * @param string $message Message to the applicant.
 * @return bool
 */
function magna_wh_reply_application( $app_id, $status, $message ) {
	$app = magna_wh_get_application( $app_id );
	if ( ! $app || ! in_array( $status, array( 'declined', 'info' ), true ) || 'approved' === $app['status'] ) {
		return false;
	}
	if ( 'declined' === $status && 'declined' === $app['status'] ) {
		return true; // Already declined: no second email.
	}
	$message = sanitize_textarea_field( $message );
	update_post_meta( $app_id, '_magna_wh_app_status', $status );
	update_post_meta( $app_id, '_magna_wh_decided', time() );
	magna_wh_log( $app_id, ( 'declined' === $status ? __( 'Declined', 'magna-wholesale' ) : __( 'Asked for more info', 'magna-wholesale' ) ) . ( $message ? ': ' . $message : '' ) );
	$store = magna_wh_store_name();
	$body  = magna_wh_p( sprintf( /* translators: %s: name. */ __( 'Hi %s,', 'magna-wholesale' ), $app['fields']['contact_name'] ) );
	if ( 'declined' === $status ) {
		/* translators: %s: store name. */
		$body   .= magna_wh_p( sprintf( __( 'Thanks for applying for a dealer account with %s. We are not able to approve it right now.', 'magna-wholesale' ), $store ) );
		$subject = __( 'About your dealer application', 'magna-wholesale' );
	} else {
		/* translators: %s: store name. */
		$body   .= magna_wh_p( sprintf( __( 'Thanks for applying for a dealer account with %s. We need a little more information before we can approve it.', 'magna-wholesale' ), $store ) );
		$subject = __( 'We need a bit more info for your dealer account', 'magna-wholesale' );
	}
	if ( $message ) {
		$body .= '<blockquote style="margin:16px 0;padding:12px 16px;border-left:4px solid #2B59FF;background:#f5f7ff">' . nl2br( esc_html( $message ) ) . '</blockquote>';
	}
	$body .= magna_wh_p( __( 'Just reply to this email if you have questions.', 'magna-wholesale' ) );
	magna_wh_mail( $app['fields']['email'], $subject, $subject, $body, true );
	return true;
}

/**
 * Set or update dealer settings.
 *
 * @param int   $uid  User id.
 * @param array $args tier, tax (inherit|on|off), company, app (add-ons may add more).
 */
function magna_wh_set_dealer( $uid, $args ) {
	$uid = (int) $uid;
	if ( isset( $args['tier'] ) && magna_wh_tier( sanitize_key( $args['tier'] ) ) ) {
		update_user_meta( $uid, '_magna_wh_tier', sanitize_key( $args['tier'] ) );
	}
	update_user_meta( $uid, '_magna_wh_status', 'approved' );
	if ( ! get_user_meta( $uid, '_magna_wh_since', true ) ) {
		update_user_meta( $uid, '_magna_wh_since', time() );
	}
	$flags = array( 'tax' );
	foreach ( $flags as $k ) {
		if ( isset( $args[ $k ] ) ) {
			$v = in_array( $args[ $k ], array( 'inherit', 'on', 'off' ), true ) ? $args[ $k ] : 'inherit';
			update_user_meta( $uid, '_magna_wh_' . $k, $v );
		}
	}
	if ( ! empty( $args['company'] ) ) {
		update_user_meta( $uid, '_magna_wh_company', sanitize_text_field( $args['company'] ) );
	}
	if ( ! empty( $args['app'] ) ) {
		update_user_meta( $uid, '_magna_wh_app', (int) $args['app'] );
	}
	magna_wh_bump_price_version();
}

/**
 * Remove dealer access (the customer account stays).
 *
 * @param int $uid User id.
 */
function magna_wh_remove_dealer( $uid ) {
	update_user_meta( (int) $uid, '_magna_wh_status', 'removed' );
	magna_wh_bump_price_version();
}

/**
 * Approved dealers.
 *
 * @param array $args Extra get_users args.
 * @return WP_User[]
 */
function magna_wh_get_dealers( $args = array() ) {
	return get_users(
		array_merge(
			array(
				'meta_key'   => '_magna_wh_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => 'approved', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'    => 'registered',
				'order'      => 'DESC',
				'number'     => 500,
			),
			$args
		)
	);
}

/**
 * Dealer display name (company first).
 *
 * @param int $uid User id.
 * @return string
 */
function magna_wh_dealer_name( $uid ) {
	$c = get_user_meta( $uid, '_magna_wh_company', true );
	if ( $c ) {
		return $c;
	}
	$u = get_user_by( 'id', $uid );
	return $u ? $u->display_name : '#' . (int) $uid;
}
