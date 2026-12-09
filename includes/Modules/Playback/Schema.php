<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback;

use PlugixaVideo\Core\Database\Schema as Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `plvx_progress` — one row per member and video: where they stopped, and whether they finished.
 */
final class Schema {

	public const PROGRESS = 'progress';

	/**
	 * @return string[]
	 */
	public static function tables(): array {
		return array( self::PROGRESS );
	}

	/**
	 * @return string[]
	 */
	public static function install(): array {
		$changes = Db::delta( self::progress( Db::charset() ) );
		Db::ensure_innodb( ...self::tables() );

		return $changes;
	}

	private static function progress( string $charset ): string {
		$table = Db::table( self::PROGRESS );

		return "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  video_id bigint(20) unsigned NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  duration int(10) unsigned NOT NULL DEFAULT 0,
  completed tinyint(1) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_video (user_id,video_id),
  KEY user_updated (user_id,updated_at)
) {$charset};";
	}
}
