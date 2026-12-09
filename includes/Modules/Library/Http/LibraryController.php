<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Library\Http;

use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Modules\Channels\Services\ChannelService;
use PlugixaVideo\Modules\Channels\Repositories\SubscriptionRepository;
use PlugixaVideo\Modules\Library\Repositories\FavoriteRepository;
use PlugixaVideo\Modules\Library\Repositories\LikeRepository;
use PlugixaVideo\Modules\Playback\Repositories\ProgressRepository;
use PlugixaVideo\Modules\Playlists\Repositories\ItemRepository;
use PlugixaVideo\Modules\Playlists\Services\PlaylistService;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The member's own things: favorites, watch history, subscriptions, playlists (spec §3.4, §5).
 *
 *   POST|DELETE /videos/{id}/favorite   save / unsave
 *   POST|DELETE /videos/{id}/like       like / unlike (public count)
 *   GET         /videos/{id}/me         this viewer's state for the watch page
 *   GET         /me/library             everything for the account area, in one request
 */
final class LibraryController extends RestController {

	private const LIBRARY_LIMIT = 50;

	public function __construct(
		private readonly FavoriteRepository $favorites,
		private readonly LikeRepository $likes,
		private readonly ProgressRepository $progress,
		private readonly SubscriptionRepository $subscriptions,
		private readonly VideoService $videos,
		private readonly ChannelService $channels,
		private readonly PlaylistService $playlists,
		private readonly ItemRepository $items
	) {}

	protected function entity_type(): string {
		return 'library';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/favorite',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'favorite' ),
					'permission_callback' => array( $this, 'can_touch_video' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unfavorite' ),
					'permission_callback' => array( $this, 'can_unfavorite' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/like',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'like' ),
					'permission_callback' => array( $this, 'can_touch_video' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unlike' ),
					'permission_callback' => array( $this, 'can_unlike' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'video_state' ),
					'permission_callback' => array( $this, 'can_touch_video' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/me/library',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'library' ),
					'permission_callback' => array( $this, 'signed_in' ),
				),
			)
		);
	}

	public function signed_in(): bool|WP_Error {
		return is_user_logged_in() ? true : $this->fail( 'plugixa_video_login_required', __( 'Sign in first.', 'plugixa-video' ), 401 );
	}

	/**
	 * Any video the member can find publicly may be saved — even one they cannot watch yet
	 * (a wish list), but never a draft.
	 */
	public function can_touch_video( WP_REST_Request $request ): bool|WP_Error {
		$signed_in = $this->signed_in();
		if ( true !== $signed_in ) {
			return $signed_in;
		}

		$video = $this->videos->find( (int) $request['id'] );

		return VideoService::reachable( $video, get_current_user_id() ) ? true : $this->not_found();
	}

	public function can_unlike( WP_REST_Request $request ): bool|WP_Error {
		return $this->can_remove( $request, fn ( int $user_id, int $video_id ): bool => $this->likes->is_liked( $user_id, $video_id ) );
	}

	public function can_unfavorite( WP_REST_Request $request ): bool|WP_Error {
		return $this->can_remove( $request, fn ( int $user_id, int $video_id ): bool => $this->favorites->is_favorite( $user_id, $video_id ) );
	}

	/**
	 * A member may remove what they already have, even from a video that went private since;
	 * anything else needs what adding needs, so the route never writes to or confirms a record
	 * the member may not see.
	 *
	 * @param callable(int, int): bool $has Whether the member holds a row for the video.
	 */
	private function can_remove( WP_REST_Request $request, callable $has ): bool|WP_Error {
		$signed_in = $this->signed_in();
		if ( true !== $signed_in ) {
			return $signed_in;
		}

		$video = $this->videos->find( (int) $request['id'] );
		if ( null !== $video && $has( get_current_user_id(), $video->ID ) ) {
			return true;
		}

		return $this->can_touch_video( $request );
	}

	public function favorite( WP_REST_Request $request ): WP_REST_Response {
		$this->favorites->add( get_current_user_id(), (int) $request['id'] );

		return $this->ok( array( 'favorite' => true ) );
	}

	public function unfavorite( WP_REST_Request $request ): WP_REST_Response {
		$this->favorites->remove( get_current_user_id(), (int) $request['id'] );

		return $this->ok( array( 'favorite' => false ) );
	}

	public function like( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok(
			array(
				'liked' => true,
				'likes' => $this->likes->like( get_current_user_id(), (int) $request['id'] ),
			)
		);
	}

	public function unlike( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok(
			array(
				'liked' => false,
				'likes' => $this->likes->unlike( get_current_user_id(), (int) $request['id'] ),
			)
		);
	}

	public function video_state( WP_REST_Request $request ): WP_REST_Response {
		$user_id  = get_current_user_id();
		$video_id = (int) $request['id'];
		$video    = $this->videos->find( $video_id );
		$channel  = null === $video ? 0 : (int) $this->videos->card( $video )['channel_id'];
		$mine     = $this->playlists->query( 'mine', $user_id, 100, 1 );

		return $this->ok(
			array(
				'favorite'   => $this->favorites->is_favorite( $user_id, $video_id ),
				'liked'      => $this->likes->is_liked( $user_id, $video_id ),
				'subscribed' => $channel > 0 && $this->subscriptions->is_subscribed( $user_id, $channel ),
				'playlists'  => array_map(
					static fn( $p ): array => array(
						'id'    => $p->ID,
						'title' => Posts::plain_title( $p ),
					),
					$mine['items']
				),
				'in'         => $this->items->containing( $video_id, array_map( static fn( $p ): int => $p->ID, $mine['items'] ) ),
			)
		);
	}

	public function library( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );

		$user_id  = get_current_user_id();
		$followed = $this->subscriptions->channels_for( $user_id );
		$this->channels->prime( $followed, $user_id );

		return $this->ok(
			array(
				'continue'      => $this->with_progress( $this->progress->history( $user_id, 20, true ) ),
				'history'       => $this->with_progress( $this->progress->history( $user_id, self::LIBRARY_LIMIT ) ),
				'favorites'     => $this->cards( array_column( $this->favorites->for_user( $user_id, self::LIBRARY_LIMIT ), 'video_id' ) ),
				'subscriptions' => array_values(
					array_filter(
						array_map(
							function ( int $id ) use ( $user_id ): ?array {
								$channel = $this->channels->find( $id );
								return null !== $channel && 'publish' === $channel->post_status ? $this->channels->card( $channel, $user_id ) : null;
							},
							$followed
						)
					)
				),
				'playlists'     => $this->playlist_cards( $this->playlists->query( 'mine', $user_id, 100, 1 )['items'] ),
				'tabs'          => $this->extra_tabs( $user_id ),
			)
		);
	}

