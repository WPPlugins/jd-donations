<?php
/**
 * Money parsing, formatting and minor-unit conversion.
 * Amounts are decimal strings in major units everywhere else in the plugin.
 *
 * @package JDDonations
 */

namespace JDDonations\Support;

defined( 'ABSPATH' ) || exit;

final class Money {

	/**
	 * Parses user input like "1.000.000,50" into "1000000.50". Returns null if not a positive-or-zero number.
	 *
	 * @param mixed $value Raw input.
	 */
	public static function parse( $value, string $decimal_sep = '.', string $thousand_sep = ',' ): ?string {
		$v = preg_replace( '/[\s\x{00A0}]+/u', '', (string) $value );
		if ( '' !== $thousand_sep && $thousand_sep !== $decimal_sep ) {
			$v = str_replace( $thousand_sep, '', $v );
		}
		if ( '.' !== $decimal_sep ) {
			$v = str_replace( $decimal_sep, '.', $v );
		}
		return preg_match( '/^\d{1,15}(\.\d{1,4})?$/', $v ) ? $v : null;
	}

	/** "10.50" USD -> 1050; "50000" VND -> 50000. */
	public static function to_minor( string $amount, string $currency ): int {
		// shortcut: float math is exact enough below ~9e13 minor units; switch to bcmath if amounts ever exceed that.
		return (int) round( (float) $amount * ( 10 ** Currencies::decimals( $currency ) ) );
	}

	public static function from_minor( int $minor, string $currency ): string {
		$d = Currencies::decimals( $currency );
		return number_format( $minor / ( 10 ** $d ), $d, '.', '' );
	}

	public static function format( string $amount, string $currency ): string {
		$number = number_format(
			(float) $amount,
			Currencies::decimals( $currency ),
			(string) Settings::get( 'decimal_sep', '.' ),
			(string) Settings::get( 'thousand_sep', ',' )
		);
		$symbol = Currencies::symbol( $currency );
		return 'after' === Settings::get( 'currency_position' ) ? $number . ' ' . $symbol : $symbol . $number;
	}
}
