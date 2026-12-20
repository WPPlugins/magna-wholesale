<?php
/**
 * Admin form handlers (admin-post.php). Every handler checks the nonce and manage_woocommerce.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

$magna_wh_actions = array( 'approve', 'reply', 'save_dealer', 'remove_dealer', 'add_dealer', 'save_tiers', 'save_guards', 'save_settings', 'create_page' );
foreach ( $magna_wh_actions as $magna_wh_action ) {
	add_action( 'admin_post_magna_wh_' . $magna_wh_action, 'magna_wh_handle_' . $magna_wh_action );
}
unset( $magna_wh_actions, $magna_wh_action );

/**
 * Nonce + capability gate.
 *
 * @param string $action Action.
 */
function magna_wh_admin_gate( $action ) {
	check_admin_referer( 'magna_wh_' . $action );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'magna-wholesale' ), 403 );
	}
}

/**
 * Posted text value.
 *
 * @param string $key     Key.
 * @param string $fallback Fallback.
 * @return string
 */
function magna_wh_post( $key, $fallback = '' ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers run magna_wh_admin_gate() first.
	return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $fallback;
}

/**
 * Posted array (raw, unslashed; callers sanitize each value).
 *
 * @param string $key Key.
 * @return array
 */
function magna_wh_post_array( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- gate checked; values sanitized by callers.
	return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array();
}

/**
 * Redirect back with a message.
 *
 * @param string $page Page.
 * @param array  $args Args.
 * @param string $msg  Message key.
 */
function magna_wh_back( $page, $args, $msg ) {
	wp_safe_redirect( magna_wh_admin_url( $page, array_merge( $args, array( 'mwh_msg' => $msg ) ) ) );
	exit;
}

/**
 * Redirect back with a specific error message.
 *
 * @param string $page Page.
 * @param array  $args Args.
 * @param string $text Message.
 */
function magna_wh_back_error( $page, $args, $text ) {
	set_transient( 'magna_wh_err_' . get_current_user_id(), (string) $text, 5 * MINUTE_IN_SECONDS );
	magna_wh_back( $page, $args, 'error_msg' );
}

/**
 * Approve.
 */
function magna_wh_handle_approve() {
	magna_wh_admin_gate( 'approve' );
	$id   = absint( magna_wh_post( 'app' ) );
	$args = array(
		'tier' => sanitize_key( magna_wh_post( 'tier' ) ),
		'tax'  => sanitize_key( magna_wh_post( 'tax', 'inherit' ) ),
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- gate checked.
		'note' => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
	);
	$res  = magna_wh_approve_application( $id, $args );
	if ( is_wp_error( $res ) ) {
		magna_wh_back_error( 'apps', array( 'app' => $id ), $res->get_error_message() );
	}
	$quiet = magna_wh_opt( 'quiet_hours', 1 ) && magna_wh_is_quiet_hours();
	magna_wh_back( 'apps', array( 'app' => $id ), $quiet ? 'approved_q' : 'approved' );
}

/**
 * Decline / needs info.
 */
function magna_wh_handle_reply() {
	magna_wh_admin_gate( 'reply' );
	$id     = absint( magna_wh_post( 'app' ) );
	$status = 'declined' === magna_wh_post( 'status' ) ? 'declined' : 'info';
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- gate checked.
	$msg = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
	if ( ! magna_wh_reply_application( $id, $status, $msg ) ) {
		magna_wh_back_error( 'apps', array( 'app' => $id ), __( 'This application is already approved, so it cannot be declined here. Remove dealer access on the dealer page instead.', 'magna-wholesale' ) );
	}
	magna_wh_back( 'apps', array( 'app' => $id ), $status );
}

/**
 * Save one dealer.
 */
function magna_wh_handle_save_dealer() {
	magna_wh_admin_gate( 'save_dealer' );
	$uid = absint( magna_wh_post( 'uid' ) );
	if ( ! $uid || ! get_user_by( 'id', $uid ) ) {
		magna_wh_back( 'dealers', array(), 'error' );
	}
	$args = array(
		'tier'    => sanitize_key( magna_wh_post( 'tier' ) ),
		'tax'     => sanitize_key( magna_wh_post( 'tax', 'inherit' ) ),
		'company' => magna_wh_post( 'company' ),
	);
	magna_wh_set_dealer( $uid, $args );
	magna_wh_back( 'dealers', array( 'dealer' => $uid ), 'saved' );
}