	/**
	 * More account-area tabs, from modules: each `{id, label, endpoint}`, where `endpoint` is a
	 * plvx/v1 route answering `{items: [{title, href, meta, badge, actions}], empty}`. An action is
	 * `{label, href}` (a link) or `{label, post, confirm?}` (a POST to a plvx/v1 route answering
	 * `{message}`). The view draws them as plain lists, without knowing what they hold.
	 *
	 * @return array<int, array{id: string, label: string, endpoint: string}>
	 */
	private function extra_tabs( int $user_id ): array {
		/**
		 * Filter the account area's extra tabs.
		 *
		 * @param array<int, array{id: string, label: string, endpoint: string}> $tabs
		 * @param int                                                            $user_id
		 */
		$tabs = (array) apply_filters( 'plugixa_video_library_tabs', array(), $user_id );

		$clean = array();
		foreach ( $tabs as $tab ) {
			if ( is_array( $tab ) && ! empty( $tab['id'] ) && ! empty( $tab['label'] ) && ! empty( $tab['endpoint'] ) ) {
				$clean[] = array(
					'id'       => sanitize_key( (string) $tab['id'] ),
					'label'    => (string) $tab['label'],
					'endpoint' => ltrim( (string) $tab['endpoint'], '/' ),
				);
			}
		}

		return $clean;
	}

	/**
	 * @param \WP_Post[] $playlists
	 * @return array<int, array<string, mixed>>
	 */
	private function playlist_cards( array $playlists ): array {
		$this->playlists->prime( $playlists );

		return array_map( array( $this->playlists, 'card' ), $playlists );
	}

	/**
	 * Cards for published videos, in the given order; anything unpublished since is skipped.
	 *
	 * @param int[] $ids
	 * @return array<int, array<string, mixed>>
	 */
	private function cards( array $ids ): array {
		$cards = array();
		$this->videos->prime( $ids );

		foreach ( $ids as $id ) {
			$video = $this->videos->find( (int) $id );
			if ( null !== $video && in_array( $video->post_status, array( 'publish', 'future', PostType::UNLISTED ), true ) ) {
				$cards[] = $this->videos->card( $video );
			}
		}

		return $cards;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Progress rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function with_progress( array $rows ): array {
		$cards = array();
		$this->videos->prime( array_column( $rows, 'video_id' ) );

		foreach ( $rows as $row ) {
			$video = $this->videos->find( (int) $row['video_id'] );
			if ( null !== $video && in_array( $video->post_status, PostType::WATCHABLE, true ) ) {
				$cards[] = $this->videos->card( $video ) + array(
					'progress' => array(
						'position'  => $row['position'],
						'duration'  => $row['duration'],
						'completed' => $row['completed'],
					),
				);
			}
		}

		return $cards;
	}
}
