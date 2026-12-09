<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core;

use PlugixaVideo\Core\Database\Schema;
use PlugixaVideo\Core\Modules\AppState;
use PlugixaVideo\Core\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What deleting the plugin does to the video library.
 *
 * BY DEFAULT, NOTHING: deleting the plugin removes its files and keeps the data. Data is erased only
 * when an administrator switched `delete_data_on_uninstall` on, and even then not while another copy
 * of the plugin is still installed, because both copies share the same data.
 *
 * Media library attachments are never deleted here (spec: media files are never deleted without a
 * confirmation): the switch itself is that confirmation for the plugin's OWN files (uploaded
 * sources and generated renditions), which nothing else can use.
 *
 * The plugin is not booted during an uninstall (WordPress and Freemius both run it after
 * `plugins_loaded`), so no module listener is attached and no post type or taxonomy is registered.
 * Everything is therefore erased here directly, found by the plugin's prefixes. On multisite each
 * site decides with its own switch.
 */
final class Uninstaller {

	public const SETTING = 'delete_data_on_uninstall';

	public const REFUSED = 'refused';
	public const KEPT    = 'kept';
	public const ERASED  = 'erased';

	public static function uninstall(): void {
		// Deleting the plugin loads it first. The job queue's end-of-request task would then need
		// class files WordPress has just deleted: a fatal error, on a delete that worked.
		if ( class_exists( 'ActionScheduler_QueueRunner', false ) ) {
			remove_action( 'shutdown', array( \ActionScheduler_QueueRunner::instance(), 'maybe_dispatch_async_request' ) );
		}

		self::run( WP_PLUGIN_DIR, PLUGIXA_VIDEO_BASENAME );
	}

	/**
	 * @return string One of REFUSED, KEPT, ERASED — returned so tests can assert the decision.
	 */
	public static function run( string $plugins_dir, string $own_basename ): string {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return self::REFUSED;
		}

		if ( array() !== self::other_copies( $plugins_dir, $own_basename ) ) {
			return self::KEPT;
		}

		if ( ! is_multisite() ) {
			return self::run_site();
		}

