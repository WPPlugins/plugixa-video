<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playlists;

use PlugixaVideo\Core\Database\Schema as Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `plvx_playlist_items` — the ordered videos of a playlist.
 */
final class Schema {

	public const ITEMS = 'playlist_items';

	/**
	 * @return string[]
	 */
	public static function install(): array {
		$table   = Db::table( self::ITEMS );
		$charset = Db::charset();

		$changes = Db::delta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  playlist_id bigint(20) unsigned NOT NULL,
  video_id bigint(20) unsigned NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  added_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY playlist_video (playlist_id,video_id),
  KEY playlist_position (playlist_id,position),
  KEY video (video_id)
) {$charset};"
		);
		Db::ensure_innodb( self::ITEMS );

		return $changes;
	}
}
