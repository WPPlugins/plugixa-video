<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Modules;

use PlugixaVideo\Core\Container;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discovers and drives the feature modules.
 *
 * Modules are found by CODE PRESENCE: every `<Name>/Module.php` under includes/Modules, and under any
 * folder an extension adds through `plugixa_video_module_roots`. No licence is ever checked.
 *
 * Every module call is wrapped in try/catch: one broken module must not take the plugin down.
 *
 * FOUR LOOPS, AND A MODULE SWITCHED OFF IN THE APP MANAGER SITS OUT EXACTLY TWO OF THEM:
 *
 *   discover()        RUNS     — it must still be listable, describable and migratable
 *   registerHooks()   skipped  — no post type, no cron, no settings keys, no strings
 *   registerRoutes()  skipped  — an honest 404 (`rest_no_route`), never a 403
 *   migrate()         RUNS     — "keeps all of its data" is a promise about the schema too
 *
 * @see AppState     for how a stored flag becomes an answer.
 * @see AppInterface for how a module says what it is without Core naming it.
 */
final class ModuleRegistry {

	/** @var array<string, ModuleInterface> */
	private array $modules = array();

	/**
	 * What each module says it is, keyed by id. Normalised, so consumers need no guards.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $descriptors = array();

	/**
	 * Which described modules actually run this request, keyed by id.
	 *
	 * @var array<string, bool>
	 */
	private array $enabled = array();

	public function __construct(
		private readonly Container $container,
		private readonly AppState $state = new AppState()
	) {}

	public function discover(): void {
		/**
		 * Folders of modules (`<Name>/Module.php`) and their namespaces: an extension adds its own.
		 *
		 * @param array<string, string> $roots folder => namespace prefix.
		 */
		$roots   = (array) apply_filters( 'plugixa_video_module_roots', array( PLUGIXA_VIDEO_PATH . 'includes/Modules' => 'PlugixaVideo\\Modules\\' ) );
		$classes = array();
		foreach ( $roots as $dir => $namespace ) {
			$classes = array_merge( $classes, $this->scan( (string) $dir, (string) $namespace ) );
		}

		/**
		 * Lets add-on plugins contribute modules.
		 *
		 * @param string[] $classes Fully-qualified Module class names.
		 */
		$classes = (array) apply_filters( 'plugixa_video_modules', $classes );

		foreach ( $classes as $class_name ) {
			if ( ! is_string( $class_name ) || ! class_exists( $class_name ) ) {
				continue;
			}

			if ( ! is_subclass_of( $class_name, ModuleInterface::class ) ) {
				continue;
			}

			try {
				$module = $this->container->get( $class_name );
				$module->registerServices( $this->container );
				$this->modules[ $module->id() ] = $module;
			} catch ( Throwable $e ) {
				$this->log_failure( $class_name, $e );
			}
		}

		$this->describe();
	}

	/**
	 * Let every ENABLED module register its hooks. Skipping a disabled one is what stops its post
	 * type, its cron and its settings keys; the settings it already SAVED survive regardless, because
	 * `Core\Settings::keep_unclaimed()` carries forward any stored key nobody claims.
	 */
	public function registerHooks(): void {
		foreach ( $this->modules as $id => $module ) {
			if ( ! $this->enabled( $id ) ) {
				continue;
			}

			try {
				$module->registerHooks( $this->container );
			} catch ( Throwable $e ) {
				$this->log_failure( $module::class, $e );
			}
		}
	}

	/**
	 * Let every ENABLED module register its REST routes.
	 *
	 * NOT REGISTERING BEATS REGISTERING AND REFUSING: a registered route is listed in the REST index
	 * whether or not anybody may call it, so a switched-off app would still announce itself. A
	 * disabled app answers `rest_no_route` — a 404.
	 */
	public function registerRoutes(): void {
		foreach ( $this->modules as $id => $module ) {
			if ( ! $this->enabled( $id ) ) {
				continue;
			}

			try {
				$module->registerRoutes( $this->container );
			} catch ( Throwable $e ) {
				$this->log_failure( $module::class, $e );
			}
		}
	}

	/**
	 * Run EVERY module's migration, enabled or not. A disabled module whose schema stopped being
	 * upgraded would come back a version later to tables shaped for an older release.
	 *
	 * One module failing does not stop the others.
	 *
	 * @return array<string, string> Module id => why its migration failed; empty when all succeeded.
	 */
	public function migrate(): array {
		$failures = array();

		foreach ( $this->modules as $module ) {
			try {
				$module->migrate();
			} catch ( Throwable $e ) {
				$this->log_failure( $module::class, $e );
				$failures[ $module->id() ] = $e->getMessage();
			}
		}

		return $failures;
	}

