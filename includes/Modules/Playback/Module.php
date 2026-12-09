<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Modules\Library\Services\Privacy;
use PlugixaVideo\Modules\Playback\Http\PlaybackController;
use PlugixaVideo\Modules\Playback\Repositories\ProgressRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Playback: the access-gated source route and watch progress.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'playback';
	}

	/**
	 * The App Manager card. Core: it cannot be switched off.
	 */
	public function app(): array {
		return array(
			'order'     => 40,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_playback',
			'desc_key'  => 'app_playback_desc',
			'icon'      => 'history',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		return array(
			'label' => __( 'Playback', 'plugixa-video' ),
			'desc'  => __( 'Protected video sources, and resuming where signed-in viewers left off.', 'plugixa-video' ),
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
		$container->get( PlaybackController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		// Here, in a core module, so privacy requests still work with the Library app switched off.
		$container->get( Privacy::class )->register();

		// A deleted user's watch progress goes with them.
		add_action( 'delete_user', static fn( int $user_id ) => $container->get( ProgressRepository::class )->forget_user( $user_id ) );

		add_filter(
			'plugixa_video_dashboard_tiles',
			static function ( array $tiles, int $author ) use ( $container ): array {
				$tiles[] = array(
					'id'     => 'avg_view',
					'label'  => __( 'Average watched', 'plugixa-video' ),
					'value'  => $container->get( ProgressRepository::class )->average_watched( $author ),
					'format' => 'percent',
				);

				return $tiles;
			},
			10,
			2
		);
	}
}
