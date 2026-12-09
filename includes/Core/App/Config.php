<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\App;

use PlugixaVideo\Core\Admin\Strings;
use PlugixaVideo\Core\Plugin;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints `window.PlugixaVideoConfig` for the admin application.
 *
 * Attached to an empty CLASSIC script handle because an inline script cannot be attached to a
 * script module, which is how the bundle itself is enqueued.
 */
final class Config {

	private const HANDLE = 'plugixa-video-config';

	/**
	 * Settings keys the app needs without a round-trip. Everything else is fetched from /settings.
	 */
	private const PUBLIC_SETTINGS = array();

	/**
	 * @param string               $context Where the app is mounted (`admin`).
	 * @param array<string, mixed> $extra   Merged over the defaults.
	 */
	public static function inject( string $context, array $extra = array() ): void {
		$user = wp_get_current_user();

		$config = array_merge(
			array(
				'apiUrl'      => esc_url_raw( rest_url( Plugin::REST_NAMESPACE . '/' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'adminUrl'    => esc_url_raw( admin_url() ),
				'homeUrl'     => esc_url_raw( home_url( '/' ) ),
				'context'     => $context,
				'permissions' => Capabilities::map(),
				'version'     => PLUGIXA_VIDEO_VERSION,
				'i18n'        => self::translations(),
				'currentUser' => array(
					'id'    => $user->ID,
					'name'  => $user->display_name,
					'email' => $user->user_email,
				),
				'env'         => wp_get_environment_type(),
				'logoutUrl'   => esc_url_raw( wp_logout_url() ),
				'settings'    => array_intersect_key( Settings::all(), array_flip( self::PUBLIC_SETTINGS ) ),
				'isRtl'       => is_rtl(),

				// Which edition the app shows (Edition::current()): it decides whether the plans page shows.
				'edition'     => Edition::current(),

				// Where "See Pro plans" goes. A link the admin clicks, never a request: the app's own
				// source names no outside host, so the address travels from here.
				'pricingUrl'  => Edition::PRICING_URL,
			),
			$extra
		);

		/**
		 * Filter the configuration handed to the admin application.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		$config = (array) apply_filters( 'plugixa_video_admin_config', $config );

		wp_register_script( self::HANDLE, '', array(), PLUGIXA_VIDEO_VERSION, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion -- src-less handle that only carries the inline config.
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, 'window.PlugixaVideoConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * @return array<string, string>
	 */
	private static function translations(): array {
		/**
		 * Filter the strings handed to the admin application. Modules merge their own catalogue.
		 *
		 * @param array<string, string> $strings Key => translated text.
		 */
		return (array) apply_filters( 'plugixa_video_admin_i18n_strings', Strings::all() );
	}
}
