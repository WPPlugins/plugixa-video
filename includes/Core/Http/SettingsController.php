<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Http;

use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Settings;
use PlugixaVideo\Core\Uninstaller;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET/PUT `/settings`.
 *
 * Reading needs any back-office capability (the app reads its display settings). Writing needs
 * `plugixa_video_manage_settings` — except the uninstall switch, which only a site administrator may
 * flip, because it decides whether deleting the plugin erases the whole library.
 */
final class SettingsController extends RestController {

	protected function entity_type(): string {
		return 'settings';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
				array(
					'methods'             => 'POST, PUT',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'can_manage_settings' ),
				),
			)
		);
	}

	public function can_manage_settings( WP_REST_Request $request ): bool|WP_Error {
		if ( ! Capabilities::can_manage_settings() ) {
			return $this->forbidden();
		}

		$payload = (array) $request->get_json_params();

		if (
			array_key_exists( Uninstaller::SETTING, $payload )
			&& rest_sanitize_boolean( $payload[ Uninstaller::SETTING ] ) !== (bool) Settings::get( Uninstaller::SETTING, false )
			&& ! current_user_can( 'manage_options' )
		) {
			return $this->fail(
				'plugixa_video_forbidden',
				__( 'Only a site administrator can change what deleting the plugin does to your video library.', 'plugixa-video' ),
				rest_authorization_required_code()
			);
		}

		return true;
	}

	public function show( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		return $this->ok(
			array(
				'settings' => Settings::all(),
				/**
				 * Filter the option lists the settings screen offers. Modules add the lists for the
				 * keys they own.
				 *
				 * @param array<string, mixed> $choices Choice lists keyed by name.
				 */
				'choices'  => apply_filters(
					'plugixa_video_settings_choices',
					array(
						'layout_widths'      => Settings::LAYOUT_WIDTHS,
						'default_brand'      => Settings::DEFAULT_BRAND,
						'video_sitemap'      => home_url( '/video-sitemap.xml' ),
						'pages'              => array_map(
							static fn( \WP_Post $page ): array => array(
								'id'    => $page->ID,
								'title' => get_the_title( $page ),
							),
							get_pages( array( 'post_status' => 'publish' ) ) ?: array()
						),
					)
				),
			)
		);
	}

	public function update( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok( array( 'settings' => Settings::save( (array) $request->get_json_params() ) ) );
	}
}
