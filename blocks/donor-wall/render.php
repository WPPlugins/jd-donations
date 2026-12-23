<?php
/**
 * Server render of the jd-donations/donor-wall block.
 *
 * @package JDDonations
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \JDDonations\Frontend\Blocks::wrap( \JDDonations\Frontend\DonorWall::render_block( $attributes ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape their output; core escapes the wrapper attributes.
