<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Library\Services;

use PlugixaVideo\Modules\Channels\Repositories\SubscriptionRepository;
use PlugixaVideo\Modules\Library\Repositories\FavoriteRepository;
use PlugixaVideo\Modules\Library\Repositories\LikeRepository;
use PlugixaVideo\Modules\Playback\Repositories\ProgressRepository;
use PlugixaVideo\Modules\Playlists\Services\PlaylistService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GDPR (spec §6): personal data export and erase for favorites, likes, subscriptions, watch history
 * and playlists, through WordPress's Tools → Export/Erase Personal Data.
 */
final class Privacy {

	private const GROUP = 'plugixa-video';

	public function __construct(
		private readonly FavoriteRepository $favorites,
		private readonly LikeRepository $likes,
		private readonly SubscriptionRepository $subscriptions,
		private readonly ProgressRepository $progress,
		private readonly PlaylistService $playlists
	) {}

	public function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			function ( array $exporters ): array {
				$exporters['plugixa-video'] = array(
					'exporter_friendly_name' => __( 'Plugixa Video', 'plugixa-video' ),
					'callback'               => array( $this, 'export' ),
				);
				return $exporters;
			}
		);

		add_filter(
			'wp_privacy_personal_data_erasers',
			function ( array $erasers ): array {
				$erasers['plugixa-video'] = array(
					'eraser_friendly_name' => __( 'Plugixa Video', 'plugixa-video' ),
					'callback'             => array( $this, 'erase' ),
				);
				return $erasers;
			}
		);
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		if ( false === $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$data = array();

		foreach ( $this->favorites->for_user( $user->ID, 1000 ) as $row ) {
			$data[] = $this->item( 'favorite-' . $row['video_id'], __( 'Favorite videos', 'plugixa-video' ), $row['video_id'], array( __( 'Saved on', 'plugixa-video' ) => $row['created_at'] ) );
		}

		foreach ( $this->likes->for_user( $user->ID, 1000 ) as $video_id ) {
			$data[] = $this->item( 'like-' . $video_id, __( 'Liked videos', 'plugixa-video' ), $video_id, array() );
		}

		foreach ( $this->progress->history( $user->ID, 1000 ) as $row ) {
			$data[] = $this->item(
				'history-' . $row['video_id'],
				__( 'Watch history', 'plugixa-video' ),
				$row['video_id'],
				array(
					__( 'Position (seconds)', 'plugixa-video' ) => $row['position'],
					__( 'Completed', 'plugixa-video' )          => $row['completed'] ? __( 'Yes', 'plugixa-video' ) : __( 'No', 'plugixa-video' ),
					__( 'Last watched', 'plugixa-video' )       => $row['updated_at'],
				)
			);
		}

		foreach ( $this->subscriptions->channels_for( $user->ID ) as $channel_id ) {
			$data[] = array(
				'group_id'    => self::GROUP . '-subscriptions',
				'group_label' => __( 'Channel subscriptions', 'plugixa-video' ),
				'item_id'     => 'subscription-' . $channel_id,
				'data'        => array(
					array(
						'name'  => __( 'Channel', 'plugixa-video' ),
						'value' => get_the_title( $channel_id ),
					),
				),
			);
		}

		foreach ( $this->owned_playlists( $user->ID ) as $playlist ) {
			$data[] = array(
				'group_id'    => self::GROUP . '-playlists',
				'group_label' => __( 'Playlists', 'plugixa-video' ),
				'item_id'     => 'playlist-' . $playlist->ID,
				'data'        => array(
					array(
						'name'  => __( 'Name', 'plugixa-video' ),
						'value' => get_the_title( $playlist ),
					),
					array(
						'name'  => __( 'Description', 'plugixa-video' ),
						'value' => wp_strip_all_tags( $playlist->post_content ),
					),
					array(
						'name'  => __( 'Visibility', 'plugixa-video' ),
						'value' => $this->playlists->visibility( $playlist->ID ),
					),
					array(
						'name'  => __( 'Videos', 'plugixa-video' ),
						'value' => implode( ', ', array_map( 'get_the_title', $this->playlists->video_ids( $playlist->ID ) ) ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( string $email ): array {
		$user     = get_user_by( 'email', $email );
		$retained = false;
		$messages = array();

		if ( false !== $user ) {
			$this->favorites->forget_user( $user->ID );
			$this->likes->forget_user( $user->ID );
			$this->subscriptions->forget_user( $user->ID );
			$this->progress->forget_user( $user->ID );

			$playlists = $this->owned_playlists( $user->ID );
			$meta      = (array) update_meta_cache( 'post', array_map( static fn( $p ): int => $p->ID, $playlists ) );

			foreach ( $playlists as $playlist ) {
				// A featured playlist is a collection the site shows on its home page, not the person's own list.
				if ( '1' === ( $meta[ $playlist->ID ][ PlaylistService::META_FEATURED ][0] ?? '' ) ) {
					$retained   = true;
					$messages[] = __( 'Featured playlists were kept because they are part of the site\'s catalogue.', 'plugixa-video' );
					continue;
				}
				$this->playlists->delete( $playlist );
			}
		}

		return array(
			'items_removed'  => false !== $user,
			'items_retained' => $retained,
			'messages'       => array_values( array_unique( $messages ) ),
			'done'           => true,
		);
	}

	/**
	 * @return \WP_Post[]
	 */
	private function owned_playlists( int $user_id ): array {
		return $this->playlists->query( 'mine', $user_id, PlaylistService::MAX_PER_USER, 1 )['items'];
	}

	/**
	 * @param array<string, mixed> $extra
	 * @return array<string, mixed>
	 */
	private function item( string $id, string $label, int $video_id, array $extra ): array {
		$data = array(
			array(
				'name'  => __( 'Video', 'plugixa-video' ),
				'value' => get_the_title( $video_id ),
			),
		);

		foreach ( $extra as $name => $value ) {
			$data[] = array(
				'name'  => $name,
				'value' => (string) $value,
			);
		}

		return array(
			'group_id'    => self::GROUP . '-' . strtok( $id, '-' ),
			'group_label' => $label,
			'item_id'     => $id,
			'data'        => $data,
		);
	}
}
