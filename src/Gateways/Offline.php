<?php
/**
 * Offline donations (bank transfer, cheque, cash). Stay pending until an admin marks them completed.
 *
 * @package JDDonations
 */

namespace JDDonations\Gateways;

use JDDonations\Frontend\Confirmation;
use JDDonations\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Offline extends Gateway {

	public function id(): string {
		return 'offline';
	}

	public function title(): string {
		return (string) Settings::get( 'offline_title' );
	}

	public function description(): string {
		return __( 'Bank transfer, cheque or cash. Donations stay pending until you mark them received.', 'jd-donations' );
	}

	public function form_description(): string {
		return __( 'Payment instructions are shown after you confirm your donation.', 'jd-donations' );
	}

	public function settings_fields(): array {
		return array(
			'offline_title'        => array(
				'type'  => 'text',
				'label' => __( 'Title shown on the form', 'jd-donations' ),
			),
			'offline_instructions' => array(
				'type'  => 'html',
				'label' => __( 'Payment instructions', 'jd-donations' ),
				'desc'  => __( 'Shown on the thank-you page and in the {offline_instructions} email tag. Basic HTML allowed.', 'jd-donations' ),
			),
		);
	}

	public function is_available( string $currency ): bool {
		return true;
	}

	public function process( object $donation ) {
		return array( 'redirect' => Confirmation::url( $donation ) );
	}
}
