<?php
/**
 * Runs schema/data upgrades when the stored DB version is behind the code.
 *
 * @package JDDonations
 */

namespace JDDonations\Install;

defined( 'ABSPATH' ) || exit;

final class Upgrader {

	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'jddn_db_version' ) >= JDDN_DB_VERSION ) {
			return;
		}
		// dbDelta adds new columns/keys. Data migrations go below, guarded by the old version number.
		Installer::install();
	}
}
