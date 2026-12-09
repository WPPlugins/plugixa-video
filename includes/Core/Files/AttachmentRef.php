<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Files;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An image id sent in a save (a poster, an avatar, a banner, a backdrop).
 *
 * The id is stored and later printed on public cards, so it must be what it claims to be: an image
 * attachment the writer may read. That is what core's media picker lets an author insert; it keeps
 * out a page or user-file id and an image attached to somebody else's private post.
 */
final class AttachmentRef {

	/**
	 * The id when it is a usable image for the current user, else 0 (no image).
	 */
	public static function image( mixed $value ): int {
		$id = absint( $value );

		return $id > 0
			&& 'attachment' === get_post_type( $id )
			&& wp_attachment_is_image( $id )
			&& current_user_can( 'read_post', $id )
			? $id
			: 0;
	}
}
