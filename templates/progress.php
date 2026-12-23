<?php
/**
 * Raised / goal progress for one campaign. Used on campaign cards and single campaign pages.
 * Override: yourtheme/jd-donations/progress.php
 *
 * @package JDDonations
 * @var array $vars { @type array $campaign See Campaigns::data(). }
 */

defined( 'ABSPATH' ) || exit;

$jddn_c = $vars['campaign'];
?>
<div class="jddn-progress-block">
	<p class="jddn-raised">
		<?php if ( $jddn_c['goal'] ) : ?>
			<?php
			/* translators: 1: amount raised, 2: goal */
			echo wp_kses( sprintf( __( '<strong>%1$s</strong> raised of %2$s', 'jd-donations' ), esc_html( $jddn_c['raised'] ), esc_html( $jddn_c['goal'] ) ), array( 'strong' => array() ) );
			?>
		<?php else : ?>
			<?php
			/* translators: %s: amount raised */
			echo wp_kses( sprintf( __( '<strong>%s</strong> raised', 'jd-donations' ), esc_html( $jddn_c['raised'] ) ), array( 'strong' => array() ) );
			?>
		<?php endif; ?>
	</p>
	<?php if ( null !== $jddn_c['percent'] ) : ?>
		<div class="jddn-bar" role="progressbar" aria-valuenow="<?php echo (int) $jddn_c['percent']; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?php esc_attr_e( 'Progress towards goal', 'jd-donations' ); ?>">
			<span style="width:<?php echo (int) $jddn_c['percent']; ?>%"></span>
		</div>
	<?php endif; ?>
	<ul class="jddn-stats">
		<?php if ( null !== $jddn_c['percent'] ) : ?>
			<li><?php echo esc_html( sprintf( /* translators: %d: percent */ __( '%d%% funded', 'jd-donations' ), $jddn_c['percent'] ) ); ?></li>
		<?php endif; ?>
		<li><?php echo esc_html( sprintf( /* translators: %s: count */ _n( '%s donor', '%s donors', $jddn_c['donors'], 'jd-donations' ), number_format_i18n( $jddn_c['donors'] ) ) ); ?></li>
		<?php if ( ! $jddn_c['open'] ) : ?>
			<li><?php esc_html_e( 'Ended', 'jd-donations' ); ?></li>
		<?php elseif ( null !== $jddn_c['days_left'] ) : ?>
			<li><?php echo esc_html( 0 === $jddn_c['days_left'] ? __( 'Last day', 'jd-donations' ) : sprintf( /* translators: %d: days */ _n( '%d day left', '%d days left', $jddn_c['days_left'], 'jd-donations' ), $jddn_c['days_left'] ) ); ?></li>
		<?php endif; ?>
	</ul>
</div>
