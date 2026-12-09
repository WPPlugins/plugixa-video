<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core;

use PlugixaVideo\Core\Modules\ModuleRegistry;
use PlugixaVideo\Core\Security\Capabilities;
use PlugixaVideo\Core\Setup\SiteSetup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation and schema migration.
 */
final class Activator {

	/**
	 * Option that asks the next `init` to flush rewrite rules. Activation runs before the post types
	 * are registered, so flushing here would store rules without the `plvx_video` permalinks.
	 */
	public const FLUSH_OPTION = 'plugixa_video_flush_rewrites';

	public static function activate(): void {
		self::migrate();

		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}

		update_option( self::FLUSH_OPTION, 1 );

		SiteSetup::request_redirect();

		/**
		 * Fires after Plugixa Video is activated and its tables exist.
		 */
		do_action( 'plugixa_video_activated' );
	}

	/**
	 * The last failed migration: `at` (timestamp), `version`, and `modules` (id => reason).
	 * Its presence is what shows the admin notice.
	 */
	public const FAILURE_OPTION = 'plugixa_video_migration_failure';

	/**
	 * How long the drift guard waits before trying a failed migration again by itself. Each try runs
	 * dbDelta over every table, so retrying on every request would slow the whole site; "Try again"
	 * in the notice skips the wait.
	 */
	public const RETRY_AFTER = HOUR_IN_SECONDS;

	/**
	 * Create or update every module's tables and grant capabilities. Idempotent (dbDelta), so it is
	 * safe on activation and on any request where the schema drift guard finds it out of date.
	 *
	 * The version is recorded only when EVERY module migrated: a partial success recorded as done
	 * would never be retried, and the missing table would fail every query that touches it.
	 *
	 * @return array<string, string> Module id => why its migration failed; empty on success.
	 */
	public static function migrate(): array {
		$modules = Plugin::instance()->modules();

		if ( ! $modules->all() ) {
			$modules->discover();
		}

		$failures = $modules->migrate();

		Capabilities::grant(
			array_merge(
				array_fill_keys( Capabilities::ALL, array( 'administrator' ) ),
				$modules->capabilities()
			)
		);

		if ( $failures ) {
			update_option(
				self::FAILURE_OPTION,
				array(
					'at'      => time(),
					'version' => PLUGIXA_VIDEO_VERSION,
					'modules' => $failures,
				),
				false
			);

			return $failures;
		}

		delete_option( self::FAILURE_OPTION );
		update_option( 'plugixa_video_db_version', PLUGIXA_VIDEO_VERSION );
		update_option( 'plugixa_video_module_set', $modules->fingerprint() );

		return array();
	}

	public static function schema_is_current( ModuleRegistry $modules ): bool {
		return PLUGIXA_VIDEO_VERSION === get_option( 'plugixa_video_db_version' )
			&& $modules->fingerprint() === get_option( 'plugixa_video_module_set' );
	}

	/**
	 * Should the drift guard migrate on this request? Yes when the schema is out of date, unless a
	 * migration of this same version failed less than RETRY_AFTER ago.
	 */
	public static function should_migrate( ModuleRegistry $modules ): bool {
		if ( self::schema_is_current( $modules ) ) {
			return false;
		}

		$failure = get_option( self::FAILURE_OPTION );

		return ! is_array( $failure )
			|| PLUGIXA_VIDEO_VERSION !== ( $failure['version'] ?? '' )
			|| time() - (int) ( $failure['at'] ?? 0 ) >= self::RETRY_AFTER;
	}

	/**
	 * Flush rewrite rules once, after the post types registered on `init`.
	 */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( self::FLUSH_OPTION ) ) {
			delete_option( self::FLUSH_OPTION );
			flush_rewrite_rules( false );
		}
	}
}
