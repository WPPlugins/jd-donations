<?php
/**
 * POST /jddn/v1/donate — public form submission endpoint.
 *
 * Logged-in users send X-WP-Nonce (core verifies it); guests are protected by AntiSpam.
 * This endpoint only creates a PENDING donation; nothing is paid without gateway confirmation.
 *
 * @package JDDonations
 */

namespace JDDonations\Rest;

use JDDonations\Payments\DonationProcessor;
use JDDonations\Spam\AntiSpam;

defined( 'ABSPATH' ) || exit;

final class DonateController {

	public static function register(): void {
		register_rest_route(
			'jddn/v1',
			'/donate',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_body_params() ?: (array) $request->get_json_params();

		$result = AntiSpam::check( $params ) ?? DonationProcessor::process( $params );
		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response(
				array(
					'code'    => $result->get_error_code(),
					'message' => implode( ' ', $result->get_error_messages() ),
				),
				400
			);
		}
		return new \WP_REST_Response( array( 'redirect' => $result['redirect'] ), 200 );
	}
}
