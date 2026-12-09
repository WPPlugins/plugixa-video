<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Channels;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Core\Security\PostCaps;
use PlugixaVideo\Modules\Channels\Http\ChannelsController;
use PlugixaVideo\Modules\Channels\Repositories\SubscriptionRepository;
use PlugixaVideo\Modules\Channels\Services\ChannelService;
use PlugixaVideo\Modules\Videos\Services\DashboardService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Channels and subscriptions (spec §3.3).
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'channels';
	}

	/**
	 * The App Manager card. Switchable: off, its routes and hooks are not registered and its data is kept.
	 */
	public function app(): array {
		return array(
			'order'     => 10,
			'category'  => 'content',
			'core'      => false,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_channels',
			'desc_key'  => 'app_channels_desc',
			'icon'      => 'channel',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		$count = (int) ( wp_count_posts( ChannelService::NAME )->publish ?? 0 );

		return 0 === $count ? array() : array(
			/* translators: %s: number of published items. */
			sprintf( _n( '%s channel', '%s channels', $count, 'plugixa-video' ), number_format_i18n( $count ) ),
		);
	}

	public function labels(): array {
		return array(
			'label' => __( 'Channels', 'plugixa-video' ),
			'desc'  => __( 'Group videos by creator or brand. Signed-in viewers can subscribe.', 'plugixa-video' ),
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
		return PostCaps::grants( ChannelService::PLURAL );
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( ChannelsController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		add_action( 'init', array( ChannelService::class, 'register' ) );

		add_filter(
			'plugixa_video_dashboard_tiles',
			static function ( array $tiles, int $author ) use ( $container ): array {
				$tiles[] = array(
					'id'    => 'subscribers',
					'label' => __( 'Subscribers', 'plugixa-video' ),
					'value' => $container->get( SubscriptionRepository::class )->total( $author ),
				);

				return $tiles;
			},
			10,
			2
		);

		add_filter(
			'plugixa_video_dashboard_trends',
			static function ( array $trends, int $author, array $days ) use ( $container ): array {
				$by_day = $container->get( SubscriptionRepository::class )->by_day( (string) $days[0], $author );

				$trends['subscribers_gained'] = DashboardService::line( array_map( static fn( array $d ): int => $d['gained'], $by_day ), $days );
				$trends['subscribers_lost']   = DashboardService::line( array_map( static fn( array $d ): int => $d['lost'], $by_day ), $days );

				return $trends;
			},
			10,
			3
		);

		add_filter(
			'plugixa_video_filterable_fields',
			static fn( array $fields, string $entity_type ): array => 'channel' !== $entity_type ? $fields : array_merge(
				$fields,
				array(
					'status' => array(
						'label'   => __( 'Status', 'plugixa-video' ),
						'type'    => 'select',
						'source'  => 'column',
						'column'  => 'post_status',
						'options' => array( 'publish', 'pending', 'draft', 'private' ),
					),
					'date'   => array(
						'label'  => __( 'Created', 'plugixa-video' ),
						'type'   => 'date',
						'source' => 'column',
						'column' => 'post_date',
					),
				)
			),
			10,
			2
		);

		$subscriptions = static fn(): SubscriptionRepository => $container->get( SubscriptionRepository::class );

		add_action( 'delete_user', static fn( int $user_id ) => $subscriptions()->forget_user( $user_id ) );
		add_action(
			'before_delete_post',
			static function ( int $post_id ) use ( $subscriptions ): void {
				if ( ChannelService::NAME === get_post_type( $post_id ) ) {
					$subscriptions()->forget_channel( $post_id );
				}
			}
		);

		add_action( 'plugixa_video_uninstall', static fn() => Posts::erase( ChannelService::NAME ) );
	}
}
