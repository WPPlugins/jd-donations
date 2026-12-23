<?php
/**
 * Payment Gateways screen: list with enable/disable and ordering, plus one settings
 * screen per gateway (saved through the Settings API like the Settings page).
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Gateways\Registry;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class GatewaysPage {

	const PAGE   = 'jddn-gateways';
	const ACTION = 'jddn_gateway_action';

	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	private static function action_url( string $id, string $do ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => self::ACTION, 'gateway' => $id, 'do' => $do ), admin_url( 'admin-post.php' ) ), self::ACTION . "_{$do}_{$id}" );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id = isset( $_GET['gateway'] ) ? sanitize_key( wp_unslash( $_GET['gateway'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$gateway = $id ? Registry::get( $id ) : null;
		$gateway ? self::render_edit( $gateway ) : self::render_list();
	}

	private static function render_list(): void {
		$currency = (string) Settings::get( 'currency' );
		$ids      = array_keys( Registry::all() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Payment Gateways', 'jd-donations' ); ?></h1>
			<?php if ( isset( $_GET['jddn_msg'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Payment gateways updated.', 'jd-donations' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Enabled gateways are offered on donation forms in this order.', 'jd-donations' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col" style="width:5em"><?php esc_html_e( 'Order', 'jd-donations' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Gateway', 'jd-donations' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'jd-donations' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Mode', 'jd-donations' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'jd-donations' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php
				foreach ( Registry::all() as $gid => $g ) :
					$pos     = array_search( $gid, $ids, true );
					$enabled = Registry::is_enabled( $gid );
					$ready   = $g->is_available( $currency );
					?>
					<tr>
						<td>
							<?php if ( $pos > 0 ) : ?>
								<a href="<?php echo esc_url( self::action_url( $gid, 'up' ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: gateway */ __( 'Move %s up', 'jd-donations' ), $g->title() ) ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></a>
							<?php endif; ?>
							<?php if ( $pos < count( $ids ) - 1 ) : ?>
								<a href="<?php echo esc_url( self::action_url( $gid, 'down' ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: gateway */ __( 'Move %s down', 'jd-donations' ), $g->title() ) ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></a>
							<?php endif; ?>
						</td>
						<td>
							<strong><a href="<?php echo esc_url( self::url( array( 'gateway' => $gid ) ) ); ?>"><?php echo esc_html( $g->title() ); ?></a></strong>
							<code><?php echo esc_html( $gid ); ?></code>
							<br><span class="description"><?php echo esc_html( $g->description() ); ?></span>
						</td>
						<td>
							<?php if ( $enabled && $ready ) : ?>
								<span class="dashicons dashicons-yes-alt" style="color:#00a32a" aria-hidden="true"></span> <?php esc_html_e( 'Enabled', 'jd-donations' ); ?>
							<?php elseif ( $enabled ) : ?>
								<span class="dashicons dashicons-warning" style="color:#dba617" aria-hidden="true"></span>
								<?php
								/* translators: %s: currency code */
								echo esc_html( sprintf( __( 'Enabled, but not shown: add the API keys or check that %s is supported.', 'jd-donations' ), $currency ) );
								?>
							<?php else : ?>
								<span class="dashicons dashicons-minus" aria-hidden="true"></span> <?php esc_html_e( 'Disabled', 'jd-donations' ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo 'offline' === $gid ? '—' : esc_html( $g->is_test_mode() ? __( 'Test', 'jd-donations' ) : __( 'Live', 'jd-donations' ) ); ?></td>
						<td style="text-align:right;white-space:nowrap">
							<a class="button" href="<?php echo esc_url( self::action_url( $gid, $enabled ? 'disable' : 'enable' ) ); ?>"><?php echo esc_html( $enabled ? __( 'Disable', 'jd-donations' ) : __( 'Enable', 'jd-donations' ) ); ?></a>
							<a class="button" href="<?php echo esc_url( self::url( array( 'gateway' => $gid ) ) ); ?>"><?php esc_html_e( 'Settings', 'jd-donations' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function render_edit( \JDDonations\Gateways\Gateway $g ): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $g->title() ); ?></h1>
			<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All payment gateways', 'jd-donations' ); ?></a></p>
			<?php settings_errors(); ?>
			<?php if ( $g->description() ) : ?>
				<p><?php echo esc_html( $g->description() ); ?></p>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( SettingsPage::GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[_tab]" value="<?php echo esc_attr( 'gateway_' . $g->id() ); ?>">
				<table class="form-table" role="presentation">
					<?php
					foreach ( SettingsPage::fields( 'gateway_' . $g->id() ) as $key => $field ) {
						SettingsPage::render_field( $key, $field );
					}
					?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_action(): void {
		$id = isset( $_GET['gateway'] ) ? sanitize_key( wp_unslash( $_GET['gateway'] ) ) : '';
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( self::ACTION . "_{$do}_{$id}" );
		if ( ! current_user_can( 'manage_options' ) || ! Registry::get( $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'jd-donations' ), 403 );
		}

		$enabled = array_values( array_diff( (array) Settings::get( 'enabled_gateways' ), array( $id ) ) );
		$order   = array_keys( Registry::all() );
		$pos     = (int) array_search( $id, $order, true );
		switch ( $do ) {
			case 'enable':
				$enabled[] = $id;
				Settings::update( 'enabled_gateways', $enabled );
				break;
			case 'disable':
				Settings::update( 'enabled_gateways', $enabled );
				break;
			case 'up':
			case 'down':
				$swap = 'up' === $do ? $pos - 1 : $pos + 1;
				if ( isset( $order[ $swap ] ) ) {
					list( $order[ $pos ], $order[ $swap ] ) = array( $order[ $swap ], $order[ $pos ] );
					Settings::update( 'gateway_order', $order );
				}
				break;
		}
		wp_safe_redirect( self::url( array( 'jddn_msg' => 1 ) ) );
		exit;
	}
}
