<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback\Http;

use PlugixaVideo\Core\Http\RestController;
use PlugixaVideo\Modules\Access\Services\AccessService;
use PlugixaVideo\Modules\Playback\Repositories\ProgressRepository;
use PlugixaVideo\Modules\Playback\Services\SourceResolver;
use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\DailyStats;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `/videos/{id}/source` and `/videos/{id}/progress` — what the public player calls.
 *
 * `/source` is the ONLY route that returns a playable URL, and only after AccessService said yes.
 * A refusal carries the teaser (title, poster, access mode) in the error data so the player can
 * show "sign in" without a second request.
 */
final class PlaybackController extends RestController {

	/**
	 * Minimum seconds between two stored progress writes for the same member and video.
	 */
	public const PROGRESS_THROTTLE = 10;

	public function __construct(
		private readonly VideoService $videos,
		private readonly AccessService $access,
		private readonly SourceResolver $sources,
		private readonly ProgressRepository $progress
	) {}

	protected function entity_type(): string {
		return 'playback';
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/source',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'source' ),
					'permission_callback' => array( $this, 'can_watch' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/progress',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show_progress' ),
					'permission_callback' => array( $this, 'can_track' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_progress' ),
					'permission_callback' => array( $this, 'can_track' ),
					'args'                => array(
						'position' => array(
							'type'     => 'integer',
							'minimum'  => 0,
							'required' => true,
						),
						'duration' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
					),
				),
			)
		);

		// The Share button reports a share so the dashboard can count it. Open to visitors: sharing
		// a public page needs no account, and the route only adds one to a daily counter.
		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/share',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'share' ),
					'permission_callback' => array( $this, 'can_share' ),
				),
			)
		);
	}

	/**
	 * A share counts only for a video anyone may find: published or unlisted, not a draft or a
	 * private one, which have no page to share.
	 */
	public function can_share( WP_REST_Request $request ): bool|WP_Error {
		$post = $this->videos->find( (int) $request['id'] );

		if ( null === $post || ! in_array( $post->post_status, array( 'publish', PostType::UNLISTED ), true ) ) {
			return new WP_Error( 'plugixa_video_not_found', __( 'Video not found.', 'plugixa-video' ), array( 'status' => 404 ) );
		}

		return true;
	}

	public function share( WP_REST_Request $request ): WP_REST_Response {
		DailyStats::add( (int) $request['id'], 'shares' );

		$response = $this->ok( array( 'shared' => true ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Guests get 401 and members 403, both with the teaser, so the player knows whether to offer
	 * "sign in".
	 */
	public function can_watch( WP_REST_Request $request ): bool|WP_Error {
		$video_id = (int) $request['id'];
		$post     = $this->videos->find( $video_id );
		$user_id  = get_current_user_id();

		if ( null === $post ) {
			return $this->not_found();
		}

		// Before anything else: the answers below would tell a stranger about the video.
		if ( VideoService::locked( $post ) ) {
			return $this->fail( 'plugixa_video_password_required', __( 'This video is protected by a password.', 'plugixa-video' ), 403 );
		}

		if ( $this->access->can_view( $user_id, $video_id ) ) {
			return true;
		}

		// A draft the viewer may not see does not exist, rather than being "locked".
		if ( ! in_array( $post->post_status, PostType::WATCHABLE, true ) ) {
			return $this->not_found();
		}

		$card = $this->videos->card( $post );

		/**
		 * Extra data for the player's locked screen, read by a public-app extension's `lock` hook.
		 * The teaser is added after this filter and cannot be replaced.
		 *
		 * @param array<string, mixed> $extra    Empty.
		 * @param int                  $video_id
		 * @param int                  $user_id  0 for guests.
		 */
		$extra = (array) apply_filters( 'plugixa_video_locked_response', array(), $video_id, $user_id );

		return $this->fail(
			$user_id > 0 ? 'plugixa_video_locked' : 'plugixa_video_login_required',
			$user_id > 0
				? __( 'This video is not included in your access.', 'plugixa-video' )
				: __( 'Sign in to watch this video.', 'plugixa-video' ),
			$user_id > 0 ? 403 : 401,
			array_merge(
				$extra,
				array(
					'teaser' => array(
						'id'     => $card['id'],
						'title'  => $card['title'],
						'poster' => $card['poster'],
						'access' => $card['access'],
					),
				)
			)
		);
	}

	public function can_track( WP_REST_Request $request ): bool|WP_Error {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return $this->fail( 'plugixa_video_login_required', __( 'Sign in to save your progress.', 'plugixa-video' ), 401 );
		}

		return $this->access->can_watch( $user_id, (int) $request['id'] ) ? true : $this->forbidden();
	}

	public function source( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post    = $this->videos->find( (int) $request['id'] );
		$payload = null === $post ? null : $this->sources->resolve( $post, get_current_user_id() );

		if ( null === $payload ) {
			return $this->fail( 'plugixa_video_unplayable', __( 'This video has no playable source.', 'plugixa-video' ), 422 );
		}

		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			$payload['progress'] = $this->progress->find( $user_id, $post->ID );
		}

		/**
		 * Whether fetching the source counts as a view, the popularity behind "most viewed" lists. An
		 * add-on that counts real playback instead answers false.
		 *
		 * @param bool $count
		 * @param int  $video_id
		 */
		if ( apply_filters( 'plugixa_video_count_view_on_source', true, $post->ID ) ) {
			$this->videos->count_view( $post->ID );
		}

		$response = $this->ok( $payload );

		// Signed and per-viewer: no proxy or page cache may keep it.
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}

	public function show_progress( WP_REST_Request $request ): WP_REST_Response {
		return $this->ok( $this->progress->find( get_current_user_id(), (int) $request['id'] ) );
	}

	/**
	 * Throttled: a write inside the window is acknowledged but not stored (`saved: false`) — the
	 * player sends its position periodically and on pause, so the next write catches up.
	 */
	public function save_progress( WP_REST_Request $request ): WP_REST_Response {
		$user_id  = get_current_user_id();
		$video_id = (int) $request['id'];
		$key      = 'plugixa_video_pt_' . $user_id . '_' . $video_id;

		// The time of the last stored write, compared exactly. (A transient's own expiry is checked
		// with whole-second rounding, which made a write 10.5 s later still count as "too soon".)
		$last = get_transient( $key );
		if ( is_numeric( $last ) && microtime( true ) - (float) $last < self::PROGRESS_THROTTLE ) {
			return $this->ok( array( 'saved' => false ) );
		}

		set_transient( $key, (string) microtime( true ), self::PROGRESS_THROTTLE * 6 );

		$progress = $this->progress->save( $user_id, $video_id, (int) $request['position'], (int) $request['duration'] );

		if ( ! empty( $progress['completed'] ) ) {
			/**
			 * Fires when a viewer's saved position counts the video as watched (history and
			 * add-ons). May fire again on later writes: listeners must be idempotent.
			 *
			 * @param int $user_id
			 * @param int $video_id
			 */
			do_action( 'plugixa_video_video_completed', $user_id, $video_id );
		}

		return $this->ok( array( 'saved' => true ) + $progress );
	}
}
