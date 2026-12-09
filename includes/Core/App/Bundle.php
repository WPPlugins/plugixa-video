<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\App;

use PlugixaVideo\Core\Admin\Hmr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the React admin bundle.
 *
 * Two sources, chosen per request:
 *  - the Vite dev server (HMR), when `includes/Core/Admin/Hmr.php` exists AND the server answers
 *    (or `PLUGIXA_VIDEO_HMR` forces it). Hmr.php is deleted from release builds, so this branch
 *    cannot run on a customer site.
 *  - otherwise the built bundle, located through Vite's `manifest.json`, in the directory the
 *    `plugixa_video_admin_build_dir` filter names (an extension may ship a larger build).
 */
final class Bundle {

	public const HANDLE = 'plugixa-video-app';

	public const ROOT_ID = 'plugixa-video-root';

	private const ENTRY = 'src/main.tsx';

	/**
	 * WordPress's React script handles, which the built bundle reads instead of carrying its own.
	 */
	private const WORDPRESS_REACT = array( 'react', 'react-dom', 'react-jsx-runtime' );

	public static function enqueue(): void {
		if ( self::hmr_available() ) {
			Hmr::enqueue();
			return;
		}

		$dir   = self::build_dir();
		$entry = self::manifest_entry( $dir );

		if ( null === $entry ) {
			return;
		}

		// The bundle reads React from WordPress's globals (see vite.config.js). These are classic
		// scripts and the bundle a module, so they have run by the time the module evaluates.
		foreach ( self::WORDPRESS_REACT as $handle ) {
			wp_enqueue_script( $handle );
		}

		// Version null: the content hash in the filename is the cache-buster.
		wp_enqueue_script_module( self::HANDLE, PLUGIXA_VIDEO_URL . $dir . $entry, array(), null );

		$css = PLUGIXA_VIDEO_PATH . $dir . 'css/main.css';
		if ( file_exists( $css ) ) {
			wp_enqueue_style( self::HANDLE, PLUGIXA_VIDEO_URL . $dir . 'css/main.css', array(), (string) filemtime( $css ) );
		}
	}

	private static function hmr_available(): bool {
		if ( ! file_exists( PLUGIXA_VIDEO_PATH . 'includes/Core/Admin/Hmr.php' ) ) {
			return false;
		}

		if ( defined( 'PLUGIXA_VIDEO_HMR' ) ) {
			return (bool) PLUGIXA_VIDEO_HMR;
		}

		return Hmr::server_is_up();
	}

	/**
	 * The built entry file, relative to the build directory, or null when the app was never built.
	 */
	private static function manifest_entry( string $dir ): ?string {
		$path = PLUGIXA_VIDEO_PATH . $dir . 'manifest.json';

		if ( ! file_exists( $path ) ) {
			return null;
		}

		$manifest = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads Vite's manifest from this plugin's own build directory; WP_Filesystem would ask the host for FTP credentials to read a shipped file.
		$file     = is_array( $manifest ) ? ( $manifest[ self::ENTRY ]['file'] ?? null ) : null;

		return is_string( $file ) && '' !== $file ? $file : null;
	}

	private static function build_dir(): string {
		/**
		 * Filter the admin bundle's directory, relative to the plugin root.
		 *
		 * @param string $dir
		 */
		return (string) apply_filters( 'plugixa_video_admin_build_dir', 'assets/backend/build/' );
	}
}
