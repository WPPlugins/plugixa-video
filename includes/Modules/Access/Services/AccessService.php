<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Access\Services;

use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\VideoService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * THE single place where "may this person watch this video?" is decided.
 *
 * Every route that hands out something playable asks `can_view()`. This plugin serves two modes,
 * open and members-only. A video stored with any other mode is closed: only its editors may watch
 * it, unless an add-on that serves that mode answers `plugixa_video_access_rule` with true.
 */
final class AccessService {

	public function __construct(
		private readonly VideoService $videos
	) {}

	/**
	 * The gate for every request that acts on watching (progress, stats): the user may view the
	 * video under its access mode AND it is not behind a password they have not entered.
	 * can_view() alone answers "may this user watch it"; this one answers "may this request treat
	 * the video as being watched".
	 */
	public function can_watch( int $user_id, int $video_id ): bool {
		$post = $this->videos->find( $video_id );

		return null !== $post && ! VideoService::locked( $post ) && $this->can_view( $user_id, $video_id );
	}

	public function can_view( int $user_id, int $video_id ): bool {
		$post = $this->videos->find( $video_id );
		if ( null === $post ) {
			return false;
		}

		$mode = $this->videos->access( $video_id );

		// Whoever may edit the video may always watch it — drafts included. Nobody else sees a draft.
		if ( $user_id > 0 && user_can( $user_id, 'edit_post', $video_id ) ) {
			$decision = true;
		} elseif ( ! in_array( $post->post_status, PostType::WATCHABLE, true ) ) {
			$decision = false;
		} else {
			$decision = self::decide( $mode, $user_id );

			if ( null === $decision ) {
				/**
				 * Answer for an access mode this plugin does not serve itself. Only an add-on that
				 * offers the mode (`plugixa_video_access_modes`) should answer; with nobody
				 * answering, the video stays closed. Asked only for a published video.
				 *
				 * @param bool   $granted  False. Only a strict true opens the video.
				 * @param string $mode     The video's stored access mode.
				 * @param int    $user_id  0 for guests.
				 * @param int    $video_id Video post ID.
				 */
				$decision = true === apply_filters( 'plugixa_video_access_rule', false, $mode, $user_id, $video_id );
			}
		}

		/**
		 * Filter whether a user may watch a video: the last word, after every rule above.
		 *
		 * @param bool   $decision Verdict so far.
		 * @param int    $user_id  0 for guests.
		 * @param int    $video_id Video post ID.
		 * @param string $mode     The video's access mode.
		 */
		return (bool) apply_filters( 'plugixa_video_user_can_view', $decision, $user_id, $video_id, $mode );
	}

	/**
	 * The access rule for the modes this plugin serves, as a pure function.
	 *
	 * @param string $mode    The video's access mode.
	 * @param int    $user_id 0 for guests.
	 * @return bool|null Null for a mode this plugin does not serve: the caller keeps it closed.
	 */
	public static function decide( string $mode, int $user_id ): ?bool {
		return match ( $mode ) {
			'free'    => true,
			'members' => $user_id > 0,
			default   => null,
		};
	}
}
