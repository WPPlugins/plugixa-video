<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Modules;

use PlugixaVideo\Core\Activator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which apps are switched on: the stored flags, and the rules that turn them into an answer.
 *
 * TWO WORDS FOR TWO DIFFERENT THINGS, and keeping them apart is most of this class.
 *
 *   flag     what an administrator last chose, or the app's default. Stored.
 *   enabled  whether it actually runs, after `core` and dependencies are taken into account.
 *
 * They come apart whenever a dependency is off: the dependant is not running, but nobody turned it
 * off, and the App Manager card must not claim they did — otherwise switching the dependency back on
 * would leave the dependant mysteriously still dark. `flag` is what the button reflects; `enabled`
 * is what the rest of the plugin obeys.
 *
 * A SEPARATE OPTION, NOT A KEY INSIDE `plugixa_video_settings`:
 *
 * 1. It is read during `plugins_loaded`, before `ModuleRegistry::registerHooks()` — earlier than
 *    anything asks for settings. Autoloaded, so it costs no query.
 * 2. `Core\Settings` is a flat map of scalars with one sanitizer per key; a nested map of module
 *    flags would need a bespoke rule on a contract every module shares.
 * 3. The App Manager then owns its own storage and its own cleanup.
 */
final class AppState {

	public const OPTION = 'plugixa_video_apps';

	/**
	 * The drawers a card can be filed in. Not module names — Core may name these.
	 */
	public const CATEGORIES = array( 'core', 'content', 'audience', 'configuration', 'tools' );

	/**
	 * The stored map, read once per request.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $flags = null;

	/**
	 * What an administrator last chose, per module id.
	 *
	 * @return array<string, bool>
	 */
	public function flags(): array {
		if ( null === $this->flags ) {
			$this->flags = array();

			foreach ( (array) get_option( self::OPTION, array() ) as $id => $on ) {
				if ( is_string( $id ) ) {
					$this->flags[ $id ] = (bool) $on;
				}
			}
		}

		return $this->flags;
	}

	/**
	 * Resolve descriptors plus stored flags into one yes/no per module.
	 *
	 * - `core` wins over everything and never consults the flag, so a stale `false` left in the
	 *   option by an earlier version cannot black out the video library.
	 * - Otherwise the flag decides, defaulting to the descriptor's `default` when nobody has chosen.
	 * - A module with no descriptor is not in this map at all, and `ModuleRegistry::enabled()` reads
	 *   a missing id as ON: an add-on's module arrives through `plugixa_video_modules` knowing
	 *   nothing about this screen, and defaulting it to off would make it silently inert.
	 *
	 * Dependencies resolve to a FIXED POINT rather than in one pass: if C needs B and B needs A,
	 * turning A off has to reach C, and descriptors come in filesystem order, not dependency order.
	 * Bounded by the module count because each pass can only turn things off, never back on.
	 *
	 * @param array<string, array<string, mixed>> $descriptors Module id => normalised descriptor.
	 *
	 * @return array<string, bool> Module id => actually running.
	 */
	public function resolve( array $descriptors ): array {
		$flags   = $this->flags();
		$enabled = array();

		foreach ( $descriptors as $id => $descriptor ) {
			$enabled[ $id ] = ! empty( $descriptor['core'] )
				|| (bool) ( $flags[ $id ] ?? ( $descriptor['default'] ?? true ) );
		}

		$passes = count( $descriptors );

		for ( $pass = 0; $pass < $passes; $pass++ ) {
			$settled = true;

			foreach ( $descriptors as $id => $descriptor ) {
				if ( ! $enabled[ $id ] || ! empty( $descriptor['core'] ) ) {
					continue;
				}

				foreach ( (array) ( $descriptor['deps'] ?? array() ) as $dep ) {
					// A dependency nobody declared (a module not installed on this site) is not one that is off.
					if ( isset( $enabled[ $dep ] ) && ! $enabled[ $dep ] ) {
						$enabled[ $id ] = false;
						$settled        = false;
						break;
					}
				}
			}

			if ( $settled ) {
				break;
			}
		}

		return $enabled;
	}

	/**
	 * Write some flags, leaving every other stored flag exactly as it was.
	 *
	 * IT MERGES, IT NEVER REPLACES. A module whose files are not installed right now is not in the
	 * registry; a whole-map write would erase the record that the administrator had switched it off,
	 * and installing it again would bring it back on behind their back. `Core\Settings::keep_unclaimed()` does the same for settings.
	 *
	 * @param array<string, bool> $patch Module id => on.
	 *
	 * @return array<string, bool> The stored map afterwards.
	 */
	public function save( array $patch ): array {
		$flags = $this->flags();

		foreach ( $patch as $id => $on ) {
			if ( is_string( $id ) && '' !== $id ) {
				$flags[ $id ] = (bool) $on;
			}
		}

		ksort( $flags );

		// Switching an app on or off adds or removes its post types (series, playlists…): their
		// permalinks need new rewrite rules, flushed on the next `init`.
		if ( $flags !== $this->flags() ) {
			update_option( Activator::FLUSH_OPTION, 1 );
		}

		update_option( self::OPTION, $flags );

		$this->flags = $flags;

		return $flags;
	}

	/**
	 * Forget everything. The uninstaller's half of `OPTION`.
	 */
	public function forget(): void {
		delete_option( self::OPTION );

		$this->flags = null;
	}
}
