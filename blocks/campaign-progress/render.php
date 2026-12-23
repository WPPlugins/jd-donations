<?php
/**
 * Server render of the jd-donations/campaign-progress block.
 *
 * @package JDDonations
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \JDDonations\Frontend\Blocks::wrap( \JDDonations\Frontend\Campaigns::progress_shortcode( array( 'campaign' => $attributes['campaign'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their output; core escapes the wrapper attributes.
