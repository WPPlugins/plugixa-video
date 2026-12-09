<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

use PlugixaVideo\Core\Filters\FilterCatalogue;
use PlugixaVideo\Core\Security\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET `/filters/{entity_type}` — the filter drawer's vocabulary for a back-office list.
 */
final class FiltersController extends RestController {

	public const ENTITY_TYPES = array( 'video', 'channel' );

	/**
	 * Every back-office list with a filter drawer, with those add-ons bring.
	 *
	 * @return string[]
	 */
	public static function entity_types(): array {
		/**
		 * Filter the entity types whose lists have a filter drawer.
		 *
		 * @param string[] $types
		 */
		return array_values( array_unique( (array) apply_filters( 'plugixa_video_filter_entity_types', self::ENTITY_TYPES ) ) );
	}

	public function __construct( private readonly FilterCatalogue $catalogue ) {}

	protected function entity_type(): string {
		return 'filters';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/filters/(?P<entity_type>[a-z_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_read_filters' ),
				),
			)
		);
	}

	/**
	 * Read access to the entity type named in the URL, so a record-level rule attached through
	 * `plugixa_video_user_can` for that type applies to its filters too.
	 */
	public function can_read_filters( WP_REST_Request $request ): bool|WP_Error {
		$entity_type = sanitize_key( (string) $request['entity_type'] );

		if ( ! in_array( $entity_type, self::entity_types(), true ) ) {
			return $this->forbidden();
		}

		return Capabilities::user_can( 'read', $entity_type ) ? true : $this->forbidden();
	}

	public function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$entity_type = sanitize_key( (string) $request['entity_type'] );

		if ( ! in_array( $entity_type, self::entity_types(), true ) ) {
			return $this->not_found();
		}

		return $this->ok( $this->catalogue->present( $entity_type ) );
	}
}
