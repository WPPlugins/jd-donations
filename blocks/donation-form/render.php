<?php
/**
 * Server render of the jd-donations/donation-form block.
 *
 * @package JDDonations
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \JDDonations\Frontend\Blocks::wrap( \JDDonations\Frontend\Form::shortcode( array( 'campaign' => $attributes['campaign'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their output; core escapes the wrapper attributes.
