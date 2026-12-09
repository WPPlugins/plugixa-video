<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Primitive capabilities of a custom post type registered with
 * `capability_type => array( $singular, $plural )` and `map_meta_cap => true`.
 *
 * With map_meta_cap, WordPress turns `edit_post` on a given post into `edit_<plural>` for the
 * author and `edit_others_<plural>` for everyone else — so a role granted only the OWN set can
 * manage its own items and nobody else's, with no ownership check written by hand.
 */
final class PostCaps {

	/**
	 * Capabilities that act on one's own posts.
	 *
	 * @return string[]
	 */
	public static function own( string $plural ): array {
		return array(
			'edit_' . $plural,
			'edit_published_' . $plural,
			'publish_' . $plural,
			'delete_' . $plural,
			'delete_published_' . $plural,
		);
	}

	/**
	 * Own capabilities plus those that reach other people's and private posts.
	 *
	 * @return string[]
	 */
	public static function all( string $plural ): array {
		return array_merge(
			self::own( $plural ),
			array(
				'edit_others_' . $plural,
				'delete_others_' . $plural,
				'read_private_' . $plural,
				'edit_private_' . $plural,
				'delete_private_' . $plural,
			)
		);
	}

	/**
	 * The cap => roles map a module returns from `capabilities()`: editors and administrators manage
	 * everything. Other roles get their share from whichever module adds them.
	 *
	 * @return array<string, string[]>
	 */
	public static function grants( string $plural ): array {
		return array_fill_keys( self::all( $plural ), array( 'administrator', 'editor' ) );
	}

	/**
	 * The status a write by the current user may actually take, e.g. "pending" instead of
	 * "publish" while a site reviews what some authors publish.
	 *
	 * @param string $status Requested status.
	 * @param string $plural Capability plural of the post type (plvx_videos…).
	 */
	public static function publish_status( string $status, string $plural ): string {
		/**
		 * Filter the status a write may take.
		 *
		 * @param string $status Requested status.
		 * @param string $plural Capability plural of the post type.
		 */
		return (string) apply_filters( 'plugixa_video_publish_status', $status, $plural );
	}
}
