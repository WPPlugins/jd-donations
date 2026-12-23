<?php
/**
 * Payment gateway contract. Built-in and add-on gateways extend this.
 *
 * Never trust the browser: confirm payments via the gateway API or a verified
 * webhook, then call PaymentCompleter::complete() with what the gateway reports.
 *
 * @package JDDonations
 */

namespace JDDonations\Gateways;

defined( 'ABSPATH' ) || exit;

abstract class Gateway {

	abstract public function id(): string;

	abstract public function title(): string;

	/** One line for the gateways list in admin. */
	public function description(): string {
		return '';
	}

	/**
	 * Settings fields for a gateway fee (fixed + percent), as in Joom Donation's
	 * payment_fee_amount / payment_fee_percent. Add them to settings_fields() to enable fees.
	 */
	protected function fee_fields(): array {
		$id = $this->id();
		return array(
			"{$id}_fee_fixed"   => array(
				'type'  => 'decimal',
				'label' => __( 'Payment fee (fixed amount)', 'jd-donations' ),
				'desc'  => __( 'Added to each donation paid with this method, in the site currency. 0 = none.', 'jd-donations' ),
			),
			"{$id}_fee_percent" => array(
				'type'  => 'decimal',
				'label' => __( 'Payment fee (%)', 'jd-donations' ),
				'desc'  => __( 'Percentage of the donation amount, e.g. 2.9. Both parts are added together.', 'jd-donations' ),
			),
		);
	}

	/** @return array{fixed:float,percent:float} */
	public function fee_rates(): array {
		return array(
			'fixed'   => max( 0, (float) \JDDonations\Support\Settings::get( $this->id() . '_fee_fixed', 0 ) ),
			'percent' => max( 0, (float) \JDDonations\Support\Settings::get( $this->id() . '_fee_percent', 0 ) ),
		);
	}

	/** Fee for a donation amount, rounded to the currency's minor unit. form.js mirrors this formula. */
	public function fee( string $amount, string $currency ): string {
		$r     = $this->fee_rates();
		// Percent as an integer (4 decimals) so PHP and JS round the exact same product (no 72.4999… vs 72.5).
		$minor = \JDDonations\Support\Money::to_minor( (string) $r['fixed'], $currency )
			+ (int) round( \JDDonations\Support\Money::to_minor( $amount, $currency ) * (int) round( $r['percent'] * 10000 ) / 1000000 );
		return \JDDonations\Support\Money::from_minor( $minor, $currency );
	}

	/** One line for donors under the payment method on the form. */
	public function form_description(): string {
		return '';
	}

	/** @return array<string, array{type:string,label:string}> Setting key => field definition. */
	abstract public function settings_fields(): array;

	/** Enabled keys are present and the currency is supported. */
	abstract public function is_available( string $currency ): bool;

	/**
	 * Starts payment for a pending donation.
	 *
	 * @param object $donation Donation row.
	 * @return array{redirect:string}|\WP_Error
	 */
	abstract public function process( object $donation );

	/**
	 * Donor came back from the gateway (?jddn_return=<id>&key=<donation_key>, plus the gateway's own args).
	 * Confirm server-side, then complete. Never trust the query alone.
	 *
	 * @param object $donation Donation row.
	 * @param array  $query    Sanitized return args only: 'cancel' (bool) plus the fields listed in return_fields(),
	 *                         each a sanitized string ('' when missing). Never the raw $_GET.
	 * @return string URL to send the donor to.
	 */
	public function handle_return( object $donation, array $query ): string {
		return \JDDonations\Frontend\Confirmation::url( $donation );
	}

	/**
	 * Extra query args the gateway's return needs (e.g. a token it appends), as name => regex the value must match.
	 * Values that are not strings or do not match are passed as ''. Treat them as hints to verify with the gateway API.
	 *
	 * @since 1.0.0
	 * @return array<string,string>
	 */
	public function return_fields(): array {
		return array();
	}

	/** Return URL to give the gateway. */
	public static function return_url( object $donation, string $gateway, bool $cancel = false ): string {
		$args = array(
			'jddn_return' => $gateway,
			'key'        => $donation->donation_key,
		);
		if ( $cancel ) {
			$args['cancel'] = 1;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	public function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response( null, 404 );
	}

	/** True when this gateway is using sandbox credentials. Offline-style gateways are always live. */
	public function is_test_mode(): bool {
		return false;
	}

	/** @param string $feature e.g. 'refunds', 'subscriptions'. */
	public function supports( string $feature ): bool {
		return false;
	}
}
