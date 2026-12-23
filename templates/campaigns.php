<?php
/**
 * Campaign grid for [jddn_campaigns].
 * Override: yourtheme/jd-donations/campaigns.php
 *
 * @package JDDonations
 * @var array $vars { @type array[] $campaigns See Campaigns::data(). @type int $columns }
 */

use JDDonations\Frontend\Template;

defined( 'ABSPATH' ) || exit;

if ( ! $vars['campaigns'] ) : ?>
	<p class="jddn-notice"><?php esc_html_e( 'There are no campaigns to show right now.', 'jd-donations' ); ?></p>
	<?php
	return;
endif;
?>
<ul class="jddn-campaign-grid alignwide" style="--jddn-columns:<?php echo (int) $vars['columns']; ?>">
	<?php foreach ( $vars['campaigns'] as $jddn_c ) : ?>
		<li class="jddn-card">
			<?php if ( $jddn_c['image'] ) : ?>
				<a href="<?php echo esc_url( $jddn_c['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo wp_kses_post( $jddn_c['image'] ); ?></a>
			<?php else : ?>
				<a class="jddn-card-image jddn-card-image--placeholder" href="<?php echo esc_url( $jddn_c['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo esc_html( mb_substr( $jddn_c['title'], 0, 1 ) ); ?></a>
			<?php endif; ?>
			<div class="jddn-card-body">
				<h3 class="jddn-card-title"><a href="<?php echo esc_url( $jddn_c['url'] ); ?>"><?php echo esc_html( $jddn_c['title'] ); ?></a></h3>
				<?php if ( $jddn_c['excerpt'] ) : ?>
					<p class="jddn-card-excerpt"><?php echo esc_html( $jddn_c['excerpt'] ); ?></p>
				<?php endif; ?>
				<?php echo Template::render( 'progress.php', array( 'campaign' => $jddn_c ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output. ?>
				<?php if ( $jddn_c['open'] ) : ?>
					<a class="jddn-button" href="<?php echo esc_url( $jddn_c['url'] ); ?>">
						<?php esc_html_e( 'Donate now', 'jd-donations' ); ?><span class="screen-reader-text"> – <?php echo esc_html( $jddn_c['title'] ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</li>
	<?php endforeach; ?>
</ul>
