<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos;

use PlugixaVideo\Modules\Catalog\Module as Catalog;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The video list's built-in filter fields (see Core\Filters\FilterCatalogue for the shape).
 */
final class Filters {

	/**
	 * @param array<string, array<string, mixed>> $fields
	 * @return array<string, array<string, mixed>>
	 */
	public static function contribute( array $fields, string $entity_type ): array {
		if ( 'video' !== $entity_type ) {
			return $fields;
		}

		$meta = static fn( string $label, string $key, string $type, string $cast = 'CHAR', array $extra = array() ): array => array(
			'label'    => $label,
			'type'     => $type,
			'source'   => 'meta',
			'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a filter descriptor, not a query argument.
			'cast'     => $cast,
		) + $extra;

		$fields = array_merge(
			$fields,
			array(
				'status'     => array(
					'label'   => __( 'Status', 'plugixa-video' ),
					'type'    => 'select',
					'source'  => 'column',
					'column'  => 'post_status',
					'options' => VideoService::STATUSES,
				),
				'type'       => $meta( __( 'Content type', 'plugixa-video' ), PostType::META_TYPE, 'select', 'CHAR', array( 'options' => PostType::types() ) ),
				'source'     => $meta( __( 'Source', 'plugixa-video' ), PostType::META_SOURCE, 'select', 'CHAR', array( 'options' => PostType::SOURCES ) ),
				'access'     => $meta( __( 'Access', 'plugixa-video' ), PostType::META_ACCESS, 'select', 'CHAR', array( 'options' => PostType::access_modes() ) ),
				'channel'    => $meta(
					__( 'Channel', 'plugixa-video' ),
					PostType::META_CHANNEL,
					'entity',
					'SIGNED',
					array(
						'entity'          => 'channel',
						'entity_api_base' => 'channels',
					)
				),
				'category'   => array(
					'label'           => __( 'Category', 'plugixa-video' ),
					'type'            => 'entity',
					'source'          => 'taxonomy',
					'taxonomy'        => Catalog::CATEGORY,
					'entity'          => 'term',
					'entity_api_base' => 'terms?taxonomy=' . Catalog::CATEGORY,
				),
				'tag'        => array(
					'label'           => __( 'Tag', 'plugixa-video' ),
					'type'            => 'entity',
					'source'          => 'taxonomy',
					'taxonomy'        => Catalog::TAG,
					'entity'          => 'term',
					'entity_api_base' => 'terms?taxonomy=' . Catalog::TAG,
				),
				'duration'   => $meta( __( 'Duration (seconds)', 'plugixa-video' ), PostType::META_DURATION, 'number', 'SIGNED' ),
				'views'      => $meta( __( 'Views', 'plugixa-video' ), PostType::META_VIEWS, 'number', 'SIGNED' ),
				'date'       => array(
					'label'  => __( 'Release date', 'plugixa-video' ),
					'type'   => 'date',
					'source' => 'column',
					'column' => 'post_date',
				),
				'modified'   => array(
					'label'  => __( 'Last modified', 'plugixa-video' ),
					'type'   => 'date',
					'source' => 'column',
					'column' => 'post_modified',
				),
			)
		);

		// Plain videos only: nothing to choose between.
		if ( count( PostType::types() ) < 2 ) {
			unset( $fields['type'] );
		}

		return $fields;
	}
}
