<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Library;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Modules\Library\Http\LibraryController;
use PlugixaVideo\Modules\Library\Repositories\FavoriteRepository;
use PlugixaVideo\Modules\Library\Repositories\LikeRepository;
use PlugixaVideo\Modules\Videos\PostType as Videos;
use PlugixaVideo\Modules\Videos\Services\DashboardService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The member's library: favorites, history, subscriptions and playlists in one place.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'library';
	}

	/**
	 * The App Manager card. Switchable: off, its routes and hooks are not registered and its data is kept.
	 */
	public function app(): array {
		return array(
			'order'     => 10,
			'category'  => 'audience',
			'core'      => false,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_library',
			'desc_key'  => 'app_library_desc',
			'icon'      => 'bookmark',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		return array(
			'label' => __( 'Viewer library', 'plugixa-video' ),
			'desc'  => __( 'Likes, favourites and watch later for signed-in viewers.', 'plugixa-video' ),
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	public function migrate(): void {
		Schema::install();
	}

	public function capabilities(): array {
		return array();
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( LibraryController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		add_filter(
			'plugixa_video_dashboard_trends',
			static function ( array $trends, int $author, array $days ) use ( $container ): array {
				$trends['likes'] = DashboardService::line( $container->get( LikeRepository::class )->by_day( (string) $days[0], $author ), $days );

				return $trends;
			},
			10,
			3
		);

		add_filter(
			'plugixa_video_setup_pages',
			static function ( array $pages ): array {
				$pages[] = array(
					'key'       => 'library_page',
					'title'     => __( 'My library', 'plugixa-video' ),
					'shortcode' => 'plvx_library',
				);

				return $pages;
			}
		);

		add_action(
			'delete_user',
			static function ( int $user_id ) use ( $container ): void {
				$container->get( FavoriteRepository::class )->forget_user( $user_id );
				$container->get( LikeRepository::class )->forget_user( $user_id );
			}
		);
		add_action(
			'before_delete_post',
			static function ( int $post_id ) use ( $container ): void {
				if ( Videos::NAME === get_post_type( $post_id ) ) {
					$container->get( FavoriteRepository::class )->forget_video( $post_id );
					$container->get( LikeRepository::class )->forget_video( $post_id );
				}
			}
		);
	}
}
