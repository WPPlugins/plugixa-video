<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Database;

use RuntimeException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers every module Schema uses. Tables are `{$wpdb->prefix}plvx_<name>`.
 *
 * Conventions for CREATE TABLE statements handed to delta(): lowercase types, two spaces after
 * `PRIMARY KEY`, every KEY named — dbDelta() parses the SQL textually and silently mis-diffs
 * anything else.
 */
final class Schema {

	/**
	 * The tables this plugin created on this site, by full name: what the uninstaller drops. Kept as
	 * a list so the uninstaller never has to find tables by a name pattern, and so no file needs to
	 * know every module's table names.
	 */
	public const TABLES_OPTION = 'plugixa_video_tables';

	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . 'plvx_' . $name;
	}

	/**
	 * Engine and charset clause. InnoDB is forced: progress and access writes need row-level
	 * locking, and a MyISAM default on old hosts would otherwise be inherited silently.
	 */
	public static function charset(): string {
		global $wpdb;

		return 'ENGINE=InnoDB ' . $wpdb->get_charset_collate();
	}

	/**
	 * Convert any of the named tables that is not already InnoDB (dbDelta never changes engines).
	 */
	public static function ensure_innodb( string ...$names ): void {
		global $wpdb;

		foreach ( $names as $name ) {
			$table = self::table( $name );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema introspection during migration, nothing to cache.
			$engine = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
					$table
				)
			);

			if ( null === $engine || 0 === strcasecmp( (string) $engine, 'InnoDB' ) ) {
				continue;
			}

			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ENGINE=InnoDB', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- migration of this plugin's own table.
		}
	}

	/**
	 * Run dbDelta over the statements, then check every table they create is really there.
	 *
	 * dbDelta() reports nothing when MySQL refuses a CREATE TABLE (a reserved word as a column
	 * name, a key too long for the charset): it lists the "change" and moves on. Without this
	 * check the migration would be recorded as done and every query on the table would fail.
	 *
	 * @return string[] The changes dbDelta reports.
	 * @throws RuntimeException When a table is missing afterwards.
	 */
	public static function delta( string ...$statements ): array {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$changes = array();
		foreach ( $statements as $sql ) {
			$changes = array_merge( $changes, (array) dbDelta( $sql ) );
			$error   = $wpdb->last_error;

			if ( ! preg_match( '/CREATE\s+TABLE\s+`?([^\s`(]+)/i', $sql, $match ) ) {
				continue;
			}

			if ( ! self::table_exists( $match[1] ) ) {
				throw new RuntimeException( esc_html( sprintf( 'Table %s could not be created: %s', $match[1], '' !== $error ? $error : 'unknown database error' ) ) );
			}

			self::remember( $match[1], true );
		}

		return $changes;
	}

	public static function exists( string $name ): bool {
		return self::table_exists( self::table( $name ) );
	}

	/**
	 * Whether a table can be read. Read rather than listed: SHOW TABLES does not list a temporary
	 * table, which is what every table is under the WordPress test suite.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;

		$quiet = $wpdb->suppress_errors();
		$found = false !== $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 0', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check, nothing to cache.
		$wpdb->suppress_errors( $quiet );

		return $found;
	}

	public static function drop( string ...$names ): void {
		global $wpdb;

		foreach ( $names as $name ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping this plugin's own table.
			self::remember( self::table( $name ), false );
		}
	}

	/**
	 * @return string[] Full names of the tables this plugin created and has not dropped.
	 */
	public static function created(): array {
		global $wpdb;

		$own = $wpdb->prefix . 'plvx_';

		return array_values( array_filter( (array) get_option( self::TABLES_OPTION, array() ), static fn( $table ): bool => is_string( $table ) && str_starts_with( $table, $own ) ) );
	}

	private static function remember( string $table, bool $add ): void {
		$known = self::created();
		$next  = $add ? array_values( array_unique( array_merge( $known, array( $table ) ) ) ) : array_values( array_diff( $known, array( $table ) ) );

		if ( $next !== $known ) {
			update_option( self::TABLES_OPTION, $next, false );
		}
	}
}
