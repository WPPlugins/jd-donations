<?php
/**
 * Donation form: [jddn_donation_form campaign="ID"] and auto-insert on single campaign pages.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Gateways\Registry;
use JDDonations\Models\Campaign;
use JDDonations\Spam\AntiSpam;
use JDDonations\Support\Countries;
use JDDonations\Support\Currencies;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Form {

	public static function register(): void {
		add_shortcode( 'jddn_donation_form', array( self::class, 'shortcode' ) );
		add_filter( 'the_content', array( self::class, 'append_to_campaign' ) );
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'campaign' => 0 ), $atts, 'jddn_donation_form' );
		$id   = absint( $atts['campaign'] );
		if ( ! $id && Campaign::POST_TYPE === get_post_type() ) {
			$id = (int) get_the_ID();
		}
		return self::render( $id );
	}

	public static function append_to_campaign( string $content ): string {
		if ( Settings::get( 'auto_insert_form' ) && is_singular( Campaign::POST_TYPE ) && in_the_loop() && is_main_query()
			&& ! has_shortcode( $content, 'jddn_donation_form' ) && ! has_block( 'jd-donations/donation-form' ) ) {
			$content = Campaigns::progress( (int) get_the_ID() ) . $content . self::render( (int) get_the_ID() );
		}
		return $content;
	}

	public static function render( int $campaign_id ): string {
		if ( ! $campaign_id || Campaign::POST_TYPE !== get_post_type( $campaign_id ) ) {
			return '';
		}
		if ( ! Campaign::is_open( $campaign_id ) ) {
			return '<p class="jddn-notice">' . esc_html__( 'This campaign is no longer accepting donations.', 'jd-donations' ) . '</p>';
		}
		$currency = (string) Settings::get( 'currency' );
		$gateways = Registry::available( $currency );
		if ( ! $gateways ) {
			return '<p class="jddn-notice">' . esc_html__( 'Donations are not available at the moment.', 'jd-donations' ) . '</p>';
		}

		self::enqueue( $currency );
		$privacy_url = get_privacy_policy_url();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$cancelled = isset( $_GET['jddn_cancelled'] ) ? '<p class="jddn-notice" role="status">' . esc_html__( 'Your payment was cancelled and you have not been charged. You can try again below.', 'jd-donations' ) . '</p>' : '';

		return $cancelled . Template::render(
			'form.php',
			array(
				'campaign_id'     => $campaign_id,
				'amounts'         => (array) Campaign::get( $campaign_id, 'amounts' ),
				'default_amount'  => (string) Campaign::get( $campaign_id, 'default_amount' ),
				'allow_custom'    => (bool) Campaign::get( $campaign_id, 'allow_custom' ),
				'currency'        => $currency,
				'campaign_title'  => get_the_title( $campaign_id ),
				'gateways'        => array_map(
					static fn( $g ) => array(
						'title'       => $g->title(),
						'description' => $g->form_description(),
						'fee'         => $g->fee_rates(),
						'fee_label'   => self::fee_label( $g->fee_rates(), $currency ),
					),
					$gateways
				),
				'fee_choice'      => (bool) Settings::get( 'fee_donor_choice' ),
				'countries'       => Countries::all(),
				'default_country' => (string) Settings::get( 'default_country' ),
				'token'           => AntiSpam::token(),
				'require_consent' => (bool) Settings::get( 'privacy_consent' ),
				'privacy_url'     => $privacy_url,
			)
		);
	}

	/** "2.9% + $0.30", or '' when the gateway charges no fee. */
	private static function fee_label( array $rates, string $currency ): string {
		$parts = array();
		if ( $rates['percent'] > 0 ) {
			$parts[] = rtrim( rtrim( number_format_i18n( $rates['percent'], 2 ), '0' ), '.,' ) . '%';
		}
		if ( $rates['fixed'] > 0 ) {
			$parts[] = Money::format( (string) $rates['fixed'], $currency );
		}
		return implode( ' + ', $parts );
	}

	private static function enqueue( string $currency ): void {
		wp_enqueue_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), \JDDonations\Plugin::asset_version( 'assets/css/form.css' ) );
		if ( wp_script_is( 'jddn-form' ) ) {
			return;
		}
		wp_enqueue_script( 'jddn-form', JDDN_URL . 'assets/js/form.js', array(), \JDDonations\Plugin::asset_version( 'assets/js/form.js' ), array( 'in_footer' => true ) );
		wp_add_inline_script(
			'jddn-form',
			'var jddnForm = ' . wp_json_encode(
				array(
					'restUrl'     => rest_url( 'jddn/v1/donate' ),
					// Only logged-in users need the REST nonce; guest pages are often cached, so guests rely on AntiSpam.
					'nonce'       => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
					'error'       => __( 'Something went wrong. Please try again.', 'jd-donations' ),
					// Mirrors Money::format() so the summary and button show amounts exactly like the server does.
					'money'       => array(
						'symbol'    => Currencies::symbol( $currency ),
						'position'  => (string) Settings::get( 'currency_position' ),
						'decimals'  => Currencies::decimals( $currency ),
						'decimal'   => (string) Settings::get( 'decimal_sep' ),
						'thousands' => (string) Settings::get( 'thousand_sep' ),
					),
					/* translators: %s: amount */
					'button'      => __( 'Donate %s', 'jd-donations' ),
					'buttonEmpty' => __( 'Donate now', 'jd-donations' ),
				)
			) . ';',
			'before'
		);
	}
}
