<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Filters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The filterable fields of each entity — the vocabulary the list filter drawer offers.
 *
 * Modules contribute through `plugixa_video_filterable_fields` (entity_type => descriptors). A
 * descriptor names WHERE the value lives; the compiler, never the request, turns that into SQL:
 *
 *   key => array(
 *     label        string
 *     type         one of Operators::TYPES
 *     source       column | meta | taxonomy | custom
 *     column       (column)   a wp_posts column, e.g. post_status, post_date
 *     meta_key     (meta)     the post meta key
 *     cast         (meta)     CHAR | SIGNED | DECIMAL(18,4) | DATETIME
 *     taxonomy     (taxonomy) taxonomy name; values are term ids
 *     field_id     (custom)   custom field definition id
 *     value_column (custom)   value_text | value_number | value_date
 *     options      (select)   list of values
 *     labels       optional value => label map for options the client cannot translate itself
 *     entity, entity_api_base  (entity) what an id points at, and where the drawer lists them
 *     group_label  optional heading, e.g. "Custom fields"
 *   )
 */
final class FilterCatalogue {

	public const SOURCES = array( 'column', 'meta', 'taxonomy', 'custom' );

	public const CASTS = array( 'CHAR', 'SIGNED', 'DECIMAL(18,4)', 'DATETIME' );

	/** @var array<string, array<string, array<string, mixed>>> */
	private array $memo = array();

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function for( string $entity_type ): array {
		if ( ! isset( $this->memo[ $entity_type ] ) ) {
			/**
			 * Filterable fields of an entity.
			 *
			 * @param array<string, array<string, mixed>> $fields      key => descriptor.
			 * @param string                              $entity_type video|channel|series.
			 */
			$this->memo[ $entity_type ] = $this->valid( (array) apply_filters( 'plugixa_video_filterable_fields', array(), $entity_type ) );
		}

		return $this->memo[ $entity_type ];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function field( string $entity_type, string $key ): ?array {
		return $this->for( $entity_type )[ $key ] ?? null;
	}

	/**
	 * Forget memoised catalogues — call when custom field definitions change.
	 */
	public function flush(): void {
		$this->memo = array();
	}

	/**
	 * The client shape: an ordered list, with nothing that says how the value is stored.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function present( string $entity_type ): array {
		$out = array();

		foreach ( $this->for( $entity_type ) as $key => $descriptor ) {
			$type  = (string) $descriptor['type'];
			$entry = array(
				'key'              => $key,
				'label'            => (string) $descriptor['label'],
				'type'             => $type,
				'operators'        => Operators::allowed_for( $type ),
				'default_operator' => Operators::default_for( $type ),
				'custom'           => 'custom' === $descriptor['source'],
			);

			foreach ( array( 'group_label', 'labels', 'entity', 'entity_api_base' ) as $optional ) {
				if ( isset( $descriptor[ $optional ] ) ) {
					$entry[ $optional ] = $descriptor[ $optional ];
				}
			}

			if ( isset( $descriptor['options'] ) ) {
				$entry['options'] = array_values( (array) $descriptor['options'] );
			}

			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * Drop descriptors that could not be compiled safely, loudly in debug.
	 *
	 * @param array<string, mixed> $fields
	 * @return array<string, array<string, mixed>>
	 */
	private function valid( array $fields ): array {
		$valid = array();

		foreach ( $fields as $key => $descriptor ) {
			$problem = $this->problem( (string) $key, $descriptor );

			if ( null === $problem ) {
				$valid[ (string) $key ] = $descriptor;
			} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Filter field "%s" dropped: %s', $key, $problem ) ), '0.2.0' );
			}
		}

		return $valid;
	}

	private function problem( string $key, mixed $d ): ?string {
		if ( ! is_array( $d ) || 1 !== preg_match( '/^[a-z0-9_]+$/', $key ) ) {
			return 'bad key or descriptor';
		}

		if ( ! in_array( $d['type'] ?? '', Operators::TYPES, true ) ) {
			return 'unknown type';
		}

		$column   = (string) ( $d['column'] ?? '' );
		$meta_key = (string) ( $d['meta_key'] ?? '' );
		$cast     = (string) ( $d['cast'] ?? 'CHAR' );
		$taxonomy = (string) ( $d['taxonomy'] ?? '' );
		$field_id = (int) ( $d['field_id'] ?? 0 );
		$value    = (string) ( $d['value_column'] ?? '' );

		$valid = match ( (string) ( $d['source'] ?? '' ) ) {
			'column'   => 1 === preg_match( '/^[a-z_]+$/', $column ),
			'meta'     => '' !== $meta_key && in_array( $cast, self::CASTS, true ),
			'taxonomy' => '' !== $taxonomy,
			'custom'   => $field_id > 0 && in_array( $value, array( 'value_text', 'value_number', 'value_date' ), true ),
			default    => false,
		};

		if ( ! $valid ) {
			return 'source "' . (string) ( $d['source'] ?? '' ) . '" is missing or misconfigured';
		}

		return null;
	}
}
