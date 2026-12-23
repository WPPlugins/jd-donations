<?php
/**
 * Donations admin page and its row actions (mark offline donation received, cancel).
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Emails\Mailer;
use JDDonations\Gateways\Registry;
use JDDonations\Models\Campaign;
use JDDonations\Models\Donation;
use JDDonations\Models\DonorFields;
use JDDonations\Support\Countries;
use JDDonations\Payments\PaymentCompleter;
use JDDonations\Support\Logger;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- queries the plugin's own jddn_* tables; values go through $wpdb->prepare(), only table names are interpolated.

final class Donations {

	const PAGE   = 'jddn-donations';
	const ACTION = 'jddn_donation_action';
	const BULK   = 'jddn_donation_bulk';
	const SAVE   = 'jddn_donation_save';
	const EXPORT = 'jddn_donations_export';

	public static function edit_url( int $id ): string {
		return admin_url( 'admin.php?page=' . self::PAGE . '&action=edit&donation=' . $id );
	}

	/** Field => error message for the edit form. */
	private static function field_errors(): array {
		return array(
			'first_name' => __( 'First name is required.', 'jd-donations' ),
			'last_name'  => __( 'Last name is required.', 'jd-donations' ),
			'email'      => __( 'Please enter a valid email address.', 'jd-donations' ),
			'campaign'   => __( 'Please choose a valid campaign.', 'jd-donations' ),
			'country'    => __( 'Please choose a valid country.', 'jd-donations' ),
			'save'       => __( 'The donation could not be saved.', 'jd-donations' ),
		);
	}

	private static function render_edit( int $id ): void {
		$d = Donation::find( $id );
		if ( ! $d ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Donations', 'jd-donations' ) . '</h1><div class="notice notice-error"><p>' . esc_html__( 'Donation not found.', 'jd-donations' ) . '</p></div></div>';
			return;
		}
		$back   = admin_url( 'admin.php?page=' . self::PAGE );
		$msg    = isset( $_GET['jddn_msg'] ) ? sanitize_key( wp_unslash( $_GET['jddn_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$errs   = isset( $_GET['jddn_err'] ) ? array_filter( explode( ',', sanitize_text_field( wp_unslash( $_GET['jddn_err'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$labels = self::field_errors();
		$dfmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$date   = static function ( $utc ) use ( $dfmt ) {
			return $utc ? wp_date( $dfmt, strtotime( $utc . ' UTC' ) ) : '—';
		};
		$gw        = Registry::get( $d->gateway );
		$campaigns = get_posts(
			array(
				'post_type'      => 'jddn_campaign',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline">
				<?php
				/* translators: %d: donation id */
				echo esc_html( sprintf( __( 'Edit donation #%d', 'jd-donations' ), $id ) );
				?>
			</h1>
			<a href="<?php echo esc_url( $back ); ?>" class="page-title-action"><?php esc_html_e( '← Back to donations', 'jd-donations' ); ?></a>
			<hr class="wp-header-end">
			<?php if ( 'updated' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Donation updated.', 'jd-donations' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $errs ) : ?>
				<div class="notice notice-error"><ul>
					<?php foreach ( $errs as $e ) : ?>
						<?php if ( isset( $labels[ $e ] ) ) : ?>
							<li><?php echo esc_html( $labels[ $e ] ); ?></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE ); ?>">
				<input type="hidden" name="donation" value="<?php echo esc_attr( (string) $id ); ?>">
				<?php wp_nonce_field( self::SAVE . '_' . $id ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Status', 'jd-donations' ); ?></th><td><?php echo esc_html( Donation::statuses()[ $d->status ] ?? $d->status ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Payment method', 'jd-donations' ); ?></th><td><?php echo esc_html( $gw ? $gw->title() : $d->gateway ); ?><?php echo 'test' === $d->mode ? ' (' . esc_html__( 'test', 'jd-donations' ) . ')' : ''; ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Amount', 'jd-donations' ); ?></th><td>
						<?php
						echo esc_html( Money::format( (string) $d->amount, $d->currency ) );
						if ( (float) $d->fee_amount > 0 ) {
							/* translators: %s: formatted fee */
							echo ' ' . esc_html( sprintf( __( '+ %s fee', 'jd-donations' ), Money::format( (string) $d->fee_amount, $d->currency ) ) );
						}
						?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Transaction ID', 'jd-donations' ); ?></th><td><?php echo esc_html( $d->transaction_id ? $d->transaction_id : '—' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Created', 'jd-donations' ); ?></th><td><?php echo esc_html( $date( $d->created_at ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Completed', 'jd-donations' ); ?></th><td><?php echo esc_html( $date( $d->completed_at ) ); ?></td></tr>
					<tr><th scope="row"><label for="jddn-first-name"><?php esc_html_e( 'First name', 'jd-donations' ); ?></label></th><td><input type="text" id="jddn-first-name" name="first_name" class="regular-text" value="<?php echo esc_attr( $d->first_name ); ?>" required></td></tr>
					<tr><th scope="row"><label for="jddn-last-name"><?php esc_html_e( 'Last name', 'jd-donations' ); ?></label></th><td><input type="text" id="jddn-last-name" name="last_name" class="regular-text" value="<?php echo esc_attr( $d->last_name ); ?>" required></td></tr>
					<tr><th scope="row"><label for="jddn-email"><?php esc_html_e( 'Email', 'jd-donations' ); ?></label></th><td><input type="text" id="jddn-email" name="email" class="regular-text" value="<?php echo esc_attr( $d->email ); ?>"></td></tr>
					<?php $jddn_extra = DonorFields::get( $id ); ?>
					<?php foreach ( DonorFields::labels() as $jddn_key => $jddn_label ) : ?>
						<tr><th scope="row"><label for="jddn-<?php echo esc_attr( $jddn_key ); ?>"><?php echo esc_html( $jddn_label ); ?></label></th><td>
						<?php if ( 'country' === $jddn_key ) : ?>
							<select id="jddn-country" name="country">
								<option value=""></option>
								<?php foreach ( Countries::all() as $jddn_code => $jddn_name ) : ?>
									<option value="<?php echo esc_attr( $jddn_code ); ?>" <?php selected( $jddn_extra['country'], $jddn_code ); ?>><?php echo esc_html( $jddn_name ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<input type="text" id="jddn-<?php echo esc_attr( $jddn_key ); ?>" name="<?php echo esc_attr( $jddn_key ); ?>" class="regular-text" value="<?php echo esc_attr( $jddn_extra[ $jddn_key ] ); ?>">
						<?php endif; ?>
						</td></tr>
					<?php endforeach; ?>
					<tr><th scope="row"><label for="jddn-campaign"><?php esc_html_e( 'Campaign', 'jd-donations' ); ?></label></th><td><select id="jddn-campaign" name="campaign">
						<?php foreach ( $campaigns as $c ) : ?>
							<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( (int) $d->campaign_id, $c->ID ); ?>><?php echo esc_html( get_the_title( $c ) ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th scope="row"><label for="jddn-comment"><?php esc_html_e( 'Comment', 'jd-donations' ); ?></label></th><td><textarea id="jddn-comment" name="comment" rows="4" class="large-text"><?php echo esc_textarea( (string) $d->comment ); ?></textarea></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Anonymous', 'jd-donations' ); ?></th><td><label><input type="checkbox" name="anonymous" value="1" <?php checked( (int) $d->anonymous, 1 ); ?>> <?php esc_html_e( 'Hide the donor name on public displays', 'jd-donations' ); ?></label></td></tr>
				</table>
				<?php submit_button( __( 'Update donation', 'jd-donations' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Saves donor details of one donation. The donation row is a snapshot (receipts must not change),
	 * so the shared donor record is deliberately left alone. Status, amount and gateway fields are not editable.
	 */
	public static function handle_save(): void {
		$id = isset( $_POST['donation'] ) ? absint( $_POST['donation'] ) : 0;
		check_admin_referer( self::SAVE . '_' . $id );
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage donations.', 'jd-donations' ), 403 );
		}
		$d = Donation::find( $id );
		if ( ! $d ) {
			wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'jddn_msg' => 'failed' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		$data = array(
			'first_name'  => sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) ),
			'last_name'   => sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) ),
			'email'       => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'campaign_id' => absint( $_POST['campaign'] ?? 0 ),
			'comment'     => sanitize_textarea_field( wp_unslash( $_POST['comment'] ?? '' ) ),
			'anonymous'   => empty( $_POST['anonymous'] ) ? 0 : 1,
		);
		$errors = array();
		foreach ( array( 'first_name', 'last_name' ) as $f ) {
			if ( '' === $data[ $f ] ) {
				$errors[] = $f;
			}
		}
		if ( ! is_email( $data['email'] ) ) {
			$errors[] = 'email';
		}
		if ( 'jddn_campaign' !== get_post_type( $data['campaign_id'] ) ) {
			$errors[] = 'campaign';
		}
		$extra = wp_unslash( array_intersect_key( $_POST, array_flip( DonorFields::KEYS ) ) );
		if ( DonorFields::invalid_country( $extra ) ) {
			$errors[] = 'country';
		}
		if ( ! $errors && ! Donation::update( $id, $data ) ) {
			$errors[] = 'save';
		}

		$args = array(
			'page'     => self::PAGE,
			'action'   => 'edit',
			'donation' => $id,
		);
		if ( $errors ) {
			$args['jddn_err'] = implode( ',', $errors );
		} else {
			DonorFields::save( $id, DonorFields::sanitize( $extra ) );
			$args['jddn_msg'] = 'updated';
			if ( Donation::COMPLETED === $d->status && (int) $d->campaign_id !== $data['campaign_id'] ) {
				Campaign::refresh_cache( (int) $d->campaign_id );
				Campaign::refresh_cache( $data['campaign_id'] );
			}
			Logger::log( 'info', 'admin', sprintf( 'Donor details edited by user #%d.', get_current_user_id() ), array(), $id );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function action_url( int $id, string $do ): string {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::ACTION . '&do=' . $do . '&donation=' . $id ),
			self::ACTION . '_' . $do . '_' . $id
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['action'], $_GET['donation'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) {
			self::render_edit( absint( $_GET['donation'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$table = new DonationsListTable();
		$table->prepare_items();
		$msg = isset( $_GET['jddn_msg'] ) ? sanitize_key( wp_unslash( $_GET['jddn_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Donations', 'jd-donations' ); ?></h1>
			<hr class="wp-header-end">
			<?php if ( 'updated' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Donation updated.', 'jd-donations' ); ?></p></div>
			<?php elseif ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Donations deleted.', 'jd-donations' ); ?></p></div>
			<?php elseif ( 'failed' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'The donation could not be updated. It may have changed in the meantime.', 'jd-donations' ); ?></p></div>
			<?php endif; ?>
			<?php $table->views(); ?>
			<?php self::render_filters( $table ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>">
				<?php wp_nonce_field( self::BULK ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/** Search + campaign + From/To filters (GET) and the CSV export link for the same filters. */
	private static function render_filters( DonationsListTable $table ): void {
		$f         = DonationsListTable::filters();
		$campaigns = get_posts(
			array(
				'post_type'      => 'jddn_campaign',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$export    = wp_nonce_url( add_query_arg( array_filter( array( 'action' => self::EXPORT ) + $f ), admin_url( 'admin-post.php' ) ), self::EXPORT );
		?>
		<form method="get" class="jddn-donation-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<?php if ( '' !== $f['status'] ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>">
			<?php endif; ?>
			<?php $table->search_box( __( 'Search donations', 'jd-donations' ), 'jddn-donation' ); ?>
			<div class="alignleft actions">
				<label class="screen-reader-text" for="jddn-filter-campaign"><?php esc_html_e( 'Filter by campaign', 'jd-donations' ); ?></label>
				<select name="campaign" id="jddn-filter-campaign">
					<option value="0"><?php esc_html_e( 'All campaigns', 'jd-donations' ); ?></option>
					<?php foreach ( $campaigns as $c ) : ?>
						<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( $f['campaign'], $c->ID ); ?>><?php echo esc_html( get_the_title( $c ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="jddn-filter-from"><?php esc_html_e( 'From', 'jd-donations' ); ?></label>
				<input type="date" name="from" id="jddn-filter-from" value="<?php echo esc_attr( $f['from'] ); ?>">
				<label for="jddn-filter-to"><?php esc_html_e( 'To', 'jd-donations' ); ?></label>
				<input type="date" name="to" id="jddn-filter-to" value="<?php echo esc_attr( $f['to'] ); ?>">
				<?php submit_button( __( 'Filter', 'jd-donations' ), '', '', false ); ?>
				<?php if ( $f['campaign'] || $f['from'] || $f['to'] || '' !== $f['s'] ) : ?>
					<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>"><?php esc_html_e( 'Reset', 'jd-donations' ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Export CSV', 'jd-donations' ); ?></a>
			</div>
			<br class="clear">
		</form>
		<?php
	}

	/** Streams the donations matching the current list filters as CSV. */
	public static function handle_export(): void {
		check_admin_referer( self::EXPORT );
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage donations.', 'jd-donations' ), 403 );
		}
		global $wpdb;
		$t                    = Donation::table();
		list( $where, $args ) = DonationsListTable::where( DonationsListTable::filters() );

		$fmt     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$columns = array(
			'id'           => __( 'ID', 'jd-donations' ),
			'created_at'   => __( 'Date', 'jd-donations' ),
			'completed_at' => __( 'Completed', 'jd-donations' ),
			'status'       => __( 'Status', 'jd-donations' ),
			'first_name'   => __( 'First name', 'jd-donations' ),
			'last_name'    => __( 'Last name', 'jd-donations' ),
			'email'        => __( 'Email', 'jd-donations' ),
		) + DonorFields::labels() + array(
			'amount'         => __( 'Amount', 'jd-donations' ),
			'fee_amount'     => __( 'Payment fee', 'jd-donations' ),
			'total'          => __( 'Total', 'jd-donations' ),
			'currency'       => __( 'Currency', 'jd-donations' ),
			'campaign'       => __( 'Campaign', 'jd-donations' ),
			'gateway'        => __( 'Payment method', 'jd-donations' ),
			'transaction_id' => __( 'Transaction ID', 'jd-donations' ),
			'mode'           => __( 'Mode', 'jd-donations' ),
			'anonymous'      => __( 'Anonymous', 'jd-donations' ),
			'comment'        => __( 'Comment', 'jd-donations' ),
		);
		/**
		 * Filters the donations CSV columns: key => header. Fill new keys via jddn_export_row.
		 *
		 * @since 1.0.0
		 */
		$columns = (array) apply_filters( 'jddn_export_columns', $columns );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=donations-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- streams to php://output; UTF-8 BOM so Excel shows accents correctly.
		fputcsv( $out, array_values( $columns ) );

		$money  = static fn( $amount, $currency ) => Money::from_minor( Money::to_minor( (string) $amount, $currency ), $currency );
		$titles = array();
		$last   = PHP_INT_MAX;
		do { // Keyset batches of 500 so big exports never load everything at once.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} AND id < %d ORDER BY id DESC LIMIT 500", array_merge( $args, array( $last ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $rows ) {
				break;
			}
			update_meta_cache( 'jddn_donation', wp_list_pluck( $rows, 'id' ) );
			foreach ( $rows as $d ) {
				$last = (int) $d->id;
				$cid  = (int) $d->campaign_id;
				if ( ! isset( $titles[ $cid ] ) ) {
					$titles[ $cid ] = get_the_title( $cid );
				}
				$gw    = Registry::get( $d->gateway );
				$extra = DonorFields::get( $last );
				if ( '' !== $extra['country'] ) {
					$extra['country'] = Countries::all()[ $extra['country'] ] ?? $extra['country'];
				}
				$row = array(
					'id'           => $last,
					'created_at'   => wp_date( $fmt, strtotime( $d->created_at . ' UTC' ) ),
					'completed_at' => $d->completed_at ? wp_date( $fmt, strtotime( $d->completed_at . ' UTC' ) ) : '',
					'status'       => Donation::statuses()[ $d->status ] ?? $d->status,
					'first_name'   => $d->first_name,
					'last_name'    => $d->last_name,
					'email'        => $d->email,
				) + $extra + array(
					'amount'         => $money( $d->amount, $d->currency ),
					'fee_amount'     => $money( $d->fee_amount, $d->currency ),
					'total'          => $money( (float) $d->amount + (float) $d->fee_amount, $d->currency ),
					'currency'       => $d->currency,
					'campaign'       => $titles[ $cid ],
					'gateway'        => $gw ? $gw->title() : $d->gateway,
					'transaction_id' => (string) $d->transaction_id,
					'mode'           => $d->mode,
					'anonymous'      => $d->anonymous ? __( 'Yes', 'jd-donations' ) : '',
					'comment'        => (string) $d->comment,
				);
				/**
				 * Filters one CSV row (column key => value) before it is written.
				 *
				 * @since 1.0.0
				 * @param array  $row      Values keyed like jddn_export_columns.
				 * @param object $donation Donation row.
				 */
				$row  = (array) apply_filters( 'jddn_export_row', $row, $d );
				$line = array();
				foreach ( array_keys( $columns ) as $key ) {
					$line[] = self::csv_cell( (string) ( $row[ $key ] ?? '' ) );
				}
				fputcsv( $out, $line );
			}
		} while ( count( $rows ) === 500 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream, not a file.
		exit;
	}

	/** Neutralises spreadsheet formulas (CSV injection): cells starting with = + - @ tab or CR get a leading quote. */
	public static function csv_cell( string $value ): string {
		return '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ? "'" . $value : $value;
	}

	public static function handle_action(): void {
		$id = isset( $_GET['donation'] ) ? absint( $_GET['donation'] ) : 0;
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( self::ACTION . '_' . $do . '_' . $id );
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage donations.', 'jd-donations' ), 403 );
		}

		$d  = Donation::find( $id );
		$ok = false;
		if ( $d && 'complete' === $do && 'offline' === $d->gateway ) {
			// For offline donations the admin is the payment confirmation.
			$ok = PaymentCompleter::complete( $id, null, (string) ( (float) $d->amount + (float) $d->fee_amount ), $d->currency );
		} elseif ( $d && 'delete' === $do ) {
			$ok = Donation::delete( $id );
			if ( $ok ) {
				Logger::log( 'info', 'admin', sprintf( 'Donation #%d deleted by user #%d.', $id, get_current_user_id() ) );
			}
			$do = '';
		} elseif ( $d && 'cancel' === $do ) {
			$ok = PaymentCompleter::cancel( $id );
		} elseif ( $d && 'resend' === $do && Donation::COMPLETED === $d->status ) {
			$ok = Mailer::send( 'donor_receipt', $d, true );
		}
		if ( $ok && '' !== $do ) {
			Logger::log( 'info', 'admin', sprintf( 'Action "%s" by user #%d.', $do, get_current_user_id() ), array(), $id );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'jddn_msg' => $ok ? 'updated' : 'failed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Bulk actions are posted back to the list page itself; runs on admin_init, before any output. */
	public static function handle_bulk(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) || ! isset( $_GET['page'], $_POST['_wpnonce'] ) || self::PAGE !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		check_admin_referer( self::BULK );
		if ( ! current_user_can( 'manage_jddn_donations' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage donations.', 'jd-donations' ), 403 );
		}
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '-1';
		if ( '-1' === $action && isset( $_POST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}
		$ids    = isset( $_POST['donation'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['donation'] ) ) : array();
		$ok     = false;
		if ( 'delete' === $action && $ids ) {
			$ok = true;
			foreach ( array_unique( $ids ) as $id ) {
				if ( Donation::delete( $id ) ) {
					Logger::log( 'info', 'admin', sprintf( 'Donation #%d deleted by user #%d.', $id, get_current_user_id() ) );
				}
			}
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'jddn_msg' => $ok ? 'deleted' : 'failed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
