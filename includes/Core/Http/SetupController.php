<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Setup\SiteSetup;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET `/setup`, POST `/setup/pages`, POST `/setup/finish` — the first-run wizard.
 */
final class SetupController extends RestController {

	public function __construct( private readonly SiteSetup $setup ) {}

	protected function entity_type(): string {
		return 'settings';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/setup',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => $this->ok( $this->setup->status() ),
				'permission_callback' => array( $this, 'can_set_up' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/setup/pages',
			array(
				'methods'             => 'POST',
				'callback'            => fn( WP_REST_Request $r ) => $this->ok( $this->setup->create_pages( (bool) $r['menu'] ) ),
				'permission_callback' => array( $this, 'can_create_pages' ),
				'args'                => array(
					'menu' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/setup/finish',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'finish' ),
				'permission_callback' => array( $this, 'can_set_up' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/setup/checklist',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => $this->ok( $this->setup->checklist() ),
					'permission_callback' => array( $this, 'can_set_up' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'hide_checklist' ),
					'permission_callback' => array( $this, 'can_set_up' ),
					'args'                => array(
						'hidden' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	public function hide_checklist( WP_REST_Request $request ): WP_REST_Response {
		$this->setup->hide_checklist( (bool) $request['hidden'] );

		return $this->ok( $this->setup->checklist() );
	}

	public function can_set_up(): bool|WP_Error {
		return Capabilities::can_manage_settings() ? true : $this->forbidden();
	}

	/**
	 * Settings staff may run the wizard, but publishing pages stays WordPress's own permission.
	 */
	public function can_create_pages(): bool|WP_Error {
		return Capabilities::can_manage_settings() && current_user_can( 'publish_pages' ) ? true : $this->forbidden();
	}

	public function finish(): WP_REST_Response {
		$this->setup->finish();

		return $this->ok( array( 'done' => true ) );
	}
}
