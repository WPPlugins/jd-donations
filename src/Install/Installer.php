<?php
/**
 * Activation, deactivation and schema creation.
 *
 * @package JDDonations
 */

namespace JDDonations\Install;

use JDDonations\Models\Campaign;
use JDDonations\Support\Cron;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public static function activate(): void {
		self::install();
		Campaign::register();
		self::add_caps();
		self::create_pages();
		if ( ! wp_next_scheduled( Cron::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Cron::HOOK );
		}
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( Cron::HOOK );
		flush_rewrite_rules();
	}

	/** Idempotent: safe to run on every upgrade. */
	public static function install(): void {
		self::create_tables();
		add_option( Settings::OPTION, Settings::defaults() );
		add_option( 'jddn_form_secret', wp_generate_password( 64, true, true ), '', false );
		update_option( 'jddn_db_version', JDDN_DB_VERSION );
		update_option( 'jddn_version', JDDN_VERSION );
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'jddn_';

		// dbDelta format: one column per line, two spaces after PRIMARY KEY.
		dbDelta(
			"CREATE TABLE {$p}donors (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned DEFAULT NULL,
  email varchar(191) NOT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  phone varchar(50) DEFAULT NULL,
  address varchar(191) DEFAULT NULL,
  city varchar(100) DEFAULT NULL,
  state varchar(100) DEFAULT NULL,
  postcode varchar(20) DEFAULT NULL,
  country char(2) DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY user_id (user_id)
) $c;
CREATE TABLE {$p}donations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  donation_key char(32) NOT NULL,
  donor_id bigint(20) unsigned NOT NULL,
  campaign_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  type varchar(20) NOT NULL DEFAULT 'single',
  parent_id bigint(20) unsigned DEFAULT NULL,
  subscription_id varchar(191) DEFAULT NULL,
  amount decimal(19,4) NOT NULL,
  fee_amount decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL,
  gateway varchar(50) NOT NULL,
  mode varchar(4) NOT NULL DEFAULT 'live',
  gateway_reference varchar(191) DEFAULT NULL,
  transaction_id varchar(191) DEFAULT NULL,
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  anonymous tinyint(1) NOT NULL DEFAULT 0,
  comment text DEFAULT NULL,
  privacy_consent_at datetime DEFAULT NULL,
  ip_address varchar(45) DEFAULT NULL,
  language varchar(20) DEFAULT NULL,
  created_at datetime NOT NULL,
  completed_at datetime DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY donation_key (donation_key),
  UNIQUE KEY gateway_txn (gateway,transaction_id),
  KEY campaign_status (campaign_id,status),
  KEY donor_id (donor_id),
  KEY status_created (status,created_at),
  KEY gateway_reference (gateway_reference),
  KEY subscription_id (subscription_id)
) $c;
CREATE TABLE {$p}donationmeta (
  meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  jddn_donation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  meta_key varchar(255) DEFAULT NULL,
  meta_value longtext,
  PRIMARY KEY  (meta_id),
  KEY jddn_donation_id (jddn_donation_id),
  KEY meta_key (meta_key(191))
) $c;
CREATE TABLE {$p}email_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  donation_id bigint(20) unsigned DEFAULT NULL,
  email_type varchar(50) NOT NULL,
  recipient varchar(191) NOT NULL,
  subject varchar(255) NOT NULL DEFAULT '',
  status varchar(10) NOT NULL,
  error text DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY donation_type (donation_id,email_type)
) $c;
CREATE TABLE {$p}logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  donation_id bigint(20) unsigned DEFAULT NULL,
  level varchar(10) NOT NULL,
  source varchar(50) NOT NULL,
  message text NOT NULL,
  context longtext DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY donation_id (donation_id),
  KEY created_at (created_at)
) $c;"
		);
	}

	private static function add_caps(): void {
		$caps = (array) get_post_type_object( Campaign::POST_TYPE )->cap;
		// Meta caps are mapped by map_meta_cap; only primitive caps belong on roles.
		unset( $caps['edit_post'], $caps['read_post'], $caps['delete_post'], $caps['read'] );
		$caps[] = 'manage_jddn_donations';

		/**
		 * Roles that manage donations and campaigns.
		 *
		 * @since 1.0.0
		 * @param string[] $roles Role names.
		 */
		foreach ( (array) apply_filters( 'jddn_manager_roles', array( 'administrator' ) ) as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( $caps as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/** Creates each plugin page once; a page the admin deleted (not trashed) is recreated on next activation. */
	public static function create_pages(): void {
		$pages = array(
			'confirmation_page' => array( __( 'Thank You for Your Donation', 'jd-donations' ), 'jddn_confirmation' ),
			'campaigns_page'    => array( __( 'Campaigns', 'jd-donations' ), 'jddn_campaigns' ),
			'history_page'      => array( __( 'My Donations', 'jd-donations' ), 'jddn_donation_history' ),
		);
		foreach ( $pages as $setting => list( $title, $shortcode ) ) {
			$id = (int) Settings::get( $setting );
			if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => '<!-- wp:shortcode -->[' . $shortcode . ']<!-- /wp:shortcode -->',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				Settings::update( $setting, (int) $id );
			}
		}
	}
}
