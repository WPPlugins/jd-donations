<?php
/**
 * Donation thermometer (like Joom Donation's mod_jd_thermometer), one renderer behind three entry points:
 * [jddn_thermometer campaigns="1,3" show_title="1" show_stats="1" show_button="1" color="#e63946" color2="#ff8a5b"],
 * the block jd-donations/thermometer and the classic widget ThermometerWidget.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Models\Campaign;
use JDDonations\Plugin;
use JDDonations\Support\Currencies;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Thermometer {

	const SEGMENTS = 5;

	const DEFAULTS = array(
		'campaigns'   => '',
		'show_title'  => 1,
		'show_stats'  => 1,
		'show_button' => 1,
		'color'       => '#e63946',
		'color2'      => '#ff8a5b',
	);

	public static function register(): void {
		wp_register_style( 'jddn-thermometer', JDDN_URL . 'assets/css/thermometer.css', array(), Plugin::asset_version( 'assets/css/thermometer.css' ) );
		wp_register_script( 'jddn-thermometer', JDDN_URL . 'assets/js/thermometer.js', array(), Plugin::asset_version( 'assets/js/thermometer.js' ), true );
		add_shortcode( 'jddn_thermometer', array( self::class, 'shortcode' ) );
		register_block_type( JDDN_DIR . 'blocks/thermometer' );
	}

	public static function register_widget(): void {
		register_widget( ThermometerWidget::class );
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		return self::render( shortcode_atts( self::DEFAULTS, $atts, 'jddn_thermometer' ) );
	}

	/** Block attributes (camelCase, from block.json) to renderer args. */
	public static function render_block( array $attributes ): string {
		return self::render(
			array(
				'campaigns'   => $attributes['campaigns'] ?? array(),
				'show_title'  => $attributes['showTitle'] ?? 1,
				'show_stats'  => $attributes['showStats'] ?? 1,
				'show_button' => $attributes['showButton'] ?? 1,
				'color'       => $attributes['color'] ?? '',
				'color2'      => $attributes['color2'] ?? '',
			)
		);
	}

	/**
	 * @param array $args See DEFAULTS. 'campaigns' is a comma list or an array of ids; empty = every open campaign with a goal.
	 */
	public static function render( array $args ): string {
		$args = array_merge( self::DEFAULTS, $args );
		$ids  = is_array( $args['campaigns'] ) ? $args['campaigns'] : explode( ',', (string) $args['campaigns'] );
		$ids  = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			// shortcut: loads every published campaign id; add a meta query on _jddn_goal if sites have thousands.
			$ids = array_filter(
				get_posts(
					array(
						'post_type'   => Campaign::POST_TYPE,
						'post_status' => 'publish',
						'numberposts' => -1,
						'fields'      => 'ids',
						'orderby'     => 'menu_order date',
						'order'       => 'DESC',
					)
				),
				static fn( $id ) => Campaign::is_open( (int) $id )
			);
		}

		$campaigns = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			// A thermometer needs a goal; drafts and other post types are never shown.
			if ( Campaign::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id ) && (float) Campaign::get( $id, 'goal' ) > 0 ) {
				$campaigns[] = self::data( $id );
			}
		}

		wp_enqueue_style( 'jddn-thermometer' );
		wp_enqueue_script( 'jddn-thermometer' );

		$currency = (string) Settings::get( 'currency' );
		return Template::render(
			'thermometer.php',
			array(
				'campaigns'   => $campaigns,
				'show_title'  => (bool) $args['show_title'],
				'show_stats'  => (bool) $args['show_stats'],
				'show_button' => (bool) $args['show_button'],
				'color'       => sanitize_hex_color( (string) $args['color'] ) ?: self::DEFAULTS['color'],
				'color2'      => sanitize_hex_color( (string) $args['color2'] ) ?: self::DEFAULTS['color2'],
				// Read by thermometer.js to count the amount up in the same format as Money::format().
				'format'      => array(
					'decimals' => 0, // The count-up shows whole units; the last frame restores the exact server text.
					'dec'      => (string) Settings::get( 'decimal_sep', '.' ),
					'thousand' => (string) Settings::get( 'thousand_sep', ',' ),
					'symbol'   => Currencies::symbol( $currency ),
					'after'    => 'after' === Settings::get( 'currency_position' ),
				),
			)
		);
	}

	/** Display data for one campaign with a goal, all values ready to escape and print. */
	public static function data( int $id ): array {
		$currency = (string) Settings::get( 'currency' );
		$raised   = (float) Campaign::get( $id, 'raised' );
		$goal     = (float) Campaign::get( $id, 'goal' );
		$ratio    = $raised / $goal;
		$scale    = array();
		for ( $i = 0; $i < self::SEGMENTS; $i++ ) {
			$scale[] = self::money( $goal - $goal / self::SEGMENTS * $i, $currency );
		}
		return array(
			'id'      => $id,
			'title'   => get_the_title( $id ),
			'url'     => (string) get_permalink( $id ),
			'open'    => Campaign::is_open( $id ),
			'raised'  => self::money( $raised, $currency ),
			'raw'     => $raised,
			'goal'    => self::money( $goal, $currency ),
			'fill'    => min( 1, max( 0, $ratio ) ),
			// Real percent, can pass 100 like Joom Donation's "Completed" box.
			'percent' => (int) floor( $ratio * 100 ),
			'scale'   => $scale,
		);
	}

	/** Money::format() without a zero fraction ("$10,000" not "$10,000.00"), so the small stat boxes don't wrap. */
	public static function money( float $amount, string $currency ): string {
		$text     = Money::format( (string) $amount, $currency );
		$decimals = Currencies::decimals( $currency );
		return $decimals && round( $amount, $decimals ) == round( $amount ) // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float compare of rounded values.
			? str_replace( Settings::get( 'decimal_sep', '.' ) . str_repeat( '0', $decimals ), '', $text )
			: $text;
	}
}
