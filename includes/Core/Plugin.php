<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core;

use PlugixaVideo\Core\Admin\Admin;
use PlugixaVideo\Core\Admin\Assets;
use PlugixaVideo\Core\Admin\MigrationNotice;
use PlugixaVideo\Core\Filters\PostQuery;
use PlugixaVideo\Core\Http\BootstrapController;
use PlugixaVideo\Core\Http\FiltersController;
use PlugixaVideo\Core\Http\SettingsController;
use PlugixaVideo\Core\Http\SetupController;
use PlugixaVideo\Core\Modules\ModuleRegistry;
use PlugixaVideo\Core\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The composition root.
 *
 * Holds no business logic: it builds the container and discovers the modules.
 */
final class Plugin {

	public const REST_NAMESPACE = 'plvx/v1';

	private static ?self $instance = null;

	private Container $container;

	private ModuleRegistry $modules;

	private function __construct() {
		$this->container = new Container();
		$this->container->instance( Container::class, $this->container );

		$this->modules = new ModuleRegistry( $this->container );
		$this->container->instance( ModuleRegistry::class, $this->modules );
	}

	public static function instance(): self {
		self::$instance ??= new self();

		return self::$instance;
	}

	public function container(): Container {
		return $this->container;
	}

	/**
	 * Start the plugin. Called on plugins_loaded, ONCE — booting twice registers every module's
	 * hooks twice (closures are never deduplicated by add_action()).
	 */
	public function boot(): void {
		// First, and on its own: it must still report a failed migration when a module is what broke.
		( new MigrationNotice() )->register_hooks();

		$this->modules->discover();
		$this->modules->registerHooks();

		// Applies compiled list filters and extra search conditions to the plugin's own WP_Query calls.
		PostQuery::register_hooks();

		( new Admin() )->register_hooks();
		( new Assets() )->register_hooks();

		// `plugixa_video_manage` is derived from the granular capabilities rather than stored,
		// so the filter that derives it has to be in place before anything asks.
		Capabilities::register_hooks();

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Late on init: after every module registered its post types.
		add_action( 'init', array( Activator::class, 'maybe_flush_rewrites' ), 99 );

		// Schema drift guard: a plugin updated by file copy never fires its activation hook, and modules
		// added at the same version bring tables of their own.
		// First thing on `init`, not here on `plugins_loaded`: `$wp_rewrite` does not exist yet, and a
		// migration that registers a taxonomy (Catalog) dies on add_rewrite_tag(). Still before every
		// module's own `init` work, so their tables are there when they run.
		add_action(
			'init',
			function (): void {
				if ( Activator::should_migrate( $this->modules ) ) {
					Activator::migrate();

					// An update can add or remove a post type: without new rewrite rules
					// its pages answer 404 until someone re-saves the permalinks. Flushed on `init`, above.
					update_option( Activator::FLUSH_OPTION, 1 );
				}
			},
			0
		);

		/**
		 * Fires once Plugixa Video is fully booted.
		 *
		 * @param Container $container The plugin container.
		 */
		do_action( 'plugixa_video_loaded', $this->container );
	}

	/**
	 * Register core and module REST routes.
	 */
	public function register_routes(): void {
		$this->container->get( BootstrapController::class )->register_routes();
		$this->container->get( SettingsController::class )->register_routes();
		$this->container->get( FiltersController::class )->register_routes();
		$this->container->get( SetupController::class )->register_routes();

		$this->modules->registerRoutes();

		/**
		 * Register additional Plugixa Video REST routes.
		 *
		 * @param string    $namespace The REST namespace.
		 * @param Container $container The plugin container.
		 */
		do_action( 'plugixa_video_register_rest_routes', self::REST_NAMESPACE, $this->container );
	}

	public function modules(): ModuleRegistry {
		return $this->modules;
	}
}
