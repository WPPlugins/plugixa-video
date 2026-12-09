<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Admin;

use PlugixaVideo\Core\App\Bundle;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Setup\SiteSetup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin menu and the mount point for the React application.
 *
 * Every Plugixa Video screen is a route inside one single-page app, so the submenus are hash
 * links into it rather than separate PHP pages.
 */
final class Admin {

	public const SLUG = 'plugixa-video';

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'open_setup_after_activation' ) );
	}

	/**
	 * Open the wizard once after this plugin alone was activated. Never on a bulk activation, where
	 * the owner is in the middle of something else.
	 */
	public function open_setup_after_activation(): void {
		if ( ! get_option( SiteSetup::REDIRECT_OPTION ) ) {
			return;
		}

		delete_option( SiteSetup::REDIRECT_OPTION );

		// The licence or opt-in screen comes first and adds to the address itself, which a #/setup would swallow.
		$sdk = function_exists( 'plugixa_video_fs' ) ? plugixa_video_fs() : null;
		if ( null !== $sdk && $sdk->is_activation_mode() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads whether WordPress is reporting a bulk activation.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! Capabilities::can_manage_settings() ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '#/setup' ) );
		exit;
	}

	public function add_menu(): void {
		add_menu_page(
			__( 'Plugixa Video', 'plugixa-video' ),
			__( 'Plugixa Video', 'plugixa-video' ),
			Capabilities::MANAGE,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-video-alt3',
			30
		);

		$render = array( $this, 'render' );

		add_submenu_page(
			self::SLUG,
			__( 'Videos', 'plugixa-video' ),
			__( 'Videos', 'plugixa-video' ),
			Capabilities::MANAGE,
			self::SLUG,
			$render
		);

		/**
		 * Register additional Plugixa Video admin submenus.
		 *
		 * Modules hook this, so none has to edit this file to appear in the menu.
		 *
		 * @param string   $parent_slug The Plugixa Video top-level menu slug.
		 * @param callable $render      Callback that renders the app container.
		 */
		do_action( 'plugixa_video_admin_submenus', self::SLUG, $render );
	}

	/**
	 * The app's mount point. React takes over from here.
	 *
	 * The markup is `Bundle`'s rather than a literal, because `[plugixa_video_app]` needs the same
	 * element and `main.tsx` finds it by id — three files agreeing on one string, none of which is
	 * where you would look for the other two.
	 */
	public function render(): void {
		printf( '<div id="%s"></div>', esc_attr( Bundle::ROOT_ID ) );
	}
}
