<?php
/**
 * Top-level "JD Donations" admin menu. Campaigns attach via the CPT's show_in_menu.
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

defined( 'ABSPATH' ) || exit;

final class Menu {

	const SLUG = 'jddn';

	/** Hook suffixes returned by add_menu_page()/add_submenu_page(), keyed by page slug (used to scope admin assets). */
	private static $hooks = array();

	public static function register(): void {
		self::$hooks[ self::SLUG ] = add_menu_page(
			__( 'JD Donations', 'jd-donations' ),
			__( 'JD Donations', 'jd-donations' ),
			'manage_jddn_donations',
			self::SLUG,
			array( Dashboard::class, 'render' ),
			'dashicons-heart',
			26
		);
		add_submenu_page(
			self::SLUG,
			__( 'Dashboard', 'jd-donations' ),
			__( 'Dashboard', 'jd-donations' ),
			'manage_jddn_donations',
			self::SLUG,
			array( Dashboard::class, 'render' )
		);
		self::$hooks[ Donations::PAGE ] = add_submenu_page(
			self::SLUG,
			__( 'Donations', 'jd-donations' ),
			__( 'Donations', 'jd-donations' ),
			'manage_jddn_donations',
			Donations::PAGE,
			array( Donations::class, 'render' )
		);
		self::$hooks[ Statistics::PAGE ] = add_submenu_page(
			self::SLUG,
			__( 'Statistics', 'jd-donations' ),
			__( 'Statistics', 'jd-donations' ),
			'manage_jddn_donations',
			Statistics::PAGE,
			array( Statistics::class, 'render' )
		);
		self::$hooks[ GatewaysPage::PAGE ] = add_submenu_page(
			self::SLUG,
			__( 'Payment Gateways', 'jd-donations' ),
			__( 'Payment Gateways', 'jd-donations' ),
			'manage_options',
			GatewaysPage::PAGE,
			array( GatewaysPage::class, 'render' )
		);
		self::$hooks[ Migrate::PAGE ] = add_submenu_page(
			self::SLUG,
			__( 'Migrate from Joom Donation', 'jd-donations' ),
			__( 'Migrate', 'jd-donations' ),
			'manage_options',
			Migrate::PAGE,
			array( Migrate::class, 'render' )
		);
		self::$hooks[ SettingsPage::PAGE ] = add_submenu_page(
			self::SLUG,
			__( 'Settings', 'jd-donations' ),
			__( 'Settings', 'jd-donations' ),
			'manage_options',
			SettingsPage::PAGE,
			array( SettingsPage::class, 'render' )
		);
	}

	/**
	 * Loads each screen's assets on that screen only, matched by the exact hook suffix WordPress returned.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue( string $hook ): void {
		$page = array_search( $hook, self::$hooks, true );
		if ( false === $page ) {
			return;
		}
		if ( self::SLUG === $page || Statistics::PAGE === $page ) {
			wp_enqueue_style( 'jddn-admin', JDDN_URL . 'assets/css/admin.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/admin.css' ) );
		}
		if ( Statistics::PAGE === $page ) {
			wp_enqueue_script( 'jddn-statistics', JDDN_URL . 'assets/js/statistics.js', array(), \JDDonations\Plugin::asset_version( 'assets/js/statistics.js' ), true );
		} elseif ( Donations::PAGE === $page ) {
			wp_enqueue_script( 'jddn-admin', JDDN_URL . 'assets/js/admin.js', array(), \JDDonations\Plugin::asset_version( 'assets/js/admin.js' ), true );
		} elseif ( Migrate::PAGE === $page ) {
			Migrate::enqueue();
		}
	}
}
