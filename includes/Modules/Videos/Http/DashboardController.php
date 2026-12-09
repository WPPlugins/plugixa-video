<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\DashboardService;
use WP_Error;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET `/dashboard`: the figures of the back office's first screen, for staff who may see videos.
 */
final class DashboardController extends RestController {

	public function __construct( private readonly DashboardService $dashboard ) {}

	protected function entity_type(): string {
		return 'video';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/dashboard',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_see' ),
				),
			)
		);
	}

	/**
	 * The plugin's own right to see videos, and WordPress's to edit them: the screen lists drafts.
	 */
	public function can_see(): bool|WP_Error {
		return Capabilities::user_can( 'read', 'video' ) && current_user_can( 'edit_' . PostType::PLURAL ) ? true : $this->forbidden();
	}

	public function show(): WP_REST_Response {
		$response = $this->ok( $this->dashboard->overview( get_current_user_id() ) );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}
}
