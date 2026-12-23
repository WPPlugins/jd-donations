<?php
/**
 * Admin donations list.
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Gateways\Registry;
use JDDonations\Models\Donation;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class DonationsListTable extends \WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'donation',
				'plural'   => 'donations',
				'ajax'     => false,
			)
		);
	}

	public static function statuses(): array {
		return Donation::statuses();
	}

	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox" />',
			'id'       => __( '#', 'jd-donations' ),
			'donor'    => __( 'Donor', 'jd-donations' ),
			'amount'   => __( 'Amount', 'jd-donations' ),
			'campaign' => __( 'Campaign', 'jd-donations' ),
			'gateway'  => __( 'Payment method', 'jd-donations' ),
			'status'   => __( 'Status', 'jd-donations' ),
			'date'     => __( 'Date', 'jd-donations' ),
		);
	}

	/** Row actions live in the donor column, so it must stay visible on small screens. */
	protected function get_default_primary_column_name() {
		return 'donor';
	}

	protected function get_views() {
		global $wpdb;
		$t       = Donation::table();
		$counts  = $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$t} GROUP BY status", OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$current = self::current_status();
		$f       = self::filters();
		$base    = add_query_arg( array_filter( array( 'page' => Donations::PAGE, 's' => $f['s'], 'campaign' => $f['campaign'], 'from' => $f['from'], 'to' => $f['to'] ) ), admin_url( 'admin.php' ) );
		$views   = array(
			'all' => sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( $base ),
				'' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'jd-donations' )
			),
		);
		foreach ( self::statuses() as $status => $label ) {
			if ( empty( $counts[ $status ] ) ) {
				continue;
			}
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( (int) $counts[ $status ]->n ) )
			);
		}
		return $views;
	}

	/**
	 * Current list filters from the query string, sanitized. Shared by the list and the CSV export.
	 *
	 * @return array{status:string,s:string,campaign:int,from:string,to:string}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$date = static function ( string $key ): string {
			$v = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && strtotime( $v ) ? $v : '';
		};
		$out = array(
			'status'   => self::current_status(),
			's'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'campaign' => isset( $_GET['campaign'] ) ? absint( $_GET['campaign'] ) : 0,
			'from'     => $date( 'from' ),
			'to'       => $date( 'to' ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $out;
	}

	/**
	 * WHERE clause + args for the given filters. From/To are local site dates, inclusive; created_at is UTC.
	 *
	 * @return array{0:string,1:array}
	 */
	public static function where( array $f ): array {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( '' !== $f['status'] ) {
			$where[] = 'status = %s';
			$args[]  = $f['status'];
		}
		if ( '' !== $f['s'] ) {
			$like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$where[] = '(email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR transaction_id LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}
		if ( $f['campaign'] ) {
			$where[] = 'campaign_id = %d';
			$args[]  = $f['campaign'];
		}
		if ( '' !== $f['from'] ) {
			$where[] = 'created_at >= %s';
			$args[]  = get_gmt_from_date( $f['from'] . ' 00:00:00' );
		}
		if ( '' !== $f['to'] ) {
			$where[] = 'created_at < %s';
			$args[]  = get_gmt_from_date( gmdate( 'Y-m-d', strtotime( $f['to'] . ' +1 day' ) ) . ' 00:00:00' );
		}
		return array( implode( ' AND ', $where ), $args );
	}

	public function prepare_items() {
		global $wpdb;
		$t                        = Donation::table();
		list( $sql_where, $args ) = self::where( self::filters() );

		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$sql_where}";
		$total     = (int) $wpdb->get_var( $args ? $wpdb->prepare( $count_sql, $args ) : $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$offset      = ( $this->get_pagenum() - 1 ) * self::PER_PAGE;
		$this->items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( self::PER_PAGE, $offset ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- args passed as one array.
		);

		$this->_column_headers = array( $this->get_columns(), array(), array(), 'donor' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'jd-donations' ) );
	}

	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="donation[]" value="%d" />', (int) $item->id );
	}

	protected function column_donor( $item ) {
		return '<strong><a href="' . esc_url( Donations::edit_url( (int) $item->id ) ) . '">' . esc_html( trim( $item->first_name . ' ' . $item->last_name ) ) . '</a></strong><br>' . esc_html( $item->email );
	}

	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name !== $primary ) {
			return '';
		}
		$actions  = array(
			'edit' => sprintf( '<a href="%s">%s</a>', esc_url( Donations::edit_url( (int) $item->id ) ), esc_html__( 'Edit', 'jd-donations' ) ),
		);
		$can_move = in_array( $item->status, array( Donation::PENDING, Donation::ABANDONED ), true );
		if ( $can_move && 'offline' === $item->gateway ) {
			$actions['complete'] = sprintf(
				'<a href="%s" data-jddn-confirm="%s">%s</a>',
				esc_url( Donations::action_url( (int) $item->id, 'complete' ) ),
				esc_attr__( 'Mark this donation as received? A receipt will be emailed to the donor.', 'jd-donations' ),
				esc_html__( 'Mark received', 'jd-donations' )
			);
		}
		if ( $can_move ) {
			$actions['cancel'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( Donations::action_url( (int) $item->id, 'cancel' ) ),
				esc_html__( 'Cancel', 'jd-donations' )
			);
		}
		if ( Donation::COMPLETED === $item->status ) {
			$actions['resend'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( Donations::action_url( (int) $item->id, 'resend' ) ),
				esc_html__( 'Resend receipt', 'jd-donations' )
			);
		}
		$actions['delete'] = sprintf(
			'<a href="%s" class="submitdelete" data-jddn-confirm="%s">%s</a>',
			esc_url( Donations::action_url( (int) $item->id, 'delete' ) ),
			esc_attr__( 'Delete this donation permanently?', 'jd-donations' ),
			esc_html__( 'Delete', 'jd-donations' )
		);
		return $this->row_actions( $actions );
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
				return (int) $item->id;
			case 'amount':
				$out = esc_html( Money::format( (string) ( (float) $item->amount + (float) $item->fee_amount ), $item->currency ) );
				return 'test' === $item->mode ? $out . ' <span class="description">(' . esc_html__( 'test', 'jd-donations' ) . ')</span>' : $out;
			case 'campaign':
				$title = get_the_title( (int) $item->campaign_id );
				$link  = get_edit_post_link( (int) $item->campaign_id );
				return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
			case 'gateway':
				$gateway = Registry::get( $item->gateway );
				return esc_html( $gateway ? $gateway->title() : $item->gateway );
			case 'status':
				return esc_html( self::statuses()[ $item->status ] ?? $item->status );
			case 'date':
				return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->created_at . ' UTC' ) ) );
		}
		return '';
	}

	private static function current_status(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return isset( self::statuses()[ $status ] ) ? $status : '';
	}
}
