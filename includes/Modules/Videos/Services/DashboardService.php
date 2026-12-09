<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

use PlugixaVideo\Core\Database\Schema as Db;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Schema;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The figures of the back office's first screen.
 *
 * Scoped to what the user may edit: someone who may edit everyone's videos sees the site, a Video
 * Creator sees their own library. Every figure is one aggregate query and every list one query
 * primed in one go, so the screen costs the same on ten videos as on ten thousand (DashboardTest).
 */
final class DashboardService {

	private const TOP      = 5;
	private const RECENT   = 6;
	private const UPCOMING = 5;

	/** Days in the trend lines and charts, today included. */
	public const DAYS = 30;

	/** Statuses counted on the screen, in the order it lists them. */
	private const STATUSES = array( 'publish', PostType::UNLISTED, 'future', 'pending', 'draft', 'private' );

	public function __construct( private readonly VideoService $videos ) {}

	/**
	 * @return array<string, mixed>
	 */
	public function overview( int $user_id ): array {
		$author = user_can( $user_id, 'edit_others_' . PostType::PLURAL ) ? 0 : $user_id;
		$status = $this->status_counts( $author );
		$sums   = $this->sums( $author );
		$days   = self::days();
		$daily  = $this->daily( $author, $days[0] );

		$tiles = array(
			array(
				'id'    => 'published',
				'label' => __( 'Published videos', 'plugixa-video' ),
				'value' => $status['publish'] + $status[ PostType::UNLISTED ],
			),
			array(
				'id'    => 'views',
				'label' => __( 'Views', 'plugixa-video' ),
				'value' => $sums['views'],
			),
			array(
				'id'    => 'likes',
				'label' => __( 'Likes', 'plugixa-video' ),
				'value' => $sums['likes'],
			),
			array(
				'id'    => 'comments',
				'label' => __( 'Comments', 'plugixa-video' ),
				'value' => $this->comments( $author ),
			),
			array(
				'id'    => 'shares',
				'label' => __( 'Shares', 'plugixa-video' ),
				'value' => $this->shares( $author ),
			),
		);

		/**
		 * The figures at the top of the dashboard. A module adds its own (Channels adds subscribers).
		 *
		 * @param array<int, array{id: string, label: string, value: int}> $tiles
		 * @param int                                                       $author 0 for the whole site, else the user whose library it is.
		 */
		$tiles = (array) apply_filters( 'plugixa_video_dashboard_tiles', $tiles, $author );

		$trends = array(
			'views'    => self::line( $daily['views'], $days ),
			'shares'   => self::line( $daily['shares'], $days ),
			'comments' => self::line( $this->comments_by_day( $author, $days[0] ), $days ),
		);

		/**
		 * The dashboard's trend lines: one number per day of `$days`, oldest first. A module adds its
		 * own (Library adds likes, Channels subscribers gained and lost). Build each with
		 * DashboardService::line().
		 *
		 * @param array<string, int[]> $trends
		 * @param int                  $author 0 for the whole site, else the user whose library it is.
		 * @param string[]             $days   Y-m-d, oldest first; the last is today (UTC).
		 */
		$trends = (array) apply_filters( 'plugixa_video_dashboard_trends', $trends, $author, $days );

		return array(
			'scope'     => 0 === $author ? 'site' : 'own',
			'tiles'     => array_values( $tiles ),
			'days'      => $days,
			'trends'    => $trends,
			'devices'   => $daily['devices'],
			'status'    => $status,
			'top'       => $this->rows( $this->query( $author, array( 'publish', PostType::UNLISTED ), 'views', self::TOP ) ),
			'recent'    => $this->rows( $this->query( $author, self::STATUSES, 'modified', self::RECENT ) ),
			'upcoming'  => $this->rows( $this->query( $author, array( 'future' ), 'release', self::UPCOMING ) ),
			'attention' => array_values(
				array_filter(
					array(
						array(
							'id'    => 'pending',
							'label' => __( 'Waiting for review', 'plugixa-video' ),
							'count' => $status['pending'],
							'to'    => '/videos?status__in=pending',
						),
						array(
							'id'    => 'drafts',
							'label' => __( 'Drafts', 'plugixa-video' ),
							'count' => $status['draft'],
							'to'    => '/videos?status__in=draft',
						),
						array(
							'id'    => 'no_poster',
							'label' => __( 'Published without a poster', 'plugixa-video' ),
							'count' => $sums['no_poster'],
							'to'    => '/videos',
						),
					),
					static fn( array $item ): bool => $item['count'] > 0
				)
			),
		);
	}

