<?php
/**
 * Classic widget for the donation thermometer (sidebars in classic themes, and the Legacy Widget block).
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

defined( 'ABSPATH' ) || exit;

final class ThermometerWidget extends \WP_Widget {

	const CHECKS = array( 'show_title', 'show_stats', 'show_button' );

	public function __construct() {
		parent::__construct(
			'jddn_thermometer',
			__( 'Donation Thermometer', 'jd-donations' ),
			array(
				'description'                 => __( 'Goal thermometer for JD Donations campaigns.', 'jd-donations' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * @param array $args     Sidebar markup.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$instance = array_merge( array( 'title' => '' ), Thermometer::DEFAULTS, (array) $instance );
		$title    = apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( '' !== $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		echo Thermometer::render( $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * @param array $new_instance Submitted values.
	 * @param array $old_instance Previous values.
	 */
	public function update( $new_instance, $old_instance ) {
		$out = array(
			'title'     => sanitize_text_field( $new_instance['title'] ?? '' ),
			'campaigns' => implode( ',', array_filter( array_map( 'absint', explode( ',', (string) ( $new_instance['campaigns'] ?? '' ) ) ) ) ),
			'color'     => sanitize_hex_color( $new_instance['color'] ?? '' ) ?: Thermometer::DEFAULTS['color'],
			'color2'    => sanitize_hex_color( $new_instance['color2'] ?? '' ) ?: Thermometer::DEFAULTS['color2'],
		);
		foreach ( self::CHECKS as $key ) {
			$out[ $key ] = empty( $new_instance[ $key ] ) ? 0 : 1;
		}
		return $out;
	}

	/** @param array $instance Saved settings. */
	public function form( $instance ) {
		$instance = array_merge( array( 'title' => '' ), Thermometer::DEFAULTS, (array) $instance );
		$labels   = array(
			'show_title'  => __( 'Show campaign title', 'jd-donations' ),
			'show_stats'  => __( 'Show statistics boxes', 'jd-donations' ),
			'show_button' => __( 'Show Donate button', 'jd-donations' ),
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'jd-donations' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $instance['title'] ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'campaigns' ) ); ?>"><?php esc_html_e( 'Campaign IDs:', 'jd-donations' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'campaigns' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'campaigns' ) ); ?>" value="<?php echo esc_attr( $instance['campaigns'] ); ?>" placeholder="1,3">
			<small><?php esc_html_e( 'Comma separated. Leave empty to show every open campaign that has a goal.', 'jd-donations' ); ?></small>
		</p>
		<?php foreach ( $labels as $key => $label ) : ?>
			<p>
				<input type="checkbox" class="checkbox" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" value="1" <?php checked( (int) $instance[ $key ], 1 ); ?>>
				<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			</p>
		<?php endforeach; ?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'color' ) ); ?>"><?php esc_html_e( 'Main color:', 'jd-donations' ); ?></label>
			<input type="color" id="<?php echo esc_attr( $this->get_field_id( 'color' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'color' ) ); ?>" value="<?php echo esc_attr( $instance['color'] ); ?>">
			<label for="<?php echo esc_attr( $this->get_field_id( 'color2' ) ); ?>"><?php esc_html_e( 'Gradient color:', 'jd-donations' ); ?></label>
			<input type="color" id="<?php echo esc_attr( $this->get_field_id( 'color2' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'color2' ) ); ?>" value="<?php echo esc_attr( $instance['color2'] ); ?>">
		</p>
		<?php
	}
}
