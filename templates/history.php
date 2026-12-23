<?php
/**
 * Donation history for [jddn_donation_history].
 * Override: yourtheme/jd-donations/history.php
 *
 * @package JDDonations
 * @var array $vars { @type object[] $donations @type string $total @type int $count rows in the current filter @type int $page @type int $pages @type string $status active filter ('' = all) @type int[] $counts per status, '' = all @type int $completed @type int $campaigns }
 */

use JDDonations\Frontend\Confirmation;
use JDDonations\Gateways\Registry;
use JDDonations\Models\Donation;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! $vars['counts'][''] ) :
	$jddn_browse = (int) Settings::get( 'campaigns_page' ) ? get_permalink( (int) Settings::get( 'campaigns_page' ) ) : '';
	?>
	<div class="jddn-history alignwide">
		<div class="jddn-history-empty">
			<p><?php esc_html_e( 'You have not made any donations yet.', 'jd-donations' ); ?></p>
			<?php if ( $jddn_browse ) : ?>
				<a class="jddn-btn" href="<?php echo esc_url( $jddn_browse ); ?>"><?php esc_html_e( 'Browse campaigns', 'jd-donations' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return;
endif;

$jddn_statuses = Donation::statuses();
$jddn_tabs     = array(
	''                  => __( 'All', 'jd-donations' ),
	Donation::COMPLETED => $jddn_statuses[ Donation::COMPLETED ] ?? __( 'Completed', 'jd-donations' ),
	Donation::PENDING   => $jddn_statuses[ Donation::PENDING ] ?? __( 'Pending', 'jd-donations' ),
	Donation::REFUNDED  => $jddn_statuses[ Donation::REFUNDED ] ?? __( 'Refunded', 'jd-donations' ),
);
?>
<div class="jddn-history alignwide">
	<ul class="jddn-history-summary">
		<li><span><?php esc_html_e( 'Total given', 'jd-donations' ); ?></span> <strong><?php echo esc_html( $vars['total'] ); ?></strong></li>
		<li><span><?php esc_html_e( 'Completed donations', 'jd-donations' ); ?></span> <strong><?php echo esc_html( number_format_i18n( $vars['completed'] ) ); ?></strong></li>
		<li><span><?php esc_html_e( 'Campaigns supported', 'jd-donations' ); ?></span> <strong><?php echo esc_html( number_format_i18n( $vars['campaigns'] ) ); ?></strong></li>
	</ul>
	<h2 class="jddn-history-title"><?php esc_html_e( 'Your donations', 'jd-donations' ); ?></h2>
	<nav class="jddn-history-tabs" aria-label="<?php esc_attr_e( 'Filter donations by status', 'jd-donations' ); ?>">
		<?php foreach ( $jddn_tabs as $jddn_key => $jddn_label ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'jddn_status' => $jddn_key ? $jddn_key : false, 'jddn_page' => false ) ) ); ?>"<?php echo (string) $jddn_key === $vars['status'] ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $jddn_label ); ?> <span class="jddn-history-count"><?php echo esc_html( number_format_i18n( $vars['counts'][ $jddn_key ] ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $vars['donations'] ) : ?>
		<p class="jddn-history-none"><?php esc_html_e( 'No donations match this filter.', 'jd-donations' ); ?></p>
	<?php else : ?>
	<ul class="jddn-history-list">
		<?php
		foreach ( $vars['donations'] as $jddn_d ) :
			$jddn_gateway = Registry::get( $jddn_d->gateway );
			$jddn_title   = get_the_title( (int) $jddn_d->campaign_id );
			?>
			<li class="jddn-history-item">
				<div class="jddn-history-main">
					<strong class="jddn-history-campaign">
						<?php if ( 'publish' === get_post_status( (int) $jddn_d->campaign_id ) ) : ?>
							<a href="<?php echo esc_url( (string) get_permalink( (int) $jddn_d->campaign_id ) ); ?>"><?php echo esc_html( $jddn_title ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $jddn_title ); ?>
						<?php endif; ?>
					</strong>
					<span class="jddn-history-meta">#<?php echo esc_html( (string) $jddn_d->id ); ?> &middot; <?php echo esc_html( wp_date( (string) get_option( 'date_format' ), strtotime( $jddn_d->created_at . ' UTC' ) ) ); ?></span>
					<span class="jddn-history-meta"><?php echo esc_html( $jddn_gateway ? $jddn_gateway->title() : $jddn_d->gateway ); ?></span>
				</div>
				<div class="jddn-history-side">
					<span class="jddn-history-amount">
						<strong><?php echo esc_html( Money::format( (string) ( (float) $jddn_d->amount + (float) $jddn_d->fee_amount ), $jddn_d->currency ) ); ?></strong>
						<?php if ( 'test' === $jddn_d->mode ) : ?>
							<span class="jddn-pill"><?php esc_html_e( 'Test', 'jd-donations' ); ?></span>
						<?php endif; ?>
					</span>
					<?php if ( (float) $jddn_d->fee_amount > 0 ) : ?>
						<small class="jddn-history-meta"><?php echo esc_html( sprintf( /* translators: %s: fee amount */ __( 'incl. %s fee', 'jd-donations' ), Money::format( (string) $jddn_d->fee_amount, $jddn_d->currency ) ) ); ?></small>
					<?php endif; ?>
					<span class="jddn-status jddn-status-<?php echo esc_attr( $jddn_d->status ); ?>"><?php echo esc_html( $jddn_statuses[ $jddn_d->status ] ?? $jddn_d->status ); ?></span>
					<a class="jddn-history-link" href="<?php echo esc_url( Confirmation::url( $jddn_d ) ); ?>"><?php esc_html_e( 'View receipt', 'jd-donations' ); ?><span class="screen-reader-text"> <?php echo esc_html( sprintf( /* translators: %s: donation number */ __( 'donation #%s', 'jd-donations' ), $jddn_d->id ) ); ?></span></a>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
	<?php if ( $vars['pages'] > 1 ) : ?>
		<nav class="jddn-pagination" aria-label="<?php esc_attr_e( 'Donation history pages', 'jd-donations' ); ?>">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'jddn_page', '%#%' ),
						'format'  => '',
						'current' => $vars['page'],
						'total'   => $vars['pages'],
					)
				)
			);
			?>
		</nav>
	<?php endif; ?>
</div>
