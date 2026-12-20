<?php
/**
 * Shared admin UI pieces.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page header with navigation.
 *
 * @param string $active   Active page key.
 * @param string $title    Title.
 * @param string $subtitle Subtitle.
 */
function magna_wh_admin_open( $active, $title, $subtitle = '' ) {
	$counts = magna_wh_application_counts();
	$nav    = array(
		''         => __( 'Overview', 'magna-wholesale' ),
		'apps'     => __( 'Applications', 'magna-wholesale' ),
		'dealers'  => __( 'Dealers', 'magna-wholesale' ),
		'pricing'  => __( 'Pricing', 'magna-wholesale' ),
		'settings' => __( 'Settings', 'magna-wholesale' ),
	);
	echo '<div class="wrap mwh-admin"><div class="mwh-top"><div class="mwh-brand"><span class="mwh-logo" aria-hidden="true"></span><span>' . esc_html__( 'Magna Wholesale', 'magna-wholesale' ) . '</span>';
	echo '</div><nav class="mwh-nav" aria-label="' . esc_attr__( 'Wholesale sections', 'magna-wholesale' ) . '">';
	foreach ( $nav as $key => $label ) {
		$cur = $key === $active ? ' is-active" aria-current="page' : '';
		echo '<a class="mwh-nav__item' . $cur . '" href="' . esc_url( magna_wh_admin_url( $key ) ) . '">' . esc_html( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
		if ( 'apps' === $key && $counts['pending'] ) {
			echo ' <span class="mwh-count">' . esc_html( number_format_i18n( $counts['pending'] ) ) . '</span>';
		}
		echo '</a>';
	}
	echo '</nav></div>';
	echo '<div class="mwh-head"><h1>' . esc_html( $title ) . '</h1>';
	if ( $subtitle ) {
		echo '<p>' . esc_html( $subtitle ) . '</p>';
	}
	echo '</div><hr class="wp-header-end">';
	magna_wh_admin_notice();
}

/**
 * Close the page.
 */
function magna_wh_admin_close() {
	echo '</div>';
}

/**
 * Notice from the mwh_msg query arg.
 */
function magna_wh_admin_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$msg = isset( $_GET['mwh_msg'] ) ? sanitize_key( wp_unslash( $_GET['mwh_msg'] ) ) : '';
	if ( ! $msg ) {
		return;
	}
	$map = array(
		'approved'   => array( 'ok', __( 'Approved. The dealer has been emailed.', 'magna-wholesale' ) ),
		'approved_q' => array( 'ok', __( 'Approved. It is quiet hours, so the email goes out at 9 AM.', 'magna-wholesale' ) ),
		'info'       => array( 'ok', __( 'Request for more info sent.', 'magna-wholesale' ) ),
		'declined'   => array( 'ok', __( 'Application declined.', 'magna-wholesale' ) ),
		'saved'      => array( 'ok', __( 'Saved.', 'magna-wholesale' ) ),
		'removed'    => array( 'ok', __( 'Dealer access removed. The customer account stays.', 'magna-wholesale' ) ),
		'added'      => array( 'ok', __( 'Dealer added.', 'magna-wholesale' ) ),
		'nouser'     => array( 'err', __( 'No customer account with that email.', 'magna-wholesale' ) ),
		'page'       => array( 'ok', __( 'Page created and linked.', 'magna-wholesale' ) ),
		'error'      => array( 'err', __( 'Something went wrong. Please try again.', 'magna-wholesale' ) ),
		'error_msg'  => array( 'err', __( 'Something went wrong. Please try again.', 'magna-wholesale' ) ),
		'price_bad'  => array( 'err', __( 'Some prices were not saved. Check the highlighted rows.', 'magna-wholesale' ) ),
	);
	if ( ! isset( $map[ $msg ] ) ) {
		return;
	}
	$text = $map[ $msg ][1];
	if ( 'error_msg' === $msg ) {
		$err = get_transient( 'magna_wh_err_' . get_current_user_id() );
		if ( $err ) {
			$text = (string) $err;
		}
	}
	echo '<div class="mwh-toast mwh-toast--' . esc_attr( $map[ $msg ][0] ) . '" role="status">' . esc_html( $text ) . '</div>';
}

/**
 * Open a form that posts to admin-post.php.
 *
 * @param string $action Action suffix (magna_wh_{action}).
 * @param array  $attrs  Extra attributes: class, enctype.
 */
function magna_wh_form_open( $action, $attrs = array() ) {
	$cls = isset( $attrs['class'] ) ? $attrs['class'] : '';
	$enc = ! empty( $attrs['upload'] ) ? ' enctype="multipart/form-data"' : '';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $cls ) . '"' . $enc . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute.
	echo '<input type="hidden" name="action" value="' . esc_attr( 'magna_wh_' . $action ) . '">';
	wp_nonce_field( 'magna_wh_' . $action );
}

/**
 * A select element.
 *
 * @param string $name     Name.
 * @param array  $options  value => label.
 * @param string $selected Selected value.
 * @param string $id       Id.
 * @param bool   $disabled Disabled.
 */
function magna_wh_select( $name, $options, $selected, $id = '', $disabled = false ) {
	echo '<select name="' . esc_attr( $name ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . disabled( $disabled, true, false ) . '>';
	foreach ( $options as $v => $l ) {
		echo '<option value="' . esc_attr( $v ) . '"' . selected( (string) $selected, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	echo '</select>';
}

/**
 * Inherit / on / off control.
 *
 * @param string $name      Name.
 * @param string $value     Current value.
 * @param bool   $inherited What the tier default is.
 * @param string $id        Id.
 * @param bool   $disabled  Disabled.
 */
function magna_wh_tristate( $name, $value, $inherited, $id = '', $disabled = false ) {
	$value = in_array( $value, array( 'on', 'off' ), true ) ? $value : 'inherit';
	magna_wh_select(
		$name,
		array(
			/* translators: %s: on or off. */
			'inherit' => sprintf( __( 'Tier default (%s)', 'magna-wholesale' ), $inherited ? __( 'on', 'magna-wholesale' ) : __( 'off', 'magna-wholesale' ) ),
			'on'      => __( 'On for this dealer', 'magna-wholesale' ),
			'off'     => __( 'Off for this dealer', 'magna-wholesale' ),
		),
		$value,
		$id,
		$disabled
	);
}


/**
 * Tier options for selects.
 *
 * @return array
 */
function magna_wh_tier_options() {
	$out = array();
	foreach ( magna_wh_tiers() as $slug => $t ) {
		$out[ $slug ] = $t['name'];
	}
	return $out;
}

/**
 * Describe a pricing method + value in words.
 *
 * @param string $method Method.
 * @param float  $value  Value.
 * @return string
 */
function magna_wh_method_words( $method, $value ) {
	switch ( $method ) {
		case 'percent_off':
			/* translators: %s: percent. */
			return sprintf( __( '%s%% off retail', 'magna-wholesale' ), wc_format_localized_decimal( $value ) );
		case 'fixed':
			/* translators: %s: price. */
			return sprintf( __( 'Fixed %s', 'magna-wholesale' ), html_entity_decode( wp_strip_all_tags( wc_price( $value ) ), ENT_QUOTES, 'UTF-8' ) );
	}
	return __( 'Retail price', 'magna-wholesale' );
}

/**
 * Time ago.
 *
 * @param int $ts Timestamp.
 * @return string
 */
function magna_wh_ago( $ts ) {
	/* translators: %s: human time diff. */
	return $ts ? sprintf( __( '%s ago', 'magna-wholesale' ), human_time_diff( (int) $ts ) ) : '';
}
