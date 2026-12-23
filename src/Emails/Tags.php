<?php
/**
 * {tag} replacement for email subjects and bodies.
 * Ported from Joom Donation DonationHelper::buildReplaceTags() (uses {tag}, not [TAG], to avoid shortcode confusion).
 *
 * @package JDDonations
 */

namespace JDDonations\Emails;

use JDDonations\Admin\Donations;
use JDDonations\Gateways\Registry;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Countries;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Tags {

	/** Tags whose value is admin-authored HTML, not donor input. */
	const HTML_TAGS = array( 'offline_instructions' );

	/** @return array<string,string> tag => raw (unescaped) value */
	public static function values( object $d ): array {
		$gateway = Registry::get( $d->gateway );
		$date    = $d->completed_at ?: $d->created_at;
		$tags    = array(
			'donor_first_name'     => $d->first_name,
			'donor_last_name'      => $d->last_name,
			'donor_name'           => trim( $d->first_name . ' ' . $d->last_name ),
			'donor_email'          => $d->email,
			'amount'               => Money::format( (string) ( (float) $d->amount + (float) $d->fee_amount ), $d->currency ),
			'currency'             => $d->currency,
			// Raw title: get_the_title() is already entity-encoded and would be double-escaped.
			'campaign_title'       => (string) get_post_field( 'post_title', (int) $d->campaign_id, 'raw' ),
			'campaign_url'         => (string) get_permalink( (int) $d->campaign_id ),
			'donation_id'          => (string) $d->id,
			'donation_date'        => wp_date( (string) get_option( 'date_format' ), strtotime( $date . ' UTC' ) ),
			'transaction_id'       => (string) $d->transaction_id,
			'payment_method'       => $gateway ? $gateway->title() : $d->gateway,
			'donation_comment'     => (string) $d->comment,
			'offline_instructions' => (string) Settings::get( 'offline_instructions' ),
			'admin_donation_url'   => add_query_arg( array( 'page' => Donations::PAGE, 's' => $d->email ), admin_url( 'admin.php' ) ),
			'site_name'            => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'             => home_url( '/' ),
		);

		$extra            = DonorFields::get( (int) $d->id );
		$extra['country'] = Countries::all()[ $extra['country'] ] ?? $extra['country'];
		$tags             = array_merge( $tags, $extra );

		/**
		 * Filters email tag values. Values are raw text; they are escaped when inserted into HTML.
		 *
		 * @since 1.0.0
		 * @param array  $tags     tag => value.
		 * @param object $donation Donation row.
		 */
		return (array) apply_filters( 'jddn_email_tags', $tags, $d );
	}

	/**
	 * @param bool $html true for HTML bodies (values escaped), false for plain-text subjects.
	 */
	public static function replace( string $text, object $d, bool $html ): string {
		$map = array();
		foreach ( self::values( $d ) as $tag => $value ) {
			$value = (string) $value;
			if ( in_array( $tag, self::HTML_TAGS, true ) ) {
				$value = $html ? wp_kses_post( wpautop( $value ) ) : wp_strip_all_tags( $value );
			} elseif ( $html ) {
				$value = esc_html( $value );
			}
			$map[ '{' . $tag . '}' ] = $value;
		}
		// Unknown tags are removed so donors never see raw {placeholders}.
		return (string) preg_replace( '/\{[a-z0-9_]+\}/', '', strtr( $text, $map ) );
	}
}
