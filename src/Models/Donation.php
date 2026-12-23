<?php
/**
 * Donation rows. Status is NOT writable here: only PaymentCompleter changes it.
 *
 * @package JDDonations
 */

namespace JDDonations\Models;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Donation {

	const PENDING   = 'pending';
	const COMPLETED = 'completed';
	const FAILED    = 'failed';
	const CANCELLED = 'cancelled';
	const REFUNDED  = 'refunded';
	const ABANDONED = 'abandoned';

	/** Donation meta key: id of the WordPress user who made the donation while logged in. */
	const USER_META = '_jddn_user_id';

	/** Columns callers may set. status, transaction_id, completed_at and donation_key are excluded on purpose. */
	const WRITABLE = array(
		'donor_id',
		'campaign_id',
		'type',
		'parent_id',
		'subscription_id',
		'amount',
		'fee_amount',
		'currency',
		'gateway',
		'mode',
		'gateway_reference',
		'first_name',
		'last_name',
		'email',
		'anonymous',
		'comment',
		'privacy_consent_at',
		'ip_address',
		'language',
	);

	/** Status => translated label. */
	public static function statuses(): array {
		return array(
			self::PENDING   => __( 'Pending', 'jd-donations' ),
			self::COMPLETED => __( 'Completed', 'jd-donations' ),
			self::FAILED    => __( 'Failed', 'jd-donations' ),
			self::CANCELLED => __( 'Cancelled', 'jd-donations' ),
			self::REFUNDED  => __( 'Refunded', 'jd-donations' ),
			self::ABANDONED => __( 'Abandoned', 'jd-donations' ),
		);
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'jddn_donations';
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function find_by_key( string $key ): ?object {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE donation_key = %s", $key ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Donation already paid with this gateway transaction id (UNIQUE gateway + transaction_id). */
	public static function find_by_transaction( string $gateway, string $transaction_id ): ?object {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE gateway = %s AND transaction_id = %s", $gateway, $transaction_id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Inserts a pending donation and returns its id (0 on failure).
	 *
	 * @param array $data         Columns (WRITABLE) plus optional 'user_id' (logged-in donor, stored as meta).
	 * @param array $donor_fields DonorFields values, stored before jddn_donation_created fires (emails use them).
	 */
	public static function create( array $data, array $donor_fields = array() ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array_intersect_key( $data, array_flip( self::WRITABLE ) ) + array(
			'type' => 'single',
			'mode' => 'live',
		);
		$row['donation_key'] = bin2hex( random_bytes( 16 ) );
		$row['status']       = self::PENDING;
		$row['created_at']   = $now;
		$row['updated_at']   = $now;

		if ( ! $wpdb->insert( self::table(), $row ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		DonorFields::save( $id, $donor_fields );
		if ( ! empty( $data['user_id'] ) ) {
			// WordPress user logged in when donating: History lists the donation for that account only.
			add_metadata( 'jddn_donation', $id, self::USER_META, (int) $data['user_id'], true );
		}

		/**
		 * Fires after a pending donation is stored, before the gateway runs.
		 *
		 * @since 1.0.0
		 * @param object $donation Donation row.
		 */
		do_action( 'jddn_donation_created', self::find( $id ) );
		return $id;
	}

	public static function update( int $id, array $data ): bool {
		global $wpdb;
		$row = array_intersect_key( $data, array_flip( self::WRITABLE ) );
		if ( ! $row ) {
			return false;
		}
		$row['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		return false !== $wpdb->update( self::table(), $row, array( 'id' => $id ) );
	}

	/**
	 * Permanently deletes a donation with its meta and timeline, then refreshes the campaign cache.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		$d = self::find( $id );
		if ( ! $d ) {
			return false;
		}
		$wpdb->delete( $wpdb->prefix . 'jddn_donationmeta', array( 'jddn_donation_id' => $id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'jddn_logs', array( 'donation_id' => $id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'jddn_email_log', array( 'donation_id' => $id ), array( '%d' ) );
		$ok = (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		if ( $ok ) {
			Campaign::refresh_cache( (int) $d->campaign_id );
		}
		return $ok;
	}
}
