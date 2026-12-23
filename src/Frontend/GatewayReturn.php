<?php
/**
 * Donor coming back from an offsite gateway: /?jddn_return=<gateway>&key=<donation_key>[&cancel=1]
 * The gateway confirms server-side and tells us where to send the donor.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Gateways\Registry;
use JDDonations\Models\Donation;

defined( 'ABSPATH' ) || exit;

final class GatewayReturn {

	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the unguessable donation key authorises this, and the gateway API confirms payment.
		$gateway_id = isset( $_GET['jddn_return'] ) && is_string( $_GET['jddn_return'] ) ? sanitize_key( wp_unslash( $_GET['jddn_return'] ) ) : '';
		$key        = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';
		if ( '' === $gateway_id || '' === $key ) {
			return;
		}
		$gateway  = Registry::get( $gateway_id );
		$donation = preg_match( '/^[a-f0-9]{32}$/', $key ) ? Donation::find_by_key( $key ) : null;
		if ( ! $gateway || ! $donation || $donation->gateway !== $gateway->id() ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		// Only known fields cross into the gateway, each type-checked and validated; never the whole query string.
		$query = array( 'cancel' => ! empty( $_GET['cancel'] ) );
		foreach ( $gateway->return_fields() as $name => $pattern ) {
			$value          = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
			$query[ $name ] = '' !== $value && 1 === preg_match( $pattern, $value ) ? $value : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		nocache_headers();
		wp_safe_redirect( $gateway->handle_return( $donation, $query ) );
		exit;
	}
}
