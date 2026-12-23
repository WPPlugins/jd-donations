<?php
/**
 * Donation form.
 * Override: yourtheme/jd-donations/form.php — keep field names and the .jddn-form / .jddn-errors /
 * data-jddn-* hooks used by form.js.
 *
 * @package JDDonations
 * @var array $vars See Frontend\Form::render().
 */

use JDDonations\Support\Currencies;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;

$jddn_uid      = 'jddn-' . (int) $vars['campaign_id'] . '-' . wp_rand( 100, 999 );
$jddn_amounts  = $vars['amounts'];
$jddn_default  = (float) $vars['default_amount'];
$jddn_checked  = false;
$jddn_gateways = $vars['gateways'];
$jddn_symbol   = Currencies::symbol( $vars['currency'] );
$jddn_step     = 0;
$jddn_initial  = ''; // Server-rendered total, so the summary is right before form.js runs.
?>
<form class="jddn-form" method="post" novalidate>
	<input type="hidden" name="campaign_id" value="<?php echo esc_attr( (string) $vars['campaign_id'] ); ?>">
	<input type="hidden" name="jddn_token" value="<?php echo esc_attr( $vars['token'] ); ?>">
	<div class="jddn-hp" aria-hidden="true">
		<label for="<?php echo esc_attr( $jddn_uid ); ?>-website">Website</label>
		<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-website" name="jddn_website" value="" tabindex="-1" autocomplete="off">
	</div>

	<fieldset class="jddn-section">
		<legend><span class="jddn-step" aria-hidden="true"><?php echo esc_html( (string) ++$jddn_step ); ?></span><?php esc_html_e( 'Choose an amount', 'jd-donations' ); ?></legend>
		<div class="jddn-amounts">
			<?php
			foreach ( $jddn_amounts as $jddn_i => $jddn_a ) :
				$jddn_is_default = ! $jddn_checked && ( (float) $jddn_a['amount'] === $jddn_default || ( ! $jddn_default && 0 === $jddn_i ) );
				$jddn_checked    = $jddn_checked || $jddn_is_default;
				$jddn_initial    = $jddn_is_default ? Money::format( $jddn_a['amount'], $vars['currency'] ) : $jddn_initial;
				?>
				<label class="jddn-tile">
					<input type="radio" name="amount" value="<?php echo esc_attr( $jddn_a['amount'] ); ?>" <?php checked( $jddn_is_default ); ?>>
					<span class="jddn-tile-value"><?php echo esc_html( Money::format( $jddn_a['amount'], $vars['currency'] ) ); ?></span>
					<?php if ( '' !== $jddn_a['label'] ) : ?>
						<span class="jddn-tile-label"><?php echo esc_html( $jddn_a['label'] ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
			<?php if ( $jddn_amounts && $vars['allow_custom'] ) : ?>
				<label class="jddn-tile">
					<input type="radio" name="amount" value="custom">
					<span class="jddn-tile-value"><?php esc_html_e( 'Other', 'jd-donations' ); ?></span>
				</label>
			<?php endif; ?>
		</div>
		<?php if ( $vars['allow_custom'] || ! $jddn_amounts ) : ?>
			<?php if ( ! $jddn_amounts ) : ?>
				<input type="hidden" name="amount" value="custom">
			<?php endif; ?>
			<?php // With preset amounts, CSS shows this box only while "Other" is selected (works even before JS loads). ?>
			<div class="jddn-custom-amount<?php echo $jddn_amounts ? ' jddn-custom-amount-toggle' : ''; ?>">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-custom"><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Your amount (%s)', 'jd-donations' ), $vars['currency'] ) ); ?></label>
				<div class="jddn-money-input">
					<span aria-hidden="true"><?php echo esc_html( $jddn_symbol ); ?></span>
					<input type="text" inputmode="decimal" id="<?php echo esc_attr( $jddn_uid ); ?>-custom" name="custom_amount" value="<?php echo $jddn_amounts || ! $jddn_default ? '' : esc_attr( (string) $jddn_default ); ?>" autocomplete="off">
				</div>
			</div>
		<?php endif; ?>
	</fieldset>

	<fieldset class="jddn-section">
		<legend><span class="jddn-step" aria-hidden="true"><?php echo esc_html( (string) ++$jddn_step ); ?></span><?php esc_html_e( 'Your details', 'jd-donations' ); ?></legend>
		<div class="jddn-row">
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-first"><?php esc_html_e( 'First name', 'jd-donations' ); ?> <span class="jddn-req" aria-hidden="true">*</span></label>
				<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-first" name="first_name" required aria-required="true" autocomplete="given-name">
			</p>
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-last"><?php esc_html_e( 'Last name', 'jd-donations' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-last" name="last_name" autocomplete="family-name">
			</p>
		</div>
		<p class="jddn-field">
			<label for="<?php echo esc_attr( $jddn_uid ); ?>-email"><?php esc_html_e( 'Email', 'jd-donations' ); ?> <span class="jddn-req" aria-hidden="true">*</span></label>
			<input type="email" id="<?php echo esc_attr( $jddn_uid ); ?>-email" name="email" required aria-required="true" autocomplete="email" aria-describedby="<?php echo esc_attr( $jddn_uid ); ?>-email-hint">
			<span class="jddn-hint" id="<?php echo esc_attr( $jddn_uid ); ?>-email-hint"><?php esc_html_e( 'Your receipt will be sent here.', 'jd-donations' ); ?></span>
		</p>
		<details class="jddn-more">
			<summary><?php esc_html_e( 'Add organization, address or phone (optional)', 'jd-donations' ); ?></summary>
		<p class="jddn-field">
			<label for="<?php echo esc_attr( $jddn_uid ); ?>-org"><?php esc_html_e( 'Organization', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
			<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-org" name="organization" maxlength="191" autocomplete="organization">
		</p>
		<p class="jddn-field">
			<label for="<?php echo esc_attr( $jddn_uid ); ?>-address"><?php esc_html_e( 'Address', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
			<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-address" name="address" maxlength="191" autocomplete="street-address">
		</p>
		<div class="jddn-row">
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-city"><?php esc_html_e( 'City', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
				<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-city" name="city" maxlength="191" autocomplete="address-level2">
			</p>
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-state"><?php esc_html_e( 'State / Province', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
				<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-state" name="state" maxlength="191" autocomplete="address-level1">
			</p>
		</div>
		<div class="jddn-row">
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-postcode"><?php esc_html_e( 'ZIP / Postal code', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
				<input type="text" id="<?php echo esc_attr( $jddn_uid ); ?>-postcode" name="postcode" maxlength="20" autocomplete="postal-code">
			</p>
			<p class="jddn-field">
				<label for="<?php echo esc_attr( $jddn_uid ); ?>-country"><?php esc_html_e( 'Country', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
				<select id="<?php echo esc_attr( $jddn_uid ); ?>-country" name="country" autocomplete="country">
					<option value=""><?php esc_html_e( '— Select —', 'jd-donations' ); ?></option>
					<?php foreach ( $vars['countries'] as $jddn_code => $jddn_name ) : ?>
						<option value="<?php echo esc_attr( $jddn_code ); ?>" <?php selected( $vars['default_country'], $jddn_code ); ?>><?php echo esc_html( $jddn_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		</div>
		<p class="jddn-field">
			<label for="<?php echo esc_attr( $jddn_uid ); ?>-phone"><?php esc_html_e( 'Phone', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
			<input type="tel" id="<?php echo esc_attr( $jddn_uid ); ?>-phone" name="phone" maxlength="50" autocomplete="tel">
		</p>
		</details>
		<p class="jddn-field">
			<label for="<?php echo esc_attr( $jddn_uid ); ?>-comment"><?php esc_html_e( 'Leave a message', 'jd-donations' ); ?> <span class="jddn-optional"><?php esc_html_e( '(optional)', 'jd-donations' ); ?></span></label>
			<textarea id="<?php echo esc_attr( $jddn_uid ); ?>-comment" name="comment" rows="3" maxlength="1000"></textarea>
		</p>
		<label class="jddn-check">
			<input type="checkbox" name="anonymous" value="1">
			<span><?php esc_html_e( 'Don\'t show my name publicly', 'jd-donations' ); ?></span>
		</label>
	</fieldset>

	<fieldset class="jddn-section">
		<legend><span class="jddn-step" aria-hidden="true"><?php echo esc_html( (string) ++$jddn_step ); ?></span><?php esc_html_e( 'Payment method', 'jd-donations' ); ?></legend>
		<div class="jddn-gateways">
			<?php foreach ( array_keys( $jddn_gateways ) as $jddn_i => $jddn_id ) : ?>
				<label class="jddn-gateway">
					<input type="radio" name="gateway" value="<?php echo esc_attr( $jddn_id ); ?>" data-jddn-title="<?php echo esc_attr( $jddn_gateways[ $jddn_id ]['title'] ); ?>" data-jddn-fee-fixed="<?php echo esc_attr( (string) $jddn_gateways[ $jddn_id ]['fee']['fixed'] ); ?>" data-jddn-fee-percent="<?php echo esc_attr( (string) $jddn_gateways[ $jddn_id ]['fee']['percent'] ); ?>" <?php checked( 0 === $jddn_i ); ?>>
					<span class="jddn-gateway-text">
						<span class="jddn-gateway-title"><?php echo esc_html( $jddn_gateways[ $jddn_id ]['title'] ); ?></span>
						<?php if ( '' !== $jddn_gateways[ $jddn_id ]['description'] ) : ?>
							<span class="jddn-hint"><?php echo esc_html( $jddn_gateways[ $jddn_id ]['description'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $jddn_gateways[ $jddn_id ]['fee_label'] ) : ?>
							<span class="jddn-hint">
								<?php
								/* translators: %s: fee, e.g. "2.9% + $0.30" */
								echo esc_html( sprintf( __( 'Payment fee: %s', 'jd-donations' ), $jddn_gateways[ $jddn_id ]['fee_label'] ) );
								?>
							</span>
						<?php endif; ?>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php if ( $vars['fee_choice'] && array_filter( array_column( $jddn_gateways, 'fee_label' ) ) ) : ?>
			<?php // form.js hides this while the selected method has no fee. ?>
			<label class="jddn-check jddn-cover-fee" data-jddn-cover>
				<input type="checkbox" name="cover_fee" value="1">
				<span>
					<?php
					/* translators: %s: fee amount, filled in by script */
					echo wp_kses( sprintf( __( 'Add %s to cover the payment fee, so the campaign receives my full donation.', 'jd-donations' ), '<strong data-jddn-fee-text></strong>' ), array( 'strong' => array( 'data-jddn-fee-text' => true ) ) );
					?>
				</span>
			</label>
		<?php endif; ?>
	</fieldset>

	<div class="jddn-aside"><?php // Right column on wide forms (form.css). ?>
	<section class="jddn-summary" aria-labelledby="<?php echo esc_attr( $jddn_uid ); ?>-summary">
		<h3 id="<?php echo esc_attr( $jddn_uid ); ?>-summary"><?php esc_html_e( 'Donation summary', 'jd-donations' ); ?></h3>
		<dl>
			<div><dt><?php esc_html_e( 'Campaign', 'jd-donations' ); ?></dt><dd><?php echo esc_html( $vars['campaign_title'] ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Payment method', 'jd-donations' ); ?></dt><dd data-jddn-sum-gateway><?php echo esc_html( (string) ( reset( $jddn_gateways )['title'] ?? '' ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'Donation', 'jd-donations' ); ?></dt><dd data-jddn-sum-donation><?php echo esc_html( '' !== $jddn_initial ? $jddn_initial : '—' ); ?></dd></div>
			<div data-jddn-sum-fee-row hidden><dt><?php esc_html_e( 'Payment fee', 'jd-donations' ); ?></dt><dd data-jddn-sum-fee></dd></div>
			<div class="jddn-summary-total"><dt><?php esc_html_e( 'Total', 'jd-donations' ); ?></dt><dd data-jddn-sum-amount aria-live="polite"><?php echo esc_html( '' !== $jddn_initial ? $jddn_initial : '—' ); ?></dd></div>
		</dl>
	</section>

	<?php if ( $vars['require_consent'] ) : ?>
		<label class="jddn-check jddn-consent">
			<input type="checkbox" name="privacy_consent" value="1" required aria-required="true">
			<span>
			<?php
			if ( $vars['privacy_url'] ) {
				printf(
					/* translators: %s: privacy policy link */
					esc_html__( 'I agree to the %s.', 'jd-donations' ),
					'<a href="' . esc_url( $vars['privacy_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'jd-donations' ) . '</a>'
				);
			} else {
				esc_html_e( 'I agree that my data is stored to process this donation.', 'jd-donations' );
			}
			?>
			</span>
		</label>
	<?php endif; ?>

	<div class="jddn-errors" role="alert" aria-live="assertive" tabindex="-1"></div>
	<button type="submit" class="jddn-submit" data-jddn-submit><?php echo esc_html( '' !== $jddn_initial ? sprintf( /* translators: %s: amount */ __( 'Donate %s', 'jd-donations' ), $jddn_initial ) : __( 'Donate now', 'jd-donations' ) ); ?></button>
	<p class="jddn-secure"><?php esc_html_e( 'Your details are only used to process your donation.', 'jd-donations' ); ?></p>
	</div>
</form>
