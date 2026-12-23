<?php
/**
 * Statistics page: revenue line chart (Paid / Refunded) for a period, grouped by
 * day, week, month, quarter or year, for the whole site or one campaign.
 * Live donations in the site currency only.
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

final class Statistics {

	const PAGE = 'jddn-statistics';

	/** More points than this make an unreadable chart; the interval is widened instead. */
	const MAX_BUCKETS = 120;

	public static function periods(): array {
		return array(
			'last_7_days'    => __( 'Last 7 days', 'jd-donations' ),
			'last_30_days'   => __( 'Last 30 days', 'jd-donations' ),
			'last_12_months' => __( 'Last 12 months', 'jd-donations' ),
			'this_year'      => __( 'This year', 'jd-donations' ),
			'last_year'      => __( 'Last year', 'jd-donations' ),
			'custom'         => __( 'Custom range', 'jd-donations' ),
		);
	}

	public static function intervals(): array {
		return array(
			'day'     => __( 'Day', 'jd-donations' ),
			'week'    => __( 'Week', 'jd-donations' ),
			'month'   => __( 'Month', 'jd-donations' ),
			'quarter' => __( 'Quarter', 'jd-donations' ),
			'year'    => __( 'Year', 'jd-donations' ),
		);
	}

	/**
	 * Reads and validates the filter from the query string.
	 *
	 * @return array{campaign:int,period:string,interval:string,widened:bool,start:\DateTimeImmutable,end:\DateTimeImmutable}
	 */
	public static function filter(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$get      = static fn( $k ) => isset( $_GET[ $k ] ) ? sanitize_key( wp_unslash( $_GET[ $k ] ) ) : '';
		$campaign = isset( $_GET['campaign'] ) ? absint( $_GET['campaign'] ) : 0;
		$from     = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to       = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$period   = isset( self::periods()[ $get( 'period' ) ] ) ? $get( 'period' ) : 'last_12_months';
		$interval = isset( self::intervals()[ $get( 'interval' ) ] ) ? $get( 'interval' ) : '';

		$today = new \DateTimeImmutable( 'today', wp_timezone() );
		switch ( $period ) {
			case 'last_7_days':
				$start = $today->modify( '-6 days' );
				$end   = $today;
				break;
			case 'last_30_days':
				$start = $today->modify( '-29 days' );
				$end   = $today;
				break;
			case 'this_year':
				$start = $today->setDate( (int) $today->format( 'Y' ), 1, 1 );
				$end   = $today;
				break;
			case 'last_year':
				$start = $today->setDate( (int) $today->format( 'Y' ) - 1, 1, 1 );
				$end   = $today->setDate( (int) $today->format( 'Y' ) - 1, 12, 31 );
				break;
			case 'custom':
				$start = self::date( $from ) ?? $today->modify( 'first day of this month' );
				$end   = self::date( $to ) ?? $today;
				break;
			default: // last_12_months: this month and the 11 before it, as in Joom Donation.
				$start = $today->modify( 'first day of this month' )->modify( '-11 months' );
				$end   = $today;
		}
		if ( $end < $start ) {
			list( $start, $end ) = array( $end, $start );
		}
		if ( '' === $interval ) {
			$interval = in_array( $period, array( 'last_7_days', 'last_30_days' ), true ) ? 'day' : 'month';
		}
		$widened = false;
		$keys    = array_keys( self::intervals() );
		while ( 'year' !== $interval && count( self::buckets( $start, $end, $interval ) ) > self::MAX_BUCKETS ) {
			$interval = $keys[ array_search( $interval, $keys, true ) + 1 ];
			$widened  = true;
		}
		return compact( 'campaign', 'period', 'interval', 'widened', 'start', 'end' );
	}

	private static function date( string $value ): ?\DateTimeImmutable {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		return $d && $d->format( 'Y-m-d' ) === $value ? $d : null;
	}

	/** Start of the interval that contains $d (a local midnight). */
	public static function floor_date( \DateTimeImmutable $d, string $interval ): \DateTimeImmutable {
		$y = (int) $d->format( 'Y' );
		switch ( $interval ) {
			case 'week': // ISO weeks start on Monday.
				return $d->modify( '-' . ( (int) $d->format( 'N' ) - 1 ) . ' days' );
			case 'month':
				return $d->setDate( $y, (int) $d->format( 'n' ), 1 );
			case 'quarter':
				return $d->setDate( $y, intdiv( (int) $d->format( 'n' ) - 1, 3 ) * 3 + 1, 1 );
			case 'year':
				return $d->setDate( $y, 1, 1 );
		}
		return $d;
	}

	/** @return array<string, string> bucket key (Y-m-d of its start) => axis label */
	public static function buckets( \DateTimeImmutable $start, \DateTimeImmutable $end, string $interval ): array {
		$step = array(
			'day'     => '+1 day',
			'week'    => '+1 week',
			'month'   => '+1 month',
			'quarter' => '+3 months',
			'year'    => '+1 year',
		)[ $interval ];
		$out  = array();
		// Buckets start on the 1st (month/quarter/year), so "+1 month" never skips a short month.
		for ( $d = self::floor_date( $start, $interval ); $d <= $end; $d = $d->modify( $step ) ) {
			switch ( $interval ) {
				case 'quarter':
					$label = 'Q' . ( intdiv( (int) $d->format( 'n' ) - 1, 3 ) + 1 ) . ' ' . $d->format( 'Y' );
					break;
				case 'year':
					$label = $d->format( 'Y' );
					break;
				case 'month':
					$label = wp_date( 'M Y', $d->getTimestamp(), $d->getTimezone() );
					break;
				default:
					$label = wp_date( 'M j', $d->getTimestamp(), $d->getTimezone() );
			}
			$out[ $d->format( 'Y-m-d' ) ] = $label;
		}
		return $out;
	}

	/**
	 * Paid (completed) and refunded totals per bucket.
	 *
	 * @return array<string, array{label:string,paid:float,paid_n:int,refunded:float,refunded_n:int}>
	 */
	public static function series( array $f ): array {
		global $wpdb;
		$series = array();
		foreach ( self::buckets( $f['start'], $f['end'], $f['interval'] ) as $key => $label ) {
			$series[ $key ] = array(
				'label'      => $label,
				'paid'       => 0.0,
				'paid_n'     => 0,
				'refunded'   => 0.0,
				'refunded_n' => 0,
			);
		}
		$utc   = new \DateTimeZone( 'UTC' );
		$since = $f['start']->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$until = $f['end']->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$t     = Donation::table();

		// shortcut: there is no refunded_at column, so a refund is dated by updated_at; add the column if refunds must be dated exactly.
		// shortcut: rows are bucketed in PHP (site timezone, DST-safe); move to SQL grouping if a period holds 100k+ donations.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $t is the plugin table name.
		$sql = $wpdb->prepare(
			"SELECT status, amount, CASE WHEN status = %s THEN completed_at ELSE updated_at END AS at FROM {$t}
			WHERE mode = 'live' AND currency = %s
			AND ( ( status = %s AND completed_at >= %s AND completed_at < %s ) OR ( status = %s AND updated_at >= %s AND updated_at < %s ) )",
			Donation::COMPLETED,
			(string) Settings::get( 'currency' ),
			Donation::COMPLETED,
			$since,
			$until,
			Donation::REFUNDED,
			$since,
			$until
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $f['campaign'] ) {
			$sql .= $wpdb->prepare( ' AND campaign_id = %d', $f['campaign'] );
		}
		foreach ( (array) $wpdb->get_results( $sql ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			$local = ( new \DateTimeImmutable( $r->at, $utc ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
			$key   = self::floor_date( $local, $f['interval'] )->format( 'Y-m-d' );
			if ( ! isset( $series[ $key ] ) ) {
				continue;
			}
			$kind                     = Donation::COMPLETED === $r->status ? 'paid' : 'refunded';
			$series[ $key ][ $kind ] += (float) $r->amount;
			++$series[ $key ][ $kind . '_n' ];
		}
		return $series;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			return;
		}
		$f          = self::filter();
		$currency   = (string) Settings::get( 'currency' );
		$series     = self::series( $f );
		$paid       = array_sum( array_column( $series, 'paid' ) );
		$paid_n     = array_sum( array_column( $series, 'paid_n' ) );
		$refunded   = array_sum( array_column( $series, 'refunded' ) );
		$refunded_n = array_sum( array_column( $series, 'refunded_n' ) );
		$fmt        = static fn( $v ) => Money::format( (string) $v, $currency );
		$campaigns  = get_posts(
			array(
				'post_type'   => Campaign::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		/* translators: %s: number of donations */
		$count = static fn( int $n ) => sprintf( _n( '%s donation', '%s donations', $n, 'jd-donations' ), number_format_i18n( $n ) );
		?>
		<div class="wrap jddn-dash">
			<h1><?php esc_html_e( 'Statistics', 'jd-donations' ); ?></h1>

			<form method="get" class="jddn-stats-filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<div class="jddn-field">
					<label for="jddn-stats-period"><?php esc_html_e( 'Period', 'jd-donations' ); ?></label>
					<select id="jddn-stats-period" name="period">
						<?php foreach ( self::periods() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['period'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="jddn-field">
					<label for="jddn-stats-from"><?php esc_html_e( 'From', 'jd-donations' ); ?></label>
					<input type="date" id="jddn-stats-from" name="from" value="<?php echo esc_attr( $f['start']->format( 'Y-m-d' ) ); ?>">
				</div>
				<div class="jddn-field">
					<label for="jddn-stats-to"><?php esc_html_e( 'To', 'jd-donations' ); ?></label>
					<input type="date" id="jddn-stats-to" name="to" value="<?php echo esc_attr( $f['end']->format( 'Y-m-d' ) ); ?>">
				</div>
				<div class="jddn-field">
					<label for="jddn-stats-interval"><?php esc_html_e( 'Interval', 'jd-donations' ); ?></label>
					<select id="jddn-stats-interval" name="interval">
						<?php foreach ( self::intervals() as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['interval'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="jddn-field">
					<label for="jddn-stats-campaign"><?php esc_html_e( 'Campaign', 'jd-donations' ); ?></label>
					<select id="jddn-stats-campaign" name="campaign">
						<option value="0"><?php esc_html_e( 'All campaigns', 'jd-donations' ); ?></option>
						<?php foreach ( $campaigns as $c ) : ?>
							<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( $f['campaign'], $c->ID ); ?>><?php echo esc_html( get_the_title( $c ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="jddn-field"><button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'jd-donations' ); ?></button></div>
			</form>
			<?php if ( $f['widened'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'This range has too many points for the chosen interval, so a wider interval is used.', 'jd-donations' ); ?></p></div>
			<?php endif; ?>

			<div class="jddn-tiles">
				<div class="jddn-tile"><div class="jddn-tile-label"><?php esc_html_e( 'Paid', 'jd-donations' ); ?></div><div class="jddn-tile-value"><?php echo esc_html( $fmt( $paid ) ); ?></div><div class="jddn-tile-note"><?php echo esc_html( $count( $paid_n ) ); ?></div></div>
				<div class="jddn-tile"><div class="jddn-tile-label"><?php esc_html_e( 'Average donation', 'jd-donations' ); ?></div><div class="jddn-tile-value"><?php echo esc_html( $paid_n ? $fmt( $paid / $paid_n ) : '—' ); ?></div></div>
				<div class="jddn-tile"><div class="jddn-tile-label"><?php esc_html_e( 'Refunded', 'jd-donations' ); ?></div><div class="jddn-tile-value"><?php echo esc_html( $fmt( $refunded ) ); ?></div><div class="jddn-tile-note"><?php echo esc_html( $count( $refunded_n ) ); ?></div></div>
			</div>

			<div class="jddn-panel">
				<h2><?php echo esc_html( sprintf( /* translators: %s: currency code */ __( 'Revenue chart (%s)', 'jd-donations' ), $currency ) ); ?></h2>
				<?php self::chart( array_values( $series ), $fmt ); ?>
				<p class="description"><?php esc_html_e( 'Paid: completed donations by payment date. Refunded: refunded donations by refund date. Test payments are excluded.', 'jd-donations' ); ?></p>
			</div>
		</div>
		<?php
	}

	/** Line chart (inline SVG) with a legend, hover tooltips and a table view. */
	private static function chart( array $rows, callable $fmt ): void {
		$n     = count( $rows );
		$max   = max( array_merge( array( 0 ), array_column( $rows, 'paid' ), array_column( $rows, 'refunded' ) ) );
		$step  = $max > 0 ? Dashboard::nice_ceil( $max / 4 ) : 1;
		$top   = $step * 4;
		$w     = 960;
		$h     = 360;
		$left  = 72;
		$top_y = 30;
		$base  = 320;
		$band  = ( $w - $left - 24 ) / max( 1, $n );
		$x     = static fn( int $i ): float => $left + $band * ( $i + 0.5 );
		$y     = static fn( float $v ): float => $base - $v / $top * ( $base - $top_y );
		$every = (int) max( 1, ceil( $n / 12 ) );
		// Whole amounts on the axis and point labels ("$18,041"), as in Joom Donation's chart.
		$zeros = (string) Settings::get( 'decimal_sep' ) . str_repeat( '0', \JDDonations\Support\Currencies::decimals( (string) Settings::get( 'currency' ) ) );
		$short = static fn( $v ) => str_replace( $zeros, '', $fmt( round( $v ) ) );
		$lines = array(
			'paid'     => __( 'Paid', 'jd-donations' ),
			'refunded' => __( 'Refunded', 'jd-donations' ),
		);
		/* translators: 1: total paid, 2: total refunded */
		$summary = sprintf( __( 'Line chart of paid and refunded amounts. Paid total %1$s, refunded total %2$s.', 'jd-donations' ), $fmt( array_sum( array_column( $rows, 'paid' ) ) ), $fmt( array_sum( array_column( $rows, 'refunded' ) ) ) );
		?>
		<ul class="jddn-legend">
			<?php foreach ( $lines as $k => $label ) : ?>
				<li><span class="jddn-key jddn-key-<?php echo esc_attr( $k ); ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?></li>
			<?php endforeach; ?>
		</ul>
		<svg class="jddn-chart jddn-line-chart" viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" role="img" aria-label="<?php echo esc_attr( $summary ); ?>">
			<?php
			for ( $t = 0; $t <= 4; $t++ ) :
				$ty = $y( $step * $t );
				?>
				<line class="<?php echo 0 === $t ? 'jddn-baseline' : 'jddn-grid'; ?>" x1="<?php echo (int) $left; ?>" x2="<?php echo (int) ( $w - 24 ); ?>" y1="<?php echo esc_attr( (string) $ty ); ?>" y2="<?php echo esc_attr( (string) $ty ); ?>"/>
				<text class="jddn-axis" x="<?php echo (int) ( $left - 8 ); ?>" y="<?php echo esc_attr( (string) ( $ty + 4 ) ); ?>" text-anchor="end"><?php echo esc_html( $short( $step * $t ) ); ?></text>
			<?php endfor; ?>

			<?php foreach ( $rows as $i => $r ) : ?>
				<?php if ( 0 === $i % $every ) : ?>
					<text class="jddn-axis" x="<?php echo esc_attr( (string) $x( $i ) ); ?>" y="<?php echo (int) ( $base + 22 ); ?>" text-anchor="middle"><?php echo esc_html( $r['label'] ); ?></text>
				<?php endif; ?>
			<?php endforeach; ?>

			<?php
			foreach ( array_keys( $lines ) as $k ) :
				$pts = array();
				foreach ( $rows as $i => $r ) {
					$pts[] = array( $x( $i ), $y( $r[ $k ] ) );
				}
				?>
				<path class="jddn-line jddn-line-<?php echo esc_attr( $k ); ?>" d="<?php echo esc_attr( self::monotone_path( $pts ) ); ?>"/>
				<?php foreach ( $pts as $i => $p ) : ?>
					<circle class="jddn-dot jddn-dot-<?php echo esc_attr( $k ); ?>" cx="<?php echo esc_attr( (string) $p[0] ); ?>" cy="<?php echo esc_attr( (string) $p[1] ); ?>" r="4"/>
					<?php
					// Values on the points only while they fit; zero points stay unlabelled.
					if ( $n <= 16 && $rows[ $i ][ $k ] > 0 ) :
						?>
						<text class="jddn-value" x="<?php echo esc_attr( (string) $p[0] ); ?>" y="<?php echo esc_attr( (string) ( $p[1] - 10 ) ); ?>" text-anchor="middle"><?php echo esc_html( $short( $rows[ $i ][ $k ] ) ); ?></text>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php endforeach; ?>

			<?php foreach ( $rows as $i => $r ) : // Hover layer last so it sits on top of the lines. ?>
				<g class="jddn-bucket">
					<title><?php echo esc_html( $r['label'] . "\n" . $lines['paid'] . ': ' . $fmt( $r['paid'] ) . ' (' . $r['paid_n'] . ")\n" . $lines['refunded'] . ': ' . $fmt( $r['refunded'] ) . ' (' . $r['refunded_n'] . ')' ); ?></title>
					<rect class="jddn-hit" x="<?php echo esc_attr( (string) ( $left + $band * $i ) ); ?>" y="<?php echo (int) $top_y; ?>" width="<?php echo esc_attr( (string) $band ); ?>" height="<?php echo (int) ( $base - $top_y ); ?>"/>
					<line class="jddn-guide" x1="<?php echo esc_attr( (string) $x( $i ) ); ?>" x2="<?php echo esc_attr( (string) $x( $i ) ); ?>" y1="<?php echo (int) $top_y; ?>" y2="<?php echo (int) $base; ?>"/>
				</g>
			<?php endforeach; ?>
		</svg>
		<details class="jddn-table-view">
			<summary><?php esc_html_e( 'View as table', 'jd-donations' ); ?></summary>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Period', 'jd-donations' ); ?></th><th><?php esc_html_e( 'Paid', 'jd-donations' ); ?></th><th><?php esc_html_e( 'Donations', 'jd-donations' ); ?></th><th><?php esc_html_e( 'Refunded', 'jd-donations' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr><td><?php echo esc_html( $r['label'] ); ?></td><td><?php echo esc_html( $fmt( $r['paid'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $r['paid_n'] ) ); ?></td><td><?php echo esc_html( $fmt( $r['refunded'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
		<?php
	}

	/**
	 * Smooth path through the points that never overshoots (monotone cubic, Fritsch–Carlson),
	 * so the curve never dips below 0 or above a peak between two points.
	 *
	 * @param array<int, array{0:float,1:float}> $p
	 */
	public static function monotone_path( array $p ): string {
		$n = count( $p );
		if ( $n < 2 ) {
			return $n ? sprintf( 'M%.1f %.1f', $p[0][0], $p[0][1] ) : '';
		}
		$d = array();
		for ( $i = 0; $i < $n - 1; $i++ ) {
			$d[] = ( $p[ $i + 1 ][1] - $p[ $i ][1] ) / ( $p[ $i + 1 ][0] - $p[ $i ][0] );
		}
		$m = array( $d[0] );
		for ( $i = 1; $i < $n - 1; $i++ ) {
			$m[] = $d[ $i - 1 ] * $d[ $i ] <= 0 ? 0.0 : ( $d[ $i - 1 ] + $d[ $i ] ) / 2;
		}
		$m[] = $d[ $n - 2 ];
		for ( $i = 0; $i < $n - 1; $i++ ) {
			if ( 0.0 === (float) $d[ $i ] ) {
				$m[ $i ]     = 0.0;
				$m[ $i + 1 ] = 0.0;
				continue;
			}
			$a = $m[ $i ] / $d[ $i ];
			$b = $m[ $i + 1 ] / $d[ $i ];
			$s = $a * $a + $b * $b;
			if ( $s > 9 ) {
				$t           = 3 / sqrt( $s );
				$m[ $i ]     = $t * $a * $d[ $i ];
				$m[ $i + 1 ] = $t * $b * $d[ $i ];
			}
		}
		$path = sprintf( 'M%.1f %.1f', $p[0][0], $p[0][1] );
		for ( $i = 0; $i < $n - 1; $i++ ) {
			$dx    = ( $p[ $i + 1 ][0] - $p[ $i ][0] ) / 3;
			$path .= sprintf( ' C%.1f %.1f %.1f %.1f %.1f %.1f', $p[ $i ][0] + $dx, $p[ $i ][1] + $m[ $i ] * $dx, $p[ $i + 1 ][0] - $dx, $p[ $i + 1 ][1] - $m[ $i + 1 ] * $dx, $p[ $i + 1 ][0], $p[ $i + 1 ][1] );
		}
		return $path;
	}
}
