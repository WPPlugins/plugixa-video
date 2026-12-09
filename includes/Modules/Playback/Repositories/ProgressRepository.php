<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback\Repositories;

use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Playback\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes `plvx_progress`.
 */
final class ProgressRepository {

	/**
	 * A video counts as completed once 95% of it was watched — the credits rarely are.
	 */
	public const COMPLETE_RATIO = 0.95;

	/**
	 * @return array{position:int, duration:int, completed:bool}|null
	 */
	public function find( int $user_id, int $video_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; one indexed row per request.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT position, duration, completed FROM %i WHERE user_id = %d AND video_id = %d',
				Db::table( Schema::PROGRESS ),
				$user_id,
				$video_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? array(
			'position'  => (int) $row['position'],
			'duration'  => (int) $row['duration'],
			'completed' => (bool) (int) $row['completed'],
		) : null;
	}

	/**
	 * The member's watch history, most recent first.
	 *
	 * @param bool $unfinished_only Only videos started and not completed ("Continue watching").
	 * @return array<int, array{video_id:int, position:int, duration:int, completed:bool, updated_at:string}>
	 */
	public function history( int $user_id, int $limit, bool $unfinished_only = false ): array {
		global $wpdb;

		// Two literal queries rather than one with a clause glued in: wp.org reads the argument.
		if ( $unfinished_only ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; per-member and live.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT video_id, position, duration, completed, updated_at FROM %i WHERE user_id = %d AND completed = 0 AND position > 0 ORDER BY updated_at DESC LIMIT %d', Db::table( Schema::PROGRESS ), $user_id, $limit ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT video_id, position, duration, completed, updated_at FROM %i WHERE user_id = %d ORDER BY updated_at DESC LIMIT %d', Db::table( Schema::PROGRESS ), $user_id, $limit ), ARRAY_A );
		}

		return array_map(
			static fn( array $row ): array => array(
				'video_id'   => (int) $row['video_id'],
				'position'   => (int) $row['position'],
				'duration'   => (int) $row['duration'],
				'completed'  => (bool) (int) $row['completed'],
				'updated_at' => (string) $row['updated_at'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * How much of a video signed-in viewers watch, on average, in percent: a finished video counts
	 * as 100. Every video or one author's. Visitors leave no progress, so they are not in it.
	 */
	public function average_watched( int $author = 0 ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one aggregate for the dashboard; per-request figure.
		$average = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT AVG( CASE WHEN p.completed = 1 THEN 1 ELSE LEAST( p.position / p.duration, 1 ) END ) FROM %i AS p INNER JOIN %i AS posts ON posts.ID = p.video_id
				WHERE p.duration > 0 AND ( %d = 0 OR posts.post_author = %d )',
				Db::table( Schema::PROGRESS ),
				$wpdb->posts,
				$author,
				$author
			)
		);

		return (int) round( (float) $average * 100 );
	}

	public function forget_user( int $user_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::PROGRESS ), array( 'user_id' => $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}

	/**
	 * Upsert the member's position. `completed` never goes back to false once reached.
	 *
	 * @return array{position:int, duration:int, completed:bool}
	 */
	public function save( int $user_id, int $video_id, int $position, int $duration ): array {
		global $wpdb;

		$duration  = max( 0, $duration );
		$position  = max( 0, $duration > 0 ? min( $position, $duration ) : $position );
		$completed = $duration > 0 && $position >= (int) floor( $duration * self::COMPLETE_RATIO ) ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table upsert.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (user_id, video_id, position, duration, completed, updated_at) VALUES (%d, %d, %d, %d, %d, %s)
				ON DUPLICATE KEY UPDATE position = VALUES(position), duration = VALUES(duration), completed = GREATEST(completed, VALUES(completed)), updated_at = VALUES(updated_at)',
				Db::table( Schema::PROGRESS ),
				$user_id,
				$video_id,
				$position,
				$duration,
				$completed,
				current_time( 'mysql', true )
			)
		);

		return $this->find( $user_id, $video_id ) ?? array(
			'position'  => $position,
			'duration'  => $duration,
			'completed' => (bool) $completed,
		);
	}
}
