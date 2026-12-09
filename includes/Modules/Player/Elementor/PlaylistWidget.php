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
 * One playlist, in its own order.
 */
final class PlaylistWidget extends ViewWidget {

	protected function tag(): string {
		return 'plvx_playlist';
	}

	protected function record_type(): string {
		return 'plvx_playlist';
	}

	public function get_icon(): string {
		return 'eicon-bullet-list';
	}
}
