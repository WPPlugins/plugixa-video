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
 * How a module tells the App Manager what it is.
 *
 * A MODULE DESCRIBES ITSELF; CORE NEVER NAMES ONE. The catalogue of apps is collected the way the
 * string catalogues are: every module hands over its own entry.
 *
 * A METHOD RATHER THAN A FILTER, and that is why the interface exists. A module contributes its
 * strings and settings defaults from `registerHooks()` — but a DISABLED module never runs
 * `registerHooks()`, and it is precisely the disabled ones that must appear in the grid so somebody
 * can switch them back on. `ModuleRegistry::discover()` instantiates every module on disk whatever
 * its flag, so an instance method is always callable.
 *
 * A module that does not implement this is not listed, cannot be switched off, and always runs.
 *
 * @see AppState       for how `core`, `deps` and the stored flag resolve into one answer.
 * @see ModuleRegistry for which loops a disabled module sits out.
 */
interface AppInterface {

	/**
	 * The static description of this app.
	 *
	 * Called on the BOOT PATH for every module on every request — the registry needs `core` and
	 * `deps` before it can decide whether to run `registerHooks()`. So: an array literal and nothing
	 * else. No queries, no options, no `__()` (the label is a KEY resolved later — see `labels()`).
	 *
	 * `cron` names the hooks to unschedule when the app is switched off, WP-cron events and Action
	 * Scheduler jobs alike: skipping `registerHooks()` stops new scheduling, but an event already
	 * queued survives and would run with no callback.
	 *
	 * @return array{
	 *     order?: int,
	 *     category: string,
	 *     core: bool,
	 *     deps: string[],
	 *     default: bool,
	 *     label_key: string,
	 *     desc_key: string,
	 *     icon: string,
	 *     cron: string[]
	 * }
	 */
	public function app(): array;

	/**
	 * Live figures for the card, as whole translated phrases ("12 channels").
	 *
	 * NEVER ON THE BOOT PATH: only `GET /apps` calls this. Return nothing when there is nothing
	 * worth saying.
	 *
	 * @param Container $container The plugin container.
	 *
	 * @return string[]
	 */
	public function usage( Container $container ): array;

	/**
	 * This card's own name and description, translated.
	 *
	 * IT EXISTS BECAUSE A DISABLED MODULE CANNOT SPEAK FOR ITSELF: its catalogue is merged from
	 * `registerHooks()`, which it does not run. The App Manager merges these into the admin i18n map
	 * for every module on disk, so the card explaining what somebody switched off keeps explaining.
	 *
	 * Not on the boot path: `__()` before `init` loads the textdomain too early.
	 *
	 * @return array{label: string, desc: string}
	 */
	public function labels(): array;

	/**
	 * Why this app cannot be toggled right now, translated — or null when it can.
	 *
	 * @param Container $container The plugin container.
	 */
	public function blocker( Container $container ): ?string;
}
