<?php
/**
 * Donors, one row per email address.
 *
 * @package JDDonations
 */

namespace JDDonations\Models;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Donor {

	const WRITABLE = array( 'user_id', 'first_name', 'last_name', 'phone', 'address', 'city', 'state', 'postcode', 'country' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jddn_donors';
	}

	public static function find_by_email( string $email ): ?object {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s", $email ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Returns the donor id for $data['email'], creating or refreshing the row. 0 on invalid email. */
	public static function find_or_create( array $data ): int {
		global $wpdb;
		$email = sanitize_email( $data['email'] ?? '' );
		if ( ! is_email( $email ) ) {
			return 0;
		}
		$row = array_filter( array_intersect_key( $data, array_flip( self::WRITABLE ) ), static fn( $v ) => null !== $v && '' !== $v );
		$now = gmdate( 'Y-m-d H:i:s' );

		$existing = self::find_by_email( $email );
		if ( ! $existing ) {
			$inserted = $wpdb->insert( self::table(), $row + array( 'email' => $email, 'created_at' => $now, 'updated_at' => $now ) );
			if ( $inserted ) {
				return (int) $wpdb->insert_id;
			}
			// Lost a race on the UNIQUE email key: another request created it.
			$existing = self::find_by_email( $email );
			if ( ! $existing ) {
				return 0;
			}
		}
		if ( $row ) {
			$wpdb->update( self::table(), $row + array( 'updated_at' => $now ), array( 'id' => $existing->id ) );
		}
		return (int) $existing->id;
	}
}
