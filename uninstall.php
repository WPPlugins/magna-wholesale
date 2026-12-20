<?php
/**
 * Uninstall. Scheduled events are always cleared. Data is removed only when the store chose
 * "Delete all wholesale data when the plugin is deleted". Orders are never touched.
 *
 * @package magna-wholesale
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'magna_wh_send_held' );

$magna_wh_settings = get_option( 'magna_wh_settings', array() );
if ( ! is_array( $magna_wh_settings ) || empty( $magna_wh_settings['delete_on_uninstall'] ) ) {
	return;
}

// Another Magna Wholesale edition (a sibling plugin folder) may be using the same data: leave it alone.
foreach ( (array) get_option( 'active_plugins', array() ) as $magna_wh_active ) {
	if ( 0 === strpos( (string) $magna_wh_active, 'magna-wholesale-' ) && 0 !== strpos( (string) $magna_wh_active, plugin_basename( __DIR__ ) . '/' ) ) {
		return;
	}
}

global $wpdb;

// Applications.
$magna_wh_apps = get_posts(
	array(
		'post_type'      => 'magna_wh_app',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $magna_wh_apps as $magna_wh_id ) {
	wp_delete_post( $magna_wh_id, true );
}

// Dealer flags on users and dealer prices on products.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time cleanup on uninstall.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_magna_wh_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s )", '_magna_wh_tp', '_magna_wh_cost' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_magna_wh_' ) . '%', $wpdb->esc_like( '_transient_timeout_magna_wh_' ) . '%' ) );
// phpcs:enable

foreach ( array( 'magna_wh_settings', 'magna_wh_tiers', 'magna_wh_rules', 'magna_wh_price_version', 'magna_wh_mail_queue', 'magna_wh_db_version', 'magna_wh_flush_rewrite' ) as $magna_wh_opt ) {
	delete_option( $magna_wh_opt );
}
