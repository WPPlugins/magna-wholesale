<?php
/**
 * Settings, in tabs.
 *
 * @package magna-wholesale
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render.
 */
function magna_wh_page_settings() {
	$tabs = array(
		'prices' => __( 'Shopper prices', 'magna-wholesale' ),
		'form'   => __( 'Application form', 'magna-wholesale' ),
		'pages'  => __( 'Pages', 'magna-wholesale' ),
		'look'   => __( 'Look, emails and data', 'magna-wholesale' ),
	);
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'prices';
	$tab = isset( $tabs[ $tab ] ) ? $tab : 'prices';
	magna_wh_admin_open( 'settings', __( 'Settings', 'magna-wholesale' ) );
	echo '<div class="mwh-settings"><nav class="mwh-side" aria-label="' . esc_attr__( 'Settings sections', 'magna-wholesale' ) . '">';
	foreach ( $tabs as $k => $label ) {
		echo '<a class="' . ( $k === $tab ? 'is-active' : '' ) . '" href="' . esc_url( magna_wh_admin_url( 'settings', array( 'tab' => $k ) ) ) . '"' . ( $k === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	echo '</nav><div class="mwh-settings__body">';
	call_user_func( 'magna_wh_settings_' . $tab );
	echo '</div></div>';
	magna_wh_admin_close();
}

/**
 * Switch row.
 *
 * @param string $name  Name.
 * @param bool   $on    Checked.
 * @param string $label Label.
 * @param string $help  Help.
 * @param bool   $dis   Disabled.
 */
function magna_wh_switch_row( $name, $on, $label, $help = '', $dis = false ) {
	echo '<div class="mwh-row-set"><label class="mwh-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $on, true, false ) . disabled( $dis, true, false ) . '><span></span><strong>' . esc_html( $label ) . '</strong></label>' . ( $help ? '<p>' . esc_html( $help ) . '</p>' : '' ) . '</div>';
}

/**
 * Open a settings card.
 *
 * @param string $section Section key.
 * @param string $title   Title.
 * @param string $desc    Description.
 */
function magna_wh_settings_open( $section, $title, $desc = '' ) {
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html( $title ) . '</h2></div>' . ( $desc ? '<p class="description">' . esc_html( $desc ) . '</p>' : '' );
	magna_wh_form_open( 'save_settings' );
	echo '<input type="hidden" name="section" value="' . esc_attr( $section ) . '"><div class="mwh-form-grid">';
}

/**
 * Close a settings card.
 */
function magna_wh_settings_close() {
	echo '</div><div class="mwh-panel__foot"><button class="button button-primary">' . esc_html__( 'Save changes', 'magna-wholesale' ) . '</button></div></form></section>';
}

/**
 * Shopper prices.
 */
function magna_wh_settings_prices() {
	magna_wh_settings_open( 'prices', __( 'Who sees prices', 'magna-wholesale' ), __( 'Dealers always see their own prices. Store managers always see prices.', 'magna-wholesale' ) );
	$vis = (string) magna_wh_opt( 'price_visibility' );
	echo '<div class="mwh-ctl mwh-ctl--wide"><fieldset class="mwh-cards-radio"><legend class="screen-reader-text">' . esc_html__( 'Price visibility', 'magna-wholesale' ) . '</legend>';
	$opts = array(
		'everyone'  => array( __( 'Everyone sees retail', 'magna-wholesale' ), __( 'Guests and customers see normal prices. Dealers see theirs.', 'magna-wholesale' ) ),
		'logged_in' => array( __( 'Log in to see prices', 'magna-wholesale' ), __( 'Guests see a "log in" message instead of a price.', 'magna-wholesale' ) ),
		'dealers'   => array( __( 'Dealers only', 'magna-wholesale' ), __( 'Only approved dealers see prices and can buy.', 'magna-wholesale' ) ),
	);
	foreach ( $opts as $k => $o ) {
		echo '<label class="mwh-radio-card"><input type="radio" name="price_visibility" value="' . esc_attr( $k ) . '"' . checked( $vis, $k, false ) . '><span><strong>' . esc_html( $o[0] ) . '</strong><small>' . esc_html( $o[1] ) . '</small></span></label>';
	}
	echo '</fieldset></div>';
	echo '<div class="mwh-ctl"><label for="mwh-hscope">' . esc_html__( 'Hide prices on', 'magna-wholesale' ) . '</label>';
	magna_wh_select(
		'hidden_scope',
		array(
			'all'        => __( 'All products', 'magna-wholesale' ),
			'categories' => __( 'Only the categories below', 'magna-wholesale' ),
		),
		(string) magna_wh_opt( 'hidden_scope' ),
		'mwh-hscope'
	);
	echo '</div><div class="mwh-ctl"><label for="mwh-hcats">' . esc_html__( 'Categories', 'magna-wholesale' ) . '</label><select id="mwh-hcats" name="hidden_cats[]" multiple size="5">';
	$sel = array_map( 'intval', (array) magna_wh_opt( 'hidden_cats', array() ) );
	foreach ( magna_wh_category_options() as $id => $name ) {
		echo '<option value="' . esc_attr( (string) $id ) . '"' . selected( in_array( (int) $id, $sel, true ), true, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></div>';
	echo '<div class="mwh-ctl"><label for="mwh-htext">' . esc_html__( 'Message instead of the price', 'magna-wholesale' ) . '</label><input id="mwh-htext" type="text" name="hidden_text" value="' . esc_attr( (string) magna_wh_opt( 'hidden_text' ) ) . '"></div>';
	echo '<div class="mwh-ctl"><label for="mwh-dlabel">' . esc_html__( 'Dealer price label', 'magna-wholesale' ) . '</label><input id="mwh-dlabel" type="text" name="dealer_label" value="' . esc_attr( (string) magna_wh_opt( 'dealer_label' ) ) . '"></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide">';
	magna_wh_switch_row( 'show_retail_strike', magna_wh_opt( 'show_retail_strike' ), __( 'Show the retail price crossed out next to the dealer price', 'magna-wholesale' ) );
	echo '</div>';
	magna_wh_settings_close();
}

/**
 * Application form.
 */
function magna_wh_settings_form() {
	magna_wh_settings_open( 'form', __( 'Application form', 'magna-wholesale' ), __( 'Choose the questions and the words on the dealer application page.', 'magna-wholesale' ) );
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-ftitle">' . esc_html__( 'Heading', 'magna-wholesale' ) . '</label><input id="mwh-ftitle" type="text" name="form_title" value="' . esc_attr( (string) magna_wh_opt( 'form_title' ) ) . '"></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide"><label for="mwh-fintro">' . esc_html__( 'Intro', 'magna-wholesale' ) . '</label><textarea id="mwh-fintro" name="form_intro" rows="2">' . esc_textarea( (string) magna_wh_opt( 'form_intro' ) ) . '</textarea></div>';
	echo '<div class="mwh-ctl"><label for="mwh-fperks">' . esc_html__( 'Benefits (one per line)', 'magna-wholesale' ) . '</label><textarea id="mwh-fperks" name="form_perks" rows="4">' . esc_textarea( (string) magna_wh_opt( 'form_perks' ) ) . '</textarea></div>';
	echo '<div class="mwh-ctl"><label for="mwh-btypes">' . esc_html__( 'Business types (one per line)', 'magna-wholesale' ) . '</label><textarea id="mwh-btypes" name="business_types" rows="4">' . esc_textarea( (string) magna_wh_opt( 'business_types' ) ) . '</textarea></div>';
	echo '<div class="mwh-ctl"><label for="mwh-ilabel">' . esc_html__( 'Interest question', 'magna-wholesale' ) . '</label><input id="mwh-ilabel" type="text" name="interests_label" value="' . esc_attr( (string) magna_wh_opt( 'interests_label' ) ) . '"></div>';
	echo '<div class="mwh-ctl"><label for="mwh-ints">' . esc_html__( 'Interest choices (one per line, blank hides it)', 'magna-wholesale' ) . '</label><textarea id="mwh-ints" name="interests" rows="3">' . esc_textarea( (string) magna_wh_opt( 'interests' ) ) . '</textarea></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide"><table class="mwh-fields-table"><thead><tr><th>' . esc_html__( 'Question', 'magna-wholesale' ) . '</th><th>' . esc_html__( 'Show', 'magna-wholesale' ) . '</th><th>' . esc_html__( 'Required', 'magna-wholesale' ) . '</th></tr></thead><tbody>';
	foreach ( magna_wh_form_fields() as $key => $f ) {
		$fixed = in_array( $key, array( 'business_name', 'contact_name', 'email' ), true );
		$base  = 'fields[' . $key . ']';
		echo '<tr><td><input type="text" name="' . esc_attr( $base . '[label]' ) . '" value="' . esc_attr( $f['label'] ) . '" aria-label="' . esc_attr__( 'Question label', 'magna-wholesale' ) . '"></td>';
		echo '<td><input type="checkbox" name="' . esc_attr( $base . '[on]' ) . '" value="1"' . checked( $f['on'], 1, false ) . disabled( $fixed, true, false ) . ' aria-label="' . esc_attr__( 'Show', 'magna-wholesale' ) . '">' . ( $fixed ? '<input type="hidden" name="' . esc_attr( $base . '[on]' ) . '" value="1">' : '' ) . '</td>';
		echo '<td><input type="checkbox" name="' . esc_attr( $base . '[req]' ) . '" value="1"' . checked( $f['req'], 1, false ) . disabled( $fixed, true, false ) . ' aria-label="' . esc_attr__( 'Required', 'magna-wholesale' ) . '">' . ( $fixed ? '<input type="hidden" name="' . esc_attr( $base . '[req]' ) . '" value="1">' : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
	echo '<div class="mwh-ctl"><label for="mwh-dtier">' . esc_html__( 'Default tier for new dealers', 'magna-wholesale' ) . '</label>';
	magna_wh_select( 'default_tier', magna_wh_tier_options(), (string) magna_wh_opt( 'default_tier' ), 'mwh-dtier' );
	echo '</div><div class="mwh-ctl"><label for="mwh-notify">' . esc_html__( 'Send new applications to', 'magna-wholesale' ) . '</label><input id="mwh-notify" type="email" name="notify_email" value="' . esc_attr( (string) magna_wh_opt( 'notify_email' ) ) . '"></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide">';
	magna_wh_switch_row( 'auto_approve', magna_wh_opt( 'auto_approve' ), __( 'Approve applications automatically', 'magna-wholesale' ), __( 'Most stores leave this off and review each business.', 'magna-wholesale' ) );
	echo '</div>';
	magna_wh_settings_close();
}

/**
 * Pages.
 */
function magna_wh_settings_pages() {
	magna_wh_settings_open( 'pages', __( 'Pages', 'magna-wholesale' ) );
	$pages = array( 0 => __( 'None', 'magna-wholesale' ) );
	foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $p ) {
		$pages[ $p->ID ] = $p->post_title;
	}
	foreach ( array(
		'application_page' => array( __( 'Application page', 'magna-wholesale' ), __( 'Dealer application form', 'magna-wholesale' ), '[magna_wholesale_application]' ),
		'quick_order_page' => array( __( 'Quick order page', 'magna-wholesale' ), __( 'Dealer quick order', 'magna-wholesale' ), '[magna_wholesale_quick_order]' ),
	) as $key => $def ) {
		echo '<div class="mwh-ctl"><label for="mwh-' . esc_attr( $key ) . '">' . esc_html( $def[0] ) . '</label>';
		magna_wh_select( $key, $pages, (string) magna_wh_opt( $key ), 'mwh-' . $key );
		/* translators: 1: block name, 2: shortcode. */
		echo '<small>' . esc_html( sprintf( __( 'The page should hold the "%1$s" block (or the %2$s shortcode).', 'magna-wholesale' ), $def[1], $def[2] ) ) . '</small></div>';
	}
	echo '<div class="mwh-ctl"><label for="mwh-qaccess">' . esc_html__( 'Quick order is for', 'magna-wholesale' ) . '</label>';
	magna_wh_select(
		'quick_order_access',
		array(
			'dealers'  => __( 'Dealers only', 'magna-wholesale' ),
			'everyone' => __( 'Everyone (when prices are public)', 'magna-wholesale' ),
		),
		(string) magna_wh_opt( 'quick_order_access' ),
		'mwh-qaccess'
	);
	echo '</div>';
	magna_wh_settings_close();
	echo '<section class="mwh-panel"><div class="mwh-panel__head"><h2>' . esc_html__( 'Create a page for me', 'magna-wholesale' ) . '</h2></div><div class="mwh-inline-row">';
	foreach ( array(
		'application' => __( 'Create application page', 'magna-wholesale' ),
		'quick'       => __( 'Create quick order page', 'magna-wholesale' ),
	) as $which => $label ) {
		magna_wh_form_open( 'create_page', array( 'class' => 'mwh-inline' ) );
		echo '<input type="hidden" name="which" value="' . esc_attr( $which ) . '"><input type="hidden" name="back" value="settings"><button class="button">' . esc_html( $label ) . '</button></form>';
	}
	echo '</div></section>';
}


/**
 * Look, emails and data.
 */
function magna_wh_settings_look() {
	magna_wh_settings_open( 'look', __( 'Look, emails and data', 'magna-wholesale' ) );
	echo '<div class="mwh-ctl"><label for="mwh-accent">' . esc_html__( 'Accent color', 'magna-wholesale' ) . '</label><div class="mwh-color"><input id="mwh-accent" type="color" name="accent" value="' . esc_attr( (string) magna_wh_opt( 'accent' ) ) . '"><code data-mwh-color-out>' . esc_html( (string) magna_wh_opt( 'accent' ) ) . '</code></div></div>';
	echo '<div class="mwh-ctl"><label for="mwh-radius">' . esc_html__( 'Corner roundness', 'magna-wholesale' ) . '</label><input id="mwh-radius" type="range" min="0" max="24" name="radius" value="' . esc_attr( (string) magna_wh_opt( 'radius' ) ) . '"></div>';
	echo '<div class="mwh-ctl mwh-ctl--wide">';
	magna_wh_switch_row( 'inherit_fonts', magna_wh_opt( 'inherit_fonts' ), __( 'Use my theme fonts', 'magna-wholesale' ) );
	magna_wh_switch_row( 'quiet_hours', magna_wh_opt( 'quiet_hours' ), __( 'Quiet hours for dealer emails (10 PM to 9 AM)', 'magna-wholesale' ), __( 'Approval and follow-up emails written overnight wait until 9 AM store time. Confirmations to applicants send right away.', 'magna-wholesale' ) );
	magna_wh_switch_row( 'delete_on_uninstall', magna_wh_opt( 'delete_on_uninstall' ), __( 'Delete all wholesale data when the plugin is deleted', 'magna-wholesale' ), __( 'Removes settings, applications, dealer flags, product dealer prices and any files the plugin stored. Orders are never touched.', 'magna-wholesale' ) );
	echo '</div>';
	magna_wh_settings_close();
}
