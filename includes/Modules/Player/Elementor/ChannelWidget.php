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
 * One channel and its videos.
 */
final class ChannelWidget extends ViewWidget {

	protected function tag(): string {
		return 'plvx_channel';
	}

	protected function record_type(): string {
		return 'plvx_channel';
	}

	public function get_icon(): string {
		return 'eicon-person';
	}
}
