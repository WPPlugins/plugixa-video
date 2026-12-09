<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Channels\Repositories;

use PlugixaVideo\Core\Database\InList;
use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Channels\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes `plvx_subscriptions`. The subscriber COUNT is public; the LIST is not exposed by
 * any route (spec §3.3: private to the creator).
 */
final class SubscriptionRepository {

	/** @var array<int, array<int, bool>> user => channel => subscribed, filled by prime(). */
	private array $subscribed = array();

	/**
	 * Read the subscriber counts of a page of channels, and whether `$viewer` follows each, in two
	 * queries: a channel list then costs the same whatever its length.
	 *
	 * @param int[] $channel_ids
	 */
	public function prime( int $viewer, array $channel_ids ): void {
		global $wpdb;

		$channel_ids = array_values( array_unique( array_filter( array_map( 'absint', $channel_ids ) ) ) );
		if ( ! $channel_ids ) {
			return;
		}

		list( $min, $max, $set ) = InList::ids( $channel_ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; this read FILLS the per-channel count cache that count() reads.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT channel_id, COUNT(*) AS n FROM %i WHERE channel_id BETWEEN %d AND %d AND FIND_IN_SET( channel_id, %s ) GROUP BY channel_id', Db::table( Schema::SUBSCRIPTIONS ), $min, $max, $set ), ARRAY_A );
		$counts = array_fill_keys( $channel_ids, 0 );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (int) $row['channel_id'] ] = (int) $row['n'];
		}
		foreach ( $counts as $channel_id => $count ) {
			wp_cache_set( 'count_' . $channel_id, $count, 'plugixa_video_subscriptions', 300 );
		}

		if ( $viewer > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, per-member and live.
			$followed = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT channel_id FROM %i WHERE user_id = %d AND channel_id BETWEEN %d AND %d AND FIND_IN_SET( channel_id, %s )', Db::table( Schema::SUBSCRIPTIONS ), $viewer, $min, $max, $set ) ) );
			foreach ( $channel_ids as $channel_id ) {
				$this->subscribed[ $viewer ][ $channel_id ] = in_array( $channel_id, $followed, true );
			}
		}
	}

	public function is_subscribed( int $user_id, int $channel_id ): bool {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return false;
		}

		if ( isset( $this->subscribed[ $user_id ][ $channel_id ] ) ) {
			return $this->subscribed[ $user_id ][ $channel_id ];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, one indexed row.
		return null !== $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND channel_id = %d', Db::table( Schema::SUBSCRIPTIONS ), $user_id, $channel_id )
		);
	}

	public function subscribe( int $user_id, int $channel_id ): void {
		global $wpdb;

		// INSERT IGNORE: subscribing twice (double click, two tabs) is not an error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table write.
		$added = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (user_id, channel_id, created_at) VALUES (%d, %d, %s)',
				Db::table( Schema::SUBSCRIPTIONS ),
				$user_id,
				$channel_id,
				current_time( 'mysql', true )
			)
		);

		if ( 1 === $added ) {
			$this->count_day( $channel_id, 'gained' );
		}

		wp_cache_delete( 'count_' . $channel_id, 'plugixa_video_subscriptions' );
		unset( $this->subscribed[ $user_id ][ $channel_id ] );
	}

	public function unsubscribe( int $user_id, int $channel_id ): void {
		global $wpdb;

		$removed = $wpdb->delete( Db::table( Schema::SUBSCRIPTIONS ), array( 'user_id' => $user_id, 'channel_id' => $channel_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table write.

		if ( is_int( $removed ) && $removed > 0 ) {
			$this->count_day( $channel_id, 'lost' );
		}

		wp_cache_delete( 'count_' . $channel_id, 'plugixa_video_subscriptions' );
		unset( $this->subscribed[ $user_id ][ $channel_id ] );
	}

	/**
	 * One more subscriber gained or lost today, for the dashboard's chart. Called only when a row
	 * really changed, so a double click or a second tab is not counted twice.
	 *
	 * @param 'gained'|'lost' $what
	 */
	private function count_day( int $channel_id, string $what ): void {
		global $wpdb;

		$gained = 'gained' === $what ? 1 : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom counter table write.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (day, channel_id, gained, lost) VALUES (%s, %d, %d, %d)
				ON DUPLICATE KEY UPDATE gained = gained + VALUES(gained), lost = lost + VALUES(lost)',
				Db::table( Schema::SUBSCRIBER_DAYS ),
				gmdate( 'Y-m-d' ),
				$channel_id,
				$gained,
				1 - $gained
			)
		);
	}

	/**
	 * Subscribers gained and lost per day since `$from`, for every channel or one author's.
	 *
	 * @return array<string, array{gained: int, lost: int}> Keyed by day (Y-m-d).
	 */
	public function by_day( string $from, int $author = 0 ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped read for the dashboard; per-request figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT d.day, SUM( d.gained ) AS gained, SUM( d.lost ) AS lost FROM %i AS d INNER JOIN %i AS c ON c.ID = d.channel_id
				WHERE d.day >= %s AND ( %d = 0 OR c.post_author = %d ) GROUP BY d.day',
				Db::table( Schema::SUBSCRIBER_DAYS ),
				$wpdb->posts,
				$from,
				$author,
				$author
			),
			ARRAY_A
		);

		$days = array();
		foreach ( (array) $rows as $row ) {
			$days[ (string) $row['day'] ] = array(
				'gained' => (int) $row['gained'],
				'lost'   => (int) $row['lost'],
			);
		}

		return $days;
	}

	public function count( int $channel_id ): int {
		global $wpdb;

		$cached = wp_cache_get( 'count_' . $channel_id, 'plugixa_video_subscriptions' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table; object-cached.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE channel_id = %d', Db::table( Schema::SUBSCRIPTIONS ), $channel_id )
		);
		wp_cache_set( 'count_' . $channel_id, $count, 'plugixa_video_subscriptions', 300 );

		return $count;
	}

	/**
	 * Subscriptions to every channel, or to the channels one author owns (the dashboard's figure).
	 */
	public function total( int $author = 0 ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one count for the dashboard; per-request figure.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i AS s INNER JOIN %i AS c ON c.ID = s.channel_id WHERE ( %d = 0 OR c.post_author = %d )',
				Db::table( Schema::SUBSCRIPTIONS ),
				$wpdb->posts,
				$author,
				$author
			)
		);
	}

	/**
	 * Channel ids the user follows, newest subscription first.
	 *
	 * @return int[]
	 */
	public function channels_for( int $user_id ): array {
		global $wpdb;

		if ( $user_id <= 0 ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, per-user.
		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT channel_id FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 500', Db::table( Schema::SUBSCRIPTIONS ), $user_id )
		);

		return array_map( 'intval', $ids );
	}

	public function forget_user( int $user_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::SUBSCRIPTIONS ), array( 'user_id' => $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
	}

	public function forget_channel( int $channel_id ): void {
		global $wpdb;

		$wpdb->delete( Db::table( Schema::SUBSCRIPTIONS ), array( 'channel_id' => $channel_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table cleanup.
		wp_cache_delete( 'count_' . $channel_id, 'plugixa_video_subscriptions' );
	}
}
