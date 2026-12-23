<?php
/**
 * "Donation settings" meta box on the campaign edit screen.
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Models\Campaign;
use JDDonations\Support\Money;

defined( 'ABSPATH' ) || exit;

final class CampaignMetaBox {

	public static function register(): void {
		add_action( 'add_meta_boxes_' . Campaign::POST_TYPE, array( self::class, 'add' ) );
		add_filter( 'parent_file', array( self::class, 'parent_file' ) );
		add_filter( 'submenu_file', array( self::class, 'submenu_file' ) );
		add_action( 'save_post_' . Campaign::POST_TYPE, array( self::class, 'save' ) );
	}

	/** Keep the JD Donations menu open (and Campaigns highlighted) while editing a campaign. */
	public static function parent_file( $parent_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && Campaign::POST_TYPE === $screen->post_type ? Menu::SLUG : $parent_file;
	}

	public static function submenu_file( $submenu_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && Campaign::POST_TYPE === $screen->post_type ? 'edit.php?post_type=' . Campaign::POST_TYPE : $submenu_file;
	}

	public static function list_url(): string {
		return admin_url( 'edit.php?post_type=' . Campaign::POST_TYPE );
	}

	public static function add(): void {
		add_meta_box( 'jddn_campaign_settings', __( 'Donation settings', 'jd-donations' ), array( self::class, 'render' ), Campaign::POST_TYPE, 'normal', 'high' );
	}

	public static function render( \WP_Post $post ): void {
		$id      = (int) $post->ID;
		$amounts = array();
		foreach ( (array) Campaign::get( $id, 'amounts' ) as $a ) {
			$amounts[] = $a['amount'] . ( '' !== $a['label'] ? '|' . $a['label'] : '' );
		}
		$num = static function ( $key ) use ( $id ) {
			$v = (float) Campaign::get( $id, $key );
			return $v > 0 ? (string) $v : '';
		};
		wp_nonce_field( 'jddn_campaign_meta', 'jddn_campaign_nonce' );
		?>
		<p>
			<a href="<?php echo esc_url( self::list_url() ); ?>">&larr; <?php esc_html_e( 'Back to campaigns', 'jd-donations' ); ?></a>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="jddn_goal"><?php esc_html_e( 'Goal', 'jd-donations' ); ?></label></th>
				<td><input type="number" step="any" min="0" id="jddn_goal" name="jddn[goal]" value="<?php echo esc_attr( $num( 'goal' ) ); ?>"></td>
			</tr>
			<tr>
				<th><label for="jddn_end_date"><?php esc_html_e( 'End date', 'jd-donations' ); ?></label></th>
				<td><input type="date" id="jddn_end_date" name="jddn[end_date]" value="<?php echo esc_attr( (string) Campaign::get( $id, 'end_date' ) ); ?>"></td>
			</tr>
			<tr>
				<th><label for="jddn_amounts"><?php esc_html_e( 'Preset amounts', 'jd-donations' ); ?></label></th>
				<td>
					<textarea id="jddn_amounts" name="jddn[amounts]" rows="4" cols="40"><?php echo esc_textarea( implode( "\n", $amounts ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One per line. Optional label after a pipe, e.g. 50|Feeds a family for a week', 'jd-donations' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="jddn_default_amount"><?php esc_html_e( 'Default amount', 'jd-donations' ); ?></label></th>
				<td><input type="number" step="any" min="0" id="jddn_default_amount" name="jddn[default_amount]" value="<?php echo esc_attr( $num( 'default_amount' ) ); ?>"></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Custom amount', 'jd-donations' ); ?></th>
				<td><label><input type="checkbox" name="jddn[allow_custom]" value="1" <?php checked( (bool) Campaign::get( $id, 'allow_custom' ) ); ?>> <?php esc_html_e( 'Let donors enter their own amount', 'jd-donations' ); ?></label></td>
			</tr>
			<tr>
				<th><label for="jddn_min_amount"><?php esc_html_e( 'Minimum / maximum', 'jd-donations' ); ?></label></th>
				<td>
					<input type="number" step="any" min="0" id="jddn_min_amount" name="jddn[min_amount]" value="<?php echo esc_attr( $num( 'min_amount' ) ); ?>" aria-label="<?php esc_attr_e( 'Minimum amount', 'jd-donations' ); ?>">
					&ndash;
					<input type="number" step="any" min="0" name="jddn[max_amount]" value="<?php echo esc_attr( $num( 'max_amount' ) ); ?>" aria-label="<?php esc_attr_e( 'Maximum amount', 'jd-donations' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty for no limit.', 'jd-donations' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Goal reached', 'jd-donations' ); ?></th>
				<td><label><input type="checkbox" name="jddn[close_on_goal]" value="1" <?php checked( (bool) Campaign::get( $id, 'close_on_goal' ) ); ?>> <?php esc_html_e( 'Stop accepting donations when the goal is reached', 'jd-donations' ); ?></label></td>
			</tr>
			<?php
			/**
			 * Add rows to the campaign settings table.
			 *
			 * @since 1.0.0
			 * @param \WP_Post $post Campaign.
			 */
			do_action( 'jddn_campaign_meta_box_fields', $post );
			?>
		</table>
		<?php
	}

	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jddn_campaign_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['jddn_campaign_nonce'] ) ), 'jddn_campaign_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['jddn'] ) ? (array) wp_unslash( $_POST['jddn'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.

		foreach ( array( 'goal', 'default_amount', 'min_amount', 'max_amount' ) as $key ) {
			update_post_meta( $post_id, '_jddn_' . $key, (float) Money::parse( $in[ $key ] ?? '' ) );
		}

		$end = sanitize_text_field( $in['end_date'] ?? '' );
		update_post_meta( $post_id, '_jddn_end_date', preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ? $end : '' );

		$amounts = array();
		foreach ( preg_split( '/\R/', (string) ( $in['amounts'] ?? '' ) ) as $line ) {
			$parts  = explode( '|', $line, 2 );
			$amount = Money::parse( $parts[0] );
			if ( null !== $amount && (float) $amount > 0 ) {
				$amounts[] = array(
					'amount' => $amount,
					'label'  => sanitize_text_field( $parts[1] ?? '' ),
				);
			}
		}
		update_post_meta( $post_id, '_jddn_amounts', $amounts );

		update_post_meta( $post_id, '_jddn_allow_custom', ! empty( $in['allow_custom'] ) );
		update_post_meta( $post_id, '_jddn_close_on_goal', ! empty( $in['close_on_goal'] ) );

		/**
		 * Fires after campaign donation settings are saved. Add-ons save their fields here.
		 *
		 * @since 1.0.0
		 * @param int $post_id Campaign id.
		 */
		do_action( 'jddn_save_campaign_meta', $post_id );
	}
}
