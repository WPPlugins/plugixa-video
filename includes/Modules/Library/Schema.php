<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Library;

use PlugixaVideo\Core\Database\Schema as Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `plvx_favorites` — a member's saved videos (private to them).
 */
final class Schema {

	public const FAVORITES = 'favorites';
	public const LIKES     = 'likes';

	/**
	 * Same shape for both: one row per member and video. Favorites are private; likes are counted
	 * publicly (the count is cached in the `_plvx_likes` post meta).
	 *
	 * @return string[]
	 */
	public static function install(): array {
		$charset = Db::charset();
		$changes = array();

		foreach ( array( self::FAVORITES, self::LIKES ) as $name ) {
			$table   = Db::table( $name );
			$changes = array_merge(
				$changes,
				Db::delta(
					"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  video_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_video (user_id,video_id),
  KEY video (video_id)
) {$charset};"
				)
			);
		}

		Db::ensure_innodb( self::FAVORITES, self::LIKES );

		return $changes;
	}
}
