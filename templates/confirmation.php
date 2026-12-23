<?php
/**
 * Thank-you / confirmation page.
 * Override: yourtheme/jd-donations/confirmation.php
 *
 * @package JDDonations
 * @var array $vars { @type object|null $donation @type bool $has_key A donation_key was in the URL. }
 */

use JDDonations\Gateways\Registry;
use JDDonations\Models\Donation;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

$jddn_donation = $vars['donation'];

if ( ! $jddn_donation && ! empty( $vars['has_key'] ) ) : ?>
	<p class="jddn-notice"><?php esc_html_e( 'Donation not found.', 'jd-donations' ); ?></p>
	<?php
	return;
endif;

if ( ! $jddn_donation ) : // Opened directly (menu, bookmark): a generic thank-you instead of an error.
	$jddn_campaigns = (int) Settings::get( 'campaigns_page' );
	?>
	<div class="jddn-confirmation jddn-confirmation--success">
		<div class="jddn-confirmation-head">
			<span class="jddn-confirmation-icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
			</span>
			<h2><?php esc_html_e( 'Thank you for your support!', 'jd-donations' ); ?></h2>
		</div>
		<p><?php esc_html_e( 'After you donate, your receipt appears on this page and is sent to your email address.', 'jd-donations' ); ?></p>
		<?php if ( $jddn_campaigns && get_permalink( $jddn_campaigns ) ) : ?>
			<p class="jddn-confirmation-actions">
				<a class="jddn-btn" href="<?php echo esc_url( get_permalink( $jddn_campaigns ) ); ?>"><?php esc_html_e( 'Browse campaigns', 'jd-donations' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
	<?php
	return;
endif;

$jddn_status  = (string) $jddn_donation->status;
$jddn_offline = Donation::PENDING === $jddn_status && 'offline' === $jddn_donation->gateway;
$jddn_fee     = (float) $jddn_donation->fee_amount;
$jddn_total   = Money::format( (string) ( (float) $jddn_donation->amount + $jddn_fee ), $jddn_donation->currency );
$jddn_name    = trim( (string) $jddn_donation->first_name );
$jddn_labels  = Donation::statuses();
$jddn_gateway = Registry::get( (string) $jddn_donation->gateway );
$jddn_camp    = (int) $jddn_donation->campaign_id;
$jddn_history = (int) Settings::get( 'history_page' );

if ( Donation::COMPLETED === $jddn_status ) {
	$jddn_state = 'success';
	/* translators: %s: donor first name */
	$jddn_title = '' !== $jddn_name ? sprintf( __( 'Thank you, %s!', 'jd-donations' ), $jddn_name ) : __( 'Thank you for your donation!', 'jd-donations' );
} elseif ( $jddn_offline ) {
	$jddn_state = 'pending';
	$jddn_title = __( 'Thank you! Please complete your bank transfer', 'jd-donations' );
} elseif ( Donation::PENDING === $jddn_status ) {
	$jddn_state = 'pending';
	$jddn_title = __( 'Thank you! We are confirming your payment', 'jd-donations' );
} else {
	$jddn_state = 'neutral';
	$jddn_title = __( 'Your donation was not completed', 'jd-donations' );
}
?>
<div class="jddn-confirmation jddn-confirmation--<?php echo esc_attr( $jddn_state ); ?>">
	<div class="jddn-confirmation-head">
		<span class="jddn-confirmation-icon" aria-hidden="true">
			<?php if ( 'success' === $jddn_state ) : ?>
				<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
			<?php elseif ( 'pending' === $jddn_state ) : ?>
				<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
			<?php else : ?>
				<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
			<?php endif; ?>
		</span>
		<h2><?php echo esc_html( $jddn_title ); ?></h2>
		<span class="jddn-badge jddn-badge--<?php echo esc_attr( sanitize_html_class( $jddn_status ) ); ?>"><?php echo esc_html( $jddn_labels[ $jddn_status ] ?? ucfirst( $jddn_status ) ); ?></span>
	</div>

	<?php if ( Donation::COMPLETED === $jddn_status ) : ?>
		<p><?php esc_html_e( 'Your donation has been received. A receipt has been sent to your email address.', 'jd-donations' ); ?></p>
	<?php elseif ( $jddn_offline ) : ?>
		<div class="jddn-offline-instructions">
			<p class="jddn-offline-ref">
				<?php esc_html_e( 'Amount to transfer', 'jd-donations' ); ?>: <strong><?php echo esc_html( $jddn_total ); ?></strong><br>
				<?php esc_html_e( 'Payment reference', 'jd-donations' ); ?>: <strong>#<?php echo esc_html( (string) $jddn_donation->id ); ?></strong>
			</p>
			<?php echo wp_kses_post( wpautop( (string) Settings::get( 'offline_instructions' ) ) ); ?>
		</div>
	<?php elseif ( Donation::PENDING === $jddn_status ) : ?>
		<p><?php esc_html_e( 'We are confirming your payment. You will receive an email as soon as it is complete.', 'jd-donations' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'This donation was not completed. Please contact us if you believe this is an error.', 'jd-donations' ); ?></p>
	<?php endif; ?>

	<dl class="jddn-confirmation-list">
		<div><dt><?php esc_html_e( 'Donation number', 'jd-donations' ); ?></dt><dd>#<?php echo esc_html( (string) $jddn_donation->id ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Date', 'jd-donations' ); ?></dt><dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $jddn_donation->created_at . ' UTC' ) ) ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Campaign', 'jd-donations' ); ?></dt><dd>
			<?php if ( get_permalink( $jddn_camp ) ) : ?>
				<a href="<?php echo esc_url( get_permalink( $jddn_camp ) ); ?>"><?php echo esc_html( get_the_title( $jddn_camp ) ); ?></a>
			<?php else : ?>
				<?php echo esc_html( get_the_title( $jddn_camp ) ); ?>
			<?php endif; ?>
		</dd></div>
		<div><dt><?php esc_html_e( 'Payment method', 'jd-donations' ); ?></dt><dd><?php echo esc_html( $jddn_gateway ? $jddn_gateway->title() : (string) $jddn_donation->gateway ); ?></dd></div>
		<div><dt><?php esc_html_e( 'Donation amount', 'jd-donations' ); ?></dt><dd><?php echo esc_html( Money::format( (string) $jddn_donation->amount, $jddn_donation->currency ) ); ?></dd></div>
		<?php if ( $jddn_fee > 0 ) : ?>
			<div><dt><?php esc_html_e( 'Payment fee', 'jd-donations' ); ?></dt><dd><?php echo esc_html( Money::format( (string) $jddn_fee, $jddn_donation->currency ) ); ?></dd></div>
		<?php endif; ?>
		<div class="jddn-confirmation-total"><dt><?php esc_html_e( 'Total', 'jd-donations' ); ?></dt><dd><?php echo esc_html( $jddn_total ); ?></dd></div>
	</dl>

	<p class="jddn-confirmation-actions">
		<?php if ( get_permalink( $jddn_camp ) ) : ?>
			<a class="jddn-btn" href="<?php echo esc_url( get_permalink( $jddn_camp ) ); ?>"><?php esc_html_e( 'Back to campaign', 'jd-donations' ); ?></a>
		<?php endif; ?>
		<?php if ( $jddn_history && get_permalink( $jddn_history ) ) : ?>
			<a class="jddn-btn jddn-btn--ghost" href="<?php echo esc_url( get_permalink( $jddn_history ) ); ?>"><?php esc_html_e( 'View my donations', 'jd-donations' ); ?></a>
		<?php endif; ?>
	</p>
</div>
