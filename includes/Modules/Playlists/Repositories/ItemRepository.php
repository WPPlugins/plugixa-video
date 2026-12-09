<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playlists\Repositories;

use PlugixaVideo\Core\Database\InList;
use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Playlists\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes `plvx_playlist_items`.
 */
final class ItemRepository {

	/** @var array<int, int[]> playlist => video ids in order, filled by prime(). */
	private array $memo = array();

	/**
	 * Read the items of a page of playlists in one query (a playlist list then costs the same
	 * whatever its length); video_ids() answers from it.
	 *
	 * @param int[] $playlist_ids
	 */
	public function prime( array $playlist_ids ): void {
		global $wpdb;

		$playlist_ids = array_values( array_unique( array_filter( array_map( 'absint', $playlist_ids ) ) ) );
		if ( ! $playlist_ids ) {
			return;
		}

		list( $min, $max, $set ) = InList::ids( $playlist_ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, indexed; kept for this request only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT playlist_id, video_id FROM %i WHERE playlist_id BETWEEN %d AND %d AND FIND_IN_SET( playlist_id, %s ) ORDER BY playlist_id ASC, position ASC, id ASC', Db::table( Schema::ITEMS ), $min, $max, $set ), ARRAY_A );

		$memo = array_fill_keys( $playlist_ids, array() );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( count( $memo[ (int) $row['playlist_id'] ] ) < self::MAX_ITEMS ) {
				$memo[ (int) $row['playlist_id'] ][] = (int) $row['video_id'];
			}
		}
		$this->memo = $memo + $this->memo;
	}

	public const MAX_ITEMS = 500;

	/**
	 * @return int[] Video ids in playlist order.
	 */
	public function video_ids( int $playlist_id ): array {
		global $wpdb;

		if ( isset( $this->memo[ $playlist_id ] ) ) {
			return $this->memo[ $playlist_id ];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, indexed.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT video_id FROM %i WHERE playlist_id = %d ORDER BY position ASC, id ASC LIMIT %d',
				Db::table( Schema::ITEMS ),
				$playlist_id,
				self::MAX_ITEMS
			)
		);

		return array_map( 'intval', $ids );
	}

	public function count( int $playlist_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, indexed.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE playlist_id = %d', Db::table( Schema::ITEMS ), $playlist_id ) );
	}

	/**
	 * Append a video (no-op when already there). Returns false when the playlist is full.
	 */
	public function add( int $playlist_id, int $video_id ): bool {
		global $wpdb;

		unset( $this->memo[ $playlist_id ] );

		if ( $this->count( $playlist_id ) >= self::MAX_ITEMS ) {
			return false;
		}

		$table = Db::table( Schema::ITEMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table write.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (playlist_id, video_id, position, added_at)
				SELECT %d, %d, COALESCE(MAX(position), 0) + 1, %s FROM %i WHERE playlist_id = %d',
				$table,
				$playlist_id,
				$video_id,
				current_time( 'mysql', true ),
				$table,
				$playlist_id
			)
		);

		return true;
	}

	public function remove( int $playlist_id, int $video_id ): void {
		global $wpdb;

		unset( $this->memo[ $playlist_id ] );

		$wpdb->delete( Db::table( Schema::ITEMS ), array( 'playlist_id' => $playlist_id, 'video_id' => $video_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table write.
	}

	/**
	 * Re-number the playlist in the given order. Ids not in the playlist are ignored; videos the
	 * order leaves out keep their place after the ordered ones.
	 *
	 * @param int[] $video_ids
	 */
	public function reorder( int $playlist_id, array $video_ids ): void {
		global $wpdb;

		unset( $this->memo[ $playlist_id ] );

		$current = $this->video_ids( $playlist_id );
		$ordered = array_values( array_intersect( array_unique( array_map( 'intval', $video_ids ) ), $current ) );
		$ordered = array_merge( $ordered, array_values( array_diff( $current, $ordered ) ) );

		foreach ( $ordered as $index => $video_id ) {
			$wpdb->update( Db::table( Schema::ITEMS ), array( 'position' => $index + 1 ), array( 'playlist_id' => $playlist_id, 'video_id' => $video_id ), array( '%d' ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table write, one playlist.
		}
	}

	/**
	 * Which of the given playlists contain the video.
	 *
	 * @param int[] $playlist_ids
	 * @return int[]
	 */
	public function containing( int $video_id, array $playlist_ids ): array {
		global $wpdb;

		if ( ! $playlist_ids ) {
			return array();
		}

		list( $min, $max, $set ) = InList::ids( $playlist_ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; a per-member lookup.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT playlist_id FROM %i WHERE video_id = %d AND playlist_id BETWEEN %d AND %d AND FIND_IN_SET( playlist_id, %s )', Db::table( Schema::ITEMS ), $video_id, $min, $max, $set ) );

		return array_map( 'intval', $ids );
	}

	public function forget_playlist( int $playlist_id ): void {
		global $wpdb;

		unset( $this->memo[ $playlist_id ] );

		$wpdb->delete( Db::table( Schema::ITEMS ), array( 'playlist_id' => $playlist_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}

	public function forget_video( int $video_id ): void {
		global $wpdb;

		$this->memo = array();

		$wpdb->delete( Db::table( Schema::ITEMS ), array( 'video_id' => $video_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}
}
