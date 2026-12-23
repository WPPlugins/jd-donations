<?php
/**
 * Settings screen (tabs) on top of the WordPress Settings API.
 * One schema (fields()) drives rendering and sanitizing.
 *
 * @package JDDonations
 */

namespace JDDonations\Admin;

use JDDonations\Emails\Mailer;
use JDDonations\Gateways\Registry;
use JDDonations\Support\Currencies;
use JDDonations\Support\Money;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	const PAGE  = 'jddn-settings';
	const GROUP = 'jddn_settings_group';

	public static function register(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
	}

	public static function tabs(): array {
		/**
		 * Filters settings tabs: slug => label.
		 *
		 * @since 1.0.0
		 */
		return (array) apply_filters(
			'jddn_settings_tabs',
			array(
				'general'  => __( 'General', 'jd-donations' ),
				'form'     => __( 'Form & spam', 'jd-donations' ),
				'emails'   => __( 'Emails', 'jd-donations' ),
				'advanced' => __( 'Advanced', 'jd-donations' ),
			)
		);
	}

	/**
	 * Field schema for a tab: key => [type, label, desc?, options?, placeholder?, section?].
	 * Types: text, email, emails, textarea, html, checkbox, number, select, page, separator, gateway.
	 */
	public static function fields( string $tab ): array {
		$fields = array();
		switch ( $tab ) {
			case 'general':
				$currencies = array();
				foreach ( Currencies::all() as $code => $c ) {
					$currencies[ $code ] = $code . ' (' . $c[0] . ')';
				}
				$fields = array(
					'currency'          => array(
						'type'    => 'select',
						'label'   => __( 'Currency', 'jd-donations' ),
						'options' => $currencies,
						'desc'    => __( 'Changing the currency does not convert existing donations or campaign amounts.', 'jd-donations' ),
					),
					'currency_position' => array(
						'type'    => 'select',
						'label'   => __( 'Currency symbol position', 'jd-donations' ),
						'options' => array(
							'before' => __( 'Before the amount ($10)', 'jd-donations' ),
							'after'  => __( 'After the amount (10 $)', 'jd-donations' ),
						),
					),
					'decimal_sep'       => array(
						'type'  => 'separator',
						'label' => __( 'Decimal separator', 'jd-donations' ),
					),
					'thousand_sep'      => array(
						'type'  => 'separator',
						'label' => __( 'Thousands separator', 'jd-donations' ),
						'desc'  => __( 'One character, e.g. a comma, dot or space. May be empty.', 'jd-donations' ),
					),
					'confirmation_page' => array(
						'type'  => 'page',
						'label' => __( 'Thank-you page', 'jd-donations' ),
						'desc'  => __( 'Must contain the [jddn_confirmation] shortcode.', 'jd-donations' ),
					),
				);
				break;

			case 'form':
				$fields = array(
					'auto_insert_form'            => array(
						'type'  => 'checkbox',
						'label' => __( 'Show the form on campaign pages', 'jd-donations' ),
						'desc'  => __( 'Otherwise place it with the [jddn_donation_form] shortcode.', 'jd-donations' ),
					),
					'fee_donor_choice'            => array(
						'type'  => 'checkbox',
						'label' => __( 'Payment fee', 'jd-donations' ),
						'text'  => __( 'Let donors choose whether to cover the payment fee', 'jd-donations' ),
						'desc'  => __( 'When off, the fee set on each payment gateway (Payment Gateways screen) is always added to the donation.', 'jd-donations' ),
					),
					'default_country'             => array(
						'type'    => 'select',
						'label'   => __( 'Default country', 'jd-donations' ),
						'desc'    => __( 'Preselected in the donation form\'s Country field.', 'jd-donations' ),
						'options' => array( '' => __( '— None —', 'jd-donations' ) ) + \JDDonations\Support\Countries::all(),
					),
					'privacy_consent'             => array(
						'type'  => 'checkbox',
						'label' => __( 'Require privacy consent', 'jd-donations' ),
						'desc'  => __( 'Links to the privacy policy page set in Settings → Privacy.', 'jd-donations' ),
					),
					'donor_wall_anonymous_amount' => array(
						'type'  => 'checkbox',
						'label' => __( 'Donor wall', 'jd-donations' ),
						'text'  => __( 'Show the amount of anonymous donations', 'jd-donations' ),
						'desc'  => __( 'Anonymous donors always appear as "Anonymous".', 'jd-donations' ),
					),
					'store_ip'                    => array(
						'type'  => 'checkbox',
						'label' => __( 'Store donor IP address', 'jd-donations' ),
					),
					'min_form_seconds'            => array(
						'type'  => 'number',
						'label' => __( 'Minimum time to fill the form (seconds)', 'jd-donations' ),
						'desc'  => __( 'Faster submissions are treated as spam bots. 0 disables the check.', 'jd-donations' ),
					),
					'rate_limit'                  => array(
						'type'  => 'number',
						'label' => __( 'Max submissions per IP per 10 minutes', 'jd-donations' ),
					),
				);
				break;

			default:
				// Gateway edit screens (Payment Gateways page) post tab "gateway_<id>".
				$gateway = 0 === strpos( $tab, 'gateway_' ) ? Registry::get( substr( $tab, 8 ) ) : null;
				if ( $gateway ) {
					$fields = array(
						'gateway_enabled' => array(
							'type'    => 'gateway',
							'label'   => __( 'Enabled', 'jd-donations' ),
							'gateway' => $gateway->id(),
						),
					) + $gateway->settings_fields();
				}
				break;

			case 'emails':
				$fields = array(
					'email_from_name'        => array(
						'type'  => 'text',
						'label' => __( 'From name', 'jd-donations' ),
						'desc'  => __( 'Leave empty to use the site title.', 'jd-donations' ),
					),
					'email_from_address'     => array(
						'type'  => 'email',
						'label' => __( 'From address', 'jd-donations' ),
						'desc'  => __( 'Leave empty to let WordPress or your SMTP plugin decide (recommended).', 'jd-donations' ),
					),
					'admin_email_recipients' => array(
						'type'  => 'emails',
						'label' => __( 'Admin notification recipients', 'jd-donations' ),
						'desc'  => __( 'Comma-separated. Leave empty to use the site admin email.', 'jd-donations' ),
					),
				);
				foreach ( Mailer::types() as $type => $t ) {
					$fields[ "email_{$type}_enabled" ] = array(
						'type'    => 'checkbox',
						'label'   => ucwords( str_replace( '_', ' ', $type ) ),
						'desc'    => __( 'Send this email', 'jd-donations' ),
						'section' => true,
					);
					$fields[ "email_{$type}_subject" ] = array(
						'type'        => 'text',
						'label'       => __( 'Subject', 'jd-donations' ),
						'placeholder' => $t['subject'],
					);
					$fields[ "email_{$type}_body" ]    = array(
						'type'        => 'html',
						'label'       => __( 'Body', 'jd-donations' ),
						'placeholder' => $t['body'],
						'desc'        => __( 'Leave subject and body empty to use the default text (shown greyed out), translated into the donor\'s language.', 'jd-donations' ),
					);
				}
				break;

			case 'advanced':
				$fields = array(
					'abandon_after_hours'      => array(
						'type'  => 'number',
						'label' => __( 'Mark unpaid online donations abandoned after (hours)', 'jd-donations' ),
					),
					'delete_data_on_uninstall' => array(
						'type'  => 'checkbox',
						'label' => __( 'Delete all data when the plugin is deleted', 'jd-donations' ),
						'desc'  => __( 'Removes donations, donors, campaigns and settings permanently. Cannot be undone.', 'jd-donations' ),
					),
				);
				break;
		}

		/**
		 * Filters the fields of a settings tab.
		 *
		 * @since 1.0.0
		 */
		return (array) apply_filters( 'jddn_settings_fields', $fields, $tab );
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'general';
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'JD Donations Settings', 'jd-donations' ); ?></h1>
			<?php settings_errors(); ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array(
'page' => self::PAGE,
'tab'  => $slug
), admin_url( 'admin.php' ) ) ); ?>" class="nav-tab<?php echo $slug === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $slug === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[_tab]" value="<?php echo esc_attr( $tab ); ?>">
				<table class="form-table" role="presentation">
					<?php
					foreach ( self::fields( $tab ) as $key => $field ) {
						self::render_field( $key, $field );
					}
					?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function render_field( string $key, array $f ): void {
		$name  = Settings::OPTION . '[' . $key . ']';
		$id    = 'jddn-' . str_replace( '_', '-', $key );
		$value = Settings::get( $key );
		$const = 'JDDN_' . strtoupper( $key );
		$fixed = defined( $const );

		if ( ! empty( $f['section'] ) ) {
			echo '<tr><th colspan="2"><h2 style="margin:1em 0 0">' . esc_html( $f['label'] ) . '</h2></th></tr>';
		}
		echo '<tr><th scope="row">';
		if ( ! empty( $f['section'] ) ) {
			esc_html_e( 'Enabled', 'jd-donations' );
		} else {
			echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . '</label>';
		}
		echo '</th><td>';

		switch ( $f['type'] ) {
			case 'gateway':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( Registry::is_enabled( $f['gateway'] ), true, false ) . '> ';
				esc_html_e( 'Show this payment method on donation forms', 'jd-donations' );
				echo '</label>';
				break;
			case 'password':
				echo '<input type="password" autocomplete="new-password" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text"' . disabled( $fixed, true, false ) . '>';
				break;
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $value, true, false ) . disabled( $fixed, true, false ) . '> ';
				echo esc_html( empty( $f['section'] ) ? ( $f['text'] ?? $f['label'] ) : $f['desc'] ) . '</label>';
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . disabled( $fixed, true, false ) . '>';
				foreach ( $f['options'] as $opt => $label ) {
					echo '<option value="' . esc_attr( (string) $opt ) . '"' . selected( (string) $value, (string) $opt, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'id'                => esc_attr( $id ),
						'name'              => esc_attr( $name ),
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( '— Select —', 'jd-donations' ),
						'option_none_value' => '0',
					)
				);
				break;
			case 'textarea':
			case 'html':
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="6" class="large-text code" placeholder="' . esc_attr( $f['placeholder'] ?? '' ) . '"' . disabled( $fixed, true, false ) . '>' . esc_textarea( (string) $value ) . '</textarea>';
				break;
			case 'decimal':
				echo '<input type="text" inputmode="decimal" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="small-text"' . disabled( $fixed, true, false ) . '>';
				break;
			case 'number':
				echo '<input type="number" min="0" step="1" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="small-text"' . disabled( $fixed, true, false ) . '>';
				break;
			case 'separator':
				echo '<input type="text" maxlength="1" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="small-text"' . disabled( $fixed, true, false ) . '>';
				break;
			default: // text, email, emails.
				echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" class="regular-text" placeholder="' . esc_attr( $f['placeholder'] ?? '' ) . '"' . disabled( $fixed, true, false ) . '>';
		}
		if ( $fixed ) {
			/* translators: %s: PHP constant name */
			echo '<p class="description">' . esc_html( sprintf( __( 'Set by the %s constant in wp-config.php.', 'jd-donations' ), $const ) ) . '</p>';
		} elseif ( ! empty( $f['desc'] ) && empty( $f['section'] ) ) {
			echo '<p class="description">' . esc_html( $f['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Sanitizer of the jddn_settings option (register_setting). Every branch returns schema-checked values only.
	 * - Settings forms post one tab plus "_tab": only that tab's fields change, the other tabs keep their stored values.
	 * - "_tab" present but not a known tab (or not a string), or the user cannot manage options: nothing changes.
	 * - No "_tab" (programmatic update_option()/add_option(), e.g. installer, Settings::update()): every key is
	 *   sanitized by its field type, internal lists are checked against registered gateways; unknown keys are dropped
	 *   unless the same value is already stored.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize( $input ): array {
		$out = (array) get_option( Settings::OPTION, array() );
		if ( ! is_array( $input ) ) {
			return $out;
		}
		if ( ! array_key_exists( '_tab', $input ) ) {
			return self::sanitize_all( $input );
		}
		$tab = is_string( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';
		if ( '' === $tab || ! current_user_can( 'manage_options' ) || ( ! isset( self::tabs()[ $tab ] ) && ! self::fields( $tab ) ) ) {
			return $out;
		}

		foreach ( self::fields( $tab ) as $key => $f ) {
			if ( ! defined( 'JDDN_' . strtoupper( $key ) ) ) {
				$out = self::sanitize_field( $key, $f, $input[ $key ] ?? null, $out );
			}
		}

		if ( 'general' === $tab && ( $out['decimal_sep'] ?? '.' ) === ( $out['thousand_sep'] ?? ',' ) ) {
			add_settings_error( Settings::OPTION, 'jddn_sep', __( 'The decimal and thousands separators must be different. The thousands separator was cleared.', 'jd-donations' ) );
			$out['thousand_sep'] = '';
		}
		if ( 'general' === $tab && '' === ( $out['decimal_sep'] ?? '' ) ) {
			$out['decimal_sep'] = '.';
		}
		return $out;
	}

	/** Full-array save without "_tab": sanitizes each known key, drops new unknown ones. */
	private static function sanitize_all( array $input ): array {
		$schema   = array();
		$gateways = array_keys( Registry::all() );
		foreach ( array_keys( self::tabs() ) as $tab ) {
			$schema += self::fields( (string) $tab );
		}
		foreach ( $gateways as $id ) {
			$schema += self::fields( 'gateway_' . $id );
		}
		$defaults = Settings::defaults();
		$stored   = (array) get_option( Settings::OPTION, array() );

		$out = array();
		foreach ( $input as $key => $raw ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			if ( 'enabled_gateways' === $key || 'gateway_order' === $key ) {
				// Gateway id lists: only ids of registered gateways, in the given order.
				$ids         = array_map( 'sanitize_key', array_filter( (array) $raw, 'is_string' ) );
				$out[ $key ] = array_values( array_unique( array_intersect( $ids, $gateways ) ) );
			} elseif ( isset( $schema[ $key ]['type'] ) && 'gateway' !== $schema[ $key ]['type'] ) {
				$out = self::sanitize_field( $key, $schema[ $key ], $raw, $out );
			} elseif ( array_key_exists( $key, $defaults ) && ! is_array( $defaults[ $key ] ) ) {
				// Built-in keys without a form field (page ids created by the installer).
				$out[ $key ] = is_int( $defaults[ $key ] ) ? absint( is_scalar( $raw ) ? $raw : 0 ) : sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
			} elseif ( array_key_exists( $key, $stored ) && $stored[ $key ] === $raw ) {
				// Unknown key already stored with this exact value (older version, inactive add-on): kept untouched, never accepted new.
				$out[ $key ] = $raw;
			}
		}
		return $out;
	}

	/**
	 * Sanitizes one field by its schema type and writes it into $out.
	 *
	 * @param string $key Setting key.
	 * @param array  $f   Field schema.
	 * @param mixed  $raw Submitted value.
	 * @param array  $out Settings being built.
	 */
	private static function sanitize_field( string $key, array $f, $raw, array $out ): array {
		$raw = is_scalar( $raw ) ? $raw : null; // Arrays/objects are never valid for a single field.
		switch ( $f['type'] ) {
			case 'gateway':
				$ids                     = array_diff( (array) ( $out['enabled_gateways'] ?? Settings::get( 'enabled_gateways' ) ), array( $f['gateway'] ) );
				$out['enabled_gateways'] = array_values( empty( $raw ) ? $ids : array_merge( $ids, array( $f['gateway'] ) ) );
				break;
			case 'checkbox':
				$out[ $key ] = empty( $raw ) ? 0 : 1;
				break;
			case 'number':
			case 'page':
				$out[ $key ] = absint( $raw );
				break;
			case 'decimal':
				// Always a dot here (admin value, not donor input); a comma is accepted as a typo-friendly alias.
				$out[ $key ] = Money::parse( str_replace( ',', '.', trim( (string) $raw ) ) ) ?? '0';
				break;
			case 'select':
				$out[ $key ] = isset( $f['options'][ (string) $raw ] ) ? (string) $raw : ( $out[ $key ] ?? Settings::get( $key ) );
				break;
			case 'separator':
				// Kept untrimmed so a space is a valid separator; letters, digits and markup are not.
				$sep         = mb_substr( (string) $raw, 0, 1 );
				$out[ $key ] = preg_match( '/^[^\p{L}\p{N}<>"\'&]?$/u', $sep ) ? $sep : ( $out[ $key ] ?? Settings::get( $key, '' ) );
				break;
			case 'email':
				$out[ $key ] = sanitize_email( (string) $raw );
				break;
			case 'emails':
				$list        = array_filter( array_map( 'sanitize_email', explode( ',', (string) $raw ) ), 'is_email' );
				$out[ $key ] = implode( ', ', $list );
				break;
			case 'textarea':
				$out[ $key ] = sanitize_textarea_field( (string) $raw );
				break;
			case 'html':
				$out[ $key ] = wp_kses_post( (string) $raw );
				break;
			default: // text, password.
				$out[ $key ] = sanitize_text_field( (string) $raw );
		}
		return $out;
	}
}
