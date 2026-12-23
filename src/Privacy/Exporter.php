<?php
/**
 * Personal data exporter (Tools → Export Personal Data) and the suggested privacy policy text.
 *
 * Matches donors by email, plus donor rows linked to the WordPress account with that email,
 * and every donation of those donors or whose snapshot uses that email.
 *
 * @package JDDonations
 */

namespace JDDonations\Privacy;

use JDDonations\Models\Donation;
use JDDonations\Models\Donor;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Countries;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Exporter {

	const PER_PAGE = 100;

	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( $exporters ) {
				$exporters['jd-donations'] = array(
					'exporter_friendly_name' => __( 'JD Donations', 'jd-donations' ),
					'callback'               => array( self::class, 'export' ),
				);
				return $exporters;
			}
		);
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/** Donor rows for an email: by email, or linked to the WordPress user with that email. */
	public static function donors( string $email ): array {
		global $wpdb;
		$t    = Donor::table();
		$user = get_user_by( 'email', $email );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s OR ( user_id IS NOT NULL AND user_id = %d ) ORDER BY id", $email, $user ? $user->ID : 0 ) );
	}

	/** SQL condition (prepared) matching the donations of $email and of $donor_ids. */
	public static function where( string $email, array $donor_ids ): string {
		global $wpdb;
		$where = $wpdb->prepare( 'email = %s', $email );
		if ( $donor_ids ) {
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built to match the list.
			$where .= $wpdb->prepare( ' OR donor_id IN (' . implode( ',', array_fill( 0, count( $donor_ids ), '%d' ) ) . ')', $donor_ids );
		}
		return '(' . $where . ')';
	}

	/**
	 * @param string $email Email address of the request.
	 * @param int    $page  1-based page.
	 */
	public static function export( $email, $page = 1 ): array {
		global $wpdb;
		$email  = (string) $email;
		$page   = max( 1, (int) $page );
		$donors = self::donors( $email );
		$items  = array();

		if ( 1 === $page ) {
			foreach ( $donors as $donor ) {
				$items[] = array(
					'group_id'    => 'jddn-donor',
					'group_label' => __( 'Donor profile', 'jd-donations' ),
					'item_id'     => 'jddn-donor-' . $donor->id,
					'data'        => self::pairs(
						array(
							__( 'First name', 'jd-donations' ) => $donor->first_name,
							__( 'Last name', 'jd-donations' ) => $donor->last_name,
							__( 'Email', 'jd-donations' ) => $donor->email,
							__( 'Phone', 'jd-donations' ) => $donor->phone,
							__( 'Address', 'jd-donations' ) => $donor->address,
							__( 'City', 'jd-donations' )  => $donor->city,
							__( 'State / Province', 'jd-donations' ) => $donor->state,
							__( 'ZIP / Postal code', 'jd-donations' ) => $donor->postcode,
							__( 'Country', 'jd-donations' ) => $donor->country ? ( Countries::all()[ $donor->country ] ?? $donor->country ) : '',
							__( 'Created', 'jd-donations' ) => self::date( $donor->created_at ),
						)
					),
				);
			}
		}

		$t     = Donation::table();
		$where = self::where( $email, array_map( static fn( $d ) => (int) $d->id, $donors ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared in where().
		$rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id LIMIT %d OFFSET %d", self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) );
		$statuses = Donation::statuses();
		$labels   = DonorFields::labels();
		foreach ( $rows as $d ) {
			$data = array(
				__( 'Donation number', 'jd-donations' ) => $d->id,
				__( 'Campaign', 'jd-donations' )        => get_the_title( (int) $d->campaign_id ),
				__( 'Amount', 'jd-donations' )          => Money::format( (string) $d->amount, (string) $d->currency ),
				__( 'Payment fee', 'jd-donations' )     => (float) $d->fee_amount > 0 ? Money::format( (string) $d->fee_amount, (string) $d->currency ) : '',
				__( 'Status', 'jd-donations' )          => $statuses[ $d->status ] ?? $d->status,
				__( 'Payment method', 'jd-donations' )  => $d->gateway,
				__( 'Transaction ID', 'jd-donations' )  => $d->transaction_id,
				__( 'First name', 'jd-donations' )      => $d->first_name,
				__( 'Last name', 'jd-donations' )       => $d->last_name,
				__( 'Email', 'jd-donations' )           => $d->email,
				__( 'Anonymous', 'jd-donations' )       => $d->anonymous ? __( 'Yes', 'jd-donations' ) : __( 'No', 'jd-donations' ),
				__( 'Comment', 'jd-donations' )         => $d->comment,
				__( 'IP address', 'jd-donations' )      => $d->ip_address,
				__( 'Privacy consent given', 'jd-donations' ) => self::date( $d->privacy_consent_at ),
				__( 'Date', 'jd-donations' )            => self::date( $d->created_at ),
				__( 'Completed', 'jd-donations' )       => self::date( $d->completed_at ),
			);
			foreach ( DonorFields::get( (int) $d->id ) as $key => $value ) {
				$data[ $labels[ $key ] ] = 'country' === $key && $value ? ( Countries::all()[ $value ] ?? $value ) : $value;
			}
			/**
			 * Filters the personal data exported for one donation (label => value), e.g. Pro fields.
			 *
			 * @since 1.0.0
			 * @param array  $data     Label => value. Empty values are left out of the export.
			 * @param object $donation Donation row.
			 */
			$data    = (array) apply_filters( 'jddn_privacy_export_donation', $data, $d );
			$items[] = array(
				'group_id'    => 'jddn-donations',
				'group_label' => __( 'Donations', 'jd-donations' ),
				'item_id'     => 'jddn-donation-' . $d->id,
				'data'        => self::pairs( $data ),
			);
		}

		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/** Suggested text for Settings → Privacy → Policy Guide. */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'When you make a donation, we collect your name, email address, the amount, the campaign and the payment method, and any details you add in the form: organization, address, phone number and a comment. If you agree to our privacy policy, the time of your consent is stored. Your IP address is stored only if the site owner has turned this on.', 'jd-donations' ) . '</p>'
			. '<p>' . __( 'We use this data to process your donation, send you a receipt and keep accounting records. If you donate anonymously, your name is not shown on public donor lists.', 'jd-donations' ) . '</p>'
			. '<p>' . __( 'Card and PayPal payments are processed by Stripe or PayPal. They receive the amount, the currency and, for Stripe, your name and email address. We never see or store your card details.', 'jd-donations' ) . '</p>'
			. '<p>' . __( 'You can ask for an export of your donation data or for its erasure. On erasure, your name, email address, contact details, comment and IP address are removed; the amount, date and transaction ID of completed donations are kept for accounting. Records held by Stripe or PayPal are not affected.', 'jd-donations' ) . '</p>';
		wp_add_privacy_policy_content( __( 'JD Donations', 'jd-donations' ), wp_kses_post( $text ) );
	}

	/** Label => value to WordPress's name/value list, without empty values. */
	private static function pairs( array $data ): array {
		$out = array();
		foreach ( $data as $name => $value ) {
			if ( null !== $value && '' !== (string) $value ) {
				$out[] = array(
					'name'  => (string) $name,
					'value' => (string) $value,
				);
			}
		}
		return $out;
	}

	/** UTC column value to a site-local date, '' when empty. */
	private static function date( $utc ): string {
		return $utc ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $utc . ' UTC' ) ) : '';
	}
}
