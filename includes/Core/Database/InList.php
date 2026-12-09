<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A list of ids as VALUES for one literal query, instead of a placeholder list built at runtime.
 *
 * WordPress.org wants the string handed to `prepare()` to be a single literal, which a
 * variable-length `IN (%d, %d, …)` cannot be. The literal form is
 *
 *     … AND col BETWEEN %d AND %d AND FIND_IN_SET( col, %s )
 *
 * bound to `ids()`. `FIND_IN_SET` alone would read the whole table; the `BETWEEN` over the set's
 * smallest and largest id lets the index narrow it first. An empty set binds `[0, 0, '']`, which
 * matches nothing (where `IN ()` would be a syntax error).
 */
final class InList {

	/**
	 * @param array<int, mixed> $ids
	 * @return array{0: int, 1: int, 2: string} Smallest, largest, comma-separated list.
	 */
	public static function ids( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );

		if ( ! $ids ) {
			return array( 0, 0, '' );
		}

		return array( min( $ids ), max( $ids ), implode( ',', $ids ) );
	}
}
