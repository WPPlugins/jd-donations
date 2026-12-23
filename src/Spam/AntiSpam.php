<?php
/**
 * Spam protection that works on fully cached pages (no WP nonce for guests):
 * honeypot field, HMAC-signed render timestamp with a minimum fill time, per-IP rate limit.
 * Ported from Joom Donation DonationControllerDonation::antiSpam().
 *
 * @package JDDonations
 */

namespace JDDonations\Spam;

use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class AntiSpam {

	const HONEYPOT = 'jddn_website';

	public static function token(): string {
		$time = (string) time();
		return $time . '.' . self::sign( $time );
	}

	public static function check( array $params ): ?\WP_Error {
		$rejected = new \WP_Error( 'jddn_spam', __( 'Your submission could not be accepted. Please reload the page and try again.', 'jd-donations' ) );

		if ( ! empty( $params[ self::HONEYPOT ] ) ) {
			return $rejected;
		}

		$parts = explode( '.', (string) ( $params['jddn_token'] ?? '' ), 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( self::sign( $parts[0] ), $parts[1] ) ) {
			return $rejected;
		}
		if ( time() - (int) $parts[0] < (int) Settings::get( 'min_form_seconds', 3 ) ) {
			return new \WP_Error( 'jddn_too_fast', __( 'Please take a moment to complete the form, then submit again.', 'jd-donations' ) );
		}

		// REMOTE_ADDR only: forwarded headers are client-controlled.
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'jddn_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= (int) Settings::get( 'rate_limit', 10 ) ) {
			return new \WP_Error( 'jddn_rate_limited', __( 'Too many attempts. Please wait a few minutes and try again.', 'jd-donations' ) );
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return null;
	}

	private static function sign( string $time ): string {
		return hash_hmac( 'sha256', $time, (string) get_option( 'jddn_form_secret' ) );
	}
}
