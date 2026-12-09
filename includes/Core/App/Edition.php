<?php
/**
 * Which edition is installed, as the admin app is told it (it decides whether to show the plans
 * page). An add-on that extends the plugin answers the filter; no licence is ever checked.
 *
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\App;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The installed edition.
 */
final class Edition {

	/**
	 * The plans page on plugixa.com, for the app's "See Pro plans" link.
	 */
	public const PRICING_URL = 'https://www.plugixa.com/plugins/plugixa-video#pricing';

	/**
	 * `free` unless an extension says otherwise.
	 */
	public static function current(): string {
		/**
		 * Filter the edition name the admin app is given.
		 *
		 * @param string $edition
		 */
		return (string) apply_filters( 'plugixa_video_edition', 'free' );
	}
}
