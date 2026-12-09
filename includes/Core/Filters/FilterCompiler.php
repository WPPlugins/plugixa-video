<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Filters;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns `?field__op=value` request parameters into one prepared SQL condition on wp_posts.
 *
 * The request only ever chooses a KEY from the catalogue and VALUES; every identifier in the SQL
 * comes from the developer-written descriptor, and every value is bound with prepare(). Unknown
 * fields, operators not allowed for a type, and missing values are a 400 — never silently ignored,
 * because a filter that quietly does nothing shows the user a list they believe is narrowed.
 *
 * Meta, taxonomy and custom-field conditions are semi-joins (`ID IN (SELECT …)`), never JOINs, so
 * a post with two matching rows is never listed twice.
 */
final class FilterCompiler {

	public function __construct( private readonly FilterCatalogue $catalogue ) {}

	/**
	 * @param array<string, mixed> $params Request parameters (only `key__op` ones are considered).
	 * @return array<int, array{key:string, operator:string, values:string[], descriptor:array<string, mixed>}>|WP_Error
	 */
	public function parse( array $params, string $entity_type ): array|WP_Error {
		$filters = array();

		foreach ( $params as $name => $raw ) {
			$split = self::split( (string) $name );
			if ( null === $split ) {
				continue;
			}

			list( $key, $operator ) = $split;

			$descriptor = $this->catalogue->field( $entity_type, $key );
			if ( null === $descriptor ) {
				return $this->error( 'plugixa_video_unknown_filter', sprintf( 'Unknown filter field "%s".', $key ) );
			}

			if ( ! Operators::allowed( (string) $descriptor['type'], $operator ) ) {
				return $this->error( 'plugixa_video_unknown_operator', sprintf( 'Operator "%s" is not available for "%s".', $operator, $key ) );
			}

			$values = self::values( $raw, $operator, $descriptor );
			$arity  = Operators::ALL[ $operator ]['args'];

			if ( ( $arity > 0 && count( $values ) < $arity ) || ( -1 === $arity && ! $values ) ) {
				return $this->error( 'plugixa_video_missing_value', sprintf( 'Filter "%s" needs a value.', $key ) );
			}

			if ( 'date' === $descriptor['type'] ) {
				foreach ( $values as $value ) {
					if ( false === strtotime( $value ) ) {
						return $this->error( 'plugixa_video_invalid_date', sprintf( 'Filter "%s" has an invalid date.', $key ) );
					}
				}
			}

			$filters[] = array(
				'key'        => $key,
				'operator'   => $operator,
				'values'     => $values,
				'descriptor' => $descriptor,
			);
		}

		return $filters;
	}

	/**
	 * @param array<int, array<string, mixed>> $filters From parse().
	 * @return string Prepared SQL, the conditions ANDed; '' when there are none.
	 */
	public function compile( array $filters ): string {
		$clauses = array();

		foreach ( $filters as $filter ) {
			$clauses[] = $this->clause( $filter );
		}

		return implode( ' AND ', array_filter( $clauses ) );
	}

	/**
	 * @param array<string, mixed> $filter
	 */
	private function clause( array $filter ): string {
		global $wpdb;

		$d         = $filter['descriptor'];
		$operator  = (string) $filter['operator'];
		$predicate = self::predicate( $operator, $filter['values'], (string) $d['type'] );
		$presence  = in_array( $operator, array( 'empty', 'not_empty' ), true );

		/*
		 * Each piece is prepared on its own, from one literal, and the pieces are then joined: the
		 * field source and the operator only choose WHICH literal. Identifiers go through %i, values
		 * through %s/%d — the request contributes nothing but bound values.
		 *
		 * "Not" conditions (empty, and ne on a taxonomy) are written as NOT IN the matching rows,
		 * so a post with no row at all counts as not matching — which is what a person means.
		 */
		$membership = 'empty' === $operator ? 'NOT IN' : 'IN';

		switch ( $d['source'] ) {
			case 'column':
				return $wpdb->prepare( '%i.%i ', $wpdb->posts, $d['column'] ) . $predicate;

			case 'meta':
				$cast  = in_array( $d['cast'] ?? 'CHAR', FilterCatalogue::CASTS, true ) ? (string) ( $d['cast'] ?? 'CHAR' ) : 'CHAR';
				$match = $presence ? "pm.meta_value NOT IN ('', '0')" : 'CAST(pm.meta_value AS ' . $cast . ') ' . $predicate;

				return $wpdb->prepare( '%i.ID ', $wpdb->posts ) . $membership
					. $wpdb->prepare( ' (SELECT pm.post_id FROM %i pm WHERE pm.meta_key = %s AND ', $wpdb->postmeta, $d['meta_key'] )
					. $match . ')';

			case 'taxonomy':
				$match = 'tt.term_id ' . $predicate;
				if ( $presence ) {
					$match = '1 = 1';
				} elseif ( 'ne' === $operator ) {
					$membership = 'NOT IN';
					$match      = 'tt.term_id ' . self::predicate( 'eq', $filter['values'], (string) $d['type'] );
				}

				return $wpdb->prepare( '%i.ID ', $wpdb->posts ) . $membership
					. $wpdb->prepare( ' (SELECT tr.object_id FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND ', $wpdb->term_relationships, $wpdb->term_taxonomy, $d['taxonomy'] )
					. $match . ')';

			case 'custom':
				/**
				 * The table holding queryable custom field answers; supplied by the module that stores custom fields.
				 *
				 * @param string $table Fully-qualified table name, '' when custom fields are absent.
				 */
				$table = (string) apply_filters( 'plugixa_video_custom_values_table', '' );
				if ( '' === $table ) {
					return '0 = 1';
				}

				// A cleared answer is a deleted row, so "empty" is NOT IN the rows that have a value.
				return $wpdb->prepare( '%i.ID ', $wpdb->posts ) . $membership
					. $wpdb->prepare( ' (SELECT v.entity_id FROM %i v WHERE v.field_id = %d AND v.%i ', $table, (int) $d['field_id'], $d['value_column'] )
					. ( $presence ? 'IS NOT NULL' : $predicate ) . ')';

			default:
				return '';
		}
	}

