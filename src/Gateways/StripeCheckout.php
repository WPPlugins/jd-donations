<?php
/**
 * Stripe, one-time, via Stripe Checkout (hosted page): the site never touches card data.
 *
 * Port of Joom Donation's os_stripe (one-time part), but with the WordPress spec's rules:
 * no Stripe SDK (wp_remote_* only), amounts in the currency's minor unit (Joom sent 100 × amount
 * for every currency), and nothing is trusted from the browser.
 *
 * Flow: process() creates a Checkout Session (Idempotency-Key jddn-<donation_key>) and stores its id
 * in gateway_reference → donor pays on checkout.stripe.com → the return handler re-fetches the
 * Session from the API, and the signed webhook (/wp-json/jddn/v1/webhook/stripe) does the same job
 * when the donor never comes back. PaymentCompleter checks amount + currency and completes once.
 *
 * @package JDDonations
 */

namespace JDDonations\Gateways;

use JDDonations\Frontend\Confirmation;
use JDDonations\Models\Donation;
use JDDonations\Payments\PaymentCompleter;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class StripeCheckout extends Gateway {

	const API         = 'https://api.stripe.com/v1/';
	const API_VERSION = '2024-06-20';
	const TOLERANCE   = 300; // Seconds a webhook signature stays valid (Stripe's own default).

	// shortcut: Stripe's special-case currencies (amount rules differ from their decimals) are not offered; add per Stripe's docs if asked.
	const UNSUPPORTED = array( 'HUF', 'ISK', 'TWD', 'UGX' );

	public function id(): string {
		return 'stripe';
	}

	public function title(): string {
		return (string) Settings::get( 'stripe_title' );
	}

	public function description(): string {
		return __( 'Donors pay by card, Apple Pay, Google Pay and local methods on a secure Stripe Checkout page.', 'jd-donations' );
	}

	public function form_description(): string {
		return __( 'You will be taken to a secure Stripe page to pay by card or wallet.', 'jd-donations' );
	}

	public function settings_fields(): array {
		return array(
			'stripe_title'               => array(
				'type'  => 'text',
				'label' => __( 'Title shown on the form', 'jd-donations' ),
			),
			'stripe_test_mode'           => array(
				'type'  => 'checkbox',
				'label' => __( 'Test mode', 'jd-donations' ),
				'text'  => __( 'Use the Stripe test keys', 'jd-donations' ),
				'desc'  => __( 'Pay with Stripe test cards (e.g. 4242 4242 4242 4242); no real money moves. Test donations are excluded from totals. Untick to go live with the live keys.', 'jd-donations' ),
			),
			'stripe_secret_key'          => array(
				'type'  => 'password',
				'label' => __( 'Live secret key', 'jd-donations' ),
				'desc'  => __( 'From Stripe Dashboard → Developers → API keys, with Test mode off in Stripe (sk_live_… or a restricted rk_live_… key). Can also be set with the JDDN_STRIPE_SECRET_KEY constant in wp-config.php.', 'jd-donations' ),
			),
			'stripe_webhook_secret'      => array(
				'type'  => 'password',
				'label' => __( 'Live webhook signing secret', 'jd-donations' ),
				/* translators: %s: webhook URL */
				'desc'  => sprintf( __( 'In Stripe Dashboard → Developers → Webhooks add the endpoint %s with the events checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed and charge.refunded, then paste its signing secret (whsec_…). Without it, donations are confirmed only when the donor returns to your site.', 'jd-donations' ), self::notify_url() ),
			),
			'stripe_test_secret_key'     => array(
				'type'  => 'password',
				'label' => __( 'Test secret key', 'jd-donations' ),
				'desc'  => __( 'The same screen with Test mode on in Stripe (sk_test_… or rk_test_…). Used while Test mode is ticked.', 'jd-donations' ),
			),
			'stripe_test_webhook_secret' => array(
				'type'  => 'password',
				'label' => __( 'Test webhook signing secret', 'jd-donations' ),
				'desc'  => __( 'The signing secret of the same endpoint added in Stripe test mode. On a local site, use the secret printed by "stripe listen --forward-to" with the URL above.', 'jd-donations' ),
			),
		) + $this->fee_fields();
	}

	public static function notify_url(): string {
		return rest_url( 'jddn/v1/webhook/stripe' );
	}

	/** Secret key for test or live mode. */
	private static function key( bool $test ): string {
		$live = trim( (string) Settings::get( 'stripe_secret_key' ) );
		if ( ! $test ) {
			return $live;
		}
		$key = trim( (string) Settings::get( 'stripe_test_secret_key' ) );
		// Sites set up before the Test mode switch kept their sk_test_ key in the live field.
		return '' !== $key ? $key : ( self::is_test_key( $live ) ? $live : '' );
	}

	public static function is_test_key( string $key ): bool {
		return (bool) preg_match( '/^(sk|rk)_test_/', $key );
	}

	private function secret_key(): string {
		return self::key( $this->is_test_mode() );
	}

	/** The key must match the mode, so a test payment is never recorded as live or the other way round. */
	public function is_available( string $currency ): bool {
		$key = $this->secret_key();
		return '' !== $key && self::is_test_key( $key ) === $this->is_test_mode() && ! in_array( $currency, self::UNSUPPORTED, true );
	}

	public function is_test_mode(): bool {
		return (bool) Settings::get( 'stripe_test_mode' );
	}

	public function supports( string $feature ): bool {
		return 'refunds' === $feature; // charge.refunded webhook marks the donation refunded.
	}

	public function process( object $donation ) {
		$title   = mb_substr( wp_strip_all_tags( get_the_title( (int) $donation->campaign_id ) ), 0, 250 );
		$meta    = array(
			'donation_id' => (string) $donation->id,
			'site'        => home_url( '/' ),
		);
		$session = $this->api(
			'POST',
			'checkout/sessions',
			array(
				'mode'                => 'payment',
				'line_items'          => array(
					array(
						'quantity'   => 1,
						'price_data' => array(
							'currency'     => strtolower( $donation->currency ),
							'unit_amount'  => Money::to_minor( (string) ( (float) $donation->amount + (float) $donation->fee_amount ), $donation->currency ),
							'product_data' => array( 'name' => '' !== $title ? $title : __( 'Donation', 'jd-donations' ) ),
						),
					),
				),
				'customer_email'      => $donation->email,
				'client_reference_id' => $donation->donation_key,
				'metadata'            => $meta,
				'payment_intent_data' => array(
					'description' => $title,
					'metadata'    => $meta,
				),
				'success_url'         => self::return_url( $donation, 'stripe' ),
				'cancel_url'          => self::return_url( $donation, 'stripe', true ),
				'locale'              => 'auto',
			),
			'jddn-' . $donation->donation_key
		);
		if ( is_wp_error( $session ) ) {
			return new \WP_Error( 'jddn_stripe', __( 'We could not start the Stripe payment. Please try again or choose another payment method.', 'jd-donations' ) );
		}
		Donation::update( (int) $donation->id, array( 'gateway_reference' => (string) $session['id'] ) );
		return array( 'redirect' => (string) $session['url'] );
	}

	public function handle_return( object $donation, array $query ): string {
		if ( ! empty( $query['cancel'] ) ) {
			PaymentCompleter::cancel( (int) $donation->id, 'Donor cancelled at Stripe.' );
			return add_query_arg( 'jddn_cancelled', 1, get_permalink( (int) $donation->campaign_id ) );
		}
		if ( in_array( $donation->status, array( Donation::PENDING, Donation::ABANDONED ), true ) && $donation->gateway_reference ) {
			$session = $this->api( 'GET', 'checkout/sessions/' . rawurlencode( $donation->gateway_reference ), array(), '', self::key( 'test' === $donation->mode ) );
			if ( ! is_wp_error( $session ) ) {
				$this->complete_from_session( $donation, $session );
			}
		}
		return Confirmation::url( $donation ); // Async methods (SEPA, …) show "confirming" until the webhook.
	}

	/** Always 200 once the signature is good, so Stripe stops retrying events we do not need. */
	public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		$payload = $request->get_body();
		// Both secrets are tried, so events of donations made before switching mode still arrive.
		$secrets  = array_filter( array_map( 'trim', array( (string) Settings::get( 'stripe_webhook_secret' ), (string) Settings::get( 'stripe_test_webhook_secret' ) ) ) );
		$header   = (string) $request->get_header( 'stripe_signature' );
		$verified = false;
		foreach ( $secrets as $secret ) {
			$verified = $verified || self::verify_signature( $payload, $header, $secret, time() );
		}
		if ( ! $verified ) {
			Logger::log( 'warning', 'stripe', $secrets ? 'Webhook signature invalid; ignored.' : 'Webhook received but no signing secret is set; ignored.' );
			return new \WP_REST_Response( null, 400 );
		}

		$event  = json_decode( $payload, true );
		$object = $event['data']['object'] ?? array();
		$mode   = empty( $event['livemode'] ) ? 'test' : 'live';
		switch ( $event['type'] ?? '' ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				$donation = $this->donation_for_session( $object, $mode );
				if ( $donation ) {
					$this->complete_from_session( $donation, $object );
				}
				break;
			case 'checkout.session.async_payment_failed':
				$donation = $this->donation_for_session( $object, $mode );
				if ( $donation ) {
					PaymentCompleter::fail( (int) $donation->id, 'Stripe async payment failed.' );
				}
				break;
			case 'charge.refunded':
				$id = $this->donation_id_for_txn( (string) ( $object['payment_intent'] ?? '' ), $mode );
				if ( ! $id ) {
					break;
				}
				if ( ! empty( $object['refunded'] ) ) {
					PaymentCompleter::refund( $id, 'Stripe payment refunded.' );
				} else {
					Logger::log( 'info', 'stripe', 'Partial refund; status unchanged.', array( 'refunded' => (int) ( $object['amount_refunded'] ?? 0 ) ), $id );
				}
				break;
		}
		return new \WP_REST_Response( null, 200 );
	}

	/**
	 * Stripe-Signature check: HMAC-SHA256 of "<t>.<payload>" against any v1 value, within TOLERANCE seconds.
	 * Pure function, covered by tests/stripe-selfcheck.php.
	 */
	public static function verify_signature( string $payload, string $header, string $secret, int $now ): bool {
		$t  = 0;
		$v1 = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$t = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$v1[] = $kv[1];
			}
		}
		if ( $t <= 0 || ! $v1 || abs( $now - $t ) > self::TOLERANCE ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		foreach ( $v1 as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/** Our donation for a Session, only if the Session id is the one we created for it (shared Stripe accounts, other plugins) in the same mode. */
	private function donation_for_session( array $session, string $mode ): ?object {
		$id       = (int) ( $session['metadata']['donation_id'] ?? 0 );
		$donation = $id ? Donation::find( $id ) : null;
		if ( ! $donation || 'stripe' !== $donation->gateway || $donation->mode !== $mode || (string) ( $session['id'] ?? '' ) !== (string) $donation->gateway_reference ) {
			return null;
		}
		return $donation;
	}

	private function complete_from_session( object $donation, array $session ): void {
		if ( (string) ( $session['id'] ?? '' ) !== (string) $donation->gateway_reference || 'paid' !== ( $session['payment_status'] ?? '' ) ) {
			return;
		}
		$currency = strtoupper( (string) ( $session['currency'] ?? '' ) );
		$txn      = $session['payment_intent'] ?? '';
		$txn      = is_array( $txn ) ? (string) ( $txn['id'] ?? '' ) : (string) $txn;
		PaymentCompleter::complete(
			(int) $donation->id,
			'' !== $txn ? $txn : (string) $session['id'],
			Money::from_minor( (int) ( $session['amount_total'] ?? 0 ), $currency ),
			$currency
		);
	}

	private function donation_id_for_txn( string $txn, string $mode ): int {
		global $wpdb;
		if ( '' === $txn ) {
			return 0;
		}
		$t = Donation::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE gateway = 'stripe' AND mode = %s AND transaction_id = %s", $mode, $txn ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Calls the Stripe REST API (form-encoded, as Stripe expects).
	 *
	 * @param string $key Secret key; default the one of the current mode.
	 * @return array|\WP_Error Decoded JSON on 2xx.
	 */
	private function api( string $method, string $path, array $body = array(), string $idempotency_key = '', string $key = '' ) {
		$headers = array(
			'Authorization'  => 'Bearer ' . ( '' !== $key ? $key : $this->secret_key() ),
			'Stripe-Version' => self::API_VERSION,
		);
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$res  = wp_remote_request(
			self::API . $path,
			array(
				'method'  => $method,
				'timeout' => 30,
				'headers' => $headers,
				'body'    => $body ? http_build_query( $body, '', '&' ) : null,
			)
		);
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code > 299 || ! is_array( $data ) ) {
			$error = is_wp_error( $res ) ? $res->get_error_message() : (string) ( $data['error']['message'] ?? 'HTTP ' . $code );
			Logger::log( 'error', 'stripe', 'Stripe API error: ' . $error, array( 'path' => $method . ' ' . strtok( $path, '/' ) ) );
			return new \WP_Error( 'jddn_stripe_api', $error );
		}
		return $data;
	}
}
