<?php
/**
 * Renders templates/, overridable from the theme at yourtheme/jd-donations/.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

defined( 'ABSPATH' ) || exit;

final class Template {

	/** @param array $vars Available inside the template as $vars. */
	public static function render( string $name, array $vars = array() ): string {
		$path = locate_template( 'jd-donations/' . $name );
		if ( ! $path ) {
			$path = JDDN_DIR . 'templates/' . $name;
		}
		/**
		 * Filters the resolved template path.
		 *
		 * @since 1.0.0
		 */
		$path = (string) apply_filters( 'jddn_template_path', $path, $name );
		if ( ! is_file( $path ) ) {
			return '';
		}
		ob_start();
		include $path;
		return (string) ob_get_clean();
	}
}
