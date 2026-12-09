<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\AppManager\Services;

use PlugixaVideo\Core\Container;
use PlugixaVideo\Core\Modules\AppInterface;
use PlugixaVideo\Core\Modules\AppState;
use PlugixaVideo\Core\Modules\ModuleRegistry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The App Manager's view of the plugin: every app, its state, and what turning it off would cost.
 *
 * TWO PAYLOADS, and the difference between them is the performance story:
 *
 *   config()  goes onto every admin page. Descriptors and flags only — no queries.
 *   all()     answers one screen. Adds the usage figures and blocking reasons, which may query.
 */
final class AppCatalogue {

	public function __construct(
		private readonly Container $container,
		private readonly ModuleRegistry $modules
	) {}

	/**
	 * The full grid: every app, with its figures and its reasons, in display order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		$enabled = $this->modules->enabledMap();
		$flags   = $this->modules->state()->flags();
		$cards   = array();

		foreach ( $this->modules->descriptors() as $id => $descriptor ) {
			$module  = $this->modules->module( $id );
			$usage   = array();
			$blocker = null;

			if ( $module instanceof AppInterface ) {
				$usage   = $module->usage( $this->container );
				$blocker = $module->blocker( $this->container );
			}

			$cards[] = $this->card( $descriptor, $enabled, $flags, $usage, $blocker );
		}

		/**
		 * Filter the App Manager grid.
		 *
		 * The door for a card that is not a module (the Settings screen). An entry added here must set
		 * `core`: `set()` refuses an id the registry does not know, so a toggleable synthetic card
		 * would have a button that always failed.
		 *
		 * @param array<int, array<string, mixed>> $cards The grid.
		 */
		$cards = (array) apply_filters( 'plugixa_video_apps', $cards );

		// Core first, then the drawers in tab order, then each module's own `order` inside a drawer.
		$order = array_flip( AppState::CATEGORIES );

		usort(
			$cards,
			static fn( array $a, array $b ): int => array( $order[ $a['category'] ] ?? 99, $a['order'], $a['id'] )
				<=> array( $order[ $b['category'] ] ?? 99, $b['order'], $b['id'] )
		);

		return $cards;
	}

	/**
	 * What the client needs before it renders anything. No figures, no blockers: every admin page.
	 *
	 * @return array{apps: array<string, bool>, registry: array<int, array<string, mixed>>}
	 */
	public function config(): array {
		$enabled  = $this->modules->enabledMap();
		$flags    = $this->modules->state()->flags();
		$registry = array();

		foreach ( $this->modules->descriptors() as $descriptor ) {
			$registry[] = $this->card( $descriptor, $enabled, $flags, array(), null );
		}

		return array(
			'apps'     => $enabled,
			'registry' => $registry,
		);
	}

	/**
	 * Turn one app on or off.
	 *
	 * @param string $id      Module id.
	 * @param bool   $enabled Wanted state.
	 *
	 * @return array<int, array<string, mixed>>|WP_Error The fresh grid, or why not.
	 */
	public function set( string $id, bool $enabled ): array|WP_Error {
		$descriptors = $this->modules->descriptors();

		if ( ! isset( $descriptors[ $id ] ) ) {
			return new WP_Error(
				'plugixa_video_unknown_app',
				__( 'There is no such app.', 'plugixa-video' ),
				array( 'status' => 404 )
			);
		}

		$descriptor = $descriptors[ $id ];

		if ( ! empty( $descriptor['core'] ) ) {
			return new WP_Error(
				'plugixa_video_core_app',
				__( 'This app is part of the core and cannot be switched off.', 'plugixa-video' ),
				array( 'status' => 400 )
			);
		}

		$module  = $this->modules->module( $id );
		$blocker = $module instanceof AppInterface ? $module->blocker( $this->container ) : null;

		if ( null !== $blocker ) {
			return new WP_Error( 'plugixa_video_app_blocked', $blocker, array( 'status' => 409 ) );
		}

		if ( $enabled ) {
			$missing = $this->missing_dependencies( $descriptor );

			if ( array() !== $missing ) {
				return new WP_Error(
					'plugixa_video_app_dependency',
					sprintf(
						/* translators: %s: comma-separated list of app names. */
						__( 'Switch these on first: %s', 'plugixa-video' ),
						implode( ', ', $missing )
					),
					array(
						'status' => 409,
						'deps'   => $missing,
					)
				);
			}
		}

		$this->modules->state()->save( array( $id => $enabled ) );

		// The map computed on `plugins_loaded` is now stale; without this the grid returned below is
		// the one from BEFORE the click, and a dependant of what was just switched off still says "on".
		$this->modules->refresh();

		if ( ! $enabled ) {
			foreach ( (array) $descriptor['cron'] as $hook ) {
				wp_clear_scheduled_hook( $hook );
				// Queued background jobs too: they would run later with no callback attached.
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( $hook );
				}
			}
		}

		/**
		 * Fires after an app is switched on or off.
		 *
		 * @param string $id      Module id.
		 * @param bool   $enabled Its new state.
		 */
		do_action( 'plugixa_video_app_toggled', $id, $enabled );

		return $this->all();
	}

	/**
	 * Names of this app's dependencies that are themselves off. Names, not ids: this becomes an
	 * error message somebody reads.
	 *
	 * @param array<string, mixed> $descriptor The app being switched on.
	 *
	 * @return string[]
	 */
	private function missing_dependencies( array $descriptor ): array {
		$enabled = $this->modules->enabledMap();
		$missing = array();

		foreach ( (array) $descriptor['deps'] as $dep ) {
			if ( isset( $enabled[ $dep ] ) && ! $enabled[ $dep ] ) {
				$module    = $this->modules->module( $dep );
				$missing[] = $module instanceof AppInterface ? $module->labels()['label'] : $dep;
			}
		}

		return $missing;
	}

	/**
	 * One card. `flag` (what was chosen, the button) and `enabled` (what runs, the badge) are both
	 * here on purpose — see `AppState`.
	 *
	 * @param array<string, mixed> $descriptor The descriptor.
	 * @param array<string, bool>  $enabled    Resolved states.
	 * @param array<string, bool>  $flags      Stored flags.
	 * @param string[]             $usage      Figures for the card.
	 * @param string|null          $blocker    Why it cannot be toggled.
	 *
	 * @return array<string, mixed>
	 */
	private function card( array $descriptor, array $enabled, array $flags, array $usage, ?string $blocker ): array {
		$id   = (string) $descriptor['id'];
		$core = (bool) $descriptor['core'];

		return array(
			'id'         => $id,
			'order'      => $descriptor['order'],
			'category'   => $descriptor['category'],
			'core'       => $core,
			'deps'       => $descriptor['deps'],
			'default'    => $descriptor['default'],
			'icon'       => $descriptor['icon'],
			'label_key'  => $descriptor['label_key'],
			'desc_key'   => $descriptor['desc_key'],
			'flag'       => $core || (bool) ( $flags[ $id ] ?? $descriptor['default'] ),
			'enabled'    => (bool) ( $enabled[ $id ] ?? true ),
			'can_toggle' => ! $core && null === $blocker,
			'blocker'    => $blocker,
			'usage'      => array_values( $usage ),
		);
	}
}
