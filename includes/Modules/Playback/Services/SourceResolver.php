<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback\Services;

use PlugixaVideo\Modules\Videos\Services\Chapters;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the playable payload for an entitled viewer.
 *
 * Called only after AccessService said yes. Never fetches anything from YouTube or Vimeo: it parses
 * the stored URL into an embed URL locally, so no external request happens server-side.
 */
final class SourceResolver {

	/**
	 * How long a signed URL stays valid by default, in seconds.
	 */
	public const DEFAULT_TTL = 300;

	public function __construct( private readonly VideoService $videos ) {}

	/**
	 * @return array<string, mixed>|null Null when the stored URL cannot be played.
	 */
	public function resolve( WP_Post $post, int $user_id ): ?array {
		/**
		 * Fires before a video's playable source is read, so an add-on can bring its files up to
		 * date first.
		 *
		 * @param int $video_id
		 */
		do_action( 'plugixa_video_resolving_source', $post->ID );

		$card   = $this->videos->card( $post );
		$admin  = $this->videos->admin( $post );
		$url    = (string) $admin['url'];
		$type   = (string) $card['source'];
		$common = array(
			'id'       => $post->ID,
			'type'     => $type,
			'title'    => $card['title'],
			'poster'   => $card['poster'],
			'duration' => $card['duration'],
		);

		if ( '' === $url ) {
			return null;
		}

		if ( 'youtube' === $type ) {
			$id = self::youtube_id( $url );

			return null === $id ? null : $common + array(
				'embed' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $id ) . '?rel=0&modestbranding=1&playsinline=1',
			);
		}

		if ( 'vimeo' === $type ) {
			$vimeo = self::vimeo_id( $url );
			if ( null === $vimeo ) {
				return null;
			}

			$query = array( 'dnt' => '1' );
			if ( '' !== $vimeo['hash'] ) {
				$query['h'] = $vimeo['hash'];
			}

			return $common + array(
				'embed' => add_query_arg( $query, 'https://player.vimeo.com/video/' . $vimeo['id'] ),
			);
		}

		// HLS and MP4: a direct URL, signed when the video is not free.
		$ttl = $this->ttl( $post->ID );
		if ( 'free' !== $card['access'] ) {
			$url = $this->signer()->sign( $url, $post->ID, $user_id, $ttl );
		}

		/**
		 * Filter the URL handed to the player, whatever the access mode, e.g. to swap a static file
		 * for a signed route.
		 *
		 * @param string $url      URL after signing.
		 * @param int    $video_id
		 * @param int    $ttl      Seconds the link should stay valid for start-up.
		 */
		$url = (string) apply_filters( 'plugixa_video_playable_url', $url, $post->ID, $ttl );

		/**
		 * Filter what the player gets for an HLS or MP4 video, after the access check.
		 *
		 * @param array<string, mixed> $source
		 * @param WP_Post              $post
		 */
		return (array) apply_filters(
			'plugixa_video_playable_source',
			$common + array(
				'url'      => $url,
				'chapters' => Chapters::parse( $post->post_content, (int) $card['duration'] ),
			),
			$post
		);
	}

	/**
	 * Extract the 11-character id from any common YouTube URL form.
	 */
	public static function youtube_id( string $url ): ?string {
		$patterns = array(
			'~youtu\.be/([A-Za-z0-9_-]{11})~',
			'~youtube(?:-nocookie)?\.com/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})~',
			'~youtube\.com/.*[?&]v=([A-Za-z0-9_-]{11})~',
		);

		foreach ( $patterns as $pattern ) {
			if ( 1 === preg_match( $pattern, $url, $m ) ) {
				return $m[1];
			}
		}

		return null;
	}

	/**
	 * Extract the numeric id, and the privacy hash of unlisted videos, from a Vimeo URL.
	 *
	 * @return array{id:string, hash:string}|null
	 */
	public static function vimeo_id( string $url ): ?array {
		if ( 1 !== preg_match( '~vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)(?:/([a-f0-9]{6,}))?~', $url, $m ) ) {
			return null;
		}

		$hash = $m[2] ?? '';
		if ( '' === $hash && 1 === preg_match( '~[?&]h=([a-f0-9]+)~', $url, $h ) ) {
			$hash = $h[1];
		}

		return array(
			'id'   => $m[1],
			'hash' => $hash,
		);
	}

	private function signer(): UrlSigner {
		/**
		 * Filter the URL signer used for non-free HLS/MP4 sources. CDN drivers return their own.
		 *
		 * @param UrlSigner $signer Default: NullSigner.
		 */
		$signer = apply_filters( 'plugixa_video_url_signer', new NullSigner() );

		return $signer instanceof UrlSigner ? $signer : new NullSigner();
	}

	private function ttl( int $video_id ): int {
		/**
		 * Filter how long a signed source URL stays valid.
		 *
		 * @param int $ttl      Seconds.
		 * @param int $video_id Video post ID.
		 */
		return max( 30, (int) apply_filters( 'plugixa_video_signed_url_ttl', self::DEFAULT_TTL, $video_id ) );
	}
}
