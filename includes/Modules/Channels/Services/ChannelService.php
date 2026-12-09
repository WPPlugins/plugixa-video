<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Channels\Services;

use PlugixaVideo\Core\Security\PostCaps;
use PlugixaVideo\Core\Files\AttachmentRef;
use PlugixaVideo\Core\Database\Posts;
use PlugixaVideo\Core\Filters\PostQuery;
use PlugixaVideo\Modules\Channels\Repositories\SubscriptionRepository;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Channels: a creator's public page (spec §3.3). The owner is the post author.
 */
final class ChannelService {

	public const NAME   = 'plvx_channel';
	public const PLURAL = 'plvx_channels';

	public const META_AVATAR = '_plvx_avatar';
	public const META_BANNER = '_plvx_banner';
	public const META_LINKS  = '_plvx_links';

	public function __construct( private readonly SubscriptionRepository $subscriptions ) {}

	public static function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'          => array(
					'name'          => __( 'Channels', 'plugixa-video' ),
					'singular_name' => __( 'Channel', 'plugixa-video' ),
				),
				'public'          => true,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'has_archive'     => false,
				'rewrite'         => array(
					'slug'       => 'channel',
					'with_front' => false,
				),
				'supports'        => array( 'title', 'editor', 'author', 'thumbnail' ),
				'capability_type' => array( 'plvx_channel', self::PLURAL ),
				'map_meta_cap'    => true,
			)
		);
	}

	public function find( int $id ): ?WP_Post {
		$post = get_post( $id );

		return $post instanceof WP_Post && self::NAME === $post->post_type ? $post : null;
	}

	/**
	 * @param array{per_page:int, page:int, search:string, order:string} $args
	 * @param string[]                                                    $statuses
	 * @return array{items: WP_Post[], total: int, pages: int}
	 */
	public function query( array $args, array $statuses, int $author = 0, array $include = array(), string $where = '' ): array {
		$query_args = array(
			'post_type'      => self::NAME,
			'post_status'    => $statuses,
			'posts_per_page' => $args['per_page'],
			'paged'          => $args['page'],
			'orderby'        => 'title',
			'order'          => 'ASC',
			's'              => $args['search'],
		);

		if ( $author > 0 ) {
			$query_args['author'] = $author;
		}

		if ( $include ) {
			$query_args['post__in'] = $include;
			$query_args['orderby']  = 'post__in';
		}

		$query = new WP_Query( PostQuery::apply( $query_args, 'channel', $where, $args['search'] ) );

		return array(
			'items' => $query->posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Load what a page of channel cards reads (posts, meta, avatar and banner images, owners,
	 * subscriber counts, the viewer's subscriptions) in a few queries, before the cards are built.
	 *
	 * @param array<int, WP_Post|int> $channels
	 */
	public function prime( array $channels, int $viewer = 0 ): void {
		$ids = array_values( array_filter( array_map( static fn( $c ): int => $c instanceof WP_Post ? $c->ID : absint( $c ), $channels ) ) );
		if ( ! $ids ) {
			return;
		}

		_prime_post_caches( $ids, false, false );

		// One meta query for the whole page; images and owners are read from results already loaded.
		$meta    = (array) update_meta_cache( 'post', $ids );
		$images  = array();
		$authors = array_map( static fn( int $id ): int => (int) get_post_field( 'post_author', $id ), $ids );
		foreach ( $meta as $fields ) {
			$images[] = (int) ( $fields[ self::META_AVATAR ][0] ?? 0 );
			$images[] = (int) ( $fields[ self::META_BANNER ][0] ?? 0 );
		}
		$images = array_values( array_unique( array_filter( $images ) ) );
		if ( $images ) {
			_prime_post_caches( $images, false, true );
		}
		cache_users( array_values( array_unique( array_filter( $authors ) ) ) );

		$this->subscriptions->prime( $viewer, $ids );
	}

	/**
	 * Public shape. `subscribed` is for the viewer asking.
	 *
	 * @return array<string, mixed>
	 */
	public function card( WP_Post $post, int $viewer = 0 ): array {
		return array(
			'id'          => $post->ID,
			'title'       => Posts::plain_title( $post ),
			'description' => wp_strip_all_tags( $post->post_content ),
			'avatar'      => Posts::image_url( (int) get_post_meta( $post->ID, self::META_AVATAR, true ), 'thumbnail' ),
			'banner'      => Posts::image_url( (int) get_post_meta( $post->ID, self::META_BANNER, true ), 'full' ),
			'links'       => $this->links( $post->ID ),
			'owner'       => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'owner_id'    => (int) $post->post_author,
			'subscribers' => $this->subscriptions->count( $post->ID ),
			'subscribed'  => $this->subscriptions->is_subscribed( $viewer, $post->ID ),
			'permalink'   => get_permalink( $post ),
			'status'      => $post->post_status,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function admin( WP_Post $post ): array {
		return array_merge(
			$this->card( $post ),
			array(
				'description' => $post->post_content,
				'avatar_id'   => (int) get_post_meta( $post->ID, self::META_AVATAR, true ),
				'banner_id'   => (int) get_post_meta( $post->ID, self::META_BANNER, true ),
				'author'      => (int) $post->post_author,
			)
		);
	}

	/**
	 * @return array<int, array{label:string, url:string}>
	 */
	public function links( int $channel_id ): array {
		$links = get_post_meta( $channel_id, self::META_LINKS, true );

		return is_array( $links ) ? array_values( $links ) : array();
	}

	/**
	 * @param array<string, mixed> $input
	 */
	public function create( array $input ): WP_Post|WP_Error {
		$clean = $this->sanitize( $input );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		$id = wp_insert_post(
			array(
				'post_type'    => self::NAME,
				'post_title'   => $clean['title'],
				'post_content' => $clean['description'],
				'post_status'  => $clean['status'],
				'post_author'  => $clean['author'] > 0 ? $clean['author'] : get_current_user_id(),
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
	public function update( WP_Post $post, array $input ): WP_Post|WP_Error {
		$clean = $this->sanitize( array_merge( $this->admin( $post ), $input ) );
		if ( $clean instanceof WP_Error ) {
			return $clean;
		}

		// A review gates the FIRST publication only: editing an approved item keeps it live.
		if ( 'publish' === $post->post_status && 'pending' === $clean['status'] ) {
			$clean['status'] = 'publish';
		}

		$fields = array(
			'ID'           => $post->ID,
			'post_title'   => $clean['title'],
			'post_content' => $clean['description'],
			'post_status'  => $clean['status'],
		);

		// Re-assigning ownership is an editor's decision, never a Creator's.
		if ( $clean['author'] > 0 && current_user_can( 'edit_others_' . self::PLURAL ) ) {
			$fields['post_author'] = $clean['author'];
		}

		$result = wp_update_post( $fields, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->write_meta( $post->ID, $clean );

		return $this->find( $post->ID ) ?? $post;
	}

	public function delete( WP_Post $post ): bool {
		return false !== wp_trash_post( $post->ID );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitize( array $input ): array|WP_Error {
		$title  = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		$status = (string) ( $input['status'] ?? 'publish' );

		if ( '' === $title ) {
			return new WP_Error( 'plugixa_video_invalid', __( 'A channel needs a name.', 'plugixa-video' ), array( 'status' => 422, 'field' => 'title' ) );
		}

		if ( ! in_array( $status, array( 'publish', 'pending', 'draft', 'private' ), true ) ) {
			return new WP_Error( 'plugixa_video_invalid', __( 'Unknown status.', 'plugixa-video' ), array( 'status' => 422, 'field' => 'status' ) );
		}

		$links = array();
		foreach ( array_slice( (array) ( $input['links'] ?? array() ), 0, 10 ) as $link ) {
			$url = is_array( $link ) ? esc_url_raw( (string) ( $link['url'] ?? '' ), array( 'https', 'http' ) ) : '';
			if ( '' !== $url ) {
				$links[] = array(
					'label' => sanitize_text_field( (string) ( $link['label'] ?? '' ) ),
					'url'   => $url,
				);
			}
		}

		return array(
			'title'       => $title,
			'description' => wp_kses_post( (string) ( $input['description'] ?? '' ) ),
			'status'      => PostCaps::publish_status( $status, self::PLURAL ),
			'avatar_id'   => AttachmentRef::image( $input['avatar_id'] ?? 0 ),
			'banner_id'   => AttachmentRef::image( $input['banner_id'] ?? 0 ),
			'author'      => absint( $input['author'] ?? 0 ),
			'links'       => $links,
		);
	}

	/**
	 * @param array<string, mixed> $clean
	 */
	private function write_meta( int $id, array $clean ): void {
		update_post_meta( $id, self::META_AVATAR, $clean['avatar_id'] );
		update_post_meta( $id, self::META_BANNER, $clean['banner_id'] );
		update_post_meta( $id, self::META_LINKS, $clean['links'] );

		if ( $clean['avatar_id'] > 0 ) {
			set_post_thumbnail( $id, $clean['avatar_id'] );
		}
	}
}
