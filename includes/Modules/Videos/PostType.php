<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `plvx_video` post type and its meta.
 *
 * The admin edits videos through the React app and `plvx/v1`, never the block editor, so the type
 * has no UI and is not in the core REST API: `/wp/v2` would expose the source URL of restricted videos
 * past the access check. Single pages stay public — the player on them asks `/source` itself.
 *
 * Its own capability type (`plvx_video`/`plvx_videos`) with map_meta_cap, so Creators can manage
 * their own videos without `edit_posts` reaching the blog.
 */
final class PostType {

	public const NAME   = 'plvx_video';
	public const PLURAL = 'plvx_videos';

	/**
	 * Status of a video only people with its link can open. Every public list asks for `publish`, so
	 * it stays out of them without each one having to remember.
	 */
	public const UNLISTED = 'plvx_unlisted';

	/**
	 * The statuses whose page anyone with the link may open.
	 */
	public const WATCHABLE = array( 'publish', self::UNLISTED );

	public const SOURCES = array( 'hls', 'mp4', 'youtube', 'vimeo' );

	/**
	 * The modes this plugin serves on its own: open to everyone, or to signed-in members. A video
	 * stored with any other mode keeps it, and only its editors may watch it unless an add-on that
	 * serves that mode says otherwise (AccessService).
	 */
	public const CORE_ACCESS_MODES = array( 'free', 'members' );

	/**
	 * The modes an editor may choose.
	 *
	 * @return string[]
	 */
	public static function access_modes(): array {
		/**
		 * Filter the access modes an editor may choose. An add-on adds a mode only when it also
		 * answers `plugixa_video_access_rule` for it.
		 *
		 * @param string[] $modes
		 */
		$modes = (array) apply_filters( 'plugixa_video_access_modes', self::CORE_ACCESS_MODES );

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_merge( self::CORE_ACCESS_MODES, $modes ) ) ) ) );
	}

	/**
	 * The content types an editor may choose. Plain videos always; add-ons bring more. A type no
	 * longer offered reads as a plain video, so a stored value never breaks a page.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		/**
		 * Filter the content types a video may have.
		 *
		 * @param string[] $types
		 */
		return array_values( array_unique( array_merge( array( 'video' ), (array) apply_filters( 'plugixa_video_types', array( 'video' ) ) ) ) );
	}

	public const META_SOURCE     = '_plvx_source';
	public const META_URL        = '_plvx_url';
	public const META_POSTER     = '_plvx_poster';
	public const META_DURATION   = '_plvx_duration';
	public const META_ACCESS     = '_plvx_access';
	public const META_CHANNEL    = '_plvx_channel';
	public const META_TYPE       = '_plvx_type';
	public const META_VIEWS      = '_plvx_views';

	public static function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'          => array(
					'name'          => __( 'Videos', 'plugixa-video' ),
					'singular_name' => __( 'Video', 'plugixa-video' ),
				),
				'public'          => true,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'has_archive'     => false,
				'rewrite'         => array(
					'slug'       => 'video',
					'with_front' => false,
				),
				'supports'        => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments' ),
				'capability_type' => array( 'plvx_video', self::PLURAL ),
				'map_meta_cap'    => true,
			)
		);

		register_post_status(
			self::UNLISTED,
			array(
				'label'                     => __( 'Unlisted', 'plugixa-video' ),
				'public'                    => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => false,
			)
		);

		$protected = static fn(): bool => false;

		foreach ( self::meta_schema() as $key => $type ) {
			register_post_meta(
				self::NAME,
				$key,
				array(
					'type'          => $type,
					'single'        => true,
					'show_in_rest'  => false,
					// Written only by VideoService, which sanitizes; nothing else may write them.
					'auth_callback' => $protected,
				)
			);
		}
	}

	/**
	 * Hold back unlisted videos from WordPress's own lists (feeds, term archives, Query Loop blocks).
	 * A query naming no status takes every public one, and the page itself needs this status public.
	 */
	public static function hide_unlisted( string $where, \WP_Query $query ): string {
		global $wpdb;

		if ( $query->is_singular() || ! empty( $query->get( 'post_status' ) ) ) {
			return $where;
		}

		return $where . $wpdb->prepare( ' AND %i.post_status <> %s', $wpdb->posts, self::UNLISTED );
	}

	/**
	 * A password means unlisted, however the video got published: approval, the queue or a schedule.
	 *
	 * @param array<string, mixed> $data Slashed post fields about to be saved.
	 * @return array<string, mixed>
	 */
	public static function unlist_with_password( array $data ): array {
		if ( self::NAME === $data['post_type'] && 'publish' === $data['post_status'] && '' !== (string) $data['post_password'] ) {
			$data['post_status'] = self::UNLISTED;
		}

		return $data;
	}

	/**
	 * Lock icon text aside, the password form already says the video is protected.
	 */
	public static function plain_protected_title( string $format, \WP_Post $post ): string {
		return self::NAME === $post->post_type ? '%s' : $format;
	}

	/**
	 * Search engines may not index an unlisted video someone linked to.
	 *
	 * @param array<string, mixed> $robots
	 * @return array<string, mixed>
	 */
	public static function noindex_unlisted( array $robots ): array {
		if ( is_singular( self::NAME ) && self::UNLISTED === get_post_status() ) {
			$robots['noindex'] = true;
		}

		return $robots;
	}

	/**
	 * @return array<string, string> meta key => type.
	 */
	public static function meta_schema(): array {
		/**
		 * Filter the video meta keys registered as protected post meta. An add-on that stores its
		 * own fields on videos adds them here.
		 *
		 * @param array<string, string> $schema meta key => type.
		 */
		return (array) apply_filters(
			'plugixa_video_meta_schema',
			array(
				self::META_SOURCE   => 'string',
				self::META_URL      => 'string',
				self::META_POSTER   => 'integer',
				self::META_DURATION => 'integer',
				self::META_ACCESS   => 'string',
				self::META_CHANNEL  => 'integer',
				self::META_TYPE     => 'string',
				self::META_VIEWS    => 'integer',
			)
		);
	}
}
