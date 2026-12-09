<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Videos\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Views and shares per day and device type: the dashboard's trend lines and its device split.
 *
 * Each event adds one to a counter row; nothing about the viewer is kept. The browser string is read
 * once to pick one of four words and then dropped.
 */
final class DailyStats {

	public const DEVICES = array( 'mobile', 'desktop', 'tablet', 'tv' );

	/**
	 * @param 'views'|'shares' $what
	 */
	public static function add( int $video_id, string $what ): void {
		global $wpdb;

		if ( $video_id <= 0 || ! in_array( $what, array( 'views', 'shares' ), true ) ) {
			return;
		}

		$views  = 'views' === $what ? 1 : 0;
		$shares = 'shares' === $what ? 1 : 0;

		// One atomic upsert: events at the same moment all land.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom counter table write.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, video_id, device, views, shares) VALUES (%s, %d, %s, %d, %d)
				ON DUPLICATE KEY UPDATE views = views + VALUES(views), shares = shares + VALUES(shares)',
				Db::table( Schema::VIDEO_DAYS ),
				gmdate( 'Y-m-d' ),
				$video_id,
				self::device( self::agent() ),
				$views,
				$shares
			)
		);
	}

	/**
	 * The device type a browser string names. TVs and tablets are checked first: their strings
	 * often also say "Mobile" or "Android".
	 */
	public static function device( string $agent ): string {
		if ( '' === $agent ) {
			return 'desktop';
		}

		if ( preg_match( '/smart-?tv|smarttv|googletv|appletv|hbbtv|netcast|web0s|webos.*tv|tizen.*tv|bravia|\bcrkey\b|roku|\baft[a-z]|\btv\b/i', $agent ) ) {
			return 'tv';
		}

		if ( preg_match( '/ipad|tablet|kindle|silk|playbook|(android(?!.*mobile))/i', $agent ) ) {
			return 'tablet';
		}

		if ( preg_match( '/mobi|iphone|ipod|android|windows phone|blackberry|opera mini/i', $agent ) ) {
			return 'mobile';
		}

		return 'desktop';
	}

	private static function agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 ) : '';
	}
}
