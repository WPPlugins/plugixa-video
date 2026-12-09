<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\AppManager;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\ModuleInterface;
use PlugixaVideo\Core\Modules\ModuleRegistry;
use PlugixaVideo\Modules\AppManager\Http\AppController;
use PlugixaVideo\Modules\AppManager\Services\AppCatalogue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switching features off: the screen's route, and the flags it puts on the page.
 *
 * A MODULE RATHER THAN PART OF CORE because the catalogue asks every module what it is — it is a
 * consumer of modules, and Core only holds the rules (`AppState`) and the contract (`AppInterface`).
 *
 * IT DESCRIBES ITSELF AS CORE, which makes it the one app that cannot switch itself off: there is no
 * state in which the only screen that can re-enable anything is itself unreachable.
 *
 * THE FLAGS GO ON THE PAGE, NOT DOWN A FETCH. The sidebar, the routes and the settings sections are
 * decided before React renders anything, so `appEnabled()` has to be synchronous — which means the
 * answer is printed into `plugixa_video_admin_config`.
 */
final class Module implements ModuleInterface, AppInterface {

	public function id(): string {
		return 'app_manager';
	}

	public function app(): array {
		return array(
			'order'     => 80,
			'category'  => 'core',
			'core'      => true,
			'deps'      => array(),
			'default'   => true,
			'label_key' => 'app_app_manager',
			'desc_key'  => 'app_app_manager_desc',
			'icon'      => 'apps',
			'cron'      => array(),
		);
	}

	public function usage( Container $container ): array {
		unset( $container );

		return array();
	}

	public function labels(): array {
		$strings = Strings::all();

		return array(
			'label' => $strings['app_app_manager'],
			'desc'  => $strings['app_app_manager_desc'],
		);
	}

	public function blocker( Container $container ): ?string {
		unset( $container );

		return null;
	}

	/** Nothing to migrate: one option, written on first save. */
	public function migrate(): void {}

	public function capabilities(): array {
		return array();
	}

	public function registerServices( Container $container ): void {
		unset( $container );
	}

	public function registerRoutes( Container $container ): void {
		$container->get( AppController::class )->register_routes();
	}

	public function registerHooks( Container $container ): void {
		/*
		 * EVERY MODULE'S CARD LABEL, INCLUDING THE SWITCHED-OFF ONES. A disabled module never runs
		 * `registerHooks()`, so it never merges its own strings; without this its card would redraw
		 * as a bare id with no description — the one card that has to explain what was turned off.
		 */
		add_filter(
			'plugixa_video_admin_i18n_strings',
			static function ( array $strings ) use ( $container ): array {
				$strings = array_merge( $strings, Strings::all() );
				$modules = $container->get( ModuleRegistry::class );

				foreach ( $modules->descriptors() as $id => $descriptor ) {
					$module = $modules->module( $id );

					if ( ! $module instanceof AppInterface ) {
						continue;
					}

					$labels = $module->labels();

					$strings[ $descriptor['label_key'] ] = $labels['label'];
					$strings[ $descriptor['desc_key'] ]  = $labels['desc'];
				}

				return $strings;
			}
		);

		add_filter(
			'plugixa_video_admin_config',
			static function ( array $config ) use ( $container ): array {
				$catalogue = $container->get( AppCatalogue::class )->config();

				$config['apps']        = $catalogue['apps'];
				$config['appRegistry'] = $catalogue['registry'];

				return $config;
			}
		);

		add_filter( 'plugixa_video_apps', array( $this, 'add_settings_card' ) );

		// The flags are this module's own property, so they leave with it.
		add_action(
			'plugixa_video_uninstall',
			static fn() => $container->get( ModuleRegistry::class )->state()->forget()
		);
	}

	/**
	 * The Settings card, which is a screen rather than a module.
	 *
	 * Marked `core` so it draws no button — `AppCatalogue::set()` refuses an id the registry does not
	 * know, and a button that always failed would be worse than no card.
	 *
	 * @param array<int, array<string, mixed>> $cards The grid so far.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function add_settings_card( array $cards ): array {
		$cards[] = array(
			'id'         => 'settings',
			'order'      => 90,
			'category'   => 'core',
			'core'       => true,
			'deps'       => array(),
			'default'    => true,
			'icon'       => 'settings',
			'label_key'  => 'app_settings',
			'desc_key'   => 'app_settings_desc',
			'flag'       => true,
			'enabled'    => true,
			'can_toggle' => false,
			'blocker'    => null,
			'usage'      => array(),
		);

		return $cards;
	}
}
