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
 * Reads and writes `plvx_favorites`.
 */
final class FavoriteRepository {

	public function is_favorite( int $user_id, int $video_id ): bool {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one indexed row.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND video_id = %d', Db::table( Schema::FAVORITES ), $user_id, $video_id ) );
	}

	public function add( int $user_id, int $video_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table write; IGNORE makes a double click harmless.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, video_id, created_at) VALUES (%d, %d, %s)', Db::table( Schema::FAVORITES ), $user_id, $video_id, current_time( 'mysql', true ) ) );
	}

	public function remove( int $user_id, int $video_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::FAVORITES ), array( 'user_id' => $user_id, 'video_id' => $video_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table write.
	}

	/**
	 * @return array<int, array{video_id:int, created_at:string}> Newest first.
	 */
	public function for_user( int $user_id, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, per-user.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT video_id, created_at FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d', Db::table( Schema::FAVORITES ), $user_id, $limit ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'video_id'   => (int) $row['video_id'],
				'created_at' => (string) $row['created_at'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	public function forget_user( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->delete( Db::table( Schema::FAVORITES ), array( 'user_id' => $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}

	public function forget_video( int $video_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::FAVORITES ), array( 'video_id' => $video_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}
}
