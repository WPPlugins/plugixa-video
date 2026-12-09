<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Filters;

use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries compiled filter SQL and extra search conditions into a WP_Query.
 *
 * The SQL rides on two private query vars and is applied by one `posts_where` / `posts_search`
 * hook that does nothing for any query without them — so no other query on the page (menus,
 * widgets, the main loop) is ever touched.
 */
final class PostQuery {

	private const WHERE  = 'plugixa_video_where';
	private const SEARCH = 'plugixa_video_search_or';

	private const SORT_META  = 'plugixa_video_sort_meta';
	private const SORT_ORDER = 'plugixa_video_sort_order';

	public static function register_hooks(): void {
		add_filter( 'posts_clauses', array( self::class, 'clauses' ), 10, 2 );
		add_filter( 'posts_where', array( self::class, 'where' ), 10, 2 );
		add_filter( 'posts_search', array( self::class, 'search' ), 10, 2 );
	}

	/**
	 * Add a compiled filter condition and the search fragments for `$entity_type` to the args.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public static function apply( array $args, string $entity_type, string $where, string $search ): array {
		if ( '' !== $where ) {
			$args[ self::WHERE ] = $where;
		}

		if ( '' !== $search ) {
			/**
			 * Extra conditions a search should also match (ORed with title/content), e.g. searchable
			 * custom fields. Each fragment is complete, prepared SQL on `{$wpdb->posts}.ID`.
			 *
			 * @param string[] $fragments   Prepared SQL fragments.
			 * @param string   $entity_type video|channel|series.
			 * @param string   $search      The search text.
			 */
			$fragments = array_filter( (array) apply_filters( 'plugixa_video_search_fragments', array(), $entity_type, $search ), 'is_string' );

			if ( $fragments ) {
				$args[ self::SEARCH ] = $fragments;
			}
		}

		return $args;
	}

	/**
	 * Sort by a number kept in post meta, with posts that have none counted as lowest.
	 *
	 * Not WP_Query's EXISTS / NOT EXISTS pair: that joins every meta row of every post and took over
	 * ten minutes on 20,000 videos. This is one indexed row per post.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public static function sort_by_meta( array $args, string $meta_key, string $order ): array {
		$args[ self::SORT_META ]  = $meta_key;
		$args[ self::SORT_ORDER ] = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';

		return $args;
	}

	/**
	 * @param array<string, string> $clauses
	 * @return array<string, string>
	 */
	public static function clauses( array $clauses, WP_Query $query ): array {
		global $wpdb;

		$key = $query->get( self::SORT_META );
		if ( ! is_string( $key ) || '' === $key ) {
			return $clauses;
		}

		$clauses['join']   .= $wpdb->prepare( ' LEFT JOIN %i plvx_sort ON plvx_sort.post_id = %i.ID AND plvx_sort.meta_key = %s', $wpdb->postmeta, $wpdb->posts, $key );
		$clauses['orderby'] = 'ASC' === $query->get( self::SORT_ORDER )
			? $wpdb->prepare( 'CAST(plvx_sort.meta_value AS SIGNED) ASC, %i.post_date DESC', $wpdb->posts )
			: $wpdb->prepare( 'CAST(plvx_sort.meta_value AS SIGNED) DESC, %i.post_date DESC', $wpdb->posts );

		return $clauses;
	}

	public static function where( string $where, WP_Query $query ): string {
		$extra = $query->get( self::WHERE );

		return is_string( $extra ) && '' !== $extra ? $where . ' AND (' . $extra . ')' : $where;
	}

	/**
	 * WordPress builds " AND (((title LIKE …) OR (excerpt LIKE …) OR (content LIKE …)))"; the
	 * fragments are ORed inside that outer group.
	 */
	public static function search( string $search, WP_Query $query ): string {
		$fragments = $query->get( self::SEARCH );

		if ( ! is_array( $fragments ) || ! $fragments || '' === trim( $search ) ) {
			return $search;
		}

		$core = preg_replace( '/^\s*AND\s*/i', '', $search, 1 );

		return ' AND (' . $core . ' OR ' . implode( ' OR ', $fragments ) . ')';
	}
}
