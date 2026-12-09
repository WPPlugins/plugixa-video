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
 * The default signer: returns the URL unchanged.
 *
 * For a self-hosted or public URL there is nothing a WordPress-side signature could enforce — the
 * web server serving the file never asks WordPress. Real protection of restricted media needs a CDN that
 * validates tokens, which is what the CDN drivers provide.
 */
final class NullSigner implements UrlSigner {

	public function sign( string $url, int $video_id, int $user_id, int $ttl ): string {
		unset( $video_id, $user_id, $ttl );

		return $url;
	}
}
