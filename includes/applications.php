<?php
/**
 * Dealer application form ([magna_wholesale_application]) and application records.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'magna_wh_register_cpt' );
add_action( 'template_redirect', 'magna_wh_handle_application', 5 );
add_shortcode( 'magna_wholesale_application', 'magna_wh_application_shortcode' );

/**
 * Applications are private records (no public URLs, no default admin UI).
 */
function magna_wh_register_cpt() {
	register_post_type(
		'magna_wh_app',
		array(
			'labels'              => array(
				'name'          => __( 'Dealer applications', 'magna-wholesale' ),
				'singular_name' => __( 'Dealer application', 'magna-wholesale' ),
			),
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
	add_rewrite_endpoint( 'magna-dealer-account', EP_ROOT | EP_PAGES );
	if ( get_option( 'magna_wh_flush_rewrite' ) ) {
		delete_option( 'magna_wh_flush_rewrite' );
		flush_rewrite_rules( false );
	}
}

/**
 * Form field definitions with saved overrides.
 *
 * @return array key => array( label, type, on, req, options ).
 */
function magna_wh_form_fields() {
	$types     = array_values( array_filter( array_map( 'trim', explode( "\n", (string) magna_wh_opt( 'business_types', '' ) ) ) ) );
	$interests = array_values( array_filter( array_map( 'trim', explode( "\n", (string) magna_wh_opt( 'interests', '' ) ) ) ) );
	$fields    = array(
		'business_name' => array( __( 'Business name', 'magna-wholesale' ), 'text', 1, 1, array(), 'business' ),
		'business_type' => array( __( 'Business type', 'magna-wholesale' ), 'select', 1, 1, $types, 'business' ),
		'website'       => array( __( 'Website', 'magna-wholesale' ), 'url', 1, 0, array(), 'business' ),
		'tax_id'        => array( __( 'Resale or tax ID', 'magna-wholesale' ), 'text', 1, 0, array(), 'business' ),
		'contact_name'  => array( __( 'Your name', 'magna-wholesale' ), 'text', 1, 1, array(), 'contact' ),
		'email'         => array( __( 'Email', 'magna-wholesale' ), 'email', 1, 1, array(), 'contact' ),
		'phone'         => array( __( 'Phone', 'magna-wholesale' ), 'tel', 1, 1, array(), 'contact' ),
		'address'       => array( __( 'Business address', 'magna-wholesale' ), 'text', 0, 0, array(), 'contact' ),
		'city_state'    => array( __( 'City and state', 'magna-wholesale' ), 'text', 1, 1, array(), 'contact' ),
		'interests'     => array( (string) magna_wh_opt( 'interests_label' ), 'checkboxes', $interests ? 1 : 0, 0, $interests, 'buy' ),
		'notes'         => array( __( 'Tell us what you buy (part numbers, monthly volume)', 'magna-wholesale' ), 'textarea', 1, 0, array(), 'buy' ),
	);
	$saved     = (array) magna_wh_opt( 'form_fields', array() );
	$out       = array();
	foreach ( $fields as $key => $f ) {
		$o           = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
		$always      = in_array( $key, array( 'business_name', 'contact_name', 'email' ), true );
		$out[ $key ] = array(
			'label'   => ! empty( $o['label'] ) ? sanitize_text_field( $o['label'] ) : $f[0],
			'type'    => $f[1],
			'on'      => $always ? 1 : ( isset( $o['on'] ) ? (int) $o['on'] : $f[2] ),
			'req'     => $always ? 1 : ( isset( $o['req'] ) ? (int) $o['req'] : $f[3] ),
			'options' => $f[4],
			'group'   => $f[5],
		);
		if ( in_array( $f[1], array( 'select', 'checkboxes' ), true ) && ! $f[4] ) {
			$out[ $key ]['on'] = 0;
		}
	}
	/**
	 * Filters the application form fields (add-ons can add fields).
	 *
	 * @param array $out Fields.
	 */
	return apply_filters( 'magna_wh_form_fields', $out );
}

/**
 * Read an application.
 *
 * @param int $id Post id.
 * @return array|null
 */
function magna_wh_get_application( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || 'magna_wh_app' !== $post->post_type ) {
		return null;
	}
	$fields = get_post_meta( $post->ID, '_magna_wh_fields', true );
	$fields = is_array( $fields ) ? $fields : array();
	$fields = wp_parse_args(
		$fields,
		array(
			'business_name' => '',
			'contact_name'  => '',
			'email'         => '',
			'phone'         => '',
		)
	);
	$log    = get_post_meta( $post->ID, '_magna_wh_log', true );
	return array(
		'id'      => $post->ID,
		'date'    => get_post_time( 'U', true, $post ),
		'status'  => (string) get_post_meta( $post->ID, '_magna_wh_app_status', true ),
		'fields'  => $fields,
		'user'    => (int) get_post_meta( $post->ID, '_magna_wh_user', true ),
		'log'     => is_array( $log ) ? $log : array(),
		'decided' => (int) get_post_meta( $post->ID, '_magna_wh_decided', true ),
	);
}

/**
 * Add an entry to the application history.
 *
 * @param int    $id   Application id.
 * @param string $text Text.
 */
function magna_wh_log( $id, $text ) {
	$log   = get_post_meta( $id, '_magna_wh_log', true );
	$log   = is_array( $log ) ? $log : array();
	$log[] = array(
		't'    => time(),
		'by'   => get_current_user_id(),
		'text' => sanitize_text_field( $text ),
	);
	update_post_meta( $id, '_magna_wh_log', $log );
}

/**
 * Applications by status.
 *
 * @param string $status pending|info|approved|declined|'' for all.
 * @param int    $limit  Limit.
 * @return array
 */
function magna_wh_applications( $status = '', $limit = 200 ) {
	$args = array(
		'post_type'      => 'magna_wh_app',
		'post_status'    => 'private',
		'posts_per_page' => $limit,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'fields'         => 'ids',
		'no_found_rows'  => true,
	);
	if ( $status ) {
		$args['meta_key']   = '_magna_wh_app_status'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$args['meta_value'] = $status; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}
	$q = new WP_Query( $args );
	return array_filter( array_map( 'magna_wh_get_application', $q->posts ) );
}

/**
 * Other applications with the same email.
 *
 * @param string $email   Email.
 * @param int    $exclude Application id to leave out.
 * @return array
 */
function magna_wh_applications_for_email( $email, $exclude = 0 ) {
	if ( ! $email ) {
		return array();
	}
	$q   = new WP_Query(
		array(
			'post_type'      => 'magna_wh_app',
			'post_status'    => 'private',
			'posts_per_page' => 11,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_magna_wh_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	$ids = array_slice( array_values( array_diff( array_map( 'intval', $q->posts ), array( (int) $exclude ) ) ), 0, 10 );
	return array_filter( array_map( 'magna_wh_get_application', $ids ) );
}

/**
 * Count applications for each status.
 *
 * @return array
 */
function magna_wh_application_counts() {
	static $cache = null;
	if ( null !== $cache && ! did_action( 'magna_wh_application_saved' ) ) {
		return $cache;
	}
	$out = array(
		'pending'  => 0,
		'info'     => 0,
		'approved' => 0,
		'declined' => 0,
	);
	foreach ( array_keys( $out ) as $st ) {
		$q          = new WP_Query(
			array(
				'post_type'      => 'magna_wh_app',
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_magna_wh_app_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $st, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$out[ $st ] = (int) $q->found_posts;
	}
	$cache = $out;
	return $out;
}

/**
 * Longest value accepted for a field.
 *
 * @param string $key  Field key.
 * @param string $type Field type.
 * @return int
 */
function magna_wh_field_maxlen( $key, $type ) {
	$map = array(
		'business_name' => 120,
		'contact_name'  => 80,
		'email'         => 100,
		'phone'         => 30,
		'website'       => 200,
		'tax_id'        => 60,
		'address'       => 160,
		'city_state'    => 100,
		'notes'         => 2000,
	);
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}
	return 'textarea' === $type ? 2000 : 200;
}

/**
 * Open (pending or more-info) application for a logged-in customer, by account or email.
 *
 * @param int $uid User id.
 * @return array|null
 */
function magna_wh_open_application_for_user( $uid ) {
	$uid = (int) $uid;
	$u   = $uid ? get_user_by( 'id', $uid ) : false;
	if ( ! $u ) {
		return null;
	}
	$q = new WP_Query(
		array(
			'post_type'      => 'magna_wh_app',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_magna_wh_app_status',
					'value'   => array( 'pending', 'info' ),
					'compare' => 'IN',
				),
				array(
					'relation' => 'OR',
					array(
						'key'   => '_magna_wh_applicant',
						'value' => $uid,
					),
					array(
						'key'   => '_magna_wh_email',
						'value' => strtolower( $u->user_email ),
					),
				),
			),
		)
	);
	return $q->posts ? magna_wh_get_application( $q->posts[0] ) : null;
}

/**
 * "Your application is in review" card.
 *
 * @param array $app Application.
 * @return string
 */
function magna_wh_pending_card( $app ) {
	$info = 'info' === $app['status'];
	$out  = '<div class="mwh-card mwh-done mwh-done--wait"><div class="mwh-done__icon mwh-done__icon--wait" aria-hidden="true"></div>';
	$out .= '<h3>' . esc_html( $info ? __( 'We need a little more information', 'magna-wholesale' ) : __( 'Your application is in review', 'magna-wholesale' ) ) . '</h3>';
	/* translators: %s: date. */
	$sent = sprintf( __( 'Sent %s.', 'magna-wholesale' ), wp_date( get_option( 'date_format' ), (int) $app['date'] ) );
	$out .= '<p>' . esc_html( $info ? __( 'We emailed you about your dealer application. Just reply to that email and we will finish the review.', 'magna-wholesale' ) : __( 'Thanks for applying. A real person reviews every application, usually within one business day. We will email you as soon as it is approved.', 'magna-wholesale' ) ) . '</p>';
	$out .= '<p class="mwh-fine">' . esc_html( $sent . ' ' . $app['fields']['business_name'] ) . '</p></div>';
	return $out;
}

/**
 * Rate limit buckets for the application form: a wide one per connection (offices and proxies
 * share one address) and a tight one per browser on that connection.
 *
 * @return array key => limit per hour.
 */
function magna_wh_apply_buckets() {
	$ip  = magna_wh_ip_hash();
	$fwd = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
	$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	/**
	 * Filters the hourly application limits.
	 *
	 * @param array $limits connection, browser.
	 */
	$lim     = apply_filters(
		'magna_wh_apply_limits',
		array(
			'connection' => 20,
			'browser'    => 5,
		)
	);
	$conn    = 'magna_wh_rl_' . $ip;
	$browser = 'magna_wh_rlb_' . substr( md5( $ip . '|' . trim( strtok( $fwd, ',' ) ) . '|' . $ua ), 0, 20 );
	return array(
		$conn    => (int) $lim['connection'],
		$browser => (int) $lim['browser'],
	);
}

/**
 * Form state shared between the handler and the shortcode in one request.
 *
 * @param array|null $set New state.
 * @return array
 */
function magna_wh_form_state( $set = null ) {
	static $state = array(
		'errors' => array(),
		'values' => array(),
	);
	if ( null !== $set ) {
		$state = $set;
	}
	return $state;
}

/**
 * Handle a submitted application (POST, then redirect on success).
 */
function magna_wh_handle_application() {
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['magna_wh_apply'] ) ) {
		return;
	}
	if ( ! isset( $_POST['_mwh_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_mwh_nonce'] ) ), 'magna_wh_apply' ) ) {
		magna_wh_form_state(
			array(
				'errors' => array( '_form' => __( 'This form expired. Please try again.', 'magna-wholesale' ) ),
				'values' => array(),
			)
		);
		return;
	}
	$uid = get_current_user_id();
	if ( $uid && ( 'approved' === get_user_meta( $uid, '_magna_wh_status', true ) || magna_wh_open_application_for_user( $uid ) ) ) {
		return; // The shortcode shows the dealer or "in review" card instead of a form.
	}
	$fields = magna_wh_form_fields();
	$values = array();
	$errors = array();
	foreach ( $fields as $key => $f ) {
		if ( ! $f['on'] || 'file' === $f['type'] ) {
			continue;
		}
		$name = 'mwh_' . $key;
		if ( 'checkboxes' === $f['type'] ) {
			$raw = isset( $_POST[ $name ] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST[ $name ] ) ) : array();
			$v   = array_values( array_intersect( $f['options'], $raw ) );
		} elseif ( 'textarea' === $f['type'] ) {
			$v = isset( $_POST[ $name ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) : '';
		} elseif ( 'email' === $f['type'] ) {
			$v = isset( $_POST[ $name ] ) ? sanitize_email( wp_unslash( $_POST[ $name ] ) ) : '';
		} elseif ( 'url' === $f['type'] ) {
			$v = isset( $_POST[ $name ] ) ? esc_url_raw( wp_unslash( $_POST[ $name ] ) ) : '';
		} else {
			$v = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
		}
		if ( 'select' === $f['type'] && '' !== $v && ! in_array( $v, $f['options'], true ) ) {
			$v = '';
		}
		$values[ $key ] = $v;
		$max            = magna_wh_field_maxlen( $key, $f['type'] );
		if ( is_string( $v ) && mb_strlen( $v ) > $max ) {
			/* translators: 1: field label, 2: number of characters. */
			$errors[ $key ] = sprintf( __( '%1$s can be up to %2$d characters.', 'magna-wholesale' ), $f['label'], $max );
			$values[ $key ] = mb_substr( $v, 0, $max );
			continue;
		}
		if ( $f['req'] && ( '' === $v || array() === $v ) ) {
			/* translators: %s: field label. */
			$errors[ $key ] = sprintf( __( '%s is required.', 'magna-wholesale' ), $f['label'] );
		}
	}
	if ( ! empty( $values['email'] ) && ! is_email( $values['email'] ) ) {
		$errors['email'] = __( 'Enter a valid email address.', 'magna-wholesale' );
	}
	if ( ! empty( $values['phone'] ) && strlen( preg_replace( '/\D/', '', $values['phone'] ) ) < 7 ) {
		$errors['phone'] = __( 'Enter a phone number we can reach you at.', 'magna-wholesale' );
	}
	// Honeypot and timing trap (bots fill hidden fields or post instantly).
	$hp   = isset( $_POST['mwh_company_url'] ) ? sanitize_text_field( wp_unslash( $_POST['mwh_company_url'] ) ) : '';
	$time = isset( $_POST['mwh_t'] ) ? absint( $_POST['mwh_t'] ) : 0;
	if ( '' !== $hp || ( $time && time() - $time < 3 ) ) {
		$errors['_form'] = __( 'Something went wrong. Please try again.', 'magna-wholesale' );
	}
	$buckets = magna_wh_apply_buckets();
	foreach ( $buckets as $rate_key => $limit ) {
		if ( (int) get_transient( $rate_key ) >= $limit ) {
			$errors['_form'] = __( 'Too many applications from this connection. Please try again in an hour.', 'magna-wholesale' );
		}
	}
	if ( ! $errors && ! empty( $values['email'] ) ) {
		$owner = get_user_by( 'email', $values['email'] );
		if ( $owner && 'approved' === get_user_meta( $owner->ID, '_magna_wh_status', true ) ) {
			$errors['_form'] = __( 'This email already has a dealer account. Log in to see your dealer prices.', 'magna-wholesale' );
			magna_wh_form_state(
				array(
					'errors' => $errors,
					'values' => $values,
					'login'  => true,
				)
			);
			return;
		}
	}
	/**
	 * Validate extra application data (add-ons can check their own fields).
	 *
	 * @param array $errors Errors.
	 * @param array $values Values.
	 */
	$errors = apply_filters( 'magna_wh_application_errors', $errors, $values );
	if ( $errors ) {
		magna_wh_form_state( compact( 'errors', 'values' ) );
		return;
	}
	// One submit at a time per email, so two fast submits cannot both pass the duplicate check.
	$lock = 'apply_' . strtolower( (string) $values['email'] );
	if ( ! magna_wh_lock( $lock, 20 ) ) {
		magna_wh_form_state(
			array(
				'errors' => array( '_form' => __( 'We already have an application for this email. We will be in touch soon.', 'magna-wholesale' ) ),
				'values' => $values,
			)
		);
		return;
	}
	if ( ! empty( $values['email'] ) ) {
		$dupe = new WP_Query(
			array(
				'post_type'      => 'magna_wh_app',
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => '_magna_wh_email',
						'value' => strtolower( $values['email'] ),
					),
					array(
						'key'     => '_magna_wh_app_status',
						'value'   => array( 'pending', 'info' ),
						'compare' => 'IN',
					),
				),
			)
		);
		if ( $dupe->posts ) {
			magna_wh_unlock( $lock );
			magna_wh_form_state(
				array(
					'errors' => array( '_form' => __( 'We already have an application for this email. We will be in touch soon.', 'magna-wholesale' ) ),
					'values' => $values,
				)
			);
			return;
		}
	}
	foreach ( $buckets as $rate_key => $limit ) {
		set_transient( $rate_key, (int) get_transient( $rate_key ) + 1, HOUR_IN_SECONDS );
	}

	$id = wp_insert_post(
		array(
			'post_type'   => 'magna_wh_app',
			'post_status' => 'private',
			'post_title'  => $values['business_name'],
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		magna_wh_unlock( $lock );
		magna_wh_form_state(
			array(
				'errors' => array( '_form' => __( 'We could not save your application. Please call or email us.', 'magna-wholesale' ) ),
				'values' => $values,
			)
		);
		return;
	}
	update_post_meta( $id, '_magna_wh_fields', $values );
	update_post_meta( $id, '_magna_wh_email', strtolower( $values['email'] ) );
	update_post_meta( $id, '_magna_wh_app_status', 'pending' );
	if ( is_user_logged_in() ) {
		update_post_meta( $id, '_magna_wh_applicant', get_current_user_id() );
	}
	magna_wh_log( $id, __( 'Application received', 'magna-wholesale' ) );
	do_action( 'magna_wh_application_saved', $id, $values );
	magna_wh_unlock( $lock );

	magna_wh_application_emails( $id );
	if ( magna_wh_opt( 'auto_approve', 0 ) ) {
		magna_wh_approve_application( $id, array( 'tier' => magna_wh_opt( 'default_tier', 'dealer' ) ) );
	}
	$tok = strtolower( wp_generate_password( 16, false ) );
	set_transient( 'magna_wh_thx_' . $tok, (int) $id, HOUR_IN_SECONDS );
	$url = add_query_arg(
		array(
			'mwh'   => 'thanks',
			'mwh_r' => $tok,
		),
		get_permalink()
	);
	wp_safe_redirect( $url );
	exit;
}

