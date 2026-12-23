<?php
/**
 * [jddn_confirmation] thank-you page. Looks donations up only by their random key.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Models\Donation;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Confirmation {

	public static function register(): void {
		add_shortcode( 'jddn_confirmation', array( self::class, 'render' ) );
	}

	public static function url( object $donation ): string {
		$page = (int) Settings::get( 'confirmation_page' );
		$base = $page ? get_permalink( $page ) : home_url( '/' );
		return add_query_arg( 'donation_key', $donation->donation_key, $base );
	}

	public static function render(): string {
		$key      = isset( $_GET['donation_key'] ) ? sanitize_key( wp_unslash( $_GET['donation_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, key is the secret.
		$donation = 32 === strlen( $key ) ? Donation::find_by_key( $key ) : null;
		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		return Template::render( 'confirmation.php', array( 'donation' => $donation, 'has_key' => '' !== $key ) );
	}
}
