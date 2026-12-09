<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Core\Plugin;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Settings;
use PlugixaVideo\Modules\Player\Strings;
use PlugixaVideo\Modules\Videos\PostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the public player bundle — only when a player is actually rendered on the page.
 *
 * Called from the shortcode's render, so pages without a player never load a byte of it. The
 * bundle is an ES module; hls.js is a separate chunk it imports on demand, so MP4, YouTube and
 * Vimeo pages never download it either.
 */
final class PublicAssets {

	public const HANDLE = 'plugixa-video-player';

	private const ENTRY = 'src/player.js';

	private const BUILD_DIR = 'assets/frontend/build/';

	private static bool $enqueued = false;

	public static function enqueue(): void {
		if ( self::$enqueued ) {
			return;
		}

		$manifest = self::manifest();
		$entry    = $manifest[ self::ENTRY ] ?? null;

		if ( ! is_array( $entry ) || empty( $entry['file'] ) ) {
			return;
		}

		self::$enqueued = true;

		foreach ( (array) ( $entry['css'] ?? array() ) as $index => $css ) {
			wp_enqueue_style( self::HANDLE . '-' . $index, PLUGIXA_VIDEO_URL . self::BUILD_DIR . $css, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the content hash in the filename is the cache-buster.
		}

		$branding = DesignTokens::css();

		if ( '' !== $branding ) {
			wp_register_style( self::HANDLE . '-branding', false, array(), PLUGIXA_VIDEO_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- src-less handle that only carries wp_add_inline_style().
			wp_enqueue_style( self::HANDLE . '-branding' );
			wp_add_inline_style( self::HANDLE . '-branding', $branding );
		}

		self::print_config();

		wp_enqueue_script_module( self::HANDLE, PLUGIXA_VIDEO_URL . self::BUILD_DIR . $entry['file'], array(), null );

		/**
		 * Fires after the public player/views assets are enqueued — add-ons enqueue their own here.
		 *
		 * @param string $config_handle The classic handle carrying window.PlugixaVideoPlayer.
		 */
		do_action( 'plugixa_video_public_assets', self::HANDLE . '-config' );
	}

	/**
	 * `window.PlugixaVideoPlayer`, on an empty classic handle printed before the module runs.
	 *
	 * The REST nonce is only printed for signed-in viewers: guests do not need one, and a nonce in a
	 * page served from a full-page cache would be stale for everyone after the first visitor.
	 */
	private static function print_config(): void {
		$config = array(
			'apiUrl' => esc_url_raw( rest_url( Plugin::REST_NAMESPACE . '/' ) ),
			'nonce'  => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'resume' => (bool) Settings::get( 'resume_playback', true ),
			// Only whether someone is signed in: views use it to show "Sign in" instead of library rows.
			'userId'   => get_current_user_id(),
			// The access modes this site serves, for the browse filter and the cards' badges.
			'accessModes' => PostType::access_modes(),
			'appearance' => (string) Settings::get( 'appearance', 'auto' ),
			// Only for people who can add videos: the empty browse page offers them the way in.
			'newVideo' => Capabilities::user_can( 'create', 'video' ) ? esc_url_raw( admin_url( 'admin.php?page=plugixa-video#/videos/new' ) ) : '',
			'pages'    => array(
				'browse'  => Settings::page_url( 'browse_page' ),
				'library' => Settings::page_url( 'library_page' ),
			),
			'login'  => esc_url_raw( wp_login_url( (string) get_permalink() ) ),
			'i18n'   => Strings::all(),
		);

		/**
		 * Filter the configuration handed to the public player.
		 *
		 * @param array<string, mixed> $config Player configuration.
		 */
		$config = (array) apply_filters( 'plugixa_video_player_config', $config );

		wp_register_script( self::HANDLE . '-config', '', array(), PLUGIXA_VIDEO_VERSION, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- src-less handle that only carries the inline config.
		wp_enqueue_script( self::HANDLE . '-config' );
		wp_add_inline_script( self::HANDLE . '-config', 'window.PlugixaVideoPlayer = ' . wp_json_encode( $config ) . ';', 'before' );
		DesignPreview::print_listener( self::HANDLE . '-config' );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function manifest(): array {
		$path = PLUGIXA_VIDEO_PATH . self::BUILD_DIR . 'manifest.json';

		if ( ! file_exists( $path ) ) {
			return array();
		}

		$manifest = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads Vite's manifest from this plugin's own build directory.

		return is_array( $manifest ) ? $manifest : array();
	}
}