/**
 * Emails for a new application: confirmation to the applicant and a notice to the store.
 *
 * @param int $id Application id.
 */
function magna_wh_application_emails( $id ) {
	$app   = magna_wh_get_application( $id );
	$store = magna_wh_store_name();
	$body  = magna_wh_p( sprintf( /* translators: %s: name. */ __( 'Hi %s,', 'magna-wholesale' ), $app['fields']['contact_name'] ) );
	/* translators: %s: store name. */
	$body .= magna_wh_p( sprintf( __( 'Thanks for applying for a dealer account with %s. We review every application by hand and will email you as soon as it is approved.', 'magna-wholesale' ), $store ) );
	/* translators: %s: store name. */
	magna_wh_mail( $app['fields']['email'], sprintf( __( 'We got your dealer application, %s', 'magna-wholesale' ), $store ), __( 'Application received', 'magna-wholesale' ), $body, false );

	$admin = magna_wh_opt( 'notify_email', get_option( 'admin_email' ) );
	$rows  = '';
	foreach ( magna_wh_form_fields() as $key => $f ) {
		if ( isset( $app['fields'][ $key ] ) && '' !== $app['fields'][ $key ] && array() !== $app['fields'][ $key ] ) {
			$v     = is_array( $app['fields'][ $key ] ) ? implode( ', ', $app['fields'][ $key ] ) : $app['fields'][ $key ];
			$rows .= '<tr><th style="text-align:left;padding:4px 12px 4px 0">' . esc_html( $f['label'] ) . '</th><td style="padding:4px 0">' . esc_html( $v ) . '</td></tr>';
		}
	}
	$link  = admin_url( 'admin.php?page=magna-wholesale-apps&app=' . (int) $id );
	$abody = '<table>' . $rows . '</table>' . magna_wh_email_button( $link, __( 'Review application', 'magna-wholesale' ) );
	/* translators: %s: business name. */
	magna_wh_mail( $admin, sprintf( __( 'New dealer application: %s', 'magna-wholesale' ), $app['fields']['business_name'] ), __( 'New dealer application', 'magna-wholesale' ), $abody, false );
}

