<?php
/**
 * Server render of the jd-donations/thermometer block.
 *
 * @package JDDonations
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes it. ?>>
	<?php echo \JDDonations\Frontend\Thermometer::render_block( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes its output. ?>
</div>
