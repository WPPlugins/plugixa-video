<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

use PlugixaVideo\Core\Security\SiteUrl;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copies a YouTube or Vimeo thumbnail into the media library, to be a video's poster.
 *
 * Only the two providers' image hosts are fetched: the URL comes from a request, and a server that
 * downloads any URL it is handed can be pointed at the site's own network.
 */
final class RemotePoster {

	public const HOSTS = array( 'i.ytimg.com', 'i.vimeocdn.com' );

	/**
	 * @return int|WP_Error The attachment id.
	 */
	public static function sideload( string $url, int $video_id = 0, string $title = '' ): int|WP_Error {
		if ( ! self::allowed( $url ) ) {
			return new WP_Error( 'plugixa_video_poster_host', __( 'This image address is not a YouTube or Vimeo thumbnail.', 'plugixa-video' ), array( 'status' => 422 ) );
		}

		// REST requests do not load these admin files.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$file = null;
		foreach ( self::candidates( $url ) as $candidate ) {
			$file = download_url( $candidate, 20 );
			if ( ! is_wp_error( $file ) ) {
				break;
			}
		}

		if ( ! is_string( $file ) ) {
			return $file instanceof WP_Error ? $file : new WP_Error( 'plugixa_video_poster_download', __( 'The thumbnail could not be downloaded.', 'plugixa-video' ) );
		}

		$download = array(
			'name'     => sanitize_file_name( ( '' === $title ? 'video' : $title ) ) . '-poster.jpg',
			'tmp_name' => $file,
		);
		$stored   = wp_handle_sideload( $download, array( 'test_form' => false ) );

		if ( isset( $stored['error'] ) ) {
			wp_delete_file( $file );

			return new WP_Error( 'plugixa_video_poster_download', (string) $stored['error'] );
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $stored['type'],
				'post_title'     => '' === $title ? 'video' : $title,
				'post_status'    => 'inherit',
			),
			$stored['file'],
			$video_id,
			true
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $stored['file'] );

			return $id;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $stored['file'] ) );

		return $id;
	}

	public static function allowed( string $url ): bool {
		return null !== SiteUrl::on_host( $url, self::HOSTS );
	}

	/**
	 * The largest YouTube thumbnail first: `maxresdefault` only exists for HD uploads, and oEmbed
	 * hands back the 480px `hqdefault`.
	 *
	 * @return list<string>
	 */
	public static function candidates( string $url ): array {
		if ( 1 === preg_match( '~^https://i\.ytimg\.com/vi(?:_webp)?/([A-Za-z0-9_-]{11})/~', $url, $m ) ) {
			$max = 'https://i.ytimg.com/vi/' . $m[1] . '/maxresdefault.jpg';

			return $max === $url ? array( $url ) : array( $max, $url );
		}

		return array( $url );
	}
}
