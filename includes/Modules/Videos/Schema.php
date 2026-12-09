<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos;

use PlugixaVideo\Core\Database\Schema as Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `plvx_video_days` — views and shares per video, day and device type, for the dashboard's trends.
 *
 * Counts only: no viewer, no address, no browser string is kept. The device is one of four words.
 */
final class Schema {

	public const VIDEO_DAYS = 'video_days';

	/**
	 * @return string[]
	 */
	public static function install(): array {
		$table   = Db::table( self::VIDEO_DAYS );
		$charset = Db::charset();

		$changes = Db::delta(
			"CREATE TABLE {$table} (
  day date NOT NULL,
  video_id bigint(20) unsigned NOT NULL,
  device varchar(8) NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  shares int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,video_id,device),
  KEY video_day (video_id,day)
) {$charset};"
		);
		Db::ensure_innodb( self::VIDEO_DAYS );

		return $changes;
	}
}
