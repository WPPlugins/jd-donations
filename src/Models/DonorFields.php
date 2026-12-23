<?php
/**
 * Optional donor contact fields (Joom Donation core fields), stored as donation meta.
 * Free: always shown, all optional. Pro makes them switchable.
 *
 * @package JDDonations
 */

namespace JDDonations\Models;

use JDDonations\Support\Countries;

defined( 'ABSPATH' ) || exit;

final class DonorFields {

	const KEYS = array( 'organization', 'address', 'city', 'state', 'postcode', 'country', 'phone' );

	/** @return array<string,string> key => label, in form order. */
	public static function labels(): array {
		return array(
			'organization' => __( 'Organization', 'jd-donations' ),
			'address'      => __( 'Address', 'jd-donations' ),
			'city'         => __( 'City', 'jd-donations' ),
			'state'        => __( 'State / Province', 'jd-donations' ),
			'postcode'     => __( 'ZIP / Postal code', 'jd-donations' ),
			'country'      => __( 'Country', 'jd-donations' ),
			'phone'        => __( 'Phone', 'jd-donations' ),
		);
	}

	/** @return array<string,string> key => value ('' when missing). */
	public static function get( int $donation_id ): array {
		$out = array();
		foreach ( self::KEYS as $key ) {
			$out[ $key ] = (string) get_metadata( 'jddn_donation', $donation_id, $key, true );
		}
		return $out;
	}

	public static function save( int $donation_id, array $values ): void {
		foreach ( self::KEYS as $key ) {
			$value = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
			if ( '' === $value ) {
				delete_metadata( 'jddn_donation', $donation_id, $key );
			} else {
				update_metadata( 'jddn_donation', $donation_id, $key, $value );
			}
		}
	}

	/** Sanitized key => value for every key. An unknown country becomes '' (see invalid_country()). */
	public static function sanitize( array $raw ): array {
		$max = array( 'phone' => 50, 'postcode' => 20 );
		$out = array();
		foreach ( self::KEYS as $key ) {
			$out[ $key ] = mb_substr( sanitize_text_field( (string) ( $raw[ $key ] ?? '' ) ), 0, $max[ $key ] ?? 191 );
		}
		$out['country'] = isset( Countries::all()[ strtoupper( $out['country'] ) ] ) ? strtoupper( $out['country'] ) : '';
		return $out;
	}

	/** True when a non-empty country was submitted that is not a known ISO code. */
	public static function invalid_country( array $raw ): bool {
		$c = trim( (string) ( $raw['country'] ?? '' ) );
		return '' !== $c && ! isset( Countries::all()[ strtoupper( $c ) ] );
	}
}
