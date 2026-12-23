<?php
/**
 * Dependencies of editor.js (no build step, so this file is written by hand).
 *
 * @package JDDonations
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => (string) @filemtime( __DIR__ . '/editor.js' ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
);
