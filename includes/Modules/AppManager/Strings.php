<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\AppManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two card labels this module owns: its own card, and the Settings screen's (a screen, not a
 * module, so it has no `labels()` to answer for itself).
 *
 * HAND-MAINTAINED. The App Manager SCREEN's strings are literal `t()` calls and land in the generated
 * `Core\Admin\Strings`; these are rendered through `t( app.label_key, … )`, which the extractor
 * cannot see.
 */
final class Strings {

	/**
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'app_app_manager'      => __( 'App manager', 'plugixa-video' ),
			'app_app_manager_desc' => __( 'Turn features on and off. Anything switched off keeps its data.', 'plugixa-video' ),
			'app_settings'         => __( 'Settings', 'plugixa-video' ),
			'app_settings_desc'    => __( 'Global configuration: pages, the player and each app\'s own options.', 'plugixa-video' ),
		);
	}
}