/**
 * Product id from an id or SKU typed by the admin.
 *
 * @param string $ref Id or SKU.
 * @return int
 */
function magna_wh_product_ref( $ref ) {
	$ref = trim( (string) $ref );
	if ( '' === $ref ) {
		return 0;
	}
	$id = wc_get_product_id_by_sku( $ref );
	if ( ! $id && ctype_digit( $ref ) && in_array( get_post_type( (int) $ref ), array( 'product', 'product_variation' ), true ) ) {
		$id = (int) $ref;
	}
	return (int) $id;
}

/**
 * Remove dealer access.
 */
function magna_wh_handle_remove_dealer() {
	magna_wh_admin_gate( 'remove_dealer' );
	magna_wh_remove_dealer( absint( magna_wh_post( 'uid' ) ) );
	magna_wh_back( 'dealers', array(), 'removed' );
}

/**
 * Make an existing customer a dealer.
 */
function magna_wh_handle_add_dealer() {
	magna_wh_admin_gate( 'add_dealer' );
	$email = sanitize_email( magna_wh_post( 'email' ) );
	$user  = $email ? get_user_by( 'email', $email ) : false;
	if ( ! $user ) {
		magna_wh_back( 'dealers', array(), 'nouser' );
	}
	magna_wh_set_dealer(
		$user->ID,
		array(
			'tier'    => sanitize_key( magna_wh_post( 'tier' ) ),
			'company' => get_user_meta( $user->ID, 'billing_company', true ),
		)
	);
	magna_wh_back( 'dealers', array( 'dealer' => $user->ID ), 'added' );
}


/**
 * Save tiers.
 */
function magna_wh_handle_save_tiers() {
	magna_wh_admin_gate( 'save_tiers' );
	$all    = magna_wh_tiers();
	$posted = magna_wh_post_array( 'tiers' );
	$out    = array();
	foreach ( $all as $slug => $t ) {
		$p = isset( $posted[ $slug ] ) && is_array( $posted[ $slug ] ) ? $posted[ $slug ] : null;
		if ( ! $p ) {
			$out[ $slug ] = $t;
			continue;
		}
		if ( ! empty( $p['delete'] ) && count( $all ) > 1 ) {
			continue;
		}
		$bad = magna_wh_tier_post_problem( $p, $t['name'] );
		if ( $bad ) {
			magna_wh_back_error( 'pricing', array(), $bad );
		}
		$out[ $slug ] = magna_wh_tier_from_post( $p, $t );
	}
	$new = magna_wh_post_array( 'new_tier' );
	if ( ! empty( $new['name'] ) ) {
		$slug = sanitize_key( sanitize_title( $new['name'] ) );
		$bad  = magna_wh_tier_post_problem( $new, sanitize_text_field( $new['name'] ) );
		if ( $bad ) {
			magna_wh_back_error( 'pricing', array(), $bad );
		}
		if ( $slug && ! isset( $out[ $slug ] ) ) {
			$out[ $slug ] = magna_wh_tier_from_post( $new, magna_wh_normalize_tier( array() ) );
		}
	}
	update_option( 'magna_wh_tiers', $out, true );
	magna_wh_bump_price_version();
	magna_wh_back( 'pricing', array(), 'saved' );
}

/**
 * Problem with a posted tier, or ''. Nothing is saved when a value cannot be read.
 *
 * @param array  $p    Posted tier.
 * @param string $name Tier name.
 * @return string
 */
