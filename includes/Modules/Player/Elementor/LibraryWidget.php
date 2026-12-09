<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The signed-in member's favorites, playlists and history.
 */
final class LibraryWidget extends ViewWidget {

	protected function tag(): string {
		return 'plvx_library';
	}

	public function get_icon(): string {
		return 'eicon-favorite';
	}
}