/**
 * Shortcode output.
 *
 * @return string
 */
function magna_wh_application_shortcode() {
	wp_enqueue_style( 'magna-wholesale' );
	wp_enqueue_script( 'magna-wholesale-form', MAGNA_WH_URL . 'assets/js/form.js', array(), MAGNA_WH_VERSION, true );
	$title = (string) magna_wh_opt( 'form_title' );
	$intro = (string) magna_wh_opt( 'form_intro' );
	$perks = array_filter( array_map( 'trim', explode( "\n", (string) magna_wh_opt( 'form_perks', '' ) ) ) );

	ob_start();
	echo '<div class="mwh mwh-apply">';
	echo '<div class="mwh-apply__aside"><span class="mwh-eyebrow">' . esc_html__( 'Dealer program', 'magna-wholesale' ) . '</span>';
	echo '<h2 class="mwh-apply__title">' . esc_html( $title ) . '</h2><p class="mwh-apply__intro">' . esc_html( $intro ) . '</p>';
	if ( $perks ) {
		echo '<ul class="mwh-perks">';
		foreach ( $perks as $perk ) {
			echo '<li><span class="mwh-check" aria-hidden="true"></span>' . esc_html( $perk ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div><div class="mwh-apply__main">';

	$uid = get_current_user_id();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$thanks = isset( $_GET['mwh'], $_GET['mwh_r'] ) && 'thanks' === sanitize_key( wp_unslash( $_GET['mwh'] ) ) && get_transient( 'magna_wh_thx_' . sanitize_key( wp_unslash( $_GET['mwh_r'] ) ) );
	if ( $uid && magna_wh_user_tier( $uid ) ) {
		echo '<div class="mwh-card mwh-done"><div class="mwh-done__icon" aria-hidden="true"></div><h3>' . esc_html__( 'You are an approved dealer', 'magna-wholesale' ) . '</h3><p>' . esc_html__( 'Your dealer prices are showing across the store.', 'magna-wholesale' ) . '</p>';
		$q = magna_wh_quick_order_url();
		echo '<p class="mwh-actions"><a class="mwh-btn" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Shop with dealer prices', 'magna-wholesale' ) . '</a>';
		if ( $q ) {
			echo ' <a class="mwh-btn mwh-btn--ghost" href="' . esc_url( $q ) . '">' . esc_html__( 'Quick order', 'magna-wholesale' ) . '</a>';
		}
		echo '</p></div></div></div>';
		return (string) ob_get_clean();
	}
	$open = $uid && ! $thanks ? magna_wh_open_application_for_user( $uid ) : null;
	if ( $open ) {
		echo magna_wh_pending_card( $open ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
		return (string) ob_get_clean();
	}
	if ( $thanks ) {
		echo '<div class="mwh-card mwh-done" data-mwh-thanks><div class="mwh-done__icon" aria-hidden="true"></div><h3>' . esc_html__( 'Application received', 'magna-wholesale' ) . '</h3><p>' . esc_html__( 'Thanks! We review every dealer application by hand, usually within one business day. You will get an email as soon as you are approved.', 'magna-wholesale' ) . '</p></div></div></div>';
		return (string) ob_get_clean();
	}

	$state  = magna_wh_form_state();
	$errors = $state['errors'];
	$values = $state['values'];
	if ( ! $values && $uid ) {
		$u      = wp_get_current_user();
		$values = array(
			'contact_name'  => trim( $u->first_name . ' ' . $u->last_name ),
			'email'         => $u->user_email,
			'business_name' => get_user_meta( $uid, 'billing_company', true ),
			'phone'         => get_user_meta( $uid, 'billing_phone', true ),
		);
	}
	$fields = magna_wh_form_fields();
	$groups = array(
		'business' => __( 'Your business', 'magna-wholesale' ),
		'contact'  => __( 'Contact', 'magna-wholesale' ),
		'buy'      => __( 'What you buy', 'magna-wholesale' ),
		'tax'      => __( 'Tax exemption', 'magna-wholesale' ),
	);
	echo '<form class="mwh-card mwh-form" method="post" enctype="multipart/form-data" novalidate data-mwh-form>';
	if ( ! empty( $errors['_form'] ) ) {
		echo '<div class="mwh-alert" role="alert">' . esc_html( $errors['_form'] );
		if ( ! empty( $state['login'] ) ) {
			echo ' <a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'Log in', 'magna-wholesale' ) . '</a>';
		}
		echo '</div>';
	} elseif ( $errors ) {
		echo '<div class="mwh-alert" role="alert">' . esc_html__( 'Please fix the highlighted fields.', 'magna-wholesale' ) . '</div>';
	}
	wp_nonce_field( 'magna_wh_apply', '_mwh_nonce' );
	echo '<input type="hidden" name="magna_wh_apply" value="1"><input type="hidden" name="mwh_t" value="' . esc_attr( (string) time() ) . '">';
	echo '<div class="mwh-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'magna-wholesale' ) . ' <input type="text" name="mwh_company_url" tabindex="-1" autocomplete="off"></label></div>';
	foreach ( $groups as $g => $glabel ) {
		$in = array_filter(
			$fields,
			function ( $f ) use ( $g ) {
				return $f['on'] && $f['group'] === $g;
			}
		);
		if ( ! $in ) {
			continue;
		}
		echo '<fieldset class="mwh-fs"><legend>' . esc_html( $glabel ) . '</legend><div class="mwh-grid">';
		foreach ( $in as $key => $f ) {
			magna_wh_render_field( $key, $f, isset( $values[ $key ] ) ? $values[ $key ] : '', isset( $errors[ $key ] ) ? $errors[ $key ] : '' );
		}
		echo '</div></fieldset>';
	}
	echo '<div class="mwh-submit"><button type="submit" class="mwh-btn mwh-btn--lg">' . esc_html__( 'Send application', 'magna-wholesale' ) . '</button><p class="mwh-fine">' . esc_html__( 'We only use these details to review your dealer account.', 'magna-wholesale' ) . '</p></div>';
	echo '</form></div></div>';
	return (string) ob_get_clean();
}

/**
 * Render one field.
 *
 * @param string       $key   Field key.
 * @param array        $f     Field.
 * @param string|array $value Value.
 * @param string       $error Error.
 */
function magna_wh_render_field( $key, $f, $value, $error ) {
	$id    = 'mwh-f-' . $key;
	$name  = 'mwh_' . $key;
	$wide  = in_array( $f['type'], array( 'textarea', 'checkboxes', 'file' ), true ) || in_array( $key, array( 'business_name', 'address' ), true );
	$cls   = 'mwh-field' . ( $wide ? ' mwh-field--wide' : '' ) . ( $error ? ' has-error' : '' );
	$req   = $f['req'] ? ' required aria-required="true"' : '';
	$req  .= in_array( $f['type'], array( 'text', 'email', 'tel', 'url', 'textarea' ), true ) ? ' maxlength="' . (int) magna_wh_field_maxlen( $key, $f['type'] ) . '"' : '';
	$desc  = $error ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id ) . '-err"' : '';
	$label = esc_html( $f['label'] ) . ( $f['req'] ? ' <span class="mwh-req" aria-hidden="true">*</span>' : ' <span class="mwh-opt">' . esc_html__( 'optional', 'magna-wholesale' ) . '</span>' );
	echo '<div class="' . esc_attr( $cls ) . '">';
	$auto = array(
		'business_name' => 'organization',
		'contact_name'  => 'name',
		'email'         => 'email',
		'phone'         => 'tel',
		'website'       => 'url',
		'address'       => 'street-address',
	);
	$ac   = isset( $auto[ $key ] ) ? ' autocomplete="' . esc_attr( $auto[ $key ] ) . '"' : '';
	switch ( $f['type'] ) {
		case 'select':
			echo '<label for="' . esc_attr( $id ) . '">' . $label . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $req . $desc . '><option value="">' . esc_html__( 'Choose one', 'magna-wholesale' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attributes.
			foreach ( $f['options'] as $o ) {
				echo '<option value="' . esc_attr( $o ) . '"' . selected( $value, $o, false ) . '>' . esc_html( $o ) . '</option>';
			}
			echo '</select>';
			break;
		case 'checkboxes':
			echo '<span class="mwh-label">' . $label . '</span><div class="mwh-chips">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			foreach ( $f['options'] as $i => $o ) {
				$checked = is_array( $value ) && in_array( $o, $value, true );
				echo '<label class="mwh-chip"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $o ) . '"' . checked( $checked, true, false ) . '><span>' . esc_html( $o ) . '</span></label>';
			}
			echo '</div>';
			break;
		case 'textarea':
			echo '<label for="' . esc_attr( $id ) . '">' . $label . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4"' . $req . $desc . '>' . esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attributes.
			break;
		case 'file':
			echo '<label for="' . esc_attr( $id ) . '">' . $label . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<div class="mwh-file"><input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" accept=".pdf,.jpg,.jpeg,.png"' . $req . $desc . '><span class="mwh-file__hint">' . esc_html__( 'PDF, JPG or PNG, up to 5 MB. Stored privately.', 'magna-wholesale' ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attributes.
			break;
		default:
			echo '<label for="' . esc_attr( $id ) . '">' . $label . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<input type="' . esc_attr( $f['type'] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_string( $value ) ? $value : '' ) . '"' . $req . $desc . $ac . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attributes.
	}
	if ( $error ) {
		echo '<span class="mwh-err" id="' . esc_attr( $id ) . '-err">' . esc_html( $error ) . '</span>';
	}
	echo '</div>';
}
