<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Catalog;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Modules\Catalog\Http\TermsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Categories and tags for videos (and for any other content type an add-on attaches them to).
 *
 * Managed with WordPress's own term screens, listed under the Plugixa Video menu. Terms are not
 * sensitive, but the core REST routes stay off so `plvx/v1` remains the one API.
 */
final class Module implements ModuleInterface, AppInterface {

	public const CATEGORY = 'plvx_category';
	public const TAG      = 'plvx_tag';

	public const OBJECT_TYPES = array( 'plvx_video' );

	public function id(): string {
		return 'catalog';
	}

	/**
	 * The App Manager card. Core: it cannot be switched off.
	 */
	public function app(): array {
		return array(
			'order'     => 20,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_catalog',
			'desc_key'  => 'app_catalog_desc',
			'icon'      => 'category',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		return array(
			'label' => __( 'Categories and tags', 'plugixa-video' ),
			'desc'  => __( 'The categories and tags that organise the library and power its filters.', 'plugixa-video' ),
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	public function migrate(): void {
		self::register_taxonomies();
	}

	public function capabilities(): array {
		return array();
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( TermsController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		unset( $container );

		add_action( 'init', array( self::class, 'register_taxonomies' ) );

		add_action(
			'plugixa_video_uninstall',
			static function (): void {
				foreach ( array( self::CATEGORY, self::TAG ) as $taxonomy ) {
					$terms = get_terms(
						array(
							'taxonomy'   => $taxonomy,
							'hide_empty' => false,
							'fields'     => 'ids',
						)
					);
					foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
						wp_delete_term( (int) $term_id, $taxonomy );
					}
				}
				delete_option( 'plugixa_video_terms_seeded' );
			}
		);
	}

	public static function register_taxonomies(): void {
		if ( taxonomy_exists( self::CATEGORY ) ) {
			return;
		}

		register_taxonomy(
			self::CATEGORY,
			self::OBJECT_TYPES,
			array(
				'labels'            => array(
					'name'          => __( 'Video categories', 'plugixa-video' ),
					'singular_name' => __( 'Video category', 'plugixa-video' ),
					'menu_name'     => __( 'Categories', 'plugixa-video' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_admin_column' => false,
				// The Site Editor reads the taxonomy to label its templates and to offer one per term.
				'show_in_rest'      => true,
				'rewrite'           => array( 'slug' => 'video-category' ),
			)
		);

		register_taxonomy(
			self::TAG,
			self::OBJECT_TYPES,
			array(
				'labels'       => array(
					'name'          => __( 'Video tags', 'plugixa-video' ),
					'singular_name' => __( 'Video tag', 'plugixa-video' ),
					'menu_name'     => __( 'Tags', 'plugixa-video' ),
				),
				'hierarchical' => false,
				'public'       => true,
				'show_ui'      => true,
				'show_in_menu' => true,
				'show_in_rest' => true,
				'rewrite'      => array( 'slug' => 'video-tag' ),
			)
		);
	}
}
