<?php
/**
 * Dashboard: what needs attention, last-30-day performance vs the previous 30 days,
 * daily chart, top campaigns and recent donations.
 *
 * Money figures count completed, live donations in the site currency only
 * (summing different currencies would be meaningless; others are listed separately).
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Dashboard {

	const DAYS = 30;

	public static function render(): void {
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			return;
		}
		$currency = (string) Settings::get( 'currency' );
		$s        = self::stats( $currency );
		$list_url = admin_url( 'admin.php?page=' . Donations::PAGE );
		$fmt      = static fn( $amount ) => Money::format( (string) $amount, $currency );
		?>
		<div class="wrap jddn-dash">
			<h1><?php esc_html_e( 'JD Donations', 'jd-donations' ); ?></h1>
			<p class="description">
				<?php
				/* translators: 1: number of days, 2: currency code */
				echo esc_html( sprintf( __( 'Last %1$d days compared with the %1$d days before. Completed donations in %2$s; test payments excluded.', 'jd-donations' ), self::DAYS, $currency ) );
				?>
			</p>

			<?php if ( $s['pending_offline'] || $s['failed'] ) : ?>
				<div class="jddn-attention">
					<?php if ( $s['pending_offline'] ) : ?>
						<p>
							<strong><?php echo esc_html( sprintf( /* translators: %d: count */ _n( '%d offline donation is waiting for you to confirm payment.', '%d offline donations are waiting for you to confirm payment.', $s['pending_offline'], 'jd-donations' ), $s['pending_offline'] ) ); ?></strong>
							<a href="<?php echo esc_url( add_query_arg( 'status', Donation::PENDING, $list_url ) ); ?>"><?php esc_html_e( 'Review pending donations', 'jd-donations' ); ?></a>
						</p>
					<?php endif; ?>
					<?php if ( $s['failed'] ) : ?>
						<p><?php echo esc_html( sprintf( /* translators: 1: count, 2: days */ _n( '%1$d payment failed or was abandoned in the last %2$d days.', '%1$d payments failed or were abandoned in the last %2$d days.', $s['failed'], 'jd-donations' ), $s['failed'], self::DAYS ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="jddn-tiles">
				<?php
				self::tile( __( 'Raised', 'jd-donations' ), $fmt( $s['cur'] ), self::delta( (float) $s['cur'], (float) $s['prev'] ) );
				self::tile( __( 'Donations', 'jd-donations' ), number_format_i18n( $s['cur_n'] ), self::delta( $s['cur_n'], $s['prev_n'] ) );
				self::tile( __( 'Average donation', 'jd-donations' ), $s['cur_n'] ? $fmt( $s['cur'] / $s['cur_n'] ) : '—', $s['prev_n'] && $s['cur_n'] ? self::delta( $s['cur'] / $s['cur_n'], $s['prev'] / $s['prev_n'] ) : '' );
				self::tile( __( 'New donors', 'jd-donations' ), number_format_i18n( $s['new_donors'] ), '', __( 'First completed donation in this period', 'jd-donations' ) );
				self::tile( __( 'Raised all time', 'jd-donations' ), $fmt( $s['total'] ), '', sprintf( /* translators: %s: count */ _n( '%s donation', '%s donations', $s['total_n'], 'jd-donations' ), number_format_i18n( $s['total_n'] ) ) );
				?>
			</div>

			<div class="jddn-panel">
				<h2><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'Raised per day, last %d days', 'jd-donations' ), self::DAYS ) ); ?></h2>
				<?php self::chart( $s['daily'], $currency ); ?>
			</div>

			<div class="jddn-columns">
				<div class="jddn-panel">
					<h2><?php esc_html_e( 'Top campaigns', 'jd-donations' ); ?></h2>
					<?php self::campaigns(); ?>
				</div>
				<div class="jddn-panel">
					<h2><?php esc_html_e( 'Recent donations', 'jd-donations' ); ?> <a class="jddn-more" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'View all', 'jd-donations' ); ?></a></h2>
					<?php self::recent( $s['recent'] ); ?>
				</div>
			</div>

			<?php if ( $s['others'] ) : ?>
				<div class="jddn-panel">
					<h2><?php esc_html_e( 'Other currencies (all time)', 'jd-donations' ); ?></h2>
					<ul class="jddn-plain">
						<?php foreach ( $s['others'] as $o ) : ?>
							<li><?php echo esc_html( Money::format( (string) $o->total, $o->currency ) . ' · ' . sprintf( /* translators: %s: count */ _n( '%s donation', '%s donations', (int) $o->n, 'jd-donations' ), number_format_i18n( (int) $o->n ) ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function stats( string $currency ): array {
		global $wpdb;
		$t = Donation::table();

		// Window = the last 30 local calendar days (today included), so tiles and chart agree.
		$start = new \DateTimeImmutable( 'today -' . ( self::DAYS - 1 ) . ' days', wp_timezone() );
		$utc   = new \DateTimeZone( 'UTC' );
		$since = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$prev  = $start->modify( '-' . self::DAYS . ' days' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$base  = $wpdb->prepare( "status = %s AND mode = 'live' AND currency = %s", Donation::COMPLETED, $currency );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $t and $base are built safely above.
		$w = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS total_n,
					COALESCE(SUM(CASE WHEN completed_at >= %s THEN amount END), 0) AS cur,
					COALESCE(SUM(completed_at >= %s), 0) AS cur_n,
					COALESCE(SUM(CASE WHEN completed_at >= %s AND completed_at < %s THEN amount END), 0) AS prev,
					COALESCE(SUM(completed_at >= %s AND completed_at < %s), 0) AS prev_n
				FROM {$t} WHERE {$base}",
				$since,
				$since,
				$prev,
				$since,
				$prev,
				$since
			)
		);
		$new_donors = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM (SELECT MIN(completed_at) AS first FROM {$t} WHERE {$base} GROUP BY donor_id) f WHERE f.first >= %s", $since )
		);
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT completed_at, amount FROM {$t} WHERE {$base} AND completed_at >= %s", $since ) );

		$pending_offline = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = %s AND gateway = %s", Donation::PENDING, 'offline' ) );
		$failed          = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status IN (%s, %s) AND mode = 'live' AND updated_at >= %s", Donation::FAILED, Donation::ABANDONED, $since ) );
		$others          = $wpdb->get_results( $wpdb->prepare( "SELECT currency, SUM(amount) AS total, COUNT(*) AS n FROM {$t} WHERE status = %s AND mode = 'live' AND currency <> %s GROUP BY currency", Donation::COMPLETED, $currency ) );
		$recent          = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY created_at DESC, id DESC LIMIT 8" );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Bucket by local calendar day in PHP: correct across timezones and DST without MySQL tz tables.
		$daily = array();
		for ( $i = 0; $i < self::DAYS; $i++ ) {
			$daily[ $start->modify( "+{$i} days" )->format( 'Y-m-d' ) ] = array( 0.0, 0 );
		}
		foreach ( $rows as $r ) {
			$day = wp_date( 'Y-m-d', strtotime( $r->completed_at . ' UTC' ) );
			if ( isset( $daily[ $day ] ) ) {
				$daily[ $day ][0] += (float) $r->amount;
				++$daily[ $day ][1];
			}
		}

		return array(
			'total'           => (float) $w->total,
			'total_n'         => (int) $w->total_n,
			'cur'             => (float) $w->cur,
			'cur_n'           => (int) $w->cur_n,
			'prev'            => (float) $w->prev,
			'prev_n'          => (int) $w->prev_n,
			'new_donors'      => $new_donors,
			'daily'           => $daily,
			'pending_offline' => $pending_offline,
			'failed'          => $failed,
			'others'          => $others,
			'recent'          => $recent,
		);
	}

	/** Signed % change vs the previous period. Empty when there is nothing to compare with. */
	private static function delta( float $cur, float $prev ): string {
		if ( $prev <= 0 ) {
			return '';
		}
		$pct = (int) round( ( $cur - $prev ) / $prev * 100 );
		$dir = $pct > 0 ? 'up' : ( $pct < 0 ? 'down' : 'flat' );
		$arrow = array( 'up' => '▲', 'down' => '▼', 'flat' => '■' )[ $dir ];
		/* translators: %s: signed percentage */
		$label = sprintf( __( '%s vs previous period', 'jd-donations' ), ( $pct > 0 ? '+' : '' ) . $pct . '%' );
		return '<span class="jddn-delta jddn-delta-' . $dir . '"><span aria-hidden="true">' . $arrow . '</span> ' . esc_html( $label ) . '</span>';
	}

	private static function tile( string $label, string $value, string $delta_html, string $note = '' ): void {
		echo '<div class="jddn-tile"><div class="jddn-tile-label">' . esc_html( $label ) . '</div>';
		echo '<div class="jddn-tile-value">' . esc_html( $value ) . '</div>';
		if ( $delta_html ) {
			echo $delta_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by delta() with escaped text.
		} elseif ( $note ) {
			echo '<div class="jddn-tile-note">' . esc_html( $note ) . '</div>';
		}
		echo '</div>';
	}

	/** @param array<string, array{0:float,1:int}> $daily date => [amount, count] */
	public static function chart( array $daily, string $currency ): void {
		$max = max( array_map( static fn( $d ) => $d[0], $daily ) );
		if ( $max <= 0 ) {
			echo '<p class="jddn-empty">' . esc_html__( 'No completed donations in this period yet.', 'jd-donations' ) . '</p>';
			return;
		}
		$top    = self::nice_ceil( $max );
		$w      = 720;
		$plot_t = 18;
		$plot_b = 176;
		$band   = $w / count( $daily );
		$bar_w  = min( 24, $band - 2 );
		$scale  = ( $plot_b - $plot_t ) / $top;
		$fmt    = static fn( $v ) => Money::format( (string) $v, $currency );
		$days   = array_keys( $daily );
		/* translators: %s: highest daily amount */
		$summary = sprintf( __( 'Bar chart of amount raised per day. Highest day: %s.', 'jd-donations' ), $fmt( $max ) );
		?>
		<svg class="jddn-chart" viewBox="0 0 <?php echo (int) $w; ?> 200" role="img" aria-label="<?php echo esc_attr( $summary ); ?>">
			<?php foreach ( array( 1, 0.5 ) as $f ) : $y = $plot_b - $top * $f * $scale; ?>
				<line class="jddn-grid" x1="0" x2="<?php echo (int) $w; ?>" y1="<?php echo esc_attr( (string) $y ); ?>" y2="<?php echo esc_attr( (string) $y ); ?>"/>
				<text class="jddn-axis" x="0" y="<?php echo esc_attr( (string) ( $y - 4 ) ); ?>"><?php echo esc_html( $fmt( $top * $f ) ); ?></text>
			<?php endforeach; ?>
			<line class="jddn-baseline" x1="0" x2="<?php echo (int) $w; ?>" y1="<?php echo (int) $plot_b; ?>" y2="<?php echo (int) $plot_b; ?>"/>
			<?php
			foreach ( $days as $i => $day ) :
				list( $amount, $count ) = $daily[ $day ];
				$x    = $i * $band + ( $band - $bar_w ) / 2;
				$h    = $amount * $scale;
				$date = wp_date( (string) get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ) );
				/* translators: 1: date, 2: amount, 3: number of donations */
				$tip = sprintf( _n( '%1$s: %2$s (%3$d donation)', '%1$s: %2$s (%3$d donations)', $count, 'jd-donations' ), $date, $fmt( $amount ), $count );
				?>
				<g class="jddn-day">
					<title><?php echo esc_html( $tip ); ?></title>
					<rect class="jddn-hit" x="<?php echo esc_attr( (string) ( $i * $band ) ); ?>" y="0" width="<?php echo esc_attr( (string) $band ); ?>" height="<?php echo (int) $plot_b; ?>"/>
					<?php if ( $h > 0 ) : ?>
						<path class="jddn-bar" d="<?php echo esc_attr( self::bar_path( $x, $plot_b, $bar_w, max( $h, 1 ) ) ); ?>"/>
					<?php endif; ?>
				</g>
			<?php endforeach; ?>
			<?php foreach ( array( 0, (int) floor( count( $days ) / 2 ), count( $days ) - 1 ) as $i ) : ?>
				<text class="jddn-axis" x="<?php echo esc_attr( (string) ( $i * $band + $band / 2 ) ); ?>" y="194" text-anchor="<?php echo 0 === $i ? 'start' : ( count( $days ) - 1 === $i ? 'end' : 'middle' ); ?>"><?php echo esc_html( wp_date( 'M j', strtotime( $days[ $i ] . ' 12:00:00' ) ) ); ?></text>
			<?php endforeach; ?>
		</svg>
		<details class="jddn-table-view">
			<summary><?php esc_html_e( 'View as table', 'jd-donations' ); ?></summary>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Date', 'jd-donations' ); ?></th><th><?php esc_html_e( 'Raised', 'jd-donations' ); ?></th><th><?php esc_html_e( 'Donations', 'jd-donations' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( array_reverse( $daily, true ) as $day => $d ) : ?>
					<tr><td><?php echo esc_html( wp_date( (string) get_option( 'date_format' ), strtotime( $day . ' 12:00:00' ) ) ); ?></td><td><?php echo esc_html( $fmt( $d[0] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $d[1] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
		<?php
	}

	/** Column with a 4px rounded top, square at the baseline. */
	private static function bar_path( float $x, float $base, float $w, float $h ): string {
		$r = min( 4, $h, $w / 2 );
		$y = $base - $h;
		return sprintf( 'M%1$.1f %2$.1f V%3$.1f Q%1$.1f %4$.1f %5$.1f %4$.1f H%6$.1f Q%7$.1f %4$.1f %7$.1f %3$.1f V%2$.1f Z', $x, $base, $y + $r, $y, $x + $r, $x + $w - $r, $x + $w );
	}

	/** Rounds up to 1, 2, 2.5 or 5 × 10^n for clean axis labels. */
	public static function nice_ceil( float $v ): float {
		$p = 10 ** floor( log10( $v ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
			if ( $m * $p >= $v ) {
				return $m * $p;
			}
		}
		return 10 * $p;
	}

	private static function campaigns(): void {
		$campaigns = get_posts(
			array(
				'post_type'   => Campaign::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => 5,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 5 rows, admin only.
					'relation' => 'OR',
					'raised'   => array(
						'key'     => '_jddn_raised',
						'compare' => 'EXISTS',
						'type'    => 'DECIMAL(19,4)',
					),
					array(
						'key'     => '_jddn_raised',
						'compare' => 'NOT EXISTS',
					),
				),
				'orderby'     => array(
					'raised' => 'DESC',
					'date'   => 'DESC',
				),
			)
		);
		if ( ! $campaigns ) {
			echo '<p class="jddn-empty">' . esc_html__( 'No published campaigns yet.', 'jd-donations' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=' . Campaign::POST_TYPE ) ) . '">' . esc_html__( 'Create your first campaign', 'jd-donations' ) . '</a></p>';
			return;
		}
		$currency = (string) Settings::get( 'currency' );
		echo '<ul class="jddn-campaigns">';
		foreach ( $campaigns as $c ) {
			$raised = (float) Campaign::get( $c->ID, 'raised' );
			$goal   = (float) Campaign::get( $c->ID, 'goal' );
			$donors = (int) Campaign::get( $c->ID, 'donor_count' );
			$left   = Campaign::days_left( $c->ID );
			$pct    = $goal > 0 ? min( 100, (int) floor( $raised / $goal * 100 ) ) : null;

			$meta = array( sprintf( /* translators: %s: count */ _n( '%s donor', '%s donors', $donors, 'jd-donations' ), number_format_i18n( $donors ) ) );
			if ( null !== $left ) {
				$meta[] = $left >= 0 ? sprintf( /* translators: %d: days */ _n( '%d day left', '%d days left', $left, 'jd-donations' ), $left ) : __( 'Ended', 'jd-donations' );
			}
			echo '<li><div class="jddn-campaign-head"><a href="' . esc_url( (string) get_edit_post_link( $c->ID ) ) . '">' . esc_html( get_the_title( $c ) ) . '</a>';
			echo '<span>' . esc_html( Money::format( (string) $raised, $currency ) . ( $goal > 0 ? ' / ' . Money::format( (string) $goal, $currency ) : '' ) ) . '</span></div>';
			if ( null !== $pct ) {
				echo '<div class="jddn-progress" role="progressbar" aria-valuenow="' . (int) $pct . '" aria-valuemin="0" aria-valuemax="100" aria-label="' . esc_attr( get_the_title( $c ) ) . '"><span style="width:' . (int) $pct . '%"></span></div>';
				$meta[] = $pct . '%';
			}
			echo '<div class="jddn-campaign-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div></li>';
		}
		echo '</ul>';
	}

	private static function recent( array $rows ): void {
		if ( ! $rows ) {
			echo '<p class="jddn-empty">' . esc_html__( 'No donations yet. Share a campaign page to get started.', 'jd-donations' ) . '</p>';
			return;
		}
		$statuses = Donation::statuses();
		echo '<table class="jddn-recent"><tbody>';
		foreach ( $rows as $r ) {
			$name = trim( $r->first_name . ' ' . $r->last_name );
			echo '<tr><td><strong>' . esc_html( $name ) . '</strong>';
			if ( $r->anonymous ) {
				echo ' <span class="jddn-tag">' . esc_html__( 'anonymous', 'jd-donations' ) . '</span>';
			}
			echo '<br><span class="jddn-muted">' . esc_html( get_the_title( (int) $r->campaign_id ) . ' · ' . sprintf( /* translators: %s: time span */ __( '%s ago', 'jd-donations' ), human_time_diff( strtotime( $r->created_at . ' UTC' ) ) ) ) . '</span></td>';
			echo '<td class="jddn-num">' . esc_html( Money::format( (string) ( (float) $r->amount + (float) $r->fee_amount ), $r->currency ) );
			if ( 'test' === $r->mode ) {
				echo ' <span class="jddn-tag">' . esc_html__( 'test', 'jd-donations' ) . '</span>';
			}
			echo '<br><span class="jddn-status jddn-status-' . esc_attr( $r->status ) . '">' . esc_html( $statuses[ $r->status ] ?? $r->status ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
	}
}
