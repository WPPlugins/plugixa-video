<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Modules\Player\Services\DesignTokens;
use PlugixaVideo\Modules\Player\Services\SiteStyles;
use PlugixaVideo\Modules\Player\Services\Templates;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Appearance screen: the CSS of an unsaved design for the live preview, and going back to the
 * plugin's video template after it was edited in the Site Editor.
 */
final class DesignController extends RestController {

	protected function entity_type(): string {
		return 'settings';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/design/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			$this->namespace,
			'/design/apply-style',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'apply_style' ),
				'permission_callback' => array( $this, 'can_build_pages' ),
			)
		);
		register_rest_route(
			$this->namespace,
			'/design/front-page',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'front_page' ),
				'permission_callback' => array( $this, 'can_change_site' ),
			)
		);
		register_rest_route(
			$this->namespace,
			'/design/reset-template',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reset_template' ),
				'permission_callback' => array( $this, 'can_reset' ),
			)
		);
	}

	public function can_manage(): bool|WP_Error {
		return Capabilities::can_manage_settings() ? true : $this->forbidden();
	}

	/**
	 * A saved template is the site's design, the same thing the Site Editor's own Reset deletes.
	 */
	public function can_reset(): bool|WP_Error {
		return current_user_can( 'edit_theme_options' ) ? true : $this->forbidden();
	}

	/**
	 * Applying a style writes the settings and publishes a page.
	 */
	public function can_build_pages(): bool|WP_Error {
		return Capabilities::can_manage_settings() && current_user_can( 'publish_pages' ) && current_user_can( 'edit_others_pages' ) ? true : $this->forbidden();
	}

	/**
	 * The front page is a setting of the whole site.
	 */
	public function can_change_site(): bool|WP_Error {
		return current_user_can( 'manage_options' ) ? true : $this->forbidden();
	}

	public function apply_style( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$page = SiteStyles::apply( sanitize_key( (string) ( ( (array) $request->get_json_params() )['style'] ?? '' ) ) );

		if ( 0 === $page ) {
			return $this->fail( 'plugixa_video_style_failed', __( 'That style could not be applied.', 'plugixa-video' ) );
		}

		return $this->ok(
			array(
				'page' => $page,
				'url'  => (string) get_permalink( $page ),
			)
		);
	}

	public function front_page(): WP_REST_Response|WP_Error {
		$page = SiteStyles::home_page();

		if ( 0 === $page ) {
			return $this->not_found();
		}

		SiteStyles::make_front_page( $page );

		return $this->ok( array( 'front' => true ) );
	}

	public function preview( WP_REST_Request $request ): WP_REST_Response {
		$params = (array) $request->get_json_params();

		return $this->ok( array(
					'css' => DesignTokens::css(
						array_merge(
							(array) ( $params['design'] ?? array() ),
							array( 'brand_color' => (string) ( $params['brand_color'] ?? '' ) )
						)
					),
				) );
	}

	public function reset_template(): WP_REST_Response|WP_Error {
		$saved = Templates::customised_video_template();

		if ( 0 === $saved ) {
			return new WP_Error( 'plugixa_video_template_not_customised', __( 'This template has no saved changes.', 'plugixa-video' ), array( 'status' => 404 ) );
		}

		wp_delete_post( $saved, true );

		return $this->ok( array( 'reset' => true ) );
	}
}
