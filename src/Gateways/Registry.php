<?php
/**
 * Holds gateway instances. Add-ons register via the jddn_gateways filter.
 *
 * @package JDDonations
 */

namespace JDDonations\Gateways;

use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/** @var Gateway[]|null */
	private static $gateways = null;

	/** @return Gateway[] keyed by id, in the admin-defined order (unknown ids last). */
	public static function all(): array {
		if ( null === self::$gateways ) {
			/**
			 * Filters available gateways: id => Gateway instance.
			 *
			 * @since 1.0.0
			 */
			$gateways = (array) apply_filters(
				'jddn_gateways',
				array(
					'offline' => new Offline(),
					'stripe'  => new StripeCheckout(),
					'paypal'  => new PayPal(),
				)
			);
			$gateways = array_filter( $gateways, static fn( $g ) => $g instanceof Gateway );
			$order    = array_flip( array_values( (array) Settings::get( 'gateway_order', array() ) ) );
			uksort( $gateways, static fn( $a, $b ) => ( $order[ $a ] ?? PHP_INT_MAX ) <=> ( $order[ $b ] ?? PHP_INT_MAX ) );
			self::$gateways = $gateways;
		}
		return self::$gateways;
	}

	/** Forget the cached order after settings change in the same request. */
	public static function reset(): void {
		self::$gateways = null;
	}

	public static function get( string $id ): ?Gateway {
		return self::all()[ $id ] ?? null;
	}

	public static function is_enabled( string $id ): bool {
		return in_array( $id, (array) Settings::get( 'enabled_gateways', array() ), true );
	}

	/** @return Gateway[] Enabled in settings and usable with $currency. */
	public static function available( string $currency ): array {
		return array_filter(
			self::all(),
			static fn( $g, $id ) => self::is_enabled( $id ) && $g->is_available( $currency ),
			ARRAY_FILTER_USE_BOTH
		);
	}
}
