<?php
/**
 * "Migrate from Joom Donation" tool: connect to the Joomla database, preview, then
 * import campaigns and donations in batches (AJAX) via Migration\JoomImporter.
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Migration\JoomImporter;

defined( 'ABSPATH' ) || exit;

final class Migrate {

	const PAGE    = 'jddn-migrate';
	const CONNECT = 'jddn_migrate_connect';
	const CANCEL  = 'jddn_migrate_cancel';
	const STEP    = 'jddn_migrate_step';

	/** Connection kept per admin for the run; holds the DB password, so it expires and is deleted when done. */
	private static function key(): string {
		return 'jddn_migrate_' . get_current_user_id();
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$run   = get_transient( self::key() );
		$error = get_transient( self::key() . '_error' );
		delete_transient( self::key() . '_error' );
		$last  = (array) get_option( 'jddn_migrate_last', array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Migrate from Joom Donation', 'jd-donations' ); ?></h1>
			<p><?php esc_html_e( 'Copies campaigns, donors and donations from a Joom Donation (Joomla) site. Existing data here is kept, and you can run it again: rows already imported are skipped. No emails are sent.', 'jd-donations' ); ?></p>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( (string) $error ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $run ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CONNECT ); ?>">
					<?php wp_nonce_field( self::CONNECT ); ?>
					<table class="form-table" role="presentation">
						<?php
						$fields = array(
							'host'   => array( __( 'Database host', 'jd-donations' ), 'text', $last['host'] ?? 'localhost', __( 'Usually localhost. Add a port as host:3307.', 'jd-donations' ) ),
							'name'   => array( __( 'Database name', 'jd-donations' ), 'text', $last['name'] ?? '', '' ),
							'user'   => array( __( 'Database username', 'jd-donations' ), 'text', $last['user'] ?? '', '' ),
							'pass'   => array( __( 'Database password', 'jd-donations' ), 'password', '', __( 'Kept only until the migration finishes (at most one hour).', 'jd-donations' ) ),
							'prefix' => array( __( 'Joomla table prefix', 'jd-donations' ), 'text', $last['prefix'] ?? 'jos_', __( 'From the Joomla configuration.php ($dbprefix), e.g. jos_ or abc12_.', 'jd-donations' ) ),
							'root'   => array( __( 'Joomla folder on this server', 'jd-donations' ), 'text', $last['root'] ?? '', __( 'Optional. Only when Joomla is on the same hosting, e.g. /home/user/public_html/joomla. Campaign images are copied from here; leave empty to skip images.', 'jd-donations' ) ),
						);
						foreach ( $fields as $k => $f ) :
							?>
							<tr>
								<th scope="row"><label for="jddn-m-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
								<td>
									<input type="<?php echo esc_attr( $f[1] ); ?>" id="jddn-m-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( (string) $f[2] ); ?>" class="regular-text" autocomplete="<?php echo 'pass' === $k ? 'new-password' : 'off'; ?>" <?php echo in_array( $k, array( 'host', 'name', 'user' ), true ) ? 'required' : ''; ?>>
									<?php if ( $f[3] ) : ?>
										<p class="description"><?php echo esc_html( $f[3] ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Unpaid donations', 'jd-donations' ); ?></th>
							<td><label><input type="checkbox" name="unpaid" value="1" <?php checked( ! empty( $last['unpaid'] ) ); ?>> <?php esc_html_e( 'Also import unpaid (pending) donations', 'jd-donations' ); ?></label></td>
						</tr>
					</table>
					<?php submit_button( __( 'Connect and check', 'jd-donations' ) ); ?>
				</form>
			<?php else : ?>
				<?php $p = $run['preview']; ?>
				<h2><?php esc_html_e( 'Ready to import', 'jd-donations' ); ?></h2>
				<ul class="ul-disc">
					<li><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Campaigns: %s', 'jd-donations' ), number_format_i18n( $p['campaigns'] ) ) ); ?></li>
					<li><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Paid donations: %s', 'jd-donations' ), number_format_i18n( $p['paid'] ) ) ); ?></li>
					<li>
						<?php
						echo esc_html( sprintf( /* translators: %s: number */ __( 'Unpaid donations: %s', 'jd-donations' ), number_format_i18n( $p['unpaid'] ) ) );
						echo ' ' . esc_html( $run['unpaid'] ? __( '(will be imported)', 'jd-donations' ) : __( '(skipped)', 'jd-donations' ) );
						?>
					</li>
					<li><?php echo esc_html( '' !== $run['root'] ? __( 'Campaign images: copied from the Joomla folder', 'jd-donations' ) : __( 'Campaign images: skipped', 'jd-donations' ) ); ?></li>
				</ul>
				<?php if ( $p['currency'] && $p['currency'] !== (string) \JDDonations\Support\Settings::get( 'currency' ) ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php echo esc_html( sprintf( /* translators: 1: Joom currency, 2: site currency */ __( 'Joom Donation uses %1$s but this site uses %2$s. Donations keep their own currency, but campaign totals only count the site currency. Change the currency in Settings first if needed.', 'jd-donations' ), $p['currency'], (string) \JDDonations\Support\Settings::get( 'currency' ) ) ); ?>
					</p></div>
				<?php endif; ?>
				<p>
					<button type="button" class="button button-primary" id="jddn-migrate-start"><?php esc_html_e( 'Start migration', 'jd-donations' ); ?></button>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CANCEL ), self::CANCEL ) ); ?>"><?php esc_html_e( 'Cancel', 'jd-donations' ); ?></a>
				</p>
				<div id="jddn-migrate-progress" hidden>
					<progress max="<?php echo (int) ( $p['paid'] + ( $run['unpaid'] ? $p['unpaid'] : 0 ) ); ?>" value="0" style="width:100%;max-width:480px"></progress>
					<p id="jddn-migrate-status" role="status" aria-live="polite"></p>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Migrate screen only (hook suffix from Menu): the step runner script with its nonce and texts. */
	public static function enqueue(): void {
		wp_enqueue_script( 'jddn-migrate', JDDN_URL . 'assets/js/migrate.js', array(), \JDDonations\Plugin::asset_version( 'assets/js/migrate.js' ), true );
		$config = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'action'  => self::STEP,
			'nonce'   => wp_create_nonce( self::STEP ),
			'text'    => array(
				'campaigns' => __( 'Importing campaigns…', 'jd-donations' ),
				/* translators: %d: number of donations imported so far */
				'donations' => __( 'Importing donations: %d done…', 'jd-donations' ),
				/* translators: 1: campaigns imported, 2: campaign images copied, 3: donations imported, 4: rows skipped */
				'done'      => __( 'Done. Campaigns: %1$d (images: %2$d). Donations: %3$d. Skipped (already imported or invalid): %4$d.', 'jd-donations' ),
				'error'     => __( 'The migration stopped: ', 'jd-donations' ),
			),
		);
		wp_add_inline_script( 'jddn-migrate', 'window.jddnMigrate = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'jd-donations' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$in = array();
		foreach ( array( 'host', 'name', 'user', 'prefix', 'root' ) as $k ) {
			$in[ $k ] = trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) ) );
		}
		$in['unpaid'] = ! empty( $_POST['unpaid'] );
		$pass         = isset( $_POST['pass'] ) && is_string( $_POST['pass'] ) ? wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- passwords are used verbatim.
		// phpcs:enable
		$in['root'] = untrailingslashit( wp_normalize_path( $in['root'] ) );
		update_option( 'jddn_migrate_last', $in, false );

		$error = '';
		if ( '' !== $in['root'] && ! is_readable( $in['root'] . '/configuration.php' ) ) {
			$error = __( 'No Joomla site was found in that folder on this server. Images can only be copied when both sites are on the same hosting; leave the folder empty to skip images.', 'jd-donations' );
		} else {
			$db = JoomImporter::connect( $in['host'], $in['user'], $pass, $in['name'] );
			if ( is_wp_error( $db ) ) {
				$error = $db->get_error_message();
			} else {
				$preview = ( new JoomImporter( $db, $in['prefix'] ) )->preview();
				if ( is_wp_error( $preview ) ) {
					$error = $preview->get_error_message();
				} else {
					set_transient( self::key(), $in + array( 'pass' => $pass, 'preview' => $preview ), HOUR_IN_SECONDS );
				}
			}
		}
		if ( $error ) {
			set_transient( self::key() . '_error', $error, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public static function handle_cancel(): void {
		check_admin_referer( self::CANCEL );
		if ( current_user_can( 'manage_options' ) ) {
			delete_transient( self::key() );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public static function ajax_step(): void {
		check_ajax_referer( self::STEP );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'jd-donations' ), 403 );
		}
		$run = get_transient( self::key() );
		if ( ! $run ) {
			wp_send_json_error( __( 'The connection expired. Please connect again.', 'jd-donations' ) );
		}
		$step = sanitize_key( wp_unslash( $_POST['step'] ?? '' ) );
		if ( 'finish' === $step ) {
			JoomImporter::finish();
			delete_transient( self::key() );
			\JDDonations\Support\Logger::log( 'info', 'migrate', sprintf( 'Joom Donation migration finished by user #%d.', get_current_user_id() ) );
			wp_send_json_success( array() );
		}
		$db = JoomImporter::connect( $run['host'], $run['user'], $run['pass'], $run['name'] );
		if ( is_wp_error( $db ) ) {
			wp_send_json_error( $db->get_error_message() );
		}
		$importer = new JoomImporter( $db, $run['prefix'] );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions -- image copies can be slow.
		}
		if ( 'campaigns' === $step ) {
			wp_send_json_success( $importer->import_campaigns( (string) $run['root'] ) );
		}
		wp_send_json_success( $importer->import_donations( absint( $_POST['after'] ?? 0 ), ! empty( $run['unpaid'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
	}
}
