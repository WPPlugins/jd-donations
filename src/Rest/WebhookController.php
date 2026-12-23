<?php
/**
 * POST /jddn/v1/webhook/<gateway> — gateway notifications.
 * Public by design: each gateway verifies the signature itself before acting.
 *
 * @package JDDonations
 */

namespace JDDonations\Rest;

use JDDonations\Gateways\Registry;

defined( 'ABSPATH' ) || exit;

final class WebhookController {

	public static function register(): void {
		register_rest_route(
			'jddn/v1',
			'/webhook/(?P<gateway>[a-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$gateway = Registry::get( (string) $request['gateway'] );
		return $gateway ? $gateway->handle_webhook( $request ) : new \WP_REST_Response( null, 404 );
	}
}
