<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

use PlugixaVideo\Modules\Playback\Services\SourceResolver;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Title, description, duration and thumbnail of one YouTube or Vimeo link.
 *
 * Asked for by an editor only ("Fetch details" in the video form). Uses WordPress core's own
 * oEmbed client and its built-in YouTube/Vimeo providers, so no key is needed. YouTube's oEmbed
 * answer has no duration or description; the `plugixa_video_remote_details` filter may add them.
 */
final class RemoteDetails {

	/**
	 * @return array{source:string, url:string, remote_id:string, title:string, description:string, duration:int, thumbnail:string, author:string}|WP_Error
	 */
	public function lookup( string $url ): array|WP_Error {
		$url = trim( $url );

		$details = self::parse( $url );
		if ( null === $details ) {
			return new WP_Error( 'plugixa_video_remote_url', __( 'This is not a YouTube or Vimeo video link.', 'plugixa-video' ), array( 'status' => 422 ) );
		}

		$data = _wp_oembed_get_object()->get_data( $details['url'], array( 'width' => 1280 ) );

		if ( is_object( $data ) ) {
			$details['title']       = sanitize_text_field( (string) ( $data->title ?? '' ) );
			$details['description'] = sanitize_textarea_field( (string) ( $data->description ?? '' ) );
			$details['duration']    = max( 0, (int) ( $data->duration ?? 0 ) );
			$details['thumbnail']   = esc_url_raw( (string) ( $data->thumbnail_url ?? '' ) );
			$details['author']      = sanitize_text_field( (string) ( $data->author_name ?? '' ) );
		}

		/**
		 * Filter the details found for a YouTube or Vimeo link.
		 *
		 * @param array  $details   source, url, remote_id, title, description, duration, thumbnail, author.
		 * @param string $source    'youtube' or 'vimeo'.
		 * @param string $remote_id The provider's video id.
		 */
		$details = (array) apply_filters( 'plugixa_video_remote_details', $details, $details['source'], $details['remote_id'] );

		if ( '' === (string) ( $details['title'] ?? '' ) ) {
			return new WP_Error( 'plugixa_video_remote_missing', __( 'No details were found for this video. It may be private or removed.', 'plugixa-video' ), array( 'status' => 404 ) );
		}

		return $details;
	}

	/**
	 * The empty details shape for a recognised link, or null. Pure: no request.
	 *
	 * @return array{source:string, url:string, remote_id:string, title:string, description:string, duration:int, thumbnail:string, author:string}|null
	 */
	public static function parse( string $url ): ?array {
		$empty = array(
			'title'       => '',
			'description' => '',
			'duration'    => 0,
			'thumbnail'   => '',
			'author'      => '',
		);

		$youtube = SourceResolver::youtube_id( $url );
		if ( null !== $youtube ) {
			return array(
				'source'    => 'youtube',
				'url'       => 'https://www.youtube.com/watch?v=' . $youtube,
				'remote_id' => $youtube,
			) + $empty;
		}

		$vimeo = SourceResolver::vimeo_id( $url );
		if ( null !== $vimeo ) {
			return array(
				'source'    => 'vimeo',
				'url'       => 'https://vimeo.com/' . $vimeo['id'] . ( '' === $vimeo['hash'] ? '' : '/' . $vimeo['hash'] ),
				'remote_id' => $vimeo['id'],
			) + $empty;
		}

		return null;
	}
}
