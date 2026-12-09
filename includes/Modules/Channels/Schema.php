<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Channels;

use PlugixaVideo\Core\Database\Schema as Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `plvx_subscriptions` — which member follows which channel; `plvx_subscriber_days` — gained and lost per day.
 */
final class Schema {

	public const SUBSCRIPTIONS   = 'subscriptions';
	public const SUBSCRIBER_DAYS = 'subscriber_days';

	/**
	 * @return string[]
	 */
	public static function install(): array {
		$table   = Db::table( self::SUBSCRIPTIONS );
		$days    = Db::table( self::SUBSCRIBER_DAYS );
		$charset = Db::charset();

		$changes = Db::delta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  channel_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_channel (user_id,channel_id),
  KEY channel (channel_id)
) {$charset};",
			// Subscribers gained and lost per channel and day: an unsubscribe deletes its row above,
			// so this is the only place a loss is remembered. Counts only, no member.
			"CREATE TABLE {$days} (
  day date NOT NULL,
  channel_id bigint(20) unsigned NOT NULL,
  gained int(10) unsigned NOT NULL DEFAULT 0,
  lost int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,channel_id),
  KEY channel_day (channel_id,day)
) {$charset};"
		);
		Db::ensure_innodb( self::SUBSCRIPTIONS, self::SUBSCRIBER_DAYS );

		return $changes;
	}
}
