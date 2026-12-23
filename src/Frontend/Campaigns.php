<?php
/**
 * Campaign list: [jddn_campaigns number="12" columns="3" orderby="date|raised|title" show="open|all"],
 * plus the progress block shown on single campaign pages.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Models\Campaign;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Campaigns {

	public static function register(): void {
		add_shortcode( 'jddn_campaigns', array( self::class, 'shortcode' ) );
		add_shortcode( 'jddn_campaign_progress', array( self::class, 'progress_shortcode' ) );
	}

	/**
	 * [jddn_campaign_progress campaign="ID"] (campaign_id="ID" works too); no id = the current campaign page.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function progress_shortcode( $atts ): string {
		$atts = shortcode_atts( array(
'campaign'    => 0,
'campaign_id' => 0
), $atts, 'jddn_campaign_progress' );
		$id   = absint( $atts['campaign'] ? $atts['campaign'] : $atts['campaign_id'] );
		if ( ! $id && self::is_campaign( (int) get_the_ID() ) ) {
			$id = (int) get_the_ID();
		}
		return self::is_campaign( $id ) ? self::progress( $id ) : '';
	}

	/** A published jddn_campaign post. */
	public static function is_campaign( int $id ): bool {
		return $id && Campaign::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id );
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'number'  => 12,
				'columns' => 3,
				'orderby' => 'date',
				'show'    => 'open',
			),
			$atts,
			'jddn_campaigns'
		);
		$args = array(
			'post_type'   => Campaign::POST_TYPE,
			'post_status' => 'publish',
			// shortcut: closed campaigns are filtered in PHP, so all ids are fetched; paginate with a meta query if sites have thousands.
			'numberposts' => -1,
			'fields'      => 'ids',
			'orderby'     => 'title' === $atts['orderby'] ? 'title' : 'date',
			'order'       => 'title' === $atts['orderby'] ? 'ASC' : 'DESC',
		);
		if ( 'raised' === $atts['orderby'] ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				'raised'   => array(
					'key'     => '_jddn_raised',
					'compare' => 'EXISTS',
					'type'    => 'DECIMAL(19,4)',
				),
				array(
					'key'     => '_jddn_raised',
					'compare' => 'NOT EXISTS',
				),
			);
			$args['orderby']    = array(
'raised' => 'DESC',
'date'   => 'DESC'
);
		}
		$ids = get_posts( $args );
		if ( 'all' !== $atts['show'] ) {
			$ids = array_filter( $ids, static fn( $id ) => Campaign::is_open( (int) $id ) );
		}
		$ids = array_slice( array_values( $ids ), 0, max( 1, absint( $atts['number'] ) ) );

		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		return Template::render(
			'campaigns.php',
			array(
				'campaigns' => array_map( array( self::class, 'data' ), $ids ),
				'columns'   => min( 4, max( 1, absint( $atts['columns'] ) ) ),
			)
		);
	}

	/** Display data for one campaign, all values ready to escape and print. */
	public static function data( int $id ): array {
		$currency = (string) Settings::get( 'currency' );
		$raised   = (float) Campaign::get( $id, 'raised' );
		$goal     = (float) Campaign::get( $id, 'goal' );
		return array(
			'id'        => $id,
			'title'     => get_the_title( $id ),
			'url'       => (string) get_permalink( $id ),
			// Built without the_content filters: get_the_excerpt() would re-enter Form::append_to_campaign() and loop.
			'excerpt'   => wp_trim_words( has_excerpt( $id ) ? get_post_field( 'post_excerpt', $id ) : strip_shortcodes( excerpt_remove_blocks( get_post_field( 'post_content', $id ) ) ), 25 ),
			'image'     => get_the_post_thumbnail( $id, 'medium_large', array( 'class' => 'jddn-card-image' ) ),
			'raised'    => Money::format( (string) $raised, $currency ),
			'goal'      => $goal > 0 ? Money::format( (string) $goal, $currency ) : '',
			'percent'   => $goal > 0 ? min( 100, (int) floor( $raised / $goal * 100 ) ) : null,
			'donors'    => (int) Campaign::get( $id, 'donor_count' ),
			'days_left' => Campaign::days_left( $id ),
			'open'      => Campaign::is_open( $id ),
		);
	}

	/** Progress block for the top of a single campaign page. */
	public static function progress( int $id ): string {
		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		return Template::render( 'progress.php', array( 'campaign' => self::data( $id ) ) );
	}
}
