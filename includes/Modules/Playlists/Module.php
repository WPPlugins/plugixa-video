<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playlists;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Modules\Playlists\Http\PlaylistsController;
use PlugixaVideo\Modules\Playlists\Repositories\ItemRepository;
use PlugixaVideo\Modules\Playlists\Services\PlaylistService;
use PlugixaVideo\Modules\Videos\PostType as Videos;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Playlists: members' lists and editors' curated collections (spec §3.4, §3.6).
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'playlists';
	}

	/**
	 * The App Manager card. Switchable: off, its routes and hooks are not registered and its data is kept.
	 */
	public function app(): array {
		return array(
			'order'     => 30,
			'category'  => 'content',
			'core'      => false,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_playlists',
			'desc_key'  => 'app_playlists_desc',
			'icon'      => 'playlist',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		$count = (int) ( wp_count_posts( PlaylistService::NAME )->publish ?? 0 );

		return 0 === $count ? array() : array(
			/* translators: %s: number of published items. */
			sprintf( _n( '%s playlist', '%s playlists', $count, 'plugixa-video' ), number_format_i18n( $count ) ),
		);
	}

	public function labels(): array {
		return array(
			'label' => __( 'Playlists', 'plugixa-video' ),
			'desc'  => __( 'Hand-picked lists of videos that play one after another.', 'plugixa-video' ),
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
		$container->get( PlaylistsController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		add_action( 'init', array( PlaylistService::class, 'register' ) );

		add_action(
			'before_delete_post',
			static function ( int $post_id ) use ( $container ): void {
				$type = get_post_type( $post_id );
				if ( PlaylistService::NAME === $type ) {
					$container->get( ItemRepository::class )->forget_playlist( $post_id );
				} elseif ( Videos::NAME === $type ) {
					$container->get( ItemRepository::class )->forget_video( $post_id );
				}
			}
		);

		// A deleted member's playlists go with them; WordPress only reassigns posts when asked to.
		add_action(
			'delete_user',
			static function ( int $user_id, ?int $reassign ) use ( $container ): void {
				if ( null !== $reassign ) {
					return;
				}
				$service = $container->get( PlaylistService::class );
				foreach ( get_posts( array( 'post_type' => PlaylistService::NAME, 'author' => $user_id, 'posts_per_page' => -1, 'post_status' => 'any' ) ) as $playlist ) {
					$service->delete( $playlist );
				}
			},
			10,
			2
		);

		add_action( 'plugixa_video_uninstall', static fn() => Posts::erase( PlaylistService::NAME ) );
	}
}
