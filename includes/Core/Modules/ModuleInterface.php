<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Modules;

use PlugixaVideo\Core\Container;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The contract every Plugixa Video module implements.
 *
 * A module lives in `<root>/Modules/<Name>/Module.php` and is discovered by presence alone.
 */
interface ModuleInterface {

	/**
	 * Stable identifier, e.g. `videos`.
	 */
	public function id(): string;

	/**
	 * Create or update the module's tables. Must be idempotent.
	 */
	public function migrate(): void;

	/**
	 * Capabilities granted on activation.
	 *
	 * @return array<string, string[]> cap => role names.
	 */
	public function capabilities(): array;

	public function registerServices( Container $container ): void;

	public function registerRoutes( Container $container ): void;

	public function registerHooks( Container $container ): void;
}
