<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Admin;

use PlugixaVideo\Core\App\Bundle;
use PlugixaVideo\Core\App\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin-screen assets, and isolation of the React/MUI app from wp-admin's CSS.
 *
 * ISOLATION BY REMOVAL, NOT BY RESET. wp-admin's `forms.css` styles `input[type=text]` with
 * selectors that outrank MUI's single-class rules, and no reset can win that specificity fight
 * reliably. So on this screen only, the stylesheets that style content are not printed at all.
 * `wp_dequeue_style('forms')` does not work — the `wp-admin` meta-handle depends on it and re-adds
 * it — which is why this filters `print_styles_array` instead.
 */
final class Assets {

	/**
	 * Stylesheets that style page CONTENT, removed on this screen. The menu, admin bar, dashicons and
	 * `common` stay: they style the chrome around the app.
	 */
	private const DROP_STYLES = array(
		'forms',
		'dashboard',
		'list-tables',
		'edit',
		'revisions',
		'media',
		'themes',
		'about',
		'nav-menus',
		'widgets',
		'wp-pointer',
	);

	private const BODY_CLASS = 'plugixa-video-screen';

	private bool $on_screen = false;

	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'print_styles_array', array( $this, 'strip_unused_admin_styles' ) );
		add_filter( 'admin_body_class', array( $this, 'mark_body' ) );
	}

	/**
	 * A body class, so the few rules below also reach MUI portals (menus, dialogs) mounted on body.
	 */
	public function mark_body( string $classes ): string {
		return $this->on_screen ? trim( $classes . ' ' . self::BODY_CLASS ) : $classes;
	}

	public function enqueue( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'plugixa-video' ) ) {
			return;
		}

		$this->on_screen = true;

		Bundle::enqueue();
		Config::inject( 'admin' );
		$this->reset_admin_chrome();

		// The video form picks posters and MP4 files from the media library.
		wp_enqueue_media();

		/**
		 * Fires after the admin app's assets are enqueued.
		 *
		 * @param string $hook_suffix The current admin page.
		 */
		do_action( 'plugixa_video_enqueue_assets', $hook_suffix );
	}

	/**
	 * @param string[] $handles Style handles about to print.
	 * @return string[]
	 */
	public function strip_unused_admin_styles( array $handles ): array {
		if ( ! $this->on_screen ) {
			return $handles;
		}

		return array_values( array_diff( $handles, self::DROP_STYLES ) );
	}

	/**
	 * What survives the strip: `common.css` padding and the colour-scheme focus ring.
	 */
	private function reset_admin_chrome(): void {
		$body = 'body.' . self::BODY_CLASS;

		wp_register_style( 'plugixa-video-admin', false, array(), PLUGIXA_VIDEO_VERSION ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters -- src-less handle that only carries wp_add_inline_style().
		wp_enqueue_style( 'plugixa-video-admin' );
		wp_add_inline_style(
			'plugixa-video-admin',
			'#wpcontent{padding-left:0}'
			. '#wpbody-content{padding-bottom:0}'
			. '#wpfooter{display:none}'
			. '#' . Bundle::ROOT_ID . '{margin:0}'
			. $body . ' input:focus,' . $body . ' select:focus,' . $body . ' textarea:focus{box-shadow:none}'
			. $body . ' a:focus{box-shadow:none}'
			. $body . ' h1,' . $body . ' h2,' . $body . ' h3,' . $body . ' h4,' . $body . ' h5,' . $body . ' h6{color:inherit}'
		);
	}
}
