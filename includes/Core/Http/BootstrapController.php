<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Settings;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET `/bootstrap` — everything the admin app needs at startup, in one request.
 */
final class BootstrapController extends RestController {

	protected function entity_type(): string {
		return 'core';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/bootstrap',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_bootstrap' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
			)
		);
	}

	public function get_bootstrap( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		$user = wp_get_current_user();

		$payload = array(
			'permissions' => Capabilities::map(),
			'user'        => array(
				'id'     => $user->ID,
				'name'   => $user->display_name,
				'email'  => $user->user_email,
				'avatar' => get_avatar_url( $user->ID ),
			),
			'settings'    => Settings::all(),
		);

		/**
		 * Filter the admin application's startup payload.
		 *
		 * @param array<string, mixed> $payload Startup data.
		 */
		return $this->ok( (array) apply_filters( 'plugixa_video_bootstrap_payload', $payload ) );
	}
}
