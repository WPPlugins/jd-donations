<?php
/**
 * Donor wall (like Joom Donation's mod_jd_donors): recent completed donations.
 * [jddn_donor_wall campaign="ID" limit="10" show_amount="1" show_comment="1"] (campaign_id="ID" works too)
 * and the block jd-donations/donor-wall.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class DonorWall {

	const MAX = 100;

	const DEFAULTS = array(
		'campaign'     => 0,
		'campaign_id'  => 0,
		'limit'        => 10,
		'show_amount'  => 1,
		'show_comment' => 1,
	);

	public static function register(): void {
		add_shortcode( 'jddn_donor_wall', array( self::class, 'shortcode' ) );
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		return self::render( shortcode_atts( self::DEFAULTS, $atts, 'jddn_donor_wall' ) );
	}

	/** Block attributes (camelCase, from block.json) to renderer args. */
	public static function render_block( array $attributes ): string {
		return self::render(
			array(
				'campaign'     => $attributes['campaign'] ?? 0,
				'limit'        => $attributes['limit'] ?? 10,
				'show_amount'  => $attributes['showAmount'] ?? 1,
				'show_comment' => $attributes['showComment'] ?? 1,
			)
		);
	}

	/**
	 * @param array $args See DEFAULTS. campaign 0 = the current campaign page, else every campaign.
	 */
	public static function render( array $args ): string {
		global $wpdb;
		$args = array_merge( self::DEFAULTS, $args );
		$id   = absint( $args['campaign'] ? $args['campaign'] : $args['campaign_id'] );
		if ( ! $id && Campaign::POST_TYPE === get_post_type() ) {
			$id = (int) get_the_ID();
		}
		if ( $id && ( Campaign::POST_TYPE !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) ) {
			return '';
		}
		$limit = min( self::MAX, max( 1, absint( $args['limit'] ) ) );
		$t     = Donation::table();
		$where = $wpdb->prepare( 'status = %s AND mode = %s', Donation::COMPLETED, 'live' ) . ( $id ? $wpdb->prepare( ' AND campaign_id = %d', $id ) : '' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built with prepare() above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, campaign_id, first_name, last_name, anonymous, amount, currency, comment, completed_at FROM {$t} WHERE {$where} ORDER BY completed_at DESC, id DESC LIMIT %d", $limit ) );

		$anon_amount = (bool) Settings::get( 'donor_wall_anonymous_amount', 1 );
		$donors      = array();
		foreach ( (array) $rows as $row ) {
			// Donations to a draft or deleted campaign are not shown on the all-campaigns wall.
			if ( ! $id && 'publish' !== get_post_status( (int) $row->campaign_id ) ) {
				continue;
			}
			$anonymous = (bool) $row->anonymous;
			$name      = $anonymous ? __( 'Anonymous', 'jd-donations' ) : trim( $row->first_name . ' ' . $row->last_name );
			$donors[]  = array(
				'name'     => '' !== $name ? $name : __( 'Anonymous', 'jd-donations' ),
				'initials' => $anonymous ? '?' : self::initials( (string) $row->first_name, (string) $row->last_name ),
				'amount'   => $args['show_amount'] && ( ! $anonymous || $anon_amount ) ? Money::format( (string) $row->amount, (string) $row->currency ) : '',
				'comment'  => $args['show_comment'] ? (string) $row->comment : '',
				'campaign' => $id ? '' : get_the_title( (int) $row->campaign_id ),
				'url'      => $id ? '' : (string) get_permalink( (int) $row->campaign_id ),
				'date'     => (string) $row->completed_at,
				/* translators: %s: time span such as "2 days" */
				'ago'      => sprintf( __( '%s ago', 'jd-donations' ), human_time_diff( (int) strtotime( $row->completed_at . ' UTC' ) ) ),
			);
		}

		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		return Template::render( 'donor-wall.php', array( 'donors' => $donors ) );
	}

	private static function initials( string $first, string $last ): string {
		$s = mb_substr( trim( $first ), 0, 1 ) . mb_substr( trim( $last ), 0, 1 );
		return '' !== $s ? mb_strtoupper( $s ) : '?';
	}
}
