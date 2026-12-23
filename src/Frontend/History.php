<?php
/**
 * [jddn_donation_history] — the logged-in user's donations.
 *
 * Lists donations made while logged in to this account, plus donations whose donor
 * profile uses the account's own email (WordPress confirms that address on sign-up
 * and on every change), so guest donations made before registering show up too.
 * An email typed into the form never grants access to other people's donations.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Models\Donation;
use JDDonations\Models\Donor;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class History {

	const PER_PAGE = 20;

	public static function register(): void {
		add_shortcode( 'jddn_donation_history', array( self::class, 'shortcode' ) );
	}

	public static function shortcode(): string {
		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		if ( ! is_user_logged_in() ) {
			return '<div class="jddn-history alignwide"><div class="jddn-history-empty"><p>' . esc_html__( 'Please log in to see your donations.', 'jd-donations' ) . '</p>'
				. '<a class="jddn-btn" href="' . esc_url( wp_login_url( (string) get_permalink() ) ) . '">' . esc_html__( 'Log in', 'jd-donations' ) . '</a></div></div>';
		}
		global $wpdb;
		$user  = wp_get_current_user();
		$d     = Donation::table();
		$r     = Donor::table();
		$page  = max( 1, absint( $_GET['jddn_page'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Failed, cancelled and abandoned attempts are noise for donors; they stay visible to admins.
		$m     = $wpdb->prefix . 'jddn_donationmeta';
		$where = $wpdb->prepare(
			"(r.email = %s OR d.id IN (SELECT m.jddn_donation_id FROM {$m} m WHERE m.meta_key = %s AND m.meta_value = %s)) AND d.status IN (%s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
			$user->user_email,
			Donation::USER_META,
			(string) $user->ID,
			Donation::COMPLETED,
			Donation::PENDING,
			Donation::REFUNDED
		);

		$status = sanitize_key( wp_unslash( $_GET['jddn_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $status, array( Donation::COMPLETED, Donation::PENDING, Donation::REFUNDED ), true ) ) {
			$status = '';
		}
		$filter = $status ? $wpdb->prepare( ' AND d.status = %s', $status ) : '';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names, $where and $filter are built safely above.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT d.* FROM {$d} d INNER JOIN {$r} r ON r.id = d.donor_id WHERE {$where}{$filter} ORDER BY d.created_at DESC, d.id DESC LIMIT %d OFFSET %d", self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE )
		);
		// One pass for the tab counts and the stat tiles; "live" figures exclude test-mode donations.
		$live = "d.status = %s AND d.mode = 'live'";
		$s    = $wpdb->get_row(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- three more %s come from {$live}.
				"SELECT COUNT(*) AS n, COALESCE(SUM(d.status = %s), 0) AS completed, COALESCE(SUM(d.status = %s), 0) AS pending, COALESCE(SUM(d.status = %s), 0) AS refunded,
				COALESCE(SUM(CASE WHEN {$live} AND d.currency = %s THEN d.amount + d.fee_amount END), 0) AS total,
				COALESCE(SUM({$live}), 0) AS live_completed,
				COUNT(DISTINCT CASE WHEN {$live} THEN d.campaign_id END) AS campaigns
				FROM {$d} d INNER JOIN {$r} r ON r.id = d.donor_id WHERE {$where}",
				Donation::COMPLETED,
				Donation::PENDING,
				Donation::REFUNDED,
				Donation::COMPLETED,
				(string) Settings::get( 'currency' ),
				Donation::COMPLETED,
				Donation::COMPLETED
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$counts = array(
			''                  => (int) $s->n,
			Donation::COMPLETED => (int) $s->completed,
			Donation::PENDING   => (int) $s->pending,
			Donation::REFUNDED  => (int) $s->refunded,
		);
		$count  = $counts[ $status ];

		return Template::render(
			'history.php',
			array(
				'donations' => $rows,
				'total'     => Money::format( (string) $s->total, (string) Settings::get( 'currency' ) ),
				'count'     => $count,
				'page'      => $page,
				'pages'     => (int) ceil( $count / self::PER_PAGE ),
				'status'    => $status,
				'counts'    => $counts,
				'completed' => (int) $s->live_completed,
				'campaigns' => (int) $s->campaigns,
			)
		);
	}
}