	/**
	 * Capabilities every module declares, merged: cap => roles granted on activation.
	 *
	 * @return array<string, string[]>
	 */
	public function capabilities(): array {
		$caps = array();

		foreach ( $this->modules as $module ) {
			foreach ( $module->capabilities() as $cap => $roles ) {
				$caps[ $cap ] = array_values( array_unique( array_merge( $caps[ $cap ] ?? array(), $roles ) ) );
			}
		}

		return $caps;
	}

	/**
	 * Does this module run this request? A module with no descriptor is enabled — see
	 * `AppState::resolve()`.
	 */
	public function enabled( string $id ): bool {
		return $this->enabled[ $id ] ?? true;
	}

	/**
	 * Re-read the flags and work out what runs now.
	 *
	 * CALL THIS AFTER WRITING A FLAG, or the answer handed back is the one from before the write.
	 * It does not re-register anything: hooks decided earlier in this request stay; the new state
	 * applies from the next request, which is what the App Manager's reload is for.
	 */
	public function refresh(): void {
		$this->enabled = $this->state->resolve( $this->descriptors );
	}

	/**
	 * @return array<string, array<string, mixed>> Every described module, normalised.
	 */
	public function descriptors(): array {
		return $this->descriptors;
	}

	/**
	 * @return array<string, bool> Module id => actually running.
	 */
	public function enabledMap(): array {
		return $this->enabled;
	}

	/**
	 * The flag store — the same instance that already read the option, so its per-request cache
	 * cannot disagree with a second copy after a save.
	 */
	public function state(): AppState {
		return $this->state;
	}

	public function module( string $id ): ?ModuleInterface {
		return $this->modules[ $id ] ?? null;
	}

	/**
	 * @return array<string, ModuleInterface>
	 */
	public function all(): array {
		return $this->modules;
	}

	/**
	 * Identity of the installed module set. Adding modules at the same plugin version changes this,
	 * which is what makes the schema drift guard create their tables.
	 */
	public function fingerprint(): string {
		$ids = array_keys( $this->modules );
		sort( $ids );

		return md5( implode( '|', $ids ) );
	}

	/**
	 * Collect what each module says it is, then resolve the flags. Only `app()` is called here —
	 * `usage()` and `blocker()` may query and belong to the one screen that asks for them.
	 */
	private function describe(): void {
		$this->descriptors = array();

		foreach ( $this->modules as $id => $module ) {
			if ( ! $module instanceof AppInterface ) {
				continue;
			}

			try {
				$this->descriptors[ $id ] = $this->normalise( $id, $module->app() );
			} catch ( Throwable $e ) {
				$this->log_failure( $module::class, $e );
			}
		}

		$this->enabled = $this->state->resolve( $this->descriptors );
	}

	/**
	 * Fill in what a descriptor left out. An unknown category files under `tools` rather than
	 * dropping the card: a card that vanished over a typo would be a feature nobody could turn back on.
	 *
	 * @param string               $id         Module id.
	 * @param array<string, mixed> $descriptor What the module returned.
	 *
	 * @return array<string, mixed>
	 */
	private function normalise( string $id, array $descriptor ): array {
		$category = (string) ( $descriptor['category'] ?? 'tools' );

		return array(
			'id'        => $id,
			'order'     => (int) ( $descriptor['order'] ?? 100 ),
			'category'  => in_array( $category, AppState::CATEGORIES, true ) ? $category : 'tools',
			'core'      => (bool) ( $descriptor['core'] ?? false ),
			'deps'      => array_values( array_filter( (array) ( $descriptor['deps'] ?? array() ), 'is_string' ) ),
			'default'   => (bool) ( $descriptor['default'] ?? true ),
			'label_key' => (string) ( $descriptor['label_key'] ?? 'app_' . $id ),
			'desc_key'  => (string) ( $descriptor['desc_key'] ?? 'app_' . $id . '_desc' ),
			'icon'      => (string) ( $descriptor['icon'] ?? 'apps' ),
			'cron'      => array_values( array_filter( (array) ( $descriptor['cron'] ?? array() ), 'is_string' ) ),
		);
	}

	/**
	 * @return string[]
	 */
	private function scan( string $dir, string $namespace_prefix ): array {
		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$classes = array();
		foreach ( (array) glob( $dir . '/*/Module.php' ) as $file ) {
			$classes[] = $namespace_prefix . basename( dirname( (string) $file ) ) . '\\Module';
		}

		return $classes;
	}

	private function log_failure( string $class_name, Throwable $e ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failing module is a developer error that must not be silent; already inside a WP_DEBUG guard.
				sprintf( '[Plugixa Video] Module "%s" failed: %s', $class_name, $e->getMessage() )
			);
		}
	}
}
