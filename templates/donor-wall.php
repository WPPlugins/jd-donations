<?php
/**
 * Donor wall: recent completed donations.
 * Override: yourtheme/jd-donations/donor-wall.php
 *
 * @package JDDonations
 * @var array $vars {
 *     @type array $donors Each: name, initials, amount ('' = hidden), comment, campaign ('' on a single-campaign wall), url, date (UTC), ago.
 * }
 */

defined( 'ABSPATH' ) || exit;

$jddn_donors = $vars['donors'];
?>
<div class="jddn-donor-wall">
	<?php if ( ! $jddn_donors ) : ?>
		<p class="jddn-donor-empty"><?php esc_html_e( 'Be the first to donate!', 'jd-donations' ); ?></p>
	<?php else : ?>
		<ul class="jddn-donor-list">
			<?php foreach ( $jddn_donors as $jddn_d ) : ?>
				<li class="jddn-donor">
					<span class="jddn-donor-avatar" aria-hidden="true"><?php echo esc_html( $jddn_d['initials'] ); ?></span>
					<div class="jddn-donor-body">
						<p class="jddn-donor-head">
							<strong class="jddn-donor-name"><?php echo esc_html( $jddn_d['name'] ); ?></strong>
							<?php if ( '' !== $jddn_d['amount'] ) : ?>
								<span class="jddn-donor-amount"><?php echo esc_html( $jddn_d['amount'] ); ?></span>
							<?php endif; ?>
						</p>
						<p class="jddn-donor-meta">
							<time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $jddn_d['date'] . ' UTC' ) ) ); ?>"><?php echo esc_html( $jddn_d['ago'] ); ?></time>
							<?php if ( '' !== $jddn_d['campaign'] ) : ?>
								· <a href="<?php echo esc_url( $jddn_d['url'] ); ?>"><?php echo esc_html( $jddn_d['campaign'] ); ?></a>
							<?php endif; ?>
						</p>
						<?php if ( '' !== $jddn_d['comment'] ) : ?>
							<p class="jddn-donor-comment"><?php echo esc_html( $jddn_d['comment'] ); ?></p>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
