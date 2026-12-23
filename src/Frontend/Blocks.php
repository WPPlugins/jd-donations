<?php
/**
 * Blocks jd-donations/donation-form, campaign-progress and donor-wall: server-rendered through the
 * same code as their shortcodes, one shared plain-JS editor script (no build step).
 * The thermometer block registers itself in Thermometer.
 *
 * @package JDDonations
 */

namespace JDDonations\Frontend;

use JDDonations\Plugin;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	const NAMES = array( 'donation-form', 'campaign-progress', 'donor-wall' );

	public static function register(): void {
		// Same handle and file the shortcodes enqueue, registered here so block.json can name it as editorStyle.
		wp_register_style( 'jddn-form', JDDN_URL . 'assets/css/form.css', array(), Plugin::asset_version( 'assets/css/form.css' ) );
		wp_register_script(
			'jddn-blocks-editor',
			JDDN_URL . 'blocks/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-server-side-render' ),
			Plugin::asset_version( 'blocks/editor.js' ),
			true
		);
		wp_set_script_translations( 'jddn-blocks-editor', 'jd-donations', JDDN_DIR . 'languages' );
		foreach ( self::NAMES as $name ) {
			register_block_type( JDDN_DIR . 'blocks/' . $name );
		}
	}

	/** Wraps rendered block output; nothing at all when the shortcode renders nothing. */
	public static function wrap( string $html ): string {
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}
}
