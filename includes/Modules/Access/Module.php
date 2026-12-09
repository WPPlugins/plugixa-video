<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Access;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access control: who may watch a video (AccessService) and the `plugixa_video_user_can_view` decision.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'access';
	}

	/**
	 * The App Manager card. Core: it cannot be switched off.
	 */
	public function app(): array {
		return array(
			'order'     => 30,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_access',
			'desc_key'  => 'app_access_desc',
			'icon'      => 'lock',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		return array(
			'label' => __( 'Access rules', 'plugixa-video' ),
			'desc'  => __( 'Open and members-only videos, and the rule that decides who may watch.', 'plugixa-video' ),
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	public function migrate(): void {}

	public function capabilities(): array {
		return array();
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		unset( $container );
	}

	public function registerHooks( Container $container ): void {
		unset( $container );
	}
}
