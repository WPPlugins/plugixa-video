<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playback\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a stored media URL into the one handed to an entitled viewer.
 *
 * CDN drivers (Bunny token auth, CloudFront signed URLs, Cloudflare Stream tokens) implement this
 * and are swapped in through the `plugixa_video_url_signer` filter. Video bytes never go through PHP:
 * a signer returns a URL the CDN itself validates.
 */
interface UrlSigner {

	/**
	 * @param string $url      Stored source URL.
	 * @param int    $video_id Video post ID.
	 * @param int    $user_id  Viewer, 0 for guests.
	 * @param int    $ttl      Seconds the URL should stay valid.
	 */
	public function sign( string $url, int $video_id, int $user_id, int $ttl ): string;
}
