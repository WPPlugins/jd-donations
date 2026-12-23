<?php
/**
 * Plugin Name:       JD Donations
 * Description:       Donation forms and fundraising campaigns with Stripe, PayPal and offline payments. 0% platform fees.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Joom Donation
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jd-donations
 *
 * @package JDDonations
 */

defined( 'ABSPATH' ) || exit;

define( 'JDDN_VERSION', '1.0.0' );
define( 'JDDN_DB_VERSION', 1 );
define( 'JDDN_FILE', __FILE__ );
define( 'JDDN_DIR', plugin_dir_path( __FILE__ ) );
define( 'JDDN_URL', plugin_dir_url( __FILE__ ) );

require JDDN_DIR . 'autoload.php';

register_activation_hook( __FILE__, array( 'JDDonations\Install\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'JDDonations\Install\Installer', 'deactivate' ) );

JDDonations\Plugin::boot();
