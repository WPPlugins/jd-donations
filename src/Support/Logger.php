<?php
/**
 * Writes to the jddn_logs table (donation timeline + gateway/webhook log).
 *
 * @package JDDonations
 */

namespace JDDonations\Support;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Logger {

	public static function log( string $level, string $source, string $message, array $context = array(), ?int $donation_id = null ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'jddn_logs',
			array(
				'donation_id' => $donation_id,
				'level'       => $level,
				'source'      => $source,
				'message'     => $message,
				'context'     => $context ? wp_json_encode( self::redact( $context ) ) : null,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/** Never persist secrets or card data, whatever a gateway sends us. */
	private static function redact( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/secret|token|card|password|cvc|cvv|iban/i', $key ) ) {
				$data[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::redact( $value );
			}
		}
		return $data;
	}
}
