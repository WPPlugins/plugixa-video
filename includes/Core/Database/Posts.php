<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers for the plugin's custom post types.
 */
final class Posts {

	/**
	 * Uninstall (opted in): delete every post of the type, with its meta and term links.
	 * Media library attachments are never deleted.
	 */
	public static function erase( string $post_type ): void {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				// Not 'any': it skips trash and statuses kept out of search, such as unlisted videos.
				'post_status'    => get_post_stati(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}

	/**
	 * URL of an image attachment, or '' when there is none.
	 */
	/**
	 * A title as plain text, for JSON that the browser prints with textContent. get_the_title() returns
	 * HTML: an apostrophe comes back as &#8217;, which textContent would show literally.
	 *
	 * @param int|\WP_Post $post
	 */
	public static function plain_title( int|\WP_Post $post ): string {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public static function image_url( int $attachment_id, string $size = 'large' ): string {
		$url = $attachment_id > 0 ? wp_get_attachment_image_url( $attachment_id, $size ) : false;

		return is_string( $url ) ? $url : '';
	}
}