	/**
	 * @return array<string, int>
	 */
	private function status_counts( int $author ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count for the dashboard; per-request figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_status, COUNT(*) AS n FROM %i WHERE post_type = %s AND ( %d = 0 OR post_author = %d ) GROUP BY post_status',
				$wpdb->posts,
				PostType::NAME,
				$author,
				$author
			),
			ARRAY_A
		);

		$counts = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['post_status'] ] ) ) {
				$counts[ $row['post_status'] ] = (int) $row['n'];
			}
		}

		return $counts;
	}

	/**
	 * Views and likes of the watchable videos, and how many of them have no poster.
	 *
	 * @return array{views: int, likes: int, no_poster: int}
	 */
	private function sums( int $author ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one aggregate for the dashboard; per-request figures.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT
					COALESCE( SUM( CAST( v.meta_value AS UNSIGNED ) ), 0 ) AS views,
					COALESCE( SUM( CAST( l.meta_value AS UNSIGNED ) ), 0 ) AS likes,
					SUM( CASE WHEN p.meta_value IS NULL OR p.meta_value IN ( %s, %s ) THEN 1 ELSE 0 END ) AS no_poster
				FROM %i AS posts
				LEFT JOIN %i AS v ON v.post_id = posts.ID AND v.meta_key = %s
				LEFT JOIN %i AS l ON l.post_id = posts.ID AND l.meta_key = %s
				LEFT JOIN %i AS p ON p.post_id = posts.ID AND p.meta_key = %s
				WHERE posts.post_type = %s AND posts.post_status IN ( %s, %s ) AND ( %d = 0 OR posts.post_author = %d )',
				'',
				'0',
				$wpdb->posts,
				$wpdb->postmeta,
				PostType::META_VIEWS,
				$wpdb->postmeta,
				'_plvx_likes',
				$wpdb->postmeta,
				PostType::META_POSTER,
				PostType::NAME,
				'publish',
				PostType::UNLISTED,
				$author,
				$author
			),
			ARRAY_A
		);

		return array(
			'views'     => (int) ( $row['views'] ?? 0 ),
			'likes'     => (int) ( $row['likes'] ?? 0 ),
			'no_poster' => (int) ( $row['no_poster'] ?? 0 ),
		);
	}

	private function comments( int $author ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one count for the dashboard; per-request figure.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i AS c INNER JOIN %i AS posts ON posts.ID = c.comment_post_ID WHERE c.comment_approved = %s AND posts.post_type = %s AND ( %d = 0 OR posts.post_author = %d )',
				$wpdb->comments,
				$wpdb->posts,
				'1',
				PostType::NAME,
				$author,
				$author
			)
		);
	}

	/**
	 * @param string[] $statuses
	 * @return WP_Post[]
	 */
	private function query( int $author, array $statuses, string $order, int $limit ): array {
		$args = array(
			'post_type'              => PostType::NAME,
			'post_status'            => $statuses,
			'posts_per_page'         => $limit,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		);

		if ( $author > 0 ) {
			$args['author'] = $author;
		}

		if ( 'views' === $order ) {
			$args['meta_key'] = PostType::META_VIEWS; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the five most viewed, one indexed query.
			$args['orderby']  = array(
				'meta_value_num' => 'DESC',
				'date'           => 'DESC',
			);
		} elseif ( 'release' === $order ) {
			$args['orderby'] = 'date';
			$args['order']   = 'ASC';
		} else {
			$args['orderby'] = 'modified';
			$args['order']   = 'DESC';
		}

		$posts = ( new WP_Query( $args ) )->posts;
		$this->videos->prime( $posts );

		return $posts;
	}

	/**
	 * @param WP_Post[] $posts
	 * @return array<int, array<string, mixed>>
	 */
	private function rows( array $posts ): array {
		return array_map(
			function ( WP_Post $post ): array {
				$card = $this->videos->card( $post );

				return array(
					'id'       => $post->ID,
					'title'    => $card['title'],
					'poster'   => $card['poster'],
					'duration' => $card['duration'],
					'views'    => $card['views'],
					'likes'    => $card['likes'],
					'channel'  => $card['channel'],
					'status'   => $post->post_status,
					'date'     => get_post_time( 'c', true, $post ),
					'modified' => get_post_modified_time( 'c', true, $post ),
				);
			},
			$posts
		);
	}

	/**
	 * The trend window: DAYS dates (Y-m-d, UTC), oldest first, today last.
	 *
	 * @return string[]
	 */
	public static function days(): array {
		$today = (int) strtotime( gmdate( 'Y-m-d' ) . ' 00:00:00 UTC' );
		$days  = array();
		for ( $i = self::DAYS - 1; $i >= 0; $i-- ) {
			$days[] = gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
		}

		return $days;
	}

	/**
	 * One number per day of `$days`, a day without a row being 0.
	 *
	 * @param array<string, int> $by_day Keyed by Y-m-d.
	 * @param string[]           $days
	 * @return int[]
	 */
	public static function line( array $by_day, array $days ): array {
		return array_map( static fn( string $day ): int => (int) ( $by_day[ $day ] ?? 0 ), $days );
	}

	/**
	 * Views and shares per day, and views per device type, since `$from`: one grouped read.
	 *
	 * @return array{views: array<string, int>, shares: array<string, int>, devices: array<string, int>}
	 */
	private function daily( int $author, string $from ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped read for the dashboard; per-request figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT d.day, d.device, SUM( d.views ) AS views, SUM( d.shares ) AS shares FROM %i AS d INNER JOIN %i AS posts ON posts.ID = d.video_id
				WHERE d.day >= %s AND ( %d = 0 OR posts.post_author = %d ) GROUP BY d.day, d.device',
				Db::table( Schema::VIDEO_DAYS ),
				$wpdb->posts,
				$from,
				$author,
				$author
			),
			ARRAY_A
		);

		$out = array(
			'views'   => array(),
			'shares'  => array(),
			'devices' => array_fill_keys( DailyStats::DEVICES, 0 ),
		);
		foreach ( (array) $rows as $row ) {
			$day = (string) $row['day'];

			$out['views'][ $day ]  = ( $out['views'][ $day ] ?? 0 ) + (int) $row['views'];
			$out['shares'][ $day ] = ( $out['shares'][ $day ] ?? 0 ) + (int) $row['shares'];

			if ( isset( $out['devices'][ $row['device'] ] ) ) {
				$out['devices'][ $row['device'] ] += (int) $row['views'];
			}
		}

		return $out;
	}

	/** Every share ever counted (the figure), not only the last DAYS. */
	private function shares( int $author ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one aggregate for the dashboard; per-request figure.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE( SUM( d.shares ), 0 ) FROM %i AS d INNER JOIN %i AS posts ON posts.ID = d.video_id WHERE ( %d = 0 OR posts.post_author = %d )',
				Db::table( Schema::VIDEO_DAYS ),
				$wpdb->posts,
				$author,
				$author
			)
		);
	}

	/**
	 * Approved comments on videos per day since `$from`.
	 *
	 * @return array<string, int>
	 */
	private function comments_by_day( int $author, string $from ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped count for the dashboard; per-request figures.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE( c.comment_date_gmt ) AS day, COUNT(*) AS n FROM %i AS c INNER JOIN %i AS posts ON posts.ID = c.comment_post_ID
				WHERE c.comment_approved = %s AND c.comment_date_gmt >= %s AND posts.post_type = %s AND ( %d = 0 OR posts.post_author = %d ) GROUP BY day',
				$wpdb->comments,
				$wpdb->posts,
				'1',
				$from . ' 00:00:00',
				PostType::NAME,
				$author,
				$author
			),
			ARRAY_A
		);

		return array_column( (array) $rows, 'n', 'day' );
	}
}
