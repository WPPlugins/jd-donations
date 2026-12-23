<?php
/**
 * The ONLY code allowed to change a donation's status.
 *
 * Every transition is an atomic UPDATE guarded by the expected current status,
 * so duplicate/concurrent webhooks and browser returns cause side effects once.
 *
 * @package JDDonations
 */

namespace JDDonations\Payments;

use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class PaymentCompleter {

	/**
	 * Marks a donation paid after the gateway confirmed it server-side.
	 *
	 * @param int         $id             Donation id.
	 * @param string|null $transaction_id Gateway transaction id (null for offline).
	 * @param string      $paid_amount    Amount the gateway reports, major units.
	 * @param string      $paid_currency  Currency the gateway reports.
	 * @return bool True only for the call that actually completed the donation.
	 */
	public static function complete( int $id, ?string $transaction_id, string $paid_amount, string $paid_currency ): bool {
		global $wpdb;
		$d = Donation::find( $id );
		if ( ! $d ) {
			return false;
		}

		$expected = Money::to_minor( (string) ( (float) $d->amount + (float) $d->fee_amount ), $d->currency );
		if ( strtoupper( $paid_currency ) !== $d->currency || Money::to_minor( $paid_amount, $d->currency ) < $expected ) {
			Logger::log(
				'error',
				$d->gateway,
				'Payment does not match donation; not completed.',
				array(
					'paid'     => $paid_amount . ' ' . $paid_currency,
					'expected' => Money::from_minor( $expected, $d->currency ) . ' ' . $d->currency,
					'txn'      => $transaction_id,
				),
				$id
			);
			return false;
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$set  = 'status = %s, completed_at = %s, updated_at = %s';
		$args = array( Donation::COMPLETED, $now, $now );
		if ( null !== $transaction_id ) {
			$set   .= ', transaction_id = %s';
			$args[] = $transaction_id;
		}
		$args[] = $id;
		$args[] = Donation::PENDING;
		$args[] = Donation::ABANDONED;

		$t        = Donation::table();
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET {$set} WHERE id = %d AND status IN (%s, %s)", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- args passed as one array.
		$wpdb->suppress_errors( $suppress );

		if ( 1 !== $rows ) {
			// 0 rows: already completed/handled. false: UNIQUE(gateway, transaction_id) hit, i.e. txn already recorded.
			Logger::log( 'info', $d->gateway, 'Duplicate or late completion ignored.', array( 'txn' => $transaction_id ), $id );
			return false;
		}

		self::after( $id, $d->status, Donation::COMPLETED, 'Payment completed.' );
		return true;
	}

	public static function fail( int $id, string $reason = '' ): bool {
		return self::transition( $id, array( Donation::PENDING, Donation::ABANDONED ), Donation::FAILED, $reason ?: 'Payment failed.' );
	}

	public static function cancel( int $id, string $reason = '' ): bool {
		return self::transition( $id, array( Donation::PENDING, Donation::ABANDONED ), Donation::CANCELLED, $reason ?: 'Donation cancelled.' );
	}

	public static function abandon( int $id ): bool {
		return self::transition( $id, array( Donation::PENDING ), Donation::ABANDONED, 'No payment received; marked abandoned.' );
	}

	/** Full refund only. Partial refunds are logged by gateways and leave the status unchanged. */
	public static function refund( int $id, string $reason = '' ): bool {
		return self::transition( $id, array( Donation::COMPLETED ), Donation::REFUNDED, $reason ?: 'Payment refunded.' );
	}

	private static function transition( int $id, array $from, string $to, string $message ): bool {
		global $wpdb;
		$d = Donation::find( $id );
		if ( ! $d || ! in_array( $d->status, $from, true ) ) {
			return false;
		}
		$t            = Donation::table();
		$placeholders = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$rows         = $wpdb->query(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- args passed as one array.
				"UPDATE {$t} SET status = %s, updated_at = %s WHERE id = %d AND status IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $to, gmdate( 'Y-m-d H:i:s' ), $id ), $from )
			)
		);
		if ( 1 !== $rows ) {
			return false;
		}
		self::after( $id, $d->status, $to, $message );
		return true;
	}

	private static function after( int $id, string $old, string $new, string $message ): void {
		$d = Donation::find( $id );
		Logger::log( 'info', 'status', $message . " ({$old} → {$new})", array(), $id );
		if ( Donation::COMPLETED === $new || Donation::COMPLETED === $old ) {
			Campaign::refresh_cache( (int) $d->campaign_id );
		}

		/**
		 * Fires after any donation status change.
		 *
		 * @since 1.0.0
		 * @param object $donation Fresh donation row.
		 * @param string $old      Previous status.
		 * @param string $new      New status.
		 */
		do_action( 'jddn_donation_status_changed', $d, $old, $new );

		if ( Donation::COMPLETED === $new ) {
			/**
			 * Fires exactly once per donation when it becomes paid. Emails hook here.
			 *
			 * @since 1.0.0
			 * @param object $donation Donation row.
			 */
			do_action( 'jddn_donation_completed', $d );
		} elseif ( Donation::REFUNDED === $new ) {
			/** @since 1.0.0 */
			do_action( 'jddn_donation_refunded', $d );
		}
	}
}
