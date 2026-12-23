<?php
/**
 * Donation thermometer cards for [jddn_thermometer], the Donation Thermometer block and widget.
 * Override: yourtheme/jd-donations/thermometer.php — keep the .jddn-therm-* classes and data-* attributes used by thermometer.js.
 *
 * @package JDDonations
 * @var array $vars {
 *     @type array[] $campaigns   See Thermometer::data().
 *     @type bool    $show_title, $show_stats, $show_button
 *     @type string  $color, $color2 Hex colors.
 *     @type array   $format      Money format for the count-up animation.
 * }
 */

use JDDonations\Frontend\Thermometer;

defined( 'ABSPATH' ) || exit;

if ( ! $vars['campaigns'] ) : ?>
	<p class="jddn-notice"><?php esc_html_e( 'There are no campaigns with a goal to show right now.', 'jd-donations' ); ?></p>
	<?php
	return;
endif;

$jddn_h = Thermometer::SEGMENTS * 40;
?>
<div class="jddn-therm-list" data-format="<?php echo esc_attr( (string) wp_json_encode( $vars['format'] ) ); ?>">
	<?php foreach ( $vars['campaigns'] as $jddn_c ) : ?>
		<div class="jddn-therm-card"
			style="<?php echo esc_attr( sprintf( '--accent:%s;--accent-2:%s;--h:%dpx;--seg:%d;--p:%s', $vars['color'], $vars['color2'], $jddn_h, Thermometer::SEGMENTS, $jddn_c['fill'] ) ); ?>"
			data-raised="<?php echo esc_attr( (string) $jddn_c['raw'] ); ?>"
			data-percent="<?php echo esc_attr( (string) $jddn_c['percent'] ); ?>">

			<?php if ( $vars['show_title'] ) : ?>
				<h3 class="jddn-therm-card__title"><a href="<?php echo esc_url( $jddn_c['url'] ); ?>"><?php echo esc_html( $jddn_c['title'] ); ?></a></h3>
			<?php endif; ?>

			<?php if ( $jddn_c['percent'] >= 100 ) : ?>
				<div class="jddn-therm__badge"><?php esc_html_e( 'Goal reached!', 'jd-donations' ); ?></div>
			<?php endif; ?>

			<p class="screen-reader-text">
				<?php
				/* translators: 1: campaign, 2: amount raised, 3: goal, 4: percent */
				echo esc_html( sprintf( __( '%1$s: %2$s raised of %3$s (%4$d%%).', 'jd-donations' ), $jddn_c['title'], $jddn_c['raised'], $jddn_c['goal'], $jddn_c['percent'] ) );
				?>
			</p>

			<div class="jddn-therm__gauge" aria-hidden="true">
				<div class="jddn-therm__scale">
					<?php foreach ( $jddn_c['scale'] as $jddn_i => $jddn_label ) : ?>
						<span style="top:<?php echo (int) ( $jddn_h / Thermometer::SEGMENTS * $jddn_i ); ?>px"><?php echo esc_html( $jddn_label ); ?></span>
					<?php endforeach; ?>
				</div>
				<div class="jddn-therm__thermo">
					<div class="jddn-therm__tube">
						<div class="jddn-therm__fill"></div>
						<div class="jddn-therm__ticks"></div>
					</div>
					<div class="jddn-therm__bulb"></div>
					<div class="jddn-therm__tip"><span data-count="raised"><?php echo esc_html( $jddn_c['raised'] ); ?></span></div>
				</div>
			</div>

			<?php if ( $vars['show_stats'] ) : ?>
				<div class="jddn-therm__stats" aria-hidden="true">
					<div class="jddn-therm__stat">
						<strong data-count="raised"><?php echo esc_html( $jddn_c['raised'] ); ?></strong>
						<small><?php esc_html_e( 'Raised', 'jd-donations' ); ?></small>
					</div>
					<div class="jddn-therm__stat">
						<strong><?php echo esc_html( $jddn_c['goal'] ); ?></strong>
						<small><?php esc_html_e( 'Goal', 'jd-donations' ); ?></small>
					</div>
					<div class="jddn-therm__stat jddn-therm__stat--accent">
						<strong data-count="percent"><?php echo (int) $jddn_c['percent']; ?>%</strong>
						<small><?php esc_html_e( 'Completed', 'jd-donations' ); ?></small>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $vars['show_button'] && $jddn_c['open'] ) : ?>
				<a class="jddn-therm__btn" href="<?php echo esc_url( $jddn_c['url'] ); ?>">
					<?php esc_html_e( 'Donate now', 'jd-donations' ); ?><span class="screen-reader-text"> – <?php echo esc_html( $jddn_c['title'] ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>
