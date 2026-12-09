<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Core\Security\PostCaps;
use PlugixaVideo\Modules\Videos\Http\DashboardController;
use PlugixaVideo\Modules\Videos\Http\VideosController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The video library: the `plvx_video` post type and its admin REST routes.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'videos';
	}

	/**
	 * The App Manager card. Core: it cannot be switched off.
	 */
	public function app(): array {
		return array(
			'order'     => 10,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_videos',
			'desc_key'  => 'app_videos_desc',
			'icon'      => 'video',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		$count = (int) ( wp_count_posts( PostType::NAME )->publish ?? 0 );

		return 0 === $count ? array() : array(
			/* translators: %s: number of published items. */
			sprintf( _n( '%s published video', '%s published videos', $count, 'plugixa-video' ), number_format_i18n( $count ) ),
		);
	}

	public function labels(): array {
		return array(
			'label' => __( 'Videos', 'plugixa-video' ),
			'desc'  => __( 'The video library: add or link videos, set who may watch them and publish them.', 'plugixa-video' ),
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	public function migrate(): void {
		// Videos are posts and post meta; the one table is the dashboard's daily counters.
		Schema::install();
	}

	public function capabilities(): array {
		return PostCaps::grants( PostType::PLURAL );
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( VideosController::class )->register_routes();
		$container->get( DashboardController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		unset( $container );

		add_action( 'init', array( PostType::class, 'register' ) );
		add_filter(
			'plugixa_video_admin_config',
			static function ( array $config ): array {
				$config['accessModes'] = PostType::access_modes();

				return $config;
			}
		);
		add_filter( 'posts_where', array( PostType::class, 'hide_unlisted' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( PostType::class, 'unlist_with_password' ) );
		add_filter( 'protected_title_format', array( PostType::class, 'plain_protected_title' ), 10, 2 );
		add_filter( 'wp_robots', array( PostType::class, 'noindex_unlisted' ) );
		add_filter( 'plugixa_video_filterable_fields', array( Filters::class, 'contribute' ), 10, 2 );

		add_action( 'plugixa_video_uninstall', static fn() => Posts::erase( PostType::NAME ) );
	}
}
