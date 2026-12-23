<?php
/**
 * Sends donation emails, logs every send to jddn_email_log and suppresses duplicates.
 * Ported from Joom Donation DonationHelper::sendEmails() / logEmails() / isEmailAlreadySent().
 *
 * Subject/body settings left empty mean "use the built-in default", which is translated
 * in the donation's language at send time.
 *
 * @package JDDonations
 */

namespace JDDonations\Emails;

use JDDonations\Frontend\Template;
use JDDonations\Support\Logger;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Mailer {

	/** @return array<string, array{to:string,subject:string,body:string}> */
	public static function types(): array {
		$types = array(
			'donor_receipt'        => array(
				'to'      => 'donor',
				'subject' => __( 'Thank you for your donation to {campaign_title}', 'jd-donations' ),
				'body'    => __( '<p>Dear {donor_first_name},</p><p>Thank you for your generous donation of <strong>{amount}</strong> to <strong>{campaign_title}</strong>.</p><p>Donation number: {donation_id}<br>Date: {donation_date}<br>Payment method: {payment_method}</p><p>With gratitude,<br>{site_name}</p>', 'jd-donations' ),
			),
			'admin_notification'   => array(
				'to'      => 'admin',
				'subject' => __( 'New donation: {amount} to {campaign_title}', 'jd-donations' ),
				'body'    => __( '<p>A new donation has been received.</p><p>Donor: {donor_name} ({donor_email})<br>Amount: {amount}<br>Campaign: {campaign_title}<br>Payment method: {payment_method}<br>Transaction ID: {transaction_id}<br>Donation number: {donation_id}</p><p>Comment: {donation_comment}</p><p><a href="{admin_donation_url}">View donation</a></p>', 'jd-donations' ),
			),
			'offline_instructions' => array(
				'to'      => 'donor',
				'subject' => __( 'How to complete your donation to {campaign_title}', 'jd-donations' ),
				'body'    => __( '<p>Dear {donor_first_name},</p><p>Thank you for pledging <strong>{amount}</strong> to <strong>{campaign_title}</strong>. Please complete your donation as follows:</p>{offline_instructions}<p>Please use your donation number <strong>{donation_id}</strong> as the payment reference. We will email you a receipt as soon as we receive it.</p><p>{site_name}</p>', 'jd-donations' ),
			),
		);

		/**
		 * Filters email types. Add-ons register their own here.
		 *
		 * @since 1.0.0
		 */
		return (array) apply_filters( 'jddn_email_types', $types );
	}

	public static function on_completed( object $d ): void {
		self::send( 'donor_receipt', $d );
		self::send( 'admin_notification', $d );
	}

	public static function on_created( object $d ): void {
		if ( 'offline' === $d->gateway ) {
			self::send( 'offline_instructions', $d );
		}
	}

	/**
	 * @param bool $force Admin resend: ignores the enabled flag and duplicate suppression.
	 * @return bool True if at least one email was sent.
	 */
	public static function send( string $type, object $d, bool $force = false ): bool {
		if ( ! $force && ! Settings::get( "email_{$type}_enabled", 1 ) ) {
			return false;
		}

		$to_donor = 'admin' !== ( self::types()[ $type ]['to'] ?? '' );
		// Donor emails go out in the language the donor used; admin emails stay in the site language.
		$switched = $to_donor && $d->language && switch_to_locale( $d->language );

		try {
			$types = self::types(); // Rebuilt after switching so defaults are translated.
			if ( ! isset( $types[ $type ] ) ) {
				return false;
			}
			$subject = Tags::replace( (string) ( Settings::get( "email_{$type}_subject" ) ?: $types[ $type ]['subject'] ), $d, false );
			$body    = Tags::replace( (string) ( Settings::get( "email_{$type}_body" ) ?: $types[ $type ]['body'] ), $d, true );
			$html    = Template::render(
				'emails/wrapper.php',
				array(
					'subject' => $subject,
					'content' => wpautop( $body ),
				)
			);

			/**
			 * Filters the final email HTML.
			 *
			 * @since 1.0.0
			 */
			$html = (string) apply_filters( 'jddn_email_content', $html, $type, $d );

			$sent = false;
			foreach ( $to_donor ? array( $d->email ) : self::admin_recipients() as $recipient ) {
				if ( ! $force && self::already_sent( (int) $d->id, $type, $recipient ) ) {
					self::log( $d, $type, $recipient, $subject, 'skipped' );
					continue;
				}
				$error   = '';
				$catcher = static function ( \WP_Error $e ) use ( &$error ) {
					$error = $e->get_error_message();
				};
				add_action( 'wp_mail_failed', $catcher );
				$ok = wp_mail( $recipient, $subject, $html, self::headers() );
				remove_action( 'wp_mail_failed', $catcher );

				self::log( $d, $type, $recipient, $subject, $ok ? 'sent' : 'failed', $error );
				$sent = $sent || $ok;
			}
			return $sent;
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/** @return string[] */
	private static function admin_recipients(): array {
		$list = (string) Settings::get( 'admin_email_recipients' ) ?: (string) get_option( 'admin_email' );
		return array_values( array_filter( array_map( 'sanitize_email', explode( ',', $list ) ), 'is_email' ) );
	}

	private static function headers(): array {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$address = sanitize_email( (string) Settings::get( 'email_from_address' ) );
		// Empty = leave From to WordPress / the site's SMTP plugin (best deliverability by default).
		if ( is_email( $address ) ) {
			$name      = str_replace( array( "\r", "\n", '"' ), '', (string) Settings::get( 'email_from_name' ) ?: get_bloginfo( 'name' ) );
			$headers[] = sprintf( 'From: "%s" <%s>', $name, $address );
		}
		return $headers;
	}

	private static function already_sent( int $donation_id, string $type, string $recipient ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->prefix}jddn_email_log WHERE donation_id = %d AND email_type = %s AND recipient = %s AND status = 'sent' LIMIT 1",
				$donation_id,
				$type,
				$recipient
			)
		);
	}

	private static function log( object $d, string $type, string $recipient, string $subject, string $status, string $error = '' ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'jddn_email_log',
			array(
				'donation_id' => (int) $d->id,
				'email_type'  => $type,
				'recipient'   => $recipient,
				'subject'     => mb_substr( $subject, 0, 255 ),
				'status'      => $status,
				'error'       => '' === $error ? null : $error,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( 'failed' === $status ) {
			Logger::log( 'error', 'email', sprintf( 'Email "%s" to %s failed: %s', $type, $recipient, $error ), array(), (int) $d->id );
		}
	}
}
