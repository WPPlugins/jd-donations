<?php
/**
 * Turns a submitted form into a pending donation and hands it to the gateway.
 * Ported from Joom Donation DonationModelDonation::processDonation().
 *
 * @package JDDonations
 */

namespace JDDonations\Payments;

use JDDonations\Gateways\Registry;
use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Models\Donor;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class DonationProcessor {

	/** @return array{redirect:string}|\WP_Error */
	public static function process( array $p ) {
		$errors   = new \WP_Error();
		$currency = (string) Settings::get( 'currency' );

		$campaign_id = absint( $p['campaign_id'] ?? 0 );
		if ( Campaign::POST_TYPE !== get_post_type( $campaign_id ) || ! Campaign::is_open( $campaign_id ) ) {
			return new \WP_Error( 'jddn_campaign', __( 'This campaign is not accepting donations.', 'jd-donations' ) );
		}

		$amount = self::amount( $p, $campaign_id, $currency, $errors );

		$first_name = sanitize_text_field( (string) ( $p['first_name'] ?? '' ) );
		$last_name  = sanitize_text_field( (string) ( $p['last_name'] ?? '' ) );
		$email      = sanitize_email( (string) ( $p['email'] ?? '' ) );
		if ( '' === $first_name ) {
			$errors->add( 'jddn_first_name', __( 'Please enter your first name.', 'jd-donations' ) );
		}
		if ( ! is_email( $email ) ) {
			$errors->add( 'jddn_email', __( 'Please enter a valid email address.', 'jd-donations' ) );
		}
		if ( DonorFields::invalid_country( $p ) ) {
			$errors->add( 'jddn_country', __( 'Please choose a valid country.', 'jd-donations' ) );
		}
		if ( Settings::get( 'privacy_consent' ) && empty( $p['privacy_consent'] ) ) {
			$errors->add( 'jddn_consent', __( 'Please accept the privacy policy.', 'jd-donations' ) );
		}

		$donor_fields = DonorFields::sanitize( $p );

		$gateway_id = sanitize_key( (string) ( $p['gateway'] ?? '' ) );
		$gateway    = Registry::available( $currency )[ $gateway_id ] ?? null;
		if ( ! $gateway ) {
			$errors->add( 'jddn_gateway', __( 'Please choose a payment method.', 'jd-donations' ) );
		}

		// As Joom Donation's pay_payment_gateway_fee: donors opt in when allowed to choose, otherwise the fee always applies.
		$cover_fee = ! Settings::get( 'fee_donor_choice' ) || ! empty( $p['cover_fee'] );

		$data = array(
			'campaign_id'        => $campaign_id,
			'amount'             => $amount,
			'fee_amount'         => $gateway && '' !== $amount && $cover_fee ? $gateway->fee( $amount, $currency ) : '0',
			'currency'           => $currency,
			'gateway'            => $gateway_id,
			'mode'               => $gateway && $gateway->is_test_mode() ? 'test' : 'live',
			'first_name'         => $first_name,
			'last_name'          => $last_name,
			'email'              => $email,
			'anonymous'          => empty( $p['anonymous'] ) ? 0 : 1,
			'comment'            => mb_substr( sanitize_textarea_field( (string) ( $p['comment'] ?? '' ) ), 0, 1000 ),
			'privacy_consent_at' => empty( $p['privacy_consent'] ) ? null : gmdate( 'Y-m-d H:i:s' ),
			'ip_address'         => Settings::get( 'store_ip' ) && isset( $_SERVER['REMOTE_ADDR'] ) ? ( filter_var( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), FILTER_VALIDATE_IP ) ?: null ) : null,
			'language'           => determine_locale(),
		);

		/**
		 * Validate the submission. Add errors to reject it.
		 *
		 * @since 1.0.0
		 * @param \WP_Error $errors Collected errors.
		 * @param array     $data   Sanitized donation data.
		 * @param array     $p      Raw request params.
		 */
		$errors = apply_filters( 'jddn_validate_donation', $errors, $data, $p );
		if ( $errors->has_errors() ) {
			return $errors;
		}

		/**
		 * Filters donation data before it is stored (e.g. Pro sets fee_amount or type).
		 *
		 * @since 1.0.0
		 * @param array $data Donation columns.
		 * @param array $p    Raw request params.
		 */
		$data = (array) apply_filters( 'jddn_donation_data', $data, $p );

		// A typed email proves nothing: only the account's own (WordPress-confirmed) email links the donor profile to the account.
		$user             = wp_get_current_user();
		$owns_email       = $user->exists() && 0 === strcasecmp( (string) $user->user_email, $email );
		$data['donor_id'] = Donor::find_or_create(
			array(
				'email'      => $email,
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'user_id'    => $owns_email ? $user->ID : null,
			)
		);
		// The donation itself belongs to whoever is logged in, whatever email was typed (listed in their history).
		$data['user_id'] = $user->exists() ? $user->ID : 0;
		// Fields are saved inside create(), before jddn_donation_created fires, so the offline email can use {city} etc.
		$id = $data['donor_id'] ? Donation::create( $data, $donor_fields ) : 0;
		if ( ! $id ) {
			return new \WP_Error( 'jddn_store', __( 'Your donation could not be saved. Please try again.', 'jd-donations' ) );
		}

		$result = $gateway->process( Donation::find( $id ) );
		if ( is_wp_error( $result ) ) {
			PaymentCompleter::fail( $id, 'Gateway error: ' . $result->get_error_message() );
			return $result;
		}
		Logger::log( 'info', $gateway_id, 'Donation created; sent to gateway.', array(), $id );
		return $result;
	}

	/** Returns the validated amount as a decimal string ('' when invalid; error added). */
	private static function amount( array $p, int $campaign_id, string $currency, \WP_Error $errors ): string {
		$choice  = (string) ( $p['amount'] ?? '' );
		$presets = (array) Campaign::get( $campaign_id, 'amounts' );

		if ( 'custom' === $choice ) {
			if ( $presets && ! Campaign::get( $campaign_id, 'allow_custom' ) ) {
				$errors->add( 'jddn_amount', __( 'Please choose one of the amounts.', 'jd-donations' ) );
				return '';
			}
			$amount = Money::parse( (string) ( $p['custom_amount'] ?? '' ), (string) Settings::get( 'decimal_sep' ), (string) Settings::get( 'thousand_sep' ) );
		} else {
			// Preset values are rendered as plain decimals; only accept one that exists on the campaign.
			$amount  = Money::parse( $choice );
			$matches = array_filter( $presets, static fn( $a ) => null !== $amount && Money::to_minor( $a['amount'], $currency ) === Money::to_minor( $amount, $currency ) );
			if ( ! $matches ) {
				$amount = null;
			}
		}

		$minor = null === $amount ? 0 : Money::to_minor( $amount, $currency );
		if ( $minor <= 0 ) {
			$errors->add( 'jddn_amount', __( 'Please enter a valid donation amount.', 'jd-donations' ) );
			return '';
		}
		$min = (float) Campaign::get( $campaign_id, 'min_amount' );
		$max = (float) Campaign::get( $campaign_id, 'max_amount' );
		if ( $min > 0 && $minor < Money::to_minor( (string) $min, $currency ) ) {
			/* translators: %s: formatted minimum amount */
			$errors->add( 'jddn_amount', sprintf( __( 'The minimum donation is %s.', 'jd-donations' ), Money::format( (string) $min, $currency ) ) );
		} elseif ( $max > 0 && $minor > Money::to_minor( (string) $max, $currency ) ) {
			/* translators: %s: formatted maximum amount */
			$errors->add( 'jddn_amount', sprintf( __( 'The maximum donation is %s.', 'jd-donations' ), Money::format( (string) $max, $currency ) ) );
		}
		return Money::from_minor( $minor, $currency );
	}
}
