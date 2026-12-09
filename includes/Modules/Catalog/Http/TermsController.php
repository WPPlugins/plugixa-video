<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Catalog\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Modules\Catalog\Module;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET `/terms?taxonomy=plvx_category|plvx_tag` — public; feeds the browse filters and the admin form.
 */
final class TermsController extends RestController {

	protected function entity_type(): string {
		return 'term';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/terms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					// Public by design: the video categories and tags with their names, slugs and
					// counts — what any WordPress archive page already shows. Nothing private is
					// stored on a term; read-only.
					'permission_callback' => '__return_true',
					'args'                => array(
						'taxonomy' => array(
							'type'    => 'string',
							'enum'    => array( Module::CATEGORY, Module::TAG ),
							'default' => Module::CATEGORY,
						),
					),
				),
			)
		);
	}

	public function index( WP_REST_Request $request ): WP_REST_Response {
		$terms = get_terms(
			array(
				'taxonomy'   => (string) $request['taxonomy'],
				'hide_empty' => false,
				'number'     => 500,
			)
		);

		$items = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$items[] = array(
				'id'     => $term->term_id,
				'name'   => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), // Stored escaped; the browser prints it with textContent.
				'slug'   => $term->slug,
				'parent' => $term->parent,
				'count'  => $term->count,
				'link'   => is_wp_error( get_term_link( $term ) ) ? '' : (string) get_term_link( $term ),
			);
		}

		return $this->ok( $items );
	}
}