		$result = self::KEPT;
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			if ( self::ERASED === self::run_site() ) {
				$result = self::ERASED;
			}
			restore_current_blog();
		}

		return $result;
	}

	/**
	 * The current site: erased only if its administrator switched erasing on.
	 */
	private static function run_site(): string {
		$settings = get_option( Settings::OPTION, array() );
		if ( ! is_array( $settings ) || true !== ( $settings[ self::SETTING ] ?? false ) ) {
			return self::KEPT;
		}

		self::erase();

		return self::ERASED;
	}

	/**
	 * Other installed copies of this plugin, identified by text domain.
	 *
	 * @return string[]
	 */
	public static function other_copies( string $plugins_dir, string $own_basename ): array {
		$own_folder = dirname( $own_basename );
		$found      = array();

		foreach ( (array) glob( trailingslashit( $plugins_dir ) . '*/' . basename( $own_basename ) ) as $file ) {
			if ( ! is_string( $file ) || basename( dirname( $file ) ) === $own_folder ) {
				continue;
			}

			$headers = get_file_data( $file, array( 'domain' => 'Text Domain' ) );
			if ( 'plugixa-video' === $headers['domain'] ) {
				$found[] = $file;
			}
		}

		return $found;
	}

	private static function erase(): void {
		global $wpdb;

		/**
		 * Fires before the plugin's tables and options are erased (attached only when the plugin
		 * happens to be booted; the erasing below does not depend on it).
		 */
		do_action( 'plugixa_video_uninstall' );

		self::erase_posts();
		self::erase_terms();
		self::erase_user_meta();
		Deactivator::clear_schedules();
		self::erase_files();
		self::erase_role();

		// Exactly the tables the plugin recorded creating, never a name pattern.
		foreach ( Schema::created() as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: dropping this plugin's own tables after the administrator opted in.
		}

		delete_option( Settings::OPTION );
		delete_option( 'plugixa_video_db_version' );
		delete_option( 'plugixa_video_module_set' );
		delete_option( Activator::FLUSH_OPTION );
		delete_option( Activator::FAILURE_OPTION );

		// Directly as well as through the App Manager's own `plugixa_video_uninstall` listener: during
		// an uninstall the plugin is usually not booted, so no module listener is attached at all.
		delete_option( AppState::OPTION );

		// Every other option a module stored under the plugin prefix (API keys among them). By prefix,
		// not by name: modules are not booted here. Transients are options too, under WordPress's own prefixes, and WordPress keeps
		// each taxonomy's hierarchy in `<taxonomy>_children`.
		foreach ( array( 'plugixa_video_', 'plvx_', '_transient_plugixa_video_', '_transient_timeout_plugixa_video_', '_site_transient_plugixa_video_', '_site_transient_timeout_plugixa_video_' ) as $prefix ) {
			$options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: listing this plugin's own options, nothing to cache.
			foreach ( $options as $option ) {
				delete_option( $option );
			}
		}

		Capabilities::revoke_all();
	}

	/**
	 * The plugin's folders under uploads/: `plugixa-video` and `plugixa-video-private`.
	 */
	private static function erase_files(): void {
		$base = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'plugixa-video';

		foreach ( array( $base, $base . '-private' ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				continue;
			}

			$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $items as $item ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- removing this plugin's own files on uninstall.
				$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- see above.
		}
	}

	/**
	 * Removes the roles this plugin added (all named `plvx_*`). Someone who had only such a role stays
	 * able to sign in, as a subscriber.
	 */
	private static function erase_role(): void {
		global $wpdb;

		// Also from the users themselves: a role may be unregistered already, its users still hold it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall only.
		$held = $wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE meta_key = %s AND meta_value LIKE %s', $wpdb->usermeta, $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"plvx_' ) . '%' ) );
		$names = array_keys( wp_roles()->roles );
		foreach ( $held as $caps ) {
			$caps  = maybe_unserialize( $caps );
			$names = array_merge( $names, is_array( $caps ) ? array_keys( $caps ) : array() );
		}
		$names = array_unique( array_filter( $names, static fn( $name ): bool => str_starts_with( (string) $name, 'plvx_' ) ) );

		foreach ( $names as $name ) {
			foreach ( get_users( array( 'role' => $name ) ) as $user ) {
				// remove_cap(), because remove_role() does nothing once the role is no longer registered.
				$user->remove_cap( (string) $name );
				if ( ! $user->roles ) {
					$user->add_role( 'subscriber' );
				}
			}

			remove_role( (string) $name );
		}
	}

	/**
	 * Every post of the plugin's post types (all named `plvx_*`), with its meta and term links.
	 */
	private static function erase_posts(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: the post types are not registered, so WP_Query cannot list them.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type LIKE %s', $wpdb->posts, $wpdb->esc_like( 'plvx_' ) . '%' ) );

		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * Every term of the plugin's taxonomies (all named `plvx_*`). wp_delete_term() needs the
	 * taxonomy registered, so each is registered bare for the occasion.
	 */
	private static function erase_terms(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: listing this plugin's own taxonomies, nothing to cache.
		$taxonomies = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT taxonomy FROM %i WHERE taxonomy LIKE %s', $wpdb->term_taxonomy, $wpdb->esc_like( 'plvx_' ) . '%' ) );

		foreach ( $taxonomies as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				register_taxonomy( $taxonomy, array() );
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
				wp_delete_term( (int) $term_id, $taxonomy );
			}
		}
	}

	/**
	 * Every user meta the plugin stored (digest preferences and the like), by prefix.
	 */
	private static function erase_user_meta(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: listing this plugin's own meta keys, nothing to cache.
		$keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s OR meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( 'plugixa_video_' ) . '%', $wpdb->esc_like( '_plvx_' ) . '%' ) );

		foreach ( $keys as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}
}
