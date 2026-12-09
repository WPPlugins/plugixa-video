<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Playlists\Services;

use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Modules\Playlists\Repositories\ItemRepository;
use PlugixaVideo\Modules\Videos\PostType as Videos;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Playlists (spec §3.4, §3.6): members' own lists and editors' curated collections.
 *
 * Ownership is the post author. Who may see one is its visibility — public (listed), unlisted
 * (anyone with the link) or private (owner only). "Featured" collections are public playlists an
 * editor marked for the home page; only editors may set that flag.
 */
final class PlaylistService {

	public const NAME = 'plvx_playlist';

	public const VISIBILITIES = array( 'public', 'unlisted', 'private' );

	public const META_VISIBILITY = '_plvx_visibility';
	public const META_FEATURED   = '_plvx_featured';

	/** Per-member cap, so the table cannot be flooded through the public API. */
	public const MAX_PER_USER = 100;

	/** The capability that makes someone an editor of the catalogue. */
	public const EDITOR_CAP = 'edit_others_' . Videos::PLURAL;

	public function __construct(
		private readonly ItemRepository $items,
		private readonly VideoService $videos
	) {}

	public static function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'       => array(
					'name'          => __( 'Playlists', 'plugixa-video' ),
					'singular_name' => __( 'Playlist', 'plugixa-video' ),
				),
				// Not public: playlists are shown by the [plvx_playlist] view, which applies visibility.
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'supports'     => array( 'title', 'editor', 'author' ),
			)
		);
	}

	public function find( int $id ): ?WP_Post {
		$post = get_post( $id );

		return $post instanceof WP_Post && self::NAME === $post->post_type && 'trash' !== $post->post_status ? $post : null;
	}

	public function visibility( int $playlist_id ): string {
		$value = (string) get_post_meta( $playlist_id, self::META_VISIBILITY, true );

		return in_array( $value, self::VISIBILITIES, true ) ? $value : 'private';
	}

	public function can_manage( int $user_id, WP_Post $playlist ): bool {
		return $user_id > 0 && ( (int) $playlist->post_author === $user_id || user_can( $user_id, self::EDITOR_CAP ) );
	}

	public function can_view( int $user_id, WP_Post $playlist ): bool {
		return 'private' !== $this->visibility( $playlist->ID ) || $this->can_manage( $user_id, $playlist );
	}

	/**
	 * @return array{items: WP_Post[], total: int, pages: int}
	 */
	public function query( string $scope, int $user_id, int $per_page, int $page, int $author = 0 ): array {
		$args = array(
			'post_type'      => self::NAME,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);

		if ( 'mine' === $scope ) {
			$args['author'] = $user_id;
		} else {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- paginated listing by indexed meta_key.
			$args['meta_query'] = array(
				array(
					'key'   => self::META_VISIBILITY,
					'value' => 'public',
				),
			);

			if ( 'featured' === $scope ) {
				$args['meta_query'][] = array(
					'key'   => self::META_FEATURED,
					'value' => '1',
				);
			}

			if ( $author > 0 ) {
				$args['author'] = $author;
			}
		}

		$query = new WP_Query( $args );

		return array(
			'items' => $query->posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * @return int[]
	 */
	public function video_ids( int $playlist_id ): array {
		return $this->items->video_ids( $playlist_id );
	}

	/**
	 * Load what a page of playlist cards reads (the playlists' meta and owners, their items, and the
	 * videos the covers come from) in a few queries, before the cards are built.
	 *
	 * @param WP_Post[] $playlists
	 */
	public function prime( array $playlists ): void {
		$ids = array_map( static fn( WP_Post $p ): int => $p->ID, $playlists );
		if ( ! $ids ) {
			return;
		}

		update_meta_cache( 'post', $ids );
		cache_users( array_values( array_unique( array_map( static fn( WP_Post $p ): int => (int) $p->post_author, $playlists ) ) ) );
		$this->items->prime( $ids );

		$videos = array();
		foreach ( $ids as $id ) {
			$videos = array_merge( $videos, $this->items->video_ids( $id ) );
		}
		$this->videos->prime( $videos );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function card( WP_Post $playlist ): array {
		$all = $this->items->video_ids( $playlist->ID );
		_prime_post_caches( $all, false, false );
		$ids   = $this->listable( $all, get_current_user_id() );
		$cover = '';

		foreach ( array_slice( $ids, 0, 5 ) as $video_id ) {
			// poster_url() is the raw poster; card() hides it on a locked video, so the cover must too.
			if ( VideoService::locked( get_post( $video_id ) ) ) {
				continue;
			}
			$cover = $this->videos->poster_url( $video_id );
			if ( '' !== $cover ) {
				break;
			}
		}

		return array(
			'id'          => $playlist->ID,
			'title'       => Posts::plain_title( $playlist ),
			'description' => wp_strip_all_tags( $playlist->post_content ),
			'visibility'  => $this->visibility( $playlist->ID ),
			'featured'    => '1' === get_post_meta( $playlist->ID, self::META_FEATURED, true ),
			'owner_id'    => (int) $playlist->post_author,
			'owner'       => get_the_author_meta( 'display_name', (int) $playlist->post_author ),
			'count'       => count( $ids ),
			'cover'       => $cover,
			'modified'    => get_post_modified_time( 'c', true, $playlist ),
		);
	}

	/**
	 * The playlist with the videos its viewer may see (VideoService::listable_to()).
	 *
	 * @return array<string, mixed>
	 */
	public function detail( WP_Post $playlist, int $viewer ): array {
		$manager = $this->can_manage( $viewer, $playlist );
		$videos  = array();

		$ids = $this->items->video_ids( $playlist->ID );
		$this->videos->prime( $ids );

		foreach ( $this->listable( $ids, $viewer ) as $video_id ) {
			$videos[] = $this->videos->card( get_post( $video_id ) );
		}

		return $this->card( $playlist ) + array(
			'videos'     => $videos,
			'can_manage' => $manager,
		);
	}

	/**
	 * @param int[] $ids
	 * @return int[] The ids, in order, of the videos the viewer may see listed.
	 */
	private function listable( array $ids, int $viewer ): array {
		return array_values(
			array_filter(
				$ids,
				function ( int $id ) use ( $viewer ): bool {
					$video = $this->videos->find( $id );

					return null !== $video && $this->videos->listable_to( $video, $viewer );
				}
			)
		);
	}

	public function owned_count( int $user_id ): int {
		return count(
			get_posts(
				array(
					'post_type'      => self::NAME,
					'post_status'    => 'publish',
					'author'         => $user_id,
					'fields'         => 'ids',
					'posts_per_page' => self::MAX_PER_USER + 1,
				)
			)
		);
	}

	/**
	 * @param array<string, mixed> $input
	 */
	public function create( int $owner, array $input ): WP_Post|WP_Error {
		if ( $this->owned_count( $owner ) >= self::MAX_PER_USER ) {
			return new WP_Error( 'plugixa_video_limit', __( 'You have reached the maximum number of playlists.', 'plugixa-video' ), array( 'status' => 422 ) );
		}

		$clean = $this->sanitize( $input, $owner );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		$id = wp_insert_post(
			array(
				'post_type'    => self::NAME,
				'post_status'  => 'publish',
				'post_title'   => $clean['title'],
				'post_content' => $clean['description'],
				'post_author'  => $owner,
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$this->write_meta( $id, $clean );

		return $this->find( $id ) ?? new WP_Error( 'plugixa_video_not_found', __( 'Not found.', 'plugixa-video' ), array( 'status' => 404 ) );
	}

	/**
	 * @param array<string, mixed> $input
	 */
	public function update( WP_Post $playlist, int $editor, array $input ): WP_Post|WP_Error {
		$clean = $this->sanitize( array_merge( $this->card( $playlist ), $input ), $editor );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		$result = wp_update_post(
			array(
				'ID'           => $playlist->ID,
				'post_title'   => $clean['title'],
				'post_content' => $clean['description'],
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->write_meta( $playlist->ID, $clean );

		return $this->find( $playlist->ID ) ?? $playlist;
	}

	public function delete( WP_Post $playlist ): void {
		$this->items->forget_playlist( $playlist->ID );
		wp_delete_post( $playlist->ID, true );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitize( array $input, int $actor ): array|WP_Error {
		$title      = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		$visibility = (string) ( $input['visibility'] ?? 'private' );

		if ( '' === $title ) {
			return new WP_Error( 'plugixa_video_invalid', __( 'A playlist needs a name.', 'plugixa-video' ), array( 'status' => 422, 'field' => 'title' ) );
		}

		if ( ! in_array( $visibility, self::VISIBILITIES, true ) ) {
			return new WP_Error( 'plugixa_video_invalid', __( 'Unknown visibility.', 'plugixa-video' ), array( 'status' => 422, 'field' => 'visibility' ) );
		}

		return array(
			'title'       => substr( $title, 0, 120 ),
			'description' => sanitize_textarea_field( (string) ( $input['description'] ?? '' ) ),
			'visibility'  => $visibility,
			// Featured needs an editor AND a public list; for anyone else the flag is simply dropped.
			'featured'    => 'public' === $visibility && user_can( $actor, self::EDITOR_CAP ) && true === rest_sanitize_boolean( $input['featured'] ?? false ),
		);
	}

	/**
	 * @param array<string, mixed> $clean
	 */
	private function write_meta( int $id, array $clean ): void {
		update_post_meta( $id, self::META_VISIBILITY, $clean['visibility'] );
		update_post_meta( $id, self::META_FEATURED, $clean['featured'] ? '1' : '0' );
	}
}
