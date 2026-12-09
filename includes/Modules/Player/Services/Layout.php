<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How wide the player and views render inside the active theme.
 *
 * Uses WordPress's own alignment classes, so every theme that supports wide/full alignment —
 * block themes and most classic ones — places them correctly without plugin-specific CSS:
 *   full    → `alignfull`: the full width of the theme's container (content keeps the theme's
 *             side padding, see views.css);
 *   wide    → `alignwide`: the theme's wide width, aligned with its header and footer;
 *   content → no class: the theme's reading width.
 */
final class Layout {

	/**
	 * The alignment class, from a shortcode's `width` attribute or else the site setting.
	 */
	public static function align_class( string $override = '' ): string {
		$width = in_array( $override, Settings::LAYOUT_WIDTHS, true ) ? $override : (string) Settings::get( 'layout_width', 'full' );

		return match ( $width ) {
			'full'  => 'alignfull',
			'wide'  => 'alignwide',
			default => '',
		};
	}
}
