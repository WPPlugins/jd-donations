<?php
/**
 * Plugin settings, stored as one array option.
 *
 * Any setting can be overridden by a constant named JDDN_ + uppercase key,
 * e.g. define( 'JDDN_STRIPE_SECRET_KEY', '...' ) in wp-config.php.
 *
 * @package JDDonations
 */

namespace JDDonations\Support;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'jddn_settings';

	public static function defaults(): array {
		return array(
			'currency'                           => 'USD',
			'currency_position'                  => 'before',
			'decimal_sep'                        => '.',
			'thousand_sep'                       => ',',
			'enabled_gateways'                   => array( 'offline' ),
			'gateway_order'                      => array( 'offline', 'stripe', 'paypal' ),
			'stripe_title'                       => __( 'Credit / debit card', 'jd-donations' ),
			'stripe_test_mode'                   => 1,
			'stripe_secret_key'                  => '',
			'stripe_webhook_secret'              => '',
			'stripe_test_secret_key'             => '',
			'stripe_test_webhook_secret'         => '',
			'stripe_fee_fixed'                   => '0',
			'stripe_fee_percent'                 => '0',
			'paypal_title'                       => __( 'PayPal', 'jd-donations' ),
			'paypal_sandbox'                     => 1,
			'paypal_email'                       => '',
			'paypal_fee_fixed'                   => '0',
			'paypal_fee_percent'                 => '0',
			'fee_donor_choice'                   => 1,
			'default_country'                    => '',
			'offline_title'                      => __( 'Bank transfer / offline', 'jd-donations' ),
			'offline_instructions'               => __( 'Please transfer your donation to our bank account. Use your donation number as the payment reference.', 'jd-donations' ),
			'confirmation_page'                  => 0,
			'campaigns_page'                     => 0,
			'history_page'                       => 0,
			'store_ip'                           => 0,
			'donor_wall_anonymous_amount'        => 1,
			'auto_insert_form'                   => 1,
			'privacy_consent'                    => 1,
			'min_form_seconds'                   => 3,
			'rate_limit'                         => 10,
			'abandon_after_hours'                => 48,
			'delete_data_on_uninstall'           => 0,
			// Emails. Empty subject/body = built-in default, translated per donation language.
			'email_from_name'                    => '',
			'email_from_address'                 => '',
			'admin_email_recipients'             => '',
			'email_donor_receipt_enabled'        => 1,
			'email_donor_receipt_subject'        => '',
			'email_donor_receipt_body'           => '',
			'email_admin_notification_enabled'   => 1,
			'email_admin_notification_subject'   => '',
			'email_admin_notification_body'      => '',
			'email_offline_instructions_enabled' => 1,
			'email_offline_instructions_subject' => '',
			'email_offline_instructions_body'    => '',
		);
	}

	public static function all(): array {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * @param string $key     Setting key.
	 * @param mixed  $default Returned when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$const = 'JDDN_' . strtoupper( $key );
		if ( defined( $const ) ) {
			return constant( $const );
		}
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * @param string $key   Setting key.
	 * @param mixed  $value New value.
	 */
	public static function update( string $key, $value ): void {
		$all         = (array) get_option( self::OPTION, array() );
		$all[ $key ] = $value;
		update_option( self::OPTION, $all );
	}
}
