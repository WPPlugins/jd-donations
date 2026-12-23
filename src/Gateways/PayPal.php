<?php
/**
 * PayPal Standard (as in Joom Donation): only the PayPal account email is needed.
 *
 * Flow: redirect the donor to paypal.com with cmd=_donations → PayPal posts an IPN to
 * /wp-json/jddn/v1/webhook/paypal → we post it back to PayPal for verification (VERIFIED),
 * check the receiver, then PaymentCompleter checks amount and currency.
 * The donor's return to the site proves nothing; the donation stays pending until the IPN.
 *
 * @package JDDonations
 */

namespace JDDonations\Gateways;

use JDDonations\Frontend\Confirmation;
use JDDonations\Models\Donation;
use JDDonations\Payments\PaymentCompleter;
use JDDonations\Support\Currencies;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class PayPal extends Gateway {

	// shortcut: HUF and TWD left out (PayPal wants whole units, Currencies has 2 decimals), add with rounding rules if asked.
	const CURRENCIES = array( 'AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'ILS', 'JPY', 'MYR', 'MXN', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD' );

	public function id(): string {
		return 'paypal';
	}

	public function title(): string {
		return (string) Settings::get( 'paypal_title' );
	}

	public function description(): string {
		return __( 'Donors pay with their PayPal account or a card on paypal.com. Only your PayPal email is needed.', 'jd-donations' );
	}

	public function form_description(): string {
		return __( 'You will be taken to PayPal to pay with your PayPal account or a card.', 'jd-donations' );
	}

	public function settings_fields(): array {
		return array(
			'paypal_title'   => array(
				'type'  => 'text',
				'label' => __( 'Title shown on the form', 'jd-donations' ),
			),
			'paypal_email'   => array(
				'type'  => 'email',
				'label' => __( 'PayPal account email', 'jd-donations' ),
				'desc'  => __( 'The email of the PayPal account that receives donations. In test mode use a sandbox business account email.', 'jd-donations' ),
			),
			'paypal_sandbox' => array(
				'type'  => 'checkbox',
				'label' => __( 'Test mode', 'jd-donations' ),
				'text'  => __( 'Use the PayPal sandbox', 'jd-donations' ),
				'desc'  => __( 'Test donations are excluded from totals.', 'jd-donations' ),
			),
		) + $this->fee_fields();
	}

	public static function notify_url(): string {
		return rest_url( 'jddn/v1/webhook/paypal' );
	}

	private function account(): string {
		return strtolower( trim( (string) Settings::get( 'paypal_email' ) ) );
	}

	public function is_available( string $currency ): bool {
		return is_email( $this->account() ) && in_array( $currency, self::CURRENCIES, true );
	}

	public function is_test_mode(): bool {
		return (bool) Settings::get( 'paypal_sandbox' );
	}

	public function process( object $donation ) {
		$total = (float) $donation->amount + (float) $donation->fee_amount;
		$args  = array(
			'cmd'           => '_donations',
			'business'      => $this->account(),
			'item_name'     => mb_substr( get_the_title( (int) $donation->campaign_id ), 0, 127 ),
			'item_number'   => (string) $donation->id,
			'amount'        => number_format( $total, Currencies::decimals( $donation->currency ), '.', '' ),
			'currency_code' => $donation->currency,
			'custom'        => (string) $donation->id,
			'invoice'       => 'jddn-' . $donation->donation_key, // PayPal rejects a repeated invoice: blocks paying one donation twice.
			'no_shipping'   => 1,
			'no_note'       => 1,
			'charset'       => 'utf-8',
			'rm'            => 1,
			'email'         => $donation->email,
			'first_name'    => $donation->first_name,
			'last_name'     => $donation->last_name,
			'return'        => self::return_url( $donation, 'paypal' ),
			'cancel_return' => self::return_url( $donation, 'paypal', true ),
			'notify_url'    => self::notify_url(),
		);
		$host = $this->is_test_mode() ? 'https://www.sandbox.paypal.com' : 'https://www.paypal.com';
		return array( 'redirect' => $host . '/cgi-bin/webscr?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) );
	}

	public function handle_return( object $donation, array $query ): string {
		if ( ! empty( $query['cancel'] ) ) {
			PaymentCompleter::cancel( (int) $donation->id, 'Donor cancelled at PayPal.' );
			return add_query_arg( 'jddn_cancelled', 1, get_permalink( (int) $donation->campaign_id ) );
		}
		return Confirmation::url( $donation ); // Shows "we are confirming your payment" until the IPN arrives.
	}

	/** IPN listener. Always answers 200 once handled so PayPal stops retrying. */
	public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		$raw = $request->get_body();
		parse_str( $raw, $parsed );
		// Only scalar string fields are used; anything else (e.g. custom[]=) counts as missing.
		$ipn     = array_filter( $parsed, 'is_string' );
		$sandbox = ! empty( $ipn['test_ipn'] );
		if ( ! $this->verify_ipn( $raw, $sandbox ) ) {
			return new \WP_REST_Response( null, 400 );
		}

		$status   = $ipn['payment_status'] ?? '';
		$donation = self::match_donation( $ipn, $status );
		if ( ! $donation ) {
			// Not one of our payments (e.g. another plugin on the same account), or it does not match the donation it names.
			Logger::log( 'info', 'paypal', 'Verified IPN matches no donation; ignored.', array( 'status' => $status, 'txn' => $ipn['txn_id'] ?? '' ) );
			return new \WP_REST_Response( null, 200 );
		}
		$id = (int) $donation->id;
		if ( ( 'test' === $donation->mode ) !== $sandbox ) {
			Logger::log( 'error', 'paypal', 'IPN sandbox/live mode does not match the donation; ignored.', array( 'txn' => $ipn['txn_id'] ?? '' ), $id );
			return new \WP_REST_Response( null, 200 );
		}
		$receiver = strtolower( $ipn['receiver_email'] ?? $ipn['business'] ?? '' );
		if ( $receiver !== $this->account() ) {
			Logger::log( 'error', 'paypal', 'IPN receiver does not match the PayPal account; ignored.', array( 'receiver' => $receiver, 'txn' => $ipn['txn_id'] ?? '' ), $id );
			return new \WP_REST_Response( null, 200 );
		}

		switch ( $status ) {
			case 'Completed':
				PaymentCompleter::complete( $id, $ipn['txn_id'] ?? '', $ipn['mc_gross'] ?? '0', $ipn['mc_currency'] ?? '' );
				break;
			case 'Refunded':
			case 'Reversed':
				// mc_gross is negative on refunds. Only a full refund in the donation's currency changes the status (spec: partial = log only).
				$refunded = Money::to_minor( ltrim( $ipn['mc_gross'] ?? '0', '-' ), $donation->currency );
				$charged  = Money::to_minor( (string) ( (float) $donation->amount + (float) $donation->fee_amount ), $donation->currency );
				if ( strtoupper( $ipn['mc_currency'] ?? '' ) === $donation->currency && $refunded >= $charged ) {
					PaymentCompleter::refund( $id, 'PayPal payment ' . strtolower( $status ) . '.' );
				} else {
					Logger::log( 'info', 'paypal', 'Partial PayPal ' . strtolower( $status ) . '; status unchanged.', array( 'amount' => ( $ipn['mc_gross'] ?? '' ) . ' ' . ( $ipn['mc_currency'] ?? '' ) ), $id );
				}
				break;
			case 'Denied':
			case 'Failed':
			case 'Expired':
			case 'Voided':
				PaymentCompleter::fail( $id, 'PayPal payment ' . strtolower( $status ) . '.' );
				break;
			default: // Pending (eCheck, review…): a later IPN completes it.
				Logger::log( 'info', 'paypal', 'IPN status ' . $status . '; waiting.', array( 'reason' => $ipn['pending_reason'] ?? '' ), $id );
		}
		return new \WP_REST_Response( null, 200 );
	}

	/**
	 * Finds the donation a verified IPN is about, from values we created ourselves rather than the bare id in "custom":
	 * - payments: invoice must be "jddn-<donation_key>" (secret key sent only to PayPal; PayPal rejects a reused invoice);
	 * - refunds/reversals: parent_txn_id must be the transaction already recorded on a PayPal donation.
	 * A "custom" or "invoice" value that points at another donation makes the IPN unmatched.
	 *
	 * @param array  $ipn    String fields of the IPN.
	 * @param string $status payment_status.
	 */
	public static function match_donation( array $ipn, string $status ): ?object {
		$invoice = $ipn['invoice'] ?? '';
		$by_key  = preg_match( '/^jddn-([a-f0-9]{32})$/', $invoice, $m ) ? Donation::find_by_key( $m[1] ) : null;

		if ( in_array( $status, array( 'Refunded', 'Reversed' ), true ) ) {
			$parent   = $ipn['parent_txn_id'] ?? '';
			$donation = '' !== $parent ? Donation::find_by_transaction( 'paypal', $parent ) : null;
			if ( $donation && 0 === strpos( $invoice, 'jddn-' ) && ( ! $by_key || (int) $by_key->id !== (int) $donation->id ) ) {
				$donation = null;
			}
		} else {
			$donation = $by_key;
			if ( 'Completed' === $status && '' === ( $ipn['txn_id'] ?? '' ) ) {
				$donation = null; // A payment without a transaction id cannot be recorded.
			}
		}
		if ( ! $donation || 'paypal' !== $donation->gateway ) {
			return null;
		}
		if ( isset( $ipn['custom'] ) && '' !== $ipn['custom'] && (string) $donation->id !== $ipn['custom'] ) {
			return null;
		}
		return $donation;
	}

	/** Posts the untouched IPN back to PayPal (sandbox or live, as the IPN says); only "VERIFIED" is trusted. */
	private function verify_ipn( string $raw, bool $sandbox ): bool {
		if ( '' === $raw ) {
			return false;
		}
		$url = $sandbox ? 'https://ipnpb.sandbox.paypal.com/cgi-bin/webscr' : 'https://ipnpb.paypal.com/cgi-bin/webscr';
		$res = wp_remote_post(
			$url,
			array(
				'timeout'     => 30,
				'httpversion' => '1.1',
				'headers'     => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
					'User-Agent'   => 'JD-Donations-IPN',
				),
				'body'        => 'cmd=_notify-validate&' . $raw,
			)
		);
		$ok = ! is_wp_error( $res ) && 'VERIFIED' === trim( wp_remote_retrieve_body( $res ) );
		if ( ! $ok ) {
			Logger::log( 'warning', 'paypal', 'IPN not verified by PayPal; ignored.', array( 'error' => is_wp_error( $res ) ? $res->get_error_message() : trim( wp_remote_retrieve_body( $res ) ) ) );
		}
		return $ok;
	}
}
