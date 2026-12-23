<?php
/**
 * Supported currencies: code => [symbol, decimals].
 * Decimals follow Stripe's minor-unit rules (zero-decimal currencies have 0).
 *
 * @package JDDonations
 */

namespace JDDonations\Support;

defined( 'ABSPATH' ) || exit;

final class Currencies {

	const LIST = array(
		'USD' => array( '$', 2 ),
		'EUR' => array( '€', 2 ),
		'GBP' => array( '£', 2 ),
		'AUD' => array( 'A$', 2 ),
		'CAD' => array( 'C$', 2 ),
		'NZD' => array( 'NZ$', 2 ),
		'CHF' => array( 'CHF', 2 ),
		'SEK' => array( 'kr', 2 ),
		'NOK' => array( 'kr', 2 ),
		'DKK' => array( 'kr', 2 ),
		'PLN' => array( 'zł', 2 ),
		'CZK' => array( 'Kč', 2 ),
		'HUF' => array( 'Ft', 2 ),
		'RON' => array( 'lei', 2 ),
		'BGN' => array( 'лв', 2 ),
		'TRY' => array( '₺', 2 ),
		'ILS' => array( '₪', 2 ),
		'AED' => array( 'د.إ', 2 ),
		'SAR' => array( '﷼', 2 ),
		'ZAR' => array( 'R', 2 ),
		'NGN' => array( '₦', 2 ),
		'KES' => array( 'KSh', 2 ),
		'GHS' => array( '₵', 2 ),
		'EGP' => array( 'E£', 2 ),
		'INR' => array( '₹', 2 ),
		'PKR' => array( '₨', 2 ),
		'BDT' => array( '৳', 2 ),
		'CNY' => array( '¥', 2 ),
		'HKD' => array( 'HK$', 2 ),
		'TWD' => array( 'NT$', 2 ),
		'SGD' => array( 'S$', 2 ),
		'MYR' => array( 'RM', 2 ),
		'THB' => array( '฿', 2 ),
		'IDR' => array( 'Rp', 2 ),
		'PHP' => array( '₱', 2 ),
		'JPY' => array( '¥', 0 ),
		'KRW' => array( '₩', 0 ),
		'VND' => array( '₫', 0 ),
		'BRL' => array( 'R$', 2 ),
		'MXN' => array( 'MX$', 2 ),
		'ARS' => array( 'AR$', 2 ),
		'CLP' => array( 'CLP$', 0 ),
		'COP' => array( 'COL$', 2 ),
		'PEN' => array( 'S/', 2 ),
		'UAH' => array( '₴', 2 ),
		'UGX' => array( 'USh', 0 ),
		'XAF' => array( 'FCFA', 0 ),
		'XOF' => array( 'CFA', 0 ),
	);

	/** @return array<string, array{0:string,1:int}> */
	public static function all(): array {
		/**
		 * Filters the currency list. Values are [symbol, decimals].
		 *
		 * @since 1.0.0
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'jddn_currencies', self::LIST ) : self::LIST;
	}

	public static function decimals( string $code ): int {
		$all = self::all();
		return isset( $all[ $code ] ) ? (int) $all[ $code ][1] : 2;
	}

	public static function symbol( string $code ): string {
		$all = self::all();
		return isset( $all[ $code ] ) ? (string) $all[ $code ][0] : $code;
	}
}
