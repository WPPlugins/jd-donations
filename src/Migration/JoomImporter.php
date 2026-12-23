<?php
/**
 * Copies campaigns and donations from a Joom Donation (Joomla) database.
 *
 * Re-runnable: every imported row remembers its Joom id (`_jddn_joom_id` post meta /
 * donation meta) and is skipped next time. History is written straight to the tables
 * (Decision: importer exception to "only PaymentCompleter sets status"), so no
 * receipts, emails or hooks fire for old donations.
 *
 * @package JDDonations
 */

namespace JDDonations\Migration;

use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Models\Donor;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Countries;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class JoomImporter {

	const META  = '_jddn_joom_id';
	const BATCH = 200;

	/** @var \mysqli */
	private $db;

	/** @var array<string,string> lower-case Joom country name => ISO2 code. */
	private $countries = array();

	/** @var string Joomla table prefix, e.g. "jos_". */
	private $prefix;

	public function __construct( \mysqli $db, string $prefix ) {
		$this->db     = $db;
		$this->prefix = preg_replace( '/[^A-Za-z0-9_]/', '', $prefix );
	}

	/**
	 * Opens the source database. Never throws or dies.
	 *
	 * @return \mysqli|\WP_Error
	 */
	public static function connect( string $host, string $user, string $pass, string $name ) {
		mysqli_report( MYSQLI_REPORT_OFF ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_report -- reads a separate Joom Donation database, not the WordPress one.
		$port = null;
		if ( preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
			list( , $host, $port ) = $m;
		}
		$db = mysqli_init(); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- separate Joom Donation database; needs a connect timeout wpdb does not offer.
		$db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
		if ( ! @$db->real_connect( $host, $user, $pass, $name, $port ? (int) $port : null ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- error is reported below.
			return new \WP_Error( 'jddn_migrate_connect', sprintf( /* translators: %s: database error */ __( 'Could not connect to the Joom Donation database: %s', 'jd-donations' ), $db->connect_error ) );
		}
		$db->set_charset( 'utf8mb4' );
		return $db;
	}

	private function t( string $table ): string {
		return '`' . $this->prefix . 'jd_' . $table . '`';
	}

	private function rows( string $sql ): array {
		$res = $this->db->query( $sql );
		return $res instanceof \mysqli_result ? $res->fetch_all( MYSQLI_ASSOC ) : array();
	}

	/**
	 * What will be imported, or an error when the tables are missing.
	 *
	 * @return array{campaigns:int,paid:int,unpaid:int,currency:string}|\WP_Error
	 */
	public function preview() {
		foreach ( array( 'campaigns', 'donors' ) as $table ) {
			$res = $this->db->query( 'SELECT 1 FROM ' . $this->t( $table ) . ' LIMIT 1' );
			if ( ! $res ) {
				return new \WP_Error( 'jddn_migrate_tables', sprintf( /* translators: %s: table name */ __( 'Table %s was not found. Check the table prefix.', 'jd-donations' ), $this->prefix . 'jd_' . $table ) );
			}
		}
		$count = $this->rows( 'SELECT SUM(published = 1) AS paid, SUM(published <> 1) AS unpaid FROM ' . $this->t( 'donors' ) )[0] ?? array();
		return array(
			'campaigns' => (int) ( $this->rows( 'SELECT COUNT(*) AS n FROM ' . $this->t( 'campaigns' ) )[0]['n'] ?? 0 ),
			'paid'      => (int) ( $count['paid'] ?? 0 ),
			'unpaid'    => (int) ( $count['unpaid'] ?? 0 ),
			'currency'  => $this->joom_currency(),
		);
	}

	private function joom_currency(): string {
		$row = $this->rows( 'SELECT config_value FROM ' . $this->t( 'configs' ) . " WHERE config_key = 'currency'" );
		return strtoupper( substr( (string) ( $row[0]['config_value'] ?? '' ), 0, 3 ) );
	}

	/** Joom id => WP post id for campaigns imported so far. */
	public static function campaign_map(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_value, post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) );
		return array_map( 'intval', array_column( (array) $rows, 'post_id', 'meta_value' ) );
	}

	/**
	 * Imports every campaign not imported yet.
	 *
	 * @param string $joomla_root Joomla folder on this server ('' = skip images).
	 * @return array{imported:int,skipped:int,images:int}
	 */
	public function import_campaigns( string $joomla_root ): array {
		$map = self::campaign_map();
		$out = array( 'imported' => 0, 'skipped' => 0, 'images' => 0 );
		foreach ( $this->rows( 'SELECT * FROM ' . $this->t( 'campaigns' ) . ' ORDER BY id' ) as $c ) {
			if ( isset( $map[ $c['id'] ] ) ) {
				++$out['skipped'];
				continue;
			}
			$post_id = wp_insert_post(
				array(
					'post_type'    => Campaign::POST_TYPE,
					'post_title'   => wp_strip_all_tags( (string) $c['title'] ),
					'post_name'    => sanitize_title( (string) ( $c['alias'] ?: $c['title'] ) ),
					'post_content' => wp_kses_post( (string) $c['description'] ),
					'post_excerpt' => wp_kses_post( (string) ( $c['short_description'] ?? '' ) ),
					'post_status'  => 1 === (int) $c['published'] ? 'publish' : 'draft',
					'post_date'    => self::valid_date( $c['start_date'] ?? '' ) ? $c['start_date'] : current_time( 'mysql' ),
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				Logger::log( 'error', 'migrate', 'Campaign #' . $c['id'] . ': ' . $post_id->get_error_message() );
				continue;
			}
			update_post_meta( $post_id, self::META, (string) $c['id'] );
			update_post_meta( $post_id, '_jddn_goal', (float) $c['goal'] );
			update_post_meta( $post_id, '_jddn_end_date', self::valid_date( $c['end_date'] ?? '' ) ? substr( $c['end_date'], 0, 10 ) : '' );
			update_post_meta( $post_id, '_jddn_amounts', self::amounts( (string) $c['amounts'], (string) $c['amounts_explanation'] ) );
			update_post_meta( $post_id, '_jddn_allow_custom', ! isset( $c['display_amount_textbox'] ) || (int) $c['display_amount_textbox'] > 0 );
			update_post_meta( $post_id, '_jddn_min_amount', (float) ( $c['min_donation_amount'] ?? 0 ) );
			update_post_meta( $post_id, '_jddn_max_amount', (float) ( $c['max_donation_amount'] ?? 0 ) );
			if ( '' !== $joomla_root && '' !== (string) $c['campaign_photo'] && self::import_image( $post_id, $joomla_root, (string) $c['campaign_photo'] ) ) {
				++$out['images'];
			}
			++$out['imported'];
		}
		return $out;
	}

	/** Joom keeps amounts and their explanations as parallel lines. */
	public static function amounts( string $amounts, string $labels ): array {
		$labels = preg_split( '/\R/', $labels );
		$out    = array();
		foreach ( preg_split( '/\R/', $amounts ) as $i => $line ) {
			$amount = Money::parse( trim( $line ) );
			if ( null !== $amount && (float) $amount > 0 ) {
				$out[] = array(
					'amount' => $amount,
					'label'  => sanitize_text_field( $labels[ $i ] ?? '' ),
				);
			}
		}
		return $out;
	}

	private static function valid_date( string $d ): bool {
		return '' !== $d && 0 !== strpos( $d, '0000' );
	}

	/** Copies a campaign photo from the Joomla folder on this server into the media library. */
	private static function import_image( int $post_id, string $root, string $photo ): bool {
		$base = realpath( $root );
		foreach ( array( $root . '/images/jdonation/' . $photo, $root . '/' . ltrim( $photo, '/' ) ) as $candidate ) {
			$file = realpath( $candidate );
			// Stay inside the Joomla folder and accept images only.
			if ( ! $base || ! $file || 0 !== strpos( $file, $base ) || ! is_file( $file ) || ! wp_check_filetype( $file )['type'] || 0 !== strpos( (string) wp_check_filetype( $file )['type'], 'image/' ) ) {
				continue;
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$tmp = wp_tempnam( basename( $file ) );
			if ( ! $tmp || ! copy( $file, $tmp ) ) {
				return false;
			}
			$id = media_handle_sideload( array( 'name' => basename( $file ), 'tmp_name' => $tmp ), $post_id );
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				Logger::log( 'warning', 'migrate', 'Image for campaign #' . $post_id . ': ' . $id->get_error_message() );
				return false;
			}
			set_post_thumbnail( $post_id, $id );
			return true;
		}
		return false;
	}

	/**
	 * Imports the next batch of donations with a Joom id above $after_id.
	 *
	 * @return array{imported:int,skipped:int,last_id:int,done:bool}
	 */
	public function import_donations( int $after_id, bool $include_unpaid ): array {
		global $wpdb;
		$where = 'id > ' . $after_id . ( $include_unpaid ? '' : ' AND published = 1' );
		$rows  = $this->rows( 'SELECT * FROM ' . $this->t( 'donors' ) . ' WHERE ' . $where . ' ORDER BY id LIMIT ' . self::BATCH );
		$out   = array( 'imported' => 0, 'skipped' => 0, 'last_id' => $after_id, 'done' => count( $rows ) < self::BATCH );
		if ( ! $rows ) {
			return $out;
		}

		$ids  = array_map( 'intval', array_column( $rows, 'id' ) );
		$meta = $wpdb->jddn_donationmeta;
		$done = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$meta} WHERE meta_key = %s AND meta_value IN (" . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')', array_merge( array( self::META ), array_map( 'strval', $ids ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done = array_flip( $done );
		$map  = self::campaign_map();
		$cur  = $this->joom_currency() ?: (string) Settings::get( 'currency' );
		// Joom stores the country name from its own table; its ISO code there beats matching names.
		$this->countries = array_change_key_case( array_column( $this->rows( 'SELECT name, country_2_code FROM ' . $this->t( 'countries' ) ), 'country_2_code', 'name' ) );

		foreach ( $rows as $r ) {
			$out['last_id'] = (int) $r['id'];
			if ( isset( $done[ $r['id'] ] ) ) {
				++$out['skipped'];
				continue;
			}
			$id = $this->insert_donation( $r, $map, $cur );
			$id ? ++$out['imported'] : ++$out['skipped'];
		}
		return $out;
	}

	private function insert_donation( array $r, array $map, string $currency ): int {
		global $wpdb;
		$email = sanitize_email( (string) $r['email'] );
		if ( ! is_email( $email ) ) {
			Logger::log( 'warning', 'migrate', 'Joom donation #' . $r['id'] . ' skipped: invalid email.' );
			return 0;
		}
		$fields  = array(
			'organization' => $r['organization'] ?? '',
			'address'      => trim( ( $r['address'] ?? '' ) . ' ' . ( $r['address2'] ?? '' ) ),
			'city'         => $r['city'] ?? '',
			'state'        => $r['state'] ?? '',
			'postcode'     => $r['zip'] ?? '',
			'country'      => Countries::code_for( $this->countries[ strtolower( (string) ( $r['country'] ?? '' ) ) ] ?? (string) ( $r['country'] ?? '' ) ),
			'phone'        => $r['phone'] ?? '',
		);
		$fields  = DonorFields::sanitize( $fields );
		$donor   = Donor::find_or_create(
			array(
				'email'      => $email,
				'first_name' => sanitize_text_field( (string) $r['first_name'] ),
				'last_name'  => sanitize_text_field( (string) $r['last_name'] ),
			) + array_intersect_key( $fields, array_flip( Donor::WRITABLE ) )
		);
		$paid    = 1 === (int) $r['published'];
		$gateway = sanitize_key( preg_replace( '/^os_/', '', (string) $r['payment_method'] ) ) ?: 'offline';
		$created = self::utc( (string) $r['created_date'] );
		$subscr  = (string) ( $r['subscr_id'] ?? '' );

		$row = array(
			'donation_key'    => bin2hex( random_bytes( 16 ) ),
			'donor_id'        => $donor,
			'campaign_id'     => $map[ $r['campaign_id'] ] ?? 0,
			// Unpaid Joom rows are mostly abandoned checkouts; offline ones may still be paid.
			'status'          => $paid ? Donation::COMPLETED : ( 'offline' === $gateway ? Donation::PENDING : Donation::ABANDONED ),
			'type'            => 'R' === $r['donation_type'] ? 'subscription' : ( '' !== $subscr ? 'renewal' : 'single' ),
			'subscription_id' => '' !== $subscr ? $subscr : null,
			'amount'          => (string) $r['amount'],
			'fee_amount'      => (string) ( $r['payment_fee'] ?? 0 ),
			'currency'        => strtoupper( substr( (string) ( $r['currency_code'] ?? '' ), 0, 3 ) ) ?: $currency,
			'gateway'         => $gateway,
			'mode'            => 'live',
			// Unpaid rows hold a random placeholder, not a gateway id.
			'transaction_id'  => $paid && '' !== (string) $r['transaction_id'] ? (string) $r['transaction_id'] : null,
			'first_name'      => sanitize_text_field( (string) $r['first_name'] ),
			'last_name'       => sanitize_text_field( (string) $r['last_name'] ),
			'email'           => $email,
			'anonymous'       => (int) ( $r['hide_me'] ?? 0 ) ? 1 : 0,
			'comment'         => sanitize_textarea_field( (string) ( $r['comment'] ?? '' ) ),
			'ip_address'      => ( $r['ip_address'] ?? '' ) ? substr( (string) $r['ip_address'], 0, 45 ) : null,
			'language'        => ( $r['language'] ?? '*' ) && '*' !== $r['language'] ? str_replace( '-', '_', (string) $r['language'] ) : null,
			'created_at'      => $created,
			'completed_at'    => $paid ? ( self::valid_date( (string) ( $r['payment_date'] ?? '' ) ) ? self::utc( (string) $r['payment_date'] ) : $created ) : null,
			'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( ! $donor || ! $wpdb->insert( Donation::table(), $row ) ) {
			// The same gateway transaction twice in Joom (e.g. a re-sent callback) hits our unique key: keep the row, drop the id.
			$row['transaction_id'] = null;
			if ( ! $donor || ! $wpdb->insert( Donation::table(), $row ) ) {
				Logger::log( 'error', 'migrate', 'Joom donation #' . $r['id'] . ' failed: ' . $wpdb->last_error );
				return 0;
			}
		}
		$id = (int) $wpdb->insert_id;
		add_metadata( 'jddn_donation', $id, self::META, (string) $r['id'] );
		DonorFields::save( $id, $fields );
		return $id;
	}

	/** Joom stores local site time; this assumes the Joomla site used the same timezone as WordPress. */
	private static function utc( string $local ): string {
		if ( ! self::valid_date( $local ) ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
		return ( new \DateTimeImmutable( $local, wp_timezone() ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/** Links renewals to their subscription and refreshes campaign totals. */
	public static function finish(): void {
		global $wpdb;
		$t = Donation::table();
		$wpdb->query( "UPDATE {$t} r JOIN {$t} s ON s.subscription_id = r.subscription_id AND s.type = 'subscription' SET r.parent_id = s.id WHERE r.type = 'renewal' AND r.parent_id IS NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( self::campaign_map() as $post_id ) {
			Campaign::refresh_cache( $post_id );
		}
	}
}