function magna_wh_tier_post_problem( $p, $name ) {
	$method = isset( $p['method'] ) ? sanitize_key( $p['method'] ) : 'percent_off';
	$raw    = isset( $p['value'] ) ? trim( sanitize_text_field( $p['value'] ) ) : '';
	if ( 'none' !== $method && '' !== $raw && '0' !== $raw ) {
		$v = magna_wh_check_rule_value( $raw, $method );
		if ( is_wp_error( $v ) ) {
			/* translators: 1: tier, 2: problem. */
			return sprintf( __( 'Nothing was saved. %1$s: %2$s', 'magna-wholesale' ), $name, $v->get_error_message() );
		}
	}
	$min = isset( $p['min_amount'] ) ? trim( sanitize_text_field( $p['min_amount'] ) ) : '';
	if ( '' !== $min ) {
		$m = magna_wh_strict_num( $min );
		if ( null === $m || $m < 0 ) {
			/* translators: 1: tier, 2: what was typed. */
			return sprintf( __( 'Nothing was saved. %1$s: the minimum order "%2$s" is not an amount.', 'magna-wholesale' ), $name, mb_substr( $min, 0, 20 ) );
		}
	}
	return '';
}

/**
 * Posted rule rows checked for readable values. Redirects back with the problem when one is bad.
 *
 * @param array  $rows Rows.
 * @param string $page Page to return to.
 * @param array  $args Return args.
 */
function magna_wh_check_rule_rows( $rows, $page, $args ) {
	$n = 0;
	foreach ( $rows as $row ) {
		++$n;
		if ( ! is_array( $row ) || '' === trim( (string) ( isset( $row['value'] ) ? $row['value'] : '' ) ) ) {
			continue;
		}
		$method = isset( $row['method'] ) ? sanitize_key( $row['method'] ) : 'percent_off';
		$v      = magna_wh_check_rule_value( sanitize_text_field( $row['value'] ), $method );
		if ( is_wp_error( $v ) ) {
			/* translators: 1: row number, 2: problem. */
			magna_wh_back_error( $page, $args, sprintf( __( 'Nothing was saved. Rule %1$d: %2$s', 'magna-wholesale' ), $n, $v->get_error_message() ) );
		}
	}
}

/**
 * Tier from posted values.
 *
 * @param array $p   Posted.
 * @param array $old Current tier.
 * @return array
 */
function magna_wh_tier_from_post( $p, $old ) {
	$method = isset( $p['method'] ) ? sanitize_key( $p['method'] ) : 'percent_off';
	if ( ! in_array( $method, array( 'percent_off', 'none' ), true ) ) {
		$method = $old['method'];
	}
	$new = array(
		'name'       => isset( $p['name'] ) ? sanitize_text_field( $p['name'] ) : $old['name'],
		'method'     => $method,
		'value'      => isset( $p['value'] ) ? (float) magna_wh_strict_num( sanitize_text_field( $p['value'] ) ) : 0,
		'min_amount' => isset( $p['min_amount'] ) ? (float) magna_wh_strict_num( sanitize_text_field( $p['min_amount'] ) ) : 0,
		'min_qty'    => isset( $p['min_qty'] ) ? absint( $p['min_qty'] ) : 0,
		'tax_exempt' => ! empty( $p['tax_exempt'] ),
	);
	// Anything else saved on the tier is kept as it is.
	return magna_wh_normalize_tier( array_merge( $old, $new ) );
}


/**
 * Save cost source and guards.
 */
function magna_wh_handle_save_guards() {
	magna_wh_admin_gate( 'save_guards' );
	magna_wh_update_settings(
		array(
			'cost_meta'          => sanitize_key( magna_wh_post( 'cost_meta', '_magna_wh_cost' ) ),
			'cost_fallback_pct'  => max( 0, min( 100, magna_wh_num( magna_wh_post( 'cost_fallback_pct', '0' ) ) ) ),
			'never_below_cost'   => magna_wh_post( 'never_below_cost' ) ? 1 : 0,
			'never_above_retail' => magna_wh_post( 'never_above_retail' ) ? 1 : 0,
		)
	);
	magna_wh_back( 'pricing', array(), 'saved' );
}

/**
 * Save settings (one section at a time).
 */
