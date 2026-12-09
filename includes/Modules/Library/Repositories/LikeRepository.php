<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Library\Repositories;

use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Library\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Likes (spec §3.4). The rows say who liked what; the public count lives in `_plvx_likes` post meta
 * and is RECOUNTED from the rows after every change rather than incremented, so a double click,
 * two tabs or an erased user can never leave it drifting.
 */
final class LikeRepository {

	public const META = '_plvx_likes';

	public function is_liked( int $user_id, int $video_id ): bool {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one indexed row.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND video_id = %d', Db::table( Schema::LIKES ), $user_id, $video_id ) );
	}

	public function like( int $user_id, int $video_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table write.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, video_id, created_at) VALUES (%d, %d, %s)', Db::table( Schema::LIKES ), $user_id, $video_id, current_time( 'mysql', true ) ) );

		return $this->recount( $video_id );
	}

	public function unlike( int $user_id, int $video_id ): int {
		global $wpdb;

		$removed = $wpdb->delete( Db::table( Schema::LIKES ), array( 'user_id' => $user_id, 'video_id' => $video_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table write.

		// Nothing removed, nothing to recount: the count is only ever written for a row that changed.
		return $removed ? $this->recount( $video_id ) : self::count( $video_id );
	}

	/**
	 * Likes given per day since `$from` on every video or one author's (the dashboard's trend). A
	 * like taken back is gone from its day too.
	 *
	 * @return array<string, int> Keyed by Y-m-d.
	 */
	public function by_day( string $from, int $author = 0 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count for the dashboard; per-request figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE( l.created_at ) AS day, COUNT(*) AS n FROM %i AS l INNER JOIN %i AS posts ON posts.ID = l.video_id
				WHERE l.created_at >= %s AND ( %d = 0 OR posts.post_author = %d ) GROUP BY day',
				Db::table( Schema::LIKES ),
				$wpdb->posts,
				$from . ' 00:00:00',
				$author,
				$author
			),
			ARRAY_A
		);

		return array_column( (array) $rows, 'n', 'day' );
	}

	public static function count( int $video_id ): int {
		return (int) get_post_meta( $video_id, self::META, true );
	}

	/**
	 * @return int[] Video ids the user liked, newest first.
	 */
	public function for_user( int $user_id, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, per-user.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT video_id FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', Db::table( Schema::LIKES ), $user_id, $limit ) ) );
	}

	/**
	 * Remove a user's likes (account deletion, GDPR erase) and fix the counts they touched.
	 */
	public function forget_user( int $user_id ): void {
		global $wpdb;

		$videos = $this->for_user( $user_id, PHP_INT_MAX );
		$wpdb->delete( Db::table( Schema::LIKES ), array( 'user_id' => $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.

		foreach ( $videos as $video_id ) {
			$this->recount( $video_id );
		}
	}

	public function forget_video( int $video_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::LIKES ), array( 'video_id' => $video_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}

	private function recount( int $video_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, indexed count.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE video_id = %d', Db::table( Schema::LIKES ), $video_id ) );
		update_post_meta( $video_id, self::META, $count );

		return $count;
	}
}
