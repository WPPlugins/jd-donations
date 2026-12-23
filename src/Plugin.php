<?php
/**
 * Wires every module to WordPress hooks. Single entry point.
 *
 * @package JDDonations
 */

namespace JDDonations;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Asset ?ver= that changes whenever the file changes, so browsers never keep stale JS/CSS after an update. */
	public static function asset_version( string $relative ): string {
		$mtime = @filemtime( JDDN_DIR . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- missing file falls back to the plugin version.
		return $mtime ? JDDN_VERSION . '.' . $mtime : JDDN_VERSION;
	}

	public static function boot(): void {
		global $wpdb;
		// Lets core add_metadata()/get_metadata() work with meta type 'jddn_donation'.
		$wpdb->jddn_donationmeta = $wpdb->prefix . 'jddn_donationmeta';

		add_action( 'plugins_loaded', array( Install\Upgrader::class, 'maybe_upgrade' ) );
		add_action( 'init', array( Models\Campaign::class, 'register' ) );
		add_action( 'init', array( Frontend\Confirmation::class, 'register' ) );
		add_action( 'init', array( Frontend\Form::class, 'register' ) );
		add_action( 'init', array( Frontend\Campaigns::class, 'register' ) );
		add_action( 'init', array( Frontend\History::class, 'register' ) );
		add_action( 'init', array( Frontend\Thermometer::class, 'register' ) );
		add_action( 'init', array( Frontend\DonorWall::class, 'register' ) );
		add_action( 'init', array( Frontend\Blocks::class, 'register' ) );
		Privacy\Exporter::register();
		Privacy\Eraser::register();
		add_action( 'widgets_init', array( Frontend\Thermometer::class, 'register_widget' ) );
		add_action( 'template_redirect', array( Frontend\GatewayReturn::class, 'handle' ), 1 );
		add_action( 'rest_api_init', array( Rest\DonateController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\WebhookController::class, 'register' ) );
		add_action( 'admin_post_' . Admin\GatewaysPage::ACTION, array( Admin\GatewaysPage::class, 'handle_action' ) );
		// Priority 9: the top-level page must exist before core attaches the Campaigns CPT submenu, so Dashboard stays first.
		add_action( 'admin_menu', array( Admin\Menu::class, 'register' ), 9 );
		add_action( 'update_option_' . Support\Settings::OPTION, array( Models\Campaign::class, 'on_settings_updated' ), 10, 2 );
		add_action( 'admin_init', array( Admin\SettingsPage::class, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( Admin\Menu::class, 'enqueue' ) );
		add_action( 'admin_init', array( Admin\Donations::class, 'handle_bulk' ) );
		add_action( 'admin_post_' . Admin\Donations::ACTION, array( Admin\Donations::class, 'handle_action' ) );
		add_action( 'admin_post_' . Admin\Donations::SAVE, array( Admin\Donations::class, 'handle_save' ) );
		add_action( 'admin_post_' . Admin\Donations::EXPORT, array( Admin\Donations::class, 'handle_export' ) );
		add_action( 'admin_post_' . Admin\Migrate::CONNECT, array( Admin\Migrate::class, 'handle_connect' ) );
		add_action( 'admin_post_' . Admin\Migrate::CANCEL, array( Admin\Migrate::class, 'handle_cancel' ) );
		add_action( 'wp_ajax_' . Admin\Migrate::STEP, array( Admin\Migrate::class, 'ajax_step' ) );
		add_action( 'jddn_donation_created', array( Emails\Mailer::class, 'on_created' ) );
		add_action( 'jddn_donation_completed', array( Emails\Mailer::class, 'on_completed' ) );
		Admin\CampaignMetaBox::register();
		add_action( Support\Cron::HOOK, array( Support\Cron::class, 'run' ) );

		add_action(
			'plugins_loaded',
			static function () {
				/**
				 * Fires once JD Donations is loaded. Add-ons hook in here.
				 *
				 * @since 1.0.0
				 */
				do_action( 'jddn_loaded' );
			},
			20
		);
	}
}
