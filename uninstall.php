<?php
/**
 * Removes all plugin data, but only when the admin opted in (Settings > Advanced).
 *
 * @package JDDonations
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- uninstall drops the plugin's own jddn_* tables when the admin opted in.

$jddn_settings = (array) get_option( 'jddn_settings', array() );
if ( empty( $jddn_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

foreach ( array( 'donations', 'donors', 'donationmeta', 'email_log', 'logs' ) as $jddn_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}jddn_{$jddn_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$jddn_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'jddn_campaign' ) );
foreach ( $jddn_ids as $jddn_id ) {
	wp_delete_post( (int) $jddn_id, true );
}
if ( ! empty( $jddn_settings['confirmation_page'] ) ) {
	wp_delete_post( (int) $jddn_settings['confirmation_page'], true );
}

foreach ( array( 'jddn_settings', 'jddn_db_version', 'jddn_version', 'jddn_form_secret' ) as $jddn_option ) {
	delete_option( $jddn_option );
}

foreach ( wp_roles()->role_objects as $jddn_role ) {
	foreach ( array_keys( $jddn_role->capabilities ) as $jddn_cap ) {
		if ( 'manage_jddn_donations' === $jddn_cap || false !== strpos( $jddn_cap, 'jddn_campaign' ) ) {
			$jddn_role->remove_cap( $jddn_cap );
		}
	}
}

wp_clear_scheduled_hook( 'jddn_daily' );
