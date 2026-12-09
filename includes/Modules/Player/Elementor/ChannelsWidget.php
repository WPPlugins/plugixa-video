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
 * A grid of all channels.
 */
final class ChannelsWidget extends ViewWidget {

	protected function tag(): string {
		return 'plvx_channels';
	}

	public function get_icon(): string {
		return 'eicon-gallery-grid';
	}
}
