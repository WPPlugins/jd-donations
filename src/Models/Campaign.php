<?php
/**
 * Campaign custom post type and its meta.
 *
 * @package JDDonations
 */

namespace JDDonations\Models;

use JDDonations\Admin\Menu;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Campaign {

	const POST_TYPE = 'jddn_campaign';

	/** Meta key (without _jddn_ prefix) => [type, default]. */
	const META = array(
		'goal'           => array( 'number', 0 ),
		'end_date'       => array( 'string', '' ),
		'amounts'        => array( 'array', array() ),
		'default_amount' => array( 'number', 0 ),
		'allow_custom'   => array( 'boolean', true ),
		'min_amount'     => array( 'number', 0 ),
		'max_amount'     => array( 'number', 0 ),
		'close_on_goal'  => array( 'boolean', false ),
		'raised'         => array( 'number', 0 ),
		'donor_count'    => array( 'integer', 0 ),
	);

	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Campaigns', 'jd-donations' ),
					'singular_name' => __( 'Campaign', 'jd-donations' ),
					'add_new_item'  => __( 'Add New Campaign', 'jd-donations' ),
					'edit_item'     => __( 'Edit Campaign', 'jd-donations' ),
					'all_items'     => __( 'Campaigns', 'jd-donations' ),
					'not_found'     => __( 'No campaigns found.', 'jd-donations' ),
				),
				'public'          => true,
				'show_in_rest'    => true,
				'show_in_menu'    => Menu::SLUG,
				// No CPT archive: the "Campaigns" page with [jddn_campaigns] owns /campaigns/ and shows progress bars.
				'has_archive'     => false,
				'rewrite'         => array( 'slug' => 'campaign' ),
				'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'capability_type' => array( 'jddn_campaign', 'jddn_campaigns' ),
				'map_meta_cap'    => true,
			)
		);

		foreach ( self::META as $key => list( $type, $default ) ) {
			register_post_meta(
				self::POST_TYPE,
				'_jddn_' . $key,
				array(
					'type'          => $type,
					'single'        => true,
					'default'       => $default,
					'show_in_rest'  => false,
					'auth_callback' => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
				)
			);
		}
	}

	/** @return mixed Registered default when unset. */
	public static function get( int $id, string $key ) {
		return get_post_meta( $id, '_jddn_' . $key, true );
	}

	public static function is_open( int $id ): bool {
		if ( 'publish' !== get_post_status( $id ) ) {
			return false;
		}
		$end = (string) self::get( $id, 'end_date' );
		if ( '' !== $end && wp_date( 'Y-m-d' ) > $end ) {
			return false;
		}
		$goal = (float) self::get( $id, 'goal' );
		return ! ( self::get( $id, 'close_on_goal' ) && $goal > 0 && (float) self::get( $id, 'raised' ) >= $goal );
	}

	/** Whole days until the end date in site time (0 = ends today, negative = ended); null without an end date. */
	public static function days_left( int $id ): ?int {
		$end = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) self::get( $id, 'end_date' ), wp_timezone() );
		return $end ? (int) ( new \DateTimeImmutable( 'today', wp_timezone() ) )->diff( $end )->format( '%r%a' ) : null;
	}

	/** Recomputes cached totals from completed live donations in the site currency (other currencies can't be summed in). */
	public static function refresh_cache( int $id ): void {
		global $wpdb;
		$t   = Donation::table();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) AS raised, COUNT(DISTINCT donor_id) AS donors FROM {$t} WHERE campaign_id = %d AND status = %s AND mode = 'live' AND currency = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id,
				Donation::COMPLETED,
				(string) Settings::get( 'currency' )
			)
		);
		update_post_meta( $id, '_jddn_raised', $row ? (float) $row->raised : 0 );
		update_post_meta( $id, '_jddn_donor_count', $row ? (int) $row->donors : 0 );
	}

	/**
	 * Cached totals depend on the site currency: rebuild them all when it changes.
	 *
	 * @param mixed $old Previous jddn_settings value.
	 * @param mixed $new New jddn_settings value.
	 */
	public static function on_settings_updated( $old, $new ): void {
		if ( ( $old['currency'] ?? '' ) === ( $new['currency'] ?? '' ) ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			self::refresh_cache( (int) $id );
		}
	}
}
