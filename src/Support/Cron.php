<?php
/**
 * Daily housekeeping: abandon stale online donations, prune old system logs.
 *
 * @package JDDonations
 */

namespace JDDonations\Support;

use JDDonations\Models\Donation;
use JDDonations\Payments\PaymentCompleter;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Cron {

	const HOOK = 'jddn_daily';

	public static function run(): void {
		global $wpdb;
		$t      = Donation::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS * max( 1, (int) Settings::get( 'abandon_after_hours', 48 ) ) );

		// shortcut: only 'offline' is exempt; add a Gateway::supports('manual_completion') check when add-ons ship offline-style gateways.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$t} WHERE status = %s AND gateway <> %s AND created_at < %s LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				Donation::PENDING,
				'offline',
				$cutoff
			)
		);
		foreach ( $ids as $id ) {
			PaymentCompleter::abandon( (int) $id );
		}

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}jddn_logs WHERE donation_id IS NULL AND created_at < %s",
				gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS )
			)
		);
	}
}
