<?php
/**
 * Personal data eraser (Tools → Erase Personal Data).
 *
 * Anonymises, never deletes: names, email, contact fields, comment and IP go; amount, currency,
 * dates, status, gateway and transaction id stay for accounting. Status is not touched, so campaign
 * totals and donor counts (by donor_id) do not change. Pending donations are kept as they are,
 * because a payment notification may still arrive for them; run the erasure again once they settle.
 *
 * @package JDDonations
 */

namespace JDDonations\Privacy;

use JDDonations\Models\Donation;
use JDDonations\Models\Donor;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Logger;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Eraser {

	const PER_PAGE = 100;

	/** Anonymised emails end with this reserved TLD, which no real address uses. */
	const DOMAIN = 'site.invalid';

	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_erasers',
			static function ( $erasers ) {
				$erasers['jd-donations'] = array(
					'eraser_friendly_name' => __( 'JD Donations', 'jd-donations' ),
					'callback'             => array( self::class, 'erase' ),
				);
				return $erasers;
			}
		);
	}

	/**
	 * Each call anonymises the next batch; rows already anonymised no longer match, so no offset is needed.
	 *
	 * @param string $email Email address of the request.
	 * @param int    $page  1-based page; unused, see above (WordPress passes it to every eraser).
	 */
	public static function erase( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress's eraser callback signature.
		global $wpdb;
		$email     = (string) $email;
		$donors    = Exporter::donors( $email );
		$donor_ids = array_map( static fn( $d ) => (int) $d->id, $donors );
		$t         = Donation::table();
		$where     = Exporter::where( $email, $donor_ids );
		$out       = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => false,
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared in Exporter::where().
		$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$where} AND status = %s", Donation::PENDING ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared in Exporter::where(); the LIKE pattern is a constant.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t} WHERE {$where} AND status <> %s AND email NOT LIKE %s ORDER BY id LIMIT %d",
				Donation::PENDING,
				'%@' . self::DOMAIN,
				self::PER_PAGE
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( $rows as $d ) {
			self::anonymise_donation( $d, $email );
			$out['items_removed'] = true;
		}
		if ( $rows ) {
			$out['items_retained'] = true;
		}

		$out['done'] = count( $rows ) < self::PER_PAGE;
		if ( $out['done'] ) {
			if ( $pending ) {
				$out['items_retained'] = true;
				$out['messages'][]     = sprintf(
					/* translators: %d: number of donations */
					_n( '%d pending donation was kept unchanged because its payment may still be confirmed. Erase again once it is completed, cancelled or abandoned.', '%d pending donations were kept unchanged because their payment may still be confirmed. Erase again once they are completed, cancelled or abandoned.', $pending, 'jd-donations' ),
					$pending
				);
			} else {
				// The donor profile goes last, and only when no pending donation still needs it.
				foreach ( $donors as $donor ) {
					self::anonymise_donor( $donor );
					$out['items_removed'] = true;
				}
			}
			// Rows that are not tied to a donation, e.g. a send that failed before the donation existed.
			$wpdb->update( $wpdb->prefix . 'jddn_email_log', array( 'recipient' => self::email( 'log' ) ), array( 'recipient' => $email ) );
			if ( $out['items_retained'] ) {
				$out['messages'][] = __( 'Donation amounts, dates and transaction IDs were kept for accounting. Records held by Stripe or PayPal are not affected; contact them to erase those.', 'jd-donations' );
			}
		}
		return $out;
	}

	private static function anonymise_donation( object $d, string $email ): void {
		global $wpdb;
		$id      = (int) $d->id;
		$deleted = wp_privacy_anonymize_data( 'text' );
		Donation::update(
			$id,
			array(
				'first_name' => $deleted,
				'last_name'  => '',
				'email'      => self::email( 'donation-' . $id ),
				'anonymous'  => 1,
				'comment'    => null,
				'ip_address' => null,
			)
		);
		DonorFields::save( $id, array() );

		// Email subjects can contain the donor's name; failed-send log messages contain the address.
		$wpdb->update( $wpdb->prefix . 'jddn_email_log', array( 'subject' => $deleted ), array( 'donation_id' => $id ) );
		$wpdb->update( $wpdb->prefix . 'jddn_email_log', array( 'recipient' => self::email( 'donation-' . $id ) ), array(
'donation_id' => $id,
'recipient'   => (string) $d->email
) );
		foreach ( array_unique( array( (string) $d->email, $email ) ) as $address ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table prefix only.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}jddn_logs SET message = REPLACE(message, %s, %s), context = REPLACE(context, %s, %s) WHERE donation_id = %d", $address, $deleted, $address, $deleted, $id ) );
		}
		Logger::log( 'info', 'privacy', 'Personal data erased on request.', array(), $id );

		/**
		 * Fires after a donation's personal data was anonymised. Erase add-on data (donation meta) here.
		 *
		 * @since 1.0.0
		 * @param object $donation Donation row as it was before anonymising.
		 */
		do_action( 'jddn_privacy_erase_donation', $d );
	}

	private static function anonymise_donor( object $donor ): void {
		global $wpdb;
		if ( str_ends_with( (string) $donor->email, '@' . self::DOMAIN ) ) {
			return;
		}
		$wpdb->update(
			Donor::table(),
			array(
				'email'      => self::email( 'donor-' . $donor->id ), // Unique per donor: the email column has a UNIQUE key.
				'first_name' => wp_privacy_anonymize_data( 'text' ),
				'last_name'  => '',
				'user_id'    => null,
				'phone'      => null,
				'address'    => null,
				'city'       => null,
				'state'      => null,
				'postcode'   => null,
				'country'    => null,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $donor->id )
		);
	}

	private static function email( string $local ): string {
		return 'deleted-' . $local . '@' . self::DOMAIN;
	}
}
