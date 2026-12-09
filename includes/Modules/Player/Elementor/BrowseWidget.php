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
 * Search, filters and rows of videos.
 */
final class BrowseWidget extends ViewWidget {

	protected function tag(): string {
		return 'plvx_browse';
	}

	public function get_icon(): string {
		return 'eicon-search';
	}
}
