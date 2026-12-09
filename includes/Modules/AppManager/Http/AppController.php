<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\AppManager\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Core\Modules\AppState;
use PlugixaVideo\Modules\AppManager\Services\AppCatalogue;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET/POST `/apps`: read the app grid, and switch one app on or off.
 *
 * BOTH ROUTES TAKE `manage_options`, INCLUDING THE ONE THAT ONLY READS. This is the discovery route
 * for an endpoint that can make half the REST API disappear. And it is the escape hatch: site
 * administrators hold `manage_options` through WordPress itself, so no arrangement of Plugixa Video
 * capabilities can lock the site owner out of the screen that undoes it.
 *
 * ONE APP PER REQUEST, deliberately. A payload of the whole map can carry a stale flag for an app the
 * client did not know about; `{ id, enabled }` cannot express a change nobody asked for.
 */
final class AppController extends RestController {

	public function __construct( private readonly AppCatalogue $catalogue ) {}

	protected function entity_type(): string {
		return 'settings';
	}

	public function can_manage( WP_REST_Request $request ): bool|WP_Error {
		unset( $request );

		return current_user_can( 'manage_options' ) ? true : $this->forbidden();
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/apps',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'id'      => array(
							'type'     => 'string',
							'required' => true,
						),
						'enabled' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	public function index( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		return $this->ok(
			array(
				'apps'       => $this->catalogue->all(),
				'categories' => AppState::CATEGORIES,
			)
		);
	}

	public function update( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->catalogue->set(
			sanitize_key( (string) $request->get_param( 'id' ) ),
			(bool) $request->get_param( 'enabled' )
		);

		if ( $result instanceof WP_Error ) {
			return $result;
		}

		return $this->ok(
			array(
				'apps'       => $result,
				'categories' => AppState::CATEGORIES,
			)
		);
	}
}
