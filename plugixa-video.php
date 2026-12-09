<?php

/**
 * Plugin Name: Plugixa Video
 * Plugin URI: https://www.plugixa.com/plugins/plugixa-video
 * Description: Turn WordPress into a video platform: a video library, one player for HLS, MP4, YouTube and Vimeo, open or members-only access, resume playback, and a React admin application.
 * Version: 1.1.1
 * Author: Plugixa
 * Author URI: https://www.plugixa.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: plugixa-video
 * Domain Path: /languages
 * Requires at least: 6.9
 * Requires PHP: 8.2
 *
 * @package   PlugixaVideo
 * @copyright 2026 Plugixa (https://plugixa.com)
 *
 */
declare (strict_types = 1);
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/*
 * ONE COPY AT A TIME. A second copy of the plugin can be installed beside this one; Freemius
 * deactivates the older copy only when the newer one is activated inside wp-admin. Activated from
 * WP-CLI or a hosting panel, both stay active — so whichever loads first owns the request and the
 * other steps aside before defining anything.
 */
if ( defined( 'PLUGIXA_VIDEO_PATH' ) ) {
    $plugixa_video_ignored_copy = plugin_basename( __FILE__ );
    add_action( 'admin_notices', static function () use($plugixa_video_ignored_copy) : void {
        if ( !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        echo '<div class="notice notice-warning"><p>';
        printf( 
            /* translators: %s: the plugin file that was not loaded, e.g. "plugixa-video/plugixa-video.php". */
            esc_html__( 'Two copies of Plugixa Video are active. Only one can run, so %s was not loaded. Deactivate the copy you no longer need — your videos are shared and stay as they are.', 'plugixa-video' ),
            '<code>' . esc_html( $plugixa_video_ignored_copy ) . '</code>'
         );
        echo '</p></div>';
    } );
    return;
}
define( 'PLUGIXA_VIDEO_VERSION', '1.1.1' );
define( 'PLUGIXA_VIDEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'PLUGIXA_VIDEO_URL', plugin_dir_url( __FILE__ ) );
define( 'PLUGIXA_VIDEO_BASENAME', plugin_basename( __FILE__ ) );
/*
 * FREEMIUS CREDENTIALS. Neither value is a secret; the account's secret key never goes in this file.
 */
define( 'PLUGIXA_VIDEO_FS_ID', '43618' );
define( 'PLUGIXA_VIDEO_FS_KEY', 'pk_0fdf4b62ba1591a219946519e561b' );
/**
 * Core Composer autoloader: the Freemius SDK plus the PSR-4 root `PlugixaVideo\` => includes/.
 */
$plugixa_video_autoload = PLUGIXA_VIDEO_PATH . 'vendor/autoload.php';
if ( !file_exists( $plugixa_video_autoload ) ) {
    add_action( 'admin_notices', static function () : void {
        echo '<div class="notice notice-error"><p>';
        esc_html_e( 'Plugixa Video: dependencies are missing. Run "composer install" in the plugin directory.', 'plugixa-video' );
        echo '</p></div>';
    } );
    return;
}
require_once $plugixa_video_autoload;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Freemius mandates this helper/global naming.
if ( !function_exists( 'plugixa_video_fs' ) ) {
    /**
     * Freemius SDK accessor.
     *
     * @return Freemius|null
     */
    function plugixa_video_fs() {
        global $plugixa_video_fs;
        if ( !isset( $plugixa_video_fs ) ) {
            $plugixa_video_sdk = PLUGIXA_VIDEO_PATH . 'vendor/freemius/wordpress-sdk/start.php';
            if ( !file_exists( $plugixa_video_sdk ) || '00000' === PLUGIXA_VIDEO_FS_ID ) {
                return null;
            }
            require_once $plugixa_video_sdk;
            $plugixa_video_fs = fs_dynamic_init( array(
                'id'               => PLUGIXA_VIDEO_FS_ID,
                'slug'             => 'plugixa-video',
                'type'             => 'plugin',
                'public_key'       => PLUGIXA_VIDEO_FS_KEY,
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'    => 'plugixa-video',
                    'support' => false,
                    'contact' => false,
                ),
                'is_live'          => true,
            ) );
            $plugixa_video_fs->add_filter( 'show_trial', '__return_false' );
        }
        return $plugixa_video_fs;
    }

    plugixa_video_fs();
    do_action( 'plugixa_video_fs_loaded' );
}
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
register_activation_hook( __FILE__, array(\PlugixaVideo\Core\Activator::class, 'activate') );
register_deactivation_hook( __FILE__, array(\PlugixaVideo\Core\Deactivator::class, 'deactivate') );
/*
 * Freemius ships its own uninstall.php and forbids the plugin from bundling one, so cleanup goes
 * through the SDK when it is running, and through register_uninstall_hook() until then.
 */
$plugixa_video_sdk_instance = plugixa_video_fs();
if ( null !== $plugixa_video_sdk_instance ) {
    \PlugixaVideo\Core\App\FreemiusPricing::register( $plugixa_video_sdk_instance );
    $plugixa_video_sdk_instance->add_filter( 'after_skip_url', array(\PlugixaVideo\Core\Setup\SiteSetup::class, 'after_opt_in_url') );
    $plugixa_video_sdk_instance->add_filter( 'after_connect_url', array(\PlugixaVideo\Core\Setup\SiteSetup::class, 'after_opt_in_url') );
    $plugixa_video_sdk_instance->add_action( 'after_uninstall', static function () : void {
        \PlugixaVideo\Core\Uninstaller::uninstall();
    } );
} else {
    register_uninstall_hook( __FILE__, array(\PlugixaVideo\Core\Uninstaller::class, 'uninstall') );
}
add_action( 'plugins_loaded', static function () : void {
    \PlugixaVideo\Core\Plugin::instance()->boot();
} );