function magna_wh_handle_save_settings() {
	magna_wh_admin_gate( 'save_settings' );
	$section = sanitize_key( magna_wh_post( 'section' ) );
	$v       = array();
	switch ( $section ) {
		case 'prices':
			$vis                     = magna_wh_post( 'price_visibility', 'everyone' );
			$v['price_visibility']   = in_array( $vis, array( 'everyone', 'logged_in', 'dealers' ), true ) ? $vis : 'everyone';
			$v['hidden_scope']       = 'categories' === magna_wh_post( 'hidden_scope' ) ? 'categories' : 'all';
			$v['hidden_cats']        = array_values( array_filter( array_map( 'absint', magna_wh_post_array( 'hidden_cats' ) ) ) );
			$v['hidden_text']        = magna_wh_post( 'hidden_text' );
			$v['dealer_label']       = magna_wh_post( 'dealer_label' );
			$v['show_retail_strike'] = magna_wh_post( 'show_retail_strike' ) ? 1 : 0;
			break;
		case 'form':
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- gate checked.
			$v['form_title']     = magna_wh_post( 'form_title' );
			$v['form_intro']     = isset( $_POST['form_intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['form_intro'] ) ) : '';
			$v['form_perks']     = isset( $_POST['form_perks'] ) ? sanitize_textarea_field( wp_unslash( $_POST['form_perks'] ) ) : '';
			$v['business_types'] = isset( $_POST['business_types'] ) ? sanitize_textarea_field( wp_unslash( $_POST['business_types'] ) ) : '';
			$v['interests']      = isset( $_POST['interests'] ) ? sanitize_textarea_field( wp_unslash( $_POST['interests'] ) ) : '';
			// phpcs:enable
			$v['interests_label'] = magna_wh_post( 'interests_label' );
			$fields               = array();
			foreach ( magna_wh_post_array( 'fields' ) as $key => $f ) {
				$fields[ sanitize_key( $key ) ] = array(
					'label' => isset( $f['label'] ) ? sanitize_text_field( $f['label'] ) : '',
					'on'    => ! empty( $f['on'] ) ? 1 : 0,
					'req'   => ! empty( $f['req'] ) ? 1 : 0,
				);
			}
			$v['form_fields']  = $fields;
			$v['auto_approve'] = magna_wh_post( 'auto_approve' ) ? 1 : 0;
			$v['default_tier'] = sanitize_key( magna_wh_post( 'default_tier', 'dealer' ) );
			$v['notify_email'] = sanitize_email( magna_wh_post( 'notify_email' ) );
			break;
		case 'pages':
			$v['application_page']   = absint( magna_wh_post( 'application_page' ) );
			$v['quick_order_page']   = absint( magna_wh_post( 'quick_order_page' ) );
			$v['quick_order_access'] = 'everyone' === magna_wh_post( 'quick_order_access' ) ? 'everyone' : 'dealers';
			break;
		case 'look':
			$accent                   = sanitize_hex_color( magna_wh_post( 'accent', '#2B59FF' ) );
			$v['accent']              = $accent ? $accent : '#2B59FF';
			$v['radius']              = max( 0, min( 24, absint( magna_wh_post( 'radius', '12' ) ) ) );
			$v['inherit_fonts']       = magna_wh_post( 'inherit_fonts' ) ? 1 : 0;
			$v['quiet_hours']         = magna_wh_post( 'quiet_hours' ) ? 1 : 0;
			$v['delete_on_uninstall'] = magna_wh_post( 'delete_on_uninstall' ) ? 1 : 0;
			break;
	}
	if ( $v ) {
		magna_wh_update_settings( $v );
		if ( 'pages' === $section ) {
			magna_wh_flag_flush();
		}
	}
	magna_wh_back( 'settings', array( 'tab' => $section ), 'saved' );
}

/**
 * Ask for a rewrite flush on the next load.
 */
function magna_wh_flag_flush() {
	update_option( 'magna_wh_flush_rewrite', 1, true );
}

/**
 * Create the application or quick order page.
 */
function magna_wh_handle_create_page() {
	magna_wh_admin_gate( 'create_page' );
	$which = 'quick' === magna_wh_post( 'which' ) ? 'quick' : 'application';
	$id    = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'quick' === $which ? __( 'Quick order', 'magna-wholesale' ) : __( 'Become a dealer', 'magna-wholesale' ),
			'post_content' => magna_wh_page_block( $which ),
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		magna_wh_back( '', array(), 'error' );
	}
	magna_wh_update_settings( array( ( 'quick' === $which ? 'quick_order_page' : 'application_page' ) => (int) $id ) );
	$back = magna_wh_post( 'back' );
	magna_wh_back( 'settings' === $back ? 'settings' : '', 'settings' === $back ? array( 'tab' => 'pages' ) : array(), 'page' );
}