	/**
	 * The comparison, with its values bound: `= 'x'`, `BETWEEN '1' AND '2'`.
	 *
	 * @param string[] $values
	 */
	private static function predicate( string $operator, array $values, string $type ): string {
		global $wpdb;

		if ( 'date' === $type ) {
			$values = self::date_bounds( $operator, $values );
			if ( 'eq' === $operator ) {
				$operator = 'between';
			}
		}

		return match ( $operator ) {
			'eq'        => $wpdb->prepare( '= %s', $values[0] ),
			'ne'        => $wpdb->prepare( '<> %s', $values[0] ),
			'gt'        => $wpdb->prepare( '> %s', $values[0] ),
			'gte'       => $wpdb->prepare( '>= %s', $values[0] ),
			'lt'        => $wpdb->prepare( '< %s', $values[0] ),
			'lte'       => $wpdb->prepare( '<= %s', $values[0] ),
			'between'   => $wpdb->prepare( 'BETWEEN %s AND %s', $values[0], $values[1] ),
			'contains'  => $wpdb->prepare( 'LIKE %s', '%' . $wpdb->esc_like( $values[0] ) . '%' ),
			'in'        => 'IN (' . self::bound_list( $values ) . ')',
			'empty'     => 'IS NULL',
			'not_empty' => 'IS NOT NULL',
			default     => '',
		};
	}

	/**
	 * @param string[] $values
	 */
	private static function bound_list( array $values ): string {
		global $wpdb;

		$bound = array();
		foreach ( $values as $value ) {
			$bound[] = $wpdb->prepare( '%s', $value );
		}

		return implode( ', ', $bound );
	}

	/**
	 * A day picked in a date filter means the whole day: eq becomes that day's span, and the upper
	 * bound of lte/between is pushed to 23:59:59. Values are site-local, like post_date.
	 *
	 * @param string[] $values
	 * @return string[]
	 */
	private static function date_bounds( string $operator, array $values ): array {
		$day = static fn( string $v, string $time ): string => gmdate( 'Y-m-d', (int) strtotime( $v ) ) . ' ' . $time;

		return match ( $operator ) {
			'eq'      => array( $day( $values[0], '00:00:00' ), $day( $values[0], '23:59:59' ) ),
			'between' => array( $day( $values[0], '00:00:00' ), $day( $values[1], '23:59:59' ) ),
			'lte'     => array( $day( $values[0], '23:59:59' ) ),
			'gt'      => array( $day( $values[0], '23:59:59' ) ),
			'gte', 'lt' => array( $day( $values[0], '00:00:00' ) ),
			default   => $values,
		};
	}

	/**
	 * @param array<string, mixed> $descriptor
	 * @return string[]
	 */
	private static function values( mixed $raw, string $operator, array $descriptor ): array {
		$list = in_array( $operator, array( 'in', 'between' ), true ) && is_string( $raw ) ? explode( ',', $raw ) : (array) $raw;
		$list = array_values( array_filter( array_map( static fn( $v ): string => sanitize_text_field( (string) $v ), $list ), static fn( string $v ): bool => '' !== $v ) );

		// Select values must be one of the offered options; anything else is dropped, not guessed.
		if ( 'select' === $descriptor['type'] && isset( $descriptor['options'] ) ) {
			$list = array_values( array_intersect( $list, array_map( 'strval', (array) $descriptor['options'] ) ) );
		}

		if ( in_array( $descriptor['type'], array( 'entity', 'user' ), true ) ) {
			$list = array_values( array_filter( array_map( static fn( string $v ): string => (string) absint( $v ), $list ), static fn( string $v ): bool => '0' !== $v ) );
		}

		if ( 'bool' === $descriptor['type'] ) {
			$list = array_map( static fn( string $v ): string => in_array( $v, array( '1', 'true', 'yes' ), true ) ? '1' : '0', $list );
		}

		return $list;
	}

	/**
	 * `cf_last__seen__eq` → [cf_last__seen, eq]: the operator is after the LAST double underscore.
	 *
	 * @return array{0:string, 1:string}|null
	 */
	private static function split( string $name ): ?array {
		$at = strrpos( $name, '__' );
		if ( false === $at || 0 === $at ) {
			return null;
		}

		$operator = substr( $name, $at + 2 );

		return Operators::known( $operator ) ? array( substr( $name, 0, $at ), $operator ) : null;
	}

	private function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
